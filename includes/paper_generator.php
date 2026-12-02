<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/hod_service.php';

/**
 * OBE360 Phase 6 — Constraint-Satisfaction Exam Paper Generator, Swap & Versioning Service.
 *
 * Strictly enforces:
 * - Pool isolation: ONLY pool_type = 'exam' active questions are eligible (zero practice pool leakage)
 * - Zero duplicate questions per paper
 * - Exact total_marks match (pre-flight shortfall reporting if unattainable)
 * - Immutable approved/locked/published/submitted paper revisions
 * - Non-destructive v(N+1) version branching preserving prior approved revisions intact
 * - Mandatory reasons for resubmissions and new revisions
 */

/**
 * Summarize available active Exam Pool inventory for a course.
 *
 * @return array<string, mixed>
 */
function exam_get_pool_readiness(int $courseId): array
{
    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT q.id, q.question_type, q.bloom_level, q.difficulty, q.marks, cu.unit_number, co.co_code
         FROM question_bank q
         INNER JOIN course_units cu ON cu.id = q.unit_id
         INNER JOIN course_outcomes co ON co.id = q.primary_co_id
         WHERE q.course_id = ? AND q.pool_type = 'exam' AND q.is_active = 1 AND q.deleted_at IS NULL
         ORDER BY q.question_type ASC, cu.unit_number ASC, q.id ASC"
    );
    $stmt->execute([$courseId]);
    $rows = $stmt->fetchAll();

    $mcqCount = 0;
    $descCount = 0;
    $mcqMarks = 0.0;
    $descMarks = 0.0;
    $byUnit = [];
    $byBloom = [];
    $byDiff = ['easy' => 0, 'medium' => 0, 'hard' => 0];

    foreach ($rows as $r) {
        $m = (float) $r['marks'];
        if ($r['question_type'] === 'mcq') {
            $mcqCount++;
            $mcqMarks += $m;
        } else {
            $descCount++;
            $descMarks += $m;
        }
        $u = (int) $r['unit_number'];
        $byUnit[$u] = ($byUnit[$u] ?? 0) + 1;
        $b = (string) $r['bloom_level'];
        $byBloom[$b] = ($byBloom[$b] ?? 0) + 1;
        $d = (string) $r['difficulty'];
        if (isset($byDiff[$d])) {
            $byDiff[$d]++;
        }
    }
    ksort($byUnit);
    ksort($byBloom);

    return [
        'total_exam_questions' => count($rows),
        'mcq_count'            => $mcqCount,
        'desc_count'           => $descCount,
        'mcq_total_marks'      => round($mcqMarks, 2),
        'desc_total_marks'     => round($descMarks, 2),
        'by_unit'              => $byUnit,
        'by_bloom'             => $byBloom,
        'by_difficulty'        => $byDiff,
    ];
}

/**
 * Find up to $limit distinct question combinations of size $count summing to $targetMarks.
 *
 * @param array<int, array<string, mixed>> $pool
 * @return array<int, array<int, array<string, mixed>>>
 */
function exam_find_mark_subsets(array $pool, int $count, ?float $targetMarks = null, int $limit = 160): array
{
    $n = count($pool);
    if ($count === 0) {
        return ($targetMarks === null || abs($targetMarks) < 0.001) ? [[]] : [];
    }
    if ($count < 0 || $n < $count) {
        return [];
    }

    // Sort by marks descending for fast pruning
    usort($pool, fn($a, $b) => (float) $b['marks'] <=> (float) $a['marks']);
    $marks = array_map(fn($q) => (float) $q['marks'], $pool);

    // Precompute suffix min/max achievable for exact bounds pruning
    $results = [];
    $current = [];

    $dfs = function (int $idx, int $picked, float $sum) use (&$dfs, &$pool, &$marks, $n, $count, $targetMarks, $limit, &$results, &$current): void {
        if (count($results) >= $limit) {
            return;
        }
        if ($picked === $count) {
            if ($targetMarks === null || abs($sum - $targetMarks) < 0.01) {
                $results[] = $current;
            }
            return;
        }
        $need = $count - $picked;
        if ($idx + $need > $n) {
            return;
        }

        if ($targetMarks !== null) {
            // Maximum remaining marks (sorted descending -> next $need items)
            $maxRem = 0.0;
            for ($k = 0; $k < $need; $k++) {
                $maxRem += $marks[$idx + $k];
            }
            $minRem = 0.0;
            for ($k = 0; $k < $need; $k++) {
                $minRem += $marks[$n - 1 - $k];
            }
            if ($sum + $maxRem + 0.01 < $targetMarks || $sum + $minRem - 0.01 > $targetMarks) {
                return;
            }
        }

        for ($i = $idx; $i <= $n - $need; $i++) {
            $current[] = $pool[$i];
            $dfs($i + 1, $picked + 1, $sum + $marks[$i]);
            array_pop($current);
            if (count($results) >= $limit) {
                return;
            }
        }
    };

    $dfs(0, 0, 0.0);
    return $results;
}

