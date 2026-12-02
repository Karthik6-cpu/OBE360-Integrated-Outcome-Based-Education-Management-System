<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * OBE360 Attainment Calculation Engine (Phase 1 Methodology §3)
 *
 * Enforces:
 * - Explicit student status handling (present/evaluated vs absent vs exempted vs unevaluated)
 * - Missing marks remain NULL and are never coerced to 0
 * - Configurable direct/indirect weights with dynamic normalization (Direct never reduced to 80% when Indirect missing)
 * - Configurable per-course NBA Level 0–3 cutoffs
 * - Weighted PO attainment excluding zero-correlation CO–PO cells
 */

/**
 * Map a percentage score to NBA Attainment Level (0–3) using course cutoffs.
 *
 * @param array<string, mixed> $course
 */
function obe_compute_nba_level(?float $pct, array $course): ?int
{
    if ($pct === null) {
        return null;
    }
    $l3 = (float) ($course['level_3_min_pct'] ?? 70.0);
    $l2 = (float) ($course['level_2_min_pct'] ?? 60.0);
    $l1 = (float) ($course['level_1_min_pct'] ?? 50.0);

    if ($pct >= $l3) {
        return 3;
    }
    if ($pct >= $l2) {
        return 2;
    }
    if ($pct >= $l1) {
        return 1;
    }
    return 0;
}

/**
 * Dynamically combine Direct and Indirect CO attainment with automatic weight normalization.
 *
 * Guarantee: When Indirect is null, effective Direct weight is 100.00% and Indirect is 0.00%.
 *
 * @return array{
 *     final_pct: ?float,
 *     effective_direct_weight_pct: float,
 *     effective_indirect_weight_pct: float,
 *     mode: string
 * }
 */
function obe_combine_direct_indirect(
    ?float $directPct,
    ?float $indirectPct,
    float $configuredDirectWeight,
    float $configuredIndirectWeight
): array {
    if ($directPct !== null && $indirectPct !== null && ($configuredDirectWeight + $configuredIndirectWeight) > 0) {
        $denom = $configuredDirectWeight + $configuredIndirectWeight;
        $effD  = round(($configuredDirectWeight / $denom) * 100.0, 2);
        $effI  = round(100.0 - $effD, 2);
        $final = round((($directPct * $configuredDirectWeight) + ($indirectPct * $configuredIndirectWeight)) / $denom, 2);
        return [
            'final_pct'                     => $final,
            'effective_direct_weight_pct'   => $effD,
            'effective_indirect_weight_pct' => $effI,
            'mode'                          => 'blended',
        ];
    }

    if ($directPct !== null) {
        return [
            'final_pct'                     => round($directPct, 2),
            'effective_direct_weight_pct'   => 100.00,
            'effective_indirect_weight_pct' => 0.00,
            'mode'                          => 'direct_only_normalized',
        ];
    }

    if ($indirectPct !== null) {
        return [
            'final_pct'                     => round($indirectPct, 2),
            'effective_direct_weight_pct'   => 0.00,
            'effective_indirect_weight_pct' => 100.00,
            'mode'                          => 'indirect_only_normalized',
        ];
    }

    return [
        'final_pct'                     => null,
        'effective_direct_weight_pct'   => 0.00,
        'effective_indirect_weight_pct' => 0.00,
        'mode'                          => 'unmeasured',
    ];
}

/**
 * Compute full CO and PO attainment for a course directly from live evaluation records.
 * Optionally persists timestamped snapshots into attainment_snapshots.
 *
 * @return array<string, mixed>
 */
