<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Compute diff arrays (old, new, changedFields) for audit logging.
 *
 * @param array<string, mixed> $before
 * @param array<string, mixed> $after
 * @return array{old: array<string, mixed>, new: array<string, mixed>, changed: array<int, string>}
 */
function compute_audit_diff(array $before, array $after): array
{
    $old = [];
    $new = [];
    $changed = [];
    foreach ($after as $k => $val) {
        $prev = $before[$k] ?? null;
        if ((string) $prev !== (string) $val) {
            $old[$k] = $prev;
            $new[$k] = $val;
            $changed[] = (string) $k;
        }
    }
    return ['old' => $old, 'new' => $new, 'changed' => $changed];
}

// ============================================================================
// A. PROGRAM OUTCOMES MANAGEMENT
// ============================================================================

/**
 * Fetch all Program Outcomes with mapped CO count and reference status.
 *
 * @return array<int, array<string, mixed>>
 */
function hod_list_program_outcomes(): array
{
    return db()->query(
        'SELECT po.*, u.full_name AS created_by_name,
                (SELECT COUNT(*) FROM co_po_matrix m WHERE m.po_id = po.id AND m.correlation_level > 0) AS mapped_co_count
         FROM program_outcomes po
         LEFT JOIN users u ON u.id = po.created_by
         ORDER BY po.category ASC, LENGTH(po.po_code) ASC, po.po_code ASC'
    )->fetchAll();
}

/**
 * Create a new Program Outcome.
 *
 * @param array<string, mixed> $input
 */
