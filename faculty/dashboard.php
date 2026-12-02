<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_data.php';

$user        = require_role(['faculty']);
$pageTitle   = 'Faculty Dashboard';
$activeNav   = 'dashboard';
$breadcrumbs = [['label' => 'Faculty Portal'], ['label' => 'Dashboard']];
$data        = get_faculty_dashboard_data((int) $user['id']);
$m           = $data['metrics'];

$coLabels   = [];
$coAchieved = [];
$coTargets  = [];
foreach ($data['co_overview'] as $co) {
    $coLabels[]   = $co['course_code'] . ' ' . $co['co_code'];
    $coAchieved[] = $co['latest_pct'] !== null ? (float) $co['latest_pct'] : 0;
    $coTargets[]  = (float) $co['target_attainment_pct'];
}

$bloomLabels   = [];
$bloomExam     = [];
$bloomPractice = [];
foreach ($data['bloom_distribution'] as $bd) {
    $bloomLabels[]   = $bd['bloom_level'];
    $bloomExam[]     = (int) $bd['exam_cnt'];
    $bloomPractice[] = (int) $bd['practice_cnt'];
}

$chartsConfig = [
    'facultyCoChart' => [
        'type'      => 'bar',
        'isPercent' => true,
        'yMax'      => 100,
        'data'      => [
            'labels'   => $coLabels,
            'datasets' => [
                ['label' => 'Achieved %', 'data' => $coAchieved, 'backgroundColor' => '#4F46E5', 'borderRadius' => 5],
                ['label' => 'Target %',   'data' => $coTargets,  'backgroundColor' => '#CBD5E1', 'borderRadius' => 5],
            ],
        ],
    ],
    'facultyBloomChart' => [
        'type' => 'bar',
        'data' => [
            'labels'   => $bloomLabels,
            'datasets' => [
                ['label' => 'Exam Pool',     'data' => $bloomExam,     'backgroundColor' => '#0F172A', 'borderRadius' => 5],
                ['label' => 'Practice Pool', 'data' => $bloomPractice, 'backgroundColor' => '#0D9488', 'borderRadius' => 5],
            ],
        ],
    ],
];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Faculty Academic Workspace</h1>
        <p>Scoped strictly to courses assigned to <?= e($user['full_name']) ?>.</p>
    </div>
    <div class="page-actions">
        <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('faculty/upload_marks.php')) ?>">
            <?= obe_icon('upload', 16) ?>
            <span>Marks &amp; Statuses</span>
        </a>
        <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('faculty/remedial_plan.php')) ?>">
            <?= obe_icon('clipboard', 16) ?>
            <span>Remedials (<?= e((string) $m['pending_remedials']) ?>)</span>
        </a>
        <a class="obe-btn" href="<?= e(app_url('faculty/attainment.php')) ?>">
            <?= obe_icon('chart', 16) ?>
            <span>Attainment Engine</span>
        </a>
    </div>
</section>

<section class="kpi-grid" aria-label="Faculty KPIs">
    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Assigned Courses</span>
            <span class="kpi-icon"><?= obe_icon('book', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['assigned_courses']) ?></div>
        <div class="kpi-foot"><span>Active semester allocation</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Course Outcomes</span>
            <span class="kpi-icon kpi-icon--teal"><?= obe_icon('target', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['total_cos']) ?></div>
        <div class="kpi-foot"><span>Configured across courses</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Exam Pool Questions</span>
            <span class="kpi-icon"><?= obe_icon('shield', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['exam_questions']) ?></div>
        <div class="kpi-foot"><span>Restricted exam repository</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Practice Pool Questions</span>
            <span class="kpi-icon kpi-icon--teal"><?= obe_icon('layers', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['practice_questions']) ?></div>
        <div class="kpi-foot"><span>Available for student practice</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Avg CO Attainment</span>
            <span class="kpi-icon kpi-icon--emerald"><?= obe_icon('trending', 18) ?></span>
        </div>
        <div class="kpi-value"><?= $m['avg_co_attainment'] !== null ? e(number_format((float) $m['avg_co_attainment'], 1) . '%') : 'N/A' ?></div>
        <div class="kpi-foot"><span>Across measured outcomes</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Pending Remedials</span>
            <span class="kpi-icon <?= $m['pending_remedials'] > 0 ? 'kpi-icon--amber' : 'kpi-icon--emerald' ?>"><?= obe_icon('alert', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['pending_remedials']) ?></div>
        <div class="kpi-foot"><span>Active student interventions</span></div>
    </article>
</section>

