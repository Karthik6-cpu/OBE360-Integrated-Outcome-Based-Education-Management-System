<?php
declare(strict_types=1);

/**
 * Shared Collapsible Sidebar Component
 * Expects $user, $activeNav (optional).
 */
$navItems  = get_role_navigation((string) $user['role']);
$activeKey = $activeNav ?? 'dashboard';
?>
<aside class="app-sidebar" aria-label="Primary Sidebar Navigation">
    <div class="app-sidebar-brand">
        <a class="app-brand-link" href="<?= e(app_url(role_dashboard_path((string) $user['role']))) ?>">
            <img class="app-brand-logo" src="<?= e(app_url('assets/images/obe360-logo.svg')) ?>" alt="OBE360">
            <span class="app-brand-text">
                <span class="app-brand-name"><?= e(APP_NAME) ?></span>
                <span class="app-brand-tag">Academic Intelligence</span>
            </span>
        </a>
    </div>

    <nav class="app-sidebar-nav">
        <?php foreach ($navItems as $item): ?>
            <?php if (isset($item['section'])): ?>
                <div class="nav-section-label"><?= e($item['section']) ?></div>
                <?php continue; ?>
            <?php endif; ?>

            <?php
                $isDisabled = !empty($item['disabled']);
                $isActive   = ($item['id'] ?? '') === $activeKey;
                $classes    = 'nav-item' . ($isActive ? ' is-active' : '') . ($isDisabled ? ' is-disabled' : '');
            ?>
            <?php if ($isDisabled): ?>
                <span class="<?= e($classes) ?>" aria-disabled="true" title="Scheduled for <?= e($item['phase'] ?? 'Upcoming Phase') ?>">
                    <span class="nav-item-left">
                        <?= obe_icon((string) ($item['icon'] ?? 'dashboard'), 18) ?>
                        <span class="nav-item-label"><?= e($item['label']) ?></span>
                    </span>
                    <?php if (!empty($item['phase'])): ?>
                        <span class="nav-phase-pill"><?= e($item['phase']) ?></span>
                    <?php endif; ?>
                </span>
            <?php else: ?>
                <a class="<?= e($classes) ?>" href="<?= e(app_url((string) $item['href'])) ?>">
                    <span class="nav-item-left">
                        <?= obe_icon((string) ($item['icon'] ?? 'dashboard'), 18) ?>
                        <span class="nav-item-label"><?= e($item['label']) ?></span>
                    </span>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>

    <div class="app-sidebar-foot">
        <span class="app-sidebar-foot-text"><?= e(APP_NAME . ' v' . APP_VERSION) ?></span>
        <span class="obe-badge" style="font-size:10px;padding:2px 7px;"><?= e(strtoupper((string) $user['role'])) ?></span>
    </div>
</aside>
