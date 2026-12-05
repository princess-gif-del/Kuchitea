<?php
require_once __DIR__ . '/includes/bootstrap.php';

// Initialize customer portal
portal_start('customer');

// Log out and redirect to homepage
do_logout('index.php');
