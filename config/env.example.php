<?php
declare(strict_types=1);

/**
 * OBE360 Example Environment Configuration
 * Copy to config/env.local.php (or let setup.php generate it automatically).
 * NEVER commit config/env.local.php to version control.
 */
return [
    'db_host'    => '127.0.0.1',
    'db_port'    => 3306,
    'db_name'    => 'obe360',
    'db_user'    => 'obe360_app',
    'db_pass'    => 'REPLACE_WITH_STRONG_RUNTIME_PASSWORD',
    'db_charset' => 'utf8mb4',
    'app_env'    => 'local',
];
