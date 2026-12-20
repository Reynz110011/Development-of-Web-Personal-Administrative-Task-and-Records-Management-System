<?php
/**
 * Administrative Staff: Documentary Submissions and Deadline Reminders
 *
 * GET  ?q=&status=all&page=1
 * POST {action:'save', id?, report_name, report_category, reporting_period, due_date,
 *       submission_status, submitted_date, reference_no, remarks}
 */
require __DIR__ . '/../../includes/bootstrap.php';

$me = require_role(['Administrative Staff']);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    db_all(
        "UPDATE documentary_submissions
            SET submission_status = 'Late'
          WHERE submitted_date IS NULL
            AND due_date < CURDATE()
            AND submission_status NOT IN ('Submitted','Late','Cancelled')"
    );
    db_all(
        "UPDATE documentary_submissions
            SET submission_status = 'Due'
          WHERE submitted_date IS NULL
            AND due_date = CURDATE()
            AND submission_status NOT IN ('Submitted','Due','Cancelled')"
    );
    db_all(
        "UPDATE documentary_submissions
            SET submission_status = 'Upcoming'
          WHERE submitted_date IS NULL
            AND due_date > CURDATE()
            AND submission_status NOT IN ('Upcoming','Submitted','Cancelled')"
    );
    $q = trim((string)($_GET['q'] ?? ''));
    $status = trim((string)($_GET['status'] ?? 'all'));
    $status = in_array($status, ['all', 'Upcoming', 'Due', 'Submitted', 'Late', 'Cancelled'], true) ? $status : 'all';
    $pagination = pagination();
    $page = $pagination['page'];

    $where = [];
    $params = [];
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(report_name LIKE ? OR report_category LIKE ? OR reference_no LIKE ? OR remarks LIKE ?)';
        array_push($params, $like, $like, $like, $like);
    }
    if ($status !== 'all') {
        $where[] = 'submission_status = ?';
        $params[] = $status;
    }
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $total = (int)db_value("SELECT COUNT(*) FROM documentary_submissions $w", $params);
    $offset = $pagination['offset'];
    $rows = db_all(
        "SELECT submission_id, report_name, report_category, reporting_period, due_date,
                submission_status, submitted_date, reference_no, remarks, created_at, updated_at
           FROM documentary_submissions
           $w
          ORDER BY
            CASE WHEN submission_status = 'Submitted' THEN 1 ELSE 0 END,
            due_date ASC,
            submission_id DESC
          LIMIT " . DEFAULT_PAGE_SIZE . " OFFSET $offset",
        $params
    );

    $summary = db_one(
        "SELECT COUNT(*) AS all_count,
                SUM(submission_status = 'Upcoming') AS upcoming_count,
                SUM(submission_status = 'Due') AS due_count,
                SUM(submission_status = 'Submitted') AS submitted_count,
                SUM(submission_status = 'Late') AS late_count
           FROM documentary_submissions"
    );

    json_ok([
        'submissions' => array_map(fn($r) => [
            'id' => (int)$r['submission_id'],
            'report_name' => $r['report_name'],
            'report_category' => $r['report_category'],
            'reporting_period' => $r['reporting_period'],
            'due_date' => $r['due_date'],
            'submission_status' => $r['submission_status'],
            'submitted_date' => $r['submitted_date'],
            'reference_no' => $r['reference_no'],
            'remarks' => $r['remarks'],
        ], $rows),
        'total' => $total,
        'page' => $page,
        'per_page' => DEFAULT_PAGE_SIZE,
        'summary' => [
            'all' => (int)($summary['all_count'] ?? 0),
            'upcoming' => (int)($summary['upcoming_count'] ?? 0),
            'due' => (int)($summary['due_count'] ?? 0),
            'submitted' => (int)($summary['submitted_count'] ?? 0),
            'late' => (int)($summary['late_count'] ?? 0),
        ],
    ]);
}

require_method('POST');
csrf_verify();
$in = json_input();
$action = (string)($in['action'] ?? 'save');
if ($action !== 'save') json_error(400, 'Unknown action.');

