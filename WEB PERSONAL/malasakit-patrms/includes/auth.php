<?php
declare(strict_types=1);

const LOGIN_RESULT_SUCCESS = 'success';
const LOGIN_RESULT_LOCKED = 'locked';
const LOGIN_RESULT_INVALID = 'invalid';

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * Runs on every request. If the signed-in account was deactivated (or its role was
 * deactivated) the session is ended at once; if the name or role changed, the session is updated.
 */
function refresh_session_user(): void
{
    $u = $_SESSION['user'] ?? null;
    if (!$u) {
        return;
    }
    $row = db_one(
        'SELECT u.full_name, u.username, u.is_active, r.role_name, r.is_active AS role_active
           FROM mf_users u JOIN mf_roles r ON r.role_id = u.role_id
          WHERE u.user_id = ?',
        [$u['id']]
    );
    if (!$row || !$row['is_active'] || !$row['role_active']) {
        unset($_SESSION['user'], $_SESSION['csrf']);
        session_regenerate_id(true);
        return;
    }
    $_SESSION['user']['name']     = $row['full_name'];
    $_SESSION['user']['username'] = $row['username'];
    $_SESSION['user']['role']     = $row['role_name'];
}

/** Use at the top of any protected API file. */
function require_login(): array
{
    $u = current_user();
    if (!$u) {
        json_error(401, 'Please sign in.');
    }
    return $u;
}

/** Use for role-restricted API files, e.g. require_role(['System Administrator']). */
function require_role(array $roleNames): array
{
    $u = require_login();
    if (!in_array($u['role'], $roleNames, true)) {
        json_error(403, 'You do not have permission to do that.');
    }
    return $u;
}

/** True when this username has too many recent failed logins (counted in the database, so clearing cookies does not help). */
function login_is_locked(string $username): bool
{
    $failed = (int)db_value(
        "SELECT COUNT(*) FROM audit_logs
          WHERE action = 'LOGIN_FAILED' AND details = ?
            AND created_at > (NOW() - INTERVAL " . (int)config('lockout_minutes', 15) . " MINUTE)",
        ['username=' . $username]
    );
    return $failed >= (int)config('max_failed_logins', 5);
}

function login_attempt(string $username, string $password): string
{
    if (login_is_locked($username)) {
        return LOGIN_RESULT_LOCKED;
    }

    $user = db_one(
        'SELECT u.user_id, u.full_name, u.username, u.password_hash, u.is_active,
                r.role_name, r.is_active AS role_active
           FROM mf_users u JOIN mf_roles r ON r.role_id = u.role_id
          WHERE u.username = ?',
        [$username]
    );

    // Always run one hash check so response time does not reveal whether the username exists.
    $passwordOk = password_verify($password, $user['password_hash'] ?? DUMMY_HASH);

    if (!$user || !$passwordOk || !$user['is_active'] || !$user['role_active']) {
        audit('LOGIN_FAILED', 'mf_users', $user ? (int)$user['user_id'] : null, 'username=' . $username, $user ? (int)$user['user_id'] : null);
        return LOGIN_RESULT_INVALID;
    }

    session_regenerate_id(true);      // prevents session fixation
    unset($_SESSION['csrf']);         // fresh CSRF token for the signed-in session
    $_SESSION['user'] = [
        'id'       => (int)$user['user_id'],
        'name'     => $user['full_name'],
        'username' => $user['username'],
        'role'     => $user['role_name'],
    ];
    db_all('UPDATE mf_users SET last_login_at = NOW() WHERE user_id = ?', [$user['user_id']]);
    audit('LOGIN', 'mf_users', (int)$user['user_id']);
    return LOGIN_RESULT_SUCCESS;
}

function logout_user(): void
{
    if (current_user()) {
        audit('LOGOUT', 'mf_users', current_user()['id']);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']);
    }
    session_destroy();
}