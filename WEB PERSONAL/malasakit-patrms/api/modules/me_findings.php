<?php
/**
 * Administrative Staff: Monitoring and Evaluation Findings
 *
 * GET  ?q=&status=all&page=1
 * POST {action:'save', id?, finding_title, facility_name, finding_type, description,
 *       corrective_action, responsible_person, finding_status, priority,
 *       date_identified, due_date, date_resolved}
 */
require __DIR__ . '/../../includes/bootstrap.php';

$me = null;
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    require_role(['Administrative Staff', 'Cluster/Unit Head']);
} else {
    $me = require_role(['Administrative Staff']);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $q = trim((string)($_GET['q'] ?? ''));
    $status = trim((string)($_GET['status'] ?? 'all'));
    $status = in_array($status, ['all', 'Open', 'In Progress', 'Resolved', 'Overdue', 'Closed'], true) ? $status : 'all';
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per = 10;

    $where = [];
    $params = [];
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(finding_title LIKE ? OR facility_name LIKE ? OR finding_type LIKE ? OR description LIKE ? OR responsible_person LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like);
    }
    if ($status !== 'all') {
        $where[] = 'finding_status = ?';
        $params[] = $status;
    }
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $total = (int)db_value("SELECT COUNT(*) FROM me_findings $w", $params);
    $offset = ($page - 1) * $per;
    $rows = db_all(
        "SELECT finding_id, finding_title, facility_name, finding_type, description,
                corrective_action, responsible_person, finding_status, priority,
                date_identified, due_date, date_resolved, created_at, updated_at
           FROM me_findings
           $w
          ORDER BY date_identified DESC, finding_id DESC
          LIMIT $per OFFSET $offset",
        $params
    );

    $summary = db_one(
        "SELECT COUNT(*) AS all_count,
                SUM(finding_status IN ('Open','In Progress','Overdue')) AS outstanding_count,
                SUM(finding_status = 'Resolved') AS resolved_count,
                SUM(finding_status = 'Overdue' OR (due_date IS NOT NULL AND due_date < CURDATE() AND finding_status NOT IN ('Resolved','Closed'))) AS overdue_count
           FROM me_findings"
    );

    json_ok([
        'findings' => array_map(fn($r) => [
            'id' => (int)$r['finding_id'],
            'finding_title' => $r['finding_title'],
            'facility_name' => $r['facility_name'],
            'finding_type' => $r['finding_type'],
            'description' => $r['description'],
            'corrective_action' => $r['corrective_action'],
            'responsible_person' => $r['responsible_person'],
            'finding_status' => $r['finding_status'],
            'priority' => $r['priority'],
            'date_identified' => $r['date_identified'],
            'due_date' => $r['due_date'],
            'date_resolved' => $r['date_resolved'],
            'created_at' => $r['created_at'],
            'updated_at' => $r['updated_at'],
        ], $rows),
        'total' => $total,
        'page' => $page,
        'per_page' => $per,
        'summary' => [
            'all' => (int)($summary['all_count'] ?? 0),
            'outstanding' => (int)($summary['outstanding_count'] ?? 0),
            'resolved' => (int)($summary['resolved_count'] ?? 0),
            'overdue' => (int)($summary['overdue_count'] ?? 0),
        ],
    ]);
}

require_method('POST');
csrf_verify();
$me = require_role(['Administrative Staff']);
$in = json_input();
$action = (string)($in['action'] ?? 'save');

if ($action !== 'save') json_error(400, 'Unknown action.');

$id = (int)($in['id'] ?? 0);
$title = trim((string)($in['finding_title'] ?? ''));
$facility = trim((string)($in['facility_name'] ?? ''));
$type = trim((string)($in['finding_type'] ?? ''));
$description = trim((string)($in['description'] ?? ''));
$corrective = trim((string)($in['corrective_action'] ?? ''));
$person = trim((string)($in['responsible_person'] ?? ''));
$status = trim((string)($in['finding_status'] ?? ''));
$priority = trim((string)($in['priority'] ?? ''));
$identified = trim((string)($in['date_identified'] ?? ''));
$due = trim((string)($in['due_date'] ?? ''));
$resolved = trim((string)($in['date_resolved'] ?? ''));
$errors = [];
$today = date('Y-m-d');

