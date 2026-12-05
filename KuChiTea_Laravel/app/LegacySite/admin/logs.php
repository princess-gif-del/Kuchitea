<?php
// Load required files
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/admin_nav.php';
require_once __DIR__ . '/../includes/portal_layout.php';

portal_start('admin');

// Check admin access and branch scope
$user = require_admin_scope(['admin']);
$myB = (int)$user['branch_id'];

// Get filter values
$f = [
    'q' => trim($_GET['q'] ?? ''),
    'action' => $_GET['action'] ?? '',
    'role' => $_GET['role'] ?? '',
    'from' => $_GET['from'] ?? '',
    'to' => $_GET['to'] ?? ''
];

// Build query conditions
$w = ['branch_id=?'];
$p = [$myB];

if ($f['q'] !== '') {
    $w[] = '(user_name LIKE ? OR details LIKE ?)';
    $p[] = '%' . $f['q'] . '%';
    $p[] = '%' . $f['q'] . '%';
}

if ($f['action'] !== '') {
    $w[] = 'action=?';
    $p[] = $f['action'];
}

if ($f['role'] !== '') {
    $w[] = 'role=?';
    $p[] = $f['role'];
}

if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['from'])) {
    $w[] = 'DATE(created_at)>=?';
    $p[] = $f['from'];
}

if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['to'])) {
    $w[] = 'DATE(created_at)<=?';
    $p[] = $f['to'];
}

$where = implode(' AND ', $w);

// Get total records and pagination
$total = (int)q(
    "SELECT COUNT(*) FROM activity_logs WHERE $where",
    $p
)->fetchColumn();

$per = 50;
$page = max(1, (int)($_GET['page'] ?? 1));
$pages = max(1, (int)ceil($total / $per));

// Get activity logs
$rows = q(
    "SELECT * FROM activity_logs WHERE $where ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per),
    $p
)->fetchAll();

// Get available actions for the selected branch
$actions = q(
    'SELECT DISTINCT action FROM activity_logs WHERE branch_id=? ORDER BY action',
    [$myB]
)->fetchAll(PDO::FETCH_COLUMN);

// Build pagination links
$qs = fn($pg) => '?' . http_build_query(array_merge($f, ['page' => $pg]));

portal_head('Branch logs', 'logs.php', admin_nav($user));
?>

<!-- Page heading -->
<h1 class="h3">Branch logs</h1>
<p class="text-secondary">
    Sign-ins, order changes and admin actions of this branch.
    <?= number_format($total) ?> entries match.
</p>

<!-- Filters -->
<form class="row g-2 align-items-end mb-4" method="get">
    <div class="col-md-3">
        <label class="form-label" for="q">Search</label>
        <input
            class="form-control"
            id="q"
            name="q"
            value="<?= e($f['q']) ?>"
            placeholder="Name or details"
        >
    </div>

    <div class="col-6 col-md-2">
        <label class="form-label" for="action">Action</label>
        <select class="form-select" id="action" name="action">
            <option value="">All</option>
            <?php foreach ($actions as $a): ?>
                <option <?= $f['action'] === $a ? 'selected' : '' ?>>
                    <?= e($a) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="col-6 col-md-2">
        <label class="form-label" for="role">Role</label>
        <select class="form-select" id="role" name="role">
            <option value="">All</option>
            <?php foreach (['guest', 'staff', 'admin'] as $r): ?>
                <option <?= $f['role'] === $r ? 'selected' : '' ?>>
                    <?= e($r) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="col-6 col-md-2">
        <label class="form-label" for="from">From</label>
        <input
            class="form-control"
            type="date"
            id="from"
            name="from"
            value="<?= e($f['from']) ?>"
        >
    </div>

    <div class="col-6 col-md-2">
        <label class="form-label" for="to">To</label>
        <input
            class="form-control"
            type="date"
            id="to"
            name="to"
            value="<?= e($f['to']) ?>"
        >
    </div>

    <div class="col-auto">
        <button class="btn btn-primary">Filter</button>
    </div>
</form>

<!-- Activity logs table -->
<div class="panel">
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
            <thead>
                <tr>
                    <th>When</th>
                    <th>Who</th>
                    <th>Role</th>
                    <th>Action</th>
                    <th>Details</th>
                    <th>IP</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td class="text-nowrap">
                            <?= e(date('M j, g:i:s A', strtotime($r['created_at']))) ?>
                        </td>
                        <td><?= e($r['user_name']) ?></td>
                        <td>
                            <span class="badge badge-soft">
                                <?= e($r['role']) ?>
                            </span>
                        </td>
                        <td><?= e($r['action']) ?></td>
                        <td class="text-secondary">
                            <?= e($r['details']) ?>
                        </td>
                        <td class="text-secondary small">
                            <?= e($r['ip']) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="6" class="text-secondary">
                            No log entries match.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Pagination -->
<?php if ($pages > 1): ?>
    <nav class="mt-3 d-flex gap-2 align-items-center">
        <a
            class="btn btn-soft btn-sm <?= $page <= 1 ? 'disabled' : '' ?>"
            href="<?= e($qs($page - 1)) ?>"
        >
            Newer
        </a>

        <span class="text-secondary small">
            Page <?= $page ?> of <?= $pages ?>
        </span>

        <a
            class="btn btn-soft btn-sm <?= $page >= $pages ? 'disabled' : '' ?>"
            href="<?= e($qs($page + 1)) ?>"
        >
            Older
        </a>
    </nav>
<?php endif; ?>

<?php portal_foot(); ?>