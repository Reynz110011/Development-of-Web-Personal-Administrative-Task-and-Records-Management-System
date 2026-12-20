<?php
/**
 * Administrative Staff: Administrative Records
 *
 * GET  ?q=&status=all&archive=all&page=1
 * POST {action:'save', id?, document_title, document_type, reference_no, date_received,
 *       originating_office, assigned_personnel, subject, actions_taken, document_status,
 *       approval_status, archive_location, is_archived}
 * POST {action:'route', id, routed_to, action_taken, remarks}
 */
require __DIR__ . '/../../includes/bootstrap.php';

$allowedViewRoles = [
    'Administrative Staff',
    'Cluster/Unit Head',
    'Approving Authority',
    'Records Personnel',
];
$me = require_role($allowedViewRoles);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $q = trim((string)($_GET['q'] ?? ''));
    $status = trim((string)($_GET['status'] ?? 'all'));
    $archive = trim((string)($_GET['archive'] ?? 'all'));
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per = 10;

    $where = [];
    $params = [];
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(document_title LIKE ? OR document_type LIKE ? OR reference_no LIKE ? OR originating_office LIKE ? OR subject LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like);
    }
    if ($status !== '' && $status !== 'all') {
        $where[] = 'document_status = ?';
        $params[] = $status;
    }
    if ($archive === 'active') $where[] = 'is_archived = 0';
    if ($archive === 'archived') $where[] = 'is_archived = 1';
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $total = (int)db_value("SELECT COUNT(*) FROM administrative_records $w", $params);
    $offset = ($page - 1) * $per;
    $rows = db_all(
        "SELECT record_id, document_title, document_type, reference_no, date_received,
                originating_office, assigned_personnel, subject, actions_taken, document_status,
                approval_status, archive_location, is_archived, created_at, updated_at
           FROM administrative_records
           $w
          ORDER BY date_received DESC, record_id DESC
          LIMIT $per OFFSET $offset",
        $params
    );

    $summary = db_one(
        "SELECT COUNT(*) AS all_count,
                SUM(is_archived = 0) AS active_count,
                SUM(is_archived = 1) AS archived_count,
                SUM(approval_status = 'Pending') AS pending_approval_count
           FROM administrative_records"
    );

    json_ok([
        'records' => array_map(fn($r) => [
            'id' => (int)$r['record_id'],
            'document_title' => $r['document_title'],
            'document_type' => $r['document_type'],
            'reference_no' => $r['reference_no'],
            'date_received' => $r['date_received'],
            'originating_office' => $r['originating_office'],
            'assigned_personnel' => $r['assigned_personnel'],
            'subject' => $r['subject'],
            'actions_taken' => $r['actions_taken'],
            'document_status' => $r['document_status'],
            'approval_status' => $r['approval_status'],
            'archive_location' => $r['archive_location'],
            'is_archived' => (bool)$r['is_archived'],
            'created_at' => $r['created_at'],
            'updated_at' => $r['updated_at'],
        ], $rows),
        'total' => $total,
        'page' => $page,
        'per_page' => $per,
        'summary' => [
            'all' => (int)($summary['all_count'] ?? 0),
            'active' => (int)($summary['active_count'] ?? 0),
            'archived' => (int)($summary['archived_count'] ?? 0),
            'pending_approval' => (int)($summary['pending_approval_count'] ?? 0),
        ],
    ]);
}

require_method('POST');
csrf_verify();
$in = json_input();
$action = (string)($in['action'] ?? 'save');

if ($action === 'review') {
    require_role(['Cluster/Unit Head']);
    $id = (int)($in['id'] ?? 0);
    $comments = trim((string)($in['comments'] ?? ''));
    $initials = strtoupper(trim((string)($in['initials'] ?? '')));
    $errors = [];
    if (!$id || !db_value('SELECT 1 FROM administrative_records WHERE record_id = ?', [$id])) json_error(404, 'Administrative record not found.');
    if (mb_strlen($comments) > 2000) $errors['comments'] = 'Use no more than 2000 characters.';
    if ($initials === '') $errors['initials'] = 'Initials are required.';
    elseif (mb_strlen($initials) > 30) $errors['initials'] = 'Use no more than 30 characters.';
    if ($errors) json_error(422, 'Please correct the highlighted fields.', ['errors' => $errors]);

    db_all(
        "INSERT INTO record_workflow_actions (record_id, action_type, comments, initials, action_by)
         VALUES (?, 'Reviewed', ?, ?, ?)",
        [$id, $comments ?: null, $initials, $me['id']]
    );
    db_all(
        "UPDATE administrative_records
            SET approval_status='Reviewed', document_status='For Approval', updated_by=?, actions_taken=?
          WHERE record_id=?",
        [$me['id'], $comments ?: null, $id]
    );
    audit('REVIEW', 'administrative_records', $id, 'initials=' . $initials);
    json_ok(['message' => 'Document reviewed and forwarded for approval.']);
}

