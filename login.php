<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/rate_limiter.php';

if (!is_file(INSTALL_LOCK_PATH) || !Database::isConfigured()) {
    redirect('setup.php');
}

start_secure_session();

$existingUser = current_user();
if ($existingUser !== null) {
    redirect(role_dashboard_path((string) $existingUser['role']));
}

$error      = null;
$identifier = '';
$flashes    = get_flashes();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = (string) ($_POST['_csrf_token'] ?? '');
    if (isset($_SESSION['_csrf_token']) && $submittedCsrf !== '' && !hash_equals((string) $_SESSION['_csrf_token'], $submittedCsrf)) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        $error = 'Your login session expired. Please try signing in again.';
    } else {
        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        $password   = (string) ($_POST['password'] ?? '');

        $rl = login_rate_limit_check($identifier);
        if (!$rl['allowed']) {
            http_response_code(429);
            header('Retry-After: ' . $rl['retry_after']);
            $mins = (int) ceil($rl['retry_after'] / 60);
            $error = "Too many failed login attempts. Please try again in {$mins} minute(s).";
        } else {
            try {
                $result = attempt_login($identifier, $password);
                if ($result['ok'] && isset($result['user'])) {
                    login_rate_limit_clear($identifier);
                    redirect(role_dashboard_path((string) $result['user']['role']));
                }
                login_rate_limit_record_failure($identifier);
                $error = $result['error'] ?? 'Authentication failed.';
            } catch (Throwable $e) {
                error_log('[OBE360 Login Error] ' . $e->getMessage());
                $error = 'Authentication service is temporarily unavailable. Please verify database connectivity.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title>Sign In — <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>">
    <script defer src="<?= e(app_url('assets/js/app.js')) ?>"></script>
</head>
<body class="obe-center-page">
    <main class="obe-card-shell">
        <header class="obe-brand-header">
            <div class="obe-brand-row">
                <img class="obe-brand-logo" src="<?= e(app_url('assets/images/obe360-logo.svg')) ?>" alt="OBE360 Logo">
                <span class="obe-brand-title"><?= e(APP_NAME) ?></span>
                <span class="obe-badge">Academic Intelligence</span>
            </div>
            <p class="obe-brand-sub"><?= e(APP_FULL_NAME) ?></p>
        </header>
        <section class="obe-card-body">
            <h1>Sign in to your portal</h1>
            <p class="obe-subtitle">Access HOD, Admin, Examination Cell, Faculty, or Student workspaces.</p>

            <?php foreach ($flashes as $fl): ?>
                <div class="obe-alert <?= $fl['type'] === 'warning' ? 'obe-alert--warn' : 'obe-alert--info' ?>">
                    <?= e($fl['message']) ?>
                </div>
            <?php endforeach; ?>

            <?php if ($error !== null): ?>
                <div class="obe-alert obe-alert--err" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= e(app_url('login.php')) ?>" novalidate data-prevent-double-submit>
                <?= csrf_field() ?>
                <div class="obe-field">
                    <label class="obe-label" for="identifier">Username or Institutional Email</label>
                    <input class="obe-input" id="identifier" name="identifier" type="text" required autofocus autocomplete="username" value="<?= e($identifier) ?>" placeholder="e.g. hod_cs or fac_sharma">
                </div>
                <div class="obe-field">
                    <label class="obe-label" for="password">Password</label>
                    <div class="obe-input-group">
                        <input class="obe-input" id="password" name="password" type="password" required autocomplete="current-password" placeholder="Enter your password" style="padding-right:58px;">
                        <button class="obe-toggle-pw" type="button" data-toggle-password="password">Show</button>
                    </div>
                </div>
                <button class="obe-btn obe-btn--full" type="submit">Sign In</button>
            </form>
        </section>
        <footer class="obe-card-footer">
            <span><?= e(APP_INSTITUTION) ?></span>
            <span>v<?= e(APP_VERSION) ?></span>
        </footer>
    </main>
</body>
</html>
