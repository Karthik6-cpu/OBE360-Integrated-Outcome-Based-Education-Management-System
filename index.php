<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (!is_file(INSTALL_LOCK_PATH) || !Database::isConfigured()) {
    redirect('setup.php');
}

$user = current_user();
if ($user !== null) {
    redirect(role_dashboard_path((string) $user['role']));
}

redirect('login.php');
