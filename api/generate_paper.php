<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../includes/paper_generator.php';

$user = api_bootstrap(['exam_cell']);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $courseId = (int) ($_GET['course_id'] ?? 0);
    if ($courseId <= 0) {
        json_response(['ok' => false, 'error' => 'Valid course_id is required.'], 422);
    }
    json_response(['ok' => true, 'readiness' => exam_get_pool_readiness($courseId)]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw ?: '{}', true);
    if (!is_array($body) || empty($body)) {
        $body = $_POST;
    }

    try {
        $paperId = exam_create_generated_paper($body, (int) $user['id']);
        json_response([
            'ok'       => true,
            'paper_id' => $paperId,
            'message'  => 'Balanced draft paper generated from Exam Pool.',
        ]);
    } catch (InvalidArgumentException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log('[OBE360 Generate Paper API] ' . $e->getMessage());
        json_response(['ok' => false, 'error' => 'Failed to generate examination paper.'], 500);
    }
}

json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
