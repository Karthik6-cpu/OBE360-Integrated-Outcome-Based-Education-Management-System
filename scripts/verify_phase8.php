<?php
declare(strict_types=1);

/**
 * OBE360 Phase 8 Coverage Heatmap, Gap Analysis & What-If Simulator Verification Suite (CLI-only)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI execution only.');
}

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/hod_analytics_service.php';

$passed = 0;
$failed = 0;

function p8_check(string $name, bool $cond, string $detail = ''): void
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

function p8_http(string $url, string $method = 'GET', ?string $body = null, string $cookieFile = '', array $headers = []): array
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

function p8_login(string $base, string $username, string $password): string
{
    $ck = tempnam(sys_get_temp_dir(), 'obe360_p8_');
    $lp = p8_http("$base/login.php", 'GET', null, $ck);
    preg_match('/name="_csrf_token"\s+value="([a-f0-9]+)"/i', $lp['body'], $m);
    $csrf = $m[1] ?? '';
    p8_http("$base/login.php", 'POST', http_build_query([
        'identifier'  => $username,
        'password'    => $password,
        '_csrf_token' => $csrf,
    ]), $ck);
    return (string) $ck;
}

function p8_extract_csrf(string $html): string
{
    preg_match('/<meta name="csrf-token" content="([a-f0-9]+)">/i', $html, $m);
    return $m[1] ?? '';
}

$pdo  = db();
$base = 'http://localhost/obe360';
$cs301Id = (int) $pdo->query("SELECT id FROM courses WHERE course_code = 'CS301'")->fetchColumn();
$cs301Co1 = (int) $pdo->query("SELECT id FROM course_outcomes WHERE course_id = {$cs301Id} AND co_code = 'CO1'")->fetchColumn();
$cs301Co3 = (int) $pdo->query("SELECT id FROM course_outcomes WHERE course_id = {$cs301Id} AND co_code = 'CO3'")->fetchColumn();

// ============================================================================
// PART A: Institutional Coverage Heatmap, Gap Analysis & Simulator Engine
// ============================================================================

$hm = hod_get_institutional_coverage_heatmap(null, 'all');
p8_check('Institutional coverage heatmap spans 3 courses and 12 POs',
    count($hm['filtered_courses']) === 3 && count($hm['pos']) === 12
);
p8_check('Heatmap identifies Strong POs and Unmapped POs accurately',
    in_array('PO1', $hm['strong_pos'], true) && in_array('PO6', $hm['unmapped_pos'], true)
);

$gaps = hod_get_academic_gap_analysis(null);
$foundWeakCo3 = false;
foreach ($gaps['weak_cos'] as $wc) {
    if ($wc['course_code'] === 'CS301' && $wc['co_code'] === 'CO3') {
        $foundWeakCo3 = true;
    }
}
p8_check('Academic gap analysis detects CS301 CO3 shortfall and PO gaps',
    $foundWeakCo3 && !empty($gaps['po_gaps']) && !empty($gaps['historical_trend'])
);

// Snapshot baseline DB counts/checksum before simulation
$snapBefore = (int) $pdo->query('SELECT COUNT(*) FROM attainment_snapshots')->fetchColumn();
$cfgBefore  = $pdo->query("SELECT direct_weight_pct, indirect_weight_pct, level_1_min_pct FROM courses WHERE id = {$cs301Id}")->fetch();
$indBefore  = (int) $pdo->query('SELECT COUNT(*) FROM indirect_attainment')->fetchColumn();
$matBefore  = (int) $pdo->query('SELECT SUM(correlation_level) FROM co_po_matrix')->fetchColumn();

$simRes = hod_run_whatif_simulation($cs301Id, [
    'direct_weight_pct'   => 70,
    'indirect_weight_pct' => 30,
    'level_1_min_pct'     => 50,
    'level_2_min_pct'     => 65,
    'level_3_min_pct'     => 80,
    'co_inputs'           => [
        $cs301Co1 => ['direct_pct' => '90', 'indirect_pct' => ''],    // empty indirect => 100% direct!
        $cs301Co3 => ['direct_pct' => '85', 'indirect_pct' => '75'],  // boosts CO3 upward
    ],
]);

$co1Sim = null;
$co3Sim = null;
foreach ($simRes['co_comparison'] as $cr) {
    if ((int) $cr['co_id'] === $cs301Co1) $co1Sim = $cr;
    if ((int) $cr['co_id'] === $cs301Co3) $co3Sim = $cr;
}
p8_check('Simulator preserves 100% Direct normalization when indirect override is empty',
    $co1Sim !== null && $co1Sim['sim_final_pct'] === 90.0 && $co1Sim['sim_eff_direct_weight_pct'] === 100.0
);
p8_check('Simulator blends hypothetical 70/30 weights and raises CO3 + PO projections cleanly',
    $co3Sim !== null && $co3Sim['sim_final_pct'] === 82.0 && $co3Sim['sim_level'] === 3 && $co3Sim['delta_pct'] > 0
);

// Verify strict non-destructiveness on DB tables
p8_check('Simulator leaves attainment_snapshots untouched',
    (int) $pdo->query('SELECT COUNT(*) FROM attainment_snapshots')->fetchColumn() === $snapBefore
);
p8_check('Simulator leaves courses weights untouched',
    $pdo->query("SELECT direct_weight_pct, indirect_weight_pct, level_1_min_pct FROM courses WHERE id = {$cs301Id}")->fetch() === $cfgBefore
);
p8_check('Simulator leaves indirect_attainment and co_po_matrix untouched',
    (int) $pdo->query('SELECT COUNT(*) FROM indirect_attainment')->fetchColumn() === $indBefore
    && (int) $pdo->query('SELECT SUM(correlation_level) FROM co_po_matrix')->fetchColumn() === $matBefore
);

// Simulator validation checks
$badWeight = false;
try {
    hod_run_whatif_simulation($cs301Id, ['direct_weight_pct' => 60, 'indirect_weight_pct' => 30]);
} catch (InvalidArgumentException $e) {
    $badWeight = true;
}
p8_check('Simulator rejects invalid weight sum != 100%', $badWeight);

$badCoPct = false;
try {
    hod_run_whatif_simulation($cs301Id, ['co_inputs' => [$cs301Co1 => ['direct_pct' => '150']]]);
} catch (InvalidArgumentException $e) {
    $badCoPct = true;
}
p8_check('Simulator rejects out-of-range CO % > 100', $badCoPct);

// ============================================================================
// PART B: Live HTTP Pages, Charts, RBAC, API & CSRF
// ============================================================================

$ckHod   = p8_login($base, 'hod_cs', 'Hod@2026!');
$ckAdmin = p8_login($base, 'admin', 'Admin@2026!');
$ckExam  = p8_login($base, 'exam_cell', 'Exam@2026!');
$ckFac   = p8_login($base, 'fac_sharma', 'Faculty@2026!');
$ckStu   = p8_login($base, 'stu_101', 'Student@2026!');

$hodP8Pages = [
    '/hod/coverage_heatmap.php',
    '/hod/gap_analysis.php',
    '/hod/attainment_simulator.php',
];

$hodCsrf = '';
foreach ($hodP8Pages as $path) {
    $res = p8_http($base . $path, 'GET', null, $ckHod);
    $noErr = !preg_match('/(Fatal error|<b>Warning<\/b>:|<b>Notice<\/b>:|PHP Warning:|Uncaught Error|Uncaught Exception)/i', $res['body']);
    $noCdn = !preg_match('#https?://(cdn\.|cdnjs\.|unpkg\.|fonts\.googleapis)#i', $res['body']);
    p8_check("hod_cs accesses {$path} -> 200 & zero PHP errors/CDNs", $res['status'] === 200 && $noErr && $noCdn);
    if ($hodCsrf === '') {
        $hodCsrf = p8_extract_csrf($res['body']);
    }
    if ($path === '/hod/gap_analysis.php') {
        p8_check('hod/gap_analysis.php renders gapPoChart & gapTrendChart',
            str_contains($res['body'], 'gapPoChart') && str_contains($res['body'], 'gapTrendChart')
        );
    }
    if ($path === '/hod/attainment_simulator.php') {
        p8_check('hod/attainment_simulator.php renders simPoChart',
            str_contains($res['body'], 'simPoChart')
        );
    }
}

// Non-HOD roles blocked (403)
foreach ([['admin', $ckAdmin], ['exam_cell', $ckExam], ['fac_sharma', $ckFac], ['stu_101', $ckStu]] as [$rName, $ck]) {
    foreach ($hodP8Pages as $p) {
        p8_check("{$rName} blocked (403) from {$p}", p8_http($base . $p, 'GET', null, $ck)['status'] === 403);
    }
    p8_check("{$rName} blocked (403) on api/simulator.php", p8_http("$base/api/simulator.php?course_id={$cs301Id}", 'GET', null, $ck)['status'] === 403);
}

// API auth, CSRF, 200 & 422
p8_check('Unauthenticated api/simulator.php -> 401', p8_http("$base/api/simulator.php")['status'] === 401);
p8_check('CSRF rejected (403) on api/simulator.php POST',
    p8_http("$base/api/simulator.php", 'POST', json_encode(['course_id' => $cs301Id]), $ckHod, ['Content-Type: application/json'])['status'] === 403
);

$okSimApi = p8_http(
    "$base/api/simulator.php",
    'POST',
    json_encode([
        'course_id'           => $cs301Id,
        'direct_weight_pct'   => 70,
        'indirect_weight_pct' => 30,
        'co_inputs'           => [$cs301Co3 => ['direct_pct' => '80', 'indirect_pct' => '80']],
    ]),
    $ckHod,
    ['Content-Type: application/json', "X-CSRF-Token: {$hodCsrf}"]
);
$okSimJson = json_decode($okSimApi['body'], true);
p8_check('POST api/simulator.php with valid CSRF returns non-destructive simulation JSON (200)',
    $okSimApi['status'] === 200 && ($okSimJson['ok'] ?? false) === true && ($okSimJson['non_destructive'] ?? false) === true
);

$badSimApi = p8_http(
    "$base/api/simulator.php",
    'POST',
    json_encode(['course_id' => $cs301Id, 'direct_weight_pct' => 50, 'indirect_weight_pct' => 10]),
    $ckHod,
    ['Content-Type: application/json', "X-CSRF-Token: {$hodCsrf}"]
);
p8_check('POST api/simulator.php rejects invalid weight sum with 422', $badSimApi['status'] === 422);

foreach ([$ckHod, $ckAdmin, $ckExam, $ckFac, $ckStu] as $ck) {
    @unlink($ck);
}

echo PHP_EOL . "Phase 8 Summary: {$passed} passed, {$failed} failed." . PHP_EOL;
exit($failed > 0 ? 1 : 0);
