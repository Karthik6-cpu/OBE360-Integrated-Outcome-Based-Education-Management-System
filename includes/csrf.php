<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Initialize a hardened PHP session with idle timeout enforcement.
 */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => BASE_URL !== '' ? BASE_URL : '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();

    // Enforce idle session timeout for authenticated users
    if (isset($_SESSION['user']) && isset($_SESSION['last_activity'])) {
        if ((time() - (int) $_SESSION['last_activity']) > SESSION_IDLE_TIMEOUT) {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
            }
            session_destroy();
            session_start();
            set_flash('warning', 'Your session expired due to inactivity. Please sign in again.');
            return;
        }
    }

    $_SESSION['last_activity'] = time();
}

/**
 * Get or generate the per-session CSRF token.
 */
function csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION[CSRF_TOKEN_NAME]) || !is_string($_SESSION[CSRF_TOKEN_NAME])) {
        $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CSRF_TOKEN_NAME];
}

/**
 * Render hidden CSRF form input.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="' . e(CSRF_TOKEN_NAME) . '" value="' . e(csrf_token()) . '">';
}

/**
 * Verify submitted CSRF token (form field or X-CSRF-Token header).
 */
function verify_csrf_token(?string $provided = null): bool
{
    start_secure_session();
    $sessionToken = $_SESSION[CSRF_TOKEN_NAME] ?? '';
    if (!is_string($sessionToken) || $sessionToken === '') {
        return false;
    }

    $candidate = $provided
        ?? ($_POST[CSRF_TOKEN_NAME] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));

    if (!is_string($candidate) || $candidate === '') {
        return false;
    }

    return hash_equals($sessionToken, $candidate);
}

/**
 * Enforce CSRF verification on state-changing requests.
 */
function require_csrf(bool $isApi = false): void
{
    if (!verify_csrf_token()) {
        if ($isApi) {
            json_response([
                'ok'    => false,
                'error' => 'Invalid or missing CSRF security token.',
            ], 403);
        }
        render_error_page(
            403,
            'Security Verification Failed',
            'Your request could not be verified (invalid or expired CSRF token). Please go back, refresh the page, and try again.'
        );
    }
}
