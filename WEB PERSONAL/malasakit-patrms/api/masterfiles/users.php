<?php
/**
 * Masterfile: User Accounts  (System Administrator only)
 *
 *   GET  ?q=&status=active|inactive|all&page=1   list + dropdown lookups
 *   POST {action:'save', id?, full_name, position_title, username, email, password, role_id, office_id}
 *   POST {action:'toggle', id}                    activate / deactivate
 */
require __DIR__ . '/../../includes/bootstrap.php';

const ADMIN_ROLE = 'System Administrator';
$me = require_role([ADMIN_ROLE]);

/* ------------------------------------------------------------------ list */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $q      = trim((string)($_GET['q'] ?? ''));
    $status = $_GET['status'] ?? 'active';
    $status = in_array($status, ['active', 'inactive', 'all'], true) ? $status : 'active';
    $page   = max(1, (int)($_GET['page'] ?? 1));
    $per    = 10;

    $where = [];
    $params = [];
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(u.full_name LIKE ? OR u.username LIKE ? OR u.email LIKE ? OR u.position_title LIKE ?)';
        array_push($params, $like, $like, $like, $like);
    }
    if ($status === 'active')   { $where[] = 'u.is_active = 1'; }
    if ($status === 'inactive') { $where[] = 'u.is_active = 0'; }
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $total  = (int)db_value("SELECT COUNT(*) FROM mf_users u $w", $params);
    $offset = ($page - 1) * $per;
    $rows = db_all(
        "SELECT u.user_id, u.full_name, u.position_title, u.username, u.email, u.role_id, r.role_name,
                u.office_id, o.office_name, u.is_active, u.last_login_at
           FROM mf_users u
           JOIN mf_roles r ON r.role_id = u.role_id
           LEFT JOIN mf_offices o ON o.office_id = u.office_id
           $w ORDER BY u.full_name LIMIT $per OFFSET $offset",
        $params
    );

    $users = array_map(fn($r) => [
        'id'             => (int)$r['user_id'],
        'full_name'      => $r['full_name'],
        'position_title' => $r['position_title'],
        'username'       => $r['username'],
        'email'          => $r['email'],
        'role_id'        => (int)$r['role_id'],
        'role_name'      => $r['role_name'],
        'office_id'      => $r['office_id'] !== null ? (int)$r['office_id'] : null,
        'office_name'    => $r['office_name'],
        'is_active'      => (bool)$r['is_active'],
        'last_login_at'  => $r['last_login_at'],
        'is_self'        => (int)$r['user_id'] === $me['id'],
    ], $rows);

    json_ok([
        'users'    => $users,
        'total'    => $total,
        'page'     => $page,
        'per_page' => $per,
        'roles'    => db_all('SELECT role_id AS id, role_name AS name FROM mf_roles WHERE is_active = 1 ORDER BY role_name'),
        'offices'  => db_all('SELECT office_id AS id, office_name AS name FROM mf_offices WHERE is_active = 1 ORDER BY office_name'),
    ]);
}

/* ------------------------------------------------------------------ write */
require_method('POST');
csrf_verify();
$in = json_input();

switch ($in['action'] ?? '') {
    case 'save':   save_user($in, $me);
    case 'toggle': toggle_user($in, $me);
    default:       json_error(400, 'Unknown action.');
}

