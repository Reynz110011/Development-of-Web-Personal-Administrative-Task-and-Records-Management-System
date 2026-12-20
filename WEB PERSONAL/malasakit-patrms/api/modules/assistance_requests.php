<?php
/**
 * Administrative Staff: Medical Assistance Requests
 *
 * GET  ?q=&status=all&page=1
 * POST {action:'save', id?, reference_no, requester_name, assistance_type, date_received, status, notes}
 */
require __DIR__ . '/../../includes/bootstrap.php';

$me = require_role(['Administrative Staff']);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $q = trim((string)($_GET['q'] ?? ''));
    $status = (string)($_GET['status'] ?? 'all');
    $status = in_array($status, ['all', 'Pending', 'Ongoing', 'Completed', 'Cancelled'], true) ? $status : 'all';
    $pagination = pagination();
    $page = $pagination['page'];

    $where = [];
    $params = [];
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(reference_no LIKE ? OR requester_name LIKE ? OR assistance_type LIKE ? OR notes LIKE ?)';
        array_push($params, $like, $like, $like, $like);
    }
    if ($status !== 'all') {
        $where[] = 'status = ?';
        $params[] = $status;
    }
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $total = (int)db_value("SELECT COUNT(*) FROM assistance_requests $w", $params);
    $rows = db_all(
        "SELECT request_id, reference_no, requester_name, assistance_type, date_received, status, notes,
                created_at, updated_at
           FROM assistance_requests
           $w
          ORDER BY created_at DESC, request_id DESC
          LIMIT " . DEFAULT_PAGE_SIZE . " OFFSET " . $pagination['offset'],
        $params
    );

    $summary = db_one(
        "SELECT COUNT(*) AS all_count,
                SUM(status = 'Pending') AS pending_count,
                SUM(status = 'Completed') AS completed_count
           FROM assistance_requests"
    );

    json_ok([
        'requests' => array_map(fn($r) => [
            'id' => (int)$r['request_id'],
            'reference' => $r['reference_no'],
            'requester' => $r['requester_name'],
            'type' => $r['assistance_type'],
            'date' => $r['date_received'],
            'status' => $r['status'],
            'notes' => $r['notes'],
            'created_at' => $r['created_at'],
            'updated_at' => $r['updated_at'],
        ], $rows),
        'total' => $total,
        'page' => $page,
        'per_page' => DEFAULT_PAGE_SIZE,
        'summary' => [
            'all' => (int)($summary['all_count'] ?? 0),
            'pending' => (int)($summary['pending_count'] ?? 0),
            'completed' => (int)($summary['completed_count'] ?? 0),
        ],
    ]);
}

require_method('POST');
csrf_verify();
$in = json_input();

if (($in['action'] ?? 'save') !== 'save') {
    json_error(400, 'Unknown action.');
}

$id = (int)($in['id'] ?? 0);
$reference = strtoupper(trim((string)($in['reference_no'] ?? '')));
$reference = preg_replace('/\s+/', '', $reference) ?? $reference;
$requester = trim((string)($in['requester_name'] ?? ''));
$requester = preg_replace('/\s+/', ' ', $requester) ?? $requester;
$type = trim((string)($in['assistance_type'] ?? ''));
$date = trim((string)($in['date_received'] ?? ''));
$status = trim((string)($in['status'] ?? ''));
$notes = trim((string)($in['notes'] ?? ''));
$errors = [];

if ($reference === '') {
    $errors['requestReference'] = 'Reference number is required.';
} elseif (mb_strlen($reference) < 3 || mb_strlen($reference) > 50) {
    $errors['requestReference'] = 'Use 3 to 50 characters.';
} elseif (!preg_match('/^[A-Z0-9][A-Z0-9\/._-]*$/', $reference)) {
    $errors['requestReference'] = 'Use only letters, numbers, slash, dot, dash or underscore.';
} elseif (db_value('SELECT 1 FROM assistance_requests WHERE reference_no = ? AND request_id <> ?', [$reference, $id])) {
    $errors['requestReference'] = 'This reference number already exists.';
}

if ($requester === '') {
    $errors['requesterName'] = 'Requester name is required.';
} elseif (mb_strlen($requester) < 2 || mb_strlen($requester) > 150) {
    $errors['requesterName'] = 'Use 2 to 150 characters.';
} elseif (preg_match('/^\d+$/', $requester)) {
    $errors['requesterName'] = 'Enter a valid requester name.';
}

$types = ['Medical Assistance', 'Letter Request', 'Hospital Coordination', 'Other approved request'];
if (!in_array($type, $types, true)) {
    $errors['assistanceType'] = 'Choose an assistance type.';
}

$today = date('Y-m-d');
$dateValid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1;
if (!$dateValid) {
    $errors['requestDate'] = 'Date received is required.';
} elseif ($date > $today) {
    $errors['requestDate'] = 'Date received cannot be in the future.';
} else {
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    $dateErrors = DateTimeImmutable::getLastErrors();
    if (!$parsed || ($dateErrors !== false && ($dateErrors['warning'] || $dateErrors['error']))) {
        $errors['requestDate'] = 'Enter a valid date.';
    }
}

$statuses = ['Pending', 'Ongoing', 'Completed', 'Cancelled'];
if (!in_array($status, $statuses, true)) {
    $errors['requestStatusDialog'] = 'Choose a valid request status.';
}

if (mb_strlen($notes) > 1000) {
    $errors['requestNotes'] = 'Notes must not exceed 1000 characters.';
}

if ($errors) {
    json_error(422, 'Please correct the highlighted fields.', ['errors' => $errors]);
}

try {
    if ($id) {
        $existing = db_one('SELECT request_id FROM assistance_requests WHERE request_id = ?', [$id]);
        if (!$existing) {
            json_error(404, 'Assistance request not found.');
        }
        db_all(
            'UPDATE assistance_requests
                SET reference_no = ?, requester_name = ?, assistance_type = ?, date_received = ?, status = ?, notes = ?, updated_by = ?
              WHERE request_id = ?',
            [$reference, $requester, $type, $date, $status, $notes !== '' ? $notes : null, $me['id'], $id]
        );
        audit('UPDATE', 'assistance_requests', $id, json_encode([
            'reference_no' => $reference,
            'status' => $status,
        ], JSON_UNESCAPED_UNICODE));
        json_ok(['id' => $id, 'message' => 'Assistance request updated.']);
    }

    db_all(
        'INSERT INTO assistance_requests
            (reference_no, requester_name, assistance_type, date_received, status, notes, created_by, updated_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$reference, $requester, $type, $date, $status, $notes !== '' ? $notes : null, $me['id'], $me['id']]
    );
    $newId = (int)db()->lastInsertId();
    audit('CREATE', 'assistance_requests', $newId, json_encode([
        'reference_no' => $reference,
        'status' => $status,
    ], JSON_UNESCAPED_UNICODE));
    json_ok(['id' => $newId, 'message' => 'Assistance request created.'], 201);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        json_error(422, 'Please correct the highlighted fields.', [
            'errors' => ['requestReference' => 'This reference number already exists.'],
        ]);
    }
    throw $e;
}
