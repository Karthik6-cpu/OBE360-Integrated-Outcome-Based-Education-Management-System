<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * OBE360 Phase 7 — Student Diagnostic, Remedial, Trend & Practice Service.
 *
 * Enforces:
 * - Strict student scoping (every query and action verifies student_id = $studentId)
 * - Missing / absent / exempted / unevaluated distinction (never coerces missing marks to 0)
 * - Strict practice pool boundary (ONLY pool_type = 'practice'; zero exam question or answer_key exposure)
 */

/**
 * List courses actively enrolled by a student.
 *
 * @return array<int, array<string, mixed>>
 */
function student_list_enrolled_courses(int $studentId): array
{
    $stmt = db()->prepare(
        "SELECT c.id, c.course_code, c.course_name, c.credits, c.semester, c.academic_year,
                c.student_pass_threshold_pct, c.co_target_pct, u.full_name AS faculty_name
         FROM student_courses sc
         INNER JOIN courses c ON c.id = sc.course_id
         LEFT JOIN users u ON u.id = c.faculty_id
         WHERE sc.student_id = ? AND sc.status = 'enrolled' AND c.is_active = 1 AND c.deleted_at IS NULL
         ORDER BY c.course_code ASC"
    );
    $stmt->execute([$studentId]);
    return $stmt->fetchAll();
}

/**
 * Compute detailed CO, Unit (1–5), Bloom (L1–L6), and per-assessment evaluation diagnostics for a student.
 * Strictly separates explicit 0.00 (evaluated) from NULL (absent / exempted / unevaluated).
 *
 * @return array<string, mixed>
 */
