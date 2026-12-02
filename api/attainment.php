<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../includes/faculty_service.php';

$user = api_bootstrap(['faculty', 'hod']);
$courseId = (int) ($_GET['course_id'] ?? ($_POST['course_id'] ?? 0));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw ?: '{}', true);
    if (!is_array($body) || empty($body)) {
        $body = $_POST;
    }
    $courseId = (int) ($body['course_id'] ?? $courseId);
}

if ($courseId <= 0) {
    json_response(['ok' => false, 'error' => 'Valid course_id is required.'], 422);
}

require_course_access($courseId, true, $_SERVER['REQUEST_METHOD'] === 'POST');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $data = obe_compute_course_attainment($courseId, false, null);
        json_response(['ok' => true, 'attainment' => $data]);
    } catch (RuntimeException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 404);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($user['role'] !== 'faculty' && $user['role'] !== 'hod') {
        json_response(['ok' => false, 'error' => 'Forbidden.'], 403);
    }
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw ?: '{}', true);
    if (!is_array($body) || empty($body)) {
        $body = $_POST;
    }
    $action = (string) ($body['action'] ?? 'compute_snapshot');

    try {
        if ($action === 'compute_snapshot') {
            $data = obe_compute_course_attainment($courseId, true, (int) $user['id']);
            json_response([
                'ok'         => true,
                'message'    => 'Attainment snapshots recalculated and archived.',
                'attainment' => $data,
            ]);
        }
        if ($action === 'save_indirect' && $user['role'] === 'faculty') {
            faculty_save_indirect_attainment(
                $courseId,
                (int) ($body['co_id'] ?? 0),
                (int) ($body['survey_responses_count'] ?? 0),
                (float) ($body['indirect_attainment_pct'] ?? -1),
                (string) ($body['remarks'] ?? ''),
                (int) $user['id']
            );
            $data = obe_compute_course_attainment($courseId, true, (int) $user['id']);
            json_response([
                'ok'         => true,
                'message'    => 'Indirect attainment saved and snapshots updated.',
                'attainment' => $data,
            ]);
        }
        json_response(['ok' => false, 'error' => 'Unsupported action or permission denied.'], 422);
    } catch (InvalidArgumentException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (RuntimeException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 403);
    } catch (Throwable $e) {
        error_log('[OBE360 Attainment API] ' . $e->getMessage());
        json_response(['ok' => false, 'error' => 'Attainment computation failed.'], 500);
    }
}

json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
