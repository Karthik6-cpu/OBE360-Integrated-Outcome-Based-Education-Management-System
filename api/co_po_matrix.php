<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../includes/hod_service.php';

$user = api_bootstrap(['hod', 'faculty']);

$courseId = (int) ($_GET['course_id'] ?? ($_POST['course_id'] ?? 0));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw ?: '{}', true);
    if (!is_array($body)) {
        $body = $_POST;
    }
    $courseId = (int) ($body['course_id'] ?? $courseId);
}

if ($courseId <= 0) {
    json_response(['ok' => false, 'error' => 'Valid course_id is required.'], 422);
}

require_course_access($courseId, true, $_SERVER['REQUEST_METHOD'] === 'POST');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $data = hod_get_co_po_matrix_data($courseId);
    json_response(['ok' => true, 'data' => $data]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw ?: '{}', true);
    if (!is_array($body) || empty($body['entries']) || !is_array($body['entries'])) {
        json_response(['ok' => false, 'error' => 'Mapping entries array is required.'], 422);
    }

    try {
        $saved = hod_save_co_po_matrix($courseId, $body['entries'], (int) $user['id']);
        $updated = hod_get_co_po_matrix_data($courseId);
        json_response([
            'ok'      => true,
            'saved'   => $saved,
            'message' => "Saved {$saved} CO–PO mapping cells.",
            'summary' => [
                'mapped_cells' => $updated['mapped_cells'],
                'total_cells'  => $updated['total_cells'],
                'coverage_pct' => $updated['coverage_pct'],
                'po_coverage'  => $updated['po_coverage'],
                'unmapped_cos' => $updated['unmapped_cos'],
                'unmapped_pos' => $updated['unmapped_pos'],
            ],
        ]);
    } catch (InvalidArgumentException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log('[OBE360 Matrix API Error] ' . $e->getMessage());
        json_response(['ok' => false, 'error' => 'Failed to save CO–PO matrix.'], 500);
    }
}

json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
