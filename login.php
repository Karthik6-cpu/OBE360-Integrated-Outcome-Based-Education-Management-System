<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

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
    require_csrf(false);

    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $password   = (string) ($_POST['password'] ?? '');

    try {
        $result = attempt_login($identifier, $password);
        if ($result['ok'] && isset($result['user'])) {
            redirect(role_dashboard_path((string) $result['user']['role']));
        }
        $error = $result['error'] ?? 'Authentication failed.';
    } catch (Throwable $e) {
        error_log('[OBE360 Login Error] ' . $e->getMessage());
        $error = 'Authentication service is temporarily unavailable. Please verify database connectivity.';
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
                        <button class="obe-toggle-pw" type="button" data-toggle-password="password" aria-label="Toggle password visibility" title="Show/Hide password">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                    <p id="caps-lock-warning" class="obe-alert obe-alert--warn" style="display:none;margin-top:8px;padding:6px 10px;font-size:12px;" role="status">Caps Lock is on.</p>
                </div>
                <p id="login-client-error" class="obe-alert obe-alert--err" style="display:none;" role="alert"></p>
                <button class="obe-btn obe-btn--full" type="submit" id="login-submit-btn">Sign In</button>
            </form>
            <script>
            (function () {
                var form = document.querySelector('form[action*="login.php"]');
                var idInput = document.getElementById('identifier');
                var pwInput = document.getElementById('password');
                var capsEl = document.getElementById('caps-lock-warning');
                var errEl = document.getElementById('login-client-error');
                var btn = document.getElementById('login-submit-btn');
                if (pwInput && capsEl) {
                    var checkCaps = function (e) {
                        if (e.getModifierState) {
                            capsEl.style.display = e.getModifierState('CapsLock') ? 'block' : 'none';
                        }
                    };
                    pwInput.addEventListener('keydown', checkCaps);
                    pwInput.addEventListener('keyup', checkCaps);
                }
                if (form && idInput && pwInput && errEl && btn) {
                    form.addEventListener('submit', function (e) {
                        if (idInput.value.trim() === '' || pwInput.value === '') {
                            e.preventDefault();
                            e.stopImmediatePropagation();
                            errEl.textContent = 'Username/email and password are required.';
                            errEl.style.display = 'block';
                            btn.disabled = false;
                            btn.textContent = 'Sign In';
                            return false;
                        }
                        errEl.style.display = 'none';
                        btn.textContent = 'Signing in...';
                    }, true);
                }
            })();
            </script>
        </section>
        <footer class="obe-card-footer">
            <span><?= e(APP_INSTITUTION) ?></span>
            <span>v<?= e(APP_VERSION) ?></span>
        </footer>
    </main>
</body>
</html>