$id = (int)($in['id'] ?? 0);
$reportName = trim((string)($in['report_name'] ?? ''));
$category = trim((string)($in['report_category'] ?? ''));
$period = trim((string)($in['reporting_period'] ?? ''));
$due = trim((string)($in['due_date'] ?? ''));
$status = trim((string)($in['submission_status'] ?? ''));
$submitted = trim((string)($in['submitted_date'] ?? ''));
$reference = strtoupper(trim((string)($in['reference_no'] ?? '')));
$remarks = trim((string)($in['remarks'] ?? ''));
$errors = [];
$today = date('Y-m-d');

if ($reportName === '') $errors['reportName'] = 'Report name is required.';
elseif (mb_strlen($reportName) > 255) $errors['reportName'] = 'Use no more than 255 characters.';
if ($category === '') $errors['reportCategory'] = 'Report category is required.';
elseif (mb_strlen($category) > 100) $errors['reportCategory'] = 'Use no more than 100 characters.';
if (!in_array($period, ['Monthly', 'Quarterly', 'Annual', 'As Needed'], true)) $errors['reportingPeriod'] = 'Choose a valid reporting period.';
if (!valid_iso_date($due)) $errors['submissionDueDate'] = 'Due date is required.';
if (!in_array($status, ['Upcoming', 'Due', 'Submitted', 'Late', 'Cancelled'], true)) $errors['submissionStatus'] = 'Choose a valid status.';
if ($submitted !== '' && !valid_iso_date($submitted)) $errors['submittedDate'] = 'Enter a valid submitted date.';
if ($submitted !== '' && $submitted > $today) $errors['submittedDate'] = 'Submitted date cannot be in the future.';
if ($status === 'Submitted' && $submitted === '') $errors['submittedDate'] = 'Submitted date is required.';
if ($submitted !== '' && $submitted > $due) $status = 'Late';
if (mb_strlen($reference) > 100) $errors['submissionReference'] = 'Use no more than 100 characters.';
elseif ($reference !== '' && !preg_match('/^[A-Z0-9][A-Z0-9\/._-]*$/', $reference)) $errors['submissionReference'] = 'Use only letters, numbers, slash, dot, dash or underscore.';
if (mb_strlen($remarks) > 1000) $errors['remarks'] = 'Use no more than 1000 characters.';
if ($errors) json_error(422, 'Please correct the highlighted fields.', ['errors' => $errors]);

try {
    if ($id) {
        if (!db_value('SELECT 1 FROM documentary_submissions WHERE submission_id = ?', [$id])) json_error(404, 'Submission not found.');
        db_all(
            'UPDATE documentary_submissions
             SET report_name=?, report_category=?, reporting_period=?, due_date=?, submission_status=?,
                 submitted_date=?, reference_no=?, remarks=?, updated_by=?
             WHERE submission_id=?',
            [$reportName, $category, $period, $due, $status, $submitted ?: null,
             $reference ?: null, $remarks ?: null, $me['id'], $id]
        );
        audit('UPDATE', 'documentary_submissions', $id, json_encode(['report_name' => $reportName, 'submission_status' => $status], JSON_UNESCAPED_UNICODE));
        json_ok(['id' => $id, 'message' => 'Documentary submission updated.']);
    }

    db_all(
        'INSERT INTO documentary_submissions
         (report_name, report_category, reporting_period, due_date, submission_status,
          submitted_date, reference_no, remarks, created_by, updated_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$reportName, $category, $period, $due, $status, $submitted ?: null,
         $reference ?: null, $remarks ?: null, $me['id'], $me['id']]
    );
    $newId = (int)db()->lastInsertId();
    audit('CREATE', 'documentary_submissions', $newId, json_encode(['report_name' => $reportName, 'submission_status' => $status], JSON_UNESCAPED_UNICODE));
    json_ok(['id' => $newId, 'message' => 'Documentary submission created.'], 201);
} catch (Throwable $e) {
    throw $e;
}