function student_get_diagnostic_analysis(int $studentId, ?int $courseId = null): array
{
    $pdo = db();
    $courses = student_list_enrolled_courses($studentId);
    $enrolledIds = array_map(fn($c) => (int) $c['id'], $courses);

    if ($courseId !== null && $courseId > 0) {
        if (!in_array($courseId, $enrolledIds, true)) {
            throw new RuntimeException('Access denied: You are not enrolled in this course.');
        }
        $targetCourseIds = [$courseId];
    } else {
        $targetCourseIds = $enrolledIds;
    }

    if (empty($targetCourseIds)) {
        return [
            'courses'           => $courses,
            'co_breakdown'      => [],
            'unit_breakdown'    => [],
            'bloom_breakdown'   => [],
            'assessment_rows'   => [],
            'question_marks'    => [],
            'overall_eval_pct'  => null,
            'absent_count'      => 0,
            'exempted_count'    => 0,
            'unevaluated_count' => 0,
        ];
    }

    $in = implode(',', array_fill(0, count($targetCourseIds), '?'));

    // Assessments across enrolled/filtered courses with explicit participation status
    $aStmt = $pdo->prepare(
        "SELECT a.id, a.course_id, a.title, a.assessment_date, a.max_marks, a.weight_in_direct_pct,
                c.course_code, c.course_name, atype.name AS type_name,
                COALESCE(ass.attendance_status, 'unevaluated') AS attendance_status,
                ass.status_reason,
                SUM(CASE WHEN sqm.evaluation_status = 'evaluated' AND sqm.marks_obtained IS NOT NULL THEN sqm.marks_obtained ELSE 0 END) AS scored_marks,
                SUM(CASE WHEN sqm.evaluation_status = 'evaluated' AND sqm.marks_obtained IS NOT NULL THEN sqm.max_marks ELSE 0 END) AS eval_max,
                COUNT(CASE WHEN sqm.evaluation_status = 'evaluated' AND sqm.marks_obtained IS NOT NULL THEN 1 END) AS eval_q_count
         FROM assessments a
         INNER JOIN courses c ON c.id = a.course_id
         INNER JOIN assessment_types atype ON atype.id = a.assessment_type_id
         LEFT JOIN assessment_student_statuses ass ON ass.assessment_id = a.id AND ass.student_id = ?
         LEFT JOIN student_question_marks sqm ON sqm.assessment_id = a.id AND sqm.student_id = ?
         WHERE a.course_id IN ({$in}) AND a.is_published = 1 AND a.deleted_at IS NULL
         GROUP BY a.id, a.course_id, a.title, a.assessment_date, a.max_marks, a.weight_in_direct_pct,
                  c.course_code, c.course_name, atype.name, ass.attendance_status, ass.status_reason
         ORDER BY a.assessment_date DESC, a.id DESC"
    );
    $aStmt->execute(array_merge([$studentId, $studentId], $targetCourseIds));
    $assessmentRows = $aStmt->fetchAll();

    $absentCount = 0;
    $exemptedCount = 0;
    $unevaluatedCount = 0;
    foreach ($assessmentRows as $ar) {
        $st = (string) $ar['attendance_status'];
        if ($st === 'absent') {
            $absentCount++;
        } elseif ($st === 'exempted') {
            $exemptedCount++;
        } elseif ($st === 'unevaluated' || (int) $ar['eval_q_count'] === 0) {
            $unevaluatedCount++;
        }
    }

    // Question-level diagnostic marks (shows explicit evaluation_status & NULL marks cleanly, plus rubric feedback)
    $qStmt = $pdo->prepare(
        "SELECT sqm.assessment_id, sqm.question_number, sqm.max_marks, sqm.marks_obtained, sqm.evaluation_status, sqm.evaluation_source,
                a.title AS assessment_title, a.assessment_date, c.course_code,
                co.id AS co_id, co.co_code, co.target_attainment_pct,
                cu.unit_number, cu.unit_title, qb.bloom_level,
                (SELECT GROUP_CONCAT(CONCAT(dr.criterion_name, ': ', drs.marks_awarded, '/', dr.max_marks,
                        CASE WHEN drs.feedback IS NOT NULL AND drs.feedback <> '' THEN CONCAT(' (', drs.feedback, ')') ELSE '' END)
                        ORDER BY dr.display_order SEPARATOR ' | ')
                 FROM descriptive_rubric_scores drs
                 INNER JOIN descriptive_rubrics dr ON dr.id = drs.rubric_id
                 WHERE drs.assessment_id = sqm.assessment_id AND drs.student_id = sqm.student_id
                   AND dr.exam_paper_question_id = sqm.exam_paper_question_id) AS rubric_summary
         FROM student_question_marks sqm
         INNER JOIN assessments a ON a.id = sqm.assessment_id AND a.is_published = 1 AND a.deleted_at IS NULL
         INNER JOIN courses c ON c.id = a.course_id
         LEFT JOIN question_bank qb ON qb.id = sqm.question_id
         LEFT JOIN question_co_mapping qcm ON qcm.question_id = qb.id
         LEFT JOIN course_outcomes co ON co.id = COALESCE(qcm.co_id, qb.primary_co_id)
         LEFT JOIN course_units cu ON cu.id = qb.unit_id
         WHERE sqm.student_id = ? AND a.course_id IN ({$in})
         ORDER BY a.assessment_date DESC, sqm.id ASC"
    );
    $qStmt->execute(array_merge([$studentId], $targetCourseIds));
    $questionMarks = $qStmt->fetchAll();

    // Aggregate ONLY strictly 'evaluated' numeric scores (explicit 0.00 counts as 0%; NULL never becomes 0)
    $totalObt = 0.0;
    $totalMax = 0.0;
    $coStats = [];
    $unitStats = [];
    $bloomStats = [];

    foreach ($questionMarks as $qm) {
        if ($qm['evaluation_status'] !== 'evaluated' || $qm['marks_obtained'] === null) {
            continue;
        }
        $obt = (float) $qm['marks_obtained'];
        $max = (float) $qm['max_marks'];
        $totalObt += $obt;
        $totalMax += $max;

        if (!empty($qm['co_code'])) {
            $ck = $qm['course_code'] . ' ' . $qm['co_code'];
            if (!isset($coStats[$ck])) {
                $coStats[$ck] = ['label' => $ck, 'co_code' => $qm['co_code'], 'target' => (float) $qm['target_attainment_pct'], 'obt' => 0.0, 'max' => 0.0];
            }
            $coStats[$ck]['obt'] += $obt;
            $coStats[$ck]['max'] += $max;
        }

        if (!empty($qm['unit_number'])) {
            $uk = (int) $qm['unit_number'];
            $uKey = $qm['course_code'] . '-U' . $uk;
            if (!isset($unitStats[$uKey])) {
                $unitStats[$uKey] = ['unit_number' => $uk, 'label' => $qm['course_code'] . ' Unit ' . $uk . ': ' . $qm['unit_title'], 'obt' => 0.0, 'max' => 0.0];
            }
            $unitStats[$uKey]['obt'] += $obt;
            $unitStats[$uKey]['max'] += $max;
        }

        if (!empty($qm['bloom_level'])) {
            $bk = (string) $qm['bloom_level'];
            if (!isset($bloomStats[$bk])) {
                $bloomStats[$bk] = ['level' => $bk, 'obt' => 0.0, 'max' => 0.0];
            }
            $bloomStats[$bk]['obt'] += $obt;
            $bloomStats[$bk]['max'] += $max;
        }
    }

    $coBreakdown = [];
    foreach ($coStats as $cs) {
        $pct = $cs['max'] > 0 ? round(($cs['obt'] / $cs['max']) * 100.0, 2) : null;
        $coBreakdown[] = [
            'label'  => $cs['label'],
            'obt'    => round($cs['obt'], 2),
            'max'    => round($cs['max'], 2),
            'pct'    => $pct,
            'target' => $cs['target'],
            'weak'   => $pct !== null && $pct < $cs['target'],
        ];
    }

    $unitBreakdown = [];
    foreach ($unitStats as $us) {
        $pct = $us['max'] > 0 ? round(($us['obt'] / $us['max']) * 100.0, 2) : 0.0;
        $unitBreakdown[] = [
            'label' => $us['label'],
            'obt'   => round($us['obt'], 2),
            'max'   => round($us['max'], 2),
            'pct'   => $pct,
        ];
    }

    ksort($bloomStats);
    $bloomBreakdown = [];
    foreach ($bloomStats as $bs) {
        $pct = $bs['max'] > 0 ? round(($bs['obt'] / $bs['max']) * 100.0, 2) : 0.0;
        $bloomBreakdown[] = [
            'level' => $bs['level'],
            'obt'   => round($bs['obt'], 2),
            'max'   => round($bs['max'], 2),
            'pct'   => $pct,
        ];
    }

    return [
        'courses'           => $courses,
        'co_breakdown'      => $coBreakdown,
        'unit_breakdown'    => $unitBreakdown,
        'bloom_breakdown'   => $bloomBreakdown,
        'assessment_rows'   => $assessmentRows,
        'question_marks'    => $questionMarks,
        'overall_eval_pct'  => $totalMax > 0 ? round(($totalObt / $totalMax) * 100.0, 2) : null,
        'absent_count'      => $absentCount,
        'exempted_count'    => $exemptedCount,
        'unevaluated_count' => $unevaluatedCount,
    ];
}

