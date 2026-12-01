<?php
/**
 * Shared bootstrap for JSON API endpoints.
 */

require_once __DIR__ . '/../../config/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// Keep JSON floats compact (some PHP builds set this to 100).
ini_set('serialize_precision', '-1');

set_exception_handler(static function (Throwable $e): void {
    error_log('API error: ' . $e->getMessage());

    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Unexpected server error.',
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
});

function jsonResponse(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

function jsonError(string $message, int $status = 400, array $extra = []): never
{
    jsonResponse(['ok' => false, 'error' => $message] + $extra, $status);
}

function requireApiMethod(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: ' . $method);
        jsonError('Method not allowed.', 405);
    }
}

function requireApiLogin(): void
{
    global $pdo;

    if (!isset($_SESSION['user_id'])) {
        jsonError('Please sign in to continue.', 401);
    }

    $timeout = defined('SESSION_TIMEOUT') ? SESSION_TIMEOUT : 1800;

    if (
        isset($_SESSION['last_activity'])
        && (time() - (int) $_SESSION['last_activity']) >= $timeout
    ) {
        logActivity(
            $pdo,
            $_SESSION['user_id'],
            $_SESSION['user_email'] ?? null,
            'logout-session-timeout',
            'success'
        );

        endUserSession($pdo);

        $_SESSION = [];

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }

        jsonError('Your session expired. Please sign in again.', 401);
    }

    $_SESSION['last_activity'] = time();
}

function requireApiRole(array $roles): void
{
    if (!isset($_SESSION['user_id'])) {
        jsonError('Please sign in to continue.', 401);
    }

    if (!in_array($_SESSION['user_role'] ?? null, $roles, true)) {
        jsonError('You do not have permission to do that.', 403);
    }
}

function requireApiCsrf(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '';

    if (!verifyCsrfToken($token)) {
        jsonError('Invalid CSRF token.', 403);
    }
}

function apiInput(): array
{
    $raw = file_get_contents('php://input');

    if ($raw === false || trim($raw) === '') {
        return $_POST;
    }

    $decoded = json_decode($raw, true);

    if (!is_array($decoded)) {
        jsonError('Invalid JSON body.');
    }

    return $decoded;
}

function apiBool(mixed $value): int
{
    return in_array($value, [true, 1, '1', 'true', 'on', 'yes'], true) ? 1 : 0;
}
