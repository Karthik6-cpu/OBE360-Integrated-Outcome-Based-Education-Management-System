<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

/**
 * Escape text safely for HTML output (XSS prevention).
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Build an application URL relative to BASE_URL.
 */
function app_url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    return $clean === '' ? (BASE_URL ?: '/') : (BASE_URL . '/' . $clean);
}

/**
 * Redirect cleanly and stop execution.
 */
function redirect(string $path): never
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $target = preg_match('#^https?://#i', $path) ? $path : app_url($path);
    header('Location: ' . $target, true, 302);
    exit;
}

/**
 * Return a JSON response with proper status code and terminate.
 *
 * @param array<string, mixed> $payload
 */
function json_response(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Store a one-time flash message in session.
 */
function set_flash(string $type, string $message): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message];
}

/**
 * Retrieve and clear all pending flash messages.
 *
 * @return array<int, array{type: string, message: string}>
 */
function get_flashes(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['_flashes'])) {
        return [];
    }
    $flashes = $_SESSION['_flashes'];
    unset($_SESSION['_flashes']);
    return $flashes;
}

/**
 * Compute normalized SHA-256 content hash for duplicate question detection.
 */
function normalize_text_hash(string $text): string
{
    $normalized = mb_strtolower(trim($text), 'UTF-8');
    $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;
    return hash('sha256', $normalized);
}

/**
 * Append an immutable record to audit_logs.
 *
 * @param array<string, mixed>|null $oldValues
 * @param array<string, mixed>|null $newValues
 * @param array<int, string>|null   $changedFields
 */
function audit_log(
    string $action,
    string $entityType,
    ?int $entityId = null,
    ?array $oldValues = null,
    ?array $newValues = null,
    ?array $changedFields = null,
    ?int $userId = null,
    ?string $userRole = null
): void {
    try {
        $pdo = db();
        if ($userId === null && isset($_SESSION['user']['id'])) {
            $userId   = (int) $_SESSION['user']['id'];
            $userRole = $userRole ?? (string) ($_SESSION['user']['role'] ?? '');
        }

        $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs
                (user_id, user_role, action, entity_type, entity_id, old_values, new_values, changed_fields, ip_address, user_agent)
             VALUES
                (:user_id, :user_role, :action, :entity_type, :entity_id, :old_values, :new_values, :changed_fields, :ip_address, :user_agent)'
        );
        $stmt->execute([
            ':user_id'        => $userId,
            ':user_role'      => $userRole,
            ':action'         => substr($action, 0, 80),
            ':entity_type'    => substr($entityType, 0, 60),
            ':entity_id'      => $entityId,
            ':old_values'     => $oldValues !== null ? json_encode($oldValues, JSON_UNESCAPED_UNICODE) : null,
            ':new_values'     => $newValues !== null ? json_encode($newValues, JSON_UNESCAPED_UNICODE) : null,
            ':changed_fields' => $changedFields !== null ? json_encode(array_values($changedFields), JSON_UNESCAPED_UNICODE) : null,
            ':ip_address'     => $ip !== '' ? $ip : null,
            ':user_agent'     => $ua !== '' ? $ua : null,
        ]);
    } catch (Throwable $e) {
        // Never crash user flow if logging fails during DB outage, but record to server error log
        error_log('[OBE360 Audit Log Error] ' . $e->getMessage());
    }
}

/**
 * Render a clean HTTP error page without leaking internals.
 */
function render_error_page(int $statusCode, string $title, string $message, ?string $backUrl = null): never
{
    http_response_code($statusCode);
    $safeBack = $backUrl ?? app_url('index.php');
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?= e((string) $statusCode . ' — ' . $title . ' | ' . APP_NAME) ?></title>
        <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>">
    </head>
    <body class="obe-center-page">
        <main class="obe-card-shell">
            <section class="obe-card-body">
                <span class="obe-badge obe-badge--err" style="margin-bottom:12px;">HTTP <?= e((string) $statusCode) ?></span>
                <h1><?= e($title) ?></h1>
                <p class="obe-subtitle"><?= e($message) ?></p>
                <a class="obe-btn" href="<?= e($safeBack) ?>">Return to Portal</a>
            </section>
        </main>
    </body>
    </html>
    <?php
    exit;
}

/**
 * Role label helper for UI display.
 */
function role_display_name(string $role): string
{
    return match ($role) {
        'hod'       => 'HOD / Academic Head',
        'admin'     => 'System Administrator',
        'exam_cell' => 'Examination Cell',
        'faculty'   => 'Faculty',
        'student'   => 'Student',
        default     => ucfirst($role),
    };
}
