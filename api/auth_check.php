<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

/**
 * Shared API bootstrap: enforces JSON headers, authentication, optional role check, and CSRF on mutations.
 *
 * @param string|array<int, string>|null $allowedRoles
 * @return array<string, mixed>
 */
function api_bootstrap(string|array|null $allowedRoles = null, bool $requireCsrfOnWrite = true): array
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $user = $allowedRoles !== null
        ? require_role($allowedRoles, true)
        : require_login(true);

    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($requireCsrfOnWrite && in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        require_csrf(true);
    }

    return $user;
}
