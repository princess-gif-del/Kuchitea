<?php
// Waiting time for one order (found by the private key in its link). Returns no personal data
// and no order status: the pager is the customer's tracking. It only says whether the order is
// paid yet, and then the estimated waiting time.
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';

$key = clean_track_code((string)($_GET['k'] ?? ''));

$o = $key === '' ? false : q(
    'SELECT id,branch_id,status,queue_no,created_at,paid_at,started_at
     FROM orders
     WHERE track_code=?',
    [$key]
)->fetch();

if (!$o) {
    json_out(['error' => 'not found'], 404);
}

$qi = queue_info($o);

json_out([
    'paid' => $qi['paid'],
    'done' => in_array($o['status'], ['ready', 'completed'], true),
    'cancelled' => $o['status'] === 'cancelled',
    'ahead' => $qi['ahead'],
    'eta' => $qi['eta'],
    'eta_min' => $qi['eta_min'],
    'eta_max' => $qi['eta_max']
]);
