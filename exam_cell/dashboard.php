<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_data.php';

$user        = require_role(['exam_cell']);
$pageTitle   = 'Examination Cell Dashboard';
$activeNav   = 'dashboard';
$breadcrumbs = [['label' => 'Examination Cell'], ['label' => 'Dashboard']];
$data        = get_exam_cell_dashboard_data();
$m           = $data['metrics'];
$sm          = $data['status_map'];

$poolCourses = [];
$poolMcq     = [];
$poolDesc    = [];
foreach ($data['pool_readiness'] as $pr) {
    $poolCourses[] = $pr['course_code'];
    $poolMcq[]     = (int) $pr['exam_mcq'];
    $poolDesc[]    = (int) $pr['exam_desc'];
}

$chartsConfig = [
    'examStatusChart' => [
        'type' => 'doughnut',
        'data' => [
            'labels'   => ['Draft', 'Awaiting HOD', 'Approved / Locked', 'Published', 'Rejected'],
            'datasets' => [[
                'data' => [
                    $sm['draft'] ?? 0,
                    $sm['submitted'] ?? 0,
                    ($sm['approved'] ?? 0) + ($sm['locked'] ?? 0),
                    $sm['published'] ?? 0,
                    $sm['rejected'] ?? 0,
                ],
                'backgroundColor' => ['#94A3B8', '#D97706', '#2563EB', '#059669', '#DC2626'],
                'borderWidth'     => 0,
            ]],
        ],
    ],
    'examPoolChart' => [
        'type' => 'bar',
        'data' => [
            'labels'   => $poolCourses,
            'datasets' => [
                ['label' => 'Exam MCQs',        'data' => $poolMcq,  'backgroundColor' => '#4F46E5', 'borderRadius' => 5],
                ['label' => 'Exam Descriptive', 'data' => $poolDesc, 'backgroundColor' => '#0D9488', 'borderRadius' => 5],
            ],
        ],
    ],
];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Examination Cell Dashboard</h1>
        <p>Blueprint readiness, paper approval lifecycle, locked examination papers, and assessment schedules.</p>
    </div>
    <div class="page-actions">
        <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('exam_cell/approval_status.php')) ?>">
            <?= obe_icon('file-check', 16) ?>
            <span>Approval &amp; Locking</span>
        </a>
        <a class="obe-btn" href="<?= e(app_url('exam_cell/generate_paper.php')) ?>">
            <?= obe_icon('sliders', 16) ?>
            <span>Generate Exam Paper</span>
        </a>
    </div>
</section>

<section class="kpi-grid" aria-label="Examination Cell KPIs">
    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Total Papers</span>
            <span class="kpi-icon"><?= obe_icon('file-text', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['total_papers']) ?></div>
        <div class="kpi-foot"><span>Active paper series</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Draft Papers</span>
            <span class="kpi-icon"><?= obe_icon('sliders', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['draft_papers']) ?></div>
        <div class="kpi-foot"><span>Editable before submission</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Awaiting HOD Approval</span>
            <span class="kpi-icon kpi-icon--amber"><?= obe_icon('clock', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['pending_approval']) ?></div>
        <div class="kpi-foot"><span>Under HOD review</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Approved / Locked</span>
            <span class="kpi-icon kpi-icon--teal"><?= obe_icon('file-check', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['approved_papers']) ?></div>
        <div class="kpi-foot"><span>Immutable &amp; print-ready</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Published Papers</span>
            <span class="kpi-icon kpi-icon--emerald"><?= obe_icon('check-circle', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['published_papers']) ?></div>
        <div class="kpi-foot"><span>Linked to evaluations</span></div>
    </article>
</section>

<section class="dash-grid">
    <article class="obe-card col-5">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Paper Workflow Status</h2>
                <p class="obe-card-sub">Distribution across approval &amp; locking stages</p>
            </div>
        </div>
        <div class="obe-card-body">
            <div class="obe-chart-box obe-chart-box--sm"><canvas id="examStatusChart"></canvas></div>
        </div>
    </article>

    <article id="sec-pool" class="obe-card col-7">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Examination Question Pool Readiness</h2>
                <p class="obe-card-sub">Available questions strictly partitioned in <code>pool_type = 'exam'</code></p>
            </div>
        </div>
        <div class="obe-card-body">
            <div class="obe-chart-box obe-chart-box--sm"><canvas id="examPoolChart"></canvas></div>
        </div>
    </article>
