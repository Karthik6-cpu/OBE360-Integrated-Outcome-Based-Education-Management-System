<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/hod_service.php';
require_once __DIR__ . '/attainment_engine.php';

/**
 * OBE360 Phase 8 — Institutional Coverage Heatmap, Academic Gap Analysis & Non-Destructive What-If Simulator.
 */

/**
 * Compile institutional and per-course CO–PO coverage heatmap analytics.
 * Highlights strong, moderate, poorly covered, and unmapped POs across all courses.
 *
 * @return array<string, mixed>
 */
function hod_get_institutional_coverage_heatmap(?int $courseFilterId = null, string $categoryFilter = 'all'): array
{
    $pdo = db();
    $courses = hod_list_courses();

    $poSql = 'SELECT id, po_code, title, description, category, target_attainment_pct FROM program_outcomes WHERE is_active = 1';
    $poParams = [];
    if (in_array($categoryFilter, ['PO', 'PSO'], true)) {
        $poSql .= ' AND category = ?';
        $poParams[] = $categoryFilter;
    }
    $poSql .= ' ORDER BY category ASC, LENGTH(po_code) ASC, po_code ASC';
    $poStmt = $pdo->prepare($poSql);
    $poStmt->execute($poParams);
    $pos = $poStmt->fetchAll();

    // Load active COs and CO-PO correlations across active courses
    $coWhere = ['co.is_active = 1', 'co.deleted_at IS NULL', 'c.is_active = 1', 'c.deleted_at IS NULL'];
    $coParams = [];
    if ($courseFilterId !== null && $courseFilterId > 0) {
        $coWhere[] = 'c.id = ?';
        $coParams[] = $courseFilterId;
    }

    $coStmt = $pdo->prepare(
        'SELECT co.id AS co_id, co.course_id, co.co_code, co.description, co.bloom_level, co.target_attainment_pct,
                c.course_code, c.course_name
         FROM course_outcomes co
         INNER JOIN courses c ON c.id = co.course_id
         WHERE ' . implode(' AND ', $coWhere) . '
         ORDER BY c.course_code ASC, LENGTH(co.co_code) ASC, co.co_code ASC'
    );
    $coStmt->execute($coParams);
    $cos = $coStmt->fetchAll();

    $matrix = [];
    if (!empty($cos) && !empty($pos)) {
        $coIds = array_map(fn($r) => (int) $r['co_id'], $cos);
        $in = implode(',', array_fill(0, count($coIds), '?'));
        $mStmt = $pdo->prepare("SELECT co_id, po_id, correlation_level FROM co_po_matrix WHERE co_id IN ({$in}) AND correlation_level > 0");
        $mStmt->execute($coIds);
        foreach ($mStmt->fetchAll() as $mr) {
            $matrix[(int) $mr['co_id']][(int) $mr['po_id']] = (int) $mr['correlation_level'];
        }
    }

    // Aggregate per-PO density across filtered courses and Course x PO heatmap
    $poSummary = [];
    foreach ($pos as $po) {
        $pid = (int) $po['id'];
        $poSummary[$pid] = [
            'po_id'          => $pid,
            'po_code'        => $po['po_code'],
            'title'          => $po['title'],
            'category'       => $po['category'],
            'mapped_cos'     => 0,
            'strong_links'   => 0,
            'sum_weight'     => 0,
            'avg_weight'     => 0.0,
            'course_ids'     => [],
            'course_count'   => 0,
            'coverage_band'  => 'Unmapped',
        ];
    }

    $coursePoCells = []; // [course_id][po_id] => ['count' => int, 'sum' => int, 'avg' => float]
    $unmappedCos = [];

    foreach ($cos as $co) {
        $cid = (int) $co['course_id'];
        $coId = (int) $co['co_id'];
        $coMapped = 0;

        foreach ($pos as $po) {
            $pid = (int) $po['id'];
            $lvl = $matrix[$coId][$pid] ?? 0;
            if (!isset($coursePoCells[$cid][$pid])) {
                $coursePoCells[$cid][$pid] = ['count' => 0, 'sum' => 0, 'avg' => 0.0];
            }
            if ($lvl > 0) {
                $coMapped++;
                $coursePoCells[$cid][$pid]['count']++;
                $coursePoCells[$cid][$pid]['sum'] += $lvl;

                $poSummary[$pid]['mapped_cos']++;
                $poSummary[$pid]['sum_weight'] += $lvl;
                if ($lvl === 3) {
                    $poSummary[$pid]['strong_links']++;
                }
                $poSummary[$pid]['course_ids'][$cid] = true;
            }
        }
        if ($coMapped === 0) {
            $unmappedCos[] = $co['course_code'] . ' ' . $co['co_code'];
        }
    }

    foreach ($coursePoCells as $cid => &$poMap) {
        foreach ($poMap as $pid => &$cell) {
            $cell['avg'] = $cell['count'] > 0 ? round($cell['sum'] / $cell['count'], 2) : 0.0;
        }
    }
    unset($poMap, $cell);

    $strongPos = [];
    $poorPos = [];
    $unmappedPos = [];

    foreach ($poSummary as &$ps) {
        $ps['course_count'] = count($ps['course_ids']);
        unset($ps['course_ids']);
        $ps['avg_weight'] = $ps['mapped_cos'] > 0 ? round($ps['sum_weight'] / $ps['mapped_cos'], 2) : 0.0;

        if ($ps['mapped_cos'] === 0) {
            $ps['coverage_band'] = 'Unmapped';
            $unmappedPos[] = $ps['po_code'];
        } elseif ($ps['avg_weight'] >= 2.2 && $ps['mapped_cos'] >= 3) {
            $ps['coverage_band'] = 'Strong';
            $strongPos[] = $ps['po_code'];
        } elseif ($ps['avg_weight'] < 1.5 || $ps['mapped_cos'] <= 2) {
            $ps['coverage_band'] = 'Poor';
            $poorPos[] = $ps['po_code'];
        } else {
            $ps['coverage_band'] = 'Moderate';
        }
    }
    unset($ps);

    $filteredCourses = ($courseFilterId !== null && $courseFilterId > 0)
        ? array_values(array_filter($courses, fn($c) => (int) $c['id'] === $courseFilterId))
        : $courses;

    return [
        'courses'          => $courses,
        'filtered_courses' => $filteredCourses,
        'pos'              => $pos,
        'cos'              => $cos,
        'matrix'           => $matrix,
        'course_po_cells'  => $coursePoCells,
        'po_summary'       => array_values($poSummary),
        'strong_pos'       => $strongPos,
        'poor_pos'         => $poorPos,
        'unmapped_pos'     => $unmappedPos,
        'unmapped_cos'     => $unmappedCos,
    ];
}

