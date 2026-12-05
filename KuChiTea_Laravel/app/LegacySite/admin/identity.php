<?php
// Load required files
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/idv.php';
require_once __DIR__ . '/../includes/admin_nav.php';
require_once __DIR__ . '/../includes/portal_layout.php';

portal_start('admin');

// Administrators and the owner can view the records.
$user = require_admin_scope(['admin', 'owner']);

idv_ensure_table();
require_once __DIR__ . '/../includes/face_login.php';
face_login_ensure_column();

// Filters
$status = (string)($_GET['status'] ?? '');
$qtext  = trim((string)($_GET['q'] ?? ''));
$valid  = ['started', 'scan_failed', 'face_failed', 'verified', 'cancelled'];

$w = [];
$p = [];

if (in_array($status, $valid, true)) {
    $w[] = 'status=?';
    $p[] = $status;
}
if ($qtext !== '') {
    $w[] = "(full_name LIKE ? OR id_number_masked LIKE ? OR CONCAT('IDV-', LPAD(id,5,'0')) LIKE ?)";
    $p[] = '%' . $qtext . '%';
    $p[] = '%' . $qtext . '%';
    $p[] = '%' . $qtext . '%';
}
// A branch administrator only sees the records of the people in their own branch. The owner sees everyone.
if ($user['role'] === 'admin') {
    $w[] = 'user_id IN (SELECT id FROM users WHERE branch_id=?)';
    $p[] = (int)$user['branch_id'];
}
$where = $w ? implode(' AND ', $w) : '1';

// Totals per status (for the small summary cards)
$counts = array_fill_keys($valid, 0);
$cw = $user['role'] === 'admin' ? ' WHERE user_id IN (SELECT id FROM users WHERE branch_id=' . (int)$user['branch_id'] . ')' : '';
foreach (q('SELECT status, COUNT(*) c FROM identity_verifications' . $cw . ' GROUP BY status')->fetchAll() as $r) {
    $counts[$r['status']] = (int)$r['c'];
}
$all = array_sum($counts);

// Pagination
$per   = 25;
$total = (int)q("SELECT COUNT(*) FROM identity_verifications WHERE $where", $p)->fetchColumn();
$page  = max(1, (int)($_GET['page'] ?? 1));
$pages = max(1, (int)ceil($total / $per));

$rows = q(
    "SELECT v.*, (SELECT name FROM users WHERE id=v.user_id) AS acct_name, (SELECT email FROM users WHERE id=v.user_id) AS acct_email, (SELECT role FROM users WHERE id=v.user_id) AS acct_role FROM identity_verifications v WHERE $where ORDER BY v.id DESC LIMIT $per OFFSET " . (($page - 1) * $per),
    $p
)->fetchAll();

$qs = fn($pg) => '?' . http_build_query(['status' => $status, 'q' => $qtext, 'page' => $pg]);

$badge = [
    'verified'    => 'success',
    'started'     => 'secondary',
    'scan_failed' => 'danger',
    'face_failed' => 'danger',
    'cancelled'   => 'secondary',
];
$label = [
    'verified'    => 'Verified',
    'started'     => 'In progress',
    'scan_failed' => 'ID scan failed',
    'face_failed' => 'Face mismatch',
    'cancelled'   => 'Cancelled',
];

portal_head('Identity checks', 'identity.php', admin_nav($user));
?>

<h1 class="h3">Identity checks</h1>
<p class="text-secondary">
    First-time identity verification (valid ID + face recognition) of staff, administrators and the owner.
    ID numbers are masked and no photos are kept. <?= $user['role'] === 'admin' ? 'You see your branch only.' : 'You see all branches.' ?>
    <?= number_format($total) ?> record<?= $total === 1 ? '' : 's' ?> match.
</p>

