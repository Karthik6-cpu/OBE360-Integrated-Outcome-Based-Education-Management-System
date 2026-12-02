<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_data.php';

$user        = require_role(['hod']);
$pageTitle   = 'Institutional Dashboard';
$activeNav   = 'dashboard';
$breadcrumbs = [['label' => 'HOD Portal'], ['label' => 'Institutional Dashboard']];
$data        = get_hod_dashboard_data();
$m           = $data['metrics'];

// Prepare Chart.js datasets strictly from live DB results
$poLabels = [];
$poAchieved = [];
$poTargets = [];
foreach ($data['po_overview'] as $po) {
    $poLabels[]   = $po['po_code'];
    $poAchieved[] = $po['achieved_pct'] ?? 0;
    $poTargets[]  = $po['target_pct'];
}

$courseLabels = [];
$courseAchieved = [];
$courseTargets = [];
foreach ($data['course_comparison'] as $c) {
    $courseLabels[]   = $c['course_code'];
    $courseAchieved[] = $c['avg_co_pct'] ?? 0;
    $courseTargets[]  = $c['target_pct'];
}

$levelCounts = [
    $data['level_distribution'][3] ?? 0,
    $data['level_distribution'][2] ?? 0,
    $data['level_distribution'][1] ?? 0,
    $data['level_distribution'][0] ?? 0,
];

$chartsConfig = [
    'hodPoChart' => [
        'type'      => 'bar',
        'isPercent' => true,
        'yMax'      => 100,
        'data'      => [
            'labels'   => $poLabels,
            'datasets' => [
                ['label' => 'Achieved %', 'data' => $poAchieved, 'backgroundColor' => '#4F46E5', 'borderRadius' => 5],
                ['label' => 'Target %',   'data' => $poTargets,  'backgroundColor' => '#CBD5E1', 'borderRadius' => 5],
            ],
        ],
    ],
    'hodCourseChart' => [
        'type'      => 'bar',
        'isPercent' => true,
        'yMax'      => 100,
        'data'      => [
            'labels'   => $courseLabels,
            'datasets' => [
                ['label' => 'Avg CO Attainment %', 'data' => $courseAchieved, 'backgroundColor' => '#0D9488', 'borderRadius' => 5],
                ['label' => 'Target %',            'data' => $courseTargets,  'backgroundColor' => '#E2E8F0', 'borderRadius' => 5],
            ],
        ],
    ],
    'hodLevelChart' => [
        'type' => 'doughnut',
        'data' => [
            'labels'   => ['Level 3 (>=70%)', 'Level 2 (60-69%)', 'Level 1 (50-59%)', 'Level 0 (<50%)'],
            'datasets' => [[
                'data'            => $levelCounts,
                'backgroundColor' => ['#059669', '#4F46E5', '#D97706', '#DC2626'],
                'borderWidth'     => 0,
            ]],
        ],
    ],
];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Institutional OBE Dashboard</h1>
        <p>Department-wide Course &amp; Program Outcome attainment, exam governance, and faculty oversight.</p>
    </div>
    <div class="page-actions">
        <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('hod/paper_approvals.php')) ?>">
            <?= obe_icon('file-check', 16) ?>
            <span>Review Approvals (<?= e((string) count($data['pending_approvals'])) ?>)</span>
        </a>
        <a class="obe-btn" href="<?= e(app_url('hod/attainment_overview.php')) ?>">
            <?= obe_icon('chart', 16) ?>
            <span>Attainment Analysis</span>
        </a>
    </div>
</section>

