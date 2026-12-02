<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_data.php';

$user        = require_role(['student']);
$pageTitle   = 'Student Learning Dashboard';
$activeNav   = 'dashboard';
$breadcrumbs = [['label' => 'Student Portal'], ['label' => 'Dashboard']];
$data        = get_student_dashboard_data((int) $user['id']);
$m           = $data['metrics'];

$coLabels  = [];
$coScores  = [];
$coTargets = [];
foreach ($data['co_attainment'] as $co) {
    $coLabels[]  = $co['label'];
    $coScores[]  = $co['pct'] ?? 0;
    $coTargets[] = $co['target'];
}

$bloomLabels = [];
$bloomScores = [];
foreach ($data['bloom_performance'] as $bp) {
    $bloomLabels[] = $bp['level'];
    $bloomScores[] = $bp['pct'];
}

$chartsConfig = [
    'studentCoChart' => [
        'type'      => 'bar',
        'isPercent' => true,
        'yMax'      => 100,
        'data'      => [
            'labels'   => $coLabels,
            'datasets' => [
                ['label' => 'My Score %', 'data' => $coScores,  'backgroundColor' => '#4F46E5', 'borderRadius' => 5],
                ['label' => 'Target %',   'data' => $coTargets, 'backgroundColor' => '#CBD5E1', 'borderRadius' => 5],
            ],
        ],
    ],
    'studentBloomChart' => [
        'type'      => 'bar',
        'isPercent' => true,
        'yMax'      => 100,
        'data'      => [
            'labels'   => $bloomLabels,
            'datasets' => [
                ['label' => 'Bloom Mastery %', 'data' => $bloomScores, 'backgroundColor' => '#0D9488', 'borderRadius' => 5],
            ],
        ],
    ],
];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Welcome, <?= e($user['full_name']) ?></h1>
        <p>Roll No: <strong><?= e($user['roll_number'] ?? 'N/A') ?></strong> &middot; Semester <?= e((string) ($user['semester'] ?? '-')) ?> &middot; Personal CO, Unit &amp; Bloom diagnostics.</p>
    </div>
    <div class="page-actions">
        <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('student/remedial_tasks.php')) ?>">
            <?= obe_icon('clipboard', 16) ?>
            <span>Remedial Tasks (<?= e((string) $m['pending_remedials']) ?>)</span>
        </a>
        <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('student/diagnostic.php')) ?>">
            <?= obe_icon('chart', 16) ?>
            <span>Diagnostics</span>
        </a>
        <a class="obe-btn" href="<?= e(app_url('student/practice_generator.php')) ?>">
            <?= obe_icon('layers', 16) ?>
            <span>Practice Test</span>
        </a>
    </div>
</section>

<section class="kpi-grid" aria-label="Student KPIs">
    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Enrolled Courses</span>
            <span class="kpi-icon"><?= obe_icon('book', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['enrolled_courses']) ?></div>
        <div class="kpi-foot"><span>Active semester courses</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Overall Evaluated Score</span>
            <span class="kpi-icon kpi-icon--emerald"><?= obe_icon('award', 18) ?></span>
        </div>
        <div class="kpi-value"><?= $m['overall_pct'] !== null ? e(number_format((float) $m['overall_pct'], 1) . '%') : 'Pending' ?></div>
        <div class="kpi-foot"><span>Evaluated assessments only</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Measured COs</span>
            <span class="kpi-icon kpi-icon--teal"><?= obe_icon('target', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['measured_cos']) ?></div>
        <div class="kpi-foot"><span>Assessed outcomes</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Pending Remedials</span>
            <span class="kpi-icon <?= $m['pending_remedials'] > 0 ? 'kpi-icon--amber' : 'kpi-icon--emerald' ?>"><?= obe_icon('clipboard', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['pending_remedials']) ?></div>
        <div class="kpi-foot"><span>Faculty-assigned actions</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Practice Attempts</span>
            <span class="kpi-icon"><?= obe_icon('layers', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['practice_attempts']) ?></div>
        <div class="kpi-foot"><span>Self-assessment sessions</span></div>
    </article>
