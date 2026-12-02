<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Map a numeric percentage to a status badge variant.
 */
function attainment_badge_class(?float $pct, float $target = 60.0): string
{
    if ($pct === null) {
        return 'obe-badge--neutral';
    }
    if ($pct >= $target) {
        return 'obe-badge--ok';
    }
    if ($pct >= ($target - 10.0)) {
        return 'obe-badge--warn';
    }
    return 'obe-badge--err';
}

function paper_status_badge_class(string $status): string
{
    return match ($status) {
        'published'  => 'obe-badge--ok',
        'locked'     => 'obe-badge--info',
        'approved'   => 'obe-badge--ok',
        'submitted'  => 'obe-badge--warn',
        'rejected'   => 'obe-badge--err',
        default      => 'obe-badge--neutral',
    };
}

/**
 * 1. HOD Dashboard Data Provider
 *
 * @return array<string, mixed>
 */
function get_hod_dashboard_data(): array
{
    $pdo = db();

    $totalCourses  = (int) $pdo->query('SELECT COUNT(*) FROM courses WHERE is_active = 1 AND deleted_at IS NULL')->fetchColumn();
    $totalFaculty  = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'faculty' AND is_active = 1 AND deleted_at IS NULL")->fetchColumn();
    $totalStudents = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student' AND is_active = 1 AND deleted_at IS NULL")->fetchColumn();
    $totalPos      = (int) $pdo->query('SELECT COUNT(*) FROM program_outcomes WHERE is_active = 1')->fetchColumn();

    // Latest CO attainment snapshot per CO
    $coSnaps = $pdo->query(
        "SELECT s.outcome_id AS co_id, s.course_id, s.final_pct, s.target_pct, s.attainment_level
         FROM attainment_snapshots s
         INNER JOIN (
             SELECT outcome_id, MAX(id) AS max_id
             FROM attainment_snapshots
             WHERE outcome_type = 'CO'
             GROUP BY outcome_id
         ) latest ON latest.max_id = s.id"
    )->fetchAll();

    $coAttainMap = [];
    foreach ($coSnaps as $row) {
        $coAttainMap[(int) $row['co_id']] = (float) $row['final_pct'];
    }

    // Program Outcomes + Weighted PO Attainment from CO snapshots & co_po_matrix + Coverage count
    $poRows = $pdo->query(
        'SELECT po.id, po.po_code, po.title, po.target_attainment_pct
         FROM program_outcomes po
         WHERE po.is_active = 1
         ORDER BY po.id ASC'
    )->fetchAll();

    $matrixRows = $pdo->query(
        'SELECT m.po_id, m.co_id, m.correlation_level
         FROM co_po_matrix m
         INNER JOIN course_outcomes co ON co.id = m.co_id AND co.is_active = 1 AND co.deleted_at IS NULL
         WHERE m.correlation_level > 0'
    )->fetchAll();

    $poAgg = [];
    foreach ($matrixRows as $mr) {
        $pid = (int) $mr['po_id'];
        $cid = (int) $mr['co_id'];
        $w   = (int) $mr['correlation_level'];
        if (!isset($poAgg[$pid])) {
            $poAgg[$pid] = ['mapped_cos' => 0, 'strong_links' => 0, 'num' => 0.0, 'den' => 0.0];
        }
        $poAgg[$pid]['mapped_cos']++;
        if ($w === 3) {
            $poAgg[$pid]['strong_links']++;
        }
        if (isset($coAttainMap[$cid])) {
            $poAgg[$pid]['num'] += $coAttainMap[$cid] * $w;
            $poAgg[$pid]['den'] += $w;
        }
    }

    $poOverview = [];
    $poAttainSum = 0.0;
    $poMeasuredCount = 0;
    foreach ($poRows as $po) {
        $pid = (int) $po['id'];
        $agg = $poAgg[$pid] ?? ['mapped_cos' => 0, 'strong_links' => 0, 'num' => 0.0, 'den' => 0.0];
        $achieved = $agg['den'] > 0 ? round($agg['num'] / $agg['den'], 2) : null;
        if ($achieved !== null) {
            $poAttainSum += $achieved;
            $poMeasuredCount++;
        }
        $poOverview[] = [
            'po_code'      => $po['po_code'],
            'title'        => $po['title'],
            'target_pct'   => (float) $po['target_attainment_pct'],
            'achieved_pct' => $achieved,
            'mapped_cos'   => $agg['mapped_cos'],
            'strong_links' => $agg['strong_links'],
        ];
    }
    $avgPoAttainment = $poMeasuredCount > 0 ? round($poAttainSum / $poMeasuredCount, 2) : null;

    // Course-wise CO attainment comparison & courses requiring attention
    $courseRows = $pdo->query(
        'SELECT c.id, c.course_code, c.course_name, c.co_target_pct, u.full_name AS faculty_name,
                (SELECT COUNT(*) FROM course_outcomes co WHERE co.course_id = c.id AND co.is_active = 1 AND co.deleted_at IS NULL) AS co_count
         FROM courses c
         LEFT JOIN users u ON u.id = c.faculty_id
         WHERE c.is_active = 1 AND c.deleted_at IS NULL
         ORDER BY c.course_code ASC'
    )->fetchAll();

    $courseComparison = [];
    $coursesNeedingAttention = [];
    foreach ($courseRows as $c) {
        $cid = (int) $c['id'];
        $cSnaps = array_filter($coSnaps, fn($s) => (int) $s['course_id'] === $cid);
        $avgCo  = null;
        $weakCos = 0;
        if (!empty($cSnaps)) {
            $avgCo = round(array_sum(array_map(fn($s) => (float) $s['final_pct'], $cSnaps)) / count($cSnaps), 2);
            foreach ($cSnaps as $s) {
                if ((float) $s['final_pct'] < (float) $s['target_pct']) {
                    $weakCos++;
                }
            }
        }
        $row = [
            'id'           => $cid,
            'course_code'  => $c['course_code'],
            'course_name'  => $c['course_name'],
            'faculty_name' => $c['faculty_name'] ?? 'Unassigned',
            'co_count'     => (int) $c['co_count'],
            'target_pct'   => (float) $c['co_target_pct'],
            'avg_co_pct'   => $avgCo,
            'weak_cos'     => $weakCos,
        ];
        $courseComparison[] = $row;
        if ($weakCos > 0 || ($avgCo !== null && $avgCo < (float) $c['co_target_pct'])) {
            $coursesNeedingAttention[] = $row;
        }
    }

    // Outcome attainment distribution (Levels 0-3 across latest CO snapshots)
    $levelDist = [0 => 0, 1 => 0, 2 => 0, 3 => 0];
    foreach ($coSnaps as $s) {
        $lvl = max(0, min(3, (int) $s['attainment_level']));
        $levelDist[$lvl]++;
    }

    // Pending Exam Paper Approvals
    $pendingApprovals = $pdo->query(
        "SELECT ep.id, ep.paper_code, ep.title, ep.exam_date, ep.total_marks, ep.version_number, ep.status,
                c.course_code, c.course_name, u.full_name AS submitted_by
         FROM exam_papers ep
         INNER JOIN courses c ON c.id = ep.course_id
         INNER JOIN users u ON u.id = ep.created_by
         WHERE ep.status = 'submitted' AND ep.is_latest_version = 1
         ORDER BY ep.updated_at DESC"
    )->fetchAll();

    // Faculty activity summary
    $facultySummary = $pdo->query(
        "SELECT u.id, u.full_name, u.employee_id, u.last_login_at,
                (SELECT COUNT(*) FROM courses c WHERE c.faculty_id = u.id AND c.is_active = 1 AND c.deleted_at IS NULL) AS course_count,
                (SELECT COUNT(*) FROM question_bank q WHERE q.created_by = u.id AND q.is_active = 1 AND q.deleted_at IS NULL) AS question_count,
                (SELECT COUNT(*) FROM remedial_actions r WHERE r.assigned_by = u.id) AS remedial_count
         FROM users u
         WHERE u.role = 'faculty' AND u.is_active = 1 AND u.deleted_at IS NULL
         ORDER BY u.full_name ASC"
    )->fetchAll();

    // Recent academic activities
    $recentActivities = $pdo->query(
        "SELECT a.action, a.entity_type, a.created_at, u.full_name, u.role
         FROM audit_logs a
         LEFT JOIN users u ON u.id = a.user_id
         ORDER BY a.created_at DESC
         LIMIT 8"
    )->fetchAll();

    return [
        'metrics' => [
            'total_courses'      => $totalCourses,
            'total_faculty'      => $totalFaculty,
            'total_students'     => $totalStudents,
            'total_pos'          => $totalPos,
            'avg_po_attainment'  => $avgPoAttainment,
            'courses_attention'  => count($coursesNeedingAttention),
        ],
        'po_overview'          => $poOverview,
        'course_comparison'    => $courseComparison,
        'courses_attention'    => $coursesNeedingAttention,
        'level_distribution'   => $levelDist,
        'pending_approvals'    => $pendingApprovals,
        'faculty_summary'      => $facultySummary,
        'recent_activities'    => $recentActivities,
    ];
}

