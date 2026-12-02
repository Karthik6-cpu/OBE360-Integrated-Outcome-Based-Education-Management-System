<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/student_service.php';

$user      = require_role(['student']);
$sid       = (int) $user['id'];
$pageTitle = 'Performance Trend Analysis';
$activeNav = 'trends';
$breadcrumbs = [['label' => 'Student Portal', 'href' => 'student/dashboard.php'], ['label' => 'Performance Trends']];

$trends = student_get_performance_trends($sid);

$labels = [];
$scores = [];
foreach ($trends['exam_timeline'] as $row) {
    $labels[] = $row['course_code'] . ' ' . $row['title'];
    if ($row['attendance_status'] === 'present' && (int) $row['eval_cnt'] > 0 && (float) $row['eval_max'] > 0) {
        $scores[] = round(((float) $row['scored'] / (float) $row['eval_max']) * 100.0, 2);
    } else {
        $scores[] = null;
    }
}

$chartsConfig = [];
if (!empty($labels)) {
    $chartsConfig['studentTrendChart'] = [
        'type'      => 'line',
        'isPercent' => true,
        'yMax'      => 100,
        'data'      => [
            'labels'   => $labels,
            'datasets' => [[
                'label'           => 'Evaluated Assessment Score %',
                'data'            => $scores,
                'borderColor'     => '#4F46E5',
                'backgroundColor' => 'rgba(79, 70, 229, 0.14)',
                'fill'            => true,
                'tension'         => 0.25,
                'spanGaps'        => false,
            ]],
        ],
    ];
}

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Performance Trend &amp; Remedial Effectiveness</h1>
        <p>Multi-assessment progression, improved vs declining Course Outcomes, and post-remedial growth.</p>
    </div>
    <div class="page-actions">
        <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('student/diagnostic.php')) ?>">
            <?= obe_icon('target', 16) ?>
            <span>Detailed Diagnostics</span>
        </a>
        <a class="obe-btn" href="<?= e(app_url('student/practice_generator.php')) ?>">
            <?= obe_icon('layers', 16) ?>
            <span>Practice Test</span>
        </a>
    </div>
</section>

<section class="obe-card" style="margin-bottom:20px;">
    <div class="obe-card-header">
        <div>
            <h2 class="obe-card-title">Multi-Exam Trajectory</h2>
            <p class="obe-card-sub">Absent and pending assessments appear as gaps rather than false 0% drops</p>
        </div>
    </div>
    <div class="obe-card-body">
        <?php if (empty($trends['exam_timeline'])): ?>
            <div class="obe-empty"><div class="obe-empty-title">No published assessments recorded yet</div></div>
        <?php else: ?>
            <div class="obe-chart-box"><canvas id="studentTrendChart"></canvas></div>
        <?php endif; ?>
    </div>
</section>

<section class="dash-grid">
    <article class="obe-card col-6">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Course Outcome Progression</h2>
                <p class="obe-card-sub">Latest CO score vs baseline across assessments</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($trends['co_comparison'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No evaluated CO trend data yet</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead><tr><th>CO</th><th class="is-num">Latest %</th><th class="is-num">Target %</th><th>Delta</th><th>Trend</th></tr></thead>
                        <tbody>
                            <?php foreach ($trends['co_comparison'] as $cc): ?>
                                <tr>
                                    <td><strong><?= e($cc['co_label']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e((string) $cc['points_cnt']) ?> point(s)</div></td>
                                    <td class="is-num"><strong><?= e(number_format((float) $cc['latest_pct'], 1)) ?>%</strong></td>
                                    <td class="is-num"><?= e(number_format((float) $cc['target_pct'], 0)) ?>%</td>
                                    <td><?= $cc['delta_pct'] !== null ? e(($cc['delta_pct'] >= 0 ? '+' : '') . number_format((float) $cc['delta_pct'], 1) . '%') : '-' ?></td>
                                    <td>
                                        <span class="obe-badge <?= $cc['trend'] === 'Improved' ? 'obe-badge--ok' : ($cc['trend'] === 'Declined' ? 'obe-badge--err' : 'obe-badge--info') ?>">
                                            <?= e($cc['trend']) ?>
                                        </span>
                                    </td>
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
                <h2 class="obe-card-title">Remedial Impact Summary</h2>
                <p class="obe-card-sub">Baseline vs post-remedial CO performance</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($trends['remedials'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No remedial actions assigned</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead><tr><th>Course / CO</th><th>Task</th><th class="is-num">Baseline</th><th class="is-num">Post</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php foreach ($trends['remedials'] as $rm): ?>
                                <tr>
                                    <td><strong><?= e($rm['course_code']) ?></strong> &middot; <?= e($rm['co_code']) ?></td>
                                    <td><?= e($rm['title']) ?></td>
                                    <td class="is-num"><?= $rm['baseline_co_pct'] !== null ? e(number_format((float) $rm['baseline_co_pct'], 1) . '%') : '-' ?></td>
                                    <td class="is-num"><?= $rm['post_remedial_co_pct'] !== null ? e(number_format((float) $rm['post_remedial_co_pct'], 1) . '%') : 'Pending' ?></td>
                                    <td><span class="obe-badge <?= $rm['status'] === 'completed' ? 'obe-badge--ok' : 'obe-badge--warn' ?>"><?= e(ucwords(str_replace('_', ' ', (string) $rm['status']))) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </article>
</section>

<?php if (!empty($chartsConfig)): ?>
<script>window.OBE360_CHARTS = <?= json_encode($chartsConfig, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) ?>;</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
