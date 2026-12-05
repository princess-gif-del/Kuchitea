
<?php
require_once __DIR__ . '/includes/bootstrap.php';
portal_start('customer');

// Get email and check account verification status
$email = strtolower(trim((string)($_GET['email'] ?? $_POST['email'] ?? '')));

$u = q(
    "SELECT * FROM users
     WHERE email=? AND role='customer'
     AND verified=0 AND status='active'",
    [$email]
)->fetch();

if (!$u) {
    flash('info', 'That account is already verified or does not exist. Please sign in.');
    redirect('login.php');
}

$err = null;

// Handle verification and OTP resend
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    if (post('do') === 'resend') {
        $last = q(
            'SELECT created_at FROM email_verifications WHERE user_id=?',
            [$u['id']]
        )->fetchColumn();

        if ($last && time() - strtotime($last) < 60) {
            $err = 'Please wait a minute before asking for another code.';
        } else {
            issue_otp($u);
            redirect('verify.php?email=' . urlencode($email));
        }
    } else {
        $code = preg_replace('/\D/', '', post('code'));

        $err = strlen($code) === 6
            ? check_otp((int)$u['id'], $code)
            : 'Enter the 6-digit code.';

        if (!$err) {
            session_regenerate_id(true);

            $_SESSION['user'] = [
                'id' => $u['id'],
                'name' => $u['name'],
                'email' => $u['email'],
                'role' => 'customer',
                'branch_id' => null
            ];

            log_action('email_verified', $u['email']);
            flash('success', 'Email verified. Welcome to Ku Chí Tea!');
            redirect('index.php');
        }
    }
}

// Display verification page
$title = 'Verify your email';
include __DIR__ . '/includes/header.php';
?>

<div class="container auth-wrap">
    <div class="panel auth-card text-center">
        <i class="bi bi-envelope-check fs-1 text-caramel"></i>

        <h1 class="h3 my-2">Check your email</h1>

        <p class="text-secondary">
            We sent a 6-digit code to
            <b class="text-light"><?= e($email) ?></b>.
            It expires in 10 minutes.
        </p>

        <?php if ($err): ?>
            <div class="alert alert-danger" role="alert">
                <?= e($err) ?>
            </div>
        <?php endif; ?>

        <form method="post">
            <?= legacy_legacy_legacy_csrf_field() ?>
            <input type="hidden" name="email" value="<?= e($email) ?>">

            <input
                class="form-control code-input mb-3"
                name="code"
                inputmode="numeric"
                maxlength="6"
                autocomplete="one-time-code"
                placeholder="000000"
                aria-label="Verification code"
                required
                autofocus
            >

            <button class="btn btn-primary w-100">
                Verify and continue
            </button>
        </form>

        <form method="post" class="mt-3">
            <?= legacy_legacy_legacy_csrf_field() ?>
            <input type="hidden" name="email" value="<?= e($email) ?>">
            <input type="hidden" name="do" value="resend">

            <button class="btn btn-link">Send a new code</button>
        </form>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
