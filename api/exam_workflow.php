<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../includes/paper_generator.php';

$user = api_bootstrap(['exam_cell']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$raw  = file_get_contents('php://input');
$body = json_decode($raw ?: '{}', true);
if (!is_array($body) || empty($body)) {
    $body = $_POST;
}

$paperId = (int) ($body['paper_id'] ?? 0);
$action  = (string) ($body['action'] ?? '');
$reason  = (string) ($body['reason'] ?? '');

if ($paperId <= 0 || $action === '') {
    json_response(['ok' => false, 'error' => 'paper_id and action are required.'], 422);
}

try {
    $res = exam_transition_paper($paperId, $action, $reason, (int) $user['id']);
    json_response([
        'ok'      => true,
        'result'  => $res,
        'message' => 'Paper status transitioned to ' . strtoupper((string) $res['status']) . '.',
    ]);
} catch (InvalidArgumentException $e) {
    json_response(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (RuntimeException $e) {
    json_response(['ok' => false, 'error' => $e->getMessage()], 404);
} catch (Throwable $e) {
    error_log('[OBE360 Exam Workflow API] ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Workflow transition failed.'], 500);
}