if ($action === 'approve' || $action === 'reject') {
    require_role(['Approving Authority']);
    $id = (int)($in['id'] ?? 0);
    $comments = trim((string)($in['comments'] ?? ''));
    if (!$id || !db_value('SELECT 1 FROM administrative_records WHERE record_id = ?', [$id])) json_error(404, 'Administrative record not found.');
    if (mb_strlen($comments) > 2000) json_error(422, 'Please correct the highlighted fields.', ['errors' => ['comments' => 'Use no more than 2000 characters.']]);

    $approved = $action === 'approve';
    db_all(
        "INSERT INTO record_workflow_actions (record_id, action_type, comments, action_by)
         VALUES (?, ?, ?, ?)",
        [$id, $approved ? 'Approved' : 'Rejected', $comments ?: null, $me['id']]
    );
    db_all(
        "UPDATE administrative_records
            SET approval_status=?, document_status=?, updated_by=?, actions_taken=?
          WHERE record_id=?",
        [$approved ? 'Approved' : 'Rejected', $approved ? 'Approved' : 'For Review', $me['id'], $comments ?: null, $id]
    );
    audit($approved ? 'APPROVE' : 'REJECT', 'administrative_records', $id, $comments);
    json_ok(['message' => $approved ? 'Document approved.' : 'Document rejected and returned for review.']);
}

if ($action === 'release') {
    require_role(['Records Personnel']);
    $id = (int)($in['id'] ?? 0);
    $comments = trim((string)($in['comments'] ?? ''));
    $archiveLocation = trim((string)($in['archive_location'] ?? ''));
    $errors = [];
    $record = $id ? db_one('SELECT approval_status FROM administrative_records WHERE record_id=?', [$id]) : null;
    if (!$record) json_error(404, 'Administrative record not found.');
    if (($record['approval_status'] ?? '') !== 'Approved') $errors['releaseStatus'] = 'Only approved documents can be released.';
    if ($archiveLocation === '') $errors['archiveLocation'] = 'Archive location is required for released records.';
    elseif (mb_strlen($archiveLocation) > 255) $errors['archiveLocation'] = 'Use no more than 255 characters.';
    if (mb_strlen($comments) > 2000) $errors['comments'] = 'Use no more than 2000 characters.';
    if ($errors) json_error(422, 'Please correct the highlighted fields.', ['errors' => $errors]);

    db_all(
        "INSERT INTO record_workflow_actions (record_id, action_type, comments, action_by)
         VALUES (?, 'Released', ?, ?)",
        [$id, $comments ?: null, $me['id']]
    );
    db_all(
        "UPDATE administrative_records
            SET document_status='Released', archive_location=?, is_archived=1, updated_by=?, actions_taken=?
          WHERE record_id=?",
        [$archiveLocation, $me['id'], $comments ?: null, $id]
    );
    audit('RELEASE', 'administrative_records', $id, 'archive=' . $archiveLocation);
    json_ok(['message' => 'Document officially recorded and released.']);
}

if ($action === 'route') {
    require_role(['Administrative Staff', 'Cluster/Unit Head']);
    $id = (int)($in['id'] ?? 0);
    $routedTo = trim((string)($in['routed_to'] ?? ''));
    $routeAction = trim((string)($in['action_taken'] ?? ''));
    $remarks = trim((string)($in['remarks'] ?? ''));
    $errors = [];

    if (!$id || !db_value('SELECT 1 FROM administrative_records WHERE record_id = ?', [$id])) {
        json_error(404, 'Administrative record not found.');
    }
    if ($routedTo === '') $errors['routedTo'] = 'Routing destination is required.';
    elseif (mb_strlen($routedTo) > 150) $errors['routedTo'] = 'Use no more than 150 characters.';
    if (mb_strlen($routeAction) > 255) $errors['routeAction'] = 'Use no more than 255 characters.';
    if (mb_strlen($remarks) > 1000) $errors['routeRemarks'] = 'Use no more than 1000 characters.';
    if ($errors) json_error(422, 'Please correct the highlighted fields.', ['errors' => $errors]);

    db_all(
        'INSERT INTO record_routing_history (record_id, routed_to, action_taken, remarks, routed_by)
         VALUES (?, ?, ?, ?, ?)',
        [$id, $routedTo, $routeAction ?: null, $remarks ?: null, $me['id']]
    );
    db_all(
        'UPDATE administrative_records SET actions_taken = ?, updated_by = ? WHERE record_id = ?',
        [$routeAction ?: null, $me['id'], $id]
    );
    audit('ROUTE', 'administrative_records', $id, 'routed to=' . $routedTo);
    json_ok(['message' => 'Record routing added.']);
}

if ($action !== 'save') json_error(400, 'Unknown action.');
require_role(['Administrative Staff']);

