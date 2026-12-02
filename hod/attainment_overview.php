<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/hod_service.php';
require_once __DIR__ . '/../includes/dashboard_data.php';

$user        = require_role(['hod']);
$pageTitle   = 'Attainment Analysis';
$activeNav   = 'attainment-overview';
$breadcrumbs = [['label' => 'HOD Portal', 'href' => 'hod/dashboard.php'], ['label' => 'Attainment Analysis']];

$filterCourseId = isset($_GET['course_id']) ? (int) $_GET['course_id'] : 0;
$analysis       = hod_get_attainment_analysis($filterCourseId > 0 ? $filterCourseId : null);

$poLabels   = [];
$poAchieved = [];
$poTarget   = [];
foreach ($analysis['po_rows'] as $pr) {
    $poLabels[]   = $pr['po_code'];
    $poAchieved[] = $pr['achieved_pct'] ?? 0;
    $poTarget[]   = $pr['target_pct'];
}

$chartsConfig = [
    'hodAnalysisPoChart' => [
        'type'      => 'bar',
        'isPercent' => true,
        'yMax'      => 100,
        'data'      => [
            'labels'   => $poLabels,
            'datasets' => [
                ['label' => 'Achieved %', 'data' => $poAchieved, 'backgroundColor' => '#3730A3', 'borderRadius' => 5],
                ['label' => 'Target %',   'data' => $poTarget,   'backgroundColor' => '#CBD5E1', 'borderRadius' => 5],
            ],
        ],
    ],
];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>CO &amp; PO Attainment Analysis</h1>
        <p>Read-only analysis derived strictly from stored assessments, CO&ndash;PO correlations, and historical snapshots.</p>
    </div>
    <div class="page-actions">
        <form method="get" style="display:flex;gap:8px;align-items:center;">
            <select name="course_id" class="obe-select" onchange="this.form.submit()" aria-label="Filter by course">
                <option value="0">All Courses (Institutional)</option>
                <?php foreach ($analysis['courses'] as $c): ?>
                    <option value="<?= e((string) $c['id']) ?>" <?= (int) $c['id'] === $filterCourseId ? 'selected' : '' ?>>
                        <?= e($c['course_code'] . ' — ' . $c['course_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
</section>

<section class="dash-grid">
    <article class="obe-card col-12">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">PO-Wise Weighted Attainment</h2>
                <p class="obe-card-sub">Calculated via SUM(CO Attainment &times; Correlation) / SUM(Correlation) excluding unmapped outcomes</p>
            </div>
        </div>
        <div class="obe-card-body">
            <div class="obe-chart-box"><canvas id="hodAnalysisPoChart"></canvas></div>
        </div>
    </article>

    <article class="obe-card col-6">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Program Outcome Attainment Table</h2>
                <p class="obe-card-sub">Target vs Achieved &amp; NBA Levels</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead>
                        <tr>
                            <th>PO</th>
                            <th class="is-num">Mapped COs</th>
                            <th class="is-num">Target %</th>
                            <th class="is-num">Achieved %</th>
                            <th>NBA Level</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($analysis['po_rows'] as $pr): ?>
                            <tr>
                                <td><strong><?= e($pr['po_code']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($pr['title']) ?></div></td>
                                <td class="is-num"><?= e((string) $pr['mapped_cos']) ?></td>
                                <td class="is-num"><?= e(number_format((float) $pr['target_pct'], 1)) ?>%</td>
                                <td class="is-num">
                                    <?= $pr['achieved_pct'] !== null ? e(number_format((float) $pr['achieved_pct'], 2) . '%') : '<span class="obe-text-muted">Not Assessed</span>' ?>
                                </td>
                                <td>
                                    <?php if ($pr['level'] === null): ?>
                                        <span class="obe-badge obe-badge--neutral">N/A</span>
                                    <?php else: ?>
                                        <span class="obe-badge <?= e(attainment_badge_class((float) $pr['achieved_pct'], (float) $pr['target_pct'])) ?>">
                                            Level <?= e((string) $pr['level']) ?>
                                        </span>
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
                <h2 class="obe-card-title">CO-Wise Attainment &amp; Gap Status</h2>
                <p class="obe-card-sub">Direct / Indirect effective weights &amp; cohort status counts</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($analysis['co_rows'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No Course Outcomes configured for this filter</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead>
                            <tr>
                                <th>Course &amp; CO</th>
                                <th class="is-num">Target</th>
                                <th class="is-num">Final %</th>
                                <th class="is-num">Weights (D/I)</th>
                                <th>Level</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($analysis['co_rows'] as $cr): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($cr['course_code'] . ' ' . $cr['co_code']) ?></strong>
                                        <span class="obe-badge" style="margin-left:4px;"><?= e($cr['bloom_level']) ?></span>
                                        <div class="obe-text-xs obe-text-muted">
                                            <?php if ($cr['final_pct'] !== null): ?>
                                                Evaluated: <?= e((string) $cr['students_present_evaluated']) ?> (Attained: <?= e((string) $cr['students_attained']) ?>, Absent: <?= e((string) $cr['students_absent']) ?>)
                                            <?php else: ?>
                                                No evaluated assessment snapshot yet
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="is-num"><?= e(number_format((float) $cr['target_attainment_pct'], 1)) ?>%</td>
                                    <td class="is-num"><?= $cr['final_pct'] !== null ? e(number_format((float) $cr['final_pct'], 2) . '%') : '<span class="obe-text-muted">Pending</span>' ?></td>
                                    <td class="is-num"><?= $cr['final_pct'] !== null ? e(number_format((float) $cr['effective_direct_weight_pct'], 0) . '/' . number_format((float) $cr['effective_indirect_weight_pct'], 0)) : '&mdash;' ?></td>
                                    <td>
                                        <?php if ($cr['final_pct'] === null): ?>
                                            <span class="obe-badge obe-badge--neutral">Not Assessed</span>
                                        <?php else: ?>
                                            <span class="obe-badge <?= e(attainment_badge_class((float) $cr['final_pct'], (float) $cr['target_attainment_pct'])) ?>">
                                                Level <?= e((string) $cr['attainment_level']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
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
                <h2 class="obe-card-title">Historical Attainment Snapshots</h2>
                <p class="obe-card-sub">Immutable historical calculation records (never overwritten by setting changes)</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($analysis['snapshots'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No historical snapshots recorded yet</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead>
                            <tr>
                                <th>Course</th>
                                <th>Outcome</th>
                                <th>Assessment</th>
                                <th class="is-num">Direct %</th>
                                <th class="is-num">Final %</th>
                                <th class="is-num">Target %</th>
                                <th class="is-num">Level</th>
                                <th>Recorded At</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($analysis['snapshots'] as $sn): ?>
                                <tr>
                                    <td><strong><?= e($sn['course_code']) ?></strong></td>
                                    <td><span class="obe-badge"><?= e($sn['outcome_type'] . ': ' . ($sn['outcome_code'] ?? $sn['outcome_id'])) ?></span></td>
                                    <td><?= e($sn['assessment_title'] ?? 'Course Overall') ?></td>
                                    <td class="is-num"><?= $sn['direct_pct'] !== null ? e(number_format((float) $sn['direct_pct'], 2) . '%') : '&mdash;' ?></td>
                                    <td class="is-num"><strong><?= e(number_format((float) $sn['final_pct'], 2)) ?>%</strong></td>
                                    <td class="is-num"><?= e(number_format((float) $sn['target_pct'], 1)) ?>%</td>
                                    <td class="is-num">Level <?= e((string) $sn['attainment_level']) ?></td>
                                    <td><?= e(date('d M Y, H:i', strtotime((string) $sn['calculated_at']))) ?></td>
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
