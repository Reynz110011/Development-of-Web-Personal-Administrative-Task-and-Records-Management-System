<?php
declare(strict_types=1);

require __DIR__ . '/../../includes/bootstrap.php';
require_role(['System Administrator']);

const MASTERFILE_NAME_MAX_LENGTH = 150;
const MASTERFILE_DESCRIPTION_MAX_LENGTH = 255;
const MASTERFILE_CODE_MAX_LENGTH = 30;

$entities = [
    'document-types' => [
        'table' => 'mf_document_types',
        'id' => 'document_type_id',
        'name' => 'name',
        'has_description' => true,
        'label' => 'Document type',
    ],
    'facilities' => [
        'table' => 'mf_facilities',
        'id' => 'facility_id',
        'name' => 'facility_name',
        'code' => 'facility_code',
        'has_description' => false,
        'label' => 'Facility',
    ],
    'statuses' => [
        'table' => 'mf_statuses',
        'id' => 'status_id',
        'name' => 'name',
        'has_description' => true,
        'label' => 'Status',
    ],
    'priorities' => [
        'table' => 'mf_priorities',
        'id' => 'priority_id',
        'name' => 'name',
        'has_description' => true,
        'label' => 'Priority',
    ],
    'report-types' => [
        'table' => 'mf_report_types',
        'id' => 'report_type_id',
        'name' => 'name',
        'period' => 'reporting_period',
        'has_description' => true,
        'label' => 'Report type',
    ],
    'archive-locations' => [
        'table' => 'mf_archive_locations',
        'id' => 'archive_location_id',
        'name' => 'name',
        'has_description' => true,
        'label' => 'Archive location',
    ],
];

$entity = (string)($_GET['entity'] ?? '');
if (!isset($entities[$entity])) {
    json_error(400, 'Unknown masterfile.');
}

$configuration = $entities[$entity];
$table = $configuration['table'];
$idColumn = $configuration['id'];
$nameColumn = $configuration['name'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $search = trim((string)($_GET['q'] ?? ''));
    $requestedStatus = (string)($_GET['status'] ?? 'all');
    $status = in_array($requestedStatus, ['active', 'inactive', 'all'], true)
        ? $requestedStatus
        : 'all';
    $pagination = pagination();
    $page = $pagination['page'];
    $where = [];
    $params = [];

    if ($search !== '') {
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $searchColumns = [$nameColumn . ' LIKE ?'];

        if (isset($configuration['code'])) {
            $searchColumns[] = $configuration['code'] . ' LIKE ?';
        }
        if ($configuration['has_description']) {
            $searchColumns[] = 'description LIKE ?';
        }

        $where[] = '(' . implode(' OR ', $searchColumns) . ')';
        $params = array_fill(0, count($searchColumns), $like);
    }

    if ($status === 'active') {
        $where[] = 'is_active=1';
    }
    if ($status === 'inactive') {
        $where[] = 'is_active=0';
    }

    $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $total = (int)db_value("SELECT COUNT(*) FROM $table $whereClause", $params);
    $offset = $pagination['offset'];

    $columns = "$idColumn, $nameColumn AS item_name, is_active";
    if ($configuration['has_description']) {
        $columns .= ', description';
    }
    if (isset($configuration['code'])) {
        $columns .= ", {$configuration['code']} AS item_code";
    }
    if (isset($configuration['period'])) {
        $columns .= ', reporting_period';
    }

    $rows = db_all(
        "SELECT $columns FROM $table $whereClause ORDER BY $nameColumn LIMIT " .
        DEFAULT_PAGE_SIZE . " OFFSET $offset",
        $params
    );

    $items = array_map(function (array $row) use ($idColumn): array {
        $item = [
            'id' => (int)$row[$idColumn],
            'name' => $row['item_name'],
            'description' => $row['description'] ?? null,
            'is_active' => (bool)$row['is_active'],
        ];
        if (isset($row['item_code'])) {
            $item['code'] = $row['item_code'];
        }
        if (isset($row['reporting_period'])) {
            $item['reporting_period'] = $row['reporting_period'];
        }
        return $item;
    }, $rows);

    json_ok([
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'per_page' => DEFAULT_PAGE_SIZE,
    ]);
}

require_method('POST');
csrf_verify();

$input = json_input();
$action = (string)($input['action'] ?? 'save');
$id = (int)($input['id'] ?? 0);