/**
 * Compute target-fit + unit-spread score (lower is better) for a candidate paper combination.
 *
 * @param array<int, array<string, mixed>> $partA
 * @param array<int, array<string, mixed>> $partB
 * @param array<string, mixed>             $targets
 */
function exam_score_candidate_paper(array $partA, array $partB, array $targets): float
{
    $all = array_merge($partA, $partB);
    $unitActual  = [];
    $bloomActual = [];
    $diffActual  = ['easy' => 0.0, 'medium' => 0.0, 'hard' => 0.0];

    foreach ($all as $q) {
        $m = (float) $q['marks'];
        $u = (string) $q['unit_number'];
        $b = (string) $q['bloom_level'];
        $d = (string) $q['difficulty'];
        $unitActual[$u]  = ($unitActual[$u] ?? 0.0) + $m;
        $bloomActual[$b] = ($bloomActual[$b] ?? 0.0) + $m;
        $diffActual[$d]  = ($diffActual[$d] ?? 0.0) + $m;
    }

    $penalty = 0.0;

    foreach (($targets['unit_targets'] ?? []) as $u => $tgt) {
        $t = (float) $tgt;
        if ($t > 0) {
            $penalty += abs(($unitActual[(string) $u] ?? 0.0) - $t) * 2.0;
        }
    }
    foreach (($targets['bloom_targets'] ?? []) as $b => $tgt) {
        $t = (float) $tgt;
        if ($t > 0) {
            $penalty += abs(($bloomActual[(string) $b] ?? 0.0) - $t) * 1.5;
        }
    }
    foreach (($targets['difficulty'] ?? []) as $d => $tgt) {
        $t = (float) $tgt;
        if ($t > 0) {
            $penalty += abs(($diffActual[(string) $d] ?? 0.0) - $t) * 1.2;
        }
    }

    // Encourage syllabus breadth across distinct units (small negative penalty for more unique units)
    $penalty -= count($unitActual) * 0.5;
    // Slight preference for balanced Bloom levels
    $penalty -= count($bloomActual) * 0.3;

    return $penalty;
}

/**
 * Constraint-satisfaction solver: selects balanced non-duplicate Part A & Part B questions from Exam Pool ONLY.
 *
 * @param array<string, mixed> $blueprint
 * @return array{part_a: array<int, array<string, mixed>>, part_b: array<int, array<string, mixed>>, summary: array<string, mixed>}
 */
