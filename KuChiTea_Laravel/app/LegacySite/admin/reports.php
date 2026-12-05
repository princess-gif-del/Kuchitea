<?php
// Load required files
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/analytics.php';
require_once __DIR__ . '/../includes/admin_nav.php';
require_once __DIR__ . '/../includes/portal_layout.php';

portal_start('admin');

// Check admin or owner access
$user = require_admin_scope(['admin', 'owner']);

// Get report filters
[$from, $to, $branch] = filter_params();
$branch = scoped_branch($user, $branch);

// Set report options
$isAdmin = $user['role'] === 'admin';

$group = in_array($_GET['group'] ?? '', ['day', 'week', 'month'], true)
    ? $_GET['group']
    : 'day';

// Get branch and report data
$bl = branches(false);

$bname = $branch
    ? ($bl[array_search($branch, array_column($bl, 'id'))]['name'] ?? 'Branch')
    : 'All branches';

$rows = report_rows($from, $to, $branch, $group);
$A = analytics($from, $to, $branch);
$n = $A['now'];

// Record report generation
if (isset($_GET['generate'])) {
    log_action('report_generated', "$group · $from to $to · $bname");
}

portal_head(
    $user['role'] === 'admin' ? 'Branch sales reports' : 'Sales reports',
    'reports.php',
    admin_nav($user)
);

// Build group filter
$grp = [
    '<div class="col-6 col-md-2"><label class="form-label" for="group">Group by</label><select class="form-select" id="group" name="group">' .
    implode('', array_map(
        fn($g, $l) => '<option value="' . $g . '"' . ($g === $group ? ' selected' : '') . '>' . $l . '</option>',
        ['day', 'week', 'month'],
        ['Day', 'Week', 'Month']
    )) .
    '</select></div>'
];
?>

<!-- Page heading -->
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">
            <?= $user['role'] === 'admin' ? 'Branch sales report' : 'Sales report' ?>
        </h1>

        <div class="text-secondary">
            Generated <?= e(date('M j, Y g:i A')) ?> by <?= e($user['name']) ?>
        </div>
    </div>
</div>

<!-- Report filters -->
<?php branch_filter_form($bl, $from, $to, $branch, $grp, '', $isAdmin); ?>

<!-- Sales summary -->
<div class="panel mb-4">
    <h2 class="h5">
        <?= e($bname) ?> ·
        <?= e(date('M j, Y', strtotime($from))) ?> to
        <?= e(date('M j, Y', strtotime($to))) ?>
    </h2>

    <div class="row g-3 mt-1">
        <div class="col-12 col-md-4">
            <div class="kpi">
                <div class="l">Revenue</div>
                <div class="v"><?= money($n['rev']) ?></div>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="kpi">
                <div class="l">Orders</div>
                <div class="v"><?= number_format($n['n']) ?></div>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="kpi">
                <div class="l">Average order</div>
                <div class="v"><?= money($n['aov']) ?></div>
            </div>
        </div>
    </div>

    <?php $addonRev = array_sum(array_column($A['addons'], 'rev')); ?>
    <p class="small text-secondary mt-3 mb-0">
        Add-ons sales are already included in the revenue above:
        <b class="text-light"><?= money($addonRev) ?></b>
    </p>
</div>

<?php if ($A['addons']): ?>
<!-- Add-ons sold -->
<div class="panel mb-4">
    <h2 class="h6">Add-ons sold</h2>

    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Add-on</th>
                    <th class="text-end">Qty</th>
                    <th class="text-end">Sales</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($A['addons'] as $a): ?>
                    <tr>
                        <td><?= e($a['name']) ?></td>
                        <td class="text-end"><?= (int) $a['qty'] ?></td>
                        <td class="text-end"><?= money($a['rev']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Sales report table -->
<div class="panel mb-4">
    <h2 class="h6">Sales by <?= e($group) ?></h2>

    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Period</th>
                    <th class="text-end">Orders</th>
                    <th class="text-end">Revenue</th>
                    <th class="text-end">Avg order</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><?= e(period_label($r['period'], $group)) ?></td>
                        <td class="text-end"><?= (int)$r['orders'] ?></td>
                        <td class="text-end fw-bold"><?= money($r['net']) ?></td>
                        <td class="text-end">
                            <?= money($r['net'] / max(1, $r['orders'])) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="4" class="text-secondary">
                            No completed orders in this range.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>

            <tfoot>
                <tr class="fw-bold">
                    <td>Total</td>
                    <td class="text-end"><?= (int)$n['n'] ?></td>
                    <td class="text-end"><?= money($n['rev']) ?></td>
                    <td class="text-end"><?= money($n['aov']) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<!-- Branch and product performance -->
<div class="row g-4 mb-4">

    <?php if (!$isAdmin): ?>
        <div class="col-lg-6">
            <div class="panel h-100">
                <h2 class="h6">By branch</h2>

                <div class="table-responsive"><table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Branch</th>
                            <th class="text-end">Orders</th>
                            <th class="text-end">Revenue</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($A['branches'] as $b): ?>
                            <tr>
                                <td><?= e($b['name']) ?></td>
                                <td class="text-end"><?= (int)$b['n'] ?></td>
                                <td class="text-end"><?= money($b['rev']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table></div>
            </div>
        </div>
    <?php endif; ?>

    <div class="<?= $isAdmin ? 'col-12' : 'col-lg-6' ?>">
        <div class="panel h-100">
            <h2 class="h6">Best-selling products</h2>

            <div class="table-responsive"><table class="table mb-0">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th class="text-end">Units</th>
                        <th class="text-end">Item sales</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach (array_slice($A['products'], 0, 10) as $p): ?>
                        <tr>
                            <td><?= e($p['name']) ?></td>
                            <td class="text-end"><?= (int)$p['qty'] ?></td>
                            <td class="text-end"><?= money($p['rev']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
    </div>
</div>

<!-- Insights and recommendations -->
<div class="panel">
    <h2 class="h6 mb-3">Insights and recommendations</h2>

    <?php foreach ($A['insights'] as [$type, $head, $text]): ?>
        <div class="insight <?= e($type) ?>">
            <b><?= e($head) ?></b>
            <span class="text-secondary"><?= e($text) ?></span>
        </div>
    <?php endforeach; ?>
</div>

<?php portal_foot(); ?>