function hod_create_program_outcome(array $input, int $actorId): int
{
    $code   = strtoupper(trim((string) ($input['po_code'] ?? '')));
    $title  = trim((string) ($input['title'] ?? ''));
    $desc   = trim((string) ($input['description'] ?? ''));
    $cat    = strtoupper(trim((string) ($input['category'] ?? 'PO')));
    $target = (float) ($input['target_attainment_pct'] ?? 60.0);
    $active = isset($input['is_active']) ? (int) (bool) $input['is_active'] : 1;

    if (!preg_match('/^(PO|PSO)[0-9]{1,2}$/', $code)) {
        throw new InvalidArgumentException('PO identifier must match PO1–PO99 or PSO1–PSO99.');
    }
    if ($title === '' || mb_strlen($title) > 150) {
        throw new InvalidArgumentException('PO title is required (max 150 characters).');
    }
    if ($desc === '') {
        throw new InvalidArgumentException('PO description is required.');
    }
    if (!in_array($cat, ['PO', 'PSO'], true)) {
        throw new InvalidArgumentException('Category must be PO or PSO.');
    }
    if ($target < 0 || $target > 100) {
        throw new InvalidArgumentException('Target attainment percentage must be between 0 and 100.');
    }

    $pdo = db();
    $dup = $pdo->prepare('SELECT id FROM program_outcomes WHERE po_code = ? LIMIT 1');
    $dup->execute([$code]);
    if ($dup->fetch()) {
        throw new InvalidArgumentException("Program Outcome identifier '{$code}' already exists.");
    }

    $stmt = $pdo->prepare(
        'INSERT INTO program_outcomes (po_code, title, description, category, target_attainment_pct, is_active, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$code, $title, $desc, $cat, $target, $active, $actorId]);
    $newId = (int) $pdo->lastInsertId();

    audit_log('PO_CREATED', 'program_outcomes', $newId, null, [
        'po_code' => $code, 'title' => $title, 'category' => $cat, 'target_attainment_pct' => $target, 'is_active' => $active,
    ]);

    return $newId;
}

/**
 * Update an existing Program Outcome.
 *
 * @param array<string, mixed> $input
 */
function hod_update_program_outcome(int $poId, array $input): void
{
    $pdo  = db();
    $stmt = $pdo->prepare('SELECT * FROM program_outcomes WHERE id = ? LIMIT 1');
    $stmt->execute([$poId]);
    $existing = $stmt->fetch();
    if (!$existing) {
        throw new RuntimeException('Program Outcome not found.');
    }

    $code   = strtoupper(trim((string) ($input['po_code'] ?? $existing['po_code'])));
    $title  = trim((string) ($input['title'] ?? ''));
    $desc   = trim((string) ($input['description'] ?? ''));
    $cat    = strtoupper(trim((string) ($input['category'] ?? $existing['category'])));
    $target = (float) ($input['target_attainment_pct'] ?? $existing['target_attainment_pct']);
    $active = isset($input['is_active']) ? (int) (bool) $input['is_active'] : (int) $existing['is_active'];

    if (!preg_match('/^(PO|PSO)[0-9]{1,2}$/', $code)) {
        throw new InvalidArgumentException('PO identifier must match PO1–PO99 or PSO1–PSO99.');
    }
    if ($title === '' || mb_strlen($title) > 150 || $desc === '') {
        throw new InvalidArgumentException('PO title and description are required.');
    }
    if (!in_array($cat, ['PO', 'PSO'], true)) {
        throw new InvalidArgumentException('Category must be PO or PSO.');
    }
    if ($target < 0 || $target > 100) {
        throw new InvalidArgumentException('Target attainment percentage must be between 0 and 100.');
    }

    $dup = $pdo->prepare('SELECT id FROM program_outcomes WHERE po_code = ? AND id <> ? LIMIT 1');
    $dup->execute([$code, $poId]);
    if ($dup->fetch()) {
        throw new InvalidArgumentException("Program Outcome identifier '{$code}' is already in use.");
    }

    $after = [
        'po_code'               => $code,
        'title'                 => $title,
        'description'           => $desc,
        'category'              => $cat,
        'target_attainment_pct' => number_format($target, 2, '.', ''),
        'is_active'             => $active,
    ];
    $diff = compute_audit_diff($existing, $after);

    $pdo->prepare(
        'UPDATE program_outcomes
         SET po_code = ?, title = ?, description = ?, category = ?, target_attainment_pct = ?, is_active = ?
         WHERE id = ?'
    )->execute([$code, $title, $desc, $cat, $target, $active, $poId]);

    if (!empty($diff['changed'])) {
        audit_log('PO_UPDATED', 'program_outcomes', $poId, $diff['old'], $diff['new'], $diff['changed']);
    }
}

function hod_toggle_program_outcome(int $poId): int
{
    $pdo  = db();
    $stmt = $pdo->prepare('SELECT id, po_code, is_active FROM program_outcomes WHERE id = ? LIMIT 1');
    $stmt->execute([$poId]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException('Program Outcome not found.');
    }
    $newState = (int) $row['is_active'] === 1 ? 0 : 1;
    $pdo->prepare('UPDATE program_outcomes SET is_active = ? WHERE id = ?')->execute([$newState, $poId]);
    audit_log('PO_STATUS_TOGGLED', 'program_outcomes', $poId, ['is_active' => (int) $row['is_active']], ['is_active' => $newState], ['is_active']);
    return $newState;
}

// ============================================================================
// B & C. COURSES, UNITS & COURSE OUTCOMES MANAGEMENT
// ============================================================================

/**
 * List all non-deleted courses with faculty, units, COs, and enrollment counts.
 *
 * @return array<int, array<string, mixed>>
 */
function hod_list_courses(): array
{
    return db()->query(
        "SELECT c.*, u.full_name AS faculty_name,
                (SELECT COUNT(*) FROM course_units cu WHERE cu.course_id = c.id) AS unit_count,
                (SELECT COUNT(*) FROM course_outcomes co WHERE co.course_id = c.id AND co.deleted_at IS NULL) AS co_count,
                (SELECT COUNT(*) FROM student_courses sc WHERE sc.course_id = c.id AND sc.status = 'enrolled') AS student_count
         FROM courses c
         LEFT JOIN users u ON u.id = c.faculty_id
         WHERE c.deleted_at IS NULL
         ORDER BY c.course_code ASC"
    )->fetchAll();
}

/**
 * List active faculty accounts for assignment dropdowns.
 *
 * @return array<int, array<string, mixed>>
 */
function hod_list_active_faculty(): array
{
    return db()->query(
        "SELECT id, full_name, employee_id, department
         FROM users
         WHERE role = 'faculty' AND is_active = 1 AND deleted_at IS NULL
         ORDER BY full_name ASC"
    )->fetchAll();
}

/**
 * Create a new course (inheriting defaults from obe_settings) and optional default 5 units.
 *
 * @param array<string, mixed> $input
 */
function hod_create_course(array $input): int
{
    $code       = strtoupper(trim((string) ($input['course_code'] ?? '')));
    $name       = trim((string) ($input['course_name'] ?? ''));
    $department = trim((string) ($input['department'] ?? APP_INSTITUTION));
    $semester   = (int) ($input['semester'] ?? 1);
    $credits    = (int) ($input['credits'] ?? 4);
    $acadYear   = trim((string) ($input['academic_year'] ?? '2026-27'));
    $facultyId  = !empty($input['faculty_id']) ? (int) $input['faculty_id'] : null;
    $isActive   = isset($input['is_active']) ? (int) (bool) $input['is_active'] : 1;
    $seedUnits  = !empty($input['create_default_units']);

    if (!preg_match('/^[A-Z0-9_-]{3,20}$/', $code)) {
        throw new InvalidArgumentException('Course code must be 3–20 alphanumeric characters.');
    }
    if ($name === '' || mb_strlen($name) > 150) {
        throw new InvalidArgumentException('Course name is required (max 150 chars).');
    }
    if ($semester < 1 || $semester > 12 || $credits < 1 || $credits > 10) {
        throw new InvalidArgumentException('Semester (1-12) and Credits (1-10) must be valid.');
    }
    if ($acadYear === '') {
        throw new InvalidArgumentException('Academic year is required.');
    }

    $pdo = db();
    $dup = $pdo->prepare('SELECT id FROM courses WHERE course_code = ? LIMIT 1');
    $dup->execute([$code]);
    if ($dup->fetch()) {
        throw new InvalidArgumentException("Course code '{$code}' already exists.");
    }

    if ($facultyId !== null) {
        $fChk = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'faculty' AND is_active = 1 AND deleted_at IS NULL LIMIT 1");
        $fChk->execute([$facultyId]);
        if (!$fChk->fetch()) {
            throw new InvalidArgumentException('Selected faculty member is not an active faculty account.');
        }
    }

    $defaults = $pdo->query('SELECT * FROM obe_settings LIMIT 1')->fetch() ?: [];

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO courses
                (course_code, course_name, department, semester, credits, academic_year, faculty_id,
                 co_target_pct, student_pass_threshold_pct, direct_weight_pct, indirect_weight_pct,
                 level_3_min_pct, level_2_min_pct, level_1_min_pct, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $code, $name, $department, $semester, $credits, $acadYear, $facultyId,
            (float) ($defaults['default_co_target_pct'] ?? 60.0),
            (float) ($defaults['default_student_pass_threshold_pct'] ?? 50.0),
            (float) ($defaults['default_direct_weight_pct'] ?? 80.0),
            (float) ($defaults['default_indirect_weight_pct'] ?? 20.0),
            (float) ($defaults['level_3_min_pct'] ?? 70.0),
            (float) ($defaults['level_2_min_pct'] ?? 60.0),
            (float) ($defaults['level_1_min_pct'] ?? 50.0),
            $isActive,
        ]);
        $courseId = (int) $pdo->lastInsertId();

        if ($seedUnits) {
            $uStmt = $pdo->prepare('INSERT INTO course_units (course_id, unit_number, unit_title) VALUES (?, ?, ?)');
            for ($u = 1; $u <= 5; $u++) {
                $uStmt->execute([$courseId, $u, "Unit {$u} Foundations"]);
            }
        }

        audit_log('COURSE_CREATED', 'courses', $courseId, null, [
            'course_code' => $code, 'course_name' => $name, 'faculty_id' => $facultyId, 'semester' => $semester,
        ]);
        $pdo->commit();
        return $courseId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Update course metadata & faculty assignment.
 *
 * @param array<string, mixed> $input
 */
function hod_update_course(int $courseId, array $input): void
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM courses WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$courseId]);
    $existing = $stmt->fetch();
    if (!$existing) {
        throw new RuntimeException('Course not found.');
    }

    $code       = strtoupper(trim((string) ($input['course_code'] ?? $existing['course_code'])));
    $name       = trim((string) ($input['course_name'] ?? ''));
    $department = trim((string) ($input['department'] ?? $existing['department']));
    $semester   = (int) ($input['semester'] ?? $existing['semester']);
    $credits    = (int) ($input['credits'] ?? $existing['credits']);
    $acadYear   = trim((string) ($input['academic_year'] ?? $existing['academic_year']));
    $facultyId  = !empty($input['faculty_id']) ? (int) $input['faculty_id'] : null;
    $isActive   = isset($input['is_active']) ? (int) (bool) $input['is_active'] : (int) $existing['is_active'];

    if (!preg_match('/^[A-Z0-9_-]{3,20}$/', $code) || $name === '' || $semester < 1 || $semester > 12) {
        throw new InvalidArgumentException('Invalid course parameters.');
    }

    $dup = $pdo->prepare('SELECT id FROM courses WHERE course_code = ? AND id <> ? LIMIT 1');
    $dup->execute([$code, $courseId]);
    if ($dup->fetch()) {
        throw new InvalidArgumentException("Course code '{$code}' is already used by another course.");
    }

    if ($facultyId !== null) {
        $fChk = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'faculty' AND is_active = 1 AND deleted_at IS NULL LIMIT 1");
        $fChk->execute([$facultyId]);
        if (!$fChk->fetch()) {
            throw new InvalidArgumentException('Selected faculty member is invalid or inactive.');
        }
    }

    $after = [
        'course_code'   => $code,
        'course_name'   => $name,
        'department'    => $department,
        'semester'      => $semester,
        'credits'       => $credits,
        'academic_year' => $acadYear,
        'faculty_id'    => $facultyId,
        'is_active'     => $isActive,
    ];
    $diff = compute_audit_diff($existing, $after);

    $pdo->prepare(
        'UPDATE courses SET course_code = ?, course_name = ?, department = ?, semester = ?, credits = ?, academic_year = ?, faculty_id = ?, is_active = ? WHERE id = ?'
    )->execute([$code, $name, $department, $semester, $credits, $acadYear, $facultyId, $isActive, $courseId]);

    if (!empty($diff['changed'])) {
        audit_log('COURSE_UPDATED', 'courses', $courseId, $diff['old'], $diff['new'], $diff['changed']);
    }
}

