<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

start_secure_session();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);
    logout_user();
    start_secure_session();
    set_flash('info', 'You have signed out securely.');
    redirect('login.php');
}

if (!is_logged_in()) {
    redirect('login.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirm Sign Out — <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>">
</head>
<body class="obe-center-page">
    <main class="obe-card-shell">
        <section class="obe-card-body">
            <h1>Sign out of OBE360?</h1>
            <p class="obe-subtitle">Confirm below to terminate your active session securely.</p>
            <form method="post" style="display:flex;gap:10px;">
                <?= csrf_field() ?>
                <button class="obe-btn" type="submit">Confirm Sign Out</button>
                <a class="obe-btn obe-btn--secondary" href="<?= e(app_url(role_dashboard_path((string) current_user()['role']))) ?>">Cancel</a>
            </form>
        </section>
    </main>
</body>
</html>
