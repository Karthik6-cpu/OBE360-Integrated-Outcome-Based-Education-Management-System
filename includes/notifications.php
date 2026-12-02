<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Fetch latest notifications scoped strictly to a user.
 *
 * @return array<int, array<string, mixed>>
 */
function get_user_notifications(int $userId, int $limit = 8): array
{
    $stmt = db()->prepare(
        'SELECT id, title, message, category, link_url, is_read, created_at
         FROM notifications
         WHERE user_id = :uid
         ORDER BY is_read ASC, created_at DESC
         LIMIT :lim'
    );
    $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function get_unread_notification_count(int $userId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0');
    $stmt->execute([':uid' => $userId]);
    return (int) $stmt->fetchColumn();
}

function mark_notification_read(int $userId, ?int $notificationId = null): void
{
    if ($notificationId === null) {
        $stmt = db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :uid AND is_read = 0');
        $stmt->execute([':uid' => $userId]);
        return;
    }

    $stmt = db()->prepare('UPDATE notifications SET is_read = 1 WHERE id = :nid AND user_id = :uid');
    $stmt->execute([':nid' => $notificationId, ':uid' => $userId]);
}
