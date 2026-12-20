<?php
// Copy to config.php and edit. config.php is git-ignored.
return [
    'app_name'     => 'Malasakit PATRMS',
    'timezone'     => 'Asia/Manila',
    'session_name' => 'patrms_session',
    'idle_minutes' => 30,        // auto sign-out after this much inactivity
    'max_failed_logins' => 5,    // per username, within lockout_minutes
    'lockout_minutes'   => 15,
    'debug'        => true,      // true = show real error messages in API responses; false in production

    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'malasakit_patrms',
        'user'    => 'root',     // XAMPP default
        'pass'    => '',         // XAMPP default
        'charset' => 'utf8mb4',
    ],
];