<!-- Summary -->
<div class="row g-2 mb-4">
    <div class="col-6 col-md-3"><div class="panel p-3"><div class="text-secondary small">All attempts</div><div class="h4 mb-0"><?= number_format($all) ?></div></div></div>
    <div class="col-6 col-md-3"><div class="panel p-3"><div class="text-secondary small">Verified</div><div class="h4 mb-0 text-success"><?= number_format($counts['verified']) ?></div></div></div>
    <div class="col-6 col-md-3"><div class="panel p-3"><div class="text-secondary small">ID scan failed</div><div class="h4 mb-0"><?= number_format($counts['scan_failed']) ?></div></div></div>
    <div class="col-6 col-md-3"><div class="panel p-3"><div class="text-secondary small">Face mismatch</div><div class="h4 mb-0"><?= number_format($counts['face_failed']) ?></div></div></div>
</div>

<!-- Filters -->
<form class="row g-2 align-items-end mb-3" method="get">
    <div class="col-md-4">
        <label class="form-label" for="q">Search</label>
        <input class="form-control" id="q" name="q" value="<?= e($qtext) ?>" placeholder="Name, reference or last 4 of ID">
    </div>
    <div class="col-6 col-md-3">
        <label class="form-label" for="status">Result</label>
        <select class="form-select" id="status" name="status">
            <option value="">All</option>
            <?php foreach ($valid as $v): ?>
                <option value="<?= e($v) ?>" <?= $status === $v ? 'selected' : '' ?>><?= e($label[$v]) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-6 col-md-2">
        <button class="btn btn-primary w-100">Filter</button>
    </div>
</form>

<div class="panel p-0">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Account</th>
                    <th>When</th>
                    <th>Result</th>
                    <th>ID type</th>
                    <th>Name</th>
                    <th>Age</th>
                    <th>ID number</th>
                    <th>Tries (ID / face)</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="9" class="text-center text-secondary py-4">No verification records yet.</td></tr>
            <?php endif; ?>

            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="text-nowrap">IDV-<?= str_pad((string)$r['id'], 5, '0', STR_PAD_LEFT) ?></td>
                    <td class="small">
                        <?= e($r['acct_name'] ?? '—') ?>
                        <?php if (!empty($r['acct_email'])): ?>
                            <div class="text-secondary"><?= e($r['acct_email']) ?> · <?= e(ucfirst((string)$r['acct_role'])) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-nowrap small"><?= e(date('M j, Y g:i A', strtotime($r['created_at']))) ?></td>
                    <td>
                        <span class="badge text-bg-<?= e($badge[$r['status']] ?? 'secondary') ?>"><?= e($label[$r['status']] ?? $r['status']) ?></span>
                        <?php if ($r['user_edited']): ?>
                            <span class="badge text-bg-warning" title="The person corrected the details read from the ID">edited</span>
                        <?php endif; ?>
                        <?php if ($r['fail_reason']): ?>
                            <div class="small text-secondary"><?= e($r['fail_reason']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="small">
                        <?= e(IDV_TYPES[$r['id_type']] ?? $r['id_type']) ?>
                        <?php if (!idv_is_government((string)$r['id_type'])): ?>
                            <div class="text-warning">not government-issued</div>
                        <?php endif; ?>
                    </td>
                    <td><?= e($r['full_name'] ?? '—') ?></td>
                    <td><?= $r['age'] !== null ? (int)$r['age'] : '—' ?></td>
                    <td class="text-nowrap"><?= e($r['id_number_masked'] ?? '—') ?></td>
                    <td><?= (int)$r['scan_attempts'] ?> / <?= (int)$r['face_attempts'] ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($pages > 1): ?>
    <nav class="mt-3 d-flex gap-2 align-items-center">
        <a class="btn btn-soft btn-sm <?= $page <= 1 ? 'disabled' : '' ?>" href="<?= e($qs($page - 1)) ?>">Newer</a>
        <span class="text-secondary small">Page <?= $page ?> of <?= $pages ?></span>
        <a class="btn btn-soft btn-sm <?= $page >= $pages ? 'disabled' : '' ?>" href="<?= e($qs($page + 1)) ?>">Older</a>
    </nav>
<?php endif; ?>

<p class="small text-secondary mt-4 mb-0">
    A "Verified" result means the ID text was readable and the face matched the ID photo. It does not prove the ID is genuine.
</p>

<?php portal_foot(); ?>
