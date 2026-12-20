<?php
require __DIR__ . '/../../includes/bootstrap.php';
$me = require_role(['System Administrator']);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $q = trim((string)($_GET['q'] ?? ''));
    $status = in_array((string)($_GET['status'] ?? 'all'), ['active', 'inactive', 'all'], true) ? (string)($_GET['status'] ?? 'all') : 'all';
    $page = max(1, (int)($_GET['page'] ?? 1)); $per = 10;
    $where = []; $params = [];
    if ($q !== '') { $like = '%' . addcslashes($q, '%_\\') . '%'; $where[] = '(role_name LIKE ? OR description LIKE ?)'; array_push($params, $like, $like); }
    if ($status === 'active') $where[] = 'is_active = 1';
    if ($status === 'inactive') $where[] = 'is_active = 0';
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $total = (int)db_value("SELECT COUNT(*) FROM mf_roles $w", $params);
    $offset = ($page - 1) * $per;
    $rows = db_all("SELECT role_id, role_name, description, is_active FROM mf_roles $w ORDER BY role_name LIMIT $per OFFSET $offset", $params);
    json_ok(['roles' => array_map(fn($r) => ['id' => (int)$r['role_id'], 'name' => $r['role_name'], 'description' => $r['description'], 'is_active' => (bool)$r['is_active']], $rows), 'total' => $total, 'page' => $page, 'per_page' => $per]);
}

require_method('POST'); csrf_verify();
$in = json_input(); $action = (string)($in['action'] ?? 'save'); $id = (int)($in['id'] ?? 0);
if ($action === 'toggle') {
    $role = db_one('SELECT role_id, is_active FROM mf_roles WHERE role_id=?', [$id]);
    if (!$role) json_error(404, 'Role not found.');
    if ($role['is_active'] && db_value('SELECT 1 FROM mf_users WHERE role_id=? LIMIT 1', [$id])) json_error(409, 'A role assigned to existing accounts cannot be deactivated.');
    $new = $role['is_active'] ? 0 : 1;
    db_all('UPDATE mf_roles SET is_active=? WHERE role_id=?', [$new, $id]); audit($new ? 'ACTIVATE' : 'DEACTIVATE', 'mf_roles', $id);
    json_ok(['is_active' => (bool)$new, 'message' => $new ? 'Role activated.' : 'Role deactivated.']);
}
if ($action !== 'save') json_error(400, 'Unknown action.');
$name = trim((string)($in['role_name'] ?? $in['name'] ?? '')); $description = trim((string)($in['description'] ?? '')); $errors = [];
if ($name === '') $errors['role_name'] = 'Role name is required.';
elseif (mb_strlen($name) > 60) $errors['role_name'] = 'Use no more than 60 characters.';
elseif (db_value('SELECT 1 FROM mf_roles WHERE role_name=? AND role_id<>?', [$name, $id])) $errors['role_name'] = 'That role name already exists.';
if (mb_strlen($description) > 255) $errors['description'] = 'Use no more than 255 characters.';
if ($errors) json_error(422, 'Please correct the highlighted fields.', ['errors' => $errors]);
try {
    if ($id) {
        if (!db_value('SELECT 1 FROM mf_roles WHERE role_id=?', [$id])) json_error(404, 'Role not found.');
        db_all('UPDATE mf_roles SET role_name=?, description=? WHERE role_id=?', [$name, $description ?: null, $id]); audit('UPDATE', 'mf_roles', $id);
        json_ok(['id' => $id, 'message' => 'Role updated.']);
    }
    db_all('INSERT INTO mf_roles (role_name, description) VALUES (?, ?)', [$name, $description ?: null]); $newId=(int)db()->lastInsertId();
    audit('CREATE', 'mf_roles', $newId); json_ok(['id' => $newId, 'message' => 'Role created.'], 201);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') json_error(422, 'Please correct the highlighted fields.', ['errors' => ['role_name' => 'That role name already exists.']]);
    throw $e;
}