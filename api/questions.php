<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../includes/faculty_service.php';

$user = api_bootstrap(['faculty']);
$fid  = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $qid = (int) ($_GET['id'] ?? 0);
    if ($qid > 0) {
        $q = faculty_get_question($qid, $fid);
        if (!$q) {
            json_response(['ok' => false, 'error' => 'Question not found or access denied.'], 403);
        }
        json_response(['ok' => true, 'question' => $q]);
    }

    $filters = [
        'course_id'     => $_GET['course_id'] ?? null,
        'pool_type'     => $_GET['pool_type'] ?? null,
        'question_type' => $_GET['question_type'] ?? null,
        'bloom_level'   => $_GET['bloom_level'] ?? null,
        'difficulty'    => $_GET['difficulty'] ?? null,
        'q'             => $_GET['q'] ?? '',
        'active'        => $_GET['active'] ?? 'all',
    ];
    if (!empty($filters['course_id'])) {
        require_course_access((int) $filters['course_id'], true, false);
    }
    json_response(['ok' => true, 'questions' => faculty_list_questions($fid, $filters)]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw ?: '{}', true);
    if (!is_array($body) || empty($body)) {
        $body = $_POST;
    }

    $action = (string) ($body['action'] ?? 'toggle');
    try {
        if ($action === 'toggle') {
            $qid = (int) ($body['question_id'] ?? 0);
            if ($qid <= 0) {
                throw new InvalidArgumentException('Valid question_id is required.');
            }
            $state = faculty_toggle_question_status($qid, $fid);
            json_response([
                'ok'        => true,
                'is_active' => $state,
                'message'   => $state === 1 ? 'Question activated.' : 'Question deactivated.',
            ]);
        }
        if ($action === 'create') {
            $newId = faculty_create_question($body, $fid);
            json_response(['ok' => true, 'question_id' => $newId, 'message' => 'Question created successfully.']);
        }
        if ($action === 'update') {
            $qid = (int) ($body['question_id'] ?? 0);
            faculty_update_question($qid, $body, $fid);
            json_response(['ok' => true, 'message' => 'Question updated successfully.']);
        }
        json_response(['ok' => false, 'error' => 'Unsupported action.'], 422);
    } catch (InvalidArgumentException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (RuntimeException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 403);
    } catch (Throwable $e) {
        error_log('[OBE360 Questions API] ' . $e->getMessage());
        json_response(['ok' => false, 'error' => 'Question operation failed.'], 500);
    }
}

json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
