<?php
/* Business analytics: numbers, chart data and plain-English insights.
   Sales = completed orders only. An order becomes a sale when staff mark it completed. */

// Get and validate report filters
function filter_params(): array {
    $to = $_GET['to'] ?? '';
    $from = $_GET['from'] ?? '';

    $okd = fn($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);

    if (!$okd($to)) {
        $to = date('Y-m-d');
    }

    if (!$okd($from)) {
        $from = date('Y-m-d', strtotime($to . ' -29 days'));
    }

    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }

    if ((strtotime($to) - strtotime($from)) / 86400 > 366) {
        $from = date('Y-m-d', strtotime($to . ' -366 days'));
    }

    return [$from, $to, (int)($_GET['branch'] ?? 0)];
}

// Build WHERE clause for completed orders
function sw(string $from, string $to, int $branch, string $a = 'o'): array {
    $sql = "$a.status='completed' AND DATE($a.completed_at) BETWEEN ? AND ?";
    $p = [$from, $to];

    if ($branch) {
        $sql .= " AND $a.branch_id=?";
        $p[] = $branch;
    }

    return [$sql, $p];
}

// Calculate sales totals
function totals(string $from, string $to, int $branch): array {
    [$w, $p] = sw($from, $to, $branch);

    $r = q(
        "SELECT
            COUNT(*) n,
            COALESCE(SUM(o.total),0) rev,
            COALESCE(SUM(o.subtotal),0) gross,
            COALESCE(SUM(o.discount),0) disc
         FROM orders o
         WHERE $w",
        $p
    )->fetch();

    $r['aov'] = $r['n'] ? $r['rev'] / $r['n'] : 0;

    return $r;
}

// Calculate percentage change
function pct_change(float $now, float $before): ?float {
    return $before > 0
        ? round(($now - $before) / $before * 100, 1)
        : null;
}