// ============================================================================
// B. PERSONALIZED REMEDIAL LEARNING (STRICTLY SCOPED TO STUDENT)
// ============================================================================

/**
 * List remedial tasks assigned strictly to the authenticated student.
 *
 * @return array<int, array<string, mixed>>
 */
function student_list_remedials(int $studentId): array
{
    $stmt = db()->prepare(
        "SELECT r.*, c.course_code, c.course_name, co.co_code, co.description AS co_description,
                co.target_attainment_pct, u.full_name AS assigned_by_name
         FROM remedial_actions r
         INNER JOIN courses c ON c.id = r.course_id
         INNER JOIN course_outcomes co ON co.id = r.co_id
         INNER JOIN users u ON u.id = r.assigned_by
         WHERE r.student_id = ?
         ORDER BY FIELD(r.status, 'overdue', 'assigned', 'in_progress', 'submitted', 'completed'), r.deadline ASC"
    );
    $stmt->execute([$studentId]);
    return $stmt->fetchAll();
}

/**
 * Allow a student to update progress/notes ONLY on their own remedial action.
 */
function student_update_remedial_progress(int $remedialId, int $studentId, string $newStatus, string $notes): void
{
    $allowed = ['in_progress', 'submitted'];
    $newStatus = strtolower(trim($newStatus));
    if (!in_array($newStatus, $allowed, true)) {
        throw new InvalidArgumentException('Students may mark remedial tasks as In Progress or Submitted.');
    }

    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM remedial_actions WHERE id = ? LIMIT 1');
    $stmt->execute([$remedialId]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException('Remedial task not found.');
    }
    if ((int) $row['student_id'] !== $studentId) {
        audit_log('CROSS_STUDENT_ACCESS_BLOCKED', 'remedial_actions', $remedialId, null, ['actor_student_id' => $studentId]);
        throw new RuntimeException('Access denied: You may only update your own remedial actions.');
    }
    if ((string) $row['status'] === 'completed') {
        throw new InvalidArgumentException('This remedial task has already been finalized as Completed.');
    }

    $cleanNotes = trim($notes);
    $pdo->prepare('UPDATE remedial_actions SET status = ?, student_notes = ? WHERE id = ? AND student_id = ?')
        ->execute([$newStatus, $cleanNotes !== '' ? $cleanNotes : ($row['student_notes'] ?? null), $remedialId, $studentId]);

    audit_log(
        'REMEDIAL_STUDENT_UPDATED',
        'remedial_actions',
        $remedialId,
        ['status' => $row['status'], 'student_notes' => $row['student_notes']],
        ['status' => $newStatus, 'student_notes' => $cleanNotes],
        ['status', 'student_notes']
    );

    if ($newStatus === 'submitted') {
        $pdo->prepare("INSERT INTO notifications (user_id, title, message, category, link_url) VALUES (?, ?, ?, 'info', 'faculty/remedial_plan.php')")
            ->execute([(int) $row['assigned_by'], 'Remedial Submission Received', "Student submitted '{$row['title']}' for review."]);
    }
}