</section>

<section class="dash-grid">
    <article id="sec-papers" class="obe-card col-8">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Examination Papers Registry</h2>
                <p class="obe-card-sub">Versioned question papers and current workflow state</p>
            </div>
            <div class="obe-search-box">
                <?= obe_icon('search', 15) ?>
                <input class="obe-input" type="search" data-table-search="examPapersTable" placeholder="Filter papers...">
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($data['papers'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No examination papers created yet</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table id="examPapersTable" class="obe-table">
                        <thead>
                            <tr>
                                <th>Paper Code</th>
                                <th>Course &amp; Title</th>
                                <th>Exam Date</th>
                                <th class="is-num">Structure</th>
                                <th class="is-num">Marks</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data['papers'] as $p): ?>
                                <tr>
                                    <td><strong><?= e($p['paper_code']) ?></strong><div class="obe-text-xs obe-text-muted">Version <?= e((string) $p['version_number']) ?></div></td>
                                    <td><strong><?= e($p['course_code']) ?></strong> &mdash; <?= e($p['title']) ?></td>
                                    <td><?= e(date('d M Y', strtotime((string) $p['exam_date']))) ?></td>
                                    <td class="is-num"><?= e((string) $p['part_a_count']) ?>A + <?= e((string) $p['part_b_count']) ?>B</td>
                                    <td class="is-num"><?= e(number_format((float) $p['total_marks'], 0)) ?></td>
                                    <td><span class="obe-badge <?= e(paper_status_badge_class((string) $p['status'])) ?>"><?= e(ucfirst((string) $p['status'])) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </article>

    <article class="obe-card col-4">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Recent Workflow Activity</h2>
                <p class="obe-card-sub">Submissions, approvals &amp; locks</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="activity-list">
                <?php if (empty($data['recent_activity'])): ?>
                    <div class="obe-empty"><div class="obe-empty-title">No approval events yet</div></div>
                <?php else: ?>
                    <?php foreach ($data['recent_activity'] as $act): ?>
                        <div class="activity-item">
                            <span class="activity-dot <?= $act['action'] === 'rejected' ? 'activity-dot--rose' : 'activity-dot--teal' ?>"></span>
                            <div class="activity-main">
                                <div class="activity-title"><?= e($act['paper_code']) ?> &middot; <?= e(ucfirst((string) $act['action'])) ?></div>
                                <div class="activity-meta"><?= e($act['comments']) ?></div>
                                <div class="activity-meta"><?= e($act['actor_name']) ?> &middot; <?= e(date('d M Y, H:i', strtotime((string) $act['created_at']))) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </article>

    <article id="sec-assessments" class="obe-card col-12">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Assessments &amp; Linked Papers</h2>
                <p class="obe-card-sub">Scheduled and completed course assessments</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead>
                        <tr>
                            <th>Assessment</th>
                            <th>Course</th>
                            <th>Type</th>
                            <th>Linked Paper</th>
                            <th>Date</th>
                            <th class="is-num">Max Marks</th>
                            <th class="is-num">Direct Weight</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($data['assessments'] as $as): ?>
                            <tr>
                                <td><strong><?= e($as['title']) ?></strong></td>
                                <td><?= e($as['course_code']) ?> &mdash; <?= e($as['course_name']) ?></td>
                                <td><span class="obe-badge obe-badge--neutral"><?= e($as['type_name']) ?></span></td>
                                <td><?= $as['paper_code'] ? '<code>' . e($as['paper_code']) . '</code>' : '<span class="obe-text-muted">Non-paper assessment</span>' ?></td>
                                <td><?= e(date('d M Y', strtotime((string) $as['assessment_date']))) ?></td>
                                <td class="is-num"><?= e(number_format((float) $as['max_marks'], 0)) ?></td>
                                <td class="is-num"><?= e(number_format((float) $as['weight_in_direct_pct'], 0)) ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </article>
</section>

<script>
window.OBE360_CHARTS = <?= json_encode($chartsConfig, JSON_UNESCAPED_SLASHES) ?>;
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
