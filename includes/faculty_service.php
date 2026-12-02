<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/hod_service.php';
require_once __DIR__ . '/attainment_engine.php';

// ============================================================================
// A. COURSE OWNERSHIP & SCOPED QUERIES
// ============================================================================

/**
 * List active courses assigned to a faculty member.
 *
 * @return array<int, array<string, mixed>>
 */
function faculty_list_assigned_courses(int $facultyId): array
{
    $stmt = db()->prepare(
        "SELECT c.*,
                (SELECT COUNT(*) FROM student_courses sc WHERE sc.course_id = c.id AND sc.status = 'enrolled') AS student_count,
                (SELECT COUNT(*) FROM course_outcomes co WHERE co.course_id = c.id AND co.is_active = 1 AND co.deleted_at IS NULL) AS co_count,
                (SELECT COUNT(*) FROM question_bank q WHERE q.course_id = c.id AND q.pool_type = 'exam' AND q.is_active = 1 AND q.deleted_at IS NULL) AS exam_q_count,
                (SELECT COUNT(*) FROM question_bank q WHERE q.course_id = c.id AND q.pool_type = 'practice' AND q.is_active = 1 AND q.deleted_at IS NULL) AS practice_q_count
         FROM courses c
         WHERE c.faculty_id = ? AND c.is_active = 1 AND c.deleted_at IS NULL
         ORDER BY c.course_code ASC"
    );
    $stmt->execute([$facultyId]);
    return $stmt->fetchAll();
}

/**
 * Assert and return a course assigned strictly to the given faculty user.
 *
 * @return array<string, mixed>
 */