// ============================================================================
// C. PRACTICE TEST GENERATOR (STRICT pool_type = 'practice' ONLY)
// ============================================================================

/**
 * Summarize available Practice Pool question inventory for an enrolled course.
 * Never touches pool_type = 'exam'.
 *
 * @return array<string, mixed>
 */
function student_get_practice_pool_meta(int $studentId, int $courseId): array
{
    $enrolled = student_list_enrolled_courses($studentId);
    $enrolledIds = array_map(fn($c) => (int) $c['id'], $enrolled);
    if (!in_array($courseId, $enrolledIds, true)) {
        throw new RuntimeException('Access denied: Course is not in your enrolled courses.');
    }

    $pdo = db();
    $uStmt = $pdo->prepare('SELECT id, unit_number, unit_title FROM course_units WHERE course_id = ? ORDER BY unit_number ASC');
    $uStmt->execute([$courseId]);
    $units = $uStmt->fetchAll();

    $cntStmt = $pdo->prepare(
        "SELECT question_type, difficulty, COUNT(*) AS cnt
         FROM question_bank
         WHERE course_id = ? AND pool_type = 'practice' AND is_active = 1 AND deleted_at IS NULL
         GROUP BY question_type, difficulty"
    );
    $cntStmt->execute([$courseId]);
    $rows = $cntStmt->fetchAll();

    $totalPractice = 0;
    $mcqTotal = 0;
    $descTotal = 0;
    foreach ($rows as $r) {
        $c = (int) $r['cnt'];
        $totalPractice += $c;
        if ($r['question_type'] === 'mcq') {
            $mcqTotal += $c;
        } else {
            $descTotal += $c;
        }
    }

    return [
        'units'          => $units,
        'total_practice' => $totalPractice,
        'mcq_count'      => $mcqTotal,
        'desc_count'     => $descTotal,
    ];
}

/**
 * Create a new self-practice test attempt strictly from pool_type = 'practice'.
 * Never includes pool_type = 'exam', correct_option, or answer_key in returned question DTOs!
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>
 */
