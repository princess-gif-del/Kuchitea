<?php
// Load required files
require_once __DIR__ . '/../includes/bootstrap.php';

// Start admin portal and log out
portal_start('admin');
do_logout('admin/login.php');