function exam_solve_balanced_paper(int $courseId, array $blueprint): array
{
    $partACount = (int) ($blueprint['part_a_count'] ?? 0);
    $partBCount = (int) ($blueprint['part_b_count'] ?? 0);
    $totalMarks = round((float) ($blueprint['total_marks'] ?? 0), 2);
    $partAMarks = isset($blueprint['part_a_marks']) && $blueprint['part_a_marks'] !== '' ? round((float) $blueprint['part_a_marks'], 2) : null;
    $partBMarks = isset($blueprint['part_b_marks']) && $blueprint['part_b_marks'] !== '' ? round((float) $blueprint['part_b_marks'], 2) : null;

    if ($partACount < 0 || $partBCount < 0 || ($partACount + $partBCount) === 0) {
        throw new InvalidArgumentException('Specify at least one Part A MCQ or Part B Descriptive question.');
    }
    if ($totalMarks <= 0) {
        throw new InvalidArgumentException('Total marks must be greater than 0.');
    }
    if ($partAMarks !== null && $partBMarks !== null && abs(($partAMarks + $partBMarks) - $totalMarks) > 0.01) {
        throw new InvalidArgumentException("Part A ({$partAMarks}) + Part B ({$partBMarks}) marks must equal Total Marks ({$totalMarks}).");
    }

    $pdo = db();
    // Strict pool_type = 'exam' boundary
    $stmt = $pdo->prepare(
        "SELECT q.*, cu.unit_number, cu.unit_title, co.co_code
         FROM question_bank q
         INNER JOIN course_units cu ON cu.id = q.unit_id
         INNER JOIN course_outcomes co ON co.id = q.primary_co_id
         WHERE q.course_id = ? AND q.pool_type = 'exam' AND q.is_active = 1 AND q.deleted_at IS NULL
         ORDER BY cu.unit_number ASC, q.bloom_level ASC, q.id ASC"
    );
    $stmt->execute([$courseId]);
    $pool = $stmt->fetchAll();

    $mcqPool  = array_values(array_filter($pool, fn($q) => $q['question_type'] === 'mcq'));
    $descPool = array_values(array_filter($pool, fn($q) => $q['question_type'] === 'descriptive'));

    $shortfalls = [];
    if (count($mcqPool) < $partACount) {
        $shortfalls[] = "Part A requires {$partACount} active Exam Pool MCQ(s), but only " . count($mcqPool) . " exist.";
    }
    if (count($descPool) < $partBCount) {
        $shortfalls[] = "Part B requires {$partBCount} active Exam Pool Descriptive question(s), but only " . count($descPool) . " exist.";
    }
    if (!empty($shortfalls)) {
        throw new InvalidArgumentException('Exam Pool Shortfall: ' . implode(' ', $shortfalls));
    }

    // Generate candidate subsets per section
    $aSubsets = exam_find_mark_subsets($mcqPool, $partACount, $partAMarks, 120);
    if (empty($aSubsets)) {
        throw new InvalidArgumentException("Exam Pool Shortfall: Cannot select {$partACount} Exam Pool MCQ(s) totaling {$partAMarks} marks.");
    }

    // Index Part A subsets by achievable sum
    $aBySum = [];
    foreach ($aSubsets as $subA) {
        $sA = round(array_sum(array_map(fn($q) => (float) $q['marks'], $subA)), 2);
        $aBySum[number_format($sA, 2, '.', '')][] = $subA;
    }

    $bestPair  = null;
    $bestScore = PHP_FLOAT_MAX;

    foreach ($aBySum as $sumAStr => $subsA) {
        $neededB = round($totalMarks - (float) $sumAStr, 2);
        if ($neededB < 0) {
            continue;
        }
        if ($partBMarks !== null && abs($neededB - $partBMarks) > 0.01) {
            continue;
        }
        $subsB = exam_find_mark_subsets($descPool, $partBCount, $neededB, 60);
        foreach ($subsA as $subA) {
            foreach ($subsB as $subB) {
                $score = exam_score_candidate_paper($subA, $subB, $blueprint);
                if ($score < $bestScore) {
                    $bestScore = $score;
                    $bestPair  = [$subA, $subB];
                }
            }
        }
    }

    if ($bestPair === null) {
        throw new InvalidArgumentException(
            "Blueprint Shortfall: Available active Exam Pool questions cannot combine {$partACount} MCQ(s) and {$partBCount} Descriptive question(s) to match exact total {$totalMarks} marks."
        );
    }

    [$selA, $selB] = $bestPair;
    $unitSummary = [];
    $bloomSummary = [];
    $coSummary = [];
    foreach (array_merge($selA, $selB) as $q) {
        $m = (float) $q['marks'];
        $u = 'U' . $q['unit_number'];
        $b = (string) $q['bloom_level'];
        $co = (string) $q['co_code'];
        $unitSummary[$u]   = ($unitSummary[$u] ?? 0) + $m;
        $bloomSummary[$b]  = ($bloomSummary[$b] ?? 0) + $m;
        $coSummary[$co]    = ($coSummary[$co] ?? 0) + $m;
    }

    return [
        'part_a'  => $selA,
        'part_b'  => $selB,
        'summary' => [
            'unit_marks'  => $unitSummary,
            'bloom_marks' => $bloomSummary,
            'co_marks'    => $coSummary,
            'total_marks' => $totalMarks,
        ],
    ];
}

/**
 * Create a unique paper_code for a course/version cleanly within VARCHAR(50).
 */
function exam_generate_paper_code(string $courseCode, int $versionNumber = 1): string
{
    $pdo = db();
    $base = sprintf('EX-%s-%s', strtoupper($courseCode), date('Ymd'));
    for ($seq = 1; $seq <= 999; $seq++) {
        $code = substr(sprintf('%s-%03d-V%d', $base, $seq, $versionNumber), 0, 50);
        $chk = $pdo->prepare('SELECT id FROM exam_papers WHERE paper_code = ? LIMIT 1');
        $chk->execute([$code]);
        if (!$chk->fetch()) {
            return $code;
        }
    }
    return substr($base . '-' . bin2hex(random_bytes(3)) . '-V' . $versionNumber, 0, 50);
}

/**
 * Generate and save a Draft examination paper (v1) from validated blueprint parameters.
 *
 * @param array<string, mixed> $input
 */