</section>

<section id="sec-performance" class="dash-grid">
    <article class="obe-card col-7">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Course Outcome Performance</h2>
                <p class="obe-card-sub">Your evaluated CO mastery compared against course targets</p>
            </div>
        </div>
        <div class="obe-card-body">
            <?php if (empty($data['co_attainment'])): ?>
                <div class="obe-empty">
                    <div class="obe-empty-icon"><?= obe_icon('chart', 20) ?></div>
                    <div class="obe-empty-title">No evaluated CO records yet</div>
                    <div class="obe-text-xs">Scores appear once your assessments are evaluated (absent/pending exams are never counted as 0).</div>
                </div>
            <?php else: ?>
                <div class="obe-chart-box"><canvas id="studentCoChart"></canvas></div>
            <?php endif; ?>
        </div>
    </article>

    <article class="obe-card col-5">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Bloom's Taxonomy Mastery</h2>
                <p class="obe-card-sub">Performance across cognitive levels (L1&ndash;L6)</p>
            </div>
        </div>
        <div class="obe-card-body">
            <?php if (empty($data['bloom_performance'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No evaluated Bloom data yet</div></div>
            <?php else: ?>
                <div class="obe-chart-box"><canvas id="studentBloomChart"></canvas></div>
            <?php endif; ?>
        </div>
    </article>

    <article class="obe-card col-5">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Unit-Wise Performance</h2>
                <p class="obe-card-sub">Mastery breakdown across syllabus units</p>
            </div>
        </div>
        <div class="obe-card-body">
            <?php if (empty($data['unit_performance'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No unit-level scores recorded yet</div></div>
            <?php else: ?>
                <div class="metric-pair">
                    <?php foreach ($data['unit_performance'] as $up): ?>
                        <?php
                            $barClass = $up['pct'] >= 70 ? 'obe-progress-bar--emerald' : ($up['pct'] >= 50 ? 'obe-progress-bar--teal' : 'obe-progress-bar--rose');
                        ?>
                        <div class="meter-row">
                            <div class="meter-head">
                                <span class="meter-label"><?= e($up['label']) ?></span>
                                <span class="meter-val"><?= e(number_format((float) $up['pct'], 1)) ?>%</span>
                            </div>
                            <div class="obe-progress">
                                <div class="obe-progress-bar <?= e($barClass) ?>" style="width:<?= e((string) min(100, max(0, (float) $up['pct']))) ?>%;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </article>

    <article id="sec-courses" class="obe-card col-7">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">My Enrolled Courses</h2>
                <p class="obe-card-sub">Current academic term enrollments</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Course Title</th>
                            <th>Faculty</th>
                            <th class="is-num">Credits</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($data['enrolled_courses'] as $ec): ?>
                            <tr>
                                <td><strong><?= e($ec['course_code']) ?></strong></td>
                                <td><?= e($ec['course_name']) ?></td>
                                <td><?= e($ec['faculty_name'] ?? 'TBA') ?></td>
                                <td class="is-num"><?= e((string) $ec['credits']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </article>
</section>

<section class="dash-grid">
    <article id="sec-history" class="obe-card col-6">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Recent Examination &amp; Assessment Results</h2>
                <p class="obe-card-sub">Shows explicit attendance &amp; evaluation status</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead>
                        <tr>
                            <th>Assessment</th>
                            <th>Course</th>
                            <th class="is-num">Score</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($data['recent_results'] as $rr): ?>
                            <?php
                                $attStatus = (string) $rr['attendance_status'];
                                $evalCount = (int) $rr['evaluated_q_count'];
                            ?>
                            <tr>
                                <td><strong><?= e($rr['title']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e(date('d M Y', strtotime((string) $rr['assessment_date']))) ?></div></td>
                                <td><?= e($rr['course_code']) ?></td>
                                <td class="is-num">
                                    <?php if ($attStatus === 'present' && $evalCount > 0): ?>
                                        <?= e(number_format((float) $rr['scored_marks'], 1)) ?> / <?= e(number_format((float) $rr['evaluated_max'], 0)) ?>
                                    <?php else: ?>
                                        <span class="obe-text-muted">&mdash;</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($attStatus === 'absent'): ?>
                                        <span class="obe-badge obe-badge--err">Absent</span>
                                    <?php elseif ($attStatus === 'exempted'): ?>
                                        <span class="obe-badge obe-badge--info">Exempted</span>
                                    <?php elseif ($attStatus === 'present' && $evalCount > 0): ?>
                                        <span class="obe-badge obe-badge--ok">Evaluated</span>
                                    <?php else: ?>
                                        <span class="obe-badge obe-badge--neutral">Pending Evaluation</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </article>

    <article id="sec-remedial" class="obe-card col-6">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Recommended Remedial Activities</h2>
                <p class="obe-card-sub">Targeted learning resources for weak Course Outcomes</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($data['remedials'])): ?>
                <div class="obe-empty">
                    <div class="obe-empty-icon"><?= obe_icon('check-circle', 20) ?></div>
                    <div class="obe-empty-title">No pending remedial tasks</div>
                    <div class="obe-text-xs">Keep practicing to maintain your Course Outcome mastery.</div>
                </div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead>
                            <tr>
                                <th>CO &amp; Activity</th>
                                <th>Resource</th>
                                <th>Deadline</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data['remedials'] as $rem): ?>
                                <tr>
                                    <td><strong><?= e($rem['course_code'] . ' ' . $rem['co_code']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($rem['title']) ?></div></td>
                                    <td>
                                        <?php if (!empty($rem['resource_url'])): ?>
                                            <a href="<?= e($rem['resource_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($rem['resource_title'] ?: 'Study Material') ?></a>
                                        <?php else: ?>
                                            <span class="obe-text-muted"><?= e($rem['resource_title'] ?: 'Assigned task') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= e(date('d M Y', strtotime((string) $rem['deadline']))) ?></td>
                                    <td><span class="obe-badge <?= $rem['status'] === 'completed' ? 'obe-badge--ok' : 'obe-badge--warn' ?>"><?= e(ucwords(str_replace('_', ' ', (string) $rem['status']))) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </article>

    <article class="obe-card col-12">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Practice History</h2>
                <p class="obe-card-sub">Self-assessment attempts from the practice question pool</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($data['practice_history'])): ?>
                <div class="obe-empty">
                    <div class="obe-empty-title">No practice attempts recorded yet</div>
                    <div class="obe-text-xs">The interactive Practice Test Generator will be available in Phase 7.</div>
                </div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead>
                            <tr>
                                <th>Course</th>
                                <th>Unit</th>
                                <th class="is-num">Questions</th>
                                <th class="is-num">MCQ Correct</th>
                                <th class="is-num">Score %</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data['practice_history'] as $ph): ?>
                                <tr>
                                    <td><strong><?= e($ph['course_code']) ?></strong></td>
                                    <td><?= $ph['unit_number'] ? e('Unit ' . $ph['unit_number'] . ': ' . $ph['unit_title']) : 'All Units' ?></td>
                                    <td class="is-num"><?= e((string) $ph['total_questions']) ?></td>
                                    <td class="is-num"><?= e((string) $ph['mcq_correct']) ?> / <?= e((string) $ph['mcq_count']) ?></td>
                                    <td class="is-num"><span class="obe-badge <?= e(attainment_badge_class((float) $ph['score_pct'], 60.0)) ?>"><?= e(number_format((float) $ph['score_pct'], 1)) ?>%</span></td>
                                    <td><?= e(date('d M Y, H:i', strtotime((string) $ph['started_at']))) ?></td>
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
