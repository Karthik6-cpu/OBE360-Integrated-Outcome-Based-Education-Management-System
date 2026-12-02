<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/installer.php';
require_once __DIR__ . '/includes/csrf.php';

start_secure_session();

$remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remoteAddr, ['127.0.0.1', '::1'], true)) {
    render_error_page(403, 'Local Access Only', 'The OBE360 installer may only be accessed from localhost.');
}

if (is_file(INSTALL_LOCK_PATH)) {
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>OBE360 Installer Locked</title>
        <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>">
    </head>
    <body class="obe-center-page">
        <main class="obe-card-shell">
            <section class="obe-card-body">
                <span class="obe-badge obe-badge--ok" style="margin-bottom:12px;">INSTALLATION LOCKED</span>
                <h1>OBE360 Is Already Installed</h1>
                <p class="obe-subtitle">Duplicate installation is blocked by <code>config/.installed.lock</code> to protect academic data and prevent overwriting existing records.</p>
                <a class="obe-btn" href="<?= e(app_url('login.php')) ?>">Go to Login</a>
            </section>
        </main>
    </body>
    </html>
    <?php
    exit;
}

$errors  = [];
$success = null;
$form    = [
    'db_host'      => '127.0.0.1',
    'db_port'      => '3306',
    'db_name'      => 'obe360',
    'admin_user'   => 'root',
    'runtime_user' => 'obe360_app',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);

    $form['db_host']      = trim((string) ($_POST['db_host'] ?? '127.0.0.1'));
    $form['db_port']      = trim((string) ($_POST['db_port'] ?? '3306'));
    $form['db_name']      = trim((string) ($_POST['db_name'] ?? 'obe360'));
    $form['admin_user']   = trim((string) ($_POST['admin_user'] ?? ''));
    $adminPass            = (string) ($_POST['admin_pass'] ?? '');
    $form['runtime_user'] = trim((string) ($_POST['runtime_user'] ?? 'obe360_app'));
    $seedDemo             = isset($_POST['seed_demo']) && $_POST['seed_demo'] === '1';

    try {
        $success = run_obe360_installation(
            $form['db_host'],
            (int) $form['db_port'],
            $form['db_name'],
            $form['admin_user'],
            $adminPass,
            $form['runtime_user'],
            $seedDemo
        );
    } catch (Throwable $e) {
        error_log('[OBE360 Setup Error] ' . $e->getMessage());
        $errors[] = 'Installation failed: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OBE360 — One-Time Secure Setup</title>
    <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>">
    <script defer src="<?= e(app_url('assets/js/app.js')) ?>"></script>
</head>
<body class="obe-center-page">
    <main class="obe-card-shell obe-card-shell--wide">
        <header class="obe-brand-header">
            <div class="obe-brand-row">
                <img class="obe-brand-logo" src="<?= e(app_url('assets/images/obe360-logo.svg')) ?>" alt="OBE360 Logo">
                <span class="obe-brand-title">OBE360 &mdash; Secure Installer</span>
            </div>
            <p class="obe-brand-sub">One-time setup for MySQL 8.0+ schema, append-only audit triggers, least-privilege runtime user, and demo seed data.</p>
        </header>
        <section class="obe-card-body">
            <?php if (!empty($errors)): ?>
                <div class="obe-alert obe-alert--err">
                    <?php foreach ($errors as $err): ?>
                        <div><?= e($err) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($success !== null): ?>
                <div class="obe-alert obe-alert--ok">
                    <strong>Installation Completed &amp; Verified!</strong> OBE360 is now locked against repeated installation.
                </div>
                <div class="obe-summary-box">
                    <strong>Verification Summary:</strong>
                    <ul>
                        <li>Database created &amp; verified: <code><?= e($success['db_name']) ?></code></li>
                        <li>Tables verified: <strong><?= e((string) $success['tables']) ?></strong> (InnoDB / utf8mb4)</li>
                        <li>Audit immutability triggers verified: <strong><?= e((string) $success['triggers']) ?></strong></li>
                        <li>Least-privilege runtime account provisioned: <code><?= e($success['runtime']) ?></code> (credentials saved in protected <code>config/env.local.php</code>)</li>
                        <li>Seeded user accounts verified: <strong><?= e((string) $success['users']) ?></strong></li>
                    </ul>
                </div>
                <a class="obe-btn" href="<?= e(app_url('login.php')) ?>">Proceed to OBE360 Login</a>
            <?php else: ?>
                <form method="post" autocomplete="off" data-prevent-double-submit>
                    <?= csrf_field() ?>
                    <div class="obe-grid-2">
                        <div>
                            <label class="obe-label" for="db_host">MySQL Host</label>
                            <input class="obe-input" id="db_host" name="db_host" type="text" required value="<?= e($form['db_host']) ?>">
                        </div>
                        <div>
                            <label class="obe-label" for="db_port">MySQL Port</label>
                            <input class="obe-input" id="db_port" name="db_port" type="number" required value="<?= e($form['db_port']) ?>">
                        </div>
                        <div>
                            <label class="obe-label" for="db_name">Target Database Name</label>
                            <input class="obe-input" id="db_name" name="db_name" type="text" required value="<?= e($form['db_name']) ?>">
                        </div>
                        <div>
                            <label class="obe-label" for="runtime_user">Runtime App DB User (Least-Privilege)</label>
                            <input class="obe-input" id="runtime_user" name="runtime_user" type="text" required value="<?= e($form['runtime_user']) ?>">
                            <div class="obe-hint">Receives table-level privileges (SELECT/INSERT only on <code>audit_logs</code>).</div>
                        </div>
                        <div>
                            <label class="obe-label" for="admin_user">Installer Admin DB Username</label>
                            <input class="obe-input" id="admin_user" name="admin_user" type="text" required value="<?= e($form['admin_user']) ?>">
                            <div class="obe-hint">Used once in memory to create schema &amp; runtime user; never stored.</div>
                        </div>
                        <div>
                            <label class="obe-label" for="admin_pass">Installer Admin DB Password</label>
                            <input class="obe-input" id="admin_pass" name="admin_pass" type="password" autocomplete="new-password">
                        </div>
                        <div class="obe-grid-full">
                            <label class="obe-check">
                                <input type="checkbox" name="seed_demo" value="1" checked>
                                <span>Seed complete realistic OBE360 demo dataset (10 users, 3 courses, 12 POs, 15 COs, 54 questions, exam papers, marks, rubrics, remedials)</span>
                            </label>
                        </div>
                        <div class="obe-grid-full">
                            <button class="obe-btn" type="submit">Run Secure Installation &amp; Verify</button>
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
