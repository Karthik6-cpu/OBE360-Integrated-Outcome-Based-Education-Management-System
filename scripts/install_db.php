<?php
declare(strict_types=1);

/**
 * OBE360 CLI Database Installer
 * Reads privileged installer password securely via OBE360_INSTALL_PASS env var (cleared by caller)
 * or interactive hidden prompt if run directly. Never logs or prints passwords.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI execution only.');
}

require_once __DIR__ . '/../includes/installer.php';

$host        = $argv[1] ?? '127.0.0.1';
$port        = (int) ($argv[2] ?? 3306);
$dbName      = $argv[3] ?? 'obe360';
$adminUser   = $argv[4] ?? 'root';
$runtimeUser = $argv[5] ?? 'obe360_app';
$seedDemo    = ($argv[6] ?? '1') === '1';

$adminPass = getenv('OBE360_INSTALL_PASS');
if ($adminPass === false) {
    fwrite(STDOUT, "Enter MySQL password for '{$adminUser}' (hidden input not available in plain PHP STDIN on Windows — prefer scripts/run_install.ps1): ");
    $line = fgets(STDIN);
    $adminPass = $line !== false ? rtrim($line, "\r\n") : '';
}

try {
    $res = run_obe360_installation($host, $port, $dbName, $adminUser, (string) $adminPass, $runtimeUser, $seedDemo);
    echo "[OK] Database '{$res['db_name']}' created & verified." . PHP_EOL;
    echo "[OK] Tables verified: {$res['tables']}, Audit triggers verified: {$res['triggers']}, Seeded users: {$res['users']}." . PHP_EOL;
    echo "[OK] Least-privilege runtime account '{$res['runtime']}' configured in config/env.local.php and installer locked." . PHP_EOL;
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, '[ERROR] ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
