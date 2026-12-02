<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../includes/admin_service.php';

$user = api_bootstrap(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $search = (string) ($_GET['q'] ?? '');
    $role   = (string) ($_GET['role'] ?? 'all');
    json_response([
        'ok'    => true,
        'users' => admin_list_users($search, $role),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw ?: '{}', true);
    if (!is_array($body)) {
        $body = $_POST;
    }

    $action   = (string) ($body['action'] ?? '');
    $targetId = (int) ($body['user_id'] ?? 0);

    try {
        if ($action === 'toggle_status') {
            if ($targetId <= 0) {
                json_response(['ok' => false, 'error' => 'Valid user_id is required.'], 422);
            }
            $newState = admin_toggle_user_status($targetId, (int) $user['id']);
            json_response([
                'ok'        => true,
                'is_active' => $newState,
                'message'   => $newState === 1 ? 'User account activated.' : 'User account deactivated.',
            ]);
        }

        if ($action === 'reset_password') {
            if ($targetId <= 0) {
                json_response(['ok' => false, 'error' => 'Valid user_id is required.'], 422);
            }
            admin_reset_user_password($targetId, (string) ($body['new_password'] ?? ''));
            json_response(['ok' => true, 'message' => 'Password reset completed securely.']);
        }

        json_response(['ok' => false, 'error' => 'Unsupported action.'], 422);
    } catch (InvalidArgumentException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log('[OBE360 Admin API Error] ' . $e->getMessage());
        json_response(['ok' => false, 'error' => 'Operation failed.'], 500);
    }
}

json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
