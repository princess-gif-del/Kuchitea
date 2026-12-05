<?php
/*
 * Face recognition step of the staff / admin / owner sign-in for VERIFIED accounts (JSON).
 *   POST ?portal=staff|admin   action = status | verify | cancel
 * Works only for an account that already passed email + password + reCAPTCHA
 * ($_SESSION['face_pending']). The real session is created here, after the face passes.
 */
require_once __DIR__ . '/../includes/face_login.php';

$portal = (string)($_GET['portal'] ?? '');
if (!in_array($portal, ['staff', 'admin'], true)) {
    json_out(['ok' => false, 'error' => 'Unknown portal.'], 400);
}
portal_start($portal);
face_login_ensure_column();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'POST only.'], 405);
}
if (!csrf_ok()) {
    json_out(['ok' => false, 'error' => 'Your session expired. Please sign in again.', 'login' => true], 419);
}

$action = (string)($_POST['action'] ?? '');

if ($action === 'cancel') {
    unset($_SESSION['face_pending']);
    json_out(['ok' => true]);
}

$u = face_login_pending();
if (!$u) {
    json_out(['ok' => false, 'login' => true, 'error' => 'Your sign-in expired. Please enter your email and password again.'], 401);
}

$caps  = json_decode((string)($_POST['caps'] ?? ''), true);
$home  = PORTAL_HOME[$portal];
$next  = (string)($_SESSION['face_pending']['next'] ?? '');
$goto  = $next !== '' ? $next : url($home);

// Count a failed face try. After too many, the person must start again from the password.
$fail = function (string $msg) use ($u, $portal): void {
    $_SESSION['face_pending']['tries'] = (int)($_SESSION['face_pending']['tries'] ?? 0) + 1;
    $left = FACE_LOGIN_MAX_TRIES - $_SESSION['face_pending']['tries'];

    q('INSERT INTO login_attempts(email,ip) VALUES(?,?)', [$u['email'], ip()]);
    log_action('login_failed', $u['email'] . ' (' . $portal . ' portal, face not accepted)', [
        'id' => $u['id'], 'name' => $u['name'], 'role' => $u['role'], 'branch_id' => $u['branch_id'],
    ]);

    if ($left <= 0) {
        unset($_SESSION['face_pending']);
        json_out(['ok' => false, 'login' => true, 'error' => 'Too many failed face tries. Please sign in again.']);
    }
    json_out(['ok' => false, 'error' => $msg, 'tries_left' => $left]);
};

switch ($action) {

    case 'status':
        json_out(['ok' => true, 'mode' => face_login_is_verified($u) ? 'verify' : 'verification']);

    // Every next sign-in: compare the live face with the registered one.
    case 'verify': {
        if (!face_login_is_verified($u)) {
            json_out(['ok' => false, 'login' => true, 'error' => 'This account must complete the identity verification first. Please sign in again.'], 409);
        }
        $c = face_login_clean_caps($caps, FACE_VERIFY_STEPS);
        if (!$c) {
            json_out(['ok' => false, 'error' => 'The face capture was incomplete. Please repeat it.']);
        }

        $stored = [];
        foreach (json_decode($u['face_data'], true) as $d) {
            $d = idv_clean_descriptor($d);
            if ($d) $stored[] = $d;
        }
        $res = face_login_decide($stored, $c);

      if (!$res['match']) {
    $fail('Your face does not match the registered face for this account.');
}

// Save the successful daily face authentication.
q(
    'UPDATE users SET daily_authenticated_at = NOW() WHERE id = ?',
    [(int)$u['id']]
);

complete_login($u);

json_out([
    'ok' => true,
    'redirect' => $goto,
    'distance' => $res['distance']
]);
    }

    default:
        json_out(['ok' => false, 'error' => 'Unknown action.'], 400);
}
