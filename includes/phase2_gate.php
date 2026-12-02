<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

/**
 * Render the verified Phase 2 authenticated portal gate (upgraded to full SaaS shell in Phase 3+).
 *
 * @param array<string, mixed> $user
 */
function render_phase2_portal_gate(array $user, string $portalTitle, string $portalSummary): never
{
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
        <title><?= e($portalTitle . ' — ' . APP_NAME) ?></title>
        <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>">
        <script defer src="<?= e(app_url('assets/js/app.js')) ?>"></script>
    </head>
    <body>
        <header class="obe-topbar">
            <div class="obe-brand-row">
                <img class="obe-brand-logo" src="<?= e(app_url('assets/images/obe360-logo.svg')) ?>" alt="OBE360 Logo">
                <span class="obe-brand-title">OBE360 &middot; <?= e($portalTitle) ?></span>
            </div>
            <div class="obe-topbar-user">
                <span><?= e($user['full_name']) ?></span>
                <span class="obe-badge"><?= e(role_display_name((string) $user['role'])) ?></span>
                <form method="post" action="<?= e(app_url('logout.php')) ?>" style="margin:0;" data-prevent-double-submit>
                    <?= csrf_field() ?>
                    <button class="obe-btn obe-btn--danger" type="submit">Sign Out</button>
                </form>
            </div>
        </header>
        <main class="obe-container">
            <section class="obe-panel">
                <h1><?= e($portalTitle) ?></h1>
                <p class="obe-subtitle"><?= e($portalSummary) ?></p>
                <div class="obe-meta-grid">
                    <div class="obe-meta-item"><div class="obe-meta-label">Authenticated User</div><div class="obe-meta-val"><?= e($user['username']) ?></div></div>
                    <div class="obe-meta-item"><div class="obe-meta-label">Role</div><div class="obe-meta-val"><?= e($user['role']) ?></div></div>
                    <div class="obe-meta-item"><div class="obe-meta-label">Department</div><div class="obe-meta-val"><?= e($user['department']) ?></div></div>
                    <div class="obe-meta-item"><div class="obe-meta-label">Phase Status</div><div class="obe-meta-val">Phase 2 RBAC Verified</div></div>
                </div>
            </section>
        </main>
    </body>
    </html>
    <?php
    exit;
}
