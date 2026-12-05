<?php
// Load required files
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/portal_layout.php';

// Display the admin login page
portal_start('admin');
login_page(
    'admin',
    'Admin & owner sign in',
    'Branch sales records, reports and system management.',
    'admin/index.php',
    ['label' => 'Staff? Sign in here →', 'url' => 'staff/login.php']
);