/**
 * 2. Admin Dashboard Data Provider
 *
 * @return array<string, mixed>
 */
function get_admin_dashboard_data(): array
{
    $pdo = db();

    $totalUsers    = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL')->fetchColumn();
    $activeUsers   = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_active = 1 AND deleted_at IS NULL')->fetchColumn();
    $inactiveUsers = $totalUsers - $activeUsers;
    $totalCourses  = (int) $pdo->query('SELECT COUNT(*) FROM courses WHERE deleted_at IS NULL')->fetchColumn();

    $roleCountsRaw = $pdo->query(
        'SELECT role, COUNT(*) AS total, SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active_cnt
         FROM users
         WHERE deleted_at IS NULL
         GROUP BY role
         ORDER BY total DESC'
    )->fetchAll();

    $courseRecords = $pdo->query(
        "SELECT c.course_code, c.course_name, c.department, c.semester, c.academic_year, c.is_active,
                u.full_name AS faculty_name,
                (SELECT COUNT(*) FROM student_courses sc WHERE sc.course_id = c.id AND sc.status = 'enrolled') AS enrolled_count
         FROM courses c
         LEFT JOIN users u ON u.id = c.faculty_id
         WHERE c.deleted_at IS NULL
         ORDER BY c.course_code ASC"
    )->fetchAll();

    $accountSummary = $pdo->query(
        'SELECT id, full_name, username, email, role, is_active, last_login_at, created_at
         FROM users
         WHERE deleted_at IS NULL
         ORDER BY COALESCE(last_login_at, created_at) DESC
         LIMIT 10'
    )->fetchAll();

    $recentAudits = $pdo->query(
        'SELECT a.id, a.action, a.entity_type, a.user_role, a.ip_address, a.created_at, u.username
         FROM audit_logs a
         LEFT JOIN users u ON u.id = a.user_id
         ORDER BY a.created_at DESC
         LIMIT 10'
    )->fetchAll();

    $obeSettings = $pdo->query('SELECT * FROM obe_settings LIMIT 1')->fetch() ?: [];

    return [
        'metrics' => [
            'total_users'    => $totalUsers,
            'active_users'   => $activeUsers,
            'inactive_users' => $inactiveUsers,
            'total_courses'  => $totalCourses,
        ],
        'role_distribution' => $roleCountsRaw,
        'course_records'    => $courseRecords,
        'account_summary'   => $accountSummary,
        'recent_audits'     => $recentAudits,
        'obe_settings'      => $obeSettings,
    ];
}

