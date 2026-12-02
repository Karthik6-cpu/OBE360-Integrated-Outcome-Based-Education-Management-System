<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../includes/paper_generator.php';

$user = api_bootstrap(['exam_cell']);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $paperId = (int) ($_GET['paper_id'] ?? 0);
    $slotId  = (int) ($_GET['slot_id'] ?? 0);
    if ($paperId <= 0 || $slotId <= 0) {
        json_response(['ok' => false, 'error' => 'Valid paper_id and slot_id are required.'], 422);
    }
    try {
        $candidates = exam_list_swap_candidates($paperId, $slotId);
        json_response(['ok' => true, 'candidates' => $candidates]);
    } catch (InvalidArgumentException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (RuntimeException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 404);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw ?: '{}', true);
    if (!is_array($body) || empty($body)) {
        $body = $_POST;
    }

    $paperId       = (int) ($body['paper_id'] ?? 0);
    $slotId        = (int) ($body['slot_id'] ?? 0);
    $newQuestionId = (int) ($body['new_question_id'] ?? 0);

    if ($paperId <= 0 || $slotId <= 0 || $newQuestionId <= 0) {
        json_response(['ok' => false, 'error' => 'paper_id, slot_id, and new_question_id are required.'], 422);
    }

    try {
        $res = exam_swap_paper_question($paperId, $slotId, $newQuestionId, (int) $user['id']);
        json_response([
            'ok'      => true,
            'result'  => $res,
            'message' => "Swapped {$res['question_number']} cleanly with Exam Pool question #{$res['new_question_id']}.",
        ]);
    } catch (InvalidArgumentException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (RuntimeException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 404);
    } catch (Throwable $e) {
        error_log('[OBE360 Swap Question API] ' . $e->getMessage());
        json_response(['ok' => false, 'error' => 'Question swap failed.'], 500);
    }
}

json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
