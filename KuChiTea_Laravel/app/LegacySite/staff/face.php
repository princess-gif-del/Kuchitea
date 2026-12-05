<?php
// Step 3 of the sign-in (after email + password + reCAPTCHA): face recognition.
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/portal_layout.php';
require_once __DIR__ . '/../includes/face_login.php';

portal_start('staff');
face_login_page('staff', 'staff/login.php', 'staff/index.php');