/**
 * Compile institutional Academic Gap Analysis (weak COs, poorly covered/below-target POs,
 * incomplete grading gaps, remedial activity counts, and historical snapshot trends).
 *
 * @return array<string, mixed>
 */
function hod_get_academic_gap_analysis(?int $courseFilterId = null): array
{
    $pdo = db();
    $courses = hod_list_courses();
    $targetCourses = ($courseFilterId !== null && $courseFilterId > 0)
        ? array_values(array_filter($courses, fn($c) => (int) $c['id'] === $courseFilterId))
        : $courses;

    // Count active remedials per CO
    $remRows = $pdo->query(
        "SELECT co_id,
                COUNT(*) AS total_remedials,
                SUM(CASE WHEN status IN ('assigned','in_progress','overdue') THEN 1 ELSE 0 END) AS active_remedials,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_remedials
         FROM remedial_actions
         GROUP BY co_id"
    )->fetchAll();
    $remByCo = [];
    foreach ($remRows as $rr) {
        $remByCo[(int) $rr['co_id']] = $rr;
    }

    $weakCos = [];
    $allMeasuredCos = [];
    $unmeasuredCos = [];
    $incompleteWarnings = [];
    $poCourseScores = [];

    foreach ($targetCourses as $c) {
        $cid = (int) $c['id'];
        $att = obe_compute_course_attainment($cid, false, null);
        if ($att['has_incomplete_grading']) {
            foreach ($att['incomplete_warnings'] as $w) {
                $incompleteWarnings[] = $c['course_code'] . ': ' . $w;
            }
        }

        foreach ($att['co_results'] as $cr) {
            $coId = (int) $cr['co_id'];
            $rem = $remByCo[$coId] ?? ['total_remedials' => 0, 'active_remedials' => 0, 'completed_remedials' => 0];
            $entry = [
                'course_id'        => $cid,
                'course_code'      => $c['course_code'],
                'course_name'      => $c['course_name'],
                'faculty_name'     => $c['faculty_name'] ?? 'Unassigned',
                'co_id'            => $coId,
                'co_code'          => $cr['co_code'],
                'bloom_level'      => $cr['bloom_level'],
                'direct_pct'       => $cr['direct_pct'],
                'indirect_pct'     => $cr['indirect_pct'],
                'final_pct'        => $cr['final_pct'],
                'target_pct'       => $cr['target_pct'],
                'gap_pct'          => $cr['gap_pct'],
                'attainment_level' => $cr['attainment_level'],
                'unevaluated'      => $cr['students_unevaluated'],
                'active_remedials' => (int) $rem['active_remedials'],
                'total_remedials'  => (int) $rem['total_remedials'],
            ];

            if ($cr['final_pct'] === null) {
                $unmeasuredCos[] = $entry;
            } else {
                $allMeasuredCos[] = $entry;
                if ($cr['below_target'] || ((int) ($cr['attainment_level'] ?? 0) <= 1)) {
                    $weakCos[] = $entry;
                }
            }
        }

        foreach ($att['po_results'] as $pr) {
            $pid = (int) $pr['po_id'];
            if (!isset($poCourseScores[$pid])) {
                $poCourseScores[$pid] = [
                    'po_id'       => $pid,
                    'po_code'     => $pr['po_code'],
                    'title'       => $pr['title'],
                    'target_pct'  => $pr['target_pct'],
                    'values'      => [],
                    'mapped_cos'  => 0,
                ];
            }
            $poCourseScores[$pid]['mapped_cos'] += (int) $pr['mapped_co_count'];
            if ($pr['final_pct'] !== null) {
                $poCourseScores[$pid]['values'][] = (float) $pr['final_pct'];
            }
        }
    }

    // Sort weak COs by largest shortfall first
    usort($weakCos, fn($a, $b) => ($a['gap_pct'] ?? 0) <=> ($b['gap_pct'] ?? 0));

    $settings = $pdo->query("SELECT level_1_min_pct, level_2_min_pct, level_3_min_pct FROM obe_settings LIMIT 1")->fetch() ?: [];
    $poGaps = [];
    foreach ($poCourseScores as $ps) {
        $avg = !empty($ps['values']) ? round(array_sum($ps['values']) / count($ps['values']), 2) : null;
        $gap = $avg !== null ? round($avg - $ps['target_pct'], 2) : null;
        $lvl = obe_compute_nba_level($avg, $settings);

        $issue = 'On Target';
        if ($ps['mapped_cos'] === 0) {
            $issue = 'Unmapped (Coverage Gap)';
        } elseif ($avg === null) {
            $issue = 'Awaiting Assessment Data';
        } elseif ($gap < 0) {
            $issue = 'Below Target';
        } elseif ($ps['mapped_cos'] <= 2) {
            $issue = 'Low Mapping Density';
        }

        $poGaps[] = [
            'po_code'      => $ps['po_code'],
            'title'        => $ps['title'],
            'mapped_cos'   => $ps['mapped_cos'],
            'achieved_pct' => $avg,
            'target_pct'   => $ps['target_pct'],
            'gap_pct'      => $gap,
            'level'        => $lvl,
            'status'       => $issue,
        ];
    }

    // Historical attainment snapshot trends
    $snapSql = "SELECT DATE(s.calculated_at) AS snap_date, s.outcome_type,
                       ROUND(AVG(s.final_pct), 2) AS avg_final_pct,
                       COUNT(*) AS sample_count
                FROM attainment_snapshots s";
    $snapParams = [];
    if ($courseFilterId !== null && $courseFilterId > 0) {
        $snapSql .= ' WHERE s.course_id = ?';
        $snapParams[] = $courseFilterId;
    }
    $snapSql .= ' GROUP BY DATE(s.calculated_at), s.outcome_type ORDER BY snap_date ASC LIMIT 20';
    $snapStmt = $pdo->prepare($snapSql);
    $snapStmt->execute($snapParams);
    $historicalTrend = $snapStmt->fetchAll();

    return [
        'courses'             => $courses,
        'weak_cos'            => $weakCos,
        'all_measured_cos'    => $allMeasuredCos,
        'unmeasured_cos'      => $unmeasuredCos,
        'po_gaps'             => $poGaps,
        'incomplete_warnings' => $incompleteWarnings,
        'historical_trend'    => $historicalTrend,
    ];
}

