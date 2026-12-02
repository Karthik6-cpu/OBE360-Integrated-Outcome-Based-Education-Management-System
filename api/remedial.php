<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../includes/faculty_service.php';

$user = api_bootstrap(['faculty']);
$fid  = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $courseId = !empty($_GET['course_id']) ? (int) $_GET['course_id'] : null;
    if ($courseId !== null) {
        require_course_access($courseId, true, false);
    }
    json_response(['ok' => true, 'remedials' => faculty_list_remedials($fid, $courseId)]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw ?: '{}', true);
    if (!is_array($body) || empty($body)) {
        $body = $_POST;
    }

    $action = (string) ($body['action'] ?? 'update');
    try {
        if ($action === 'create') {
            $rid = faculty_create_remedial($body, $fid);
            json_response(['ok' => true, 'remedial_id' => $rid, 'message' => 'Remedial action assigned and student notified.']);
        }
        if ($action === 'update') {
            $rid = (int) ($body['remedial_id'] ?? 0);
            faculty_update_remedial($rid, $body, $fid);
            json_response(['ok' => true, 'message' => 'Remedial action updated.']);
        }
        json_response(['ok' => false, 'error' => 'Invalid remedial action.'], 422);
    } catch (InvalidArgumentException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (RuntimeException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 403);
    } catch (Throwable $e) {
        error_log('[OBE360 Remedial API] ' . $e->getMessage());
        json_response(['ok' => false, 'error' => 'Remedial update failed.'], 500);
    }
}

json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