// Generate analytics and chart data
function analytics(string $from, string $to, int $branch): array {
    [$w, $p] = sw($from, $to, $branch);

    // Calculate current and previous period
    $days = (int)round((strtotime($to) - strtotime($from)) / 86400) + 1;

    $prevTo = date('Y-m-d', strtotime($from . ' -1 day'));
    $prevFrom = date('Y-m-d', strtotime($prevTo . ' -' . ($days - 1) . ' days'));

    $A = [
        'days' => $days,
        'now' => totals($from, $to, $branch),
        'prev' => totals($prevFrom, $prevTo, $branch)
    ];

    // Get daily sales
    $daily = q(
        "SELECT DATE(o.completed_at) d, COUNT(*) n, SUM(o.total) rev
         FROM orders o
         WHERE $w
         GROUP BY d",
        $p
    )->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

    $A['daily'] = [];

    for ($t = strtotime($from); $t <= strtotime($to); $t += 86400) {
        $d = date('Y-m-d', $t);

        $A['daily'][] = [
            'd' => $d,
            'n' => (int)($daily[$d]['n'] ?? 0),
            'rev' => (float)($daily[$d]['rev'] ?? 0)
        ];
    }

    // Group daily sales by week and month
    $A['weekly'] = [];
    $A['monthly'] = [];

    foreach ($A['daily'] as $r) {
        $t = strtotime($r['d']);
        $wk = date('Y-m-d', strtotime('monday this week', $t));
        $mo = date('Y-m', $t);

        $A['weekly'][$wk] = [
            'd' => $wk,
            'n' => ($A['weekly'][$wk]['n'] ?? 0) + $r['n'],
            'rev' => ($A['weekly'][$wk]['rev'] ?? 0) + $r['rev']
        ];

        $A['monthly'][$mo] = [
            'd' => $mo,
            'n' => ($A['monthly'][$mo]['n'] ?? 0) + $r['n'],
            'rev' => ($A['monthly'][$mo]['rev'] ?? 0) + $r['rev']
        ];
    }

    $A['weekly'] = array_values($A['weekly']);
    $A['monthly'] = array_values($A['monthly']);

    // Get sales per branch
    $A['branches'] = q(
        "SELECT b.name, COUNT(*) n, SUM(o.total) rev
         FROM orders o
         JOIN branches b ON b.id=o.branch_id
         WHERE $w
         GROUP BY b.id
         ORDER BY rev DESC",
        $p
    )->fetchAll();

    // Get sales per product category
    $A['cats'] = q(
        "SELECT
            COALESCE(c.name,'Other') name,
            SUM(i.price*i.qty) rev,
            SUM(i.qty) qty
         FROM order_items i
         JOIN orders o ON o.id=i.order_id
         LEFT JOIN products pr ON pr.id=i.product_id
         LEFT JOIN categories c ON c.id=pr.category_id
         WHERE $w
         GROUP BY name
         ORDER BY rev DESC",
        $p
    )->fetchAll();

    // Add-ons sold (revenue is already inside the order totals)
    $A['addons'] = q(
        "SELECT a.name, SUM(a.qty*i.qty) qty, SUM(a.price*a.qty*i.qty) rev
         FROM order_item_addons a
         JOIN order_items i ON i.id=a.order_item_id
         JOIN orders o ON o.id=i.order_id
         WHERE $w
         GROUP BY a.name
         ORDER BY rev DESC",
        $p
    )->fetchAll();

    // Get best-selling products
    $A['products'] = q(
        "SELECT
            i.name,
            SUM(i.qty) qty,
            SUM(i.price*i.qty) rev
         FROM order_items i
         JOIN orders o ON o.id=i.order_id
         WHERE $w
         GROUP BY i.name
         ORDER BY qty DESC",
        $p
    )->fetchAll();

    // Get orders by hour
    $hrs = q(
        "SELECT HOUR(o.created_at) h, COUNT(*) n
         FROM orders o
         WHERE $w
         GROUP BY h",
        $p
    )->fetchAll(PDO::FETCH_KEY_PAIR);

    $A['hours'] = [];

    for ($h = 8; $h <= 22; $h++) {
        $A['hours'][$h] = (int)($hrs[$h] ?? 0);
    }

    // Get sales by day of the week
    $dow = q(
        "SELECT
            DAYOFWEEK(o.created_at) d,
            COUNT(*) n,
            SUM(o.total) rev
         FROM orders o
         WHERE $w
         GROUP BY d",
        $p
    )->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

    $A['dow'] = [];

    foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $i => $nm) {
        $A['dow'][$nm] = [
            'n' => (int)($dow[$i + 1]['n'] ?? 0),
            'rev' => (float)($dow[$i + 1]['rev'] ?? 0)
        ];
    }

    // Count cancelled and placed orders
    $cp = [$from, $to];
    $cw = 'DATE(created_at) BETWEEN ? AND ?';

    if ($branch) {
        $cw .= ' AND branch_id=?';
        $cp[] = $branch;
    }

    $A['cancelled'] = (int)q(
        "SELECT COUNT(*) FROM orders
         WHERE status='cancelled' AND $cw",
        $cp
    )->fetchColumn();

    $A['placed'] = (int)q(
        "SELECT COUNT(*) FROM orders
         WHERE status IN ('completed','cancelled') AND $cw",
        $cp
    )->fetchColumn();

    // Get active products available at the selected branch
    $vis = '';
    $vp = [];

    if ($branch) {
        $vis = ' AND (p.branch_id IS NULL OR p.branch_id=?)
                 AND NOT EXISTS (
                     SELECT 1
                     FROM branch_products bp
                     WHERE bp.product_id=p.id
                       AND bp.branch_id=?
                       AND bp.hidden=1
                 )';

        $vp = [$branch, $branch];
    }

    // Find products with no completed sales
    $A['slow'] = q(
        "SELECT p.name
         FROM products p
         WHERE p.active=1$vis
           AND NOT EXISTS (
               SELECT 1
               FROM order_items i
               JOIN orders o ON o.id=i.order_id
               WHERE i.product_id=p.id
                 AND $w
           )
         ORDER BY p.name
         LIMIT 5",
        array_merge($vp, $p)
    )->fetchAll(PDO::FETCH_COLUMN);

    // Generate business insights
    $A['insights'] = insights($A);

    return $A;
}

