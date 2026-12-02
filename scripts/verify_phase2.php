<?php
declare(strict_types=1);

/**
 * OBE360 Phase 2 Verification Suite (CLI-only, protected by scripts/.htaccess)
 * Usage: php scripts/verify_phase2.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI execution only.');
}

require_once __DIR__ . '/../includes/auth.php';

$passed = 0;
$failed = 0;

function check(string $name, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$name}" . ($detail !== '' ? " ({$detail})" : '') . PHP_EOL;
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail !== '' ? " ({$detail})" : '') . PHP_EOL;
    }
}

function http_call(string $url, string $method = 'GET', ?array $post = null, string $cookieFile = '', array $headers = []): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    if ($cookieFile !== '') {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post ?? []));
    }
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hdrSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    if ($raw === false) {
        return ['status' => 0, 'headers' => '', 'body' => $err];
    }
    return [
        'status'  => $status,
        'headers' => substr($raw, 0, $hdrSize),
        'body'    => substr($raw, $hdrSize),
    ];
}

// 1. Preconditions
check('config/.installed.lock exists', is_file(INSTALL_LOCK_PATH));
check('config/env.local.php exists', is_file(ENV_FILE_PATH));

if (!is_file(ENV_FILE_PATH)) {
    echo "Cannot continue DB/HTTP checks until setup.php completes.\n";
    exit(1);
}

// 2. Database connectivity & Schema
$pdo = db();
$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
check('Database connection & 28 tables exist', count($tables) === 28, 'found=' . count($tables));

$seedChecks = [
    'users'            => 10,
    'obe_settings'     => 1,
    'program_outcomes' => 12,
    'courses'          => 3,
    'course_units'     => 15,
    'course_outcomes'  => 15,
    'question_bank'    => 54,
    'exam_papers'      => 3,
    'assessments'      => 2,
    'remedial_actions' => 2,
];
foreach ($seedChecks as $tbl => $minCount) {
    $cnt = (int) $pdo->query("SELECT COUNT(*) FROM `{$tbl}`")->fetchColumn();
    check("Seed count {$tbl} >= {$minCount}", $cnt >= $minCount, "count={$cnt}");
}

// 3. Password Verification & SQLi protection
$demoLogins = [
    'hod_cs'     => 'Hod@2026!',
    'admin'      => 'Admin@2026!',
    'exam_cell'  => 'Exam@2026!',
    'fac_sharma' => 'Faculty@2026!',
    'stu_101'    => 'Student@2026!',
];
foreach ($demoLogins as $uname => $pw) {
    $st = $pdo->prepare('SELECT password_hash FROM users WHERE username = ? LIMIT 1');
    $st->execute([$uname]);
    $hash = (string) $st->fetchColumn();
    check("password_verify works for {$uname}", $hash !== '' && password_verify($pw, $hash));
}

$sqliStmt = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
$sqliStmt->execute(["' OR '1'='1"]);
check('Prepared statement blocks SQLi login payload', $sqliStmt->fetch() === false);

// 4. Audit log immutability (UPDATE & DELETE blocked)
$updateBlocked = false;
try {
    $pdo->exec("UPDATE audit_logs SET action = 'TAMPERED' WHERE id = 1");
} catch (Throwable $e) {
    $updateBlocked = true;
}
check('audit_logs UPDATE blocked (privilege/trigger)', $updateBlocked);

$deleteBlocked = false;
try {
    $pdo->exec('DELETE FROM audit_logs WHERE id = 1');
} catch (Throwable $e) {
    $deleteBlocked = true;
}
check('audit_logs DELETE blocked (privilege/trigger)', $deleteBlocked);

// 5. Transaction rollback test
$beforeNotifs = (int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
$pdo->beginTransaction();
$pdo->prepare("INSERT INTO notifications (user_id, title, message, category) VALUES (1, 'TX Test', 'Rollback check', 'info')")->execute();
$pdo->rollBack();
$afterNotifs = (int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
check('PDO transaction rollback leaves zero side effects', $beforeNotifs === $afterNotifs);

// 6. Null-vs-Zero CHECK constraint test on student_question_marks
$checkBlocked = false;
try {
    $pdo->exec("INSERT INTO student_question_marks (assessment_id, student_id, question_number, max_marks, marks_obtained, evaluation_status, evaluation_source, entered_by) VALUES (1, 6, 'Q99', 2.00, 0.00, 'unevaluated', 'manual', 4)");
} catch (Throwable $e) {
    $checkBlocked = true;
}
check('student_question_marks CHECK blocks numeric marks on unevaluated row', $checkBlocked);

// 7. DB connection error handling (never exposes password)
$errSafe = false;
try {
    Database::connectWithCredentials('127.0.0.1', 3306, 'nonexistent_user_xyz', 'wrong_pass_xyz', 'obe360');
} catch (PDOException $e) {
    $errSafe = !str_contains($e->getMessage(), 'wrong_pass_xyz');
}
check('Failed DB connection error does not expose password', $errSafe);

// 8. Apache HTTP Security & RBAC Tests (if curl extension is enabled)
if (function_exists('curl_init')) {
    $base = 'http://localhost/obe360';
    check('setup.php returns 403 when locked', http_call("$base/setup.php")['status'] === 403);
    check('database.sql returns 403', http_call("$base/database.sql")['status'] === 403);
    check('config/env.local.php returns 403', http_call("$base/config/env.local.php")['status'] === 403);
    check('includes/auth.php returns 403', http_call("$base/includes/auth.php")['status'] === 403);
    check('api/session_status.php unauthenticated returns 401', http_call("$base/api/session_status.php")['status'] === 401);

    // Unauthenticated direct URL redirect to login.php
    $unauthDash = http_call("$base/hod/dashboard.php");
    check('Unauthenticated direct dashboard URL redirects (302)', $unauthDash['status'] === 302);

    // Invalid CSRF POST rejected with 403
    $badCsrf = http_call("$base/login.php", 'POST', ['identifier' => 'hod_cs', 'password' => 'Hod@2026!', '_csrf_token' => 'invalid_token']);
    check('Invalid CSRF token rejected on login.php (403)', $badCsrf['status'] === 403);

    // Full Role Login, Session Regeneration, Cross-Role 403, and Logout Tests
    $roleRoutes = [
        'hod_cs'     => ['pass' => 'Hod@2026!',     'own' => '/hod/dashboard.php',       'deny' => '/student/dashboard.php',  'api_deny' => 'student'],
        'admin'      => ['pass' => 'Admin@2026!',   'own' => '/admin/dashboard.php',     'deny' => '/hod/dashboard.php',      'api_deny' => 'hod'],
        'exam_cell'  => ['pass' => 'Exam@2026!',    'own' => '/exam_cell/dashboard.php', 'deny' => '/faculty/dashboard.php',  'api_deny' => 'faculty'],
        'fac_sharma' => ['pass' => 'Faculty@2026!', 'own' => '/faculty/dashboard.php',   'deny' => '/exam_cell/dashboard.php','api_deny' => 'exam_cell'],
        'stu_101'    => ['pass' => 'Student@2026!', 'own' => '/student/dashboard.php',   'deny' => '/faculty/dashboard.php',  'api_deny' => 'faculty'],
    ];

    foreach ($roleRoutes as $uname => $cfg) {
        $cookieFile = tempnam(sys_get_temp_dir(), 'obe360_ck_');
        $loginPage = http_call("$base/login.php", 'GET', null, $cookieFile);
        preg_match('/name="_csrf_token"\s+value="([a-f0-9]+)"/i', $loginPage['body'], $m);
        $csrf = $m[1] ?? '';
        preg_match('/OBE360_SESSID=([^;]+)/', $loginPage['headers'], $s1);
        $preSess = $s1[1] ?? '';

        $loginPost = http_call("$base/login.php", 'POST', [
            'identifier'  => $uname,
            'password'    => $cfg['pass'],
            '_csrf_token' => $csrf,
        ], $cookieFile);

        preg_match('/OBE360_SESSID=([^;]+)/', $loginPost['headers'], $s2);
        $postSess = $s2[1] ?? '';

        check("Login redirect (302) succeeds for {$uname}", $loginPost['status'] === 302);
        check("Session ID regenerated on login for {$uname}", $preSess !== '' && $postSess !== '' && $preSess !== $postSess);

        $ownResp = http_call($base . $cfg['own'], 'GET', null, $cookieFile);
        check("Authorized portal ({$cfg['own']}) returns 200 for {$uname}", $ownResp['status'] === 200);

        $denyResp = http_call($base . $cfg['deny'], 'GET', null, $cookieFile);
        check("Unauthorized portal ({$cfg['deny']}) blocked with 403 for {$uname}", $denyResp['status'] === 403);

        $apiDeny = http_call($base . '/api/session_status.php?role=' . $cfg['api_deny'], 'GET', null, $cookieFile);
        check("Unauthorized API (?role={$cfg['api_deny']}) blocked with 403 for {$uname}", $apiDeny['status'] === 403);

        // Logout with fresh CSRF from own dashboard
        preg_match('/name="_csrf_token"\s+value="([a-f0-9]+)"/i', $ownResp['body'], $m2);
        $dashCsrf = $m2[1] ?? '';
        $logoutPost = http_call("$base/logout.php", 'POST', ['_csrf_token' => $dashCsrf], $cookieFile);
        check("Logout (302) succeeds for {$uname}", $logoutPost['status'] === 302);
        $afterLogout = http_call($base . $cfg['own'], 'GET', null, $cookieFile);
        check("Post-logout access redirects (302) for {$uname}", $afterLogout['status'] === 302);

        @unlink($cookieFile);
    }
} else {
    echo "[WARN] PHP curl extension not enabled; skipped automated HTTP loop.\n";
}

echo PHP_EOL . "Summary: {$passed} passed, {$failed} failed." . PHP_EOL;
exit($failed > 0 ? 1 : 0);