<!-- Overview Metrics -->
<section class="kpi-grid" aria-label="Institutional KPIs">
    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Active Courses</span>
            <span class="kpi-icon"><?= obe_icon('book', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['total_courses']) ?></div>
        <div class="kpi-foot"><span>Academic Year 2026-27</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Faculty Members</span>
            <span class="kpi-icon kpi-icon--teal"><?= obe_icon('users', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['total_faculty']) ?></div>
        <div class="kpi-foot"><span>Assigned across courses</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Enrolled Students</span>
            <span class="kpi-icon"><?= obe_icon('award', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['total_students']) ?></div>
        <div class="kpi-foot"><span>Active semester cohort</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Program Outcomes</span>
            <span class="kpi-icon kpi-icon--teal"><?= obe_icon('target', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['total_pos']) ?></div>
        <div class="kpi-foot"><span>PO1&ndash;PO12 configured</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Avg PO Attainment</span>
            <span class="kpi-icon kpi-icon--emerald"><?= obe_icon('trending', 18) ?></span>
        </div>
        <div class="kpi-value"><?= $m['avg_po_attainment'] !== null ? e(number_format((float) $m['avg_po_attainment'], 1) . '%') : 'N/A' ?></div>
        <div class="kpi-foot"><span>Weighted across measured POs</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Courses Below Target</span>
            <span class="kpi-icon <?= $m['courses_attention'] > 0 ? 'kpi-icon--amber' : 'kpi-icon--emerald' ?>"><?= obe_icon('alert', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['courses_attention']) ?></div>
        <div class="kpi-foot"><span>Requiring academic review</span></div>
    </article>
</section>

<!-- Academic Analytics -->
<section id="sec-po-overview" class="dash-grid">
    <article class="obe-card col-8">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Program Outcome Attainment Overview</h2>
                <p class="obe-card-sub">Weighted PO attainment vs institutional target (unmapped/unmeasured POs appear at 0%)</p>
            </div>
        </div>
        <div class="obe-card-body">
            <div class="obe-chart-box"><canvas id="hodPoChart"></canvas></div>
        </div>
    </article>

    <article class="obe-card col-4">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Outcome Level Distribution</h2>
                <p class="obe-card-sub">CO attainment tiers (Levels 0&ndash;3)</p>
            </div>
        </div>
        <div class="obe-card-body">
            <div class="obe-chart-box"><canvas id="hodLevelChart"></canvas></div>
        </div>
    </article>

    <article class="obe-card col-7">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Course-Wise Attainment Comparison</h2>
                <p class="obe-card-sub">Average evaluated CO attainment per active course</p>
            </div>
        </div>
        <div class="obe-card-body">
            <div class="obe-chart-box obe-chart-box--sm"><canvas id="hodCourseChart"></canvas></div>
        </div>
    </article>

    <article class="obe-card col-5">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">CO&ndash;PO Coverage Summary</h2>
                <p class="obe-card-sub">Mapped CO links &amp; strong (level 3) correlations</p>
            </div>
        </div>
        <div class="obe-card-body">
            <div class="coverage-grid">
                <?php foreach ($data['po_overview'] as $po): ?>
                    <?php
                        $covClass = $po['mapped_cos'] === 0 ? 'is-unmapped' : ($po['strong_links'] >= 2 ? 'is-strong' : 'is-weak');
                    ?>
                    <div class="coverage-pill <?= e($covClass) ?>" title="<?= e($po['title']) ?>">
                        <div class="coverage-code"><?= e($po['po_code']) ?></div>
                        <div class="coverage-stat"><?= e((string) $po['mapped_cos']) ?> COs</div>
                        <div class="coverage-stat">
                            <?= $po['achieved_pct'] !== null ? e(number_format((float) $po['achieved_pct'], 1) . '%') : 'Unmeasured' ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </article>
</section>

