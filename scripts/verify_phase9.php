<?php
/**
 * OBE360 — Phase 9 Verification Script
 * Tests Accreditation Evidence Management, Review Workflow, Secure Storage,
 * Attainment & CO-PO Export Reports, RBAC, CSRF, and Input Validation.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$root = dirname(__DIR__);
require_once $root . '/includes/auth.php';
require_once $root . '/includes/accreditation_service.php';

$pass = 0;
$fail = 0;

function check(string $label, bool $cond, string $detail = ''): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "[PASS] {$label}\n";
    } else {
        $fail++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

function http_req(string $url, string $method = 'GET', string $cookieFile = '', array $post = [], array $headers = []): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    if ($cookieFile !== '') {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $hdr = $raw !== false ? substr($raw, 0, $hSize) : '';
    $body = $raw !== false ? substr($raw, $hSize) : '';
    return ['code' => $code, 'headers' => $hdr, 'body' => $body];
}

function login_user(string $baseUrl, string $username, string $password): array {
    $cookieFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'obe360_p9_ck_' . $username . '.txt';
    @unlink($cookieFile);
    $r1 = http_req($baseUrl . '/login.php', 'GET', $cookieFile);
    preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $r1['body'], $tm);
    $csrf = $tm[1] ?? '';
    http_req($baseUrl . '/login.php', 'POST', $cookieFile, [
        '_csrf_token' => $csrf,
        'identifier' => $username,
        'password' => $password,
    ]);
    $dash = http_req($baseUrl . '/hod/accreditation_reports.php', 'GET', $cookieFile);
    if (preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $dash['body'], $tm2)) {
        $csrf = $tm2[1];
    } elseif (preg_match('/meta name="csrf-token" content="([^"]+)"/', $dash['body'], $tm3)) {
        $csrf = $tm3[1];
    }
    return ['cookieFile' => $cookieFile, 'csrf' => $csrf];
}

$baseUrl = 'http://localhost/obe360';
$pdo = db();

// Resolve user IDs
$hodId = (int)$pdo->query("SELECT id FROM users WHERE username = 'hod_cs'")->fetchColumn();
$courseId = (int)$pdo->query("SELECT id FROM courses WHERE course_code = 'CS301'")->fetchColumn();
$unassignedCourseId = (int)$pdo->query("SELECT id FROM courses WHERE course_code = 'CS302'")->fetchColumn();
check('Seeded HOD and courses resolved', $hodId > 0 && $courseId > 0 && $unassignedCourseId > 0);

// 1. Service-level tests
$tmpFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'obe360_p9_test_' . uniqid() . '.txt';
file_put_contents($tmpFile, "OBE360 Phase 9 verification evidence artifact.\n");

$createdId = 0;
try {
    $createdId = accred_create_evidence([
        'title' => 'Verify Phase 9 Evidence',
        'category' => 'NBA_CRITERION',
        'criterion' => 'C3',
        'academic_year' => '2025-26',
        'course_id' => $courseId,
        'co_id' => 0,
        'po_id' => 0,
        'description' => 'Automated CLI verification artifact',
    ], [
        'name' => 'verify_evidence.txt',
        'tmp_name' => $tmpFile,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($tmpFile),
    ], $hodId);
    check('accred_create_evidence() creates evidence record', $createdId > 0);
} catch (Throwable $e) {
    check('accred_create_evidence() creates evidence record', false, $e->getMessage());
}

// Validation: missing title
$missingTitleRejected = false;
try {
    accred_create_evidence(['title' => '', 'category' => 'Assessment', 'criterion' => 'NBA Criterion 3'], [
        'name' => 'a.txt', 'tmp_name' => $tmpFile, 'error' => UPLOAD_ERR_OK, 'size' => 10,
    ], $hodId);
} catch (Throwable $e) {
    $missingTitleRejected = true;
}
check('accred_create_evidence() rejects missing title', $missingTitleRejected);

// Validation: invalid extension
$badExtRejected = false;
try {
    accred_create_evidence(['title' => 'Bad Ext', 'category' => 'Assessment', 'criterion' => 'NBA Criterion 3'], [
        'name' => 'malware.exe', 'tmp_name' => $tmpFile, 'error' => UPLOAD_ERR_OK, 'size' => 10,
    ], $hodId);
} catch (Throwable $e) {
    $badExtRejected = true;
}
check('accred_create_evidence() rejects disallowed extension', $badExtRejected);

// Review workflow: reject without reason
$emptyReasonRejected = false;
if ($createdId > 0) {
    try {
        accred_review_evidence($createdId, 'reject', '', $hodId);
    } catch (Throwable $e) {
        $emptyReasonRejected = true;
    }
}
check('accred_review_evidence() rejects empty reason on reject', $emptyReasonRejected);

// Review workflow: approve
$approvedOk = false;
if ($createdId > 0) {
    try {
        accred_review_evidence($createdId, 'approve', 'Verified by CLI', $hodId);
        $list = accred_list_evidence();
        foreach ($list as $item) {
            if ((int)$item['id'] === $createdId && $item['status'] === 'approved') {
                $approvedOk = true;
                break;
            }
        }
    } catch (Throwable $e) {
        $approvedOk = false;
    }
}
check('accred_review_evidence() approves evidence', $approvedOk);

// File retrieval
$fileOk = false;
if ($createdId > 0) {
    try {
        $fInfo = accred_get_evidence_file($createdId);
        $fileOk = !empty($fInfo['full_path']) && is_file($fInfo['full_path']);
    } catch (Throwable $e) {
        $fileOk = false;
    }
}
check('accred_get_evidence_file() resolves stored file', $fileOk);

// Clean up temporary test evidence from registry & disk
if ($createdId > 0) {
    $regPath = $root . '/uploads/evidence/evidence_registry.json';
    if (is_file($regPath)) {
        $reg = json_decode((string)file_get_contents($regPath), true);
        if (is_array($reg)) {
            $kept = [];
            foreach ($reg as $row) {
                if ((int)($row['id'] ?? 0) === $createdId) {
                    $stored = $root . '/uploads/evidence/' . basename((string)($row['stored_name'] ?? ''));
                    if (is_file($stored)) {
                        @unlink($stored);
                    }
                    continue;
                }
                $kept[] = $row;
            }
            file_put_contents($regPath, json_encode($kept, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }
    }
}
@unlink($tmpFile);

// 2. HTTP & RBAC checks
$directHtaccess = http_req($baseUrl . '/uploads/evidence/evidence_registry.json');
check('Direct HTTP access to uploads/evidence/ blocked (403)', $directHtaccess['code'] === 403, 'got ' . $directHtaccess['code']);

$unauthApi = http_req($baseUrl . '/api/accreditation_evidence.php');
check('Unauthenticated api/accreditation_evidence.php returns 401', $unauthApi['code'] === 401, 'got ' . $unauthApi['code']);

$hodSession = login_user($baseUrl, 'hod_cs', 'Hod@2026!');
$facSession = login_user($baseUrl, 'fac_sharma', 'Faculty@2026!');
$stuSession = login_user($baseUrl, 'stu_101', 'Student@2026!');

$hodPortal = http_req($baseUrl . '/hod/accreditation_reports.php', 'GET', $hodSession['cookieFile']);
check('HOD accreditation_reports.php returns 200', $hodPortal['code'] === 200, 'got ' . $hodPortal['code']);

$hodCsv = http_req($baseUrl . '/hod/accreditation_reports.php?export=evidence_csv', 'GET', $hodSession['cookieFile']);
check('HOD evidence_csv export returns 200', $hodCsv['code'] === 200 && stripos($hodCsv['headers'], 'text/csv') !== false, 'got ' . $hodCsv['code']);

$facDeniedPortal = http_req($baseUrl . '/hod/accreditation_reports.php', 'GET', $facSession['cookieFile']);
check('Faculty denied hod/accreditation_reports.php (403)', $facDeniedPortal['code'] === 403, 'got ' . $facDeniedPortal['code']);

$stuDeniedPortal = http_req($baseUrl . '/hod/accreditation_reports.php', 'GET', $stuSession['cookieFile']);
check('Student denied hod/accreditation_reports.php (403)', $stuDeniedPortal['code'] === 403, 'got ' . $stuDeniedPortal['code']);

$facDeniedApi = http_req($baseUrl . '/api/accreditation_evidence.php', 'GET', $facSession['cookieFile']);
check('Faculty denied api/accreditation_evidence.php (403)', $facDeniedApi['code'] === 403, 'got ' . $facDeniedApi['code']);

$noCsrfApi = http_req($baseUrl . '/api/accreditation_evidence.php', 'POST', $hodSession['cookieFile'], ['action' => 'approve', 'id' => 1]);
check('API POST without CSRF returns 403', $noCsrfApi['code'] === 403, 'got ' . $noCsrfApi['code']);

$badPayloadApi = http_req($baseUrl . '/api/accreditation_evidence.php', 'POST', $hodSession['cookieFile'], [
    '_csrf_token' => $hodSession['csrf'],
    'action' => 'invalid_action',
    'id' => 0,
]);
check('API POST with invalid payload returns 422', $badPayloadApi['code'] === 422, 'got ' . $badPayloadApi['code']);

// Attainment & CO-PO Reports
$hodAttain = http_req($baseUrl . "/reports/attainment_report.php?course_id={$courseId}", 'GET', $hodSession['cookieFile']);
check('HOD attainment_report.php returns 200', $hodAttain['code'] === 200, 'got ' . $hodAttain['code']);

$hodAttainCsv = http_req($baseUrl . "/reports/attainment_report.php?course_id={$courseId}&export=csv", 'GET', $hodSession['cookieFile']);
check('HOD attainment_report.php CSV export returns 200', $hodAttainCsv['code'] === 200 && stripos($hodAttainCsv['headers'], 'text/csv') !== false, 'got ' . $hodAttainCsv['code']);

$facAttain = http_req($baseUrl . "/reports/attainment_report.php?course_id={$courseId}", 'GET', $facSession['cookieFile']);
check('Faculty assigned CS301 attainment_report.php returns 200', $facAttain['code'] === 200, 'got ' . $facAttain['code']);

$facAttainUnassigned = http_req($baseUrl . "/reports/attainment_report.php?course_id={$unassignedCourseId}", 'GET', $facSession['cookieFile']);
check('Faculty unassigned CS302 attainment_report.php returns 403', $facAttainUnassigned['code'] === 403, 'got ' . $facAttainUnassigned['code']);

$stuAttain = http_req($baseUrl . "/reports/attainment_report.php?course_id={$courseId}", 'GET', $stuSession['cookieFile']);
check('Student attainment_report.php returns 403', $stuAttain['code'] === 403, 'got ' . $stuAttain['code']);

$hodCoPo = http_req($baseUrl . "/reports/co_po_report.php?course_id={$courseId}", 'GET', $hodSession['cookieFile']);
check('HOD co_po_report.php returns 200', $hodCoPo['code'] === 200, 'got ' . $hodCoPo['code']);

$hodCoPoCsv = http_req($baseUrl . "/reports/co_po_report.php?course_id={$courseId}&export=csv", 'GET', $hodSession['cookieFile']);
check('HOD co_po_report.php CSV export returns 200', $hodCoPoCsv['code'] === 200 && stripos($hodCoPoCsv['headers'], 'text/csv') !== false, 'got ' . $hodCoPoCsv['code']);

$facCoPo = http_req($baseUrl . "/reports/co_po_report.php?course_id={$courseId}", 'GET', $facSession['cookieFile']);
check('Faculty assigned CS301 co_po_report.php returns 200', $facCoPo['code'] === 200, 'got ' . $facCoPo['code']);

$facCoPoUnassigned = http_req($baseUrl . "/reports/co_po_report.php?course_id={$unassignedCourseId}", 'GET', $facSession['cookieFile']);
check('Faculty unassigned CS302 co_po_report.php returns 403', $facCoPoUnassigned['code'] === 403, 'got ' . $facCoPoUnassigned['code']);

$stuCoPo = http_req($baseUrl . "/reports/co_po_report.php?course_id={$courseId}", 'GET', $stuSession['cookieFile']);
check('Student co_po_report.php returns 403', $stuCoPo['code'] === 403, 'got ' . $stuCoPo['code']);

@unlink($hodSession['cookieFile']);
@unlink($facSession['cookieFile']);
@unlink($stuSession['cookieFile']);

$total = $pass + $fail;
echo "\nSUMMARY: PASS={$pass} FAIL={$fail} TOTAL={$total}\n";
exit($fail > 0 ? 1 : 0);