/**
 * 3. Examination Cell Dashboard Data Provider
 *
 * @return array<string, mixed>
 */
function get_exam_cell_dashboard_data(): array
{
    $pdo = db();

    $statusRows = $pdo->query(
        'SELECT status, COUNT(*) AS cnt
         FROM exam_papers
         WHERE is_latest_version = 1
         GROUP BY status'
    )->fetchAll();

    $statusMap = ['draft' => 0, 'submitted' => 0, 'approved' => 0, 'rejected' => 0, 'locked' => 0, 'published' => 0];
    $totalPapers = 0;
    foreach ($statusRows as $sr) {
        $st = (string) $sr['status'];
        $cnt = (int) $sr['cnt'];
        $statusMap[$st] = ($statusMap[$st] ?? 0) + $cnt;
        $totalPapers += $cnt;
    }

    $papers = $pdo->query(
        'SELECT ep.paper_code, ep.title, ep.exam_date, ep.duration_minutes, ep.total_marks,
                ep.part_a_count, ep.part_b_count, ep.version_number, ep.status,
                c.course_code, c.course_name, rev.full_name AS approved_by_name
         FROM exam_papers ep
         INNER JOIN courses c ON c.id = ep.course_id
         LEFT JOIN users rev ON rev.id = ep.approved_by
         WHERE ep.is_latest_version = 1
         ORDER BY ep.exam_date DESC, ep.id DESC'
    )->fetchAll();

    $assessments = $pdo->query(
        'SELECT a.title, a.assessment_date, a.max_marks, a.weight_in_direct_pct, a.is_published,
                c.course_code, c.course_name, at.name AS type_name, ep.paper_code
         FROM assessments a
         INNER JOIN courses c ON c.id = a.course_id
         INNER JOIN assessment_types at ON at.id = a.assessment_type_id
         LEFT JOIN exam_papers ep ON ep.id = a.exam_paper_id
         WHERE a.deleted_at IS NULL
         ORDER BY a.assessment_date DESC'
    )->fetchAll();

    $poolReadiness = $pdo->query(
        "SELECT c.course_code, c.course_name,
                SUM(CASE WHEN q.question_type = 'mcq' THEN 1 ELSE 0 END) AS exam_mcq,
                SUM(CASE WHEN q.question_type = 'descriptive' THEN 1 ELSE 0 END) AS exam_desc,
                COUNT(q.id) AS total_exam_q
         FROM courses c
         LEFT JOIN question_bank q ON q.course_id = c.id AND q.pool_type = 'exam' AND q.is_active = 1 AND q.deleted_at IS NULL
         WHERE c.is_active = 1 AND c.deleted_at IS NULL
         GROUP BY c.id, c.course_code, c.course_name
         ORDER BY c.course_code ASC"
    )->fetchAll();

    $recentActivity = $pdo->query(
        'SELECT pa.action, pa.from_status, pa.to_status, pa.comments, pa.version_number, pa.created_at,
                ep.paper_code, u.full_name AS actor_name
         FROM paper_approvals pa
         INNER JOIN exam_papers ep ON ep.id = pa.exam_paper_id
         INNER JOIN users u ON u.id = pa.reviewer_id
         ORDER BY pa.created_at DESC
         LIMIT 8'
    )->fetchAll();

    return [
        'metrics' => [
            'total_papers'     => $totalPapers,
            'draft_papers'     => $statusMap['draft'],
            'pending_approval' => $statusMap['submitted'],
            'approved_papers'  => $statusMap['approved'] + $statusMap['locked'],
            'published_papers' => $statusMap['published'],
        ],
        'status_map'      => $statusMap,
        'papers'          => $papers,
        'assessments'     => $assessments,
        'pool_readiness'  => $poolReadiness,
        'recent_activity' => $recentActivity,
    ];
}

