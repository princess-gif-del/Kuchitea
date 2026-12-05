<?php

// Generate navigation menu based on user role
function admin_nav(array $u): array {
    if ($u['role'] === 'admin') {
        // Branch administrator menu
        return [
            'products.php' => ['cup-straw', 'Menu & prices'],
            'users.php' => ['people', 'Branch users'],
            'branches.php' => ['shop', 'My branch'],
            'index.php' => ['speedometer2', 'Branch sales records'],
            'reports.php' => ['file-earmark-bar-graph', 'Branch sales reports'],
            'logs.php' => ['clock-history', 'Branch logs'],
        ];
    }

    // Owner menu
    return [
        'index.php' => ['speedometer2', 'Sales dashboard'],
        'reports.php' => ['file-earmark-bar-graph', 'Sales reports']
    ];
}

// Display branch and date filters
function branch_filter_form(
    array $branchList,
    string $from,
    string $to,
    int $branch,
    array $extra = [],
    string $action = '',
    bool $lock = false
): void {
?>
    <form
        class="row g-2 align-items-end mb-4 no-print"
        method="get"
        action="<?= e($action) ?>"
    >
        <?php if ($lock): ?>
            <!-- Branch administrators are limited to their own branch -->
            <div class="col-6 col-md-3">
                <label class="form-label" for="branchLock">Branch</label>

                <input
                    class="form-control"
                    id="branchLock"
                    value="<?= e(array_values(array_filter($branchList, fn($b) => $b['id'] == $branch))[0]['name'] ?? 'Your branch') ?>"
                    disabled
                >

                <input
                    type="hidden"
                    name="branch"
                    value="<?= (int)$branch ?>"
                >
            </div>
        <?php else: ?>
            <!-- Owner can select a branch -->
            <div class="col-6 col-md-3">
                <label class="form-label" for="branch">Branch</label>

                <select class="form-select" id="branch" name="branch">
                    <option value="0">All branches</option>

                    <?php foreach ($branchList as $b): ?>
                        <option
                            value="<?= (int)$b['id'] ?>"
                            <?= $branch == $b['id'] ? 'selected' : '' ?>
                        >
                            <?= e($b['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <!-- Date range filters -->
        <div class="col-6 col-md-2">
            <label class="form-label" for="from">From</label>
            <input
                class="form-control"
                type="date"
                id="from"
                name="from"
                value="<?= e($from) ?>"
            >
        </div>

        <div class="col-6 col-md-2">
            <label class="form-label" for="to">To</label>
            <input
                class="form-control"
                type="date"
                id="to"
                name="to"
                value="<?= e($to) ?>"
            >
        </div>

        <!-- Additional filter fields -->
        <?= implode('', $extra) ?>

        <!-- Apply filters and select date presets -->
        <div class="col-auto d-flex gap-2">
            <button class="btn btn-primary" name="generate" value="1">
                Apply
            </button>

            <?php foreach ([7, 30, 60] as $d): ?>
                <a
                    class="btn btn-soft"
                    href="?branch=<?= $branch ?>&from=<?= date('Y-m-d', strtotime('-' . ($d - 1) . ' days')) ?>&to=<?= date('Y-m-d') ?>"
                >
                    <?= $d ?>d
                </a>
            <?php endforeach; ?>
        </div>
    </form>
<?php
}