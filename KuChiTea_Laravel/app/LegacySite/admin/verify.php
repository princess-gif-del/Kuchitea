<?php
// First-time sign-in: identity verification (valid ID + OCR + face registration + face match).
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/portal_layout.php';
require_once __DIR__ . '/../includes/idv_view.php';

portal_start('admin');
idv_page('admin', 'admin/login.php');
