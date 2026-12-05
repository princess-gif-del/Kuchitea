
<?php

// Shared layout for staff and admin portals
// Set $title, $active, and $nav before calling portal_head().

function portal_head(string $title, string $active, array $nav): void {
    $u = me();
    $portal = $GLOBALS['PORTAL'];
    ?>

    <!doctype html>
    <html lang="en" data-bs-theme="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>
            <?= e($title) ?> · Ku Chí Tea
            <?= $portal === 'staff' ? 'Staff' : 'Admin' ?>
        </title>

        <link
            href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@500;700;800&family=Figtree:wght@400;500;600;700&display=swap"
            rel="stylesheet"
        >

        <link
            href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
            rel="stylesheet"
        >

        <link
            href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
            rel="stylesheet"
        >

        <link
             href="<?= e(legacy_asset('assets/css/app.css')) ?>"
             rel="stylesheet"
>
    </head>

    <body>
        <div class="dash">

            <aside class="side no-print">
                <img
                    src="<?= e(legacy_asset('assets/img/logo.png')) ?>"
                    alt="Ku Chí Tea"
                >

                <div class="text-center small text-secondary mb-3">
                    <?= $u['role'] === 'owner'
                        ? 'Owner'
                        : ($u['role'] === 'admin' ? 'Administrator' : 'Staff') ?>
                </div>

                <nav class="nav flex-column gap-1">
                    <?php foreach ($nav as $file => [$icon, $label]): ?>
                        <a
                            class="nav-link <?= $file === $active ? 'active' : '' ?>"
                            href="<?= e(url(($portal === 'staff' ? 'staff/' : 'admin/') . $file)) ?>"
                        >
                            <i class="bi bi-<?= e($icon) ?>"></i>
                            <?= e($label) ?>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <hr style="border-color:var(--line)">

                <div class="small px-2 mb-2">
                    <div class="text-truncate">
                        <b><?= e($u['name']) ?></b>
                    </div>

                    <div class="text-secondary text-truncate">
                        <?= e($u['email']) ?>
                    </div>
                </div>

                <a
                    class="btn btn-soft btn-sm w-100"
                    href="<?= e(url(($portal === 'staff' ? 'staff/' : 'admin/') . 'logout.php')) ?>"
                >
                    <i class="bi bi-box-arrow-left"></i>
                    Sign out
                </a>
            </aside>

            <main class="main">

                <?php foreach (flash() as [$t, $m]): ?>
                    <div class="alert alert-<?= e($t) ?>" role="alert">
                        <?= e($m) ?>
                    </div>
                <?php endforeach; ?>

<?php
}

function portal_foot(string $script = ''): void {
    ?>

            </main>
        </div>

        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

        <?= $script ?>
    </body>
    </html>

<?php
}


function login_page(
    string $portal,
    string $heading,
    string $blurb,
    string $home,
    ?array $switch = null
): void {
    $err = null;
    $email = '';

    if (me() && in_array(me()['role'], PORTAL_ROLES[$portal], true)) {
        legacy_redirect($home);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = strtolower(post('email'));

        if (!csrf_ok()) {
            $err = 'Your session expired. Please try again.';
        } elseif (!captcha_ok()) {
            $err = captcha_error();
        } elseif (
            !filter_var($email, FILTER_VALIDATE_EMAIL)
            || post('password') === ''
        ) {
            $err = 'Enter your email and password.';
        } else {
            $next = safe_next($_GET['next'] ?? '', $home);

            $r = attempt_login(
                $email,
                (string)($_POST['password'] ?? ''),
                $portal,
                true,
                $next
            );

            if (!empty($r['ok'])) {
                if (!empty($r['pending'])) {
                    legacy_redirect($portal . '/face.php');
                }

                legacy_redirect($next);
            }

            $err = $r['error'] ?? 'Wrong email or password.';
        }
    }

    $title = $heading;
    include __DIR__ . '/header.php';
    ?>

    <div class="container auth-wrap">
        <div class="panel auth-card">

            <img
                src="<?= e(legacy_asset('assets/img/logo.png')) ?>"
                alt="Ku Chí Tea"
                style="height:84px;display:block;margin:0 auto 1rem"
            >

            <h1 class="h4 text-center">
                <?= e($heading) ?>
            </h1>

            <?php if ($err): ?>
                <div class="alert alert-danger" role="alert">
                    <?= e($err) ?>
                </div>
            <?php endif; ?>

            <form method="post" novalidate>
                <?= legacy_legacy_legacy_csrf_field() ?>

                <div class="mb-3">
                    <label class="form-label" for="email">
                        Email
                    </label>

                    <input
                        class="form-control"
                        type="email"
                        id="email"
                        name="email"
                        value="<?= e($email) ?>"
                        required
                        autofocus
                    >
                </div>

                <div class="mb-3">
                    <label class="form-label" for="password">
                        Password
                    </label>

                    <div class="input-group">
                        <input
                            class="form-control"
                            type="password"
                            id="password"
                            name="password"
                            required
                        >

                        <button
                            class="btn btn-soft"
                            type="button"
                            id="togglePassword"
                            aria-label="Show password"
                            aria-pressed="false"
                        >
                            <i class="bi bi-eye" id="togglePasswordIcon"></i>
                        </button>
                    </div>
                </div>

                <div class="mb-3">
                    <?= captcha_html() ?>
                </div>

                <button class="btn btn-primary w-100">
                    Continue
                </button>
            </form>

            <script>
                (function () {
                    var input = document.getElementById('password');
                    var btn = document.getElementById('togglePassword');
                    var icon = document.getElementById('togglePasswordIcon');

                    btn.addEventListener('click', function () {
                        var show = input.type === 'password';

                        input.type = show ? 'text' : 'password';
                        icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
                        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
                    });
                })();
            </script>

            <div class="auth-alt">
                <?php if ($switch): ?>
                    <a class="btn btn-outline-light btn-sm auth-switch" href="<?= e(url($switch['url'])) ?>">
                        <i class="bi bi-person-badge" aria-hidden="true"></i>
                        <?= e(preg_replace('/\s*→\s*$/u', '', $switch['label'])) ?>
                    </a>
                <?php endif; ?>

                <a class="auth-back" href="<?= e(url('index.php')) ?>">
                    <i class="bi bi-house-door" aria-hidden="true"></i>
                    Back to the website
                </a>
            </div>

        </div>
    </div>

    <?php
    include __DIR__ . '/footer.php';
}
