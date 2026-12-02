<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/hod_service.php';
require_once __DIR__ . '/attainment_engine.php';

/**
 * OBE360 Phase 9 — Accreditation Evidence Management & Export Service.
 */

function accred_storage_dir(): string
{
    $dir = dirname(__DIR__) . '/uploads/evidence';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    return $dir;
}

function accred_registry_path(): string
{
    return accred_storage_dir() . '/evidence_registry.json';
}

/**
 * @return array<int, array<string, mixed>>
 */
function accred_read_registry(): array
{
    $path = accred_registry_path();
    if (!is_file($path)) {
        return [];
    }
    $raw = file_get_contents($path);
    $data = json_decode($raw ?: '[]', true);
    return is_array($data) ? $data : [];
}

/**
 * @param array<int, array<string, mixed>> $rows
 */
function accred_write_registry(array $rows): void
{
    $path = accred_registry_path();
    file_put_contents($path, json_encode(array_values($rows), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

/**
 * List accreditation evidence items enriched with live MySQL course/CO/PO/user labels.
 *
 * @param array<string, mixed> $filters
 * @return array<int, array<string, mixed>>
 */
function accred_list_evidence(array $filters = []): array
{
    $rows = accred_read_registry();
    if (empty($rows)) {
        return [];
    }

    $pdo = db();
    $courses = [];
    foreach ($pdo->query('SELECT id, course_code, course_name FROM courses')->fetchAll() as $c) {
        $courses[(int) $c['id']] = $c;
    }
    $cos = [];
    foreach ($pdo->query('SELECT id, co_code FROM course_outcomes')->fetchAll() as $co) {
        $cos[(int) $co['id']] = $co['co_code'];
    }
    $pos = [];
    foreach ($pdo->query('SELECT id, po_code FROM program_outcomes')->fetchAll() as $po) {
        $pos[(int) $po['id']] = $po['po_code'];
    }
    $users = [];
    foreach ($pdo->query('SELECT id, full_name FROM users')->fetchAll() as $u) {
        $users[(int) $u['id']] = $u['full_name'];
    }

    $catFilter    = trim((string) ($filters['category'] ?? 'all'));
    $statusFilter = trim((string) ($filters['status'] ?? 'all'));

    $out = [];
    foreach ($rows as $r) {
        if ($catFilter !== 'all' && $catFilter !== '' && ($r['category'] ?? '') !== $catFilter) {
            continue;
        }
        if ($statusFilter !== 'all' && $statusFilter !== '' && ($r['status'] ?? '') !== $statusFilter) {
            continue;
        }
        $cid = !empty($r['course_id']) ? (int) $r['course_id'] : null;
        $coid = !empty($r['co_id']) ? (int) $r['co_id'] : null;
        $poid = !empty($r['po_id']) ? (int) $r['po_id'] : null;
        $r['course_code']   = $cid && isset($courses[$cid]) ? $courses[$cid]['course_code'] : 'Institutional';
        $r['co_code']       = $coid && isset($cos[$coid]) ? $cos[$coid] : '-';
        $r['po_code']       = $poid && isset($pos[$poid]) ? $pos[$poid] : '-';
        $r['uploader_name'] = $users[(int) ($r['uploaded_by'] ?? 0)] ?? 'HOD';
        $r['reviewer_name'] = !empty($r['reviewed_by']) ? ($users[(int) $r['reviewed_by']] ?? 'HOD') : '-';
        $out[] = $r;
    }

    usort($out, fn($a, $b) => ($b['id'] ?? 0) <=> ($a['id'] ?? 0));
    return $out;
}

/**
 * Validate and store an uploaded accreditation evidence file + metadata.
 *
 * @param array<string, mixed> $input
 * @param array<string, mixed> $file
 */
function accred_create_evidence(array $input, array $file, int $actorId): int
{
    $title     = trim((string) ($input['title'] ?? ''));
    $category  = strtoupper(trim((string) ($input['category'] ?? 'NBA_CRITERION')));
    $criterion = strtoupper(trim((string) ($input['criterion'] ?? 'C3')));
    $courseId  = !empty($input['course_id']) ? (int) $input['course_id'] : null;
    $coId      = !empty($input['co_id']) ? (int) $input['co_id'] : null;
    $poId      = !empty($input['po_id']) ? (int) $input['po_id'] : null;
    $notes     = trim((string) ($input['notes'] ?? ''));

    $allowedCats = ['CO_ATTAINMENT', 'PO_ATTAINMENT', 'COURSE_FILE', 'EXAM_AUDIT', 'REMEDIAL_ACTION', 'INDIRECT_SURVEY', 'NBA_CRITERION'];
    if ($title === '' || mb_strlen($title) > 160) {
        throw new InvalidArgumentException('Evidence title is required (max 160 characters).');
    }
    if (!in_array($category, $allowedCats, true)) {
        throw new InvalidArgumentException('Invalid evidence category.');
    }
    if (!preg_match('/^C[1-9][0-9]?$/', $criterion)) {
        throw new InvalidArgumentException('NBA/NAAC criterion must match C1–C99.');
    }

    $pdo = db();
    if ($courseId !== null) {
        $chk = $pdo->prepare('SELECT id FROM courses WHERE id = ? AND deleted_at IS NULL LIMIT 1');
        $chk->execute([$courseId]);
        if (!$chk->fetch()) {
            throw new InvalidArgumentException('Selected course does not exist.');
        }
    }
    if ($coId !== null) {
        $chk = $pdo->prepare('SELECT id FROM course_outcomes WHERE id = ? AND deleted_at IS NULL LIMIT 1');
        $chk->execute([$coId]);
        if (!$chk->fetch()) {
            throw new InvalidArgumentException('Selected Course Outcome does not exist.');
        }
    }
    if ($poId !== null) {
        $chk = $pdo->prepare('SELECT id FROM program_outcomes WHERE id = ? LIMIT 1');
        $chk->execute([$poId]);
        if (!$chk->fetch()) {
            throw new InvalidArgumentException('Selected Program Outcome does not exist.');
        }
    }

    if (empty($file['tmp_name']) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('Please upload a valid evidence file (PDF, CSV, TXT, PNG, JPG; max 5 MB).');
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        throw new InvalidArgumentException('Evidence file size must be between 1 byte and 5 MB.');
    }

    $origName = basename((string) ($file['name'] ?? 'evidence.txt'));
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowedExts = ['pdf', 'csv', 'txt', 'png', 'jpg', 'jpeg'];
    if (!in_array($ext, $allowedExts, true)) {
        throw new InvalidArgumentException('Unsupported file type. Allowed: pdf, csv, txt, png, jpg, jpeg.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file((string) $file['tmp_name']);
    $allowedMimes = [
        'application/pdf', 'text/plain', 'text/csv', 'application/csv',
        'application/vnd.ms-excel', 'image/png', 'image/jpeg',
    ];
    if (!in_array($mime, $allowedMimes, true)) {
        throw new InvalidArgumentException("Disallowed file MIME type ({$mime}).");
    }

    $storedName = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $destPath = accred_storage_dir() . '/' . $storedName;
    if (!@move_uploaded_file((string) $file['tmp_name'], $destPath) && !@copy((string) $file['tmp_name'], $destPath)) {
        throw new RuntimeException('Failed to persist uploaded evidence file.');
    }

    $rows = accred_read_registry();
    $maxId = 0;
    foreach ($rows as $r) {
        $maxId = max($maxId, (int) ($r['id'] ?? 0));
    }
    $newId = $maxId + 1;

    $rows[] = [
        'id'            => $newId,
        'title'         => $title,
        'category'      => $category,
        'criterion'     => $criterion,
        'course_id'     => $courseId,
        'co_id'         => $coId,
        'po_id'         => $poId,
        'notes'         => $notes,
        'original_name' => $origName,
        'stored_name'   => $storedName,
        'mime_type'     => $mime,
        'file_size'     => $size,
        'status'        => 'submitted',
        'review_notes'  => null,
        'uploaded_by'   => $actorId,
        'reviewed_by'   => null,
        'created_at'    => date('Y-m-d H:i:s'),
        'reviewed_at'   => null,
    ];
    accred_write_registry($rows);

    audit_log('EVIDENCE_UPLOADED', 'accreditation_evidence', $newId, null, [
        'title' => $title, 'category' => $category, 'criterion' => $criterion, 'file' => $origName,
    ]);

    return $newId;
}

/**
 * Approve or reject an accreditation evidence record.
 */
function accred_review_evidence(int $evidenceId, string $decision, string $comments, int $hodUserId): void
{
    $decision = strtolower(trim($decision));
    $comments = trim($comments);
    if (!in_array($decision, ['approve', 'reject'], true)) {
        throw new InvalidArgumentException('Decision must be approve or reject.');
    }
    if ($decision === 'reject' && $comments === '') {
        throw new InvalidArgumentException('Mandatory reason is required when rejecting evidence.');
    }

    $rows = accred_read_registry();
    $found = false;
    $oldStatus = '';
    $newStatus = $decision === 'approve' ? 'approved' : 'rejected';

    foreach ($rows as &$r) {
        if ((int) ($r['id'] ?? 0) === $evidenceId) {
            $oldStatus = (string) ($r['status'] ?? 'submitted');
            $r['status']       = $newStatus;
            $r['review_notes'] = $comments !== '' ? $comments : 'Verified and approved for accreditation dossier.';
            $r['reviewed_by']  = $hodUserId;
            $r['reviewed_at']  = date('Y-m-d H:i:s');
            $found = true;
            break;
        }
    }
    unset($r);

    if (!$found) {
        throw new RuntimeException('Evidence record not found.');
    }

    accred_write_registry($rows);
    audit_log(
        $decision === 'approve' ? 'EVIDENCE_APPROVED' : 'EVIDENCE_REJECTED',
        'accreditation_evidence',
        $evidenceId,
        ['status' => $oldStatus],
        ['status' => $newStatus, 'review_notes' => $comments],
        ['status', 'review_notes']
    );
}

/**
 * Fetch file metadata for secure download.
 *
 * @return array<string, mixed>
 */
function accred_get_evidence_file(int $evidenceId): array
{
    foreach (accred_read_registry() as $r) {
        if ((int) ($r['id'] ?? 0) === $evidenceId) {
            $path = accred_storage_dir() . '/' . basename((string) $r['stored_name']);
            if (!is_file($path)) {
                throw new RuntimeException('Stored evidence file is missing on disk.');
            }
            $r['full_path'] = $path;
            return $r;
        }
    }
    throw new RuntimeException('Evidence record not found.');
}
