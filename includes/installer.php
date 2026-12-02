<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/seeder.php';

/**
 * Parse database.sql supporting DELIMITER blocks for MySQL triggers.
 *
 * @return array<int, string>
 */
function parse_sql_file_statements(string $sqlContent): array
{
    $statements = [];
    $delimiter  = ';';
    $buffer     = '';

    $lines = preg_split("/\r\n|\n|\r/", $sqlContent) ?: [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#')) {
            continue;
        }
        if (preg_match('/^DELIMITER\s+(\S+)$/i', $trimmed, $m)) {
            if (trim($buffer) !== '') {
                $statements[] = trim($buffer);
                $buffer = '';
            }
            $delimiter = $m[1];
            continue;
        }

        $buffer .= $line . "\n";
        if (str_ends_with(rtrim($buffer), $delimiter)) {
            $stmt = substr(rtrim($buffer), 0, -strlen($delimiter));
            if (trim($stmt) !== '') {
                $statements[] = trim($stmt);
            }
            $buffer = '';
        }
    }

    if (trim($buffer) !== '') {
        $statements[] = trim($buffer);
    }

    return $statements;
}

/**
 * Validate safe MySQL identifier (database or user name).
 */
function is_safe_mysql_identifier(string $val): bool
{
    return (bool) preg_match('/^[a-zA-Z0-9_]{2,48}$/', $val);
}

/**
 * Execute full OBE360 database setup, least-privilege runtime account provisioning,
 * optional demo seeding, verification, config/env.local.php generation, and lock creation.
 *
 * @return array<string, mixed>
 */
function run_obe360_installation(
    string $dbHost,
    int $dbPort,
    string $dbName,
    string $adminUser,
    string $adminPass,
    string $runtimeUser,
    bool $seedDemo = true,
    string $appEnv = 'local'
): array {
    if (is_file(INSTALL_LOCK_PATH)) {
        throw new RuntimeException('OBE360 is already installed (config/.installed.lock exists).');
    }

    if ($dbHost === '' || $dbPort < 1 || $dbPort > 65535) {
        throw new InvalidArgumentException('Invalid MySQL host or port.');
    }
    if (!is_safe_mysql_identifier($dbName)) {
        throw new InvalidArgumentException('Database name must contain only letters, numbers, and underscores (2-48 chars).');
    }
    if ($adminUser === '') {
        throw new InvalidArgumentException('Installer database username is required.');
    }
    if (!is_safe_mysql_identifier($runtimeUser)) {
        throw new InvalidArgumentException('Runtime database username must contain only letters, numbers, and underscores (2-48 chars).');
    }
    if (strtolower($runtimeUser) === strtolower($adminUser)) {
        throw new InvalidArgumentException('Runtime application database user must be separate from the privileged installer database account.');
    }

    $sqlPath = OBE360_ROOT . DIRECTORY_SEPARATOR . 'database.sql';
    if (!is_file($sqlPath) || !is_readable($sqlPath)) {
        throw new RuntimeException('Schema file database.sql was not found.');
    }

    // 1. Connect using privileged installer credentials (kept strictly in memory)
    $adminPdo = Database::connectWithCredentials($dbHost, $dbPort, $adminUser, $adminPass);

    // 2. Create database
    $adminPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $adminPdo->exec("USE `{$dbName}`");

    // 3. Execute database.sql statements & triggers
    $sqlContent = (string) file_get_contents($sqlPath);
    foreach (parse_sql_file_statements($sqlContent) as $stmtSql) {
        $adminPdo->exec($stmtSql);
    }

    // 4. Provision dedicated least-privilege runtime DB user
    $runtimePass = bin2hex(random_bytes(18));
    $tables      = $adminPdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

    foreach (['127.0.0.1', 'localhost'] as $hostScope) {
        $quotedPass = $adminPdo->quote($runtimePass);
        $adminPdo->exec("DROP USER IF EXISTS '{$runtimeUser}'@'{$hostScope}'");
        $adminPdo->exec("CREATE USER '{$runtimeUser}'@'{$hostScope}' IDENTIFIED BY {$quotedPass}");

        foreach ($tables as $tbl) {
            $safeTbl = str_replace('`', '', (string) $tbl);
            if ($safeTbl === 'audit_logs') {
                // Append-only at privilege level as well as trigger level
                $adminPdo->exec("GRANT SELECT, INSERT ON `{$dbName}`.`{$safeTbl}` TO '{$runtimeUser}'@'{$hostScope}'");
            } else {
                $adminPdo->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON `{$dbName}`.`{$safeTbl}` TO '{$runtimeUser}'@'{$hostScope}'");
            }
        }
    }
    // Note: CREATE USER / GRANT statements take effect immediately in MySQL 8.0+ without FLUSH PRIVILEGES (avoids RELOAD requirement).

    // 5. Seed demo data if requested
    $seedCounts = [];
    if ($seedDemo) {
        $seedCounts = seed_demo_data($adminPdo);
    }

    // 6. Verify schema, triggers, and runtime account connectivity
    $trigStmt = $adminPdo->prepare('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?');
    $trigStmt->execute([$dbName]);
    $verifiedTriggers = (int) $trigStmt->fetchColumn();

    $runtimePdo     = Database::connectWithCredentials($dbHost, $dbPort, $runtimeUser, $runtimePass, $dbName);
    $verifiedTables = count($runtimePdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
    $verifiedUsers  = (int) $runtimePdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

    if ($verifiedTables < 28 || $verifiedTriggers < 2) {
        throw new RuntimeException("Schema verification failed (tables={$verifiedTables}, triggers={$verifiedTriggers}).");
    }

    // 7. Write protected config/env.local.php (never echoed to output)
    $envExport = "<?php\ndeclare(strict_types=1);\n\nreturn " . var_export([
        'db_host'    => $dbHost,
        'db_port'    => $dbPort,
        'db_name'    => $dbName,
        'db_user'    => $runtimeUser,
        'db_pass'    => $runtimePass,
        'db_charset' => 'utf8mb4',
        'app_env'    => $appEnv,
    ], true) . ";\n";

    if (file_put_contents(ENV_FILE_PATH, $envExport, LOCK_EX) === false) {
        throw new RuntimeException('Failed to write config/env.local.php.');
    }

    // 8. Write installation lock file
    $lockData = json_encode([
        'installed_at' => date('c'),
        'db_name'      => $dbName,
        'runtime_user' => $runtimeUser,
        'tables'       => $verifiedTables,
        'triggers'     => $verifiedTriggers,
    ], JSON_PRETTY_PRINT);
    if (file_put_contents(INSTALL_LOCK_PATH, (string) $lockData, LOCK_EX) === false) {
        throw new RuntimeException('Failed to write config/.installed.lock.');
    }

    return [
        'tables'     => $verifiedTables,
        'triggers'   => $verifiedTriggers,
        'users'      => $verifiedUsers,
        'db_name'    => $dbName,
        'runtime'    => $runtimeUser,
        'seedCounts' => $seedCounts,
    ];
}