/**
 * Add or update a course syllabus unit.
 */
function hod_save_course_unit(int $courseId, int $unitNumber, string $unitTitle, string $description = ''): int
{
    if ($unitNumber < 1 || $unitNumber > 10 || trim($unitTitle) === '') {
        throw new InvalidArgumentException('Unit number (1–10) and unit title are required.');
    }
    $pdo = db();
    $chk = $pdo->prepare('SELECT id FROM course_units WHERE course_id = ? AND unit_number = ? LIMIT 1');
    $chk->execute([$courseId, $unitNumber]);
    $existingId = $chk->fetchColumn();

    if ($existingId) {
        $pdo->prepare('UPDATE course_units SET unit_title = ?, description = ? WHERE id = ?')
            ->execute([trim($unitTitle), trim($description) ?: null, (int) $existingId]);
        return (int) $existingId;
    }

    $pdo->prepare('INSERT INTO course_units (course_id, unit_number, unit_title, description) VALUES (?, ?, ?, ?)')
        ->execute([$courseId, $unitNumber, trim($unitTitle), trim($description) ?: null]);
    return (int) $pdo->lastInsertId();
}

/**
 * Fetch units and Course Outcomes (with mapped POs) for a specific course.
 *
 * @return array{units: array<int, array<string, mixed>>, cos: array<int, array<string, mixed>>}
 */
function hod_get_course_details(int $courseId): array
{
    $pdo = db();
    $uStmt = $pdo->prepare('SELECT * FROM course_units WHERE course_id = ? ORDER BY unit_number ASC');
    $uStmt->execute([$courseId]);
    $units = $uStmt->fetchAll();

    $coStmt = $pdo->prepare(
        "SELECT co.*, cu.unit_number, cu.unit_title,
                GROUP_CONCAT(CASE WHEN m.correlation_level > 0 THEN CONCAT(po.po_code, '(', m.correlation_level, ')') END ORDER BY po.id SEPARATOR ', ') AS mapped_pos
         FROM course_outcomes co
         LEFT JOIN course_units cu ON cu.id = co.unit_id
         LEFT JOIN co_po_matrix m ON m.co_id = co.id
         LEFT JOIN program_outcomes po ON po.id = m.po_id
         WHERE co.course_id = ? AND co.deleted_at IS NULL
         GROUP BY co.id
         ORDER BY LENGTH(co.co_code) ASC, co.co_code ASC"
    );
    $coStmt->execute([$courseId]);
    $cos = $coStmt->fetchAll();

    return ['units' => $units, 'cos' => $cos];
}

/**
 * Create a Course Outcome within a course.
 *
 * @param array<string, mixed> $input
 */