<!-- Management Sections -->
<section class="dash-grid">
    <article id="sec-approvals" class="obe-card col-6">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Pending Examination Paper Approvals</h2>
                <p class="obe-card-sub">Submitted drafts awaiting HOD decision</p>
            </div>
            <span class="obe-badge obe-badge--warn"><?= e((string) count($data['pending_approvals'])) ?> Pending</span>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($data['pending_approvals'])): ?>
                <div class="obe-empty">
                    <div class="obe-empty-icon"><?= obe_icon('check-circle', 20) ?></div>
                    <div class="obe-empty-title">No pending approvals</div>
                    <div class="obe-text-xs">All submitted examination papers have been reviewed.</div>
                </div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead>
                            <tr>
                                <th>Paper Code</th>
                                <th>Course</th>
                                <th>Exam Date</th>
                                <th class="is-num">Marks</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data['pending_approvals'] as $pa): ?>
                                <tr>
                                    <td><strong><?= e($pa['paper_code']) ?></strong><div class="obe-text-xs obe-text-muted">v<?= e((string) $pa['version_number']) ?> &middot; <?= e($pa['submitted_by']) ?></div></td>
                                    <td><?= e($pa['course_code']) ?> &mdash; <?= e($pa['course_name']) ?></td>
                                    <td><?= e(date('d M Y', strtotime((string) $pa['exam_date']))) ?></td>
                                    <td class="is-num"><?= e(number_format((float) $pa['total_marks'], 0)) ?></td>
                                    <td><span class="obe-badge <?= e(paper_status_badge_class((string) $pa['status'])) ?>"><?= e(ucfirst((string) $pa['status'])) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </article>

    <article id="sec-courses" class="obe-card col-6">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Courses &amp; Improvement Watchlist</h2>
                <p class="obe-card-sub">Course attainment status against configured CO targets</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead>
                        <tr>
                            <th>Course</th>
                            <th>Faculty</th>
                            <th class="is-num">Avg CO %</th>
                            <th class="is-num">Weak COs</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($data['course_comparison'] as $c): ?>
                            <tr>
                                <td><strong><?= e($c['course_code']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($c['course_name']) ?></div></td>
                                <td><?= e($c['faculty_name']) ?></td>
                                <td class="is-num"><?= $c['avg_co_pct'] !== null ? e(number_format((float) $c['avg_co_pct'], 1) . '%') : 'Pending' ?></td>
                                <td class="is-num"><?= e((string) $c['weak_cos']) ?> / <?= e((string) $c['co_count']) ?></td>
                                <td>
                                    <?php if ($c['avg_co_pct'] === null): ?>
                                        <span class="obe-badge obe-badge--neutral">Not Assessed</span>
                                    <?php elseif ($c['weak_cos'] > 0): ?>
                                        <span class="obe-badge obe-badge--warn">Needs Attention</span>
                                    <?php else: ?>
                                        <span class="obe-badge obe-badge--ok">On Target</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </article>

    <article class="obe-card col-6">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Faculty Activity Summary</h2>
                <p class="obe-card-sub">Course ownership, question bank authoring &amp; remedial plans</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead>
                        <tr>
                            <th>Faculty</th>
                            <th class="is-num">Courses</th>
                            <th class="is-num">Questions</th>
                            <th class="is-num">Remedials</th>
                            <th>Last Login</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($data['faculty_summary'] as $fac): ?>
                            <tr>
                                <td><strong><?= e($fac['full_name']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($fac['employee_id'] ?? '') ?></div></td>
                                <td class="is-num"><?= e((string) $fac['course_count']) ?></td>
                                <td class="is-num"><?= e((string) $fac['question_count']) ?></td>
                                <td class="is-num"><?= e((string) $fac['remedial_count']) ?></td>
                                <td><?= $fac['last_login_at'] ? e(date('d M Y, H:i', strtotime((string) $fac['last_login_at']))) : 'Never' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </article>

    <article class="obe-card col-6">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Recent Academic Activities</h2>
                <p class="obe-card-sub">Latest recorded events from the append-only audit trail</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="activity-list">
                <?php if (empty($data['recent_activities'])): ?>
                    <div class="obe-empty"><div class="obe-empty-title">No recorded activities yet</div></div>
                <?php else: ?>
                    <?php foreach ($data['recent_activities'] as $act): ?>
                        <div class="activity-item">
                            <span class="activity-dot <?= str_contains((string) $act['action'], 'FAIL') || str_contains((string) $act['action'], 'UNAUTHORIZED') ? 'activity-dot--rose' : 'activity-dot--teal' ?>"></span>
                            <div class="activity-main">
                                <div class="activity-title"><?= e($act['action']) ?> <span class="obe-text-muted" style="font-weight:400;">on <?= e($act['entity_type']) ?></span></div>
                                <div class="activity-meta"><?= e($act['full_name'] ?? 'System') ?> (<?= e($act['role'] ?? 'system') ?>) &middot; <?= e(date('d M Y, H:i', strtotime((string) $act['created_at']))) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </article>
</section>

<script>
window.OBE360_CHARTS = <?= json_encode($chartsConfig, JSON_UNESCAPED_SLASHES) ?>;
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