function faculty_assert_owned_course(int $courseId, int $facultyId): array
{
    $stmt = db()->prepare('SELECT * FROM courses WHERE id = ? AND faculty_id = ? AND is_active = 1 AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$courseId, $facultyId]);
    $course = $stmt->fetch();
    if (!$course) {
        throw new RuntimeException('Access denied or course not assigned to you.');
    }
    return $course;
}

// ============================================================================
// B. DUAL-POOL QUESTION BANK CRUD & CSV IMPORT
// ============================================================================

/**
 * List questions across faculty-owned courses with filtering.
 *
 * @param array<string, mixed> $filters
 * @return array<int, array<string, mixed>>
 */
function faculty_list_questions(int $facultyId, array $filters = []): array
{
    $pdo = db();
    $where = ['c.faculty_id = ?', 'c.deleted_at IS NULL', 'q.deleted_at IS NULL'];
    $params = [$facultyId];

    if (!empty($filters['course_id'])) {
        $where[] = 'q.course_id = ?';
        $params[] = (int) $filters['course_id'];
    }
    if (!empty($filters['pool_type']) && in_array($filters['pool_type'], ['exam', 'practice'], true)) {
        $where[] = 'q.pool_type = ?';
        $params[] = (string) $filters['pool_type'];
    }
    if (!empty($filters['question_type']) && in_array($filters['question_type'], ['mcq', 'descriptive'], true)) {
        $where[] = 'q.question_type = ?';
        $params[] = (string) $filters['question_type'];
    }
    if (!empty($filters['unit_id'])) {
        $where[] = 'q.unit_id = ?';
        $params[] = (int) $filters['unit_id'];
    }
    if (!empty($filters['co_id'])) {
        $where[] = 'q.primary_co_id = ?';
        $params[] = (int) $filters['co_id'];
    }
    if (!empty($filters['bloom_level']) && in_array($filters['bloom_level'], ['L1', 'L2', 'L3', 'L4', 'L5', 'L6'], true)) {
        $where[] = 'q.bloom_level = ?';
        $params[] = (string) $filters['bloom_level'];
    }
    if (!empty($filters['difficulty']) && in_array($filters['difficulty'], ['easy', 'medium', 'hard'], true)) {
        $where[] = 'q.difficulty = ?';
        $params[] = (string) $filters['difficulty'];
    }
    if (isset($filters['active']) && $filters['active'] !== 'all') {
        $where[] = 'q.is_active = ?';
        $params[] = (int) $filters['active'];
    }
    $qSearch = trim((string) ($filters['q'] ?? ''));
    if ($qSearch !== '') {
        $where[] = '(q.question_text LIKE ? OR co.co_code LIKE ?)';
        $like = '%' . $qSearch . '%';
        $params[] = $like;
        $params[] = $like;
    }

    $sql = 'SELECT q.*, c.course_code, c.course_name, cu.unit_number, cu.unit_title, co.co_code,
                   (SELECT COUNT(*) FROM exam_paper_questions epq WHERE epq.question_id = q.id) AS exam_usage_count
            FROM question_bank q
            INNER JOIN courses c ON c.id = q.course_id
            INNER JOIN course_units cu ON cu.id = q.unit_id
            INNER JOIN course_outcomes co ON co.id = q.primary_co_id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY c.course_code ASC, q.pool_type ASC, cu.unit_number ASC, q.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Fetch a single question strictly owned by the faculty's course.
 *
 * @return array<string, mixed>|null
 */
function faculty_get_question(int $questionId, int $facultyId): ?array
{
    $stmt = db()->prepare(
        'SELECT q.*, c.course_code
         FROM question_bank q
         INNER JOIN courses c ON c.id = q.course_id
         WHERE q.id = ? AND c.faculty_id = ? AND q.deleted_at IS NULL AND c.deleted_at IS NULL
         LIMIT 1'
    );
    $stmt->execute([$questionId, $facultyId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Validate normalized question payload against course units and COs.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>
 */
function faculty_validate_question_payload(int $courseId, array $input): array
{
    $unitId   = (int) ($input['unit_id'] ?? 0);
    $coId     = (int) ($input['primary_co_id'] ?? 0);
    $qType    = strtolower(trim((string) ($input['question_type'] ?? 'mcq')));
    $pool     = strtolower(trim((string) ($input['pool_type'] ?? 'practice')));
    $bloom    = strtoupper(trim((string) ($input['bloom_level'] ?? 'L2')));
    $diff     = strtolower(trim((string) ($input['difficulty'] ?? 'medium')));
    $marks    = (float) ($input['marks'] ?? 0);
    $text     = trim((string) ($input['question_text'] ?? ''));

    if (!in_array($qType, ['mcq', 'descriptive'], true)) {
        throw new InvalidArgumentException('Question type must be mcq or descriptive.');
    }
    if (!in_array($pool, ['exam', 'practice'], true)) {
        throw new InvalidArgumentException('Pool type must be exam or practice.');
    }
    if (!in_array($bloom, ['L1', 'L2', 'L3', 'L4', 'L5', 'L6'], true)) {
        throw new InvalidArgumentException('Bloom level must be L1 through L6.');
    }
    if (!in_array($diff, ['easy', 'medium', 'hard'], true)) {
        throw new InvalidArgumentException('Difficulty must be easy, medium, or hard.');
    }
    if ($marks <= 0 || $marks > 100) {
        throw new InvalidArgumentException('Marks must be greater than 0 and at most 100.');
    }
    if (mb_strlen($text) < 10) {
        throw new InvalidArgumentException('Question text must be at least 10 characters long.');
    }

    $pdo = db();
    $uChk = $pdo->prepare('SELECT id FROM course_units WHERE id = ? AND course_id = ? LIMIT 1');
    $uChk->execute([$unitId, $courseId]);
    if (!$uChk->fetch()) {
        throw new InvalidArgumentException('Selected unit does not belong to this course.');
    }

    $coChk = $pdo->prepare('SELECT id FROM course_outcomes WHERE id = ? AND course_id = ? AND deleted_at IS NULL LIMIT 1');
    $coChk->execute([$coId, $courseId]);
    if (!$coChk->fetch()) {
        throw new InvalidArgumentException('Selected primary CO does not belong to this course.');
    }

    $optA = trim((string) ($input['option_a'] ?? ''));
    $optB = trim((string) ($input['option_b'] ?? ''));
    $optC = trim((string) ($input['option_c'] ?? ''));
    $optD = trim((string) ($input['option_d'] ?? ''));
    $corr = strtoupper(trim((string) ($input['correct_option'] ?? '')));
    $expl = trim((string) ($input['explanation'] ?? ''));
    $hints = trim((string) ($input['descriptive_hints'] ?? ''));
    $ansKey = trim((string) ($input['answer_key'] ?? ''));

    if ($qType === 'mcq') {
        if ($optA === '' || $optB === '' || $optC === '' || $optD === '') {
            throw new InvalidArgumentException('All four MCQ options (A, B, C, D) are required.');
        }
        if (!in_array($corr, ['A', 'B', 'C', 'D'], true)) {
            throw new InvalidArgumentException('Correct MCQ option must be A, B, C, or D.');
        }
    } else {
        $optA = $optB = $optC = $optD = $corr = null;
    }

    return [
        'unit_id'           => $unitId,
        'primary_co_id'     => $coId,
        'question_type'     => $qType,
        'pool_type'         => $pool,
        'bloom_level'       => $bloom,
        'difficulty'        => $diff,
        'marks'             => round($marks, 2),
        'question_text'     => $text,
        'option_a'          => $qType === 'mcq' ? $optA : null,
        'option_b'          => $qType === 'mcq' ? $optB : null,
        'option_c'          => $qType === 'mcq' ? $optC : null,
        'option_d'          => $qType === 'mcq' ? $optD : null,
        'correct_option'    => $qType === 'mcq' ? $corr : null,
        'explanation'       => $expl !== '' ? $expl : null,
        'descriptive_hints' => $hints !== '' ? $hints : null,
        'answer_key'        => $ansKey !== '' ? $ansKey : null,
        'content_hash'      => normalize_text_hash($text),
        'is_active'         => isset($input['is_active']) ? (int) (bool) $input['is_active'] : 1,
    ];
}

/**
 * Create a new question with duplicate hash prevention and primary CO mapping.
 *
 * @param array<string, mixed> $input
 */
function faculty_create_question(array $input, int $facultyId): int
{
    $courseId = (int) ($input['course_id'] ?? 0);
    faculty_assert_owned_course($courseId, $facultyId);
    $v = faculty_validate_question_payload($courseId, $input);

    $pdo = db();
    $dup = $pdo->prepare('SELECT id FROM question_bank WHERE course_id = ? AND content_hash = ? AND deleted_at IS NULL LIMIT 1');
    $dup->execute([$courseId, $v['content_hash']]);
    if ($dup->fetch()) {
        throw new InvalidArgumentException('A duplicate question with matching normalized text already exists in this course.');
    }

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO question_bank
                (course_id, unit_id, primary_co_id, question_type, pool_type, bloom_level, difficulty, marks,
                 question_text, option_a, option_b, option_c, option_d, correct_option,
                 explanation, descriptive_hints, answer_key, content_hash, created_by, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $courseId, $v['unit_id'], $v['primary_co_id'], $v['question_type'], $v['pool_type'],
            $v['bloom_level'], $v['difficulty'], $v['marks'], $v['question_text'],
            $v['option_a'], $v['option_b'], $v['option_c'], $v['option_d'], $v['correct_option'],
            $v['explanation'], $v['descriptive_hints'], $v['answer_key'],
            $v['content_hash'], $facultyId, $v['is_active'],
        ]);
        $qid = (int) $pdo->lastInsertId();

        $pdo->prepare('INSERT INTO question_co_mapping (question_id, co_id, weight_pct) VALUES (?, ?, 100.00)')
            ->execute([$qid, $v['primary_co_id']]);

        audit_log('QUESTION_CREATED', 'question_bank', $qid, null, [
            'course_id'     => $courseId,
            'pool_type'     => $v['pool_type'],
            'question_type' => $v['question_type'],
            'primary_co_id' => $v['primary_co_id'],
            'marks'         => $v['marks'],
        ]);

        if ($ownTx) {
            $pdo->commit();
        }
        return $qid;
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Update an existing question strictly owned by the faculty member.
 *
 * @param array<string, mixed> $input
 */
function faculty_update_question(int $questionId, array $input, int $facultyId): void
{
    $existing = faculty_get_question($questionId, $facultyId);
    if (!$existing) {
        throw new RuntimeException('Question not found or access denied.');
    }
    $courseId = (int) $existing['course_id'];
    $v = faculty_validate_question_payload($courseId, $input);

    $pdo = db();
    $dup = $pdo->prepare('SELECT id FROM question_bank WHERE course_id = ? AND content_hash = ? AND id <> ? AND deleted_at IS NULL LIMIT 1');
    $dup->execute([$courseId, $v['content_hash'], $questionId]);
    if ($dup->fetch()) {
        throw new InvalidArgumentException('Another question in this course already uses the same text.');
    }

    $after = [
        'unit_id'       => $v['unit_id'],
        'primary_co_id' => $v['primary_co_id'],
        'question_type' => $v['question_type'],
        'pool_type'     => $v['pool_type'],
        'bloom_level'   => $v['bloom_level'],
        'difficulty'    => $v['difficulty'],
        'marks'         => $v['marks'],
        'is_active'     => $v['is_active'],
    ];
    $diff = compute_audit_diff($existing, $after);

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $pdo->prepare(
            'UPDATE question_bank
             SET unit_id = ?, primary_co_id = ?, question_type = ?, pool_type = ?, bloom_level = ?, difficulty = ?, marks = ?,
                 question_text = ?, option_a = ?, option_b = ?, option_c = ?, option_d = ?, correct_option = ?,
                 explanation = ?, descriptive_hints = ?, answer_key = ?, content_hash = ?, is_active = ?
             WHERE id = ?'
        )->execute([
            $v['unit_id'], $v['primary_co_id'], $v['question_type'], $v['pool_type'],
            $v['bloom_level'], $v['difficulty'], $v['marks'], $v['question_text'],
            $v['option_a'], $v['option_b'], $v['option_c'], $v['option_d'], $v['correct_option'],
            $v['explanation'], $v['descriptive_hints'], $v['answer_key'],
            $v['content_hash'], $v['is_active'], $questionId,
        ]);

        // Keep primary mapping synchronized cleanly
        $pdo->prepare('DELETE FROM question_co_mapping WHERE question_id = ?')->execute([$questionId]);
        $pdo->prepare('INSERT INTO question_co_mapping (question_id, co_id, weight_pct) VALUES (?, ?, 100.00)')
            ->execute([$questionId, $v['primary_co_id']]);

        if (!empty($diff['changed'])) {
            audit_log('QUESTION_UPDATED', 'question_bank', $questionId, $diff['old'], $diff['new'], $diff['changed']);
        }

        if ($ownTx) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Toggle question active state.
 */
function faculty_toggle_question_status(int $questionId, int $facultyId): int
{
    $q = faculty_get_question($questionId, $facultyId);
    if (!$q) {
        throw new RuntimeException('Question not found or access denied.');
    }
    $newState = ((int) $q['is_active'] === 1) ? 0 : 1;
    db()->prepare('UPDATE question_bank SET is_active = ? WHERE id = ?')->execute([$newState, $questionId]);
    audit_log('QUESTION_STATUS_CHANGED', 'question_bank', $questionId, ['is_active' => (int) $q['is_active']], ['is_active' => $newState], ['is_active']);
    return $newState;
}

/**
 * Transactional CSV question bank import using fgetcsv().
 *
 * Expected columns:
 * unit_number,co_code,question_type,pool_type,bloom_level,difficulty,marks,question_text,option_a,option_b,option_c,option_d,correct_option,explanation,descriptive_hints,answer_key
 *
 * @return array{inserted: int}
 */
function faculty_import_questions_csv(int $courseId, string $csvPath, int $facultyId): array
{
    faculty_assert_owned_course($courseId, $facultyId);
    if (!is_file($csvPath) || !is_readable($csvPath)) {
        throw new InvalidArgumentException('Uploaded CSV file could not be read.');
    }

    $handle = fopen($csvPath, 'rb');
    if ($handle === false) {
        throw new InvalidArgumentException('Unable to open uploaded CSV file.');
    }

    $pdo = db();
    // Lookup maps for unit_number -> unit_id and co_code -> co_id
    $uStmt = $pdo->prepare('SELECT id, unit_number FROM course_units WHERE course_id = ?');
    $uStmt->execute([$courseId]);
    $unitMap = [];
    foreach ($uStmt->fetchAll() as $u) {
        $unitMap[(int) $u['unit_number']] = (int) $u['id'];
    }

    $coStmt = $pdo->prepare('SELECT id, UPPER(co_code) AS co_code FROM course_outcomes WHERE course_id = ? AND deleted_at IS NULL');
    $coStmt->execute([$courseId]);
    $coMap = [];
    foreach ($coStmt->fetchAll() as $co) {
        $coMap[(string) $co['co_code']] = (int) $co['id'];
    }

    $header = fgetcsv($handle);
    if ($header === false || count($header) < 8) {
        fclose($handle);
        throw new InvalidArgumentException('CSV header row is missing or malformed.');
    }
    // Strip UTF-8 BOM if present on first header cell
    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
    $cols = array_map(fn($h) => strtolower(trim((string) $h)), $header);

    $required = ['unit_number', 'co_code', 'question_type', 'pool_type', 'bloom_level', 'difficulty', 'marks', 'question_text'];
    foreach ($required as $req) {
        if (!in_array($req, $cols, true)) {
            fclose($handle);
            throw new InvalidArgumentException("Missing required CSV column: '{$req}'.");
        }
    }

    $rows = [];
    $seenHashes = [];
    $rowNum = 1;
    $errors = [];

    while (($rawRow = fgetcsv($handle)) !== false) {
        $rowNum++;
        if (count($rawRow) === 1 && trim((string) $rawRow[0]) === '') {
            continue;
        }
        $assoc = [];
        foreach ($cols as $idx => $colName) {
            $assoc[$colName] = isset($rawRow[$idx]) ? trim((string) $rawRow[$idx]) : '';
        }

        $unitNum = (int) ($assoc['unit_number'] ?? 0);
        $coCode  = strtoupper((string) ($assoc['co_code'] ?? ''));

        if (!isset($unitMap[$unitNum])) {
            $errors[] = "Row {$rowNum}: Unit '{$unitNum}' does not exist in course.";
            continue;
        }
        if (!isset($coMap[$coCode])) {
            $errors[] = "Row {$rowNum}: Course Outcome '{$coCode}' does not exist in course.";
            continue;
        }

        $assoc['unit_id'] = $unitMap[$unitNum];
        $assoc['primary_co_id'] = $coMap[$coCode];

        try {
            $validated = faculty_validate_question_payload($courseId, $assoc);
            if (isset($seenHashes[$validated['content_hash']])) {
                $errors[] = "Row {$rowNum}: Duplicate question text within CSV.";
                continue;
            }
            $seenHashes[$validated['content_hash']] = true;
            $rows[] = ['row' => $rowNum, 'payload' => $assoc];
        } catch (InvalidArgumentException $e) {
            $errors[] = "Row {$rowNum}: " . $e->getMessage();
        }
    }
    fclose($handle);

    if (empty($rows) && empty($errors)) {
        throw new InvalidArgumentException('CSV file contains zero data rows.');
    }
    if (!empty($errors)) {
        throw new InvalidArgumentException(implode(' | ', array_slice($errors, 0, 5)));
    }

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $inserted = 0;
        foreach ($rows as $item) {
            $item['payload']['course_id'] = $courseId;
            faculty_create_question($item['payload'], $facultyId);
            $inserted++;
        }
        audit_log('QUESTION_CSV_IMPORTED', 'courses', $courseId, null, ['inserted_count' => $inserted]);
        if ($ownTx) {
            $pdo->commit();
        }
        return ['inserted' => $inserted];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// ============================================================================
// C. ASSESSMENTS, ATTENDANCE STATUSES, MANUAL & CSV MARKS UPLOAD
// ============================================================================

/**
 * List assessment types (direct & indirect).
 *
 * @return array<int, array<string, mixed>>
 */
function faculty_list_assessment_types(): array
{
    return db()->query("SELECT * FROM assessment_types WHERE category = 'direct' ORDER BY id ASC")->fetchAll();
}

/**
 * List published exam papers available for linking to a course assessment.
 *
 * @return array<int, array<string, mixed>>
 */
function faculty_list_published_papers_for_course(int $courseId): array
{
    $stmt = db()->prepare(
        "SELECT id, paper_code, title, total_marks, exam_date, version_number
         FROM exam_papers
         WHERE course_id = ? AND status IN ('approved', 'locked', 'published')
         ORDER BY id DESC"
    );
    $stmt->execute([$courseId]);
    return $stmt->fetchAll();
}

/**
 * List assessments scoped to courses owned by the faculty member.
 *
 * @return array<int, array<string, mixed>>
 */
function faculty_list_assessments(int $facultyId, ?int $courseId = null): array
{
    $where = ['c.faculty_id = ?', 'a.deleted_at IS NULL', 'c.deleted_at IS NULL'];
    $params = [$facultyId];
    if ($courseId !== null && $courseId > 0) {
        $where[] = 'a.course_id = ?';
        $params[] = $courseId;
    }

    $stmt = db()->prepare(
        "SELECT a.*, c.course_code, c.course_name, atype.code AS type_code, atype.name AS type_name,
                ep.paper_code,
                (SELECT COUNT(*) FROM assessment_student_statuses s WHERE s.assessment_id = a.id AND s.attendance_status = 'present') AS present_cnt,
                (SELECT COUNT(*) FROM assessment_student_statuses s WHERE s.assessment_id = a.id AND s.attendance_status = 'absent') AS absent_cnt,
                (SELECT COUNT(*) FROM assessment_student_statuses s WHERE s.assessment_id = a.id AND s.attendance_status = 'exempted') AS exempted_cnt,
                (SELECT COUNT(*) FROM assessment_student_statuses s WHERE s.assessment_id = a.id AND s.attendance_status = 'unevaluated') AS unevaluated_cnt
         FROM assessments a
         INNER JOIN courses c ON c.id = a.course_id
         INNER JOIN assessment_types atype ON atype.id = a.assessment_type_id
         LEFT JOIN exam_papers ep ON ep.id = a.exam_paper_id
         WHERE " . implode(' AND ', $where) . "
         ORDER BY a.assessment_date DESC, a.id DESC"
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Create a new course assessment and initialize enrolled student statuses as 'unevaluated' (never 0 marks).
 *
 * @param array<string, mixed> $input
 */
function faculty_create_assessment(array $input, int $facultyId): int
{
    $courseId = (int) ($input['course_id'] ?? 0);
    faculty_assert_owned_course($courseId, $facultyId);

    $typeId   = (int) ($input['assessment_type_id'] ?? 0);
    $paperId  = !empty($input['exam_paper_id']) ? (int) $input['exam_paper_id'] : null;
    $title    = trim((string) ($input['title'] ?? ''));
    $date     = trim((string) ($input['assessment_date'] ?? date('Y-m-d')));
    $maxMarks = (float) ($input['max_marks'] ?? 0);
    $weight   = (float) ($input['weight_in_direct_pct'] ?? 0);
    $coIds    = is_array($input['co_ids'] ?? null) ? $input['co_ids'] : [];

    if ($title === '' || mb_strlen($title) > 150) {
        throw new InvalidArgumentException('Assessment title is required (max 150 chars).');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        throw new InvalidArgumentException('Assessment date must be YYYY-MM-DD.');
    }
    if ($weight <= 0 || $weight > 100) {
        throw new InvalidArgumentException('Direct assessment weight must be > 0 and <= 100%.');
    }

    $pdo = db();
    $tChk = $pdo->prepare("SELECT id FROM assessment_types WHERE id = ? AND category = 'direct' LIMIT 1");
    $tChk->execute([$typeId]);
    if (!$tChk->fetch()) {
        throw new InvalidArgumentException('Invalid direct assessment type selected.');
    }

    if ($paperId !== null) {
        $pChk = $pdo->prepare("SELECT total_marks FROM exam_papers WHERE id = ? AND course_id = ? AND status IN ('approved','locked','published') LIMIT 1");
        $pChk->execute([$paperId, $courseId]);
        $pRow = $pChk->fetch();
        if (!$pRow) {
            throw new InvalidArgumentException('Selected exam paper must belong to this course and be approved/locked/published.');
        }
        if ($maxMarks <= 0) {
            $maxMarks = (float) $pRow['total_marks'];
        }
    } elseif ($maxMarks <= 0) {
        throw new InvalidArgumentException('Max marks must be greater than 0 for non-paper assessments.');
    }

    $validCos = [];
    if ($paperId === null) {
        foreach ($coIds as $cidRaw) {
            $cid = (int) $cidRaw;
            if ($cid > 0) {
                $chk = $pdo->prepare('SELECT id FROM course_outcomes WHERE id = ? AND course_id = ? AND is_active = 1 AND deleted_at IS NULL LIMIT 1');
                $chk->execute([$cid, $courseId]);
                if ($chk->fetch()) {
                    $validCos[$cid] = true;
                }
            }
        }
        if (empty($validCos)) {
            throw new InvalidArgumentException('Select at least one Course Outcome for non-paper assessments.');
        }
    }

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $pdo->prepare(
            'INSERT INTO assessments (course_id, assessment_type_id, exam_paper_id, title, assessment_date, max_marks, weight_in_direct_pct, is_published, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)'
        )->execute([$courseId, $typeId, $paperId, $title, $date, round($maxMarks, 2), round($weight, 2), $facultyId]);
        $aid = (int) $pdo->lastInsertId();

        if ($paperId === null) {
            $perCoMax = round($maxMarks / count($validCos), 2);
            $acmStmt = $pdo->prepare('INSERT INTO assessment_co_mapping (assessment_id, co_id, max_marks_for_co) VALUES (?, ?, ?)');
            foreach (array_keys($validCos) as $coId) {
                $acmStmt->execute([$aid, $coId, $perCoMax]);
            }
        }

        // Initialize every enrolled student strictly as 'unevaluated' (never 0!)
        $stuStmt = $pdo->prepare("SELECT student_id FROM student_courses WHERE course_id = ? AND status = 'enrolled'");
        $stuStmt->execute([$courseId]);
        $stIns = $pdo->prepare("INSERT INTO assessment_student_statuses (assessment_id, student_id, attendance_status, updated_by) VALUES (?, ?, 'unevaluated', ?)");
        foreach ($stuStmt->fetchAll() as $sRow) {
            $stIns->execute([$aid, (int) $sRow['student_id'], $facultyId]);
        }

        audit_log('ASSESSMENT_CREATED', 'assessments', $aid, null, [
            'course_id' => $courseId, 'title' => $title, 'max_marks' => $maxMarks, 'exam_paper_id' => $paperId,
        ]);

        if ($ownTx) {
            $pdo->commit();
        }
        return $aid;
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Load assessment metadata, question slots, enrolled student statuses, and current marks.
 *
 * @return array<string, mixed>
 */
function faculty_get_assessment_workspace(int $assessmentId, int $facultyId): array
{
    $pdo = db();
    $aStmt = $pdo->prepare(
        'SELECT a.*, c.course_code, c.course_name, c.faculty_id, atype.name AS type_name, ep.paper_code
         FROM assessments a
         INNER JOIN courses c ON c.id = a.course_id
         INNER JOIN assessment_types atype ON atype.id = a.assessment_type_id
         LEFT JOIN exam_papers ep ON ep.id = a.exam_paper_id
         WHERE a.id = ? AND c.faculty_id = ? AND a.deleted_at IS NULL AND c.deleted_at IS NULL
         LIMIT 1'
    );
    $aStmt->execute([$assessmentId, $facultyId]);
    $assessment = $aStmt->fetch();
    if (!$assessment) {
        throw new RuntimeException('Assessment not found or access denied.');
    }

    $courseId = (int) $assessment['course_id'];

    // Enrolled students & statuses
    $sStmt = $pdo->prepare(
        "SELECT u.id AS student_id, u.roll_number, u.full_name,
                COALESCE(ass.attendance_status, 'unevaluated') AS attendance_status,
                ass.status_reason
         FROM student_courses sc
         INNER JOIN users u ON u.id = sc.student_id
         LEFT JOIN assessment_student_statuses ass ON ass.assessment_id = ? AND ass.student_id = u.id
         WHERE sc.course_id = ? AND sc.status = 'enrolled' AND u.is_active = 1 AND u.deleted_at IS NULL
         ORDER BY u.roll_number ASC"
    );
    $sStmt->execute([$assessmentId, $courseId]);
    $students = $sStmt->fetchAll();

    // Question / CO slots
    $slots = [];
    if (!empty($assessment['exam_paper_id'])) {
        $qStmt = $pdo->prepare(
            'SELECT epq.id AS epq_id, epq.question_id, epq.section_name, epq.question_number, epq.allocated_marks AS max_marks,
                    qb.question_type, qb.bloom_level, qb.question_text, co.co_code
             FROM exam_paper_questions epq
             INNER JOIN question_bank qb ON qb.id = epq.question_id
             INNER JOIN course_outcomes co ON co.id = qb.primary_co_id
             WHERE epq.exam_paper_id = ?
             ORDER BY epq.display_order ASC'
        );
        $qStmt->execute([(int) $assessment['exam_paper_id']]);
        foreach ($qStmt->fetchAll() as $row) {
            $slots[] = [
                'question_number' => (string) $row['question_number'],
                'max_marks'       => (float) $row['max_marks'],
                'epq_id'          => (int) $row['epq_id'],
                'question_id'     => (int) $row['question_id'],
                'label'           => $row['question_number'] . ' (' . $row['co_code'] . ', ' . strtoupper((string) $row['question_type']) . ')',
                'question_type'   => (string) $row['question_type'],
                'co_code'         => (string) $row['co_code'],
            ];
        }
    } else {
        $cStmt = $pdo->prepare(
            'SELECT acm.co_id, acm.max_marks_for_co, co.co_code, co.description
             FROM assessment_co_mapping acm
             INNER JOIN course_outcomes co ON co.id = acm.co_id
             WHERE acm.assessment_id = ?
             ORDER BY LENGTH(co.co_code) ASC, co.co_code ASC'
        );
        $cStmt->execute([$assessmentId]);
        foreach ($cStmt->fetchAll() as $row) {
            $slots[] = [
                'question_number' => (string) $row['co_code'],
                'max_marks'       => (float) $row['max_marks_for_co'],
                'epq_id'          => null,
                'question_id'     => null,
                'label'           => $row['co_code'] . ' Evaluation',
                'question_type'   => 'co_component',
                'co_code'         => (string) $row['co_code'],
            ];
        }
    }

    // Existing marks indexed by [student_id][question_number]
    $mStmt = $pdo->prepare('SELECT * FROM student_question_marks WHERE assessment_id = ?');
    $mStmt->execute([$assessmentId]);
    $marksMap = [];
    foreach ($mStmt->fetchAll() as $mr) {
        $marksMap[(int) $mr['student_id']][(string) $mr['question_number']] = $mr;
    }

    return [
        'assessment' => $assessment,
        'students'   => $students,
        'slots'      => $slots,
        'marks_map'  => $marksMap,
    ];
}

/**
 * Atomically persist explicit student participation statuses and question marks.
 * Guarantee: Non-'present' students or blank mark inputs keep marks_obtained = NULL (never coerced to 0).
 *
 * @param array<int|string, string>              $statusesByStudent  [student_id => status]
 * @param array<int|string, string>              $reasonsByStudent   [student_id => reason]
 * @param array<int|string, array<string, mixed>> $marksByStudentQ   [student_id][question_number] => raw string/float
 * @return array{statuses_updated: int, marks_saved: int}
 */
function faculty_save_statuses_and_marks(
    int $assessmentId,
    array $statusesByStudent,
    array $reasonsByStudent,
    array $marksByStudentQ,
    int $facultyId
): array {
    $ws = faculty_get_assessment_workspace($assessmentId, $facultyId);
    $slotsByQ = [];
    foreach ($ws['slots'] as $sl) {
        $slotsByQ[$sl['question_number']] = $sl;
    }
    $validStudentIds = [];
    foreach ($ws['students'] as $st) {
        $validStudentIds[(int) $st['student_id']] = $st['roll_number'];
    }

    $allowedStatuses = ['present', 'absent', 'exempted', 'unevaluated'];
    $pdo = db();
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $stUpsert = $pdo->prepare(
            'INSERT INTO assessment_student_statuses (assessment_id, student_id, attendance_status, status_reason, updated_by)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                attendance_status = VALUES(attendance_status),
                status_reason = VALUES(status_reason),
                updated_by = VALUES(updated_by)'
        );

        $sqmUpsert = $pdo->prepare(
            'INSERT INTO student_question_marks
                (assessment_id, student_id, exam_paper_question_id, question_id, question_number, max_marks, marks_obtained, evaluation_status, evaluation_source, entered_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                max_marks = VALUES(max_marks),
                marks_obtained = VALUES(marks_obtained),
                evaluation_status = VALUES(evaluation_status),
                evaluation_source = VALUES(evaluation_source),
                entered_by = VALUES(entered_by)'
        );

        $statusesUpdated = 0;
        $marksSaved = 0;

        foreach ($validStudentIds as $sid => $roll) {
            $status = strtolower(trim((string) ($statusesByStudent[$sid] ?? 'unevaluated')));
            if (!in_array($status, $allowedStatuses, true)) {
                throw new InvalidArgumentException("Invalid attendance status '{$status}' for student {$roll}.");
            }
            $reason = trim((string) ($reasonsByStudent[$sid] ?? ''));
            $stUpsert->execute([$assessmentId, $sid, $status, $reason !== '' ? $reason : null, $facultyId]);
            $statusesUpdated++;

            if ($status !== 'present') {
                // Non-present: strictly NULL out marks_obtained and align evaluation_status!
                foreach ($slotsByQ as $qNum => $sl) {
                    $sqmUpsert->execute([
                        $assessmentId, $sid, $sl['epq_id'], $sl['question_id'], $qNum,
                        $sl['max_marks'], null, $status, 'manual', $facultyId,
                    ]);
                }
                continue;
            }

            // Present: validate each slot explicitly (blank => unevaluated NULL, '0' => evaluated 0.00)
            $rowMarks = $marksByStudentQ[$sid] ?? [];
            foreach ($slotsByQ as $qNum => $sl) {
                $rawVal = isset($rowMarks[$qNum]) ? trim((string) $rowMarks[$qNum]) : '';
                if ($rawVal === '') {
                    // Never turn blank/missing into 0; keep NULL unevaluated
                    $sqmUpsert->execute([
                        $assessmentId, $sid, $sl['epq_id'], $sl['question_id'], $qNum,
                        $sl['max_marks'], null, 'unevaluated', 'manual', $facultyId,
                    ]);
                    continue;
                }

                if (!is_numeric($rawVal)) {
                    throw new InvalidArgumentException("Non-numeric mark '{$rawVal}' for student {$roll}, {$qNum}.");
                }
                $val = round((float) $rawVal, 2);
                if ($val < 0 || $val > $sl['max_marks']) {
                    throw new InvalidArgumentException("Mark {$val} out of range [0, {$sl['max_marks']}] for student {$roll}, {$qNum}.");
                }

                $sqmUpsert->execute([
                    $assessmentId, $sid, $sl['epq_id'], $sl['question_id'], $qNum,
                    $sl['max_marks'], $val, 'evaluated', 'manual', $facultyId,
                ]);
                $marksSaved++;
            }
        }

        audit_log('MARKS_UPDATED', 'assessments', $assessmentId, null, [
            'statuses_updated' => $statusesUpdated,
            'marks_saved'      => $marksSaved,
            'source'           => 'manual',
        ]);

        if ($ownTx) {
            $pdo->commit();
        }
        return ['statuses_updated' => $statusesUpdated, 'marks_saved' => $marksSaved];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Transactional CSV marks ingestion using fgetcsv().
 * CSV columns: roll_number,question_number,marks_obtained[,attendance_status]
 *
 * Enforces:
 * - Student enrolled in course
 * - Valid question_number in assessment
 * - Duplicate (roll_number, question_number) rejected cleanly
 * - marks_obtained in [0, max_marks] for present/evaluated rows
 * - Explicit 'absent'/'exempted'/'unevaluated' or blank cell kept NULL (never coerced to 0)
 * - Full rollback on any row failure
 *
 * @return array{rows_processed: int, evaluated_marks: int, status_only_rows: int}
 */
function faculty_import_marks_csv(int $assessmentId, string $csvPath, int $facultyId): array
{
    $ws = faculty_get_assessment_workspace($assessmentId, $facultyId);
    if (!is_file($csvPath) || !is_readable($csvPath)) {
        throw new InvalidArgumentException('Uploaded CSV file could not be read.');
    }

    $stuByRoll = [];
    foreach ($ws['students'] as $st) {
        $stuByRoll[strtoupper((string) $st['roll_number'])] = (int) $st['student_id'];
    }
    $slotsByQ = [];
    foreach ($ws['slots'] as $sl) {
        $slotsByQ[strtoupper((string) $sl['question_number'])] = $sl;
    }

    $handle = fopen($csvPath, 'rb');
    if ($handle === false) {
        throw new InvalidArgumentException('Could not open marks CSV.');
    }

    $header = fgetcsv($handle);
    if ($header === false || count($header) < 3) {
        fclose($handle);
        throw new InvalidArgumentException('CSV must include roll_number,question_number,marks_obtained headers.');
    }
    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
    $cols = array_map(fn($h) => strtolower(trim((string) $h)), $header);

    foreach (['roll_number', 'question_number', 'marks_obtained'] as $req) {
        if (!in_array($req, $cols, true)) {
            fclose($handle);
            throw new InvalidArgumentException("Missing required CSV header '{$req}'.");
        }
    }

    $parsedRows = [];
    $seenKeys = [];
    $errors = [];
    $lineNo = 1;

    while (($raw = fgetcsv($handle)) !== false) {
        $lineNo++;
        if (count($raw) === 1 && trim((string) $raw[0]) === '') {
            continue;
        }
        $assoc = [];
        foreach ($cols as $idx => $name) {
            $assoc[$name] = isset($raw[$idx]) ? trim((string) $raw[$idx]) : '';
        }

        $roll = strtoupper((string) ($assoc['roll_number'] ?? ''));
        $qKey = strtoupper((string) ($assoc['question_number'] ?? ''));
        $rawMark = (string) ($assoc['marks_obtained'] ?? '');
        $rawStatus = strtolower((string) ($assoc['attendance_status'] ?? ''));

        if (!isset($stuByRoll[$roll])) {
            $errors[] = "Row {$lineNo}: Student roll '{$roll}' is not enrolled in this course.";
            continue;
        }
        if (!isset($slotsByQ[$qKey])) {
            $errors[] = "Row {$lineNo}: Question/slot '{$qKey}' does not belong to this assessment.";
            continue;
        }
        $dupKey = $roll . '|' . $qKey;
        if (isset($seenKeys[$dupKey])) {
            $errors[] = "Row {$lineNo}: Duplicate entry for {$roll} / {$qKey} in CSV.";
            continue;
        }
        $seenKeys[$dupKey] = true;

        $slot = $slotsByQ[$qKey];
        $markLower = strtolower($rawMark);

        // Determine explicit evaluation status & numeric mark without zero coercion
        if ($rawStatus !== '' && in_array($rawStatus, ['absent', 'exempted', 'unevaluated'], true)) {
            if ($rawMark !== '' && is_numeric($rawMark)) {
                $errors[] = "Row {$lineNo}: Numeric marks cannot be supplied for '{$rawStatus}' student {$roll}.";
                continue;
            }
            $parsedRows[] = [
                'student_id' => $stuByRoll[$roll],
                'slot'       => $slot,
                'attendance' => $rawStatus,
                'eval_status'=> $rawStatus,
                'marks'      => null,
            ];
            continue;
        }

        if ($rawMark === '' || $markLower === 'unevaluated') {
            $parsedRows[] = [
                'student_id' => $stuByRoll[$roll],
                'slot'       => $slot,
                'attendance' => $rawStatus === 'present' ? 'present' : 'unevaluated',
                'eval_status'=> 'unevaluated',
                'marks'      => null,
            ];
            continue;
        }

        if (in_array($markLower, ['absent', 'exempted'], true)) {
            $parsedRows[] = [
                'student_id' => $stuByRoll[$roll],
                'slot'       => $slot,
                'attendance' => $markLower,
                'eval_status'=> $markLower,
                'marks'      => null,
            ];
            continue;
        }

        if (!is_numeric($rawMark)) {
            $errors[] = "Row {$lineNo}: Invalid mark '{$rawMark}' for {$roll} {$qKey}.";
            continue;
        }
        $num = round((float) $rawMark, 2);
        if ($num < 0 || $num > $slot['max_marks']) {
            $errors[] = "Row {$lineNo}: Mark {$num} exceeds valid range [0, {$slot['max_marks']}] for {$qKey}.";
            continue;
        }

        $parsedRows[] = [
            'student_id' => $stuByRoll[$roll],
            'slot'       => $slot,
            'attendance' => 'present',
            'eval_status'=> 'evaluated',
            'marks'      => $num,
        ];
    }
    fclose($handle);

    if (empty($parsedRows) && empty($errors)) {
        throw new InvalidArgumentException('CSV contains zero marks rows.');
    }
    if (!empty($errors)) {
        throw new InvalidArgumentException(implode(' | ', array_slice($errors, 0, 5)));
    }

    $pdo = db();
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $stUpsert = $pdo->prepare(
            'INSERT INTO assessment_student_statuses (assessment_id, student_id, attendance_status, updated_by)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                attendance_status = VALUES(attendance_status),
                updated_by = VALUES(updated_by)'
        );
        $sqmUpsert = $pdo->prepare(
            'INSERT INTO student_question_marks
                (assessment_id, student_id, exam_paper_question_id, question_id, question_number, max_marks, marks_obtained, evaluation_status, evaluation_source, entered_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                max_marks = VALUES(max_marks),
                marks_obtained = VALUES(marks_obtained),
                evaluation_status = VALUES(evaluation_status),
                evaluation_source = VALUES(evaluation_source),
                entered_by = VALUES(entered_by)'
        );

        $evalCnt = 0;
        $statOnlyCnt = 0;
        $studentTargetStatus = [];

        foreach ($parsedRows as $pr) {
            $sid = (int) $pr['student_id'];
            $sl  = $pr['slot'];
            // Preserve 'present' if any evaluated row exists for that student in this batch
            if (!isset($studentTargetStatus[$sid]) || $pr['attendance'] === 'present') {
                $studentTargetStatus[$sid] = $pr['attendance'];
            }

            $sqmUpsert->execute([
                $assessmentId, $sid, $sl['epq_id'], $sl['question_id'], $sl['question_number'],
                $sl['max_marks'], $pr['marks'], $pr['eval_status'], 'csv', $facultyId,
            ]);
            if ($pr['eval_status'] === 'evaluated') {
                $evalCnt++;
            } else {
                $statOnlyCnt++;
            }
        }

        foreach ($studentTargetStatus as $sid => $att) {
            $stUpsert->execute([$assessmentId, $sid, $att, $facultyId]);
        }

        audit_log('MARKS_CSV_IMPORTED', 'assessments', $assessmentId, null, [
            'rows_processed'   => count($parsedRows),
            'evaluated_marks'  => $evalCnt,
            'status_only_rows' => $statOnlyCnt,
        ]);

        if ($ownTx) {
            $pdo->commit();
        }
        return [
            'rows_processed'   => count($parsedRows),
            'evaluated_marks'  => $evalCnt,
            'status_only_rows' => $statOnlyCnt,
        ];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// ============================================================================
// D. DESCRIPTIVE EVALUATION RUBRICS & ATOMIC MARKS SYNC
// ============================================================================

/**
 * List paper-linked descriptive assessments owned by faculty.
 *
 * @return array<int, array<string, mixed>>
 */
function faculty_list_descriptive_assessments(int $facultyId): array
{
    $stmt = db()->prepare(
        'SELECT a.id, a.title, a.assessment_date, c.course_code, c.course_name, ep.paper_code
         FROM assessments a
         INNER JOIN courses c ON c.id = a.course_id
         INNER JOIN exam_papers ep ON ep.id = a.exam_paper_id
         WHERE c.faculty_id = ? AND a.deleted_at IS NULL AND c.deleted_at IS NULL
         ORDER BY a.assessment_date DESC, a.id DESC'
    );
    $stmt->execute([$facultyId]);
    return $stmt->fetchAll();
}

/**
 * Load descriptive questions, criteria, student list, and rubric scores for an assessment.
 *
 * @return array<string, mixed>
 */
function faculty_get_rubric_workspace(int $assessmentId, int $facultyId, ?int $epqId = null, ?int $studentId = null): array
{
    $ws = faculty_get_assessment_workspace($assessmentId, $facultyId);
    $descSlots = array_values(array_filter($ws['slots'], fn($s) => $s['question_type'] === 'descriptive' && !empty($s['epq_id'])));

    $selectedEpq = null;
    if ($epqId !== null) {
        foreach ($descSlots as $ds) {
            if ((int) $ds['epq_id'] === $epqId) {
                $selectedEpq = $ds;
                break;
            }
        }
    }
    if (!$selectedEpq && !empty($descSlots)) {
        $selectedEpq = $descSlots[0];
    }

    $criteria = [];
    if ($selectedEpq) {
        $cStmt = db()->prepare('SELECT * FROM descriptive_rubrics WHERE exam_paper_question_id = ? ORDER BY display_order ASC, id ASC');
        $cStmt->execute([(int) $selectedEpq['epq_id']]);
        $criteria = $cStmt->fetchAll();
    }

    $selectedStudent = null;
    if ($studentId !== null) {
        foreach ($ws['students'] as $st) {
            if ((int) $st['student_id'] === $studentId) {
                $selectedStudent = $st;
                break;
            }
        }
    }
    if (!$selectedStudent && !empty($ws['students'])) {
        $selectedStudent = $ws['students'][0];
    }

    $scoresMap = [];
    if ($selectedStudent && !empty($criteria)) {
        $scStmt = db()->prepare(
            'SELECT rubric_id, marks_awarded, feedback
             FROM descriptive_rubric_scores
             WHERE assessment_id = ? AND student_id = ?'
        );
        $scStmt->execute([$assessmentId, (int) $selectedStudent['student_id']]);
        foreach ($scStmt->fetchAll() as $sr) {
            $scoresMap[(int) $sr['rubric_id']] = $sr;
        }
    }

    return [
        'assessment'       => $ws['assessment'],
        'desc_slots'       => $descSlots,
        'selected_slot'    => $selectedEpq,
        'criteria'         => $criteria,
        'students'         => $ws['students'],
        'selected_student' => $selectedStudent,
        'scores_map'       => $scoresMap,
        'marks_map'        => $ws['marks_map'],
    ];
}

/**
 * Save or replace rubric criteria for a descriptive exam paper question.
 *
 * @param array<int, array<string, mixed>> $criteriaRows
 */
function faculty_save_rubric_criteria(int $assessmentId, int $epqId, array $criteriaRows, int $facultyId): void
{
    $ws = faculty_get_assessment_workspace($assessmentId, $facultyId);
    $targetSlot = null;
    foreach ($ws['slots'] as $sl) {
        if ((int) ($sl['epq_id'] ?? 0) === $epqId && $sl['question_type'] === 'descriptive') {
            $targetSlot = $sl;
            break;
        }
    }
    if (!$targetSlot) {
        throw new RuntimeException('Descriptive question not found in this assessment.');
    }

    $clean = [];
    $sumMax = 0.0;
    foreach ($criteriaRows as $idx => $row) {
        $name = trim((string) ($row['criterion_name'] ?? ''));
        $max  = (float) ($row['max_marks'] ?? 0);
        if ($name === '' && $max <= 0) {
            continue;
        }
        if ($name === '' || mb_strlen($name) > 120) {
            throw new InvalidArgumentException('Each rubric criterion requires a name (max 120 chars).');
        }
        if ($max <= 0) {
            throw new InvalidArgumentException("Criterion '{$name}' max marks must be greater than 0.");
        }
        $sumMax += $max;
        $clean[] = [
            'id'   => !empty($row['id']) ? (int) $row['id'] : null,
            'name' => $name,
            'max'  => round($max, 2),
            'ord'  => $idx + 1,
        ];
    }

    if (empty($clean)) {
        throw new InvalidArgumentException('Provide at least one rubric criterion.');
    }
    if (round($sumMax, 2) > round((float) $targetSlot['max_marks'], 2)) {
        throw new InvalidArgumentException("Sum of criterion max marks ({$sumMax}) exceeds question allocated marks ({$targetSlot['max_marks']}).");
    }

    $pdo = db();
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $existingIds = $pdo->prepare('SELECT id FROM descriptive_rubrics WHERE exam_paper_question_id = ?');
        $existingIds->execute([$epqId]);
        $prevIds = array_map(fn($r) => (int) $r['id'], $existingIds->fetchAll());
        $keptIds = [];

        $updStmt = $pdo->prepare('UPDATE descriptive_rubrics SET criterion_name = ?, max_marks = ?, display_order = ? WHERE id = ? AND exam_paper_question_id = ?');
        $insStmt = $pdo->prepare('INSERT INTO descriptive_rubrics (exam_paper_question_id, criterion_name, max_marks, display_order, created_by) VALUES (?, ?, ?, ?, ?)');

        foreach ($clean as $item) {
            if ($item['id'] !== null && in_array($item['id'], $prevIds, true)) {
                $updStmt->execute([$item['name'], $item['max'], $item['ord'], $item['id'], $epqId]);
                $keptIds[] = $item['id'];
            } else {
                $insStmt->execute([$epqId, $item['name'], $item['max'], $item['ord'], $facultyId]);
                $keptIds[] = (int) $pdo->lastInsertId();
            }
        }

        // Delete removed criteria cleanly
        foreach ($prevIds as $pid) {
            if (!in_array($pid, $keptIds, true)) {
                $pdo->prepare('DELETE FROM descriptive_rubrics WHERE id = ?')->execute([$pid]);
            }
        }

        audit_log('RUBRIC_CRITERIA_SAVED', 'exam_paper_questions', $epqId, null, [
            'assessment_id' => $assessmentId, 'criteria_count' => count($clean), 'total_max' => round($sumMax, 2),
        ]);

        if ($ownTx) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Score descriptive rubric criteria for a student and atomically sync total into student_question_marks.
 *
 * @param array<int|string, mixed>  $scoresByRubricId
 * @param array<int|string, string> $feedbackByRubricId
 */
function faculty_save_rubric_scores(
    int $assessmentId,
    int $epqId,
    int $studentId,
    array $scoresByRubricId,
    array $feedbackByRubricId,
    int $facultyId
): float {
    $ws = faculty_get_rubric_workspace($assessmentId, $facultyId, $epqId, $studentId);
    if (!$ws['selected_slot'] || (int) $ws['selected_slot']['epq_id'] !== $epqId) {
        throw new RuntimeException('Descriptive question not found in this assessment.');
    }
    if (!$ws['selected_student'] || (int) $ws['selected_student']['student_id'] !== $studentId) {
        throw new RuntimeException('Student not enrolled in this course.');
    }
    if (empty($ws['criteria'])) {
        throw new InvalidArgumentException('Define rubric criteria for this question before scoring.');
    }
    if (in_array((string) $ws['selected_student']['attendance_status'], ['absent', 'exempted'], true)) {
        throw new InvalidArgumentException('Cannot award rubric scores to an Absent or Exempted student.');
    }

    $slot = $ws['selected_slot'];
    $totalScore = 0.0;
    $validated = [];

    foreach ($ws['criteria'] as $c) {
        $rid = (int) $c['id'];
        $max = (float) $c['max_marks'];
        $raw = trim((string) ($scoresByRubricId[$rid] ?? ''));
        if ($raw === '' || !is_numeric($raw)) {
            throw new InvalidArgumentException("Valid numeric score is required for criterion '{$c['criterion_name']}'.");
        }
        $val = round((float) $raw, 2);
        if ($val < 0 || $val > $max) {
            throw new InvalidArgumentException("Score {$val} for '{$c['criterion_name']}' must be between 0 and {$max}.");
        }
        $totalScore += $val;
        $validated[$rid] = [
            'marks'    => $val,
            'feedback' => trim((string) ($feedbackByRubricId[$rid] ?? '')) ?: null,
        ];
    }

    $totalScore = round($totalScore, 2);
    if ($totalScore > (float) $slot['max_marks']) {
        throw new InvalidArgumentException("Total rubric score ({$totalScore}) exceeds question max marks ({$slot['max_marks']}).");
    }

    $pdo = db();
    $oldSqm = $ws['marks_map'][$studentId][$slot['question_number']]['marks_obtained'] ?? null;

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $drsStmt = $pdo->prepare(
            'INSERT INTO descriptive_rubric_scores (assessment_id, rubric_id, student_id, marks_awarded, feedback, evaluated_by)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                marks_awarded = VALUES(marks_awarded),
                feedback = VALUES(feedback),
                evaluated_by = VALUES(evaluated_by)'
        );
        foreach ($validated as $rid => $v) {
            $drsStmt->execute([$assessmentId, $rid, $studentId, $v['marks'], $v['feedback'], $facultyId]);
        }

        // Ensure student attendance status is marked 'present'
        $pdo->prepare(
            "INSERT INTO assessment_student_statuses (assessment_id, student_id, attendance_status, updated_by)
             VALUES (?, ?, 'present', ?)
             ON DUPLICATE KEY UPDATE attendance_status = 'present', updated_by = VALUES(updated_by)"
        )->execute([$assessmentId, $studentId, $facultyId]);

        // Atomic sync to student_question_marks
        $pdo->prepare(
            'INSERT INTO student_question_marks
                (assessment_id, student_id, exam_paper_question_id, question_id, question_number, max_marks, marks_obtained, evaluation_status, evaluation_source, entered_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                max_marks = VALUES(max_marks),
                marks_obtained = VALUES(marks_obtained),
                evaluation_status = VALUES(evaluation_status),
                evaluation_source = VALUES(evaluation_source),
                entered_by = VALUES(entered_by)'
        )->execute([
            $assessmentId, $studentId, $epqId, $slot['question_id'], $slot['question_number'],
            $slot['max_marks'], $totalScore, 'evaluated', 'rubric', $facultyId,
        ]);

        audit_log(
            'RUBRIC_SCORED',
            'student_question_marks',
            $assessmentId,
            ['student_id' => $studentId, 'question_number' => $slot['question_number'], 'marks_obtained' => $oldSqm],
            ['student_id' => $studentId, 'question_number' => $slot['question_number'], 'marks_obtained' => $totalScore, 'source' => 'rubric'],
            ['marks_obtained', 'evaluation_source']
        );

        if ($ownTx) {
            $pdo->commit();
        }
        return $totalScore;
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// ============================================================================
// E. INDIRECT SURVEY ENTRY & REMEDIAL ACTION WORKFLOW
// ============================================================================

/**
 * Save or update course exit indirect survey attainment for a Course Outcome.
 */
function faculty_save_indirect_attainment(
    int $courseId,
    int $coId,
    int $responsesCount,
    float $indirectPct,
    string $remarks,
    int $facultyId
): void {
    $course = faculty_assert_owned_course($courseId, $facultyId);
    if ($responsesCount < 0) {
        throw new InvalidArgumentException('Survey response count cannot be negative.');
    }
    if ($indirectPct < 0 || $indirectPct > 100) {
        throw new InvalidArgumentException('Indirect attainment % must be between 0 and 100.');
    }

    $pdo = db();
    $coChk = $pdo->prepare('SELECT co_code FROM course_outcomes WHERE id = ? AND course_id = ? AND deleted_at IS NULL LIMIT 1');
    $coChk->execute([$coId, $courseId]);
    $coRow = $coChk->fetch();
    if (!$coRow) {
        throw new InvalidArgumentException('Course Outcome does not belong to this course.');
    }

    $pdo->prepare(
        'INSERT INTO indirect_attainment (course_id, co_id, academic_year, survey_responses_count, indirect_attainment_pct, remarks, recorded_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            survey_responses_count = VALUES(survey_responses_count),
            indirect_attainment_pct = VALUES(indirect_attainment_pct),
            remarks = VALUES(remarks),
            recorded_by = VALUES(recorded_by)'
    )->execute([
        $courseId, $coId, (string) $course['academic_year'],
        $responsesCount, round($indirectPct, 2), trim($remarks) ?: null, $facultyId,
    ]);

    audit_log('INDIRECT_ATTAINMENT_SAVED', 'indirect_attainment', $coId, null, [
        'course_id' => $courseId, 'co_code' => $coRow['co_code'], 'indirect_pct' => round($indirectPct, 2), 'responses' => $responsesCount,
    ]);
}

/**
 * List remedial actions strictly for courses owned by the faculty member.
 *
 * @return array<int, array<string, mixed>>
 */
function faculty_list_remedials(int $facultyId, ?int $courseId = null): array
{
    $where = ['c.faculty_id = ?', 'c.deleted_at IS NULL'];
    $params = [$facultyId];
    if ($courseId !== null && $courseId > 0) {
        $where[] = 'r.course_id = ?';
        $params[] = $courseId;
    }

    $stmt = db()->prepare(
        'SELECT r.*, c.course_code, c.course_name, co.co_code, co.target_attainment_pct,
                u.full_name AS student_name, u.roll_number
         FROM remedial_actions r
         INNER JOIN courses c ON c.id = r.course_id
         INNER JOIN course_outcomes co ON co.id = r.co_id
         INNER JOIN users u ON u.id = r.student_id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY r.deadline ASC, r.id DESC'
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Assign a new remedial action to an enrolled student for a CO in a faculty-owned course.
 *
 * @param array<string, mixed> $input
 */
function faculty_create_remedial(array $input, int $facultyId): int
{
    $courseId = (int) ($input['course_id'] ?? 0);
    $course = faculty_assert_owned_course($courseId, $facultyId);

    $coId      = (int) ($input['co_id'] ?? 0);
    $studentId = (int) ($input['student_id'] ?? 0);
    $title     = trim((string) ($input['title'] ?? ''));
    $desc      = trim((string) ($input['description'] ?? ''));
    $resTitle  = trim((string) ($input['resource_title'] ?? ''));
    $resUrl    = trim((string) ($input['resource_url'] ?? ''));
    $baseline  = isset($input['baseline_co_pct']) && $input['baseline_co_pct'] !== '' ? (float) $input['baseline_co_pct'] : null;
    $deadline  = trim((string) ($input['deadline'] ?? ''));

    if ($title === '' || mb_strlen($title) > 180 || $desc === '') {
        throw new InvalidArgumentException('Remedial title and description are required.');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $deadline)) {
        throw new InvalidArgumentException('Deadline must be formatted as YYYY-MM-DD.');
    }
    if ($resUrl !== '' && !filter_var($resUrl, FILTER_VALIDATE_URL)) {
        throw new InvalidArgumentException('Resource URL must be a valid http/https URL.');
    }
    if ($baseline !== null && ($baseline < 0 || $baseline > 100)) {
        throw new InvalidArgumentException('Baseline CO % must be between 0 and 100.');
    }

    $pdo = db();
    $coChk = $pdo->prepare('SELECT co_code FROM course_outcomes WHERE id = ? AND course_id = ? AND deleted_at IS NULL LIMIT 1');
    $coChk->execute([$coId, $courseId]);
    $coRow = $coChk->fetch();
    if (!$coRow) {
        throw new InvalidArgumentException('Selected Course Outcome does not belong to this course.');
    }

    $stuChk = $pdo->prepare(
        "SELECT u.full_name FROM student_courses sc
         INNER JOIN users u ON u.id = sc.student_id
         WHERE sc.course_id = ? AND sc.student_id = ? AND sc.status = 'enrolled' AND u.role = 'student' LIMIT 1"
    );
    $stuChk->execute([$courseId, $studentId]);
    if (!$stuChk->fetch()) {
        throw new InvalidArgumentException('Selected student is not enrolled in this course.');
    }

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $pdo->prepare(
            "INSERT INTO remedial_actions
                (course_id, co_id, student_id, assigned_by, title, description, resource_title, resource_url, baseline_co_pct, deadline, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'assigned')"
        )->execute([
            $courseId, $coId, $studentId, $facultyId,
            $title, $desc, $resTitle !== '' ? $resTitle : null, $resUrl !== '' ? $resUrl : null,
            $baseline, $deadline,
        ]);
        $rid = (int) $pdo->lastInsertId();

        $pdo->prepare(
            "INSERT INTO notifications (user_id, title, message, category, link_url)
             VALUES (?, ?, ?, 'action_required', 'student/remedial_tasks.php')"
        )->execute([
            $studentId,
            'New Remedial Task: ' . $course['course_code'] . ' ' . $coRow['co_code'],
            "Assigned '{$title}' (due {$deadline}).",
        ]);

        audit_log('REMEDIAL_CREATED', 'remedial_actions', $rid, null, [
            'course_id' => $courseId, 'co_id' => $coId, 'student_id' => $studentId, 'deadline' => $deadline,
        ]);

        if ($ownTx) {
            $pdo->commit();
        }
        return $rid;
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Update remedial action progress, status, or post-remedial CO attainment %.
 *
 * @param array<string, mixed> $input
 */
function faculty_update_remedial(int $remedialId, array $input, int $facultyId): void
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT r.* FROM remedial_actions r
         INNER JOIN courses c ON c.id = r.course_id
         WHERE r.id = ? AND c.faculty_id = ? LIMIT 1'
    );
    $stmt->execute([$remedialId, $facultyId]);
    $existing = $stmt->fetch();
    if (!$existing) {
        throw new RuntimeException('Remedial action not found or access denied.');
    }

    $status   = strtolower(trim((string) ($input['status'] ?? $existing['status'])));
    $postPct  = isset($input['post_remedial_co_pct']) && $input['post_remedial_co_pct'] !== ''
        ? round((float) $input['post_remedial_co_pct'], 2)
        : null;
    $deadline = trim((string) ($input['deadline'] ?? $existing['deadline']));
    $notes    = trim((string) ($input['student_notes'] ?? ($existing['student_notes'] ?? '')));

    if (!in_array($status, ['assigned', 'in_progress', 'submitted', 'completed', 'overdue'], true)) {
        throw new InvalidArgumentException('Invalid remedial status.');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $deadline)) {
        throw new InvalidArgumentException('Deadline must be YYYY-MM-DD.');
    }
    if ($postPct !== null && ($postPct < 0 || $postPct > 100)) {
        throw new InvalidArgumentException('Post-remedial CO % must be between 0 and 100.');
    }

    $completedAt = ($status === 'completed') ? ($existing['completed_at'] ?? date('Y-m-d H:i:s')) : null;
    $after = [
        'status'               => $status,
        'post_remedial_co_pct' => $postPct,
        'deadline'             => $deadline,
        'student_notes'        => $notes !== '' ? $notes : null,
    ];
    $diff = compute_audit_diff($existing, $after);

    $pdo->prepare(
        'UPDATE remedial_actions
         SET status = ?, post_remedial_co_pct = ?, deadline = ?, student_notes = ?, completed_at = ?
         WHERE id = ?'
    )->execute([$status, $postPct, $deadline, $after['student_notes'], $completedAt, $remedialId]);

    if (!empty($diff['changed'])) {
        audit_log('REMEDIAL_UPDATED', 'remedial_actions', $remedialId, $diff['old'], $diff['new'], $diff['changed']);
    }
}
