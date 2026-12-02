<?php
declare(strict_types=1);

/**
 * OBE360 Phase 4 HOD & Admin Portal Verification Suite (CLI-only)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI execution only.');
}

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/hod_service.php';
require_once __DIR__ . '/../includes/admin_service.php';

$passed = 0;
$failed = 0;

function p4_check(string $name, bool $cond, string $detail = ''): void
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

function p4_http(string $url, string $method = 'GET', ?string $body = null, string $cookieFile = '', array $headers = []): array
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
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body ?? '');
    }
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hdrSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return [
        'status'  => $status,
        'headers' => substr((string) $raw, 0, $hdrSize),
        'body'    => substr((string) $raw, $hdrSize),
    ];
}

function p4_login(string $base, string $username, string $password): string
{
    $ck = tempnam(sys_get_temp_dir(), 'obe360_p4_');
    $lp = p4_http("$base/login.php", 'GET', null, $ck);
    preg_match('/name="_csrf_token"\s+value="([a-f0-9]+)"/i', $lp['body'], $m);
    $csrf = $m[1] ?? '';
    p4_http("$base/login.php", 'POST', http_build_query([
        'identifier'  => $username,
        'password'    => $password,
        '_csrf_token' => $csrf,
    ]), $ck);
    return (string) $ck;
}

function p4_extract_csrf(string $html): string
{
    preg_match('/<meta name="csrf-token" content="([a-f0-9]+)">/i', $html, $m);
    return $m[1] ?? '';
}

$pdo  = db();
$base = 'http://localhost/obe360';

// ============================================================================
// PART A: Transactional Service & DB Validation Tests (Rolled Back Cleanly)
// ============================================================================

// 1 & 2 & 3 & 19: PO, CO, User CRUD + Rollback
$initialPoCount = (int) $pdo->query('SELECT COUNT(*) FROM program_outcomes')->fetchColumn();
$initialCoCount = (int) $pdo->query('SELECT COUNT(*) FROM course_outcomes')->fetchColumn();
$initialUserCnt = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

$pdo->beginTransaction();
try {
    $newPoId = hod_create_program_outcome([
        'po_code'               => 'PSO9',
        'title'                 => 'Temporary Test PSO',
        'description'           => 'Transactional test outcome.',
        'category'              => 'PSO',
        'target_attainment_pct' => 65,
    ], 1);
    p4_check('PO creation succeeds inside transaction', $newPoId > 0);
    hod_update_program_outcome($newPoId, [
        'po_code'               => 'PSO9',
        'title'                 => 'Updated Test PSO',
        'description'           => 'Updated description.',
        'category'              => 'PSO',
        'target_attainment_pct' => 70,
    ]);
    $uPo = $pdo->query("SELECT title FROM program_outcomes WHERE id = {$newPoId}")->fetchColumn();
    p4_check('PO edit updates record', $uPo === 'Updated Test PSO');

    $newCoId = hod_create_course_outcome(1, [
        'co_code'               => 'CO9',
        'description'           => 'Temp test CO',
        'bloom_level'           => 'L4',
        'target_attainment_pct' => 65,
    ]);
    p4_check('CO creation succeeds inside transaction', $newCoId > 0);
    hod_update_course_outcome($newCoId, 1, [
        'co_code'               => 'CO9',
        'description'           => 'Updated temp test CO',
        'bloom_level'           => 'L5',
        'target_attainment_pct' => 70,
    ]);
    $uCo = $pdo->query("SELECT bloom_level FROM course_outcomes WHERE id = {$newCoId}")->fetchColumn();
    p4_check('CO edit updates record', $uCo === 'L5');

    $newUid = admin_create_user([
        'full_name'   => 'Temp Test User',
        'email'       => 'temp_p4_user@obe360.edu',
        'username'    => 'temp_p4_user',
        'password'    => 'TempPass@123',
        'role'        => 'faculty',
        'department'  => 'CSE',
        'employee_id' => 'EMP-TMP-99',
    ]);
    p4_check('User creation succeeds with password_hash()', $newUid > 0);
    $hashCheck = (string) $pdo->query("SELECT password_hash FROM users WHERE id = {$newUid}")->fetchColumn();
    p4_check('Created user password verifies with password_verify()', password_verify('TempPass@123', $hashCheck));

    admin_update_user($newUid, [
        'full_name'   => 'Updated Temp User',
        'email'       => 'temp_p4_user@obe360.edu',
        'role'        => 'exam_cell',
        'department'  => 'Exam Cell',
        'employee_id' => 'EMP-TMP-99',
        'is_active'   => 1,
    ], 2);
    $toggled = admin_toggle_user_status($newUid, 2);
    p4_check('Account deactivation toggle works', $toggled === 0);
    $toggledBack = admin_toggle_user_status($newUid, 2);
    p4_check('Account activation toggle works', $toggledBack === 1);

    hod_update_institutional_settings([
        'direct_weight_pct'          => 70,
        'indirect_weight_pct'        => 30,
        'student_pass_threshold_pct' => 55,
        'co_target_pct'              => 65,
        'level_1_min_pct'            => 50,
        'level_2_min_pct'            => 60,
        'level_3_min_pct'            => 75,
        'absent_policy'              => 'exclude',
    ], 1);
    $updW = (float) $pdo->query("SELECT default_direct_weight_pct FROM obe_settings LIMIT 1")->fetchColumn();
    p4_check('Attainment configuration update succeeds inside transaction', $updW === 70.0);
} finally {
    $pdo->rollBack();
}

p4_check('Transaction rollback restored PO count', (int) $pdo->query('SELECT COUNT(*) FROM program_outcomes')->fetchColumn() === $initialPoCount);
p4_check('Transaction rollback restored CO count', (int) $pdo->query('SELECT COUNT(*) FROM course_outcomes')->fetchColumn() === $initialCoCount);
p4_check('Transaction rollback restored User count', (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === $initialUserCnt);

// Duplicate validation & rule checks (no writes)
$dupPoErr = false;
try { hod_create_program_outcome(['po_code' => 'PO1', 'title' => 'Dup', 'description' => 'Dup', 'category' => 'PO', 'target_attainment_pct' => 60], 1); } catch (InvalidArgumentException $e) { $dupPoErr = true; }
p4_check('Duplicate PO identifier rejected', $dupPoErr);

$dupCourseErr = false;
try { hod_create_course(['course_code' => 'CS301', 'course_name' => 'Dup', 'semester' => 4, 'credits' => 4, 'academic_year' => '2026-27']); } catch (InvalidArgumentException $e) { $dupCourseErr = true; }
p4_check('Duplicate course code rejected', $dupCourseErr);

$dupCoErr = false;
try { hod_create_course_outcome(1, ['co_code' => 'CO1', 'description' => 'Dup', 'bloom_level' => 'L2', 'target_attainment_pct' => 60]); } catch (InvalidArgumentException $e) { $dupCoErr = true; }
p4_check('Duplicate CO identifier within course rejected', $dupCoErr);

// 5 & 6: Attainment config validation & Role security validation
$badWeights = false;
try { validate_obe_thresholds(['direct_weight_pct' => 70, 'indirect_weight_pct' => 20, 'level_1_min_pct' => 50, 'level_2_min_pct' => 60, 'level_3_min_pct' => 70]); } catch (InvalidArgumentException $e) { $badWeights = true; }
p4_check('Attainment config rejects weights != 100%', $badWeights);

$badLevels = false;
try { validate_obe_thresholds(['direct_weight_pct' => 80, 'indirect_weight_pct' => 20, 'level_1_min_pct' => 65, 'level_2_min_pct' => 60, 'level_3_min_pct' => 70]); } catch (InvalidArgumentException $e) { $badLevels = true; }
p4_check('Attainment config rejects invalid NBA level ordering', $badLevels);

$badRole = false;
try { admin_create_user(['full_name'=>'X','email'=>'x@obe360.edu','username'=>'xuser','password'=>'ValidPass1','role'=>'superhacker']); } catch (InvalidArgumentException $e) { $badRole = true; }
p4_check('Invalid role assignment rejected', $badRole);

$selfDemote = false;
try { admin_update_user(2, ['full_name'=>'Admin','email'=>'admin@obe360.edu','role'=>'student','is_active'=>1], 2); } catch (InvalidArgumentException $e) { $selfDemote = true; }
p4_check('Admin self-demotion blocked', $selfDemote);

$selfDeact = false;
try { admin_toggle_user_status(2, 2); } catch (InvalidArgumentException $e) { $selfDeact = true; }
p4_check('Admin self-deactivation blocked', $selfDeact);

// 7 & 10: Attainment analysis & Paper immutability
$analysis = hod_get_attainment_analysis(null);
p4_check('Attainment analysis returns live PO/CO/Snapshot data', count($analysis['po_rows']) === 12 && count($analysis['co_rows']) >= 15 && count($analysis['snapshots']) >= 3);

$immPaperErr = false;
try { hod_review_exam_paper(1, 'reject', 'Should not change published paper', 1); } catch (InvalidArgumentException $e) { $immPaperErr = true; }
p4_check('Published/approved paper cannot be modified by re-review', $immPaperErr);

// 14 & 15: Audit filtering & immutability
$auditRes = admin_query_audit_logs(['action' => 'SYSTEM_SEED_COMPLETED'], 1, 20);
p4_check('Audit log viewer filters by action accurately', $auditRes['total'] >= 1);

$auditUpdBlocked = false;
try { $pdo->exec("UPDATE audit_logs SET action = 'HACK' WHERE id = 1"); } catch (Throwable $e) { $auditUpdBlocked = true; }
p4_check('Audit log UPDATE blocked', $auditUpdBlocked);

// ============================================================================
// PART B: Live Apache HTTP, RBAC, CSRF & API Endpoint Verification
// ============================================================================

$hodCk = p4_login($base, 'hod_cs', 'Hod@2026!');
$admCk = p4_login($base, 'admin', 'Admin@2026!');
$facCk = p4_login($base, 'fac_sharma', 'Faculty@2026!');
$stuCk = p4_login($base, 'stu_101', 'Student@2026!');

$hodPages = [
    '/hod/dashboard.php',
    '/hod/po_setup.php',
    '/hod/courses.php',
    '/hod/co_po_matrix.php',
    '/hod/attainment_settings.php',
    '/hod/attainment_overview.php',
    '/hod/paper_approvals.php',
    '/hod/faculty_monitoring.php',
];
$admPages = [
    '/admin/dashboard.php',
    '/admin/users.php',
    '/admin/system_config.php',
    '/admin/audit_logs.php',
];

$hodCsrf = '';
foreach ($hodPages as $hp) {
    $r = p4_http($base . $hp, 'GET', null, $hodCk);
    if ($hodCsrf === '') $hodCsrf = p4_extract_csrf($r['body']);
    $hasErr = (bool) preg_match('/\b(Fatal error|Warning|Notice|Parse error|Uncaught)\b.*on line \d+/i', $r['body']);
    p4_check("HOD accesses {$hp} -> 200 & zero PHP errors", $r['status'] === 200 && !$hasErr);
}

$admCsrf = '';
foreach ($admPages as $ap) {
    $r = p4_http($base . $ap, 'GET', null, $admCk);
    if ($admCsrf === '') $admCsrf = p4_extract_csrf($r['body']);
    $hasErr = (bool) preg_match('/\b(Fatal error|Warning|Notice|Parse error|Uncaught)\b.*on line \d+/i', $r['body']);
    p4_check("Admin accesses {$ap} -> 200 & zero PHP errors", $r['status'] === 200 && !$hasErr);
}

// Cross-role Direct URL Isolation (HOD vs Admin vs Faculty vs Student)
p4_check('HOD blocked (403) from admin/users.php', p4_http("$base/admin/users.php", 'GET', null, $hodCk)['status'] === 403);
p4_check('HOD blocked (403) from admin/system_config.php', p4_http("$base/admin/system_config.php", 'GET', null, $hodCk)['status'] === 403);
p4_check('HOD blocked (403) from admin/audit_logs.php', p4_http("$base/admin/audit_logs.php", 'GET', null, $hodCk)['status'] === 403);
p4_check('Admin blocked (403) from hod/paper_approvals.php', p4_http("$base/hod/paper_approvals.php", 'GET', null, $admCk)['status'] === 403);
p4_check('Admin blocked (403) from hod/po_setup.php', p4_http("$base/hod/po_setup.php", 'GET', null, $admCk)['status'] === 403);
p4_check('Faculty blocked (403) from hod/po_setup.php', p4_http("$base/hod/po_setup.php", 'GET', null, $facCk)['status'] === 403);
p4_check('Faculty blocked (403) from admin/users.php', p4_http("$base/admin/users.php", 'GET', null, $facCk)['status'] === 403);
p4_check('Student blocked (403) from hod/attainment_overview.php', p4_http("$base/hod/attainment_overview.php", 'GET', null, $stuCk)['status'] === 403);
p4_check('Student blocked (403) from admin/audit_logs.php', p4_http("$base/admin/audit_logs.php", 'GET', null, $stuCk)['status'] === 403);

// API Authorization & Validation Tests
p4_check('Unauthenticated api/co_po_matrix.php -> 401', p4_http("$base/api/co_po_matrix.php?course_id=1")['status'] === 401);
p4_check('Unauthenticated api/paper_workflow.php -> 401', p4_http("$base/api/paper_workflow.php?paper_id=2")['status'] === 401);
p4_check('Unauthenticated api/admin_users.php -> 401', p4_http("$base/api/admin_users.php")['status'] === 401);

p4_check('Admin blocked (403) on api/paper_workflow.php POST', p4_http("$base/api/paper_workflow.php", 'POST', json_encode(['paper_id' => 2, 'decision' => 'approve']), $admCk, ['Content-Type: application/json', "X-CSRF-Token: {$admCsrf}"])['status'] === 403);
p4_check('HOD blocked (403) on api/admin_users.php', p4_http("$base/api/admin_users.php", 'GET', null, $hodCk)['status'] === 403);
p4_check('Faculty blocked (403) on unassigned CS302 api/co_po_matrix.php', p4_http("$base/api/co_po_matrix.php?course_id=2", 'GET', null, $facCk)['status'] === 403);
p4_check('Student blocked (403) on api/co_po_matrix.php', p4_http("$base/api/co_po_matrix.php?course_id=1", 'GET', null, $stuCk)['status'] === 403);

// CSRF Rejection on APIs & Forms
p4_check('CSRF rejected (403) on api/co_po_matrix.php POST', p4_http("$base/api/co_po_matrix.php", 'POST', json_encode(['course_id' => 1, 'entries' => []]), $hodCk, ['Content-Type: application/json'])['status'] === 403);
p4_check('CSRF rejected (403) on api/paper_workflow.php POST', p4_http("$base/api/paper_workflow.php", 'POST', json_encode(['paper_id' => 2, 'decision' => 'approve']), $hodCk, ['Content-Type: application/json'])['status'] === 403);
p4_check('CSRF rejected (403) on api/admin_users.php POST', p4_http("$base/api/admin_users.php", 'POST', json_encode(['action' => 'toggle_status', 'user_id' => 3]), $admCk, ['Content-Type: application/json'])['status'] === 403);

// Valid CO-PO Matrix API save (idempotent existing CS301 CO1->PO1 = 3) + Invalid correlation 4 -> 422
$co1Id = (int) $pdo->query("SELECT id FROM course_outcomes WHERE course_id = 1 AND co_code = 'CO1' LIMIT 1")->fetchColumn();
$po1Id = (int) $pdo->query("SELECT id FROM program_outcomes WHERE po_code = 'PO1' LIMIT 1")->fetchColumn();

$saveMatrix = p4_http("$base/api/co_po_matrix.php", 'POST', json_encode([
    'course_id' => 1,
    'entries'   => [['co_id' => $co1Id, 'po_id' => $po1Id, 'level' => 3]],
]), $hodCk, ['Content-Type: application/json', "X-CSRF-Token: {$hodCsrf}"]);
$smJson = json_decode($saveMatrix['body'], true);
p4_check('CO-PO Matrix AJAX save succeeds (200)', $saveMatrix['status'] === 200 && ($smJson['ok'] ?? false) === true);

$badMatrix = p4_http("$base/api/co_po_matrix.php", 'POST', json_encode([
    'course_id' => 1,
    'entries'   => [['co_id' => $co1Id, 'po_id' => $po1Id, 'level' => 4]],
]), $hodCk, ['Content-Type: application/json', "X-CSRF-Token: {$hodCsrf}"]);
p4_check('CO-PO Matrix rejects invalid correlation level 4 (422)', $badMatrix['status'] === 422);

// Mandatory rejection reason check on api/paper_workflow.php (paper 2 is submitted)
$emptyReason = p4_http("$base/api/paper_workflow.php", 'POST', json_encode([
    'paper_id' => 2,
    'decision' => 'reject',
    'comments' => '   ',
]), $hodCk, ['Content-Type: application/json', "X-CSRF-Token: {$hodCsrf}"]);
p4_check('Paper rejection without mandatory reason returns 422', $emptyReason['status'] === 422);

// Controlled paper approval/rejection snapshot test using a temporary draft/submitted paper, cleaned up via transaction?
// Note: hod_review_exam_paper writes exam_paper_revisions/paper_approvals; verify paper_workflow GET returns paper 2 details cleanly
$pwGet = p4_http("$base/api/paper_workflow.php?paper_id=2", 'GET', null, $hodCk);
$pwJson = json_decode($pwGet['body'], true);
p4_check('Paper inspection GET returns questions & history', $pwGet['status'] === 200 && !empty($pwJson['data']['questions']) && !empty($pwJson['data']['history']));

// Logout all test sessions cleanly
foreach ([[$hodCk, $hodCsrf], [$admCk, $admCsrf]] as [$ck, $cTok]) {
    p4_http("$base/logout.php", 'POST', http_build_query(['_csrf_token' => $cTok]), $ck);
    @unlink($ck);
}
@unlink($facCk);
@unlink($stuCk);

echo PHP_EOL . "Phase 4 Summary: {$passed} passed, {$failed} failed." . PHP_EOL;
exit($failed > 0 ? 1 : 0);