function obe_compute_course_attainment(int $courseId, bool $persistSnapshots = false, ?int $actorId = null): array
{
    $pdo = db();

    $cStmt = $pdo->prepare('SELECT * FROM courses WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $cStmt->execute([$courseId]);
    $course = $cStmt->fetch();
    if (!$course) {
        throw new RuntimeException('Course not found.');
    }

    $settings = $pdo->query('SELECT * FROM obe_settings LIMIT 1')->fetch() ?: [];
    $absentPolicy = (string) ($settings['absent_policy'] ?? 'exclude');
    $passThreshold = (float) ($course['student_pass_threshold_pct'] ?? 50.0);
    $directWeightCfg = (float) ($course['direct_weight_pct'] ?? 80.0);
    $indirectWeightCfg = (float) ($course['indirect_weight_pct'] ?? 20.0);

    // Enrolled students
    $stuStmt = $pdo->prepare(
        "SELECT u.id, u.full_name, u.roll_number
         FROM student_courses sc
         INNER JOIN users u ON u.id = sc.student_id
         WHERE sc.course_id = ? AND sc.status = 'enrolled' AND u.is_active = 1 AND u.deleted_at IS NULL
         ORDER BY u.roll_number ASC"
    );
    $stuStmt->execute([$courseId]);
    $enrolledStudents = $stuStmt->fetchAll();

    // Active Course Outcomes
    $coStmt = $pdo->prepare(
        'SELECT co.*, cu.unit_number, cu.unit_title
         FROM course_outcomes co
         LEFT JOIN course_units cu ON cu.id = co.unit_id
         WHERE co.course_id = ? AND co.is_active = 1 AND co.deleted_at IS NULL
         ORDER BY LENGTH(co.co_code) ASC, co.co_code ASC'
    );
    $coStmt->execute([$courseId]);
    $cos = $coStmt->fetchAll();

    // Direct published assessments for this course
    $assStmt = $pdo->prepare(
        "SELECT a.*, atype.code AS type_code, atype.name AS type_name, atype.category
         FROM assessments a
         INNER JOIN assessment_types atype ON atype.id = a.assessment_type_id
         WHERE a.course_id = ? AND a.is_published = 1 AND a.deleted_at IS NULL AND atype.category = 'direct'
         ORDER BY a.assessment_date ASC, a.id ASC"
    );
    $assStmt->execute([$courseId]);
    $assessments = $assStmt->fetchAll();

    // Prepare student statuses and CO-mapped scores per assessment
    $assessmentCoResults = []; // [assessment_id][co_id] => stats
    $studentOverallCoAcc = []; // [student_id][co_id] => ['weighted_sum' => float, 'weight_sum' => float]
    $hasIncompleteGrading = false;
    $incompleteWarnings = [];

    foreach ($assessments as $a) {
        $aid = (int) $a['id'];
        $aWeight = (float) $a['weight_in_direct_pct'];

        // Student participation statuses
        $stStmt = $pdo->prepare('SELECT student_id, attendance_status FROM assessment_student_statuses WHERE assessment_id = ?');
        $stStmt->execute([$aid]);
        $statusMap = [];
        foreach ($stStmt->fetchAll() as $stRow) {
            $statusMap[(int) $stRow['student_id']] = (string) $stRow['attendance_status'];
        }

        // Paper-linked question CO mapping vs manual assessment CO mapping
        $studentCoRaw = []; // [student_id][co_id] => ['score' => float, 'max' => float]
        $cosMeasuredInAssessment = [];

        if (!empty($a['exam_paper_id'])) {
            $qStmt = $pdo->prepare(
                'SELECT epq.id AS epq_id, epq.question_number, epq.question_id, epq.allocated_marks,
                        qcm.co_id, qcm.weight_pct
                 FROM exam_paper_questions epq
                 INNER JOIN question_co_mapping qcm ON qcm.question_id = epq.question_id
                 WHERE epq.exam_paper_id = ?'
            );
            $qStmt->execute([(int) $a['exam_paper_id']]);
            $paperQCos = $qStmt->fetchAll();

            $sqmStmt = $pdo->prepare(
                'SELECT student_id, question_number, max_marks, marks_obtained, evaluation_status
                 FROM student_question_marks
                 WHERE assessment_id = ?'
            );
            $sqmStmt->execute([$aid]);
            $sqmByStudentQ = [];
            foreach ($sqmStmt->fetchAll() as $row) {
                $sqmByStudentQ[(int) $row['student_id']][(string) $row['question_number']] = $row;
            }

            foreach ($paperQCos as $pq) {
                $coId = (int) $pq['co_id'];
                $cosMeasuredInAssessment[$coId] = true;
                $qNum = (string) $pq['question_number'];
                $wRatio = ((float) $pq['weight_pct']) / 100.0;
                $qMax = (float) $pq['allocated_marks'];

                foreach ($enrolledStudents as $stu) {
                    $sid = (int) $stu['id'];
                    $row = $sqmByStudentQ[$sid][$qNum] ?? null;
                    if ($row && $row['evaluation_status'] === 'evaluated' && $row['marks_obtained'] !== null) {
                        if (!isset($studentCoRaw[$sid][$coId])) {
                            $studentCoRaw[$sid][$coId] = ['score' => 0.0, 'max' => 0.0];
                        }
                        $studentCoRaw[$sid][$coId]['score'] += ((float) $row['marks_obtained']) * $wRatio;
                        $studentCoRaw[$sid][$coId]['max']   += ((float) $row['max_marks'] > 0 ? (float) $row['max_marks'] : $qMax) * $wRatio;
                    }
                }
            }
        } else {
            // Non-paper assessment (e.g. Lab / Assignment mapped via assessment_co_mapping)
            $acmStmt = $pdo->prepare('SELECT co_id, max_marks_for_co FROM assessment_co_mapping WHERE assessment_id = ?');
            $acmStmt->execute([$aid]);
            $acms = $acmStmt->fetchAll();

            $sqmStmt = $pdo->prepare(
                'SELECT student_id, question_number, max_marks, marks_obtained, evaluation_status
                 FROM student_question_marks
                 WHERE assessment_id = ?'
            );
            $sqmStmt->execute([$aid]);
            $sqmByStudentQ = [];
            foreach ($sqmStmt->fetchAll() as $row) {
                $sqmByStudentQ[(int) $row['student_id']][(string) $row['question_number']] = $row;
            }

            foreach ($acms as $acm) {
                $coId = (int) $acm['co_id'];
                $cosMeasuredInAssessment[$coId] = true;
                $qKey = 'CO-' . $coId;
                // Also inspect CO code or numeric keys stored in student_question_marks
                foreach ($enrolledStudents as $stu) {
                    $sid = (int) $stu['id'];
                    $matchedRow = $sqmByStudentQ[$sid][$qKey] ?? null;
                    if (!$matchedRow && !empty($sqmByStudentQ[$sid])) {
                        // Look for matching CO code label (e.g., 'CO4')
                        foreach ($cos as $coObj) {
                            if ((int) $coObj['id'] === $coId && isset($sqmByStudentQ[$sid][$coObj['co_code']])) {
                                $matchedRow = $sqmByStudentQ[$sid][$coObj['co_code']];
                                break;
                            }
                        }
                    }
                    if ($matchedRow && $matchedRow['evaluation_status'] === 'evaluated' && $matchedRow['marks_obtained'] !== null) {
                        if (!isset($studentCoRaw[$sid][$coId])) {
                            $studentCoRaw[$sid][$coId] = ['score' => 0.0, 'max' => 0.0];
                        }
                        $studentCoRaw[$sid][$coId]['score'] += (float) $matchedRow['marks_obtained'];
                        $studentCoRaw[$sid][$coId]['max']   += (float) $matchedRow['max_marks'];
                    }
                }
            }
        }

        // Aggregate student counts & Direct CO % for each CO measured by this assessment
        $assessUnevalCnt = 0;
        foreach (array_keys($cosMeasuredInAssessment) as $coId) {
            $presentEval = 0;
            $attained = 0;
            $absent = 0;
            $exempted = 0;
            $unevaluated = 0;
            $pctSum = 0.0;

            foreach ($enrolledStudents as $stu) {
                $sid = (int) $stu['id'];
                $st = $statusMap[$sid] ?? 'unevaluated';

                if ($st === 'absent') {
                    $absent++;
                    continue;
                }
                if ($st === 'exempted') {
                    $exempted++;
                    continue;
                }
                if ($st === 'unevaluated') {
                    $unevaluated++;
                    continue;
                }

                // Present: check whether student has evaluated marks for this CO
                $raw = $studentCoRaw[$sid][$coId] ?? null;
                if (!$raw || $raw['max'] <= 0) {
                    $unevaluated++;
                    continue;
                }

                $stuCoPct = ($raw['score'] / $raw['max']) * 100.0;
                $presentEval++;
                $pctSum += $stuCoPct;
                if ($stuCoPct >= $passThreshold) {
                    $attained++;
                }

                if (!isset($studentOverallCoAcc[$sid][$coId])) {
                    $studentOverallCoAcc[$sid][$coId] = ['weighted_sum' => 0.0, 'weight_sum' => 0.0];
                }
                $wForAvg = $aWeight > 0 ? $aWeight : 1.0;
                $studentOverallCoAcc[$sid][$coId]['weighted_sum'] += $stuCoPct * $wForAvg;
                $studentOverallCoAcc[$sid][$coId]['weight_sum']   += $wForAvg;
            }

            if ($unevaluated > 0) {
                $assessUnevalCnt = max($assessUnevalCnt, $unevaluated);
            }

            $denom = ($absentPolicy === 'count_not_attained')
                ? ($presentEval + $absent)
                : $presentEval;

            $directAssessPct = $denom > 0 ? round(($attained / $denom) * 100.0, 2) : null;
            $avgStudentScorePct = $presentEval > 0 ? round($pctSum / $presentEval, 2) : null;

            $assessmentCoResults[$aid][$coId] = [
                'direct_pct'          => $directAssessPct,
                'avg_student_pct'     => $avgStudentScorePct,
                'weight_pct'          => $aWeight,
                'present_evaluated'   => $presentEval,
                'attained'            => $attained,
                'absent'              => $absent,
                'exempted'            => $exempted,
                'unevaluated'         => $unevaluated,
                'eligible_denom'      => $denom,
            ];
        }

        if ($assessUnevalCnt > 0) {
            $hasIncompleteGrading = true;
            $incompleteWarnings[] = $a['title'] . " has {$assessUnevalCnt} unevaluated student(s) excluded from attainment.";
        }
    }

    // Load Indirect Attainment for this course's academic year (or latest year recorded)
    $indStmt = $pdo->prepare(
        'SELECT co_id, indirect_attainment_pct, survey_responses_count, academic_year, remarks
         FROM indirect_attainment
         WHERE course_id = ? AND academic_year = ?
         ORDER BY updated_at DESC'
    );
    $indStmt->execute([$courseId, (string) $course['academic_year']]);
    $indirectByCo = [];
    foreach ($indStmt->fetchAll() as $ir) {
        $indirectByCo[(int) $ir['co_id']] = $ir;
    }

    // Course-level CO Attainment
    $coResults = [];
    foreach ($cos as $co) {
        $coId = (int) $co['id'];
        $target = (float) $co['target_attainment_pct'];

        $dWeightedSum = 0.0;
        $dWeightTotal = 0.0;
        $sumPresentEval = 0;
        $sumAttained = 0;
        $sumAbsent = 0;
        $sumExempted = 0;
        $sumUneval = 0;
        $assessmentBreakdown = [];

        foreach ($assessments as $a) {
            $aid = (int) $a['id'];
            if (!isset($assessmentCoResults[$aid][$coId])) {
                continue;
            }
            $st = $assessmentCoResults[$aid][$coId];
            $assessmentBreakdown[] = [
                'assessment_id' => $aid,
                'title'         => $a['title'],
                'direct_pct'    => $st['direct_pct'],
                'weight_pct'    => $st['weight_pct'],
                'present'       => $st['present_evaluated'],
                'attained'      => $st['attained'],
                'absent'        => $st['absent'],
                'exempted'      => $st['exempted'],
                'unevaluated'   => $st['unevaluated'],
            ];

            if ($st['direct_pct'] !== null) {
                $w = $st['weight_pct'] > 0 ? $st['weight_pct'] : 1.0;
                $dWeightedSum += $st['direct_pct'] * $w;
                $dWeightTotal += $w;
            }
            $sumPresentEval += $st['present_evaluated'];
            $sumAttained    += $st['attained'];
            $sumAbsent      += $st['absent'];
            $sumExempted    += $st['exempted'];
            $sumUneval      += $st['unevaluated'];
        }

        $directPct = $dWeightTotal > 0 ? round($dWeightedSum / $dWeightTotal, 2) : null;
        $indirectRow = $indirectByCo[$coId] ?? null;
        $indirectPct = $indirectRow ? round((float) $indirectRow['indirect_attainment_pct'], 2) : null;

        $combined = obe_combine_direct_indirect($directPct, $indirectPct, $directWeightCfg, $indirectWeightCfg);
        $finalPct = $combined['final_pct'];
        $level    = obe_compute_nba_level($finalPct, $course);

        $coResults[] = [
            'co_id'                         => $coId,
            'co_code'                       => $co['co_code'],
            'description'                   => $co['description'],
            'bloom_level'                   => $co['bloom_level'],
            'unit_number'                   => $co['unit_number'],
            'target_pct'                    => $target,
            'direct_pct'                    => $directPct,
            'indirect_pct'                  => $indirectPct,
            'indirect_responses'            => $indirectRow ? (int) $indirectRow['survey_responses_count'] : 0,
            'effective_direct_weight_pct'   => $combined['effective_direct_weight_pct'],
            'effective_indirect_weight_pct' => $combined['effective_indirect_weight_pct'],
            'normalization_mode'            => $combined['mode'],
            'final_pct'                     => $finalPct,
            'attainment_level'              => $level,
            'gap_pct'                       => $finalPct !== null ? round($finalPct - $target, 2) : null,
            'below_target'                  => $finalPct !== null && $finalPct < $target,
            'students_present_evaluated'    => $sumPresentEval,
            'students_attained'             => $sumAttained,
            'students_absent'               => $sumAbsent,
            'students_exempted'             => $sumExempted,
            'students_unevaluated'          => $sumUneval,
            'assessment_breakdown'          => $assessmentBreakdown,
        ];
    }

    // Course-level Weighted PO Attainment (excluding correlation_level = 0)
    $poRows = $pdo->query(
        'SELECT id, po_code, title, target_attainment_pct FROM program_outcomes WHERE is_active = 1 ORDER BY id ASC'
    )->fetchAll();

    $matStmt = $pdo->prepare(
        'SELECT m.co_id, m.po_id, m.correlation_level
         FROM co_po_matrix m
         INNER JOIN course_outcomes co ON co.id = m.co_id
         WHERE co.course_id = ? AND m.correlation_level > 0'
    );
    $matStmt->execute([$courseId]);
    $matrixByPo = [];
    foreach ($matStmt->fetchAll() as $mr) {
        $matrixByPo[(int) $mr['po_id']][(int) $mr['co_id']] = (int) $mr['correlation_level'];
    }

    $coFinalMap = [];
    foreach ($coResults as $cr) {
        $coFinalMap[(int) $cr['co_id']] = $cr['final_pct'];
    }

    $poResults = [];
    foreach ($poRows as $po) {
        $poId = (int) $po['id'];
        $corrMap = $matrixByPo[$poId] ?? [];
        $num = 0.0;
        $den = 0;
        $mappedCount = count($corrMap);

        foreach ($corrMap as $coId => $corr) {
            $coFinal = $coFinalMap[$coId] ?? null;
            if ($coFinal !== null && $corr > 0) {
                $num += $coFinal * $corr;
                $den += $corr;
            }
        }

        $poPct = $den > 0 ? round($num / $den, 2) : null;
        $poLevel = obe_compute_nba_level($poPct, $course);
        $poTarget = (float) $po['target_attainment_pct'];

        $poResults[] = [
            'po_id'            => $poId,
            'po_code'          => $po['po_code'],
            'title'            => $po['title'],
            'target_pct'       => $poTarget,
            'mapped_co_count'  => $mappedCount,
            'correlation_sum'  => $den,
            'final_pct'        => $poPct,
            'attainment_level' => $poLevel,
            'gap_pct'          => $poPct !== null ? round($poPct - $poTarget, 2) : null,
        ];
    }

    // Student-level overall CO scores
    $studentMastery = [];
    foreach ($enrolledStudents as $stu) {
        $sid = (int) $stu['id'];
        $scores = [];
        foreach ($cos as $co) {
            $coId = (int) $co['id'];
            $acc = $studentOverallCoAcc[$sid][$coId] ?? null;
            $scores[$coId] = ($acc && $acc['weight_sum'] > 0)
                ? round($acc['weighted_sum'] / $acc['weight_sum'], 2)
                : null;
        }
        $studentMastery[] = [
            'student_id'  => $sid,
            'roll_number' => $stu['roll_number'],
            'full_name'   => $stu['full_name'],
            'co_scores'   => $scores,
        ];
    }

    // Persist snapshots cleanly if requested
    if ($persistSnapshots && $actorId !== null) {
        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }
        try {
            $ins = $pdo->prepare(
                'INSERT INTO attainment_snapshots
                    (course_id, assessment_id, snapshot_type, outcome_type, outcome_id,
                     direct_pct, indirect_pct, effective_direct_weight_pct, effective_indirect_weight_pct,
                     final_pct, target_pct, attainment_level,
                     students_present_evaluated, students_attained, students_absent, students_exempted, students_unevaluated,
                     calculated_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            $savedCos = 0;
            foreach ($coResults as $cr) {
                if ($cr['final_pct'] === null) {
                    continue;
                }
                $ins->execute([
                    $courseId, null, 'course_overall', 'CO', $cr['co_id'],
                    $cr['direct_pct'], $cr['indirect_pct'],
                    $cr['effective_direct_weight_pct'], $cr['effective_indirect_weight_pct'],
                    $cr['final_pct'], $cr['target_pct'], $cr['attainment_level'] ?? 0,
                    $cr['students_present_evaluated'], $cr['students_attained'],
                    $cr['students_absent'], $cr['students_exempted'], $cr['students_unevaluated'],
                    $actorId,
                ]);
                $savedCos++;
            }

            $savedPos = 0;
            foreach ($poResults as $pr) {
                if ($pr['final_pct'] === null) {
                    continue;
                }
                $ins->execute([
                    $courseId, null, 'po_overall', 'PO', $pr['po_id'],
                    null, null,
                    $directWeightCfg, $indirectWeightCfg,
                    $pr['final_pct'], $pr['target_pct'], $pr['attainment_level'] ?? 0,
                    0, 0, 0, 0, 0,
                    $actorId,
                ]);
                $savedPos++;
            }

            audit_log('ATTAINMENT_COMPUTED', 'courses', $courseId, null, [
                'course_code'    => $course['course_code'],
                'co_snapshots'   => $savedCos,
                'po_snapshots'   => $savedPos,
                'absent_policy'  => $absentPolicy,
                'incomplete_warn'=> $hasIncompleteGrading,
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

    return [
        'course'                 => $course,
        'absent_policy'          => $absentPolicy,
        'assessments'            => $assessments,
        'co_results'             => $coResults,
        'po_results'             => $poResults,
        'student_mastery'        => $studentMastery,
        'has_incomplete_grading' => $hasIncompleteGrading,
        'incomplete_warnings'    => $incompleteWarnings,
    ];
}
