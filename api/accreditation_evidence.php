<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../includes/accreditation_service.php';

$user = api_bootstrap(['hod']);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = (string) ($_GET['action'] ?? 'list');
    if ($action === 'download') {
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            json_response(['ok' => false, 'error' => 'Valid evidence id is required.'], 422);
        }
        try {
            $ev = accred_get_evidence_file($id);
            header('Content-Type: ' . $ev['mime_type']);
            header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $ev['original_name']) . '"');
            header('Content-Length: ' . filesize($ev['full_path']));
            header('X-Content-Type-Options: nosniff');
            readfile($ev['full_path']);
            exit;
        } catch (RuntimeException $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 404);
        }
    }

    $list = accred_list_evidence([
        'category' => (string) ($_GET['category'] ?? 'all'),
        'status'   => (string) ($_GET['status'] ?? 'all'),
    ]);
    json_response(['ok' => true, 'evidence' => $list]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw ?: '{}', true);
    if (!is_array($body) || empty($body)) {
        $body = $_POST;
    }

    $id       = (int) ($body['evidence_id'] ?? 0);
    $decision = (string) ($body['decision'] ?? '');
    $comments = (string) ($body['comments'] ?? '');
    if ($id <= 0) {
        json_response(['ok' => false, 'error' => 'Valid evidence_id is required.'], 422);
    }

    try {
        accred_review_evidence($id, $decision, $comments, (int) $user['id']);
        json_response(['ok' => true, 'message' => 'Evidence review decision recorded.']);
    } catch (InvalidArgumentException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (RuntimeException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 404);
    }
}

json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