<section id="sec-attainment" class="dash-grid">
    <article class="obe-card col-7">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">CO Attainment Overview</h2>
                <p class="obe-card-sub">Measured attainment vs target per Course Outcome (unassessed COs shown at 0%)</p>
            </div>
        </div>
        <div class="obe-card-body">
            <?php if (empty($data['co_overview'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No COs defined for your assigned courses</div></div>
            <?php else: ?>
                <div class="obe-chart-box"><canvas id="facultyCoChart"></canvas></div>
            <?php endif; ?>
        </div>
    </article>

    <article class="obe-card col-5">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Question Bank by Bloom's Level</h2>
                <p class="obe-card-sub">Exam vs Practice question distribution (L1&ndash;L6)</p>
            </div>
        </div>
        <div class="obe-card-body">
            <?php if (empty($data['bloom_distribution'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No questions authored yet</div></div>
            <?php else: ?>
                <div class="obe-chart-box"><canvas id="facultyBloomChart"></canvas></div>
            <?php endif; ?>
        </div>
    </article>
</section>

<section class="dash-grid">
    <article id="sec-courses" class="obe-card col-6">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Assigned Courses</h2>
                <p class="obe-card-sub">Enrollment, CO count, and dual-pool question counts</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($data['courses'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No courses assigned</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead>
                            <tr>
                                <th>Course</th>
                                <th class="is-num">Students</th>
                                <th class="is-num">COs</th>
                                <th class="is-num">Exam Qs</th>
                                <th class="is-num">Practice Qs</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data['courses'] as $c): ?>
                                <tr>
                                    <td><strong><?= e($c['course_code']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($c['course_name']) ?></div></td>
                                    <td class="is-num"><?= e((string) $c['student_count']) ?></td>
                                    <td class="is-num"><?= e((string) $c['co_count']) ?></td>
                                    <td class="is-num"><?= e((string) $c['exam_q_count']) ?></td>
                                    <td class="is-num"><?= e((string) $c['practice_q_count']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </article>

    <article class="obe-card col-6">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Assessment &amp; Evaluation Progress</h2>
                <p class="obe-card-sub">Explicit attendance &amp; grading status counts</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($data['assessment_progress'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No assessments created yet</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead>
                            <tr>
                                <th>Assessment</th>
                                <th>Course</th>
                                <th class="is-num">Present</th>
                                <th class="is-num">Absent</th>
                                <th class="is-num">Unevaluated</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data['assessment_progress'] as $ap): ?>
                                <tr>
                                    <td><strong><?= e($ap['title']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e(date('d M Y', strtotime((string) $ap['assessment_date']))) ?></div></td>
                                    <td><?= e($ap['course_code']) ?></td>
                                    <td class="is-num"><span class="obe-badge obe-badge--ok"><?= e((string) $ap['present_cnt']) ?></span></td>
                                    <td class="is-num"><span class="obe-badge obe-badge--warn"><?= e((string) $ap['absent_cnt']) ?></span></td>
                                    <td class="is-num"><span class="obe-badge obe-badge--neutral"><?= e((string) $ap['unevaluated_cnt']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </article>

    <article id="sec-remedial" class="obe-card col-12">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Remedial Action Summary</h2>
                <p class="obe-card-sub">Student interventions triggered for below-target COs</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($data['remedial_summary'])): ?>
                <div class="obe-empty">
                    <div class="obe-empty-icon"><?= obe_icon('check-circle', 20) ?></div>
                    <div class="obe-empty-title">No remedial tasks assigned</div>
                    <div class="obe-text-xs">All measured COs in your assigned courses are meeting targets or awaiting evaluation.</div>
                </div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Course &amp; CO</th>
                                <th>Remedial Activity</th>
                                <th class="is-num">Baseline %</th>
                                <th>Deadline</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data['remedial_summary'] as $rem): ?>
                                <tr>
                                    <td><strong><?= e($rem['student_name']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($rem['roll_number']) ?></div></td>
                                    <td><strong><?= e($rem['course_code']) ?></strong> &middot; <?= e($rem['co_code']) ?></td>
                                    <td><?= e($rem['title']) ?></td>
                                    <td class="is-num"><?= $rem['baseline_co_pct'] !== null ? e(number_format((float) $rem['baseline_co_pct'], 1) . '%') : 'N/A' ?></td>
                                    <td><?= e(date('d M Y', strtotime((string) $rem['deadline']))) ?></td>
                                    <td><span class="obe-badge <?= $rem['status'] === 'completed' ? 'obe-badge--ok' : ($rem['status'] === 'overdue' ? 'obe-badge--err' : 'obe-badge--warn') ?>"><?= e(ucwords(str_replace('_', ' ', (string) $rem['status']))) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </article>
</section>

<script>
window.OBE360_CHARTS = <?= json_encode($chartsConfig, JSON_UNESCAPED_SLASHES) ?>;
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