if ($title === '') $errors['findingTitle'] = 'Finding title is required.';
elseif (mb_strlen($title) > 255) $errors['findingTitle'] = 'Use no more than 255 characters.';
if (mb_strlen($facility) > 255) $errors['facilityName'] = 'Use no more than 255 characters.';
if ($type === '') $errors['findingType'] = 'Finding type is required.';
elseif (mb_strlen($type) > 100) $errors['findingType'] = 'Use no more than 100 characters.';
if ($description === '') $errors['findingDescription'] = 'Description is required.';
elseif (mb_strlen($description) > 2000) $errors['findingDescription'] = 'Use no more than 2000 characters.';
if (mb_strlen($corrective) > 2000) $errors['correctiveAction'] = 'Use no more than 2000 characters.';
if (mb_strlen($person) > 150) $errors['responsiblePerson'] = 'Use no more than 150 characters.';

$statuses = ['Open', 'In Progress', 'Resolved', 'Overdue', 'Closed'];
$priorities = ['Low', 'Medium', 'High', 'Critical'];
if (!in_array($status, $statuses, true)) $errors['findingStatus'] = 'Choose a valid finding status.';
if (!in_array($priority, $priorities, true)) $errors['findingPriority'] = 'Choose a valid priority.';

if (!valid_iso_date($identified)) $errors['dateIdentified'] = 'Date identified is required.';
elseif ($identified > $today) $errors['dateIdentified'] = 'Date identified cannot be in the future.';
if ($due !== '') {
    if (!valid_iso_date($due)) $errors['dueDate'] = 'Enter a valid due date.';
    elseif ($due < $identified) $errors['dueDate'] = 'Due date cannot be before the identified date.';
}
if ($resolved !== '') {
    if (!valid_iso_date($resolved)) $errors['dateResolved'] = 'Enter a valid resolution date.';
    elseif ($resolved > $today) $errors['dateResolved'] = 'Resolution date cannot be in the future.';
    elseif ($resolved < $identified) $errors['dateResolved'] = 'Resolution date cannot be before the identified date.';
}
if (in_array($status, ['Resolved', 'Closed'], true) && $resolved === '') {
    $errors['dateResolved'] = 'Resolution date is required for resolved or closed findings.';
}
if ($errors) json_error(422, 'Please correct the highlighted fields.', ['errors' => $errors]);

try {
    if ($id) {
        if (!db_value('SELECT 1 FROM me_findings WHERE finding_id = ?', [$id])) json_error(404, 'M&E finding not found.');
        db_all(
            'UPDATE me_findings
             SET finding_title=?, facility_name=?, finding_type=?, description=?, corrective_action=?,
                 responsible_person=?, finding_status=?, priority=?, date_identified=?, due_date=?,
                 date_resolved=?, updated_by=?
             WHERE finding_id=?',
            [$title, $facility ?: null, $type, $description, $corrective ?: null, $person ?: null,
             $status, $priority, $identified, $due ?: null, $resolved ?: null, $me['id'], $id]
        );
        audit('UPDATE', 'me_findings', $id, json_encode(['finding_title' => $title, 'finding_status' => $status], JSON_UNESCAPED_UNICODE));
        json_ok(['id' => $id, 'message' => 'M&E finding updated.']);
    }

    db_all(
        'INSERT INTO me_findings
         (finding_title, facility_name, finding_type, description, corrective_action,
          responsible_person, finding_status, priority, date_identified, due_date, date_resolved, created_by, updated_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$title, $facility ?: null, $type, $description, $corrective ?: null, $person ?: null,
         $status, $priority, $identified, $due ?: null, $resolved ?: null, $me['id'], $me['id']]
    );
    $newId = (int)db()->lastInsertId();
    audit('CREATE', 'me_findings', $newId, json_encode(['finding_title' => $title, 'finding_status' => $status], JSON_UNESCAPED_UNICODE));
    json_ok(['id' => $newId, 'message' => 'M&E finding created.'], 201);
} catch (Throwable $e) {
    throw $e;
}

function valid_iso_date(string $value): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return false;
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $parsed !== false && ($errors === false || (!$errors['warning'] && !$errors['error']));
}
