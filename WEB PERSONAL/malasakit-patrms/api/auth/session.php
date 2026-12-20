<?php
// GET  -> tells the browser whether someone is signed in, and hands out the CSRF token.
require __DIR__ . '/../../includes/bootstrap.php';
require_method('GET');

json_ok([
    'authenticated' => current_user() !== null,
    'user'          => current_user(),
    'csrf'          => csrf_token(),
]);