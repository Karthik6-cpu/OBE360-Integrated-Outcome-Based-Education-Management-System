<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_login();
$pdo  = db();

$error   = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);

    $currentPw = (string) ($_POST['current_password'] ?? '');
    $newPw     = (string) ($_POST['new_password'] ?? '');
    $confirmPw = (string) ($_POST['confirm_password'] ?? '');

    if ($currentPw === '' || $newPw === '' || $confirmPw === '') {
        $error = 'All password fields are required.';
    } elseif ($newPw !== $confirmPw) {
        $error = 'New password and confirmation do not match.';
    } elseif (strlen($newPw) < 8 || !preg_match('/[A-Z]/', $newPw) || !preg_match('/[a-z]/', $newPw) || !preg_match('/[0-9\W]/', $newPw)) {
        $error = 'New password must be at least 8 characters and include uppercase, lowercase, and a number or symbol.';
    } elseif ($currentPw === $newPw) {
        $error = 'New password must be different from your current password.';
    } else {
        $stmt = $pdo->prepare('SELECT id, username, role, password_hash FROM users WHERE id = :id AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([':id' => (int) $user['id']]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($currentPw, (string) $row['password_hash'])) {
            $error = 'Current password is incorrect.';
        } else {
            $newHash = password_hash($newPw, PASSWORD_BCRYPT);
            $upd = $pdo->prepare('UPDATE users SET password_hash = :hash, updated_at = NOW() WHERE id = :id');
            $upd->execute([':hash' => $newHash, ':id' => (int) $user['id']]);

            audit_log(
                'PASSWORD_CHANGED',
                'users',
                (int) $user['id'],
                null,
                ['username' => (string) $row['username']],
                null,
                (int) $user['id'],
                (string) $row['role']
            );

            $success = 'Your password has been updated securely.';
        }
    }
}

$pageTitle = 'Change Password';
$activeNav = 'change_password';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>
<main class="obe-main">
    <div class="obe-page-header">
        <div>
            <h1 class="obe-page-title">Change Password</h1>
            <p class="obe-page-sub">Update your account password. Changes take effect immediately.</p>
        </div>
        <a class="obe-btn obe-btn--ghost" href="<?= e(app_url(role_dashboard_path((string) $user['role']))) ?>">Back to Dashboard</a>
    </div>

    <section class="obe-card" style="max-width:520px;">
        <div class="obe-card-body">
            <?php if ($error !== null): ?>
                <div class="obe-alert obe-alert--err" role="alert"><?= e($error) ?></div>
            <?php endif; ?>
            <?php if ($success !== null): ?>
                <div class="obe-alert obe-alert--ok" role="status"><?= e($success) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= e(app_url('change_password.php')) ?>" data-prevent-double-submit>
                <?= csrf_field() ?>
                <div class="obe-field">
                    <label class="obe-label" for="current_password">Current Password</label>
                    <input class="obe-input" id="current_password" name="current_password" type="password" required autocomplete="current-password">
                </div>
                <div class="obe-field">
                    <label class="obe-label" for="new_password">New Password</label>
                    <input class="obe-input" id="new_password" name="new_password" type="password" required autocomplete="new-password">
                    <small class="obe-help-text">Minimum 8 characters with uppercase, lowercase, and a number or symbol.</small>
                </div>
                <div class="obe-field">
                    <label class="obe-label" for="confirm_password">Confirm New Password</label>
                    <input class="obe-input" id="confirm_password" name="confirm_password" type="password" required autocomplete="new-password">
                </div>
                <button class="obe-btn" type="submit">Update Password</button>
            </form>
        </div>
    </section>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