if ($action === 'toggle') {
    $row = db_one("SELECT $idColumn, is_active FROM $table WHERE $idColumn=?", [$id]);
    if (!$row) {
        json_error(404, $configuration['label'] . ' not found.');
    }

    $newStatus = $row['is_active'] ? 0 : 1;
    db_all("UPDATE $table SET is_active=? WHERE $idColumn=?", [$newStatus, $id]);
    audit($newStatus ? 'ACTIVATE' : 'DEACTIVATE', $table, $id);
    json_ok([
        'is_active' => (bool)$newStatus,
        'message' => $newStatus
            ? $configuration['label'] . ' activated.'
            : $configuration['label'] . ' deactivated.',
    ]);
}

if ($action !== 'save') {
    json_error(400, 'Unknown action.');
}

$name = trim((string)($input['name'] ?? ''));
$description = trim((string)($input['description'] ?? ''));
$code = strtoupper(trim((string)($input['code'] ?? '')));
$period = trim((string)($input['reporting_period'] ?? 'As Needed'));
$errors = [];

if ($name === '') {
    $errors['name'] = $configuration['label'] . ' name is required.';
} elseif (mb_strlen($name) > MASTERFILE_NAME_MAX_LENGTH) {
    $errors['name'] = 'Use no more than ' . MASTERFILE_NAME_MAX_LENGTH . ' characters.';
} elseif (db_value("SELECT 1 FROM $table WHERE $nameColumn=? AND $idColumn<>?", [$name, $id])) {
    $errors['name'] = 'That name already exists.';
}

if (mb_strlen($description) > MASTERFILE_DESCRIPTION_MAX_LENGTH) {
    $errors['description'] =
        'Use no more than ' . MASTERFILE_DESCRIPTION_MAX_LENGTH . ' characters.';
}

if (isset($configuration['code'])) {
    if ($code === '') {
        $errors['code'] = 'Facility code is required.';
    } elseif (mb_strlen($code) > MASTERFILE_CODE_MAX_LENGTH) {
        $errors['code'] =
            'Use no more than ' . MASTERFILE_CODE_MAX_LENGTH . ' characters.';
    } elseif (db_value(
        "SELECT 1 FROM $table WHERE {$configuration['code']}=? AND $idColumn<>?",
        [$code, $id]
    )) {
        $errors['code'] = 'That facility code already exists.';
    }
}

if (isset($configuration['period']) &&
    !in_array($period, ['Monthly', 'Quarterly', 'Annual', 'As Needed'], true)) {
    $errors['reporting_period'] = 'Choose a valid reporting period.';
}

if ($errors) {
    json_error(422, 'Please correct the highlighted fields.', ['errors' => $errors]);
}

if ($id) {
    if (!db_value("SELECT 1 FROM $table WHERE $idColumn=?", [$id])) {
        json_error(404, $configuration['label'] . ' not found.');
    }

    if (isset($configuration['code'])) {
        db_all(
            "UPDATE $table SET {$configuration['code']}=?, $nameColumn=? WHERE $idColumn=?",
            [$code, $name, $id]
        );
    } elseif (isset($configuration['period'])) {
        db_all(
            "UPDATE $table SET $nameColumn=?, reporting_period=?, description=? WHERE $idColumn=?",
            [$name, $period, $description ?: null, $id]
        );
    } elseif ($configuration['has_description']) {
        db_all(
            "UPDATE $table SET $nameColumn=?, description=? WHERE $idColumn=?",
            [$name, $description ?: null, $id]
        );
    } else {
        db_all(
            "UPDATE $table SET $nameColumn=? WHERE $idColumn=?",
            [$name, $id]
        );
    }

    audit('UPDATE', $table, $id);
    json_ok(['id' => $id, 'message' => $configuration['label'] . ' updated.']);
}

if (isset($configuration['code'])) {
    db_all(
        "INSERT INTO $table ({$configuration['code']}, $nameColumn) VALUES (?,?)",
        [$code, $name]
    );
} elseif (isset($configuration['period'])) {
    db_all(
        "INSERT INTO $table ($nameColumn, reporting_period, description) VALUES (?,?,?)",
        [$name, $period, $description ?: null]
    );
} elseif ($configuration['has_description']) {
    db_all(
        "INSERT INTO $table ($nameColumn, description) VALUES (?,?)",
        [$name, $description ?: null]
    );
} else {
    db_all(
        "INSERT INTO $table ($nameColumn) VALUES (?)",
        [$name]
    );
}

$newId = (int)db()->lastInsertId();
audit('CREATE', $table, $newId);
json_ok(
    ['id' => $newId, 'message' => $configuration['label'] . ' created.'],
    201
);
