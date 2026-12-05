<?php
// Live status for one order, found by its tracking number. Returns no personal data.
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';

$code = clean_track_code((string)($_GET['code'] ?? ''));

$o = $code === '' ? false : q(
    'SELECT id,branch_id,status,queue_no,created_at,paid_at,started_at
     FROM orders
     WHERE track_code=?',
    [$code]
)->fetch();

if (!$o) {
    json_out(['error' => 'not found'], 404);
}

$qi = queue_info($o);

json_out([
    'status' => $o['status'],
    'label' => status_label($o['status']),
    'paid' => $qi['paid'],
    'ahead' => $qi['ahead']
]);
