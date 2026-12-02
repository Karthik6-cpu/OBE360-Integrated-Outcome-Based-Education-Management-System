<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../includes/notifications.php';

$user = api_bootstrap();
$userId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    json_response([
        'ok'            => true,
        'unread_count'  => get_unread_notification_count($userId),
        'notifications' => get_user_notifications($userId, 10),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw ?: '{}', true);
    if (!is_array($body)) {
        $body = $_POST;
    }

    $action = (string) ($body['action'] ?? '');
    if ($action === 'mark_all_read') {
        mark_notification_read($userId, null);
        json_response(['ok' => true, 'unread_count' => 0]);
    }

    if ($action === 'mark_read') {
        $notifId = (int) ($body['notification_id'] ?? 0);
        if ($notifId <= 0) {
            json_response(['ok' => false, 'error' => 'Invalid notification ID.'], 422);
        }
        mark_notification_read($userId, $notifId);
        json_response([
            'ok'           => true,
            'unread_count' => get_unread_notification_count($userId),
        ]);
    }

    json_response(['ok' => false, 'error' => 'Unsupported notification action.'], 422);
}

json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
