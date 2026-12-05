<?php

// Order rules shared by checkout, staff and customer pages

// Available sugar and ice options
const SUGAR_LEVELS = [
    '100% sugar',
    '70% sugar',
    '50% sugar',
    '30% sugar',
    'No sugar'
];

const ICE_LEVELS = [
    'Regular ice',
    'Less ice',
    'No ice',
    'Hot'
];

/* Add-ons the customer can pick at checkout.
   key => [name, price per unit, 1 = for drinks / 0 = for food].
   To change an add-on, edit its name or price here. */
const ADDONS = [
    'pearls'      => ['Pearls',        15, 1],
    'nata'        => ['Nata de coco',  15, 1],
    'cream_cheese'=> ['Cream cheese',  25, 1],
    'espresso'    => ['Espresso shot', 30, 1],
    'extra_rice'  => ['Extra rice',    25, 0],
    'egg'         => ['Fried egg',     20, 0],
    'cheese_dip'  => ['Cheese dip',    15, 0],
    'extra_sauce' => ['Extra sauce',   10, 0],
];

// Most of one add-on that can be added to a single item
const MAX_ADDON_QTY = 5;

// Add-ons that apply to drinks (1) or food (0), for the checkout page
function addons_for(int $drink): array {
    $out = [];

    foreach (ADDONS as $k => $a) {
        if ((int)$a[2] === $drink) {
            $out[] = ['k' => $k, 'n' => $a[0], 'p' => $a[1]];
        }
    }

    return $out;
}

/* Sizes are stored as text, e.g. "S=79,M=89,L=99"
   or "Solo=129,Barkada Pack=249".
   Returns [['l' => 'M', 'p' => 89.0], ...].
   Empty array = the item has no sizes. */

// Convert stored size information into an array
function parse_sizes(?string $s): array {
    $out = [];

    foreach (explode(',', (string)$s) as $part) {
        if (!preg_match('/^\s*([A-Za-z0-9 ]{1,20}?)\s*=\s*(\d{1,4}(?:\.\d{1,2})?)\s*$/', $part, $m)) {
            continue;
        }

        $out[] = [
            'l' => trim($m[1]),
            'p' => (float)$m[2]
        ];
    }

    return $out;
}

// Get the default size index
function default_size_index(array $sizes): int {
    foreach ($sizes as $i => $z) {
        if ($z['l'] === 'M') {
            return $i;
        }
    }

    return 0;
}

// Allowed order status transitions
const NEXT_STATUS = [
    'pending' => ['accepted', 'cancelled'],
    'accepted' => ['preparing', 'cancelled'],
    'preparing' => ['ready'],
    'ready' => ['completed']
];

/* Re-price a cart from the database.
   Never trust prices sent by the browser. */

// Validate cart items and calculate order total
function price_cart(
    int $branchId,
    array $cart
): array {
    $items = [];
    $sub = 0;

    foreach ($cart as $row) {
        $pid = (int)($row['pid'] ?? 0);
        $qty = max(1, min(20, (int)($row['qty'] ?? 1)));

        // Get product and branch-specific price
        $p = q(
            "SELECT
                p.*,
                c.is_drink,
                COALESCE(bp.price, p.price) AS eff_price,
                (
                    SELECT COUNT(*)
                    FROM branch_product_off o
                    WHERE o.product_id=p.id
                      AND o.branch_id=?
                ) AS off
             FROM products p
             LEFT JOIN categories c ON c.id=p.category_id
             LEFT JOIN branch_products bp
                ON bp.product_id=p.id
                AND bp.branch_id=?
             WHERE p.id=?
               AND p.active=1
               AND (p.branch_id IS NULL OR p.branch_id=?)
               AND COALESCE(bp.hidden,0)=0",
            [$branchId, $branchId, $pid, $branchId]
        )->fetch();

        if (!$p) {
            return [
                'error' => 'An item in your cart is no longer on the menu. Please review your cart.'
            ];
        }

        if ($p['off']) {
            return [
                'error' => $p['name'] . ' is sold out at this branch. Please remove it from your cart.'
            ];
        }

        // Get selected product size and price
        $unit = (float)$p['eff_price'];
        $parts = [];
        $sizes = parse_sizes($p['sizes'] ?? null);

        if ($sizes) {
            // Branch price changes shift every size by the same amount
            $pick = null;

            foreach ($sizes as $z) {
                if ($z['l'] === (string)($row['size'] ?? '')) {
                    $pick = $z;
                }
            }

            $pick = $pick ?? $sizes[default_size_index($sizes)];

            $unit = $pick['p'] + (
                (float)$p['eff_price'] - (float)$p['price']
            );

            $parts[] = $pick['l'];
        }

        // Add drink customization options
        if ($p['is_drink']) {
            if (in_array($row['sugar'] ?? '', SUGAR_LEVELS, true)) {
                $parts[] = $row['sugar'];
            }

            if (in_array($row['ice'] ?? '', ICE_LEVELS, true)) {
                $parts[] = $row['ice'];
            }
        }

        // Add-ons (re-priced here, never trusted from the browser)
        $picked = [];
        $addonSum = 0;

        // Add-ons arrive as {key: quantity}, e.g. {"pearls": 2}
        $want = is_array($row['addons'] ?? null) ? $row['addons'] : [];

        foreach ($want as $k => $n) {
            $n = max(0, min(MAX_ADDON_QTY, (int)$n));

            if (
                $n > 0
                && is_string($k)
                && isset(ADDONS[$k])
                && (int)ADDONS[$k][2] === (int)$p['is_drink']
            ) {
                $picked[$k] = [
                    'name' => ADDONS[$k][0],
                    'price' => (float)ADDONS[$k][1],
                    'qty' => $n
                ];
                $addonSum += ADDONS[$k][1] * $n;
                $parts[] = '+ ' . ($n > 1 ? $n . '× ' : '') . ADDONS[$k][0];
            }
        }

        $unit += $addonSum;

        $opt = $parts ? implode(', ', $parts) : null;

        // Add item to the order
        $items[] = [
            'pid' => $p['id'],
            'name' => $p['name'],
            'price' => $unit,
            'qty' => $qty,
            'opt' => $opt,
            'addons' => array_values($picked),
            'drink' => (int)$p['is_drink']
        ];

        $sub += $unit * $qty;
    }

    if (!$items) {
        return ['error' => 'Your cart is empty.'];
    }

    // Return final order details
    return [
        'items' => $items,
        'subtotal' => $sub,
        'total' => $sub
    ];
}

