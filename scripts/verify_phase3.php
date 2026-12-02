<?php
declare(strict_types=1);

/**
 * OBE360 Phase 3 Dashboard, Data-Scoping, Notification API & Asset Integrity Verification (CLI-only)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI execution only.');
}

$passed = 0;
$failed = 0;

function p3_check(string $name, bool $cond, string $detail = ''): void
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

function p3_http(string $url, string $method = 'GET', ?string $body = null, string $cookieFile = '', array $headers = []): array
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

function p3_login(string $base, string $username, string $password): array
{
    $cookieFile = tempnam(sys_get_temp_dir(), 'obe360_p3_');
    $lp = p3_http("$base/login.php", 'GET', null, $cookieFile);
    preg_match('/name="_csrf_token"\s+value="([a-f0-9]+)"/i', $lp['body'], $m);
    $csrf = $m[1] ?? '';
    p3_http("$base/login.php", 'POST', http_build_query([
        'identifier'  => $username,
        'password'    => $password,
        '_csrf_token' => $csrf,
    ]), $cookieFile);
    return $cookieFile ? [$cookieFile] : [''];
}

$base = 'http://localhost/obe360';

// 1. Unauthenticated notifications API -> 401
p3_check('Unauthenticated api/notifications.php returns 401', p3_http("$base/api/notifications.php")['status'] === 401);

// 2. Role Dashboard Checks + Content + No PHP Warnings + No External CDNs
$accounts = [
    'hod_cs' => [
        'pass' => 'Hod@2026!',
        'url'  => '/hod/dashboard.php',
        'mustContain' => ['Institutional OBE Dashboard', 'CS301', 'CS302', 'CS303', 'hodPoChart', 'hodCourseChart', 'hodLevelChart', 'chart.umd.min.js'],
        'mustNotContain' => [],
    ],
    'admin' => [
        'pass' => 'Admin@2026!',
        'url'  => '/admin/dashboard.php',
        'mustContain' => ['System Administration Dashboard', 'adminRoleChart', 'obe_settings', 'Recent System Audit Events'],
        'mustNotContain' => [],
    ],
    'exam_cell' => [
        'pass' => 'Exam@2026!',
        'url'  => '/exam_cell/dashboard.php',
        'mustContain' => ['Examination Cell Dashboard', 'EX-CS301-2026-CIA1-V1', 'EX-CS302-2026-CIA1-V1', 'examStatusChart', 'examPoolChart'],
        'mustNotContain' => [],
    ],
    'fac_sharma' => [
        'pass' => 'Faculty@2026!',
        'url'  => '/faculty/dashboard.php',
        'mustContain' => ['Faculty Academic Workspace', 'CS301', 'CS303', 'facultyCoChart', 'facultyBloomChart'],
        'mustNotContain' => ['CS302'],
    ],
    'fac_nair' => [
        'pass' => 'Faculty@2026!',
        'url'  => '/faculty/dashboard.php',
        'mustContain' => ['Faculty Academic Workspace', 'CS302', 'facultyCoChart'],
        'mustNotContain' => ['CS301', 'CS303'],
    ],
    'stu_101' => [
        'pass' => 'Student@2026!',
        'url'  => '/student/dashboard.php',
        'mustContain' => ['23CS101', 'studentCoChart', 'studentBloomChart', 'Evaluated'],
        'mustNotContain' => ['23CS102', '23CS103', '23CS104', '23CS105'],
    ],
    'stu_105' => [
        'pass' => 'Student@2026!',
        'url'  => '/student/dashboard.php',
        'mustContain' => ['23CS105', 'Absent'],
        'mustNotContain' => ['23CS101', '23CS102', '23CS103', '23CS104'],
    ],
];

foreach ($accounts as $uname => $cfg) {
    [$ck] = p3_login($base, $uname, $cfg['pass']);
    $resp = p3_http($base . $cfg['url'], 'GET', null, $ck);
    $html = $resp['body'];

    p3_check("{$uname} dashboard returns HTTP 200", $resp['status'] === 200);
    $hasPhpErr = (bool) preg_match('/\b(Fatal error|Warning|Notice|Parse error|Uncaught)\b.*on line \d+/i', $html);
    p3_check("{$uname} dashboard has zero PHP errors/warnings", !$hasPhpErr);

    $hasCdn = (bool) preg_match('/<(script|link)[^>]*(https?:)?\/\/(?!(localhost|127\.0\.0\.1))/i', $html);
    p3_check("{$uname} dashboard has zero external CDN references", !$hasCdn);

    $hasChartsJson = (bool) preg_match('/window\.OBE360_CHARTS\s*=\s*(\{.*\});/s', $html, $cm);
    p3_check("{$uname} dashboard includes valid OBE360_CHARTS JSON", $hasChartsJson && json_decode($cm[1], true) !== null);

    foreach ($cfg['mustContain'] as $needle) {
        p3_check("{$uname} renders '{$needle}'", str_contains($html, $needle));
    }
    foreach ($cfg['mustNotContain'] as $forbidden) {
        p3_check("{$uname} excludes unauthorized scope '{$forbidden}'", !str_contains($html, $forbidden));
    }

    // Notification API test for hod_cs
    if ($uname === 'hod_cs') {
        preg_match('/<meta name="csrf-token" content="([a-f0-9]+)">/i', $html, $tm);
        $csrf = $tm[1] ?? '';

        $nGet = p3_http("$base/api/notifications.php", 'GET', null, $ck);
        $nData = json_decode($nGet['body'], true);
        p3_check('GET api/notifications.php returns 200 & JSON', $nGet['status'] === 200 && ($nData['ok'] ?? false) === true);

        $nBadPost = p3_http("$base/api/notifications.php", 'POST', json_encode(['action' => 'mark_all_read']), $ck, ['Content-Type: application/json']);
        p3_check('POST api/notifications.php without CSRF returns 403', $nBadPost['status'] === 403);

        // Test mark_read with invalid notification_id -> 422 (non-destructive)
        $nVal = p3_http("$base/api/notifications.php", 'POST', json_encode(['action' => 'mark_read', 'notification_id' => 0]), $ck, ['Content-Type: application/json', "X-CSRF-Token: {$csrf}"]);
        p3_check('POST api/notifications.php with CSRF validates payload (422 on invalid ID)', $nVal['status'] === 422);
    }

    // Secure logout
    preg_match('/<meta name="csrf-token" content="([a-f0-9]+)">/i', $html, $tm2);
    $logoutCsrf = $tm2[1] ?? '';
    p3_http("$base/logout.php", 'POST', http_build_query(['_csrf_token' => $logoutCsrf]), $ck);
    @unlink($ck);
}

echo PHP_EOL . "Phase 3 Summary: {$passed} passed, {$failed} failed." . PHP_EOL;
exit($failed > 0 ? 1 : 0);
