<?php
declare(strict_types=1);

/**
 * OBE360 Phase 6 Examination Cell Portal & Paper Versioning Verification Suite (CLI-only)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI execution only.');
}

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/paper_generator.php';

$passed = 0;
$failed = 0;

function p6_check(string $name, bool $cond, string $detail = ''): void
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

function p6_http(string $url, string $method = 'GET', ?string $body = null, string $cookieFile = '', array $headers = []): array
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

function p6_login(string $base, string $username, string $password): string
{
    $ck = tempnam(sys_get_temp_dir(), 'obe360_p6_');
    $lp = p6_http("$base/login.php", 'GET', null, $ck);
    preg_match('/name="_csrf_token"\s+value="([a-f0-9]+)"/i', $lp['body'], $m);
    $csrf = $m[1] ?? '';
    p6_http("$base/login.php", 'POST', http_build_query([
        'identifier'  => $username,
        'password'    => $password,
        '_csrf_token' => $csrf,
    ]), $ck);
    return (string) $ck;
}

function p6_extract_csrf(string $html): string
{
    preg_match('/<meta name="csrf-token" content="([a-f0-9]+)">/i', $html, $m);
    return $m[1] ?? '';
}

$pdo  = db();
$base = 'http://localhost/obe360';

$examCellId = (int) $pdo->query("SELECT id FROM users WHERE username = 'exam_cell'")->fetchColumn();
$hodId      = (int) $pdo->query("SELECT id FROM users WHERE username = 'hod_cs'")->fetchColumn();
$cs301Id    = (int) $pdo->query("SELECT id FROM courses WHERE course_code = 'CS301'")->fetchColumn();
$pracQId    = (int) $pdo->query("SELECT id FROM question_bank WHERE course_id = {$cs301Id} AND pool_type = 'practice' AND question_type = 'mcq' LIMIT 1")->fetchColumn();
$pubPaperId = (int) $pdo->query("SELECT id FROM exam_papers WHERE status = 'published' ORDER BY id ASC LIMIT 1")->fetchColumn();
$subPaperId = (int) $pdo->query("SELECT id FROM exam_papers WHERE status = 'submitted' ORDER BY id ASC LIMIT 1")->fetchColumn();

// ============================================================================
// PART A: Pool Isolation, Solver, Shortfall, Swap, Workflow & Versioning
// ============================================================================

$readiness = exam_get_pool_readiness($cs301Id);
p6_check('CS301 Exam Pool readiness counts strictly pool_type=exam (7 MCQ, 2 Desc)',
    $readiness['mcq_count'] === 7 && $readiness['desc_count'] === 2
);

$shortfallCaught = false;
try {
    exam_solve_balanced_paper($cs301Id, ['part_a_count' => 15, 'part_b_count' => 2, 'total_marks' => 46]);
} catch (InvalidArgumentException $e) {
    $shortfallCaught = str_contains($e->getMessage(), 'Shortfall');
}
p6_check('Blueprint shortfall reported cleanly when exam pool has fewer questions than requested', $shortfallCaught);

$marksMismatchCaught = false;
try {
    exam_solve_balanced_paper($cs301Id, ['part_a_count' => 5, 'part_b_count' => 2, 'total_marks' => 99]);
} catch (InvalidArgumentException $e) {
    $marksMismatchCaught = str_contains($e->getMessage(), 'Shortfall');
}
p6_check('Blueprint solver rejects unattainable exact total marks', $marksMismatchCaught);

$initEpCnt  = (int) $pdo->query('SELECT COUNT(*) FROM exam_papers')->fetchColumn();
$initEpqCnt = (int) $pdo->query('SELECT COUNT(*) FROM exam_paper_questions')->fetchColumn();
$initRevCnt = (int) $pdo->query('SELECT COUNT(*) FROM exam_paper_revisions')->fetchColumn();
$initPaCnt  = (int) $pdo->query('SELECT COUNT(*) FROM paper_approvals')->fetchColumn();

$pdo->beginTransaction();
try {
    // 1. Generate balanced draft v1
    $draftId = exam_create_generated_paper([
        'course_id'        => $cs301Id,
        'title'            => 'Phase 6 Solver Verification Paper',
        'exam_date'        => '2026-12-20',
        'duration_minutes' => 90,
        'part_a_count'     => 5,
        'part_a_marks'     => 10,
        'part_b_count'     => 2,
        'part_b_marks'     => 16,
        'total_marks'      => 26,
    ], $examCellId);
    p6_check('Balanced draft exam paper v1 created in DB', $draftId > 0);

    // Check pool_type = 'exam', zero duplicate questions, exact sum = 26.00
    $rows = $pdo->query(
        "SELECT epq.id AS slot_id, epq.question_id, epq.allocated_marks, qb.pool_type
         FROM exam_paper_questions epq
         INNER JOIN question_bank qb ON qb.id = epq.question_id
         WHERE epq.exam_paper_id = {$draftId}
         ORDER BY epq.display_order ASC"
    )->fetchAll();
    $qIds = array_map(fn($r) => (int) $r['question_id'], $rows);
    $allExam = count(array_filter($rows, fn($r) => $r['pool_type'] === 'exam')) === 7;
    $sumMarks = array_sum(array_map(fn($r) => (float) $r['allocated_marks'], $rows));
    p6_check('Generated paper has 7 unique Exam Pool questions totaling 26 marks',
        count($rows) === 7 && count(array_unique($qIds)) === 7 && $allExam && abs($sumMarks - 26.0) < 0.01
    );

    // 2. Question Swap checks on Draft v1
    $slot1Id = (int) $rows[0]['slot_id'];
    $candidates = exam_list_swap_candidates($draftId, $slot1Id);
    p6_check('Swap candidate query finds unused matching Exam Pool replacements', count($candidates) === 2);

    // Practice pool swap blocked
    $pracBlocked = false;
    try {
        exam_swap_paper_question($draftId, $slot1Id, $pracQId, $examCellId);
    } catch (InvalidArgumentException $e) {
        $pracBlocked = true;
    }
    p6_check('Swap rejects practice pool question cleanly', $pracBlocked);

    // Duplicate swap blocked
    $dupSwapBlocked = false;
    try {
        exam_swap_paper_question($draftId, $slot1Id, (int) $rows[1]['question_id'], $examCellId);
    } catch (InvalidArgumentException $e) {
        $dupSwapBlocked = str_contains($e->getMessage(), 'Duplicate');
    }
    p6_check('Swap rejects duplicate question already in paper', $dupSwapBlocked);

    // Valid swap executes
    $candId = (int) $candidates[0]['id'];
    $swapRes = exam_swap_paper_question($draftId, $slot1Id, $candId, $examCellId);
    p6_check('Valid draft question swap succeeds atomically', $swapRes['new_question_id'] === $candId);

    // 3. Workflow lifecycle: submit -> reject -> empty resubmit blocked -> resubmit -> approve
    exam_transition_paper($draftId, 'submit', 'Ready for HOD review.', $examCellId);
    $subSwapBlocked = false;
    try {
        exam_swap_paper_question($draftId, $slot1Id, (int) $rows[0]['question_id'], $examCellId);
    } catch (InvalidArgumentException $e) {
        $subSwapBlocked = true;
    }
    p6_check('Swap blocked once paper is submitted', $subSwapBlocked);

    hod_review_exam_paper($draftId, 'reject', 'Need better Bloom balance in Q1.', $hodId);
    $emptyResubBlocked = false;
    try {
        exam_transition_paper($draftId, 'resubmit', '   ', $examCellId);
    } catch (InvalidArgumentException $e) {
        $emptyResubBlocked = true;
    }
    p6_check('Empty resubmission reason blocked cleanly', $emptyResubBlocked);

    exam_transition_paper($draftId, 'resubmit', 'Adjusted Q1 to L4 difficulty.', $examCellId);
    hod_review_exam_paper($draftId, 'approve', 'Approved for v1 release.', $hodId);

    $v1QBefore = $pdo->query("SELECT question_id FROM exam_paper_questions WHERE exam_paper_id = {$draftId} ORDER BY display_order")->fetchAll(PDO::FETCH_COLUMN);

    // 4. Non-destructive version branching v1 -> v2
    $emptyBranchBlocked = false;
    try {
        exam_transition_paper($draftId, 'create_revision', '', $examCellId);
    } catch (InvalidArgumentException $e) {
        $emptyBranchBlocked = true;
    }
    p6_check('Empty revision reason blocked when creating v(N+1)', $emptyBranchBlocked);

    $v2 = exam_transition_paper($draftId, 'create_revision', 'Minor phrasing refinement requested by chair.', $examCellId);
    $v2Id = (int) $v2['paper_id'];
    p6_check('Branching approved v1 creates v2 draft with version_number=2',
        $v2Id > 0 && $v2['version_number'] === 2 && $v2['status'] === 'draft'
    );

    // Swap slot on v2 and confirm v1 questions + approved snapshot remain 100% untouched!
    $v2Slot1 = (int) $pdo->query("SELECT id FROM exam_paper_questions WHERE exam_paper_id = {$v2Id} ORDER BY display_order LIMIT 1")->fetchColumn();
    $v2Cands = exam_list_swap_candidates($v2Id, $v2Slot1);
    if (!empty($v2Cands)) {
        exam_swap_paper_question($v2Id, $v2Slot1, (int) $v2Cands[0]['id'], $examCellId);
    }
    $v1QAfter = $pdo->query("SELECT question_id FROM exam_paper_questions WHERE exam_paper_id = {$draftId} ORDER BY display_order")->fetchAll(PDO::FETCH_COLUMN);
    $v1ApprovedSnapCnt = (int) $pdo->query("SELECT COUNT(*) FROM exam_paper_revisions WHERE exam_paper_id = {$draftId} AND snapshot_event = 'approved'")->fetchColumn();
    p6_check('Approved v1 questions & approved snapshot preserved intact after v2 branched and edited',
        $v1QBefore === $v1QAfter && $v1ApprovedSnapCnt === 1
    );

    // 5. Submit -> Approve -> Lock -> Publish v2
    exam_transition_paper($v2Id, 'submit', 'Resubmitting refined v2.', $examCellId);
    hod_review_exam_paper($v2Id, 'approve', 'Approved v2.', $hodId);
    exam_transition_paper($v2Id, 'lock', 'Locked for exam hall print.', $examCellId);
    exam_transition_paper($v2Id, 'publish', 'Published to Faculty Portal.', $examCellId);
    $v2Status = (string) $pdo->query("SELECT status FROM exam_papers WHERE id = {$v2Id}")->fetchColumn();
    p6_check('Paper transitions Approved -> Locked -> Published cleanly', $v2Status === 'published');

    $pubSwapBlocked = false;
    try {
        exam_swap_paper_question($v2Id, $v2Slot1, (int) $rows[0]['question_id'], $examCellId);
    } catch (InvalidArgumentException $e) {
        $pubSwapBlocked = true;
    }
    p6_check('Modification/swap blocked on published paper', $pubSwapBlocked);
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

p6_check('Rollback restored exam_papers count', (int) $pdo->query('SELECT COUNT(*) FROM exam_papers')->fetchColumn() === $initEpCnt);
p6_check('Rollback restored exam_paper_questions count', (int) $pdo->query('SELECT COUNT(*) FROM exam_paper_questions')->fetchColumn() === $initEpqCnt);
p6_check('Rollback restored exam_paper_revisions count', (int) $pdo->query('SELECT COUNT(*) FROM exam_paper_revisions')->fetchColumn() === $initRevCnt);
p6_check('Rollback restored paper_approvals count', (int) $pdo->query('SELECT COUNT(*) FROM paper_approvals')->fetchColumn() === $initPaCnt);

// ============================================================================
// PART B: Live HTTP Pages, Print Views, RBAC, APIs & CSRF
// ============================================================================

$ckExam  = p6_login($base, 'exam_cell', 'Exam@2026!');
$ckHod   = p6_login($base, 'hod_cs', 'Hod@2026!');
$ckFac   = p6_login($base, 'fac_sharma', 'Faculty@2026!');
$ckStu   = p6_login($base, 'stu_101', 'Student@2026!');
$ckAdmin = p6_login($base, 'admin', 'Admin@2026!');

$examPages = [
    '/exam_cell/dashboard.php',
    '/exam_cell/generate_paper.php',
    '/exam_cell/approval_status.php',
    '/exam_cell/paper_history.php',
    '/exam_cell/view_paper.php?paper_id=' . $pubPaperId,
    '/exam_cell/view_paper.php?paper_id=' . $pubPaperId . '&show_key=1',
    '/reports/examination_report.php?paper_id=' . $pubPaperId,
];

$examCsrf = '';
foreach ($examPages as $path) {
    $res = p6_http($base . $path, 'GET', null, $ckExam);
    $noErr = !preg_match('/(Fatal error|<b>Warning<\/b>:|<b>Notice<\/b>:|PHP Warning:|Uncaught Error|Uncaught Exception)/i', $res['body']);
    $noCdn = !preg_match('#https?://(cdn\.|cdnjs\.|unpkg\.|fonts\.googleapis)#i', $res['body']);
    p6_check("exam_cell accesses {$path} -> 200 & zero PHP errors/CDNs", $res['status'] === 200 && $noErr && $noCdn);
    if ($examCsrf === '') {
        $examCsrf = p6_extract_csrf($res['body']);
    }
}

// HOD allowed on official print view & compliance report, blocked on Exam Cell generator/locking
p6_check('hod_cs accesses exam_cell/view_paper.php -> 200',
    p6_http("$base/exam_cell/view_paper.php?paper_id={$pubPaperId}", 'GET', null, $ckHod)['status'] === 200
);
p6_check('hod_cs accesses reports/examination_report.php -> 200',
    p6_http("$base/reports/examination_report.php?paper_id={$pubPaperId}", 'GET', null, $ckHod)['status'] === 200
);
p6_check('hod_cs blocked (403) from exam_cell/generate_paper.php',
    p6_http("$base/exam_cell/generate_paper.php", 'GET', null, $ckHod)['status'] === 403
);
p6_check('hod_cs blocked (403) from exam_cell/approval_status.php',
    p6_http("$base/exam_cell/approval_status.php", 'GET', null, $ckHod)['status'] === 403
);

// Zero leakage to Student, Faculty, Admin
foreach ([['stu_101', $ckStu], ['fac_sharma', $ckFac], ['admin', $ckAdmin]] as [$rName, $ck]) {
    p6_check("{$rName} blocked (403) from exam_cell/generate_paper.php",
        p6_http("$base/exam_cell/generate_paper.php", 'GET', null, $ck)['status'] === 403
    );
    p6_check("{$rName} blocked (403) from exam_cell/view_paper.php",
        p6_http("$base/exam_cell/view_paper.php?paper_id={$pubPaperId}", 'GET', null, $ck)['status'] === 403
    );
    p6_check("{$rName} blocked (403) from reports/examination_report.php",
        p6_http("$base/reports/examination_report.php?paper_id={$pubPaperId}", 'GET', null, $ck)['status'] === 403
    );
}

// API Auth (401), RBAC (403), CSRF (403), GET (200), Validation (422)
foreach (['api/generate_paper.php', 'api/swap_question.php', 'api/exam_workflow.php'] as $api) {
    p6_check("Unauthenticated {$api} -> 401", p6_http("$base/$api")['status'] === 401);
    p6_check("Student blocked (403) on {$api}", p6_http("$base/$api", 'GET', null, $ckStu)['status'] === 403);
    p6_check("HOD blocked (403) on {$api} POST", p6_http("$base/$api", 'POST', '{}', $ckHod, ['Content-Type: application/json'])['status'] === 403);
    p6_check("CSRF rejected (403) on {$api} POST",
        p6_http("$base/$api", 'POST', json_encode(['course_id' => $cs301Id]), $ckExam, ['Content-Type: application/json'])['status'] === 403
    );
}

$getReady = p6_http("$base/api/generate_paper.php?course_id={$cs301Id}", 'GET', null, $ckExam);
$readyJson = json_decode($getReady['body'], true);
p6_check('GET api/generate_paper.php returns valid Exam Pool readiness JSON',
    $getReady['status'] === 200 && ($readyJson['ok'] ?? false) === true && ($readyJson['readiness']['mcq_count'] ?? 0) === 7
);

$badGen = p6_http(
    "$base/api/generate_paper.php",
    'POST',
    json_encode(['course_id' => $cs301Id, 'title' => 'Shortfall Test', 'exam_date' => '2026-12-20', 'part_a_count' => 99, 'part_b_count' => 2, 'total_marks' => 200]),
    $ckExam,
    ['Content-Type: application/json', "X-CSRF-Token: {$examCsrf}"]
);
p6_check('POST api/generate_paper.php returns 422 on blueprint pool shortfall', $badGen['status'] === 422);

$badWf = p6_http(
    "$base/api/exam_workflow.php",
    'POST',
    json_encode(['paper_id' => $subPaperId, 'action' => 'create_revision', 'reason' => '']),
    $ckExam,
    ['Content-Type: application/json', "X-CSRF-Token: {$examCsrf}"]
);
p6_check('POST api/exam_workflow.php returns 422 when creating revision without reason', $badWf['status'] === 422);

foreach ([$ckExam, $ckHod, $ckFac, $ckStu, $ckAdmin] as $ck) {
    @unlink($ck);
}

echo PHP_EOL . "Phase 6 Summary: {$passed} passed, {$failed} failed." . PHP_EOL;
exit($failed > 0 ? 1 : 0);
