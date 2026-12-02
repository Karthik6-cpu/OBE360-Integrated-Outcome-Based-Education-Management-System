<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../includes/student_service.php';

$user = api_bootstrap(['student']);
$sid  = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $attemptId = isset($_GET['attempt_id']) ? (int) $_GET['attempt_id'] : 0;
    $courseId  = isset($_GET['course_id']) ? (int) $_GET['course_id'] : 0;

    try {
        if ($attemptId > 0) {
            $detail = student_get_practice_attempt_detail($attemptId, $sid);
            json_response(['ok' => true, 'data' => $detail]);
        }
        if ($courseId > 0) {
            $meta = student_get_practice_pool_meta($sid, $courseId);
            json_response(['ok' => true, 'meta' => $meta]);
        }
        json_response(['ok' => false, 'error' => 'course_id or attempt_id is required.'], 422);
    } catch (RuntimeException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 403);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw ?: '{}', true);
    if (!is_array($body) || empty($body)) {
        $body = $_POST;
    }

    $action = (string) ($body['action'] ?? '');
    try {
        if ($action === 'start') {
            $started = student_start_practice_attempt($sid, $body);
            json_response(['ok' => true, 'attempt' => $started]);
        }
        if ($action === 'submit') {
            $attemptId = (int) ($body['attempt_id'] ?? 0);
            if ($attemptId <= 0) {
                throw new InvalidArgumentException('Valid attempt_id is required.');
            }
            $answers = is_array($body['answers'] ?? null) ? $body['answers'] : [];
            $res = student_submit_practice_attempt($attemptId, $sid, $answers);
            json_response([
                'ok'     => true,
                'result' => $res,
                'message'=> "Practice submitted! MCQ Score: {$res['mcq_correct']}/{$res['mcq_count']} ({$res['score_pct']}%).",
            ]);
        }
        json_response(['ok' => false, 'error' => 'Unsupported practice action.'], 422);
    } catch (InvalidArgumentException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (RuntimeException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 403);
    } catch (Throwable $e) {
        error_log('[OBE360 Practice API] ' . $e->getMessage());
        json_response(['ok' => false, 'error' => 'Practice request failed.'], 500);
    }
}

json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
