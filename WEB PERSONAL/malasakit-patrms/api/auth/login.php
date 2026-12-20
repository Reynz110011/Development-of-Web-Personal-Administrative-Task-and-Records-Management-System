<?php
// POST {username, password} -> signs the user in.
require __DIR__ . '/../../includes/bootstrap.php';
require_method('POST');
csrf_verify();

$in       = json_input();
$username = trim((string)($in['username'] ?? ''));
$password = (string)($in['password'] ?? '');

if ($username === '' || $password === '') {
    json_error(422, 'Enter your username and password.');
}
if (mb_strlen($username) > 50 || strlen($password) > 200) {
    json_error(401, 'Incorrect username or password.');
}

$result = login_attempt($username, $password);

if ($result === LOGIN_RESULT_LOCKED) {
    json_error(429, 'Too many failed attempts. Please try again in ' . (int)config('lockout_minutes', 15) . ' minutes.');
}
if ($result !== LOGIN_RESULT_SUCCESS) {
    json_error(401, 'Incorrect username or password.');   // same message for every failure reason
}

json_ok(['user' => current_user()]);