/**
 * Non-destructive What-If Attainment Simulator for a single course.
 * NEVER writes to courses, course_outcomes, co_po_matrix, indirect_attainment, or attainment_snapshots.
 *
 * @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function hod_run_whatif_simulation(int $courseId, array $overrides = []): array
{
    $baseline = obe_compute_course_attainment($courseId, false, null);
    $course   = $baseline['course'];

    // Validate simulated weights & NBA Level thresholds
    $simWeightsAndLevels = validate_obe_thresholds([
        'student_pass_threshold_pct' => $overrides['student_pass_threshold_pct'] ?? $course['student_pass_threshold_pct'],
        'co_target_pct'              => $overrides['co_target_pct'] ?? $course['co_target_pct'],
        'direct_weight_pct'          => $overrides['direct_weight_pct'] ?? $course['direct_weight_pct'],
        'indirect_weight_pct'        => $overrides['indirect_weight_pct'] ?? $course['indirect_weight_pct'],
        'level_3_min_pct'            => $overrides['level_3_min_pct'] ?? $course['level_3_min_pct'],
        'level_2_min_pct'            => $overrides['level_2_min_pct'] ?? $course['level_2_min_pct'],
        'level_1_min_pct'            => $overrides['level_1_min_pct'] ?? $course['level_1_min_pct'],
    ]);

    $simDirectW   = $simWeightsAndLevels['direct_weight_pct'];
    $simIndirectW = $simWeightsAndLevels['indirect_weight_pct'];
    $coOverrides  = is_array($overrides['co_inputs'] ?? null) ? $overrides['co_inputs'] : [];
    $matOverrides = is_array($overrides['matrix'] ?? null) ? $overrides['matrix'] : [];

    // Load live CO-PO matrix as default weights
    $pdo = db();
    $pos = $pdo->query('SELECT id, po_code, title, target_attainment_pct FROM program_outcomes WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
    $matStmt = $pdo->prepare(
        'SELECT m.co_id, m.po_id, m.correlation_level
         FROM co_po_matrix m
         INNER JOIN course_outcomes co ON co.id = m.co_id
         WHERE co.course_id = ?'
    );
    $matStmt->execute([$courseId]);
    $liveMatrix = [];
    foreach ($matStmt->fetchAll() as $mr) {
        $liveMatrix[(int) $mr['co_id']][(int) $mr['po_id']] = (int) $mr['correlation_level'];
    }

    $simCoRows = [];
    $simCoMap  = [];
    $baseSum = 0.0;
    $baseCnt = 0;
    $simSum  = 0.0;
    $simCnt  = 0;

    foreach ($baseline['co_results'] as $cr) {
        $coId = (int) $cr['co_id'];
        $ov = $coOverrides[$coId] ?? [];

        // Parse hypothetical Direct % (empty => keep null/unmeasured; numeric => validate [0,100])
        if (array_key_exists('direct_pct', $ov)) {
            $rawD = trim((string) $ov['direct_pct']);
            if ($rawD === '') {
                $dPct = null;
            } elseif (!is_numeric($rawD) || (float) $rawD < 0 || (float) $rawD > 100) {
                throw new InvalidArgumentException("Invalid simulated Direct % for {$cr['co_code']} (must be 0–100).");
            } else {
                $dPct = round((float) $rawD, 2);
            }
        } else {
            $dPct = $cr['direct_pct'];
        }

        // Parse hypothetical Indirect % (empty => simulates missing indirect survey -> 100% Direct!)
        if (array_key_exists('indirect_pct', $ov)) {
            $rawI = trim((string) $ov['indirect_pct']);
            if ($rawI === '') {
                $iPct = null;
            } elseif (!is_numeric($rawI) || (float) $rawI < 0 || (float) $rawI > 100) {
                throw new InvalidArgumentException("Invalid simulated Indirect % for {$cr['co_code']} (must be 0–100).");
            } else {
                $iPct = round((float) $rawI, 2);
            }
        } else {
            $iPct = $cr['indirect_pct'];
        }

        $comb = obe_combine_direct_indirect($dPct, $iPct, $simDirectW, $simIndirectW);
        $simFinal = $comb['final_pct'];
        $simLevel = obe_compute_nba_level($simFinal, $simWeightsAndLevels);
        $baseFinal = $cr['final_pct'];

        if ($baseFinal !== null) {
            $baseSum += $baseFinal;
            $baseCnt++;
        }
        if ($simFinal !== null) {
            $simSum += $simFinal;
            $simCnt++;
        }

        $simCoMap[$coId] = $simFinal;
        $simCoRows[] = [
            'co_id'                       => $coId,
            'co_code'                     => $cr['co_code'],
            'target_pct'                  => $cr['target_pct'],
            'baseline_direct_pct'         => $cr['direct_pct'],
            'baseline_indirect_pct'       => $cr['indirect_pct'],
            'baseline_final_pct'          => $baseFinal,
            'baseline_level'              => $cr['attainment_level'],
            'sim_direct_pct'              => $dPct,
            'sim_indirect_pct'            => $iPct,
            'sim_eff_direct_weight_pct'   => $comb['effective_direct_weight_pct'],
            'sim_eff_indirect_weight_pct' => $comb['effective_indirect_weight_pct'],
            'sim_final_pct'               => $simFinal,
            'sim_level'                   => $simLevel,
            'delta_pct'                   => ($baseFinal !== null && $simFinal !== null) ? round($simFinal - $baseFinal, 2) : null,
        ];
    }

    // Recompute Weighted PO Attainment under hypothetical CO scores & optional matrix correlation overrides
    $basePoById = [];
    foreach ($baseline['po_results'] as $bp) {
        $basePoById[(int) $bp['po_id']] = $bp;
    }

    $simPoRows = [];
    $basePoSum = 0.0;
    $basePoCnt = 0;
    $simPoSum  = 0.0;
    $simPoCnt  = 0;

    foreach ($pos as $po) {
        $pid = (int) $po['id'];
        $num = 0.0;
        $den = 0;
        $mappedCnt = 0;

        foreach ($simCoRows as $scr) {
            $coId = (int) $scr['co_id'];
            if (isset($matOverrides[$coId][$pid])) {
                $corr = (int) $matOverrides[$coId][$pid];
                if ($corr < 0 || $corr > 3) {
                    throw new InvalidArgumentException('Simulated CO–PO correlation weight must be 0–3.');
                }
            } else {
                $corr = $liveMatrix[$coId][$pid] ?? 0;
            }

            if ($corr > 0) {
                $mappedCnt++;
                $coVal = $simCoMap[$coId] ?? null;
                if ($coVal !== null) {
                    $num += $coVal * $corr;
                    $den += $corr;
                }
            }
        }

        $simPoPct = $den > 0 ? round($num / $den, 2) : null;
        $simPoLvl = obe_compute_nba_level($simPoPct, $simWeightsAndLevels);
        $basePo = $basePoById[$pid] ?? ['final_pct' => null, 'attainment_level' => null];
        $basePoPct = $basePo['final_pct'];

        if ($basePoPct !== null) {
            $basePoSum += $basePoPct;
            $basePoCnt++;
        }
        if ($simPoPct !== null) {
            $simPoSum += $simPoPct;
            $simPoCnt++;
        }

        $simPoRows[] = [
            'po_id'              => $pid,
            'po_code'            => $po['po_code'],
            'title'              => $po['title'],
            'target_pct'         => (float) $po['target_attainment_pct'],
            'mapped_co_count'    => $mappedCnt,
            'baseline_final_pct' => $basePoPct,
            'baseline_level'     => $basePo['attainment_level'],
            'sim_final_pct'      => $simPoPct,
            'sim_level'          => $simPoLvl,
            'delta_pct'          => ($basePoPct !== null && $simPoPct !== null) ? round($simPoPct - $basePoPct, 2) : null,
        ];
    }

    return [
        'course'         => $course,
        'sim_config'     => $simWeightsAndLevels,
        'co_comparison'  => $simCoRows,
        'po_comparison'  => $simPoRows,
        'summary'        => [
            'baseline_avg_co' => $baseCnt > 0 ? round($baseSum / $baseCnt, 2) : null,
            'sim_avg_co'      => $simCnt > 0 ? round($simSum / $simCnt, 2) : null,
            'baseline_avg_po' => $basePoCnt > 0 ? round($basePoSum / $basePoCnt, 2) : null,
            'sim_avg_po'      => $simPoCnt > 0 ? round($simPoSum / $simPoCnt, 2) : null,
        ],
    ];
}
