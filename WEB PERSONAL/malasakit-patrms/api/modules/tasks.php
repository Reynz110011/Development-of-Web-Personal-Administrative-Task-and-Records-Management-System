<?php
/**
 * Administrative Staff: Administrative Tasks
 *
 * GET  ?q=&status=all&page=1
 * POST {action:'save', id?, task_title, description, assigned_to?, priority, task_status, due_date, date_completed}
 */
require __DIR__ . '/../../includes/bootstrap.php';

$me = require_role(['Administrative Staff']);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $q = trim((string)($_GET['q'] ?? ''));
    $status = trim((string)($_GET['status'] ?? 'all'));
    $status = in_array($status, ['all', 'Pending', 'In Progress', 'Completed', 'Overdue', 'Cancelled'], true) ? $status : 'all';
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per = 10;

    $where = [];
    $params = [];
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(t.task_title LIKE ? OR t.description LIKE ? OR u.full_name LIKE ?)';
        array_push($params, $like, $like, $like);
    }
    if ($status !== 'all') {
        $where[] = 't.task_status = ?';
        $params[] = $status;
    }
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $total = (int)db_value(
        "SELECT COUNT(*) FROM administrative_tasks t LEFT JOIN mf_users u ON u.user_id = t.assigned_to $w",
        $params
    );
    $offset = ($page - 1) * $per;
    $rows = db_all(
        "SELECT t.task_id, t.task_title, t.description, t.assigned_to, t.priority, t.task_status,
                t.due_date, t.date_completed, t.created_at, t.updated_at,
                u.full_name AS assignee_name
           FROM administrative_tasks t
           LEFT JOIN mf_users u ON u.user_id = t.assigned_to
           $w
          ORDER BY
            CASE WHEN t.due_date IS NULL THEN 1 ELSE 0 END,
            t.due_date ASC,
            t.task_id DESC
           LIMIT $per OFFSET $offset",
        $params
    );

    $summary = db_one(
        "SELECT COUNT(*) AS all_count,
                SUM(task_status IN ('Pending','In Progress','Overdue')) AS open_count,
                SUM(task_status = 'Completed') AS completed_count,
                SUM(task_status = 'Overdue' OR (due_date IS NOT NULL AND due_date < CURDATE() AND task_status NOT IN ('Completed','Cancelled'))) AS overdue_count
           FROM administrative_tasks
          WHERE assigned_to = ?",
        [$me['id']]
    );

    json_ok([
        'tasks' => array_map(fn($r) => [
            'id' => (int)$r['task_id'],
            'task_title' => $r['task_title'],
            'description' => $r['description'],
            'assigned_to' => $r['assigned_to'] !== null ? (int)$r['assigned_to'] : null,
            'assignee_name' => $r['assignee_name'],
            'priority' => $r['priority'],
            'task_status' => $r['task_status'],
            'due_date' => $r['due_date'],
            'date_completed' => $r['date_completed'],
            'created_at' => $r['created_at'],
            'updated_at' => $r['updated_at'],
        ], $rows),
        'staff' => db_all(
            "SELECT u.user_id AS id, u.full_name AS name
               FROM mf_users u JOIN mf_roles r ON r.role_id = u.role_id
              WHERE u.is_active = 1 AND r.is_active = 1
              ORDER BY u.full_name"
        ),
        'total' => $total,
        'page' => $page,
        'per_page' => $per,
        'summary' => [
            'all' => (int)($summary['all_count'] ?? 0),
            'open' => (int)($summary['open_count'] ?? 0),
            'completed' => (int)($summary['completed_count'] ?? 0),
            'overdue' => (int)($summary['overdue_count'] ?? 0),
        ],
    ]);
}

require_method('POST');
csrf_verify();
$in = json_input();

if (($in['action'] ?? 'save') !== 'save') json_error(400, 'Unknown action.');

$id = (int)($in['id'] ?? 0);
$title = trim((string)($in['task_title'] ?? ''));
$description = trim((string)($in['description'] ?? ''));
$assigned = (int)($in['assigned_to'] ?? $me['id']);
$priority = trim((string)($in['priority'] ?? ''));
$status = trim((string)($in['task_status'] ?? ''));
$due = trim((string)($in['due_date'] ?? ''));
$completed = trim((string)($in['date_completed'] ?? ''));
$errors = [];
$today = date('Y-m-d');

if ($title === '') $errors['taskTitle'] = 'Task title is required.';
elseif (mb_strlen($title) > 255) $errors['taskTitle'] = 'Use no more than 255 characters.';
if (mb_strlen($description) > 2000) $errors['taskDescription'] = 'Use no more than 2000 characters.';
if (!$assigned || !db_value('SELECT 1 FROM mf_users WHERE user_id = ? AND is_active = 1', [$assigned])) {
    $errors['assignedTo'] = 'Choose a valid active assignee.';
}
if (!in_array($priority, ['Low', 'Medium', 'High', 'Critical'], true)) $errors['taskPriority'] = 'Choose a valid priority.';
if (!in_array($status, ['Pending', 'In Progress', 'Completed', 'Overdue', 'Cancelled'], true)) $errors['taskStatus'] = 'Choose a valid task status.';
if ($due !== '' && !valid_task_date($due)) $errors['taskDueDate'] = 'Enter a valid due date.';
if ($completed !== '') {
    if (!valid_task_date($completed)) $errors['taskCompletedDate'] = 'Enter a valid completion date.';
    elseif ($completed > $today) $errors['taskCompletedDate'] = 'Completion date cannot be in the future.';
}
if (in_array($status, ['Completed'], true) && $completed === '') $errors['taskCompletedDate'] = 'Completion date is required for completed tasks.';
if ($errors) json_error(422, 'Please correct the highlighted fields.', ['errors' => $errors]);

try {
    if ($id) {
        if (!db_value('SELECT 1 FROM administrative_tasks WHERE task_id = ?', [$id])) json_error(404, 'Administrative task not found.');
        db_all(
            'UPDATE administrative_tasks
             SET task_title=?, description=?, assigned_to=?, priority=?, task_status=?, due_date=?, date_completed=?, updated_by=?
             WHERE task_id=?',
            [$title, $description ?: null, $assigned, $priority, $status, $due ?: null, $completed ?: null, $me['id'], $id]
        );
        audit('UPDATE', 'administrative_tasks', $id, json_encode(['task_title' => $title, 'task_status' => $status], JSON_UNESCAPED_UNICODE));
        json_ok(['id' => $id, 'message' => 'Administrative task updated.']);
    }

    db_all(
        'INSERT INTO administrative_tasks
         (task_title, description, assigned_to, priority, task_status, due_date, date_completed, created_by, updated_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$title, $description ?: null, $assigned, $priority, $status, $due ?: null, $completed ?: null, $me['id'], $me['id']]
    );
    $newId = (int)db()->lastInsertId();
    audit('CREATE', 'administrative_tasks', $newId, json_encode(['task_title' => $title, 'task_status' => $status], JSON_UNESCAPED_UNICODE));
    json_ok(['id' => $newId, 'message' => 'Administrative task created.'], 201);
} catch (Throwable $e) {
    throw $e;
}

function valid_task_date(string $value): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return false;
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $parsed !== false && ($errors === false || (!$errors['warning'] && !$errors['error']));
}
