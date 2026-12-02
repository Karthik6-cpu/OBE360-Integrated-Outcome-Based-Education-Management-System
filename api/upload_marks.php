<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../includes/faculty_service.php';

$user = api_bootstrap(['faculty']);
$fid  = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $assessmentId = (int) ($_GET['assessment_id'] ?? 0);
    if ($assessmentId <= 0) {
        json_response(['ok' => false, 'error' => 'Valid assessment_id is required.'], 422);
    }
    try {
        $ws = faculty_get_assessment_workspace($assessmentId, $fid);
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

    $assessmentId = (int) ($body['assessment_id'] ?? 0);
    if ($assessmentId <= 0) {
        json_response(['ok' => false, 'error' => 'Valid assessment_id is required.'], 422);
    }

    try {
        $res = faculty_save_statuses_and_marks(
            $assessmentId,
            is_array($body['statuses'] ?? null) ? $body['statuses'] : [],
            is_array($body['reasons'] ?? null) ? $body['reasons'] : [],
            is_array($body['marks'] ?? null) ? $body['marks'] : [],
            $fid
        );
        json_response([
            'ok'      => true,
            'message' => "Saved statuses for {$res['statuses_updated']} student(s) and {$res['marks_saved']} evaluated mark(s).",
            'result'  => $res,
        ]);
    } catch (InvalidArgumentException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (RuntimeException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 403);
    } catch (Throwable $e) {
        error_log('[OBE360 Marks API] ' . $e->getMessage());
        json_response(['ok' => false, 'error' => 'Failed to save marks.'], 500);
    }
}

json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
