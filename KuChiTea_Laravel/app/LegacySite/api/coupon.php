<?php
// Check a coupon code (open to every visitor: there are no customer accounts)
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/orders.php';

$sub = (float)($_GET['subtotal'] ?? 0);
$code = (string)($_GET['code'] ?? '');
$branch = (int)($_GET['branch'] ?? 0);

json_out(coupon_check($code, $sub, $branch));
