<?php
declare(strict_types=1);

/**
 * OBE360 Global Application Configuration
 * Portable across directories, virtual hosts, and hosting environments.
 * No database credentials or secrets are stored in this file.
 */

if (!defined('OBE360_ROOT')) {
    define('OBE360_ROOT', dirname(__DIR__));
}

define('APP_NAME', 'OBE360');
define('APP_FULL_NAME', 'Outcome-Based Education & Academic Intelligence Platform');
define('APP_VERSION', '1.0.0');
define('APP_INSTITUTION', 'Department of Computer Science & Engineering');

define('ENV_FILE_PATH', OBE360_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'env.local.php');
define('DOTENV_FILE_PATH', OBE360_ROOT . DIRECTORY_SEPARATOR . '.env');
define('INSTALL_LOCK_PATH', OBE360_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . '.installed.lock');

/**
 * Dynamically detect BASE_URL without hardcoding local folder names or localhost URLs.
 */
if (!defined('BASE_URL')) {
    $configuredBase = null;
    if (is_file(DOTENV_FILE_PATH) && is_readable(DOTENV_FILE_PATH)) {
        $lines = file(DOTENV_FILE_PATH, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            if (preg_match('/^APP_BASE_URL\s*=\s*(.*)$/', $trimmed, $m)) {
                $val = trim($m[1], " \t\n\r\0\x0B\"'");
                if ($val !== '') {
                    $configuredBase = '/' . trim($val, '/');
                }
            }
        }
    }

    if ($configuredBase !== null) {
        define('BASE_URL', $configuredBase === '/' ? '' : $configuredBase);
    } elseif (PHP_SAPI === 'cli') {
        define('BASE_URL', '');
    } else {
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $scriptFile = str_replace('\\', '/', realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '');
        $appRoot    = str_replace('\\', '/', realpath(OBE360_ROOT) ?: OBE360_ROOT);

        $computed = '';
        if ($scriptFile !== '' && str_starts_with(strtolower($scriptFile), strtolower($appRoot))) {
            $relScript = substr($scriptFile, strlen($appRoot)); // e.g. /hod/dashboard.php
            if ($relScript !== '' && str_ends_with($scriptName, $relScript)) {
                $computed = substr($scriptName, 0, -strlen($relScript));
            }
        }
        define('BASE_URL', rtrim($computed, '/'));
    }
}

// Session & Security Settings
define('SESSION_NAME', 'OBE360_SESSID');
define('SESSION_IDLE_TIMEOUT', 1800); // 30 minutes
define('CSRF_TOKEN_NAME', '_csrf_token');

// Upload & Attainment Defaults
define('MAX_CSV_UPLOAD_BYTES', 5 * 1024 * 1024); // 5 MB
define('DEFAULT_CO_TARGET_PCT', 60.00);
define('DEFAULT_STUDENT_PASS_THRESHOLD_PCT', 50.00);
define('DEFAULT_DIRECT_WEIGHT_PCT', 80.00);
define('DEFAULT_INDIRECT_WEIGHT_PCT', 20.00);

// Supported Roles
define('OBE360_ROLES', ['hod', 'admin', 'exam_cell', 'faculty', 'student']);

date_default_timezone_set('Asia/Kolkata');