/* Save a new order and its items.
   No customer account: the order gets a tracking number instead.
   Returns ['id' => ..., 'order_no' => ..., 'track' => tracking number]. */
function place_order(
    int $branchId,
    array $priced,
    string $notes,
    string $customerName = ''
): array {
    $pdo = pdo();
    $pdo->beginTransaction();

    try {
        // Generate queue number for the branch
        $queue = (int)q(
            'SELECT COALESCE(MAX(queue_no),0)+1
             FROM orders
             WHERE branch_id=?
               AND DATE(created_at)=CURDATE()
             FOR UPDATE',
            [$branchId]
        )->fetchColumn();

        $no = sprintf('KC%s-%d-%03d', date('ymd'), $branchId, $queue);
        $track = new_track_code();

        // Insert order record
        q(
            'INSERT INTO orders(
                order_no,track_code,customer_name,branch_id,queue_no,
                subtotal,total,notes
            ) VALUES(?,?,?,?,?,?,?,?)',
            [
                $no,
                $track,
                mb_substr($customerName, 0, 60) ?: null,
                $branchId,
                $queue,
                $priced['subtotal'],
                $priced['total'],
                mb_substr($notes, 0, 200) ?: null
            ]
        );

        $oid = (int)$pdo->lastInsertId();

        // Insert order items
        foreach ($priced['items'] as $i) {
            q(
                'INSERT INTO order_items(
                    order_id,product_id,name,options,price,qty,is_drink
                ) VALUES(?,?,?,?,?,?,?)',
                [
                    $oid,
                    $i['pid'],
                    $i['name'],
                    $i['opt'],
                    $i['price'],
                    $i['qty'],
                    $i['drink']
                ]
            );

            // Save the add-ons picked for this line
            $iid = (int)$pdo->lastInsertId();

            foreach ($i['addons'] as $a) {
                q(
                    'INSERT INTO order_item_addons(order_item_id,name,price,qty) VALUES(?,?,?,?)',
                    [$iid, $a['name'], $a['price'], $a['qty']]
                );
            }
        }

        $pdo->commit();

        return ['id' => $oid, 'order_no' => $no, 'track' => $track];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/* Move an order to a new status.
   Returns an error string or null. */

// Update order status
function set_order_status(
    int $orderId,
    string $new,
    ?int $onlyBranch = null
): ?string {
    $o = q(
        'SELECT * FROM orders WHERE id=?',
        [$orderId]
    )->fetch();

    // Check the order exists and belongs to the branch (staff only)
    if (
        !$o
        || ($onlyBranch && $o['branch_id'] != $onlyBranch)
    ) {
        return 'Order not found.';
    }

    // Validate status transition
    if (!in_array($new, NEXT_STATUS[$o['status']] ?? [], true)) {
        return 'That status change is not allowed for this order.';
    }

    $pdo = pdo();
    $pdo->beginTransaction();

    // Update order status. Payment starts the queue.
    $set = 'status=?, completed_at=' . ($new === 'completed' ? 'NOW()' : 'NULL');
    $args = [$new];

    if ($new === 'accepted') {
        $set .= ', paid_at=NOW()';   // the queue starts when staff accept the paid order
    }
    if ($new === 'preparing') {
        $set .= ', started_at=NOW()';
    }

    $args[] = $orderId;
    q('UPDATE orders SET ' . $set . ' WHERE id=?', $args);

    $pdo->commit();

    // Record order status activity
    log_action(
        'order_' . $new,
        $o['order_no'] . ' → ' . $new,
        null,
        (int)$o['branch_id']
    );

    return null;
}