$id = (int)($in['id'] ?? 0);
$title = trim((string)($in['document_title'] ?? ''));
$documentType = trim((string)($in['document_type'] ?? ''));
$reference = strtoupper(trim((string)($in['reference_no'] ?? '')));
$reference = preg_replace('/\s+/', '', $reference) ?? $reference;
$date = trim((string)($in['date_received'] ?? ''));
$originOffice = trim((string)($in['originating_office'] ?? ''));
$assigned = trim((string)($in['assigned_personnel'] ?? ''));
$subject = trim((string)($in['subject'] ?? ''));
$actions = trim((string)($in['actions_taken'] ?? ''));
$documentStatus = trim((string)($in['document_status'] ?? ''));
$approvalStatus = trim((string)($in['approval_status'] ?? ''));
$archiveLocation = trim((string)($in['archive_location'] ?? ''));
$isArchived = (int)($in['is_archived'] ?? 0) ? 1 : 0;
$errors = [];

if ($title === '') $errors['documentTitle'] = 'Document title is required.';
elseif (mb_strlen($title) > 255) $errors['documentTitle'] = 'Use no more than 255 characters.';
if ($documentType === '') $errors['documentType'] = 'Document type is required.';
elseif (mb_strlen($documentType) > 100) $errors['documentType'] = 'Use no more than 100 characters.';
if ($reference === '') $errors['recordReference'] = 'Reference number is required.';
elseif (mb_strlen($reference) > 100) $errors['recordReference'] = 'Use no more than 100 characters.';
elseif (!preg_match('/^[A-Z0-9][A-Z0-9\/._-]*$/', $reference)) $errors['recordReference'] = 'Use only letters, numbers, slash, dot, dash or underscore.';
elseif (db_value('SELECT 1 FROM administrative_records WHERE reference_no = ? AND record_id <> ?', [$reference, $id])) $errors['recordReference'] = 'This reference number already exists.';

$today = date('Y-m-d');
$dateValid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1;
if (!$dateValid) $errors['recordDate'] = 'Date received is required.';
elseif ($date > $today) $errors['recordDate'] = 'Date received cannot be in the future.';
else {
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    $dateErrors = DateTimeImmutable::getLastErrors();
    if (!$parsed || ($dateErrors !== false && ($dateErrors['warning'] || $dateErrors['error']))) $errors['recordDate'] = 'Enter a valid date.';
}

$documentStatuses = ['Received', 'Drafting', 'For Review', 'For Approval', 'Approved', 'Released', 'Archived'];
if (!in_array($documentStatus, $documentStatuses, true)) $errors['recordStatus'] = 'Choose a valid document status.';
$approvalStatuses = ['Pending', 'Reviewed', 'Approved', 'Rejected', 'Not Required'];
if (!in_array($approvalStatus, $approvalStatuses, true)) $errors['approvalStatus'] = 'Choose a valid approval status.';
if (mb_strlen($originOffice) > 150) $errors['originatingOffice'] = 'Use no more than 150 characters.';
if (mb_strlen($assigned) > 150) $errors['assignedPersonnel'] = 'Use no more than 150 characters.';
if (mb_strlen($subject) > 255) $errors['recordSubject'] = 'Use no more than 255 characters.';
if (mb_strlen($actions) > 1000) $errors['recordActions'] = 'Use no more than 1000 characters.';
if (mb_strlen($archiveLocation) > 255) $errors['archiveLocation'] = 'Use no more than 255 characters.';
if ($isArchived && $archiveLocation === '') $errors['archiveLocation'] = 'Archive location is required for archived records.';
if ($errors) json_error(422, 'Please correct the highlighted fields.', ['errors' => $errors]);

try {
    if ($id) {
        if (!db_value('SELECT 1 FROM administrative_records WHERE record_id = ?', [$id])) json_error(404, 'Administrative record not found.');
        db_all(
            'UPDATE administrative_records
             SET document_title=?, document_type=?, reference_no=?, date_received=?, originating_office=?,
                 assigned_personnel=?, subject=?, actions_taken=?, document_status=?, approval_status=?,
                 archive_location=?, is_archived=?, updated_by=?
             WHERE record_id=?',
            [$title, $documentType, $reference, $date, $originOffice ?: null, $assigned ?: null, $subject ?: null,
             $actions ?: null, $documentStatus, $approvalStatus, $archiveLocation ?: null, $isArchived, $me['id'], $id]
        );
        audit('UPDATE', 'administrative_records', $id, json_encode(['reference_no' => $reference], JSON_UNESCAPED_UNICODE));
        json_ok(['id' => $id, 'message' => 'Administrative record updated.']);
    }

    db_all(
        'INSERT INTO administrative_records
         (document_title, document_type, reference_no, date_received, originating_office, assigned_personnel,
          subject, actions_taken, document_status, approval_status, archive_location, is_archived, created_by, updated_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$title, $documentType, $reference, $date, $originOffice ?: null, $assigned ?: null, $subject ?: null,
         $actions ?: null, $documentStatus, $approvalStatus, $archiveLocation ?: null, $isArchived, $me['id'], $me['id']]
    );
    $newId = (int)db()->lastInsertId();
    audit('CREATE', 'administrative_records', $newId, json_encode(['reference_no' => $reference], JSON_UNESCAPED_UNICODE));
    json_ok(['id' => $newId, 'message' => 'Administrative record created.'], 201);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        json_error(422, 'Please correct the highlighted fields.', ['errors' => ['recordReference' => 'This reference number already exists.']]);
    }
    throw $e;
}