/**
 * 4. Faculty Dashboard Data Provider (Strictly Scoped to Assigned Courses)
 *
 * @return array<string, mixed>
 */
function get_faculty_dashboard_data(int $facultyId): array
{
    $pdo = db();

    $stmt = $pdo->prepare(
        "SELECT c.id, c.course_code, c.course_name, c.semester, c.co_target_pct,
                (SELECT COUNT(*) FROM student_courses sc WHERE sc.course_id = c.id AND sc.status = 'enrolled') AS student_count,
                (SELECT COUNT(*) FROM course_outcomes co WHERE co.course_id = c.id AND co.is_active = 1 AND co.deleted_at IS NULL) AS co_count,
                (SELECT COUNT(*) FROM question_bank q WHERE q.course_id = c.id AND q.pool_type = 'exam' AND q.is_active = 1 AND q.deleted_at IS NULL) AS exam_q_count,
                (SELECT COUNT(*) FROM question_bank q WHERE q.course_id = c.id AND q.pool_type = 'practice' AND q.is_active = 1 AND q.deleted_at IS NULL) AS practice_q_count
         FROM courses c
         WHERE c.faculty_id = :fid AND c.is_active = 1 AND c.deleted_at IS NULL
         ORDER BY c.course_code ASC"
    );
    $stmt->execute([':fid' => $facultyId]);
    $courses = $stmt->fetchAll();

    $courseIds = array_map(fn($c) => (int) $c['id'], $courses);
    if (empty($courseIds)) {
        return [
            'metrics' => ['assigned_courses' => 0, 'total_cos' => 0, 'exam_questions' => 0, 'practice_questions' => 0, 'avg_co_attainment' => null, 'pending_remedials' => 0],
            'courses' => [],
            'co_overview' => [],
            'bloom_distribution' => [],
            'assessment_progress' => [],
            'remedial_summary' => [],
        ];
    }

    $inPlaceholders = implode(',', array_fill(0, count($courseIds), '?'));

    // CO Attainment Overview across assigned courses
    $coStmt = $pdo->prepare(
        "SELECT co.id, co.co_code, co.description, co.bloom_level, co.target_attainment_pct, c.course_code,
                (SELECT s.final_pct FROM attainment_snapshots s WHERE s.outcome_type = 'CO' AND s.outcome_id = co.id ORDER BY s.id DESC LIMIT 1) AS latest_pct
         FROM course_outcomes co
         INNER JOIN courses c ON c.id = co.course_id
         WHERE co.course_id IN ({$inPlaceholders}) AND co.is_active = 1 AND co.deleted_at IS NULL
         ORDER BY c.course_code ASC, co.co_code ASC"
    );
    $coStmt->execute($courseIds);
    $coOverview = $coStmt->fetchAll();

    // Bloom's taxonomy distribution across faculty's course question banks
    $bloomStmt = $pdo->prepare(
        "SELECT bloom_level,
                SUM(CASE WHEN pool_type = 'exam' THEN 1 ELSE 0 END) AS exam_cnt,
                SUM(CASE WHEN pool_type = 'practice' THEN 1 ELSE 0 END) AS practice_cnt
         FROM question_bank
         WHERE course_id IN ({$inPlaceholders}) AND is_active = 1 AND deleted_at IS NULL
         GROUP BY bloom_level
         ORDER BY bloom_level ASC"
    );
    $bloomStmt->execute($courseIds);
    $bloomDist = $bloomStmt->fetchAll();

    // Assessment & grading progress
    $assessStmt = $pdo->prepare(
        "SELECT a.id, a.title, a.assessment_date, a.max_marks, c.course_code,
                SUM(CASE WHEN ass.attendance_status = 'present' THEN 1 ELSE 0 END) AS present_cnt,
                SUM(CASE WHEN ass.attendance_status = 'absent' THEN 1 ELSE 0 END) AS absent_cnt,
                SUM(CASE WHEN ass.attendance_status = 'exempted' THEN 1 ELSE 0 END) AS exempted_cnt,
                SUM(CASE WHEN ass.attendance_status = 'unevaluated' THEN 1 ELSE 0 END) AS unevaluated_cnt
         FROM assessments a
         INNER JOIN courses c ON c.id = a.course_id
         LEFT JOIN assessment_student_statuses ass ON ass.assessment_id = a.id
         WHERE a.course_id IN ({$inPlaceholders}) AND a.deleted_at IS NULL
         GROUP BY a.id, a.title, a.assessment_date, a.max_marks, c.course_code
         ORDER BY a.assessment_date DESC"
    );
    $assessStmt->execute($courseIds);
    $assessProgress = $assessStmt->fetchAll();

    // Remedial actions summary
    $remStmt = $pdo->prepare(
        "SELECT r.id, r.title, r.status, r.deadline, r.baseline_co_pct, c.course_code, co.co_code, u.full_name AS student_name, u.roll_number
         FROM remedial_actions r
         INNER JOIN courses c ON c.id = r.course_id
         INNER JOIN course_outcomes co ON co.id = r.co_id
         INNER JOIN users u ON u.id = r.student_id
         WHERE r.course_id IN ({$inPlaceholders})
         ORDER BY r.deadline ASC"
    );
    $remStmt->execute($courseIds);
    $remedials = $remStmt->fetchAll();

    $totalCos = array_sum(array_map(fn($c) => (int) $c['co_count'], $courses));
    $examQ    = array_sum(array_map(fn($c) => (int) $c['exam_q_count'], $courses));
    $pracQ    = array_sum(array_map(fn($c) => (int) $c['practice_q_count'], $courses));

    $measured = array_values(array_filter($coOverview, fn($r) => $r['latest_pct'] !== null));
    $avgCo    = !empty($measured)
        ? round(array_sum(array_map(fn($r) => (float) $r['latest_pct'], $measured)) / count($measured), 2)
        : null;

    $pendingRemedials = count(array_filter($remedials, fn($r) => in_array($r['status'], ['assigned', 'in_progress', 'overdue'], true)));

    return [
        'metrics' => [
            'assigned_courses'   => count($courses),
            'total_cos'          => $totalCos,
            'exam_questions'     => $examQ,
            'practice_questions' => $pracQ,
            'avg_co_attainment'  => $avgCo,
            'pending_remedials'  => $pendingRemedials,
        ],
        'courses'             => $courses,
        'co_overview'         => $coOverview,
        'bloom_distribution'  => $bloomDist,
        'assessment_progress' => $assessProgress,
        'remedial_summary'    => $remedials,
    ];
}