// Generate plain-English business insights
function insights(array $A): array {
    $out = [];
    $n = $A['now'];
    $pv = $A['prev'];

    if ($n['n'] == 0) {
        return [[
            'info',
            'No sales in this period',
            'Try a wider date range or another branch. Sales appear here once staff mark orders as completed.'
        ]];
    }

    // Compare current revenue with previous period
    $chg = pct_change((float)$n['rev'], (float)$pv['rev']);

    if ($chg !== null) {
        $out[] = [
            $chg >= 0 ? 'good' : 'warn',
            'Revenue is ' . ($chg >= 0 ? 'up ' : 'down ') . abs($chg) . '% vs the previous ' . $A['days'] . ' days',
            money($n['rev']) . ' this period against ' . money($pv['rev']) . ' before.' .
            ($chg < -5
                ? ' Check which branch or product slipped (see the charts below) and consider a limited-time promo.'
                : ($chg > 5
                    ? ' Keep the momentum: make sure the best-sellers stay in stock.'
                    : ''))
        ];
    }

    // Identify the best-selling product
    if ($A['products']) {
        $top = $A['products'][0];
        $tq = array_sum(array_column($A['products'], 'qty'));

        $out[] = [
            'good',
            $top['name'] . ' is the best seller',
            round($top['qty'] / max(1, $tq) * 100, 1) . '% of all items sold (' . (int)$top['qty'] . ' units). Feature it in the carousel and keep it available at every branch.'
        ];
    }

    // Identify strongest and weakest sales days
    $dw = $A['dow'];
    uasort($dw, fn($a, $b) => $b['rev'] <=> $a['rev']);

    $best = array_key_first($dw);
    $worst = array_key_last($dw);

    if ($dw[$best]['rev'] > 0) {
        $out[] = [
            'info',
            $best . ' is your strongest day, ' . $worst . ' the weakest',
            $worst . ' brings ' . money($dw[$worst]['rev']) . ' vs ' . money($dw[$best]['rev']) . ' on ' . $best . '. A ' . $worst . ' promo could fill the gap.'
        ];
    }

    // Compare branch sales
    if (count($A['branches']) > 1) {
        $b0 = $A['branches'][0];
        $bl = end($A['branches']);
        $share = round($b0['rev'] / max(1, $n['rev']) * 100);

        $out[] = [
            'info',
            $b0['name'] . ' leads with ' . $share . '% of revenue',
            'The weakest branch is ' . $bl['name'] . ' (' . money($bl['rev']) . '). Compare their menu availability and opening hours with the leader.'
        ];
    }

    // Check order cancellation rate
    if ($A['placed'] > 0) {
        $cr = round($A['cancelled'] / $A['placed'] * 100, 1);

        if ($cr > 8) {
            $out[] = [
                'warn',
                'Cancellation rate is ' . $cr . '%',
                $A['cancelled'] . ' orders were cancelled. Check for sold-out items that were still shown as available, or long waiting times.'
            ];
        }
    }

    return $out;
}

// Get report rows grouped by day, week, or month
function report_rows(string $from, string $to, int $branch, string $group): array {
    [$w, $p] = sw($from, $to, $branch);

    $expr = [
        'day' => 'DATE(o.completed_at)',
        'week' => 'DATE_SUB(DATE(o.completed_at), INTERVAL WEEKDAY(o.completed_at) DAY)',
        'month' => "DATE_FORMAT(o.completed_at,'%Y-%m')"
    ][$group] ?? 'DATE(o.completed_at)';

    return q(
        "SELECT
            $expr period,
            COUNT(*) orders,
            SUM(o.subtotal) gross,
            SUM(o.discount) disc,
            SUM(o.total) net
         FROM orders o
         WHERE $w
         GROUP BY period
         ORDER BY period",
        $p
    )->fetchAll();
}

// Format report period labels
function period_label(string $p, string $group): string {
    if ($group === 'month') {
        return date('F Y', strtotime($p . '-01'));
    }

    if ($group === 'week') {
        return 'Week of ' . date('M j, Y', strtotime($p));
    }

    return date('D, M j, Y', strtotime($p));
}