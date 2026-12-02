<?php
declare(strict_types=1);

/**
 * OBE360 Phase 7 Student Portal Verification Suite (CLI-only)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI execution only.');
}

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/student_service.php';

$passed = 0;
$failed = 0;

function p7_check(string $name, bool $cond, string $detail = ''): void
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

function p7_http(string $url, string $method = 'GET', ?string $body = null, string $cookieFile = '', array $headers = []): array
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

function p7_login(string $base, string $username, string $password): string
{
    $ck = tempnam(sys_get_temp_dir(), 'obe360_p7_');
    $lp = p7_http("$base/login.php", 'GET', null, $ck);
    preg_match('/name="_csrf_token"\s+value="([a-f0-9]+)"/i', $lp['body'], $m);
    $csrf = $m[1] ?? '';
    p7_http("$base/login.php", 'POST', http_build_query([
        'identifier'  => $username,
        'password'    => $password,
        '_csrf_token' => $csrf,
    ]), $ck);
    return (string) $ck;
}

function p7_extract_csrf(string $html): string
{
    preg_match('/<meta name="csrf-token" content="([a-f0-9]+)">/i', $html, $m);
    return $m[1] ?? '';
}

$pdo  = db();
$base = 'http://localhost/obe360';

$stu101Id = (int) $pdo->query("SELECT id FROM users WHERE username = 'stu_101'")->fetchColumn();
$stu102Id = (int) $pdo->query("SELECT id FROM users WHERE username = 'stu_102'")->fetchColumn();
$stu103Id = (int) $pdo->query("SELECT id FROM users WHERE username = 'stu_103'")->fetchColumn();
$stu105Id = (int) $pdo->query("SELECT id FROM users WHERE username = 'stu_105'")->fetchColumn();
$cs301Id  = (int) $pdo->query("SELECT id FROM courses WHERE course_code = 'CS301'")->fetchColumn();

$rem103Id = (int) $pdo->query("SELECT id FROM remedial_actions WHERE student_id = {$stu103Id} LIMIT 1")->fetchColumn();
$att103Id = (int) $pdo->query("SELECT id FROM student_practice_attempts WHERE student_id = {$stu103Id} LIMIT 1")->fetchColumn();

// ============================================================================
// PART A: Diagnostics, Status Integrity, Practice Pool Boundary & Isolation
// ============================================================================

$d102 = student_get_diagnostic_analysis($stu102Id, $cs301Id);
$hasExplicitZeroEval = false;
$hasRubricFeedback = false;
foreach ($d102['question_marks'] as $qm) {
    if ($qm['question_number'] === 'Q4' && $qm['evaluation_status'] === 'evaluated' && (float) $qm['marks_obtained'] === 0.0) {
        $hasExplicitZeroEval = true;
    }
    if (!empty($qm['rubric_summary'])) {
        $hasRubricFeedback = true;
    }
}
p7_check('Diagnostic keeps explicit 0.00 score as evaluated & renders rubric feedback',
    $hasExplicitZeroEval && $hasRubricFeedback && $d102['overall_eval_pct'] > 0
);

$d105 = student_get_diagnostic_analysis($stu105Id, $cs301Id);
p7_check('Absent student shows absent_count=1 and overall_eval_pct=NULL (never 0%)',
    $d105['absent_count'] === 1 && $d105['overall_eval_pct'] === null
);

$hist103 = student_get_practice_history_and_weak_units($stu103Id);
p7_check('Practice history identifies weak Unit 3 from incorrect response for stu_103',
    !empty($hist103['weak_units']) && (int) $hist103['weak_units'][0]['unit_number'] === 3
);

$tr101 = student_get_performance_trends($stu101Id);
p7_check('Performance trends returns exam timeline & CO comparison for stu_101',
    !empty($tr101['exam_timeline']) && !empty($tr101['co_comparison'])
);

$initSpaCnt = (int) $pdo->query('SELECT COUNT(*) FROM student_practice_attempts')->fetchColumn();
$initSprCnt = (int) $pdo->query('SELECT COUNT(*) FROM student_practice_responses')->fetchColumn();

$pdo->beginTransaction();
try {
    // 1. Practice generator strict pool_type='practice' & no answer_key/correct_option leak
    $started = student_start_practice_attempt($stu101Id, [
        'course_id'            => $cs301Id,
        'difficulty_filter'    => 'all',
        'question_type_filter' => 'all',
        'question_count'       => 5,
    ]);
    $newAttId = (int) $started['attempt_id'];
    $qs = $started['questions'];
    $qIds = array_map(fn($q) => (int) $q['id'], $qs);
    $in = implode(',', $qIds);
    $pools = $pdo->query("SELECT DISTINCT pool_type FROM question_bank WHERE id IN ({$in})")->fetchAll(PDO::FETCH_COLUMN);
    $noPreLeak = true;
    foreach ($qs as $q) {
        if (array_key_exists('answer_key', $q) || array_key_exists('correct_option', $q) || array_key_exists('explanation', $q)) {
            $noPreLeak = false;
        }
    }
    p7_check('Practice generator pulls strictly pool_type=practice with zero answer/exam leak',
        count($qs) === 5 && count($pools) === 1 && $pools[0] === 'practice' && $noPreLeak
    );

    // 2. Instant MCQ grading & descriptive hint disclosure without answer_key
    $ansMap = [];
    foreach ($qs as $q) {
        if ($q['question_type'] === 'mcq') {
            $corr = (string) $pdo->query('SELECT correct_option FROM question_bank WHERE id = ' . (int) $q['id'])->fetchColumn();
            $ansMap[(int) $q['id']] = $corr;
        } else {
            $ansMap[(int) $q['id']] = 'My self-practice outline.';
        }
    }
    $graded = student_submit_practice_attempt($newAttId, $stu101Id, $ansMap);
    p7_check('Practice submit grades all MCQs instantaneously cleanly',
        $graded['mcq_count'] > 0 && $graded['mcq_correct'] === $graded['mcq_count'] && $graded['score_pct'] === 100.0
    );

    $resNoAnsKey = true;
    foreach ($graded['results'] as $resRow) {
        if (array_key_exists('answer_key', $resRow)) {
            $resNoAnsKey = false;
        }
    }
    p7_check('Graded practice feedback never leaks faculty answer_key', $resNoAnsKey);

    $resubmitBlocked = false;
    try {
        student_submit_practice_attempt($newAttId, $stu101Id, $ansMap);
    } catch (InvalidArgumentException $e) {
        $resubmitBlocked = true;
    }
    p7_check('Double submission on completed practice attempt rejected', $resubmitBlocked);

    // 3. Cross-student isolation checks
    $crossAttBlocked = false;
    try {
        student_get_practice_attempt_detail($att103Id, $stu101Id);
    } catch (RuntimeException $e) {
        $crossAttBlocked = true;
    }
    p7_check('Cross-student practice attempt inspection blocked at service layer', $crossAttBlocked);

    $crossRemBlocked = false;
    try {
        student_update_remedial_progress($rem103Id, $stu101Id, 'in_progress', 'Unauthorized tamper');
    } catch (RuntimeException $e) {
        $crossRemBlocked = true;
    }
    p7_check('Cross-student remedial update blocked at service layer', $crossRemBlocked);

    // 4. Own remedial update works cleanly & audits
    student_update_remedial_progress($rem103Id, $stu103Id, 'submitted', 'Completed all 6 AVL drills.');
    $remStatus = (string) $pdo->query("SELECT status FROM remedial_actions WHERE id = {$rem103Id}")->fetchColumn();
    p7_check('Student can update own remedial progress to submitted', $remStatus === 'submitted');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

p7_check('Rollback preserved student_practice_attempts count', (int) $pdo->query('SELECT COUNT(*) FROM student_practice_attempts')->fetchColumn() === $initSpaCnt);
p7_check('Rollback preserved student_practice_responses count', (int) $pdo->query('SELECT COUNT(*) FROM student_practice_responses')->fetchColumn() === $initSprCnt);

// ============================================================================
// PART B: Live HTTP Pages, Cross-Student 403, RBAC, APIs & CSRF
// ============================================================================

$ckStu1 = p7_login($base, 'stu_101', 'Student@2026!');
$ckStu3 = p7_login($base, 'stu_103', 'Student@2026!');
$ckFac  = p7_login($base, 'fac_sharma', 'Faculty@2026!');
$ckHod  = p7_login($base, 'hod_cs', 'Hod@2026!');
$ckExam = p7_login($base, 'exam_cell', 'Exam@2026!');
$ckAdm  = p7_login($base, 'admin', 'Admin@2026!');

$stuPages = [
    '/student/dashboard.php',
    '/student/diagnostic.php',
    '/student/remedial_tasks.php',
    '/student/practice_generator.php',
    '/student/performance_trends.php',
    '/student/practice_history.php',
];

$stuCsrf = '';
foreach ($stuPages as $path) {
    $res = p7_http($base . $path, 'GET', null, $ckStu1);
    $noErr = !preg_match('/(Fatal error|<b>Warning<\/b>:|<b>Notice<\/b>:|PHP Warning:|Uncaught Error|Uncaught Exception)/i', $res['body']);
    $noCdn = !preg_match('#https?://(cdn\.|cdnjs\.|unpkg\.|fonts\.googleapis)#i', $res['body']);
    p7_check("stu_101 accesses {$path} -> 200 & zero PHP errors/CDNs", $res['status'] === 200 && $noErr && $noCdn);
    if ($stuCsrf === '') {
        $stuCsrf = p7_extract_csrf($res['body']);
    }
    if ($path === '/student/diagnostic.php') {
        p7_check('student/diagnostic.php emits diagCoChart & diagBloomChart',
            str_contains($res['body'], 'diagCoChart') && str_contains($res['body'], 'diagBloomChart')
        );
    }
    if ($path === '/student/performance_trends.php') {
        p7_check('student/performance_trends.php emits studentTrendChart',
            str_contains($res['body'], 'studentTrendChart')
        );
    }
}

// stu_103 sees own remedial & practice attempt cleanly
p7_check('stu_103 accesses own practice_history attempt -> 200',
    p7_http("$base/student/practice_history.php?attempt_id={$att103Id}", 'GET', null, $ckStu3)['status'] === 200
);

// Cross-student HTTP blocks (403)
p7_check('stu_101 blocked (403) accessing stu_103 practice attempt in practice_history.php',
    p7_http("$base/student/practice_history.php?attempt_id={$att103Id}", 'GET', null, $ckStu1)['status'] === 403
);
p7_check('stu_101 blocked (403) accessing stu_103 attempt via api/practice.php',
    p7_http("$base/api/practice.php?attempt_id={$att103Id}", 'GET', null, $ckStu1)['status'] === 403
);

// Non-student roles blocked (403)
foreach ([['fac_sharma', $ckFac], ['hod_cs', $ckHod], ['exam_cell', $ckExam], ['admin', $ckAdm]] as [$rName, $ck]) {
    p7_check("{$rName} blocked (403) from student/diagnostic.php",
        p7_http("$base/student/diagnostic.php", 'GET', null, $ck)['status'] === 403
    );
    p7_check("{$rName} blocked (403) from api/practice.php",
        p7_http("$base/api/practice.php?course_id={$cs301Id}", 'GET', null, $ck)['status'] === 403
    );
}

// API Auth (401), CSRF (403), GET (200), Validation (422)
p7_check('Unauthenticated api/practice.php -> 401', p7_http("$base/api/practice.php")['status'] === 401);
p7_check('CSRF rejected (403) on api/practice.php POST',
    p7_http("$base/api/practice.php", 'POST', json_encode(['action' => 'start', 'course_id' => $cs301Id]), $ckStu1, ['Content-Type: application/json'])['status'] === 403
);

$metaRes = p7_http("$base/api/practice.php?course_id={$cs301Id}", 'GET', null, $ckStu1);
$metaJson = json_decode($metaRes['body'], true);
p7_check('GET api/practice.php returns Practice Pool metadata JSON (9 items for CS301)',
    $metaRes['status'] === 200 && ($metaJson['ok'] ?? false) === true && ($metaJson['meta']['total_practice'] ?? 0) === 9
);

$badPrac = p7_http(
    "$base/api/practice.php",
    'POST',
    json_encode(['action' => 'start', 'course_id' => $cs301Id, 'question_count' => 99]),
    $ckStu1,
    ['Content-Type: application/json', "X-CSRF-Token: {$stuCsrf}"]
);
p7_check('POST api/practice.php rejects invalid question_count with 422', $badPrac['status'] === 422);

foreach ([$ckStu1, $ckStu3, $ckFac, $ckHod, $ckExam, $ckAdm] as $ck) {
    @unlink($ck);
}

echo PHP_EOL . "Phase 7 Summary: {$passed} passed, {$failed} failed." . PHP_EOL;
exit($failed > 0 ? 1 : 0);
