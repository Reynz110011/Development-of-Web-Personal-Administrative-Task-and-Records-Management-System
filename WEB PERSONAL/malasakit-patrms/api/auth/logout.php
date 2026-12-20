<?php
// POST -> signs the user out.
require __DIR__ . '/../../includes/bootstrap.php';
require_method('POST');
csrf_verify();
logout_user();
json_ok();