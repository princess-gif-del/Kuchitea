<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/portal_layout.php';
portal_start('staff');
login_page(
    'staff',
    'Staff sign in',
    'Manage your branch’s orders and stock.',
    'staff/index.php',
    ['label' => 'Admin or owner? Sign in here →', 'url' => 'admin/login.php']
);