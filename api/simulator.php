<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../includes/hod_analytics_service.php';

$user = api_bootstrap(['hod']);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $courseId = (int) ($_GET['course_id'] ?? 0);
    if ($courseId <= 0) {
        json_response(['ok' => false, 'error' => 'Valid course_id is required.'], 422);
    }
    try {
        $sim = hod_run_whatif_simulation($courseId, []);
        json_response(['ok' => true, 'simulation' => $sim]);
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

    $courseId = (int) ($body['course_id'] ?? 0);
    if ($courseId <= 0) {
        json_response(['ok' => false, 'error' => 'Valid course_id is required.'], 422);
    }

    try {
        $sim = hod_run_whatif_simulation($courseId, $body);
        json_response([
            'ok'         => true,
            'non_destructive' => true,
            'message'    => 'What-If simulation completed (non-destructive preview only; live records unchanged).',
            'simulation' => $sim,
        ]);
    } catch (InvalidArgumentException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (RuntimeException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 404);
    } catch (Throwable $e) {
        error_log('[OBE360 Simulator API] ' . $e->getMessage());
        json_response(['ok' => false, 'error' => 'Simulation calculation failed.'], 500);
    }
}

json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
