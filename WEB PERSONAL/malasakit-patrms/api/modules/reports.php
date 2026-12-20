<?php
/**
 * Authorized role report summaries.
 *
 * Allowed: System Administrator, Administrative Staff, Cluster/Unit Head,
 * Approving Authority, and Records Personnel.
 *
 * GET ?type=monthly-accomplishments|patient-assistance|facility-compliance|me-findings|submissions|tasks
 *     &from=YYYY-MM-DD&to=YYYY-MM-DD
 */
require __DIR__ . '/../../includes/bootstrap.php';

$me = require_role([
    'System Administrator',
    'Administrative Staff',
    'Cluster/Unit Head',
    'Approving Authority',
    'Records Personnel',
]);

require_method('GET');

$type = trim((string)($_GET['type'] ?? 'monthly-accomplishments'));
$from = trim((string)($_GET['from'] ?? ''));
$to = trim((string)($_GET['to'] ?? ''));

function report_date_filter(string $column, string $from, string $to): array
{
    $where = [];
    $params = [];
    if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
        $where[] = "$column >= ?";
        $params[] = $from;
    }
    if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $where[] = "$column <= ?";
        $params[] = $to;
    }
    return [$where, $params];
}

switch ($type) {
    case 'monthly-accomplishments':
        [$where, $params] = report_date_filter('created_at', $from, $to);
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $assistance = db_one("SELECT COUNT(*) AS total,
                                     SUM(status = 'Completed') AS completed
                                FROM assistance_requests $whereSql", $params);
        $records = db_one("SELECT COUNT(*) AS total,
                                  SUM(is_archived = 1) AS archived
                             FROM administrative_records $whereSql", $params);
        $tasks = db_one("SELECT COUNT(*) AS total,
                                SUM(task_status = 'Completed') AS completed
                           FROM administrative_tasks $whereSql", $params);
        $submissions = db_one("SELECT COUNT(*) AS total,
                                      SUM(submission_status = 'Submitted') AS submitted
                                 FROM documentary_submissions $whereSql", $params);
        json_ok([
            'title' => 'Monthly Program Accomplishments',
            'headers' => ['Metric', 'Count'],
            'rows' => [
                ['Assistance requests', (int)($assistance['total'] ?? 0)],
                ['Completed assistance requests', (int)($assistance['completed'] ?? 0)],
                ['Administrative records', (int)($records['total'] ?? 0)],
                ['Archived records', (int)($records['archived'] ?? 0)],
                ['Administrative tasks', (int)($tasks['total'] ?? 0)],
                ['Completed tasks', (int)($tasks['completed'] ?? 0)],
                ['Documentary submissions', (int)($submissions['total'] ?? 0)],
                ['Submitted reports', (int)($submissions['submitted'] ?? 0)],
            ],
        ]);

    case 'patient-assistance':
        [$where, $params] = report_date_filter('date_received', $from, $to);
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $rows = db_all(
            "SELECT reference_no, requester_name, assistance_type, date_received, status
               FROM assistance_requests $whereSql
              ORDER BY date_received DESC, reference_no",
            $params
        );
        json_ok([
            'title' => 'Patient Assistance Data',
            'headers' => ['Reference', 'Requester', 'Assistance Type', 'Date Received', 'Status'],
            'rows' => array_map(fn($r) => [
                $r['reference_no'], $r['requester_name'], $r['assistance_type'], $r['date_received'], $r['status'],
            ], $rows),
        ]);

    case 'facility-compliance':
        [$where, $params] = report_date_filter('date_identified', $from, $to);
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $rows = db_all(
            "SELECT facility_name, finding_type, finding_status, priority, date_identified, due_date
               FROM me_findings $whereSql
              ORDER BY date_identified DESC",
            $params
        );
        json_ok([
            'title' => 'Health Facility Compliance',
            'headers' => ['Facility', 'Finding Type', 'Status', 'Priority', 'Date Identified', 'Due Date'],
            'rows' => array_map(fn($r) => [
                $r['facility_name'] ?: '—', $r['finding_type'], $r['finding_status'],
                $r['priority'], $r['date_identified'], $r['due_date'] ?: '—',
            ], $rows),
        ]);

    case 'me-findings':
        [$where, $params] = report_date_filter('date_identified', $from, $to);
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $rows = db_all(
            "SELECT finding_title, facility_name, description, corrective_action,
                    responsible_person, finding_status, priority, due_date, date_resolved
               FROM me_findings $whereSql
              ORDER BY date_identified DESC",
            $params
        );
        json_ok([
            'title' => 'M&E Findings and Corrective Actions',
            'headers' => ['Finding', 'Facility', 'Description', 'Corrective Action', 'Responsible Person', 'Status', 'Priority', 'Due Date', 'Resolved'],
            'rows' => array_map(fn($r) => [
                $r['finding_title'], $r['facility_name'] ?: '—', $r['description'],
                $r['corrective_action'] ?: '—', $r['responsible_person'] ?: '—',
                $r['finding_status'], $r['priority'], $r['due_date'] ?: '—', $r['date_resolved'] ?: '—',
            ], $rows),
        ]);

    case 'submissions':
        [$where, $params] = report_date_filter('due_date', $from, $to);
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $rows = db_all(
            "SELECT report_name, report_category, reporting_period, due_date,
                    submission_status, submitted_date, reference_no
               FROM documentary_submissions $whereSql
              ORDER BY due_date ASC",
            $params
        );
        json_ok([
            'title' => 'Required Reports and Documentary Submissions',
            'headers' => ['Report', 'Category', 'Period', 'Due Date', 'Status', 'Submitted Date', 'Reference'],
            'rows' => array_map(fn($r) => [
                $r['report_name'], $r['report_category'], $r['reporting_period'],
                $r['due_date'], $r['submission_status'], $r['submitted_date'] ?: '—', $r['reference_no'] ?: '—',
            ], $rows),
        ]);

    case 'tasks':
        [$where, $params] = report_date_filter('due_date', $from, $to);
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $rows = db_all(
            "SELECT t.task_title, u.full_name AS assignee, t.priority, t.task_status,
                    t.due_date, t.date_completed
               FROM administrative_tasks t
               LEFT JOIN mf_users u ON u.user_id = t.assigned_to
               $whereSql
              ORDER BY t.due_date ASC",
            $params
        );
        json_ok([
            'title' => 'Outstanding Tasks and Corrective Actions',
            'headers' => ['Task', 'Assignee', 'Priority', 'Status', 'Due Date', 'Completed'],
            'rows' => array_map(fn($r) => [
                $r['task_title'], $r['assignee'] ?: 'Unassigned', $r['priority'],
                $r['task_status'], $r['due_date'] ?: '—', $r['date_completed'] ?: '—',
            ], $rows),
        ]);

    default:
        json_error(400, 'Unknown report type.');
}
