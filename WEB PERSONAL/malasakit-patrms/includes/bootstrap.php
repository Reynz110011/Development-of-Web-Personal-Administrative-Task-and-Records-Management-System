<?php
declare(strict_types=1);
/**
 * Loaded at the top of every PHP file in /api.
 * Sets up config, error handling (JSON only), the session and the database.
 */
define('ROOT_PATH', dirname(__DIR__));
define('DUMMY_HASH', '$2y$10$InK91iIt9PqqZtzCEVAOc.rSkqgphETG.H2.3NkACynu0sslO9C5i'); // used so a wrong username takes as long as a wrong password

require_once __DIR__ . '/functions.php';
$GLOBALS['config'] = require ROOT_PATH . '/config/config.php';
date_default_timezone_set(config('timezone', 'Asia/Manila'));

// Never print PHP errors into the JSON; write them to storage/logs instead.
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', ROOT_PATH . '/storage/logs/php-error.log');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

set_exception_handler(function (Throwable $e) {
    error_log((string)$e);
    json_error(500, config('debug') ? $e->getMessage() : 'Server error. Please contact the administrator.');
});

session_name(config('session_name', 'patrms_session'));
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
]);
session_start();

// Auto sign-out after a period of inactivity.
$idle = (int)config('idle_minutes', 30) * 60;
if (isset($_SESSION['user'], $_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > $idle) {
    $_SESSION = [];
    session_regenerate_id(true);
}
$_SESSION['last_seen'] = time();

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
refresh_session_user();