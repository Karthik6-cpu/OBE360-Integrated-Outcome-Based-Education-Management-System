<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';

$scopeRole = $_GET['role'] ?? null;
if (is_string($scopeRole) && in_array($scopeRole, OBE360_ROLES, true)) {
    $user = api_bootstrap($scopeRole);
} else {
    $user = api_bootstrap();
}

json_response([
    'ok'   => true,
    'user' => [
        'id'        => $user['id'],
        'username'  => $user['username'],
        'full_name' => $user['full_name'],
        'role'      => $user['role'],
    ],
    'csrf_verified' => ($_SERVER['REQUEST_METHOD'] === 'POST'),
]);