/**
 * 5. Student Dashboard Data Provider (Strictly Scoped to Authenticated Student)
 *
 * @return array<string, mixed>
 */
function get_student_dashboard_data(int $studentId): array
{
    $pdo = db();

    // Enrolled courses
    $cStmt = $pdo->prepare(
        "SELECT c.id, c.course_code, c.course_name, c.credits, c.semester, u.full_name AS faculty_name
         FROM student_courses sc
         INNER JOIN courses c ON c.id = sc.course_id
         LEFT JOIN users u ON u.id = c.faculty_id
         WHERE sc.student_id = :sid AND sc.status = 'enrolled' AND c.deleted_at IS NULL
         ORDER BY c.course_code ASC"
    );
    $cStmt->execute([':sid' => $studentId]);
    $enrolledCourses = $cStmt->fetchAll();

    // Evaluated question marks (strictly evaluation_status = 'evaluated' — never coerce absent/unevaluated to 0)
    $mStmt = $pdo->prepare(
        "SELECT sqm.marks_obtained, sqm.max_marks, sqm.evaluation_status,
                co.co_code, co.target_attainment_pct, c.course_code,
                cu.unit_number, cu.unit_title, q.bloom_level
         FROM student_question_marks sqm
         INNER JOIN assessments a ON a.id = sqm.assessment_id AND a.is_published = 1 AND a.deleted_at IS NULL
         INNER JOIN courses c ON c.id = a.course_id
         LEFT JOIN question_bank q ON q.id = sqm.question_id
         LEFT JOIN question_co_mapping qcm ON qcm.question_id = q.id
         LEFT JOIN course_outcomes co ON co.id = COALESCE(qcm.co_id, q.primary_co_id)
         LEFT JOIN course_units cu ON cu.id = q.unit_id
         WHERE sqm.student_id = :sid AND sqm.evaluation_status = 'evaluated' AND sqm.marks_obtained IS NOT NULL"
    );
    $mStmt->execute([':sid' => $studentId]);
    $evalRows = $mStmt->fetchAll();

    $totalScored = 0.0;
    $totalMax    = 0.0;
    $coStats     = [];
    $unitStats   = [];
    $bloomStats  = [];

    foreach ($evalRows as $r) {
        $obt = (float) $r['marks_obtained'];
        $max = (float) $r['max_marks'];
        $totalScored += $obt;
        $totalMax    += $max;

        if (!empty($r['co_code'])) {
            $k = $r['course_code'] . ' ' . $r['co_code'];
            if (!isset($coStats[$k])) {
                $coStats[$k] = ['label' => $k, 'target' => (float) $r['target_attainment_pct'], 'obt' => 0.0, 'max' => 0.0];
            }
            $coStats[$k]['obt'] += $obt;
            $coStats[$k]['max'] += $max;
        }

        if (!empty($r['unit_number'])) {
            $uk = 'Unit ' . $r['unit_number'];
            if (!isset($unitStats[$uk])) {
                $unitStats[$uk] = ['label' => $uk . ': ' . $r['unit_title'], 'short' => $uk, 'obt' => 0.0, 'max' => 0.0];
            }
            $unitStats[$uk]['obt'] += $obt;
            $unitStats[$uk]['max'] += $max;
        }

        if (!empty($r['bloom_level'])) {
            $bk = (string) $r['bloom_level'];
            if (!isset($bloomStats[$bk])) {
                $bloomStats[$bk] = ['level' => $bk, 'obt' => 0.0, 'max' => 0.0];
            }
            $bloomStats[$bk]['obt'] += $obt;
            $bloomStats[$bk]['max'] += $max;
        }
    }

    $overallPct = $totalMax > 0 ? round(($totalScored / $totalMax) * 100, 2) : null;

    $coAttainment = [];
    foreach ($coStats as $item) {
        $pct = $item['max'] > 0 ? round(($item['obt'] / $item['max']) * 100, 2) : null;
        $coAttainment[] = ['label' => $item['label'], 'pct' => $pct, 'target' => $item['target']];
    }

    $unitPerformance = [];
    foreach ($unitStats as $item) {
        $unitPerformance[] = [
            'label' => $item['label'],
            'short' => $item['short'],
            'pct'   => $item['max'] > 0 ? round(($item['obt'] / $item['max']) * 100, 2) : 0.0,
        ];
    }

    ksort($bloomStats);
    $bloomPerformance = [];
    foreach ($bloomStats as $item) {
        $bloomPerformance[] = [
            'level' => $item['level'],
            'pct'   => $item['max'] > 0 ? round(($item['obt'] / $item['max']) * 100, 2) : 0.0,
        ];
    }

    // Recent examination results (explicitly respecting attendance_status: present/absent/exempted/unevaluated)
    $resStmt = $pdo->prepare(
        "SELECT a.title, a.assessment_date, a.max_marks, c.course_code, c.course_name,
                COALESCE(ass.attendance_status, 'unevaluated') AS attendance_status,
                SUM(CASE WHEN sqm.evaluation_status = 'evaluated' THEN sqm.marks_obtained ELSE 0 END) AS scored_marks,
                SUM(CASE WHEN sqm.evaluation_status = 'evaluated' THEN sqm.max_marks ELSE 0 END) AS evaluated_max,
                COUNT(CASE WHEN sqm.evaluation_status = 'evaluated' THEN 1 END) AS evaluated_q_count
         FROM assessments a
         INNER JOIN courses c ON c.id = a.course_id
         INNER JOIN student_courses sc ON sc.course_id = c.id AND sc.student_id = :sid_sc AND sc.status = 'enrolled'
         LEFT JOIN assessment_student_statuses ass ON ass.assessment_id = a.id AND ass.student_id = :sid_ass
         LEFT JOIN student_question_marks sqm ON sqm.assessment_id = a.id AND sqm.student_id = :sid_sqm
         WHERE a.is_published = 1 AND a.deleted_at IS NULL
         GROUP BY a.id, a.title, a.assessment_date, a.max_marks, c.course_code, c.course_name, ass.attendance_status
         ORDER BY a.assessment_date DESC"
    );
    $resStmt->execute([':sid_sc' => $studentId, ':sid_ass' => $studentId, ':sid_sqm' => $studentId]);
    $recentResults = $resStmt->fetchAll();

    // Remedial actions assigned strictly to this student
    $remStmt = $pdo->prepare(
        "SELECT r.title, r.description, r.resource_title, r.resource_url, r.baseline_co_pct, r.deadline, r.status,
                c.course_code, co.co_code
         FROM remedial_actions r
         INNER JOIN courses c ON c.id = r.course_id
         INNER JOIN course_outcomes co ON co.id = r.co_id
         WHERE r.student_id = :sid
         ORDER BY r.deadline ASC"
    );
    $remStmt->execute([':sid' => $studentId]);
    $remedials = $remStmt->fetchAll();

    // Practice history strictly for this student
    $pracStmt = $pdo->prepare(
        "SELECT spa.id, spa.total_questions, spa.mcq_count, spa.mcq_correct, spa.score_pct, spa.status, spa.started_at,
                c.course_code, cu.unit_number, cu.unit_title
         FROM student_practice_attempts spa
         INNER JOIN courses c ON c.id = spa.course_id
         LEFT JOIN course_units cu ON cu.id = spa.unit_id
         WHERE spa.student_id = :sid
         ORDER BY spa.started_at DESC
         LIMIT 8"
    );
    $pracStmt->execute([':sid' => $studentId]);
    $practiceHistory = $pracStmt->fetchAll();

    $pendingRemedials = count(array_filter($remedials, fn($r) => in_array($r['status'], ['assigned', 'in_progress', 'overdue'], true)));

    return [
        'metrics' => [
            'enrolled_courses'   => count($enrolledCourses),
            'overall_pct'        => $overallPct,
            'measured_cos'       => count($coAttainment),
            'pending_remedials'  => $pendingRemedials,
            'practice_attempts'  => count($practiceHistory),
        ],
        'enrolled_courses'  => $enrolledCourses,
        'co_attainment'     => $coAttainment,
        'unit_performance'  => $unitPerformance,
        'bloom_performance' => $bloomPerformance,
        'recent_results'    => $recentResults,
        'remedials'         => $remedials,
        'practice_history'  => $practiceHistory,
    ];
}