function save_user(array $in, array $me): never
{
    $id = (int)($in['id'] ?? 0);
    $existing = null;
    if ($id) {
        $existing = db_one('SELECT * FROM mf_users WHERE user_id = ?', [$id]);
        if (!$existing) {
            json_error(404, 'User not found.');
        }
    }

    $full     = trim((string)($in['full_name'] ?? ''));
    $position = trim((string)($in['position_title'] ?? ''));
    $username = trim((string)($in['username'] ?? ''));
    $email    = trim((string)($in['email'] ?? ''));
    $password = (string)($in['password'] ?? '');
    $roleId   = (int)($in['role_id'] ?? 0);
    $officeId = (int)($in['office_id'] ?? 0);
    $errors   = [];

    if ($full === '')                    { $errors['full_name'] = 'Full name is required.'; }
    elseif (mb_strlen($full) > 150)      { $errors['full_name'] = 'Full name must not exceed 150 characters.'; }

    if (mb_strlen($position) > 120)      { $errors['position_title'] = 'Position must not exceed 120 characters.'; }

    if ($username === '') {
        $errors['username'] = 'Username is required.';
    } elseif (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        $errors['username'] = 'Use 3 to 50 letters, numbers, dots, dashes or underscores (no spaces).';
    } elseif (db_value('SELECT 1 FROM mf_users WHERE username = ? AND user_id <> ?', [$username, $id])) {
        $errors['username'] = 'That username is already taken.';
    }

    if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150)) {
        $errors['email'] = 'Enter a valid email address.';
    }

    if ($password === '') {
        if (!$existing) {
            $errors['password'] = 'A password is required for a new account.';
        }
    } elseif (mb_strlen($password) < 10) {
        $errors['password'] = 'Use at least 10 characters.';
    } elseif (strlen($password) > 72) {
        $errors['password'] = 'Use at most 72 characters.';
    } elseif (strcasecmp($password, $username) === 0) {
        $errors['password'] = 'The password must not be the same as the username.';
    }

    $role = $roleId ? db_one('SELECT role_id, is_active FROM mf_roles WHERE role_id = ?', [$roleId]) : null;
    $keepsOldRole = $existing && (int)$existing['role_id'] === $roleId;
    if (!$role || (!$role['is_active'] && !$keepsOldRole)) {
        $errors['role_id'] = 'Choose a role.';
    } elseif ($existing && !$keepsOldRole && $id === $me['id']) {
        $errors['role_id'] = 'You cannot change your own role.';
    }

    if ($officeId && !db_value(
        'SELECT 1 FROM mf_offices WHERE office_id = ? AND (is_active = 1 OR office_id = ?)',
        [$officeId, (int)($existing['office_id'] ?? 0)]
    )) {
        $errors['office_id'] = 'Choose a valid office.';
    }

    if ($errors) {
        json_error(422, 'Please correct the highlighted fields.', ['errors' => $errors]);
    }

    $values = [
        'full_name'      => $full,
        'position_title' => $position !== '' ? $position : null,
        'username'       => $username,
        'email'          => $email !== '' ? $email : null,
        'role_id'        => $roleId,
        'office_id'      => $officeId ?: null,
    ];

    try {
        if ($existing) {
            $sets = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($values)));
            $params = array_values($values);
            if ($password !== '') {
                $sets .= ', `password_hash` = ?';
                $params[] = password_hash($password, PASSWORD_DEFAULT);
            }
            $params[] = $id;
            db_all("UPDATE mf_users SET $sets WHERE user_id = ?", $params);
            audit('UPDATE', 'mf_users', $id, json_encode($values, JSON_UNESCAPED_UNICODE));
            if ($password !== '') {
                audit('PASSWORD_RESET', 'mf_users', $id, 'set by administrator');
            }
            json_ok(['id' => $id, 'message' => 'User account updated.']);
        }

        $values['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        $cols = implode(', ', array_map(fn($c) => "`$c`", array_keys($values)));
        $marks = implode(', ', array_fill(0, count($values), '?'));
        db_all("INSERT INTO mf_users ($cols) VALUES ($marks)", array_values($values));
        $newId = (int)db()->lastInsertId();
        unset($values['password_hash']);
        audit('CREATE', 'mf_users', $newId, json_encode($values, JSON_UNESCAPED_UNICODE));
        json_ok(['id' => $newId, 'message' => 'User account created.'], 201);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {   // lost a race on the unique username
            json_error(422, 'Please correct the highlighted fields.', ['errors' => ['username' => 'That username is already taken.']]);
        }
        throw $e;
    }
}

function toggle_user(array $in, array $me): never
{
    $id = (int)($in['id'] ?? 0);
    $user = db_one('SELECT user_id, is_active FROM mf_users WHERE user_id = ?', [$id]);
    if (!$user) {
        json_error(404, 'User not found.');
    }
    if ($id === $me['id']) {
        json_error(409, 'You cannot deactivate your own account.');
    }
    $new = $user['is_active'] ? 0 : 1;
    db_all('UPDATE mf_users SET is_active = ? WHERE user_id = ?', [$new, $id]);
    audit($new ? 'ACTIVATE' : 'DEACTIVATE', 'mf_users', $id);
    json_ok(['is_active' => (bool)$new, 'message' => $new ? 'Account activated.' : 'Account deactivated.']);
}