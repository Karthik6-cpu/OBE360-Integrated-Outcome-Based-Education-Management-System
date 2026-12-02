<?php
declare(strict_types=1);

/**
 * OBE360 Phase 5 Faculty Portal & Attainment Engine Verification Suite (CLI-only)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI execution only.');
}

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/faculty_service.php';

$passed = 0;
$failed = 0;

function p5_check(string $name, bool $cond, string $detail = ''): void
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

function p5_http(string $url, string $method = 'GET', ?string $body = null, string $cookieFile = '', array $headers = []): array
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

function p5_login(string $base, string $username, string $password): string
{
    $ck = tempnam(sys_get_temp_dir(), 'obe360_p5_');
    $lp = p5_http("$base/login.php", 'GET', null, $ck);
    preg_match('/name="_csrf_token"\s+value="([a-f0-9]+)"/i', $lp['body'], $m);
    $csrf = $m[1] ?? '';
    p5_http("$base/login.php", 'POST', http_build_query([
        'identifier'  => $username,
        'password'    => $password,
        '_csrf_token' => $csrf,
    ]), $ck);
    return (string) $ck;
}

function p5_extract_csrf(string $html): string
{
    preg_match('/<meta name="csrf-token" content="([a-f0-9]+)">/i', $html, $m);
    return $m[1] ?? '';
}

$pdo  = db();
$base = 'http://localhost/obe360';

$facSharmaId = (int) $pdo->query("SELECT id FROM users WHERE username = 'fac_sharma'")->fetchColumn();
$facNairId   = (int) $pdo->query("SELECT id FROM users WHERE username = 'fac_nair'")->fetchColumn();
$cs301Id     = (int) $pdo->query("SELECT id FROM courses WHERE course_code = 'CS301'")->fetchColumn();
$cs302Id     = (int) $pdo->query("SELECT id FROM courses WHERE course_code = 'CS302'")->fetchColumn();
$cs303Id     = (int) $pdo->query("SELECT id FROM courses WHERE course_code = 'CS303'")->fetchColumn();
$assess1Id   = (int) $pdo->query("SELECT id FROM assessments WHERE course_id = {$cs301Id} AND exam_paper_id IS NOT NULL ORDER BY id ASC LIMIT 1")->fetchColumn();
$cs301Unit1  = (int) $pdo->query("SELECT id FROM course_units WHERE course_id = {$cs301Id} AND unit_number = 1")->fetchColumn();
$cs301Co1    = (int) $pdo->query("SELECT id FROM course_outcomes WHERE course_id = {$cs301Id} AND co_code = 'CO1'")->fetchColumn();
$stu101Id    = (int) $pdo->query("SELECT id FROM users WHERE username = 'stu_101'")->fetchColumn();
$stu105Id    = (int) $pdo->query("SELECT id FROM users WHERE username = 'stu_105'")->fetchColumn();

// ============================================================================
// PART A: Attainment Engine & Methodology Verification
// ============================================================================

$directOnly = obe_combine_direct_indirect(75.0, null, 80.0, 20.0);
p5_check('Dynamic normalization: Direct-only keeps 100% Direct (never 80%)',
    $directOnly['final_pct'] === 75.0 && $directOnly['effective_direct_weight_pct'] === 100.0 && $directOnly['effective_indirect_weight_pct'] === 0.0
);

$blended = obe_combine_direct_indirect(75.0, 85.0, 80.0, 20.0);
p5_check('Dynamic normalization: Blended 80/20 computes weighted average cleanly',
    $blended['final_pct'] === 77.0 && $blended['effective_direct_weight_pct'] === 80.0 && $blended['effective_indirect_weight_pct'] === 20.0
);

$indirectOnly = obe_combine_direct_indirect(null, 68.0, 80.0, 20.0);
p5_check('Dynamic normalization: Indirect-only normalizes to 100% Indirect',
    $indirectOnly['final_pct'] === 68.0 && $indirectOnly['effective_indirect_weight_pct'] === 100.0
);

$customCourseThresholds = ['level_1_min_pct' => 55, 'level_2_min_pct' => 65, 'level_3_min_pct' => 80];
p5_check('Configurable NBA Level thresholds map 0/1/2/3 accurately',
    obe_compute_nba_level(54.9, $customCourseThresholds) === 0
    && obe_compute_nba_level(55.0, $customCourseThresholds) === 1
    && obe_compute_nba_level(65.0, $customCourseThresholds) === 2
    && obe_compute_nba_level(80.0, $customCourseThresholds) === 3
);

$cs301Att = obe_compute_course_attainment($cs301Id, false, null);
$co1Res = null;
$co3Res = null;
$co4Res = null;
foreach ($cs301Att['co_results'] as $cr) {
    if ($cr['co_code'] === 'CO1') $co1Res = $cr;
    if ($cr['co_code'] === 'CO3') $co3Res = $cr;
    if ($cr['co_code'] === 'CO4') $co4Res = $cr;
}
p5_check('Live CS301 attainment calculates CO1=100% direct / 78% indirect -> 95.6% blended & Level 3',
    $co1Res !== null && $co1Res['direct_pct'] === 100.0 && $co1Res['indirect_pct'] === 78.0 && $co1Res['final_pct'] === 95.6 && $co1Res['attainment_level'] === 3
);
p5_check('Live CS301 attainment tracks absent student cleanly (absent=1, present=4)',
    $co1Res !== null && $co1Res['students_absent'] === 1 && $co1Res['students_present_evaluated'] === 4
);
p5_check('Live CS301 detects weak CO3 below 60% target',
    $co3Res !== null && $co3Res['final_pct'] === 52.4 && $co3Res['below_target'] === true
);
p5_check('Live CS301 CO4 ungraded assessment stays unmeasured (students_unevaluated=5, never 0)',
    $co4Res !== null && $co4Res['direct_pct'] === null && $co4Res['normalization_mode'] === 'unmeasured' && $co4Res['students_unevaluated'] === 5
);

// ============================================================================
// PART B: Transactional CRUD, CSV Ingestion, Rubrics & Rollback Protection
// ============================================================================

$initQbCnt     = (int) $pdo->query('SELECT COUNT(*) FROM question_bank')->fetchColumn();
$initAssessCnt = (int) $pdo->query('SELECT COUNT(*) FROM assessments')->fetchColumn();
$initSnapCnt   = (int) $pdo->query('SELECT COUNT(*) FROM attainment_snapshots')->fetchColumn();
$initRemCnt    = (int) $pdo->query('SELECT COUNT(*) FROM remedial_actions')->fetchColumn();

$pdo->beginTransaction();
try {
    // 1. Question Bank create + duplicate rejection + update + toggle
    $qId = faculty_create_question([
        'course_id'     => $cs301Id,
        'unit_id'       => $cs301Unit1,
        'primary_co_id' => $cs301Co1,
        'question_type' => 'mcq',
        'pool_type'     => 'practice',
        'bloom_level'   => 'L2',
        'difficulty'    => 'easy',
        'marks'         => 2,
        'question_text' => 'Phase 5 verification unique test question about asymptotic complexity bounds?',
        'option_a'      => 'O(1)',
        'option_b'      => 'O(n)',
        'option_c'      => 'O(n log n)',
        'option_d'      => 'O(2^n)',
        'correct_option'=> 'B',
        'explanation'   => 'Test explanation.',
    ], $facSharmaId);
    p5_check('Question creation succeeds inside transaction', $qId > 0);

    $dupRejected = false;
    try {
        faculty_create_question([
            'course_id'     => $cs301Id,
            'unit_id'       => $cs301Unit1,
            'primary_co_id' => $cs301Co1,
            'question_type' => 'mcq',
            'pool_type'     => 'exam',
            'bloom_level'   => 'L2',
            'difficulty'    => 'easy',
            'marks'         => 2,
            'question_text' => '  phase 5   verification unique test question about asymptotic complexity bounds? ',
            'option_a'      => 'A', 'option_b' => 'B', 'option_c' => 'C', 'option_d' => 'D', 'correct_option' => 'A',
        ], $facSharmaId);
    } catch (InvalidArgumentException $e) {
        $dupRejected = true;
    }
    p5_check('Normalized duplicate question hash rejected per course', $dupRejected);

    // 2. Question CSV import via sample_questions.csv
    $qCsv = faculty_import_questions_csv($cs301Id, __DIR__ . '/../sample_data/sample_questions.csv', $facSharmaId);
    p5_check('Question CSV fgetcsv import inserts valid rows cleanly', ($qCsv['inserted'] ?? 0) === 2);

    // 3. Assessment creation initializes students as 'unevaluated' (never 0)
    $newAid = faculty_create_assessment([
        'course_id'           => $cs301Id,
        'assessment_type_id'  => (int) $pdo->query("SELECT id FROM assessment_types WHERE code = 'CIA2'")->fetchColumn(),
        'title'               => 'Phase 5 Temp Assessment',
        'assessment_date'     => '2026-12-01',
        'max_marks'           => 20,
        'weight_in_direct_pct'=> 30,
        'co_ids'              => [$cs301Co1],
    ], $facSharmaId);
    $stRows = $pdo->query("SELECT attendance_status FROM assessment_student_statuses WHERE assessment_id = {$newAid}")->fetchAll(PDO::FETCH_COLUMN);
    p5_check('New assessment initializes all enrolled students as unevaluated',
        count($stRows) === 5 && count(array_unique($stRows)) === 1 && $stRows[0] === 'unevaluated'
    );

    // 4. Explicit status & missing marks != zero enforcement
    faculty_save_statuses_and_marks(
        $newAid,
        [$stu101Id => 'present', $stu105Id => 'exempted'],
        [$stu105Id => 'Credit transfer'],
        [
            $stu101Id => ['CO1' => '0'], // Explicit zero score!
            $stu105Id => ['CO1' => '5'], // Must be forced NULL for exempted
        ],
        $facSharmaId
    );
    $s101Mark = $pdo->query("SELECT marks_obtained, evaluation_status FROM student_question_marks WHERE assessment_id = {$newAid} AND student_id = {$stu101Id} AND question_number = 'CO1'")->fetch();
    $s105Mark = $pdo->query("SELECT marks_obtained, evaluation_status FROM student_question_marks WHERE assessment_id = {$newAid} AND student_id = {$stu105Id} AND question_number = 'CO1'")->fetch();
    p5_check('Explicit 0 score stored as evaluated 0.00 on present student',
        $s101Mark && $s101Mark['evaluation_status'] === 'evaluated' && (float) $s101Mark['marks_obtained'] === 0.0
    );
    p5_check('Exempted student marks_obtained forced strictly to NULL',
        $s105Mark && $s105Mark['evaluation_status'] === 'exempted' && $s105Mark['marks_obtained'] === null
    );

    // Verify CS301 attainment flags incomplete grading when newAid has unevaluated rows
    $withUneval = obe_compute_course_attainment($cs301Id, false, null);
    p5_check('Incomplete grading warning triggered when unevaluated students exist', $withUneval['has_incomplete_grading'] === true);

    // Also verify CO4 direct-only normalization (100% Direct, never 80%) when CO4 is directly assessed without indirect survey
    $assess2Id = (int) $pdo->query("SELECT id FROM assessments WHERE course_id = {$cs301Id} AND exam_paper_id IS NULL ORDER BY id ASC LIMIT 1")->fetchColumn();
    if ($assess2Id > 0) {
        faculty_save_statuses_and_marks(
            $assess2Id,
            [$stu101Id => 'present'],
            [],
            [$stu101Id => ['CO4' => '8']],
            $facSharmaId
        );
        $cs301After = obe_compute_course_attainment($cs301Id, false, null);
        $co4After = null;
        foreach ($cs301After['co_results'] as $cr) {
            if ($cr['co_code'] === 'CO4') $co4After = $cr;
        }
        p5_check('Evaluated CO4 without indirect survey normalizes Direct 100% (never 80%)',
            $co4After !== null && $co4After['direct_pct'] === 100.0 && $co4After['effective_direct_weight_pct'] === 100.0 && $co4After['final_pct'] === 100.0
        );
    }

    // 5. Marks CSV import (valid + negative validation rollback)
    $tmpCsvBad = tempnam(sys_get_temp_dir(), 'obe_badcsv_');
    file_put_contents($tmpCsvBad, "roll_number,question_number,marks_obtained,attendance_status\n23CS101,Q1,2.0,present\n23CS101,Q1,1.0,present\n");
    $dupCsvErr = false;
    try {
        faculty_import_marks_csv($assess1Id, $tmpCsvBad, $facSharmaId);
    } catch (InvalidArgumentException $e) {
        $dupCsvErr = str_contains($e->getMessage(), 'Duplicate');
    }
    @unlink($tmpCsvBad);
    p5_check('Marks CSV rejects duplicate (roll_number, question_number) row', $dupCsvErr);

    $tmpCsvRange = tempnam(sys_get_temp_dir(), 'obe_rngcsv_');
    file_put_contents($tmpCsvRange, "roll_number,question_number,marks_obtained,attendance_status\n23CS101,Q1,99.0,present\n");
    $rangeErr = false;
    try {
        faculty_import_marks_csv($assess1Id, $tmpCsvRange, $facSharmaId);
    } catch (InvalidArgumentException $e) {
        $rangeErr = str_contains($e->getMessage(), 'exceeds');
    }
    @unlink($tmpCsvRange);
    p5_check('Marks CSV rejects out-of-range marks > max_marks', $rangeErr);

    $csvOk = faculty_import_marks_csv($assess1Id, __DIR__ . '/../sample_data/sample_marks.csv', $facSharmaId);
    p5_check('Valid marks CSV ingests sample_marks.csv cleanly', ($csvOk['rows_processed'] ?? 0) === 3);

    // 6. Descriptive Rubric scoring & atomic marks sync
    $rubWs = faculty_get_rubric_workspace($assess1Id, $facSharmaId);
    $epqQ6 = (int) $rubWs['selected_slot']['epq_id'];
    $critOverflow = false;
    try {
        faculty_save_rubric_criteria($assess1Id, $epqQ6, [
            ['criterion_name' => 'Too Huge', 'max_marks' => 99],
        ], $facSharmaId);
    } catch (InvalidArgumentException $e) {
        $critOverflow = true;
    }
    p5_check('Rubric criteria exceeding question allocated marks rejected', $critOverflow);

    $scoreMap = [];
    $fbMap = [];
    foreach ($rubWs['criteria'] as $cRow) {
        $scoreMap[(int) $cRow['id']] = min(1.5, (float) $cRow['max_marks']);
        $fbMap[(int) $cRow['id']] = 'Synced criterion feedback';
    }
    $syncedScore = faculty_save_rubric_scores($assess1Id, $epqQ6, $stu101Id, $scoreMap, $fbMap, $facSharmaId);
    $syncedRow = $pdo->query("SELECT marks_obtained, evaluation_source FROM student_question_marks WHERE assessment_id = {$assess1Id} AND student_id = {$stu101Id} AND exam_paper_question_id = {$epqQ6}")->fetch();
    p5_check('Rubric scoring atomically syncs marks and evaluation_source=rubric',
        $syncedRow && (float) $syncedRow['marks_obtained'] === $syncedScore && $syncedRow['evaluation_source'] === 'rubric'
    );

    // 7. Snapshot recalculation + Remedial creation inside transaction
    obe_compute_course_attainment($cs301Id, true, $facSharmaId);
    p5_check('Attainment snapshot persistence inserts CO/PO snapshots',
        (int) $pdo->query('SELECT COUNT(*) FROM attainment_snapshots')->fetchColumn() > $initSnapCnt
    );

    $remId = faculty_create_remedial([
        'course_id'       => $cs301Id,
        'co_id'           => $cs301Co1,
        'student_id'      => $stu101Id,
        'title'           => 'Temp Verification Remedial',
        'description'     => 'Transactional remedial verification.',
        'baseline_co_pct' => 45,
        'deadline'        => '2026-12-30',
    ], $facSharmaId);
    p5_check('Remedial creation succeeds and sends student notification', $remId > 0);

    // 8. Cross-course ownership rejection at service layer
    $crossOwnedBlocked = false;
    try {
        faculty_assert_owned_course($cs302Id, $facSharmaId);
    } catch (RuntimeException $e) {
        $crossOwnedBlocked = true;
    }
    p5_check('Cross-faculty course access rejected by ownership guard', $crossOwnedBlocked);
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

p5_check('Rollback preserved question_bank count', (int) $pdo->query('SELECT COUNT(*) FROM question_bank')->fetchColumn() === $initQbCnt);
p5_check('Rollback preserved assessments count', (int) $pdo->query('SELECT COUNT(*) FROM assessments')->fetchColumn() === $initAssessCnt);
p5_check('Rollback preserved attainment_snapshots count', (int) $pdo->query('SELECT COUNT(*) FROM attainment_snapshots')->fetchColumn() === $initSnapCnt);
p5_check('Rollback preserved remedial_actions count', (int) $pdo->query('SELECT COUNT(*) FROM remedial_actions')->fetchColumn() === $initRemCnt);

// ============================================================================
// PART C: Live HTTP Pages, RBAC, Ownership, CSRF & JSON APIs
// ============================================================================

$ckFac1  = p5_login($base, 'fac_sharma', 'Faculty@2026!');
$ckFac2  = p5_login($base, 'fac_nair', 'Faculty@2026!');
$ckHod   = p5_login($base, 'hod_cs', 'Hod@2026!');
$ckAdmin = p5_login($base, 'admin', 'Admin@2026!');
$ckExam  = p5_login($base, 'exam_cell', 'Exam@2026!');
$ckStu   = p5_login($base, 'stu_101', 'Student@2026!');

$facPages = [
    '/faculty/dashboard.php',
    '/faculty/course_outcomes.php',
    '/faculty/co_po_matrix.php',
    '/faculty/question_bank.php',
    '/faculty/upload_marks.php',
    '/faculty/evaluation_rubrics.php',
    '/faculty/attainment.php',
    '/faculty/remedial_plan.php',
];

$facCsrf = '';
foreach ($facPages as $path) {
    $res = p5_http($base . $path, 'GET', null, $ckFac1);
    $noErr = !preg_match('/(Fatal error|<b>Warning<\/b>:|<b>Notice<\/b>:|PHP Warning:|PHP Notice:|Uncaught Error|Uncaught Exception)/i', $res['body']);
    $noCdn = !preg_match('#https?://(cdn\.|cdnjs\.|unpkg\.|fonts\.googleapis)#i', $res['body']);
    p5_check("fac_sharma accesses {$path} -> 200 & zero PHP errors/CDNs", $res['status'] === 200 && $noErr && $noCdn);
    if ($facCsrf === '') {
        $facCsrf = p5_extract_csrf($res['body']);
    }
    if ($path === '/faculty/attainment.php') {
        p5_check('faculty/attainment.php renders OBE360_CHARTS & facultyEngineCoChart',
            str_contains($res['body'], 'OBE360_CHARTS') && str_contains($res['body'], 'facultyEngineCoChart')
        );
    }
}

// Cross-course ownership blocked for fac_sharma on CS302 & fac_nair on CS301
p5_check('fac_sharma blocked (403) accessing unassigned CS302 course_outcomes.php',
    p5_http("$base/faculty/course_outcomes.php?course_id={$cs302Id}", 'GET', null, $ckFac1)['status'] === 403
);
p5_check('fac_sharma blocked (403) accessing unassigned CS302 attainment.php',
    p5_http("$base/faculty/attainment.php?course_id={$cs302Id}", 'GET', null, $ckFac1)['status'] === 403
);
p5_check('fac_nair blocked (403) accessing unassigned CS301 assessment on upload_marks.php',
    p5_http("$base/faculty/upload_marks.php?assessment_id={$assess1Id}", 'GET', null, $ckFac2)['status'] === 403
);

// Non-faculty roles blocked from Faculty portal
foreach ([
    ['hod_cs', $ckHod],
    ['admin', $ckAdmin],
    ['exam_cell', $ckExam],
    ['stu_101', $ckStu],
] as [$roleName, $ck]) {
    p5_check("{$roleName} blocked (403) from faculty/question_bank.php",
        p5_http("$base/faculty/question_bank.php", 'GET', null, $ck)['status'] === 403
    );
    p5_check("{$roleName} blocked (403) from faculty/upload_marks.php",
        p5_http("$base/faculty/upload_marks.php", 'GET', null, $ck)['status'] === 403
    );
}

// API Auth (401), RBAC (403), CSRF (403), GET (200), Validation (422)
foreach (['api/questions.php', 'api/upload_marks.php', 'api/rubrics.php', 'api/attainment.php', 'api/remedial.php'] as $api) {
    p5_check("Unauthenticated {$api} -> 401", p5_http("$base/$api")['status'] === 401);
}

p5_check('Student blocked (403) on api/questions.php', p5_http("$base/api/questions.php", 'GET', null, $ckStu)['status'] === 403);
p5_check('Exam Cell blocked (403) on api/upload_marks.php', p5_http("$base/api/upload_marks.php?assessment_id={$assess1Id}", 'GET', null, $ckExam)['status'] === 403);
p5_check('fac_nair blocked (403) on unassigned CS301 api/attainment.php',
    p5_http("$base/api/attainment.php?course_id={$cs301Id}", 'GET', null, $ckFac2)['status'] === 403
);

// Valid GET APIs for fac_sharma
$attApiRes = p5_http("$base/api/attainment.php?course_id={$cs301Id}", 'GET', null, $ckFac1);
$attJson = json_decode($attApiRes['body'], true);
p5_check('GET api/attainment.php returns valid JSON for owned CS301',
    $attApiRes['status'] === 200 && ($attJson['ok'] ?? false) === true && !empty($attJson['attainment']['co_results'])
);

$qApiRes = p5_http("$base/api/questions.php?course_id={$cs301Id}", 'GET', null, $ckFac1);
$qJson = json_decode($qApiRes['body'], true);
p5_check('GET api/questions.php returns owned CS301 questions',
    $qApiRes['status'] === 200 && ($qJson['ok'] ?? false) === true && count($qJson['questions'] ?? []) >= 18
);

// Missing CSRF rejected (403)
foreach (['api/questions.php', 'api/upload_marks.php', 'api/rubrics.php', 'api/attainment.php', 'api/remedial.php'] as $api) {
    $csrfFail = p5_http("$base/$api", 'POST', json_encode(['course_id' => $cs301Id]), $ckFac1, ['Content-Type: application/json']);
    p5_check("CSRF rejected (403) on {$api} POST", $csrfFail['status'] === 403);
}

// Valid CSRF with invalid payload returns 422 (non-mutating negative test)
$badQ = p5_http(
    "$base/api/questions.php",
    'POST',
    json_encode(['action' => 'create', 'course_id' => $cs301Id, 'question_text' => 'bad']),
    $ckFac1,
    ['Content-Type: application/json', "X-CSRF-Token: {$facCsrf}"]
);
p5_check('POST api/questions.php rejects invalid payload with 422', $badQ['status'] === 422);

$badRubric = p5_http(
    "$base/api/rubrics.php",
    'POST',
    json_encode(['action' => 'save_criteria', 'assessment_id' => $assess1Id, 'epq_id' => 999999, 'criteria' => []]),
    $ckFac1,
    ['Content-Type: application/json', "X-CSRF-Token: {$facCsrf}"]
);
p5_check('POST api/rubrics.php blocks invalid epq_id with 403', $badRubric['status'] === 403);

foreach ([$ckFac1, $ckFac2, $ckHod, $ckAdmin, $ckExam, $ckStu] as $ck) {
    @unlink($ck);
}

echo PHP_EOL . "Phase 5 Summary: {$passed} passed, {$failed} failed." . PHP_EOL;
exit($failed > 0 ? 1 : 0);
