<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/navigation.php';

/**
 * Shared SaaS Application Header, Sidebar & Topbar
 * Expected variables before including:
 * - array $user (from require_role())
 * - string $pageTitle
 * - array $breadcrumbs (optional, e.g. [['label' => 'HOD Portal'], ['label' => 'Dashboard']])
 * - string $activeNav (optional)
 * - bool $loadCharts (optional, default true)
 */
$pageTitle    = $pageTitle ?? 'Dashboard';
$breadcrumbs  = $breadcrumbs ?? [['label' => role_display_name((string) $user['role'])], ['label' => $pageTitle]];
$loadCharts   = $loadCharts ?? true;
$notifs       = get_user_notifications((int) $user['id'], 8);
$unreadCount  = get_unread_notification_count((int) $user['id']);
$flashes      = get_flashes();

// Compute clean 2-letter initials from user's full name
$nameParts = preg_split('/\s+/', trim((string) $user['full_name'])) ?: ['U'];
$filteredParts = array_values(array_filter($nameParts, fn($p) => !in_array(strtolower($p), ['dr.', 'prof.', 'mr.', 'ms.'], true)));
if (empty($filteredParts)) {
    $filteredParts = $nameParts;
}
$initials = strtoupper(substr($filteredParts[0], 0, 1) . (isset($filteredParts[1]) ? substr($filteredParts[1], 0, 1) : ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle . ' — ' . APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>">
</head>
<body>
<div class="app-shell">
    <div id="mobileBackdrop" class="mobile-backdrop" aria-hidden="true"></div>

    <?php require __DIR__ . '/sidebar.php'; ?>

    <div class="app-main">
        <header class="app-topbar">
            <div class="topbar-left">
                <button id="sidebarToggleBtn" class="icon-btn" type="button" aria-label="Toggle navigation sidebar" title="Toggle sidebar">
                    <?= obe_icon('menu', 18) ?>
                </button>
                <nav class="breadcrumbs" aria-label="Breadcrumb">
                    <?php foreach ($breadcrumbs as $idx => $crumb): ?>
                        <?php if ($idx > 0): ?>
                            <span aria-hidden="true">/</span>
                        <?php endif; ?>
                        <?php if ($idx === count($breadcrumbs) - 1): ?>
                            <strong><?= e($crumb['label']) ?></strong>
                        <?php elseif (!empty($crumb['href'])): ?>
                            <a href="<?= e(app_url((string) $crumb['href'])) ?>"><?= e($crumb['label']) ?></a>
                        <?php else: ?>
                            <span><?= e($crumb['label']) ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </nav>
            </div>

            <div class="topbar-right">
                <div class="obe-search-box topbar-search">
                    <?= obe_icon('search', 15) ?>
                    <input id="topbarQuickFilter" class="obe-input" type="search" placeholder="Filter tables on page..." aria-label="Filter dashboard tables">
                </div>

                <div class="obe-dropdown">
                    <button class="icon-btn" type="button" data-dropdown-toggle="notifDropdown" aria-label="Notifications" title="Notifications">
                        <?= obe_icon('bell', 18) ?>
                        <?php if ($unreadCount > 0): ?>
                            <span id="notifUnreadDot" class="notif-dot"><?= e((string) $unreadCount) ?></span>
                        <?php endif; ?>
                    </button>
                    <div id="notifDropdown" class="obe-dropdown-menu obe-dropdown-menu--wide" role="region" aria-label="Notifications">
                        <div class="dropdown-hdr">
                            <span>Notifications</span>
                            <?php if ($unreadCount > 0): ?>
                                <button id="markAllNotifsRead" data-api-url="<?= e(app_url('api/notifications.php')) ?>" class="obe-btn obe-btn--ghost obe-btn--sm" type="button">Mark all read</button>
                            <?php endif; ?>
                        </div>
                        <div class="notif-list">
                            <?php if (empty($notifs)): ?>
                                <div class="obe-empty" style="padding:24px 16px;">
                                    <div class="obe-empty-title">No notifications</div>
                                    <div class="obe-text-xs">You are up to date.</div>
                                </div>
                            <?php else: ?>
                                <?php foreach ($notifs as $nf): ?>
                                    <div class="notif-row <?= (int) $nf['is_read'] === 0 ? 'is-unread' : '' ?>"
                                         data-notif-id="<?= e((string) $nf['id']) ?>"
                                         data-api-url="<?= e(app_url('api/notifications.php')) ?>">
                                        <div class="notif-title"><?= e($nf['title']) ?></div>
                                        <div class="notif-msg"><?= e($nf['message']) ?></div>
                                        <div class="notif-time"><?= e(date('d M Y, H:i', strtotime((string) $nf['created_at']))) ?></div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="obe-dropdown">
                    <button class="profile-trigger" type="button" data-dropdown-toggle="profileDropdown" aria-label="User profile menu">
                        <span class="avatar-circle"><?= e($initials) ?></span>
                        <span class="profile-meta">
                            <span class="profile-name"><?= e($user['full_name']) ?></span>
                            <span class="profile-role"><?= e(role_display_name((string) $user['role'])) ?></span>
                        </span>
                    </button>
                    <div id="profileDropdown" class="obe-dropdown-menu" role="menu">
                        <div class="dropdown-hdr" style="flex-direction:column;align-items:flex-start;gap:2px;">
                            <span><?= e($user['full_name']) ?></span>
                            <span class="obe-text-xs obe-text-muted" style="font-weight:500;"><?= e($user['email']) ?></span>
                        </div>
                        <div style="padding:10px 14px;border-bottom:1px solid var(--obe-border);font-size:12px;color:var(--obe-muted);">
                            <div>Username: <strong><?= e($user['username']) ?></strong></div>
                            <div>Department: <strong><?= e($user['department']) ?></strong></div>
                            <?php if (!empty($user['roll_number'])): ?>
                                <div>Roll No: <strong><?= e($user['roll_number']) ?></strong></div>
                            <?php endif; ?>
                        </div>
                        <form method="post" action="<?= e(app_url('logout.php')) ?>" data-confirm-submit="Are you sure you want to sign out of OBE360?" data-confirm-title="Sign Out" data-confirm-btn="Sign Out">
                            <?= csrf_field() ?>
                            <button class="profile-menu-item profile-menu-item--danger" type="submit">
                                <?= obe_icon('logout', 16) ?>
                                <span>Sign Out Securely</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="app-content">
            <?php foreach ($flashes as $fl): ?>
                <div class="obe-alert <?= $fl['type'] === 'warning' ? 'obe-alert--warn' : ($fl['type'] === 'error' ? 'obe-alert--err' : 'obe-alert--info') ?>">
                    <?= e($fl['message']) ?>
                </div>
            <?php endforeach; ?>
