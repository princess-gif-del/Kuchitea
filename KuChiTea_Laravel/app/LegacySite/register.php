<?php
require_once __DIR__ . '/includes/bootstrap.php';

// Initialize customer portal
portal_start('customer');

// Redirect logged-in customers
if (me() && me()['role'] === 'customer') {
    redirect('index.php');
}

$err = [];
$v = ['name' => '', 'email' => '', 'phone' => ''];

// Handle registration form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v = [
        'name' => post('name'),
        'email' => strtolower(post('email')),
        'phone' => post('phone')
    ];

    $pw = (string)($_POST['password'] ?? '');

    // Validate registration inputs
    if (!csrf_ok()) {
        $err[] = 'Your session expired. Please try again.';
    }

    if (mb_strlen($v['name']) < 2 || mb_strlen($v['name']) > 60) {
        $err[] = 'Enter your full name (2 to 60 characters).';
    }

    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $err[] = 'Enter a valid email address.';
    }

    if ($v['phone'] !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $v['phone'])) {
        $err[] = 'Phone number can only have digits, spaces, + and -.';
    }

    if (strlen($pw) < 8 || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/[0-9]/', $pw)) {
        $err[] = 'Password needs at least 8 characters with a letter and a number.';
    }

    if ($pw !== (string)($_POST['confirm'] ?? '')) {
        $err[] = 'The two passwords do not match.';
    }

    // Check email availability and register customer
    if (!$err) {
        $ex = q('SELECT * FROM users WHERE email=?', [$v['email']])->fetch();

        if ($ex && ($ex['verified'] || $ex['role'] !== 'customer')) {
            $err[] = 'That email is already registered. Try signing in.';
        } else {
            $ver = REQUIRE_EMAIL_VERIFICATION ? 0 : 1; // No email code needed when verification is disabled

            if ($ex) {
                q(
                    'UPDATE users SET name=?, phone=?, password_hash=?, verified=? WHERE id=?',
                    [
                        $v['name'],
                        $v['phone'] ?: null,
                        password_hash($pw, PASSWORD_DEFAULT),
                        $ver,
                        $ex['id']
                    ]
                );
            } else {
                q(
                    'INSERT INTO users(name,email,phone,password_hash,verified) VALUES(?,?,?,?,?)',
                    [
                        $v['name'],
                        $v['email'],
                        $v['phone'] ?: null,
                        password_hash($pw, PASSWORD_DEFAULT),
                        $ver
                    ]
                );
            }

            // Retrieve registered customer and log activity
            $u = q('SELECT * FROM users WHERE email=?', [$v['email']])->fetch();

            log_action('register', $v['email'], $u);

            // Automatically sign in when email verification is disabled
            if (!REQUIRE_EMAIL_VERIFICATION) {
                session_regenerate_id(true);

                $_SESSION['user'] = [
                    'id' => $u['id'],
                    'name' => $u['name'],
                    'email' => $u['email'],
                    'role' => 'customer',
                    'branch_id' => null
                ];

                flash('success', 'Welcome to Ku Chí Tea, ' . explode(' ', $u['name'])[0] . '!');
                redirect('index.php');
            }

            // Send email verification code
            issue_otp($u);
            redirect('verify.php?email=' . urlencode($v['email']));
        }
    }
}

// Load registration page
$title = 'Join now';
include __DIR__ . '/includes/header.php';
?>

<div class="container auth-wrap">
    <div class="panel auth-card">

        <h1 class="h3 mb-1">Create your account</h1>

        <p class="text-secondary">
            <?= REQUIRE_EMAIL_VERIFICATION
                ? 'We’ll email a 6-digit code to confirm it’s you.'
                : 'Join to order from your favorite branch and collect stickers.' ?>
        </p>

        <!-- Display validation errors -->
        <?php if ($err): ?>
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0 ps-3">
                    <?php foreach ($err as $m): ?>
                        <li><?= e($m) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- Customer registration form -->
        <form method="post" novalidate>
            <?= legacy_legacy_legacy_csrf_field() ?>

            <div class="mb-3">
                <label class="form-label" for="name">Full name</label>
                <input
                    class="form-control"
                    id="name"
                    name="name"
                    value="<?= e($v['name']) ?>"
                    required
                    autocomplete="name"
                >
            </div>

            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input
                    class="form-control"
                    type="email"
                    id="email"
                    name="email"
                    value="<?= e($v['email']) ?>"
                    required
                    autocomplete="email"
                >
            </div>

            <div class="mb-3">
                <label class="form-label" for="phone">
                    Mobile number
                    <span class="text-secondary fw-normal">(optional)</span>
                </label>

                <input
                    class="form-control"
                    id="phone"
                    name="phone"
                    value="<?= e($v['phone']) ?>"
                    autocomplete="tel"
                >
            </div>

            <div class="row g-3 mb-3">

                <div class="col-sm-6">
                    <label class="form-label" for="password">Password</label>
                    <input
                        class="form-control"
                        type="password"
                        id="password"
                        name="password"
                        required
                        autocomplete="new-password"
                    >
                </div>

                <div class="col-sm-6">
                    <label class="form-label" for="confirm">Confirm password</label>
                    <input
                        class="form-control"
                        type="password"
                        id="confirm"
                        name="confirm"
                        required
                        autocomplete="new-password"
                    >
                </div>

            </div>

            <button class="btn btn-primary w-100">
                <?= REQUIRE_EMAIL_VERIFICATION
                    ? 'Send my verification code'
                    : 'Create my account' ?>
            </button>
        </form>

        <!-- Login link -->
        <p class="text-center mt-3 mb-0 text-secondary">
            Already a member?
            <a href="<?= e(url('login.php')) ?>">Sign in</a>
        </p>

    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