function hod_create_course_outcome(int $courseId, array $input): int
{
    $coCode  = strtoupper(trim((string) ($input['co_code'] ?? '')));
    $desc    = trim((string) ($input['description'] ?? ''));
    $unitId  = !empty($input['unit_id']) ? (int) $input['unit_id'] : null;
    $bloom   = strtoupper(trim((string) ($input['bloom_level'] ?? 'L2')));
    $target  = (float) ($input['target_attainment_pct'] ?? 60.0);
    $active  = isset($input['is_active']) ? (int) (bool) $input['is_active'] : 1;

    if (!preg_match('/^CO[0-9]{1,2}$/', $coCode)) {
        throw new InvalidArgumentException('CO identifier must match CO1–CO99.');
    }
    if ($desc === '') {
        throw new InvalidArgumentException('CO description is required.');
    }
    if (!in_array($bloom, ['L1', 'L2', 'L3', 'L4', 'L5', 'L6'], true)) {
        throw new InvalidArgumentException('Invalid Bloom level.');
    }
    if ($target < 0 || $target > 100) {
        throw new InvalidArgumentException('Target attainment percentage must be between 0 and 100.');
    }

    $pdo = db();
    $cChk = $pdo->prepare('SELECT id FROM courses WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $cChk->execute([$courseId]);
    if (!$cChk->fetch()) {
        throw new InvalidArgumentException('Course does not exist.');
    }

    if ($unitId !== null) {
        $uChk = $pdo->prepare('SELECT id FROM course_units WHERE id = ? AND course_id = ? LIMIT 1');
        $uChk->execute([$unitId, $courseId]);
        if (!$uChk->fetch()) {
            throw new InvalidArgumentException('Selected unit does not belong to this course.');
        }
    }

    $dup = $pdo->prepare('SELECT id FROM course_outcomes WHERE course_id = ? AND co_code = ? LIMIT 1');
    $dup->execute([$courseId, $coCode]);
    if ($dup->fetch()) {
        throw new InvalidArgumentException("Course Outcome '{$coCode}' already exists in this course.");
    }

    $pdo->prepare(
        'INSERT INTO course_outcomes (course_id, unit_id, co_code, description, bloom_level, target_attainment_pct, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([$courseId, $unitId, $coCode, $desc, $bloom, $target, $active]);

    $coId = (int) $pdo->lastInsertId();
    audit_log('CO_CREATED', 'course_outcomes', $coId, null, [
        'course_id' => $courseId, 'co_code' => $coCode, 'unit_id' => $unitId, 'bloom_level' => $bloom,
    ]);
    return $coId;
}

/**
 * Update an existing Course Outcome.
 *
 * @param array<string, mixed> $input
 */
function hod_update_course_outcome(int $coId, int $courseId, array $input): void
{
    $pdo  = db();
    $stmt = $pdo->prepare('SELECT * FROM course_outcomes WHERE id = ? AND course_id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$coId, $courseId]);
    $existing = $stmt->fetch();
    if (!$existing) {
        throw new RuntimeException('Course Outcome not found for this course.');
    }

    $coCode = strtoupper(trim((string) ($input['co_code'] ?? $existing['co_code'])));
    $desc   = trim((string) ($input['description'] ?? ''));
    $unitId = !empty($input['unit_id']) ? (int) $input['unit_id'] : null;
    $bloom  = strtoupper(trim((string) ($input['bloom_level'] ?? $existing['bloom_level'])));
    $target = (float) ($input['target_attainment_pct'] ?? $existing['target_attainment_pct']);
    $active = isset($input['is_active']) ? (int) (bool) $input['is_active'] : (int) $existing['is_active'];

    if (!preg_match('/^CO[0-9]{1,2}$/', $coCode) || $desc === '') {
        throw new InvalidArgumentException('Valid CO identifier and description are required.');
    }
    if (!in_array($bloom, ['L1', 'L2', 'L3', 'L4', 'L5', 'L6'], true) || $target < 0 || $target > 100) {
        throw new InvalidArgumentException('Invalid Bloom level or target percentage.');
    }
    if ($unitId !== null) {
        $uChk = $pdo->prepare('SELECT id FROM course_units WHERE id = ? AND course_id = ? LIMIT 1');
        $uChk->execute([$unitId, $courseId]);
        if (!$uChk->fetch()) {
            throw new InvalidArgumentException('Selected unit does not belong to this course.');
        }
    }

    $dup = $pdo->prepare('SELECT id FROM course_outcomes WHERE course_id = ? AND co_code = ? AND id <> ? LIMIT 1');
    $dup->execute([$courseId, $coCode, $coId]);
    if ($dup->fetch()) {
        throw new InvalidArgumentException("Course Outcome '{$coCode}' already exists in this course.");
    }

    $after = [
        'co_code'               => $coCode,
        'description'           => $desc,
        'unit_id'               => $unitId,
        'bloom_level'           => $bloom,
        'target_attainment_pct' => number_format($target, 2, '.', ''),
        'is_active'             => $active,
    ];
    $diff = compute_audit_diff($existing, $after);

    $pdo->prepare(
        'UPDATE course_outcomes SET co_code = ?, description = ?, unit_id = ?, bloom_level = ?, target_attainment_pct = ?, is_active = ? WHERE id = ?'
    )->execute([$coCode, $desc, $unitId, $bloom, $target, $active, $coId]);

    if (!empty($diff['changed'])) {
        audit_log('CO_UPDATED', 'course_outcomes', $coId, $diff['old'], $diff['new'], $diff['changed']);
    }
}

// ============================================================================
// D. CO-PO MATRIX & COVERAGE
// ============================================================================

/**
 * Load full CO-PO matrix and coverage metrics for a course.
 *
 * @return array<string, mixed>
 */
function hod_get_co_po_matrix_data(int $courseId): array
{
    $pdo = db();

    $pos = $pdo->query('SELECT id, po_code, title, description FROM program_outcomes WHERE is_active = 1 ORDER BY id ASC')->fetchAll();

    $coStmt = $pdo->prepare(
        'SELECT id, co_code, description, bloom_level FROM course_outcomes
         WHERE course_id = ? AND is_active = 1 AND deleted_at IS NULL
         ORDER BY LENGTH(co_code) ASC, co_code ASC'
    );
    $coStmt->execute([$courseId]);
    $cos = $coStmt->fetchAll();

    $matrix = [];
    if (!empty($cos) && !empty($pos)) {
        $coIds = array_map(fn($c) => (int) $c['id'], $cos);
        $in = implode(',', array_fill(0, count($coIds), '?'));
        $mStmt = $pdo->prepare("SELECT co_id, po_id, correlation_level, rationale FROM co_po_matrix WHERE co_id IN ({$in})");
        $mStmt->execute($coIds);
        foreach ($mStmt->fetchAll() as $row) {
            $matrix[(int) $row['co_id']][(int) $row['po_id']] = [
                'level'     => (int) $row['correlation_level'],
                'rationale' => $row['rationale'] ?? '',
            ];
        }
    }

    // Coverage metrics
    $totalCells  = count($cos) * count($pos);
    $mappedCells = 0;
    $unmappedCos = [];
    $poCoverage  = [];
    foreach ($pos as $po) {
        $poCoverage[(int) $po['id']] = ['po_code' => $po['po_code'], 'mapped' => 0, 'sum_weight' => 0];
    }

    foreach ($cos as $co) {
        $cid = (int) $co['id'];
        $coMapped = 0;
        foreach ($pos as $po) {
            $pid = (int) $po['id'];
            $lvl = $matrix[$cid][$pid]['level'] ?? 0;
            if ($lvl > 0) {
                $mappedCells++;
                $coMapped++;
                $poCoverage[$pid]['mapped']++;
                $poCoverage[$pid]['sum_weight'] += $lvl;
            }
        }
        if ($coMapped === 0) {
            $unmappedCos[] = $co['co_code'];
        }
    }

    $unmappedPos = [];
    foreach ($poCoverage as $pc) {
        if ($pc['mapped'] === 0) {
            $unmappedPos[] = $pc['po_code'];
        }
    }

    return [
        'pos'          => $pos,
        'cos'          => $cos,
        'matrix'       => $matrix,
        'total_cells'  => $totalCells,
        'mapped_cells' => $mappedCells,
        'coverage_pct' => $totalCells > 0 ? round(($mappedCells / $totalCells) * 100, 1) : 0.0,
        'po_coverage'  => array_values($poCoverage),
        'unmapped_cos' => $unmappedCos,
        'unmapped_pos' => $unmappedPos,
    ];
}

/**
 * Save CO-PO correlation mappings atomically with server-side 0-3 validation & audit log.
 *
 * @param array<int, array<string, mixed>> $entries [['co_id'=>int,'po_id'=>int,'level'=>int,'rationale'=>?string], ...]
 */
function hod_save_co_po_matrix(int $courseId, array $entries, int $actorId): int
{
    $pdo = db();

    $coStmt = $pdo->prepare('SELECT id FROM course_outcomes WHERE course_id = ? AND deleted_at IS NULL');
    $coStmt->execute([$courseId]);
    $validCoIds = array_map('intval', $coStmt->fetchAll(PDO::FETCH_COLUMN));
    $validPoIds = array_map('intval', $pdo->query('SELECT id FROM program_outcomes')->fetchAll(PDO::FETCH_COLUMN));

    if (empty($entries)) {
        throw new InvalidArgumentException('No mapping entries provided.');
    }

    $pdo->beginTransaction();
    try {
        $selStmt = $pdo->prepare('SELECT id, correlation_level FROM co_po_matrix WHERE co_id = ? AND po_id = ? LIMIT 1');
        $upStmt  = $pdo->prepare(
            'INSERT INTO co_po_matrix (co_id, po_id, correlation_level, rationale, updated_by)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE correlation_level = VALUES(correlation_level), rationale = VALUES(rationale), updated_by = VALUES(updated_by)'
        );

        $changes = [];
        $saved   = 0;
        foreach ($entries as $item) {
            $coId = (int) ($item['co_id'] ?? 0);
            $poId = (int) ($item['po_id'] ?? 0);
            if (!isset($item['level']) || !is_numeric($item['level'])) {
                throw new InvalidArgumentException('Correlation level must be an integer between 0 and 3.');
            }
            $lvl = (int) $item['level'];
            if ((string) $lvl !== (string) trim((string) $item['level']) || $lvl < 0 || $lvl > 3) {
                throw new InvalidArgumentException('Correlation level must be strictly 0, 1, 2, or 3.');
            }
            if (!in_array($coId, $validCoIds, true)) {
                throw new InvalidArgumentException("Course Outcome ID {$coId} does not belong to course {$courseId}.");
            }
            if (!in_array($poId, $validPoIds, true)) {
                throw new InvalidArgumentException("Program Outcome ID {$poId} does not exist.");
            }

            $selStmt->execute([$coId, $poId]);
            $prev = $selStmt->fetch();
            $prevLvl = $prev ? (int) $prev['correlation_level'] : 0;

            $rationale = isset($item['rationale']) && trim((string) $item['rationale']) !== ''
                ? mb_substr(trim((string) $item['rationale']), 0, 255)
                : null;

            $upStmt->execute([$coId, $poId, $lvl, $rationale, $actorId]);
            $saved++;

            if ($prevLvl !== $lvl) {
                $changes["co{$coId}_po{$poId}"] = ['old' => $prevLvl, 'new' => $lvl];
            }
        }

        if (!empty($changes)) {
            audit_log('CO_PO_MAPPED', 'courses', $courseId, null, ['updates' => $changes]);
        }

        $pdo->commit();
        return $saved;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// ============================================================================
// E. ATTAINMENT CONFIGURATION (INSTITUTIONAL + COURSE OVERRIDES)
// ============================================================================

/**
 * Validate attainment weight and threshold rules consistently.
 *
 * @param array<string, mixed> $cfg
 */
function validate_obe_thresholds(array $cfg): array
{
    $passThresh = (float) ($cfg['student_pass_threshold_pct'] ?? 50.0);
    $coTarget   = (float) ($cfg['co_target_pct'] ?? 60.0);
    $directW    = (float) ($cfg['direct_weight_pct'] ?? 80.0);
    $indirectW  = (float) ($cfg['indirect_weight_pct'] ?? 20.0);
    $l1         = (float) ($cfg['level_1_min_pct'] ?? 50.0);
    $l2         = (float) ($cfg['level_2_min_pct'] ?? 60.0);
    $l3         = (float) ($cfg['level_3_min_pct'] ?? 70.0);

    foreach (['student_pass_threshold_pct' => $passThresh, 'co_target_pct' => $coTarget, 'level_1_min_pct' => $l1, 'level_2_min_pct' => $l2, 'level_3_min_pct' => $l3] as $label => $v) {
        if ($v < 0 || $v > 100) {
            throw new InvalidArgumentException("{$label} must be between 0 and 100.");
        }
    }
    if ($directW < 0 || $directW > 100 || $indirectW < 0 || $indirectW > 100) {
        throw new InvalidArgumentException('Direct and Indirect weights must each be between 0 and 100.');
    }
    if (($directW + $indirectW) <= 0) {
        throw new InvalidArgumentException('Combined Direct + Indirect weight must be greater than 0.');
    }
    if (abs(($directW + $indirectW) - 100.0) > 0.01) {
        throw new InvalidArgumentException('Direct weight + Indirect weight must equal 100%.');
    }
    if (!($l1 < $l2 && $l2 < $l3)) {
        throw new InvalidArgumentException('NBA Levels must strictly satisfy Level 1 < Level 2 < Level 3.');
    }

    return [
        'student_pass_threshold_pct' => round($passThresh, 2),
        'co_target_pct'              => round($coTarget, 2),
        'direct_weight_pct'          => round($directW, 2),
        'indirect_weight_pct'        => round($indirectW, 2),
        'level_1_min_pct'            => round($l1, 2),
        'level_2_min_pct'            => round($l2, 2),
        'level_3_min_pct'            => round($l3, 2),
    ];
}

/**
 * Update institutional OBE policy defaults (never modifies historical attainment_snapshots).
 *
 * @param array<string, mixed> $input
 */
function hod_update_institutional_settings(array $input, int $actorId): void
{
    $clean  = validate_obe_thresholds($input);
    $absent = (string) ($input['absent_policy'] ?? 'exclude');
    if (!in_array($absent, ['exclude', 'count_not_attained'], true)) {
        throw new InvalidArgumentException('Absent policy must be exclude or count_not_attained.');
    }

    $pdo      = db();
    $existing = $pdo->query("SELECT * FROM obe_settings WHERE setting_scope = 'institutional' LIMIT 1")->fetch();
    if (!$existing) {
        throw new RuntimeException('Institutional obe_settings row not found.');
    }

    $after = [
        'default_student_pass_threshold_pct' => number_format($clean['student_pass_threshold_pct'], 2, '.', ''),
        'default_co_target_pct'              => number_format($clean['co_target_pct'], 2, '.', ''),
        'default_direct_weight_pct'          => number_format($clean['direct_weight_pct'], 2, '.', ''),
        'default_indirect_weight_pct'        => number_format($clean['indirect_weight_pct'], 2, '.', ''),
        'level_3_min_pct'                    => number_format($clean['level_3_min_pct'], 2, '.', ''),
        'level_2_min_pct'                    => number_format($clean['level_2_min_pct'], 2, '.', ''),
        'level_1_min_pct'                    => number_format($clean['level_1_min_pct'], 2, '.', ''),
        'absent_policy'                      => $absent,
    ];
    $diff = compute_audit_diff($existing, $after);

    $pdo->prepare(
        "UPDATE obe_settings
         SET default_student_pass_threshold_pct = ?, default_co_target_pct = ?, default_direct_weight_pct = ?, default_indirect_weight_pct = ?,
             level_3_min_pct = ?, level_2_min_pct = ?, level_1_min_pct = ?, absent_policy = ?, updated_by = ?
         WHERE id = ?"
    )->execute([
        $clean['student_pass_threshold_pct'], $clean['co_target_pct'], $clean['direct_weight_pct'], $clean['indirect_weight_pct'],
        $clean['level_3_min_pct'], $clean['level_2_min_pct'], $clean['level_1_min_pct'], $absent, $actorId, (int) $existing['id']
    ]);

    if (!empty($diff['changed'])) {
        audit_log('OBE_SETTINGS_UPDATED', 'obe_settings', (int) $existing['id'], $diff['old'], $diff['new'], $diff['changed']);
    }
}

/**
 * Update per-course attainment weight & NBA threshold overrides (never modifies historical snapshots).
 *
 * @param array<string, mixed> $input
 */
function hod_update_course_attainment_config(int $courseId, array $input): void
{
    $clean = validate_obe_thresholds($input);
    $pdo   = db();
    $stmt  = $pdo->prepare('SELECT * FROM courses WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$courseId]);
    $existing = $stmt->fetch();
    if (!$existing) {
        throw new RuntimeException('Course not found.');
    }

    $after = [
        'student_pass_threshold_pct' => number_format($clean['student_pass_threshold_pct'], 2, '.', ''),
        'co_target_pct'              => number_format($clean['co_target_pct'], 2, '.', ''),
        'direct_weight_pct'          => number_format($clean['direct_weight_pct'], 2, '.', ''),
        'indirect_weight_pct'        => number_format($clean['indirect_weight_pct'], 2, '.', ''),
        'level_3_min_pct'            => number_format($clean['level_3_min_pct'], 2, '.', ''),
        'level_2_min_pct'            => number_format($clean['level_2_min_pct'], 2, '.', ''),
        'level_1_min_pct'            => number_format($clean['level_1_min_pct'], 2, '.', ''),
    ];
    $diff = compute_audit_diff($existing, $after);

    $pdo->prepare(
        'UPDATE courses
         SET student_pass_threshold_pct = ?, co_target_pct = ?, direct_weight_pct = ?, indirect_weight_pct = ?,
             level_3_min_pct = ?, level_2_min_pct = ?, level_1_min_pct = ?
         WHERE id = ?'
    )->execute([
        $clean['student_pass_threshold_pct'], $clean['co_target_pct'], $clean['direct_weight_pct'], $clean['indirect_weight_pct'],
        $clean['level_3_min_pct'], $clean['level_2_min_pct'], $clean['level_1_min_pct'], $courseId
    ]);

    if (!empty($diff['changed'])) {
        audit_log('COURSE_ATTAINMENT_CONFIG_UPDATED', 'courses', $courseId, $diff['old'], $diff['new'], $diff['changed']);
    }
}

// ============================================================================
// F. ATTAINMENT ANALYSIS (READ-ONLY FROM STORED SNAPSHOTS & MAPPINGS)
// ============================================================================

/**
 * Compile detailed CO, PO, Course, Coverage & Historical Snapshot analytics without inventing data.
 *
 * @return array<string, mixed>
 */
function hod_get_attainment_analysis(?int $filterCourseId = null): array
{
    $pdo = db();

    $courses = hod_list_courses();
    $settings = $pdo->query("SELECT * FROM obe_settings WHERE setting_scope = 'institutional' LIMIT 1")->fetch() ?: [];

    // Latest CO snapshot per CO
    $coRows = $pdo->query(
        "SELECT co.id AS co_id, co.course_id, co.co_code, co.description, co.bloom_level, co.target_attainment_pct,
                c.course_code, c.course_name, c.level_1_min_pct, c.level_2_min_pct, c.level_3_min_pct,
                s.direct_pct, s.indirect_pct, s.effective_direct_weight_pct, s.effective_indirect_weight_pct,
                s.final_pct, s.attainment_level, s.students_present_evaluated, s.students_attained,
                s.students_absent, s.students_exempted, s.students_unevaluated, s.calculated_at
         FROM course_outcomes co
         INNER JOIN courses c ON c.id = co.course_id AND c.deleted_at IS NULL
         LEFT JOIN attainment_snapshots s ON s.id = (
             SELECT s2.id FROM attainment_snapshots s2
             WHERE s2.outcome_type = 'CO' AND s2.outcome_id = co.id
             ORDER BY s2.id DESC LIMIT 1
         )
         WHERE co.is_active = 1 AND co.deleted_at IS NULL
         ORDER BY c.course_code ASC, LENGTH(co.co_code) ASC, co.co_code ASC"
    )->fetchAll();

    if ($filterCourseId !== null && $filterCourseId > 0) {
        $coFiltered = array_values(array_filter($coRows, fn($r) => (int) $r['course_id'] === $filterCourseId));
    } else {
        $coFiltered = $coRows;
    }

    // Map CO attainment for PO calculation
    $coFinalMap = [];
    foreach ($coFiltered as $r) {
        if ($r['final_pct'] !== null) {
            $coFinalMap[(int) $r['co_id']] = (float) $r['final_pct'];
        }
    }

    // PO-wise weighted attainment
    $pos = $pdo->query('SELECT id, po_code, title, target_attainment_pct FROM program_outcomes WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
    $mRows = $pdo->query(
        'SELECT m.po_id, m.co_id, m.correlation_level
         FROM co_po_matrix m
         INNER JOIN course_outcomes co ON co.id = m.co_id AND co.is_active = 1 AND co.deleted_at IS NULL
         WHERE m.correlation_level > 0'
    )->fetchAll();

    $poAgg = [];
    foreach ($mRows as $mr) {
        $pid = (int) $mr['po_id'];
        $cid = (int) $mr['co_id'];
        $w   = (int) $mr['correlation_level'];
        if ($filterCourseId !== null && $filterCourseId > 0) {
            $belongs = false;
            foreach ($coFiltered as $cf) {
                if ((int) $cf['co_id'] === $cid) {
                    $belongs = true;
                    break;
                }
            }
            if (!$belongs) {
                continue;
            }
        }
        if (!isset($poAgg[$pid])) {
            $poAgg[$pid] = ['mapped' => 0, 'num' => 0.0, 'den' => 0.0];
        }
        $poAgg[$pid]['mapped']++;
        if (isset($coFinalMap[$cid])) {
            $poAgg[$pid]['num'] += $coFinalMap[$cid] * $w;
            $poAgg[$pid]['den'] += $w;
        }
    }

    $l1 = (float) ($settings['level_1_min_pct'] ?? 50.0);
    $l2 = (float) ($settings['level_2_min_pct'] ?? 60.0);
    $l3 = (float) ($settings['level_3_min_pct'] ?? 70.0);

    $poAnalysis = [];
    foreach ($pos as $po) {
        $pid = (int) $po['id'];
        $agg = $poAgg[$pid] ?? ['mapped' => 0, 'num' => 0.0, 'den' => 0.0];
        $ach = $agg['den'] > 0 ? round($agg['num'] / $agg['den'], 2) : null;
        $lvl = null;
        if ($ach !== null) {
            $lvl = $ach >= $l3 ? 3 : ($ach >= $l2 ? 2 : ($ach >= $l1 ? 1 : 0));
        }
        $poAnalysis[] = [
            'po_code'      => $po['po_code'],
            'title'        => $po['title'],
            'target_pct'   => (float) $po['target_attainment_pct'],
            'achieved_pct' => $ach,
            'level'        => $lvl,
            'mapped_cos'   => $agg['mapped'],
        ];
    }

    // Historical snapshots list
    $snapSql = "SELECT s.*, c.course_code,
                       CASE WHEN s.outcome_type = 'CO' THEN co.co_code ELSE po.po_code END AS outcome_code,
                       a.title AS assessment_title, u.full_name AS calculated_by_name
                FROM attainment_snapshots s
                INNER JOIN courses c ON c.id = s.course_id
                LEFT JOIN course_outcomes co ON s.outcome_type = 'CO' AND co.id = s.outcome_id
                LEFT JOIN program_outcomes po ON s.outcome_type = 'PO' AND po.id = s.outcome_id
                LEFT JOIN assessments a ON a.id = s.assessment_id
                LEFT JOIN users u ON u.id = s.calculated_by";
    $params = [];
    if ($filterCourseId !== null && $filterCourseId > 0) {
        $snapSql .= ' WHERE s.course_id = ?';
        $params[] = $filterCourseId;
    }
    $snapSql .= ' ORDER BY s.calculated_at DESC, s.id DESC LIMIT 40';
    $snapStmt = $pdo->prepare($snapSql);
    $snapStmt->execute($params);

    return [
        'courses'    => $courses,
        'co_rows'    => $coFiltered,
        'po_rows'    => $poAnalysis,
        'snapshots'  => $snapStmt->fetchAll(),
    ];
}

// ============================================================================
// G. EXAMINATION PAPER APPROVAL WORKFLOW (HOD ONLY)
// ============================================================================

/**
 * List examination papers with approval status & creator details.
 *
 * @return array<int, array<string, mixed>>
 */
function hod_list_exam_papers(?string $statusFilter = null): array
{
    $sql = "SELECT ep.*, c.course_code, c.course_name, u.full_name AS created_by_name, app.full_name AS approved_by_name
            FROM exam_papers ep
            INNER JOIN courses c ON c.id = ep.course_id
            INNER JOIN users u ON u.id = ep.created_by
            LEFT JOIN users app ON app.id = ep.approved_by";
    $params = [];
    if ($statusFilter !== null && $statusFilter !== '' && $statusFilter !== 'all') {
        $sql .= ' WHERE ep.status = ?';
        $params[] = $statusFilter;
    }
    $sql .= ' ORDER BY FIELD(ep.status, "submitted", "approved", "rejected", "locked", "published", "draft", "superseded"), ep.updated_at DESC';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Inspect full details of an exam paper: metadata, questions, approval history, and prior versions/snapshots.
 *
 * @return array<string, mixed>
 */
function hod_get_exam_paper_detail(int $paperId): array
{
    $pdo = db();
    $pStmt = $pdo->prepare(
        'SELECT ep.*, c.course_code, c.course_name, c.department, u.full_name AS created_by_name, app.full_name AS approved_by_name
         FROM exam_papers ep
         INNER JOIN courses c ON c.id = ep.course_id
         INNER JOIN users u ON u.id = ep.created_by
         LEFT JOIN users app ON app.id = ep.approved_by
         WHERE ep.id = ? LIMIT 1'
    );
    $pStmt->execute([$paperId]);
    $paper = $pStmt->fetch();
    if (!$paper) {
        throw new RuntimeException('Examination paper not found.');
    }

    $qStmt = $pdo->prepare(
        'SELECT epq.id AS slot_id, epq.section_name, epq.question_number, epq.display_order, epq.allocated_marks,
                qb.question_type, qb.bloom_level, qb.difficulty, qb.question_text,
                cu.unit_number, cu.unit_title, co.co_code
         FROM exam_paper_questions epq
         INNER JOIN question_bank qb ON qb.id = epq.question_id
         INNER JOIN course_units cu ON cu.id = qb.unit_id
         INNER JOIN course_outcomes co ON co.id = qb.primary_co_id
         WHERE epq.exam_paper_id = ?
         ORDER BY epq.display_order ASC'
    );
    $qStmt->execute([$paperId]);

    $hStmt = $pdo->prepare(
        'SELECT pa.*, u.full_name AS reviewer_name, u.role AS reviewer_role
         FROM paper_approvals pa
         INNER JOIN users u ON u.id = pa.reviewer_id
         WHERE pa.exam_paper_id = ?
         ORDER BY pa.created_at DESC, pa.id DESC'
    );
    $hStmt->execute([$paperId]);

    $rootId = $paper['root_paper_id'] ? (int) $paper['root_paper_id'] : $paperId;
    $vStmt = $pdo->prepare(
        'SELECT id, paper_code, version_number, status, is_latest_version, revision_reason, created_at
         FROM exam_papers
         WHERE root_paper_id = ? OR id = ?
         ORDER BY version_number DESC'
    );
    $vStmt->execute([$rootId, $rootId]);

    $rStmt = $pdo->prepare(
        'SELECT epr.*, u.full_name AS created_by_name
         FROM exam_paper_revisions epr
         INNER JOIN users u ON u.id = epr.created_by
         WHERE epr.exam_paper_id = ?
         ORDER BY epr.created_at DESC, epr.id DESC'
    );
    $rStmt->execute([$paperId]);

    return [
        'paper'     => $paper,
        'questions' => $qStmt->fetchAll(),
        'history'   => $hStmt->fetchAll(),
        'versions'  => $vStmt->fetchAll(),
        'revisions' => $rStmt->fetchAll(),
    ];
}

/**
 * Execute HOD paper review decision (`approve`, `reject`, `request_correction`).
 * Strictly enforces `submitted -> approved | rejected` state machine and writes immutable snapshots.
 */
function hod_review_exam_paper(int $paperId, string $decision, string $comments, int $hodUserId): array
{
    $comments = trim($comments);
    if (!in_array($decision, ['approve', 'reject', 'request_correction'], true)) {
        throw new InvalidArgumentException('Invalid review decision.');
    }
    if ($decision !== 'approve' && $comments === '') {
        throw new InvalidArgumentException('Mandatory comments/reason must be provided when rejecting or requesting corrections.');
    }

    $pdo = db();
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $stmt = $pdo->prepare('SELECT * FROM exam_papers WHERE id = ? FOR UPDATE');
        $stmt->execute([$paperId]);
        $paper = $stmt->fetch();
        if (!$paper) {
            throw new RuntimeException('Examination paper not found.');
        }

        if ($paper['status'] !== 'submitted') {
            throw new InvalidArgumentException("State transition blocked: Paper is currently '{$paper['status']}' and only 'submitted' papers can be reviewed by HOD.");
        }

        $qStmt = $pdo->prepare(
            'SELECT epq.question_number, epq.section_name, epq.allocated_marks, qb.id AS question_id, qb.bloom_level, qb.difficulty, co.co_code, cu.unit_number
             FROM exam_paper_questions epq
             INNER JOIN question_bank qb ON qb.id = epq.question_id
             INNER JOIN course_outcomes co ON co.id = qb.primary_co_id
             INNER JOIN course_units cu ON cu.id = qb.unit_id
             WHERE epq.exam_paper_id = ?
             ORDER BY epq.display_order ASC'
        );
        $qStmt->execute([$paperId]);
        $questionsSnap = $qStmt->fetchAll();

        $toStatus = $decision === 'approve' ? 'approved' : 'rejected';
        $action   = match ($decision) {
            'approve'            => 'approved',
            'reject'             => 'rejected',
            'request_correction' => 'correction_requested',
        };
        $reasonText = $comments !== '' ? $comments : 'Approved by HOD after blueprint and CO verification.';

        if ($decision === 'approve') {
            $pdo->prepare('UPDATE exam_papers SET status = ?, approved_by = ?, approved_at = NOW() WHERE id = ?')
                ->execute(['approved', $hodUserId, $paperId]);
        } else {
            $pdo->prepare('UPDATE exam_papers SET status = ?, revision_reason = ? WHERE id = ?')
                ->execute(['rejected', $reasonText, $paperId]);
        }

        $pdo->prepare(
            'INSERT INTO paper_approvals (exam_paper_id, version_number, reviewer_id, from_status, to_status, action, reason_code, comments)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $paperId, (int) $paper['version_number'], $hodUserId, 'submitted', $toStatus, $action,
            $decision === 'approve' ? null : strtoupper($decision),
            $reasonText,
        ]);

        // Write immutable revision snapshot
        $pdo->prepare(
            'INSERT INTO exam_paper_revisions (exam_paper_id, version_number, snapshot_event, reason, paper_metadata_json, questions_snapshot_json, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $paperId,
            (int) $paper['version_number'],
            $toStatus,
            $reasonText,
            json_encode([
                'paper_code'  => $paper['paper_code'],
                'title'       => $paper['title'],
                'total_marks' => $paper['total_marks'],
                'exam_date'   => $paper['exam_date'],
                'status'      => $toStatus,
            ], JSON_UNESCAPED_UNICODE),
            json_encode($questionsSnap, JSON_UNESCAPED_UNICODE),
            $hodUserId,
        ]);

        // Notify Exam Cell creator
        $pdo->prepare('INSERT INTO notifications (user_id, title, message, category, link_url) VALUES (?, ?, ?, ?, ?)')
            ->execute([
                (int) $paper['created_by'],
                "Paper {$paper['paper_code']} " . ($decision === 'approve' ? 'Approved' : 'Returned for Revision'),
                "HOD decision: {$reasonText}",
                $decision === 'approve' ? 'success' : 'warning',
                'exam_cell/dashboard.php',
            ]);

        audit_log(
            'PAPER_STATUS_CHANGED',
            'exam_papers',
            $paperId,
            ['status' => 'submitted'],
            ['status' => $toStatus, 'action' => $action, 'comments' => $reasonText],
            ['status']
        );

        if ($ownTx) {
            $pdo->commit();
        }
        return ['status' => $toStatus, 'action' => $action, 'comments' => $reasonText];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// ============================================================================
// H. FACULTY & ACADEMIC MONITORING
// ============================================================================

/**
 * Compile faculty academic monitoring records without personal sensitive info.
 *
 * @return array<string, mixed>
 */
function hod_get_faculty_monitoring_data(): array
{
    $pdo = db();

    $faculty = $pdo->query(
        "SELECT u.id, u.full_name, u.employee_id, u.department, u.last_login_at,
                (SELECT COUNT(*) FROM courses c WHERE c.faculty_id = u.id AND c.is_active = 1 AND c.deleted_at IS NULL) AS assigned_courses,
                (SELECT COUNT(*) FROM question_bank q WHERE q.created_by = u.id AND q.is_active = 1 AND q.deleted_at IS NULL) AS total_questions,
                (SELECT COUNT(*) FROM remedial_actions r WHERE r.assigned_by = u.id) AS remedial_assigned,
                (SELECT COUNT(*) FROM remedial_actions r WHERE r.assigned_by = u.id AND r.status = 'completed') AS remedial_completed
         FROM users u
         WHERE u.role = 'faculty' AND u.is_active = 1 AND u.deleted_at IS NULL
         ORDER BY u.full_name ASC"
    )->fetchAll();

    $courses = $pdo->query(
        "SELECT c.id, c.course_code, c.course_name, c.semester, c.co_target_pct,
                u.full_name AS faculty_name, u.employee_id,
                (SELECT COUNT(*) FROM course_outcomes co WHERE co.course_id = c.id AND co.is_active = 1 AND co.deleted_at IS NULL) AS co_count,
                (SELECT COUNT(*) FROM assessments a WHERE a.course_id = c.id AND a.deleted_at IS NULL) AS assessment_count,
                (SELECT ROUND(AVG(s.final_pct), 2) FROM attainment_snapshots s
                 WHERE s.course_id = c.id AND s.outcome_type = 'CO'
                   AND s.id IN (SELECT MAX(id) FROM attainment_snapshots WHERE outcome_type = 'CO' GROUP BY outcome_id)) AS avg_co_pct
         FROM courses c
         LEFT JOIN users u ON u.id = c.faculty_id
         WHERE c.is_active = 1 AND c.deleted_at IS NULL
         ORDER BY c.course_code ASC"
    )->fetchAll();

    $activity = $pdo->query(
        "SELECT a.action, a.entity_type, a.entity_id, a.created_at, u.full_name, u.username
         FROM audit_logs a
         INNER JOIN users u ON u.id = a.user_id AND u.role = 'faculty'
         ORDER BY a.created_at DESC
         LIMIT 15"
    )->fetchAll();

    return ['faculty' => $faculty, 'courses' => $courses, 'activity' => $activity];
}