function exam_create_generated_paper(array $input, int $actorUserId): int
{
    $courseId   = (int) ($input['course_id'] ?? 0);
    $title      = trim((string) ($input['title'] ?? ''));
    $examDate   = trim((string) ($input['exam_date'] ?? ''));
    $duration   = (int) ($input['duration_minutes'] ?? 180);
    $totalMarks = round((float) ($input['total_marks'] ?? 0), 2);
    $partACount = (int) ($input['part_a_count'] ?? 0);
    $partBCount = (int) ($input['part_b_count'] ?? 0);
    $instr      = trim((string) ($input['instructions'] ?? 'Answer all Part A questions and all Part B questions.'));

    if ($courseId <= 0) {
        throw new InvalidArgumentException('Valid course is required.');
    }
    if ($title === '' || mb_strlen($title) > 180) {
        throw new InvalidArgumentException('Paper title is required (max 180 characters).');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $examDate)) {
        throw new InvalidArgumentException('Exam date must be formatted as YYYY-MM-DD.');
    }
    if ($duration < 15 || $duration > 480) {
        throw new InvalidArgumentException('Duration must be between 15 and 480 minutes.');
    }

    $pdo = db();
    $cStmt = $pdo->prepare('SELECT * FROM courses WHERE id = ? AND is_active = 1 AND deleted_at IS NULL LIMIT 1');
    $cStmt->execute([$courseId]);
    $course = $cStmt->fetch();
    if (!$course) {
        throw new InvalidArgumentException('Selected course does not exist or is inactive.');
    }

    $unitTargets = [];
    if (is_array($input['unit_targets'] ?? null)) {
        foreach ($input['unit_targets'] as $u => $v) {
            if (is_numeric($v) && (float) $v > 0) {
                $unitTargets[(string) $u] = (float) $v;
            }
        }
    }
    $bloomTargets = [];
    if (is_array($input['bloom_targets'] ?? null)) {
        foreach ($input['bloom_targets'] as $b => $v) {
            if (is_numeric($v) && (float) $v > 0) {
                $bloomTargets[(string) $b] = (float) $v;
            }
        }
    }
    $diffTargets = [];
    if (is_array($input['difficulty'] ?? null)) {
        foreach ($input['difficulty'] as $d => $v) {
            if (is_numeric($v) && (float) $v > 0) {
                $diffTargets[(string) $d] = (float) $v;
            }
        }
    }

    $blueprint = [
        'part_a_count'  => $partACount,
        'part_b_count'  => $partBCount,
        'part_a_marks'  => $input['part_a_marks'] ?? null,
        'part_b_marks'  => $input['part_b_marks'] ?? null,
        'total_marks'   => $totalMarks,
        'unit_targets'  => $unitTargets,
        'bloom_targets' => $bloomTargets,
        'difficulty'    => $diffTargets,
    ];

    $solved = exam_solve_balanced_paper($courseId, $blueprint);
    $paperCode = exam_generate_paper_code((string) $course['course_code'], 1);

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $pdo->prepare(
            "INSERT INTO exam_papers
                (root_paper_id, parent_paper_id, paper_code, course_id, title, exam_date, duration_minutes,
                 total_marks, part_a_count, part_b_count, blueprint_config, instructions, status, version_number,
                 is_latest_version, created_by)
             VALUES (NULL, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', 1, 1, ?)"
        )->execute([
            $paperCode, $courseId, $title, $examDate, $duration,
            $totalMarks, $partACount, $partBCount, json_encode($blueprint, JSON_UNESCAPED_UNICODE), $instr, $actorUserId,
        ]);
        $paperId = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE exam_papers SET root_paper_id = ? WHERE id = ?')->execute([$paperId, $paperId]);

        $epqIns = $pdo->prepare(
            'INSERT INTO exam_paper_questions (exam_paper_id, question_id, section_name, question_number, display_order, allocated_marks)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $ord = 1;
        foreach ($solved['part_a'] as $q) {
            $epqIns->execute([$paperId, (int) $q['id'], 'Part A', 'Q' . $ord, $ord, (float) $q['marks']]);
            $ord++;
        }
        foreach ($solved['part_b'] as $q) {
            $epqIns->execute([$paperId, (int) $q['id'], 'Part B', 'Q' . $ord, $ord, (float) $q['marks']]);
            $ord++;
        }

        audit_log('PAPER_GENERATED', 'exam_papers', $paperId, null, [
            'paper_code' => $paperCode,
            'course_id'  => $courseId,
            'total_marks'=> $totalMarks,
            'questions'  => $partACount + $partBCount,
        ]);

        if ($ownTx) {
            $pdo->commit();
        }
        return $paperId;
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * List eligible non-duplicate Exam Pool replacement questions matching slot type & marks.
 *
 * @return array<int, array<string, mixed>>
 */
function exam_list_swap_candidates(int $paperId, int $slotId): array
{
    $pdo = db();
    $pStmt = $pdo->prepare('SELECT * FROM exam_papers WHERE id = ? LIMIT 1');
    $pStmt->execute([$paperId]);
    $paper = $pStmt->fetch();
    if (!$paper) {
        throw new RuntimeException('Examination paper not found.');
    }
    if (!in_array((string) $paper['status'], ['draft', 'rejected'], true)) {
        throw new InvalidArgumentException("Paper is '{$paper['status']}' and immutable; create a new version instead of editing.");
    }

    $sStmt = $pdo->prepare('SELECT * FROM exam_paper_questions WHERE id = ? AND exam_paper_id = ? LIMIT 1');
    $sStmt->execute([$slotId, $paperId]);
    $slot = $sStmt->fetch();
    if (!$slot) {
        throw new RuntimeException('Paper question slot not found.');
    }

    $expectedType = $slot['section_name'] === 'Part A' ? 'mcq' : 'descriptive';
    $cStmt = $pdo->prepare(
        "SELECT qb.id, qb.question_text, qb.bloom_level, qb.difficulty, qb.marks, cu.unit_number, co.co_code
         FROM question_bank qb
         INNER JOIN course_units cu ON cu.id = qb.unit_id
         INNER JOIN course_outcomes co ON co.id = qb.primary_co_id
         WHERE qb.course_id = ?
           AND qb.pool_type = 'exam'
           AND qb.is_active = 1
           AND qb.deleted_at IS NULL
           AND qb.question_type = ?
           AND ABS(qb.marks - ?) < 0.01
           AND qb.id NOT IN (SELECT question_id FROM exam_paper_questions WHERE exam_paper_id = ?)
         ORDER BY cu.unit_number ASC, qb.bloom_level ASC, qb.id ASC"
    );
    $cStmt->execute([(int) $paper['course_id'], $expectedType, (float) $slot['allocated_marks'], $paperId]);
    return $cStmt->fetchAll();
}

/**
 * Atomically swap a question slot on a draft/rejected paper with a constraint-matched Exam Pool item.
 *
 * @return array<string, mixed>
 */
function exam_swap_paper_question(int $paperId, int $slotId, int $newQuestionId, int $actorUserId): array
{
    $pdo = db();
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $pStmt = $pdo->prepare('SELECT * FROM exam_papers WHERE id = ? FOR UPDATE');
        $pStmt->execute([$paperId]);
        $paper = $pStmt->fetch();
        if (!$paper) {
            throw new RuntimeException('Examination paper not found.');
        }
        if (!in_array((string) $paper['status'], ['draft', 'rejected'], true)) {
            throw new InvalidArgumentException("Locked/Approved modification blocked: Paper status is '{$paper['status']}'.");
        }

        $sStmt = $pdo->prepare('SELECT * FROM exam_paper_questions WHERE id = ? AND exam_paper_id = ? FOR UPDATE');
        $sStmt->execute([$slotId, $paperId]);
        $slot = $sStmt->fetch();
        if (!$slot) {
            throw new RuntimeException('Question slot not found.');
        }

        $expectedType = $slot['section_name'] === 'Part A' ? 'mcq' : 'descriptive';
        $qStmt = $pdo->prepare(
            "SELECT * FROM question_bank
             WHERE id = ? AND course_id = ? AND pool_type = 'exam' AND is_active = 1 AND deleted_at IS NULL
             LIMIT 1"
        );
        $qStmt->execute([$newQuestionId, (int) $paper['course_id']]);
        $newQ = $qStmt->fetch();
        if (!$newQ) {
            throw new InvalidArgumentException('Replacement question must be an active Exam Pool item from this course.');
        }
        if ($newQ['question_type'] !== $expectedType) {
            throw new InvalidArgumentException("Replacement question type '{$newQ['question_type']}' does not match section {$slot['section_name']} ({$expectedType}).");
        }
        if (abs((float) $newQ['marks'] - (float) $slot['allocated_marks']) > 0.01) {
            throw new InvalidArgumentException("Replacement question marks ({$newQ['marks']}) must equal slot marks ({$slot['allocated_marks']}).");
        }

        $dup = $pdo->prepare('SELECT id FROM exam_paper_questions WHERE exam_paper_id = ? AND question_id = ? LIMIT 1');
        $dup->execute([$paperId, $newQuestionId]);
        if ($dup->fetch()) {
            throw new InvalidArgumentException('Duplicate question prevented: this question is already included in the paper.');
        }

        $oldQuestionId = (int) $slot['question_id'];
        $pdo->prepare('UPDATE exam_paper_questions SET question_id = ? WHERE id = ?')->execute([$newQuestionId, $slotId]);

        audit_log(
            'PAPER_QUESTION_SWAPPED',
            'exam_papers',
            $paperId,
            ['slot' => $slot['question_number'], 'question_id' => $oldQuestionId],
            ['slot' => $slot['question_number'], 'question_id' => $newQuestionId],
            ['question_id']
        );

        if ($ownTx) {
            $pdo->commit();
        }
        return [
            'slot_id'         => $slotId,
            'question_number' => $slot['question_number'],
            'old_question_id' => $oldQuestionId,
            'new_question_id' => $newQuestionId,
        ];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Snapshot helper for immutable exam_paper_revisions records.
 *
 * @param array<string, mixed> $paper
 */
function exam_write_paper_snapshot(int $paperId, string $snapshotEvent, string $reason, array $paper, int $actorUserId): void
{
    $pdo = db();
    $qStmt = $pdo->prepare(
        'SELECT epq.question_number, epq.section_name, epq.allocated_marks,
                qb.id AS question_id, qb.bloom_level, qb.difficulty, co.co_code, cu.unit_number
         FROM exam_paper_questions epq
         INNER JOIN question_bank qb ON qb.id = epq.question_id
         INNER JOIN course_outcomes co ON co.id = qb.primary_co_id
         INNER JOIN course_units cu ON cu.id = qb.unit_id
         WHERE epq.exam_paper_id = ?
         ORDER BY epq.display_order ASC'
    );
    $qStmt->execute([$paperId]);
    $questionsSnap = $qStmt->fetchAll();

    $pdo->prepare(
        'INSERT INTO exam_paper_revisions
            (exam_paper_id, version_number, snapshot_event, reason, paper_metadata_json, questions_snapshot_json, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $paperId,
        (int) $paper['version_number'],
        $snapshotEvent,
        $reason !== '' ? $reason : null,
        json_encode([
            'paper_code'  => $paper['paper_code'],
            'title'       => $paper['title'],
            'total_marks' => $paper['total_marks'],
            'exam_date'   => $paper['exam_date'],
            'status'      => $snapshotEvent,
        ], JSON_UNESCAPED_UNICODE),
        json_encode($questionsSnap, JSON_UNESCAPED_UNICODE),
        $actorUserId,
    ]);
}

/**
 * Execute Exam Cell paper workflow transitions (`submit`, `resubmit`, `lock`, `publish`, `create_revision`).
 *
 * @return array<string, mixed>
 */
function exam_transition_paper(int $paperId, string $action, string $reason, int $actorUserId): array
{
    $reason = trim($reason);
    $allowed = ['submit', 'resubmit', 'lock', 'publish', 'create_revision'];
    if (!in_array($action, $allowed, true)) {
        throw new InvalidArgumentException('Invalid paper workflow action.');
    }
    if (in_array($action, ['resubmit', 'create_revision'], true) && $reason === '') {
        throw new InvalidArgumentException('A mandatory reason explaining the correction or revision is required.');
    }

    $pdo = db();
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $pStmt = $pdo->prepare('SELECT * FROM exam_papers WHERE id = ? FOR UPDATE');
        $pStmt->execute([$paperId]);
        $paper = $pStmt->fetch();
        if (!$paper) {
            throw new RuntimeException('Examination paper not found.');
        }

        $status = (string) $paper['status'];

        if ($action === 'submit' || $action === 'resubmit') {
            if ($action === 'submit' && $status !== 'draft') {
                throw new InvalidArgumentException("Only 'draft' papers can be submitted (current status: '{$status}').");
            }
            if ($action === 'resubmit' && $status !== 'rejected') {
                throw new InvalidArgumentException("Only 'rejected' papers can be resubmitted (current status: '{$status}').");
            }

            // Integrity check: verify slot count and exact sum == total_marks
            $sumStmt = $pdo->prepare('SELECT COUNT(*) AS cnt, COALESCE(SUM(allocated_marks), 0) AS total FROM exam_paper_questions WHERE exam_paper_id = ?');
            $sumStmt->execute([$paperId]);
            $sumRow = $sumStmt->fetch();
            $expectedCnt = (int) $paper['part_a_count'] + (int) $paper['part_b_count'];
            if ((int) $sumRow['cnt'] !== $expectedCnt || abs((float) $sumRow['total'] - (float) $paper['total_marks']) > 0.01) {
                throw new InvalidArgumentException('Paper question totals do not match blueprint marks.');
            }

            $cmt = $reason !== '' ? $reason : 'Balanced examination paper submitted for HOD approval.';
            $paAction = $action === 'resubmit' ? 'resubmitted' : 'submitted';

            $pdo->prepare("UPDATE exam_papers SET status = 'submitted', revision_reason = COALESCE(NULLIF(?, ''), revision_reason) WHERE id = ?")
                ->execute([$action === 'resubmit' ? $cmt : '', $paperId]);

            $pdo->prepare(
                'INSERT INTO paper_approvals (exam_paper_id, version_number, reviewer_id, from_status, to_status, action, comments)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([$paperId, (int) $paper['version_number'], $actorUserId, $status, 'submitted', $paAction, $cmt]);

            exam_write_paper_snapshot($paperId, 'submitted', $cmt, $paper, $actorUserId);

            // Notify active HOD(s)
            $hodIds = $pdo->query("SELECT id FROM users WHERE role = 'hod' AND is_active = 1 AND deleted_at IS NULL")->fetchAll(PDO::FETCH_COLUMN);
            $nStmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message, category, link_url) VALUES (?, ?, ?, 'action_required', 'hod/paper_approvals.php')");
            foreach ($hodIds as $hid) {
                $nStmt->execute([(int) $hid, "Exam Paper Ready for Approval: {$paper['paper_code']}", $cmt]);
            }

            audit_log('PAPER_STATUS_CHANGED', 'exam_papers', $paperId, ['status' => $status], ['status' => 'submitted', 'reason' => $cmt], ['status']);

            if ($ownTx) {
                $pdo->commit();
            }
            return ['paper_id' => $paperId, 'status' => 'submitted'];
        }

        if ($action === 'lock') {
            if ($status !== 'approved') {
                throw new InvalidArgumentException("Only 'approved' papers can be locked (current status: '{$status}').");
            }
            $cmt = $reason !== '' ? $reason : 'Approved examination paper locked for confidential printing.';
            $pdo->prepare("UPDATE exam_papers SET status = 'locked', locked_by = ?, locked_at = NOW() WHERE id = ?")
                ->execute([$actorUserId, $paperId]);

            $pdo->prepare(
                "INSERT INTO paper_approvals (exam_paper_id, version_number, reviewer_id, from_status, to_status, action, comments)
                 VALUES (?, ?, ?, 'approved', 'locked', 'locked', ?)"
            )->execute([$paperId, (int) $paper['version_number'], $actorUserId, $cmt]);

            exam_write_paper_snapshot($paperId, 'locked', $cmt, $paper, $actorUserId);
            audit_log('PAPER_LOCKED', 'exam_papers', $paperId, ['status' => 'approved'], ['status' => 'locked'], ['status']);

            if ($ownTx) {
                $pdo->commit();
            }
            return ['paper_id' => $paperId, 'status' => 'locked'];
        }

        if ($action === 'publish') {
            if ($status !== 'locked') {
                throw new InvalidArgumentException("Only 'locked' papers can be published for assessment linkage (current status: '{$status}').");
            }
            $cmt = $reason !== '' ? $reason : 'Paper published to Faculty Portal for student evaluation.';
            $pdo->prepare("UPDATE exam_papers SET status = 'published', published_at = NOW() WHERE id = ?")
                ->execute([$paperId]);

            $pdo->prepare(
                "INSERT INTO paper_approvals (exam_paper_id, version_number, reviewer_id, from_status, to_status, action, comments)
                 VALUES (?, ?, ?, 'locked', 'published', 'published', ?)"
            )->execute([$paperId, (int) $paper['version_number'], $actorUserId, $cmt]);

            exam_write_paper_snapshot($paperId, 'published', $cmt, $paper, $actorUserId);
            audit_log('PAPER_PUBLISHED', 'exam_papers', $paperId, ['status' => 'locked'], ['status' => 'published'], ['status']);

            if ($ownTx) {
                $pdo->commit();
            }
            return ['paper_id' => $paperId, 'status' => 'published'];
        }

        // create_revision: non-destructive v(N+1) branch preserving approved v(N) completely intact
        if ($status !== 'approved') {
            throw new InvalidArgumentException("New versions can only be branched from 'approved' papers before locking (current status: '{$status}').");
        }

        $rootId = $paper['root_paper_id'] ? (int) $paper['root_paper_id'] : $paperId;
        $maxVerStmt = $pdo->prepare('SELECT MAX(version_number) FROM exam_papers WHERE root_paper_id = ? OR id = ?');
        $maxVerStmt->execute([$rootId, $rootId]);
        $nextVersion = ((int) $maxVerStmt->fetchColumn()) + 1;

        // Build clean versioned paper code
        $baseCode = preg_replace('/-V\d+$/i', '', (string) $paper['paper_code']);
        $newCode  = substr($baseCode . '-V' . $nextVersion, 0, 50);
        $cChk = $pdo->prepare('SELECT id FROM exam_papers WHERE paper_code = ? LIMIT 1');
        $cChk->execute([$newCode]);
        if ($cChk->fetch()) {
            $newCode = substr($baseCode . '-' . bin2hex(random_bytes(2)) . '-V' . $nextVersion, 0, 50);
        }

        // Mark v(N) superseded while leaving its exam_paper_questions & approved revision snapshot untouched!
        $pdo->prepare("UPDATE exam_papers SET status = 'superseded', is_latest_version = 0 WHERE id = ?")
            ->execute([$paperId]);
        exam_write_paper_snapshot($paperId, 'superseded', $reason, $paper, $actorUserId);
        $pdo->prepare(
            "INSERT INTO paper_approvals (exam_paper_id, version_number, reviewer_id, from_status, to_status, action, comments)
             VALUES (?, ?, ?, 'approved', 'superseded', 'revision_created', ?)"
        )->execute([$paperId, (int) $paper['version_number'], $actorUserId, $reason]);

        // Clone into new draft v(N+1)
        $pdo->prepare(
            "INSERT INTO exam_papers
                (root_paper_id, parent_paper_id, paper_code, course_id, title, exam_date, duration_minutes,
                 total_marks, part_a_count, part_b_count, blueprint_config, instructions, status, version_number,
                 is_latest_version, revision_reason, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', ?, 1, ?, ?)"
        )->execute([
            $rootId, $paperId, $newCode, (int) $paper['course_id'], $paper['title'], $paper['exam_date'],
            (int) $paper['duration_minutes'], (float) $paper['total_marks'], (int) $paper['part_a_count'], (int) $paper['part_b_count'],
            $paper['blueprint_config'], $paper['instructions'], $nextVersion, $reason, $actorUserId,
        ]);
        $newPaperId = (int) $pdo->lastInsertId();

        // Clone slots into new draft v(N+1)
        $origQs = $pdo->prepare('SELECT question_id, section_name, question_number, display_order, allocated_marks FROM exam_paper_questions WHERE exam_paper_id = ? ORDER BY display_order ASC');
        $origQs->execute([$paperId]);
        $cloneIns = $pdo->prepare(
            'INSERT INTO exam_paper_questions (exam_paper_id, question_id, section_name, question_number, display_order, allocated_marks)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($origQs->fetchAll() as $oq) {
            $cloneIns->execute([$newPaperId, (int) $oq['question_id'], $oq['section_name'], $oq['question_number'], (int) $oq['display_order'], (float) $oq['allocated_marks']]);
        }

        $pdo->prepare(
            "INSERT INTO paper_approvals (exam_paper_id, version_number, reviewer_id, from_status, to_status, action, comments)
             VALUES (?, ?, ?, 'approved', 'draft', 'revision_created', ?)"
        )->execute([$newPaperId, $nextVersion, $actorUserId, "Branched v{$nextVersion} from v{$paper['version_number']}: {$reason}"]);

        audit_log('PAPER_REVISION_CREATED', 'exam_papers', $newPaperId, ['parent_paper_id' => $paperId, 'parent_version' => (int) $paper['version_number']], [
            'new_paper_code' => $newCode, 'version_number' => $nextVersion, 'revision_reason' => $reason,
        ]);

        if ($ownTx) {
            $pdo->commit();
        }
        return ['paper_id' => $newPaperId, 'paper_code' => $newCode, 'version_number' => $nextVersion, 'status' => 'draft'];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Compile rich paper details including answer key, CO/Unit/Bloom coverage vs blueprint, versions & snapshots.
 *
 * @return array<string, mixed>
 */
function exam_get_full_paper_bundle(int $paperId): array
{
    $detail = hod_get_exam_paper_detail($paperId);
    $pdo = db();

    // Enrich questions with answer_key & MCQ options for official print/answer-key view
    $qStmt = $pdo->prepare(
        'SELECT epq.id AS slot_id, epq.section_name, epq.question_number, epq.display_order, epq.allocated_marks,
                qb.id AS question_id, qb.question_type, qb.bloom_level, qb.difficulty, qb.question_text,
                qb.option_a, qb.option_b, qb.option_c, qb.option_d, qb.correct_option, qb.answer_key,
                cu.unit_number, cu.unit_title, co.co_code
         FROM exam_paper_questions epq
         INNER JOIN question_bank qb ON qb.id = epq.question_id
         INNER JOIN course_units cu ON cu.id = qb.unit_id
         INNER JOIN course_outcomes co ON co.id = qb.primary_co_id
         WHERE epq.exam_paper_id = ?
         ORDER BY epq.display_order ASC'
    );
    $qStmt->execute([$paperId]);
    $richQuestions = $qStmt->fetchAll();

    $unitDist = [];
    $bloomDist = [];
    $coDist = [];
    $diffDist = [];
    foreach ($richQuestions as $rq) {
        $m = (float) $rq['allocated_marks'];
        $u = 'Unit ' . $rq['unit_number'];
        $b = (string) $rq['bloom_level'];
        $co = (string) $rq['co_code'];
        $df = ucfirst((string) $rq['difficulty']);
        $unitDist[$u]  = ($unitDist[$u] ?? 0) + $m;
        $bloomDist[$b] = ($bloomDist[$b] ?? 0) + $m;
        $coDist[$co]   = ($coDist[$co] ?? 0) + $m;
        $diffDist[$df] = ($diffDist[$df] ?? 0) + $m;
    }

    // Also pull full approval timeline & snapshots across the entire paper version family!
    $rootId = $detail['paper']['root_paper_id'] ? (int) $detail['paper']['root_paper_id'] : $paperId;
    $allVerStmt = $pdo->prepare('SELECT id FROM exam_papers WHERE root_paper_id = ? OR id = ?');
    $allVerStmt->execute([$rootId, $rootId]);
    $verIds = array_map(fn($r) => (int) $r['id'], $allVerStmt->fetchAll());
    $allApprovals = [];
    $allSnapshots = [];
    if (!empty($verIds)) {
        $in = implode(',', array_fill(0, count($verIds), '?'));
        $aStmt = $pdo->prepare(
            "SELECT pa.*, ep.paper_code, u.full_name AS reviewer_name, u.role AS reviewer_role
             FROM paper_approvals pa
             INNER JOIN exam_papers ep ON ep.id = pa.exam_paper_id
             INNER JOIN users u ON u.id = pa.reviewer_id
             WHERE pa.exam_paper_id IN ({$in})
             ORDER BY pa.created_at DESC, pa.id DESC"
        );
        $aStmt->execute($verIds);
        $allApprovals = $aStmt->fetchAll();

        $rStmt = $pdo->prepare(
            "SELECT epr.*, ep.paper_code, u.full_name AS created_by_name
             FROM exam_paper_revisions epr
             INNER JOIN exam_papers ep ON ep.id = epr.exam_paper_id
             INNER JOIN users u ON u.id = epr.created_by
             WHERE epr.exam_paper_id IN ({$in})
             ORDER BY epr.version_number DESC, epr.created_at DESC, epr.id DESC"
        );
        $rStmt->execute($verIds);
        $allSnapshots = $rStmt->fetchAll();
    }

    $detail['questions']      = $richQuestions;
    $detail['unit_dist']      = $unitDist;
    $detail['bloom_dist']     = $bloomDist;
    $detail['co_dist']        = $coDist;
    $detail['diff_dist']      = $diffDist;
    $detail['family_history'] = $allApprovals;
    $detail['family_snaps']   = $allSnapshots;
    return $detail;
}
