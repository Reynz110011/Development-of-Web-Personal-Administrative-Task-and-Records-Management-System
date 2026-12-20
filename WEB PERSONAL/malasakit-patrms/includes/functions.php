<?php
declare(strict_types=1);

const DEFAULT_PAGE_SIZE = 10;

function config(string $key, $default = null)
{
    return $GLOBALS['config'][$key] ?? $default;
}

/* ---------- JSON responses ---------- */
function json_ok(array $data = [], int $status = 200): never
{
    http_response_code($status);
    echo json_encode(['ok' => true] + $data, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_error(int $status, string $message, array $extra = []): never
{
    http_response_code($status);
    echo json_encode(['ok' => false, 'message' => $message] + $extra, JSON_UNESCAPED_UNICODE);
    exit;
}

function require_method(string $method): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        header('Allow: ' . $method);
        json_error(405, 'Method not allowed.');
    }
}

function pagination(): array
{
    $page = max(1, (int)($_GET['page'] ?? 1));

    return [
        'page' => $page,
        'per_page' => DEFAULT_PAGE_SIZE,
        'offset' => ($page - 1) * DEFAULT_PAGE_SIZE,
    ];
}

function valid_iso_date(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    $errors = DateTimeImmutable::getLastErrors();

    return $parsed !== false &&
        ($errors === false || ($errors['warning'] === 0 && $errors['error'] === 0));
}

/** Decode the JSON request body into an array. */
function json_input(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false) {
        json_error(400, 'Unable to read the request body.');
    }

    $data = json_decode($raw, true);
    if (!is_array($data) && $raw !== '') {
        json_error(400, 'Invalid JSON request body.');
    }

    return is_array($data) ? $data : [];
}

/* ---------- CSRF (token is sent back by the browser in the X-CSRF-Token header) ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_verify(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if ($sent === '' || !hash_equals($_SESSION['csrf'] ?? '', $sent)) {
        json_error(419, 'Your session token expired. Please try again.');
    }
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '';
}

/* Fallback for PHP builds without the mbstring extension. */
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $s): int
    {
        return preg_match_all('/./us', $s) ?: 0;
    }
}