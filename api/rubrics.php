<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../includes/faculty_service.php';

$user = api_bootstrap(['faculty']);
$fid  = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $assessmentId = (int) ($_GET['assessment_id'] ?? 0);
    $epqId        = !empty($_GET['epq_id']) ? (int) $_GET['epq_id'] : null;
    $studentId    = !empty($_GET['student_id']) ? (int) $_GET['student_id'] : null;

    if ($assessmentId <= 0) {
        json_response(['ok' => false, 'error' => 'Valid assessment_id is required.'], 422);
    }
    try {
        $ws = faculty_get_rubric_workspace($assessmentId, $fid, $epqId, $studentId);
        json_response(['ok' => true, 'workspace' => $ws]);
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

    $action       = (string) ($body['action'] ?? 'score');
    $assessmentId = (int) ($body['assessment_id'] ?? 0);
    $epqId        = (int) ($body['epq_id'] ?? 0);

    try {
        if ($action === 'save_criteria') {
            $criteria = is_array($body['criteria'] ?? null) ? $body['criteria'] : [];
            faculty_save_rubric_criteria($assessmentId, $epqId, $criteria, $fid);
            json_response(['ok' => true, 'message' => 'Rubric criteria saved.']);
        }
        if ($action === 'score') {
            $studentId = (int) ($body['student_id'] ?? 0);
            $total = faculty_save_rubric_scores(
                $assessmentId,
                $epqId,
                $studentId,
                is_array($body['scores'] ?? null) ? $body['scores'] : [],
                is_array($body['feedback'] ?? null) ? $body['feedback'] : [],
                $fid
            );
            json_response([
                'ok'          => true,
                'total_marks' => $total,
                'message'     => "Rubric scored ({$total} marks) and synced atomically to assessment marks.",
            ]);
        }
        json_response(['ok' => false, 'error' => 'Invalid rubric action.'], 422);
    } catch (InvalidArgumentException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (RuntimeException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 403);
    } catch (Throwable $e) {
        error_log('[OBE360 Rubrics API] ' . $e->getMessage());
        json_response(['ok' => false, 'error' => 'Failed to save rubric data.'], 500);
    }
}

json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
