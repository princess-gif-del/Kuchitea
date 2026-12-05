<?php
// Step 3 of the sign-in (after email + password + reCAPTCHA): face recognition.
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/portal_layout.php';
require_once __DIR__ . '/../includes/face_login.php';

portal_start('admin');
face_login_page('admin', 'admin/login.php', 'admin/index.php');
