
<?php
require_once __DIR__ . '/includes/bootstrap.php';

// Initialize customer portal
portal_start('customer');

// Redirect logged-in customers
if (me() && me()['role'] === 'customer') {
    redirect('index.php');
}

$err = null;
$email = '';

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(post('email'));

    // Validate CSRF token and login inputs
    if (!csrf_ok()) {
        $err = 'Your session expired. Please try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || post('password') === '') {
        $err = 'Enter your email and password.';
    } else {
        // Attempt customer login
        $r = attempt_login($email, (string)($_POST['password'] ?? ''), 'customer');

        if (!empty($r['ok'])) {
            redirect(safe_next($_GET['next'] ?? '', 'index.php'));
        }

        // Send OTP if email is not verified
        if (!empty($r['unverified'])) {
            issue_otp($r['unverified']);
            redirect('verify.php?email=' . urlencode($email));
        }

        $err = $r['error'];
    }
}

// Load page header
$title = 'Sign in';
include __DIR__ . '/includes/header.php';
?>

<div class="container auth-wrap">
    <div class="panel auth-card">

        <h1 class="h3 mb-1">Welcome back</h1>
        <p class="text-secondary">Sign in to order and collect stickers.</p>

        <?php if ($err): ?>
            <div class="alert alert-danger" role="alert">
                <?= e($err) ?>
            </div>
        <?php endif; ?>

        <!-- Customer login form -->
        <form method="post" novalidate>
            <?= legacy_legacy_legacy_csrf_field() ?>

            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input
                    class="form-control"
                    type="email"
                    id="email"
                    name="email"
                    value="<?= e($email) ?>"
                    required
                    autocomplete="email"
                >
            </div>

            <div class="mb-3">
                <label class="form-label" for="password">Password</label>
                <input
                    class="form-control"
                    type="password"
                    id="password"
                    name="password"
                    required
                    autocomplete="current-password"
                >
            </div>

            <button class="btn btn-primary w-100">Sign in</button>
        </form>

        <!-- Registration and staff login links -->
        <p class="text-center mt-3 mb-0 text-secondary">
            New here?
            <a href="<?= e(url('register.php')) ?>">Create an account</a>
        </p>

        <p class="text-center small text-secondary mt-3 pt-3 mb-0"
           style="border-top:1px solid var(--line)">
            Part of the team?
            <a href="<?= e(url('staff/login.php')) ?>">Staff sign in</a>
            &middot;
            <a href="<?= e(url('admin/login.php')) ?>">Admin sign in</a>
        </p>

    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
