<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../includes/hod_service.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $user = api_bootstrap(['hod', 'exam_cell']);
    $paperId = (int) ($_GET['paper_id'] ?? 0);
    if ($paperId <= 0) {
        json_response(['ok' => false, 'error' => 'Valid paper_id is required.'], 422);
    }
    try {
        $detail = hod_get_exam_paper_detail($paperId);
        json_response(['ok' => true, 'data' => $detail]);
    } catch (Throwable $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 404);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Only HOD may execute HOD paper approvals / rejections / correction requests
    $user = api_bootstrap(['hod']);
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw ?: '{}', true);
    if (!is_array($body)) {
        $body = $_POST;
    }

    $paperId  = (int) ($body['paper_id'] ?? 0);
    $decision = (string) ($body['decision'] ?? '');
    $comments = (string) ($body['comments'] ?? '');

    if ($paperId <= 0) {
        json_response(['ok' => false, 'error' => 'Valid paper_id is required.'], 422);
    }

    try {
        $result = hod_review_exam_paper($paperId, $decision, $comments, (int) $user['id']);
        json_response([
            'ok'      => true,
            'result'  => $result,
            'message' => 'Paper review decision recorded successfully.',
        ]);
    } catch (InvalidArgumentException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log('[OBE360 Paper Workflow Error] ' . $e->getMessage());
        json_response(['ok' => false, 'error' => 'Failed to process review decision.'], 500);
    }
}

json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