function student_start_practice_attempt(int $studentId, array $input): array
{
    $courseId   = (int) ($input['course_id'] ?? 0);
    $unitId     = !empty($input['unit_id']) ? (int) $input['unit_id'] : null;
    $difficulty = strtolower(trim((string) ($input['difficulty_filter'] ?? 'all')));
    $qType      = strtolower(trim((string) ($input['question_type_filter'] ?? 'all')));
    $limit      = (int) ($input['question_count'] ?? 5);

    if (!in_array($difficulty, ['all', 'easy', 'medium', 'hard'], true)) {
        throw new InvalidArgumentException('Invalid difficulty filter.');
    }
    if (!in_array($qType, ['all', 'mcq', 'descriptive'], true)) {
        throw new InvalidArgumentException('Invalid question type filter.');
    }
    if ($limit < 1 || $limit > 20) {
        throw new InvalidArgumentException('Question count must be between 1 and 20.');
    }

    $enrolled = student_list_enrolled_courses($studentId);
    $enrolledIds = array_map(fn($c) => (int) $c['id'], $enrolled);
    if (!in_array($courseId, $enrolledIds, true)) {
        throw new RuntimeException('Access denied: You may only practice courses you are enrolled in.');
    }

    $pdo = db();
    // STRICT pool_type = 'practice' boundary — zero exam question leakage!
    $where = ["qb.course_id = ?", "qb.pool_type = 'practice'", "qb.is_active = 1", "qb.deleted_at IS NULL"];
    $params = [$courseId];

    if ($unitId !== null) {
        $uChk = $pdo->prepare('SELECT id FROM course_units WHERE id = ? AND course_id = ? LIMIT 1');
        $uChk->execute([$unitId, $courseId]);
        if (!$uChk->fetch()) {
            throw new InvalidArgumentException('Selected unit does not belong to this course.');
        }
        $where[] = 'qb.unit_id = ?';
        $params[] = $unitId;
    }
    if ($difficulty !== 'all') {
        $where[] = 'qb.difficulty = ?';
        $params[] = $difficulty;
    }
    if ($qType !== 'all') {
        $where[] = 'qb.question_type = ?';
        $params[] = $qType;
    }

    // Notice: strictly omit answer_key, correct_option, explanation before completion
    $sql = "SELECT qb.id, qb.course_id, qb.unit_id, qb.question_type, qb.bloom_level, qb.difficulty, qb.marks,
                   qb.question_text, qb.option_a, qb.option_b, qb.option_c, qb.option_d,
                   cu.unit_number, cu.unit_title, co.co_code
            FROM question_bank qb
            INNER JOIN course_units cu ON cu.id = qb.unit_id
            INNER JOIN course_outcomes co ON co.id = qb.primary_co_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY RAND()
            LIMIT {$limit}";
    $qStmt = $pdo->prepare($sql);
    $qStmt->execute($params);
    $questions = $qStmt->fetchAll();

    if (empty($questions)) {
        throw new InvalidArgumentException('No practice questions match the selected filters in this course.');
    }

    $mcqCount = count(array_filter($questions, fn($q) => $q['question_type'] === 'mcq'));
    $totalMarks = array_sum(array_map(fn($q) => (float) $q['marks'], $questions));

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $pdo->prepare(
            "INSERT INTO student_practice_attempts
                (student_id, course_id, unit_id, difficulty_filter, question_type_filter,
                 total_questions, mcq_count, mcq_correct, total_marks, scored_marks, score_pct, status, started_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, 0.00, 0.00, 'in_progress', NOW())"
        )->execute([
            $studentId, $courseId, $unitId, $difficulty, $qType,
            count($questions), $mcqCount, round($totalMarks, 2),
        ]);
        $attemptId = (int) $pdo->lastInsertId();

        // Pre-insert placeholders so only questions belonging to this attempt can be answered
        $respStmt = $pdo->prepare('INSERT INTO student_practice_responses (attempt_id, question_id, marks_awarded) VALUES (?, ?, 0.00)');
        foreach ($questions as $q) {
            $respStmt->execute([$attemptId, (int) $q['id']]);
        }

        if ($ownTx) {
            $pdo->commit();
        }
        return [
            'attempt_id' => $attemptId,
            'questions'  => $questions,
        ];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Submit answers for a practice attempt, grade MCQs instantaneously, and return explanations/hints.
 * Blocks cross-student attempts (`403`), completed re-submissions (`422`), and non-practice questions (`422`).
 *
 * @param array<int|string, mixed> $answersByQuestionId [question_id => 'A'..'D' | descriptive text]
 * @return array<string, mixed>
 */
function student_submit_practice_attempt(int $attemptId, int $studentId, array $answersByQuestionId): array
{
    $pdo = db();
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $aStmt = $pdo->prepare('SELECT * FROM student_practice_attempts WHERE id = ? FOR UPDATE');
        $aStmt->execute([$attemptId]);
        $attempt = $aStmt->fetch();
        if (!$attempt) {
            throw new RuntimeException('Practice attempt not found.');
        }
        if ((int) $attempt['student_id'] !== $studentId) {
            audit_log('CROSS_STUDENT_ACCESS_BLOCKED', 'student_practice_attempts', $attemptId, null, ['actor_student_id' => $studentId]);
            throw new RuntimeException('Access denied: You may only submit your own practice attempt.');
        }
        if ((string) $attempt['status'] === 'completed') {
            throw new InvalidArgumentException('This practice attempt has already been submitted and graded.');
        }

        $rStmt = $pdo->prepare(
            "SELECT spr.id AS resp_id, qb.id AS question_id, qb.pool_type, qb.question_type, qb.marks,
                    qb.correct_option, qb.explanation, qb.descriptive_hints, qb.question_text,
                    qb.option_a, qb.option_b, qb.option_c, qb.option_d
             FROM student_practice_responses spr
             INNER JOIN question_bank qb ON qb.id = spr.question_id
             WHERE spr.attempt_id = ?
             ORDER BY spr.id ASC"
        );
        $rStmt->execute([$attemptId]);
        $rows = $rStmt->fetchAll();
        if (empty($rows)) {
            throw new InvalidArgumentException('Practice attempt has no question items.');
        }

        $updStmt = $pdo->prepare(
            'UPDATE student_practice_responses
             SET selected_option = ?, descriptive_response = ?, is_correct = ?, marks_awarded = ?, answered_at = NOW()
             WHERE id = ?'
        );

        $mcqCount = 0;
        $mcqCorrect = 0;
        $mcqTotalMarks = 0.0;
        $scoredMarks = 0.0;
        $results = [];

        foreach ($rows as $r) {
            if ($r['pool_type'] !== 'practice') {
                throw new InvalidArgumentException('Security violation: non-practice item encountered.');
            }
            $qid = (int) $r['question_id'];
            $rawAns = trim((string) ($answersByQuestionId[$qid] ?? ''));
            $qMarks = (float) $r['marks'];

            if ($r['question_type'] === 'mcq') {
                $mcqCount++;
                $mcqTotalMarks += $qMarks;
                $sel = strtoupper($rawAns);
                if (!in_array($sel, ['A', 'B', 'C', 'D'], true)) {
                    $sel = null;
                }
                $isCorrect = ($sel !== null && $sel === (string) $r['correct_option']) ? 1 : 0;
                $awarded = $isCorrect ? $qMarks : 0.0;
                if ($isCorrect) {
                    $mcqCorrect++;
                }
                $scoredMarks += $awarded;

                $updStmt->execute([$sel, null, $isCorrect, round($awarded, 2), (int) $r['resp_id']]);
                $results[] = [
                    'question_id'     => $qid,
                    'question_type'   => 'mcq',
                    'question_text'   => $r['question_text'],
                    'selected_option' => $sel,
                    'correct_option'  => $r['correct_option'],
                    'is_correct'      => (bool) $isCorrect,
                    'marks_awarded'   => round($awarded, 2),
                    'max_marks'       => $qMarks,
                    'explanation'     => $r['explanation'],
                ];
            } else {
                // Descriptive practice response: record self-practice response & reveal hints only (never exam answer_key!)
                $updStmt->execute([null, $rawAns !== '' ? $rawAns : null, null, 0.00, (int) $r['resp_id']]);
                $results[] = [
                    'question_id'          => $qid,
                    'question_type'        => 'descriptive',
                    'question_text'        => $r['question_text'],
                    'descriptive_response' => $rawAns,
                    'descriptive_hints'    => $r['descriptive_hints'],
                    'max_marks'            => $qMarks,
                ];
            }
        }

        // Compute score_pct over gradable MCQ marks when MCQs are present
        $scorePct = $mcqTotalMarks > 0 ? round(($scoredMarks / $mcqTotalMarks) * 100.0, 2) : 0.00;
        $pdo->prepare(
            "UPDATE student_practice_attempts
             SET mcq_count = ?, mcq_correct = ?, scored_marks = ?, score_pct = ?, status = 'completed', completed_at = NOW()
             WHERE id = ?"
        )->execute([$mcqCount, $mcqCorrect, round($scoredMarks, 2), $scorePct, $attemptId]);

        if ($ownTx) {
            $pdo->commit();
        }
        return [
            'attempt_id'  => $attemptId,
            'mcq_count'   => $mcqCount,
            'mcq_correct' => $mcqCorrect,
            'scored_marks'=> round($scoredMarks, 2),
            'mcq_max'     => round($mcqTotalMarks, 2),
            'score_pct'   => $scorePct,
            'results'     => $results,
        ];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Fetch practice attempt details strictly belonging to $studentId (throws RuntimeException on cross-student access).
 *
 * @return array<string, mixed>
 */
function student_get_practice_attempt_detail(int $attemptId, int $studentId): array
{
    $pdo = db();
    $aStmt = $pdo->prepare(
        'SELECT spa.*, c.course_code, c.course_name, cu.unit_number, cu.unit_title
         FROM student_practice_attempts spa
         INNER JOIN courses c ON c.id = spa.course_id
         LEFT JOIN course_units cu ON cu.id = spa.unit_id
         WHERE spa.id = ? LIMIT 1'
    );
    $aStmt->execute([$attemptId]);
    $attempt = $aStmt->fetch();
    if (!$attempt) {
        throw new RuntimeException('Practice attempt not found.');
    }
    if ((int) $attempt['student_id'] !== $studentId) {
        audit_log('CROSS_STUDENT_ACCESS_BLOCKED', 'student_practice_attempts', $attemptId, null, ['actor_student_id' => $studentId]);
        throw new RuntimeException('Access denied: You may only inspect your own practice attempts.');
    }

    $isCompleted = ((string) $attempt['status'] === 'completed');

    // Never expose correct_option or explanation while attempt is still in_progress; never expose answer_key at all!
    $cols = "spr.id AS resp_id, spr.question_id, spr.selected_option, spr.descriptive_response, spr.is_correct, spr.marks_awarded,
             qb.question_type, qb.bloom_level, qb.difficulty, qb.marks, qb.question_text,
             qb.option_a, qb.option_b, qb.option_c, qb.option_d,
             cu.unit_number, co.co_code";
    if ($isCompleted) {
        $cols .= ", qb.correct_option, qb.explanation, qb.descriptive_hints";
    }

    $qStmt = $pdo->prepare(
        "SELECT {$cols}
         FROM student_practice_responses spr
         INNER JOIN question_bank qb ON qb.id = spr.question_id AND qb.pool_type = 'practice'
         INNER JOIN course_units cu ON cu.id = qb.unit_id
         INNER JOIN course_outcomes co ON co.id = qb.primary_co_id
         WHERE spr.attempt_id = ?
         ORDER BY spr.id ASC"
    );
    $qStmt->execute([$attemptId]);

    return [
        'attempt' => $attempt,
        'items'   => $qStmt->fetchAll(),
    ];
}

// ============================================================================
// D. PRACTICE HISTORY & MULTI-EXAM PERFORMANCE TRENDS
// ============================================================================

/**
 * List practice attempts and frequently weak units strictly for $studentId.
 *
 * @return array{attempts: array<int, array<string, mixed>>, weak_units: array<int, array<string, mixed>>}
 */
function student_get_practice_history_and_weak_units(int $studentId): array
{
    $pdo = db();
    $attStmt = $pdo->prepare(
        "SELECT spa.*, c.course_code, c.course_name, cu.unit_number, cu.unit_title
         FROM student_practice_attempts spa
         INNER JOIN courses c ON c.id = spa.course_id
         LEFT JOIN course_units cu ON cu.id = spa.unit_id
         WHERE spa.student_id = ?
         ORDER BY spa.started_at DESC, spa.id DESC"
    );
    $attStmt->execute([$studentId]);
    $attempts = $attStmt->fetchAll();

    // Aggregate incorrect MCQ accuracy per syllabus unit to identify frequently weak units
    $wuStmt = $pdo->prepare(
        "SELECT c.course_code, cu.unit_number, cu.unit_title,
                COUNT(*) AS mcq_answered,
                SUM(CASE WHEN spr.is_correct = 1 THEN 1 ELSE 0 END) AS mcq_right,
                SUM(CASE WHEN spr.is_correct = 0 THEN 1 ELSE 0 END) AS mcq_wrong
         FROM student_practice_responses spr
         INNER JOIN student_practice_attempts spa ON spa.id = spr.attempt_id
         INNER JOIN question_bank qb ON qb.id = spr.question_id AND qb.pool_type = 'practice'
         INNER JOIN courses c ON c.id = qb.course_id
         INNER JOIN course_units cu ON cu.id = qb.unit_id
         WHERE spa.student_id = ? AND spa.status = 'completed' AND qb.question_type = 'mcq' AND spr.is_correct IS NOT NULL
         GROUP BY c.course_code, cu.unit_number, cu.unit_title
         HAVING mcq_wrong > 0
         ORDER BY (SUM(CASE WHEN spr.is_correct = 0 THEN 1 ELSE 0 END) / COUNT(*)) DESC, mcq_wrong DESC"
    );
    $wuStmt->execute([$studentId]);

    return [
        'attempts'   => $attempts,
        'weak_units' => $wuStmt->fetchAll(),
    ];
}

/**
 * Compile chronological multi-exam performance trends and remedial improvement tracking for $studentId.
 *
 * @return array<string, mixed>
 */
function student_get_performance_trends(int $studentId): array
{
    $pdo = db();
    // Assessment progression strictly using evaluated rows (absent/exempted/unevaluated shown without forcing 0%)
    $tStmt = $pdo->prepare(
        "SELECT a.id AS assessment_id, a.title, a.assessment_date, c.course_code,
                COALESCE(ass.attendance_status, 'unevaluated') AS attendance_status,
                SUM(CASE WHEN sqm.evaluation_status = 'evaluated' AND sqm.marks_obtained IS NOT NULL THEN sqm.marks_obtained ELSE 0 END) AS scored,
                SUM(CASE WHEN sqm.evaluation_status = 'evaluated' AND sqm.marks_obtained IS NOT NULL THEN sqm.max_marks ELSE 0 END) AS eval_max,
                COUNT(CASE WHEN sqm.evaluation_status = 'evaluated' AND sqm.marks_obtained IS NOT NULL THEN 1 END) AS eval_cnt
         FROM assessments a
         INNER JOIN courses c ON c.id = a.course_id
         INNER JOIN student_courses sc ON sc.course_id = c.id AND sc.student_id = ? AND sc.status = 'enrolled'
         LEFT JOIN assessment_student_statuses ass ON ass.assessment_id = a.id AND ass.student_id = ?
         LEFT JOIN student_question_marks sqm ON sqm.assessment_id = a.id AND sqm.student_id = ?
         WHERE a.is_published = 1 AND a.deleted_at IS NULL
         GROUP BY a.id, a.title, a.assessment_date, c.course_code, ass.attendance_status
         ORDER BY a.assessment_date ASC, a.id ASC"
    );
    $tStmt->execute([$studentId, $studentId, $studentId]);
    $examTimeline = $tStmt->fetchAll();

    // Per-CO trajectory across assessments
    $coStmt = $pdo->prepare(
        "SELECT c.course_code, co.co_code, co.target_attainment_pct, a.id AS assessment_id, a.title AS assessment_title, a.assessment_date,
                SUM(sqm.marks_obtained) AS scored, SUM(sqm.max_marks) AS max_marks
         FROM student_question_marks sqm
         INNER JOIN assessments a ON a.id = sqm.assessment_id AND a.is_published = 1 AND a.deleted_at IS NULL
         INNER JOIN courses c ON c.id = a.course_id
         INNER JOIN question_bank qb ON qb.id = sqm.question_id
         INNER JOIN course_outcomes co ON co.id = qb.primary_co_id
         WHERE sqm.student_id = ? AND sqm.evaluation_status = 'evaluated' AND sqm.marks_obtained IS NOT NULL
         GROUP BY c.course_code, co.co_code, co.target_attainment_pct, a.id, a.title, a.assessment_date
         ORDER BY c.course_code ASC, co.co_code ASC, a.assessment_date ASC"
    );
    $coStmt->execute([$studentId]);
    $coSeries = [];
    foreach ($coStmt->fetchAll() as $row) {
        $key = $row['course_code'] . ' ' . $row['co_code'];
        $pct = (float) $row['max_marks'] > 0 ? round(((float) $row['scored'] / (float) $row['max_marks']) * 100.0, 2) : 0.0;
        $coSeries[$key]['target'] = (float) $row['target_attainment_pct'];
        $coSeries[$key]['points'][] = ['assessment' => $row['assessment_title'], 'date' => $row['assessment_date'], 'pct' => $pct];
    }

    $coComparison = [];
    foreach ($coSeries as $label => $info) {
        $pts = $info['points'];
        $first = $pts[0]['pct'];
        $last = $pts[count($pts) - 1]['pct'];
        $delta = count($pts) > 1 ? round($last - $first, 2) : null;
        $coComparison[] = [
            'co_label'   => $label,
            'target_pct' => $info['target'],
            'latest_pct' => $last,
            'points_cnt' => count($pts),
            'delta_pct'  => $delta,
            'trend'      => $delta === null ? 'Baseline' : ($delta > 0 ? 'Improved' : ($delta < 0 ? 'Declined' : 'Steady')),
        ];
    }

    $remedials = student_list_remedials($studentId);
    return [
        'exam_timeline'  => $examTimeline,
        'co_comparison'  => $coComparison,
        'remedials'      => $remedials,
    ];
}
