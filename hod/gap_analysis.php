<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/hod_analytics_service.php';

$user      = require_role(['hod']);
$pageTitle = 'Academic Gap Analysis';
$activeNav = 'gap-analysis';
$breadcrumbs = [['label' => 'HOD Portal', 'href' => 'hod/dashboard.php'], ['label' => 'Academic Gap Analysis']];

$courseId = isset($_GET['course_id']) && (int) $_GET['course_id'] > 0 ? (int) $_GET['course_id'] : null;
$gaps = hod_get_academic_gap_analysis($courseId);

// Charts: Historical Trends & PO Gaps
$poLabels = [];
$poAchieved = [];
$poTargets = [];
foreach ($gaps['po_gaps'] as $pg) {
    $poLabels[]   = $pg['po_code'];
    $poAchieved[] = $pg['achieved_pct'] ?? 0;
    $poTargets[]  = $pg['target_pct'];
}

$trendDates = [];
$coTrendMap = [];
$poTrendMap = [];
foreach ($gaps['historical_trend'] as $tr) {
    $d = (string) $tr['snap_date'];
    if (!in_array($d, $trendDates, true)) {
        $trendDates[] = $d;
    }
    if ($tr['outcome_type'] === 'CO') {
        $coTrendMap[$d] = (float) $tr['avg_final_pct'];
    } else {
        $poTrendMap[$d] = (float) $tr['avg_final_pct'];
    }
}
$coTrendPts = array_map(fn($d) => $coTrendMap[$d] ?? null, $trendDates);
$poTrendPts = array_map(fn($d) => $poTrendMap[$d] ?? null, $trendDates);

$chartsConfig = [
    'gapPoChart' => [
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
];
if (!empty($trendDates)) {
    $chartsConfig['gapTrendChart'] = [
        'type'      => 'line',
        'isPercent' => true,
        'yMax'      => 100,
        'data'      => [
            'labels'   => $trendDates,
            'datasets' => [
                ['label' => 'Snapshot Avg CO %', 'data' => $coTrendPts, 'borderColor' => '#0D9488', 'tension' => 0.25, 'spanGaps' => true],
                ['label' => 'Snapshot Avg PO %', 'data' => $poTrendPts, 'borderColor' => '#4F46E5', 'tension' => 0.25, 'spanGaps' => true],
            ],
        ],
    ];
}

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Academic Gap Analysis</h1>
        <p>Live detection of under-attained COs, poorly covered or below-target POs, incomplete grading risks, and snapshot trends.</p>
    </div>
    <div class="page-actions">
        <form method="get" style="display:flex;gap:8px;align-items:center;">
            <select name="course_id" class="obe-select" style="width:auto;min-width:220px;" onchange="this.form.submit()" aria-label="Filter by course">
                <option value="0">All Active Courses</option>
                <?php foreach ($gaps['courses'] as $c): ?>
                    <option value="<?= e((string) $c['id']) ?>" <?= $courseId === (int) $c['id'] ? 'selected' : '' ?>>
                        <?= e($c['course_code'] . ' — ' . $c['course_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
        <a class="obe-btn" href="<?= e(app_url('hod/attainment_simulator.php' . ($courseId ? '?course_id=' . $courseId : ''))) ?>">
            <?= obe_icon('sliders', 16) ?>
            <span>Open What-If Simulator</span>
        </a>
    </div>
</section>

<?php if (!empty($gaps['incomplete_warnings'])): ?>
    <div class="obe-alert obe-alert--warn">
        <strong>Incomplete Evaluation Gaps:</strong>
        <?= e(implode(' | ', array_slice($gaps['incomplete_warnings'], 0, 4))) ?>
    </div>
<?php endif; ?>

<?php
$poorOrWeakPos = count(array_filter($gaps['po_gaps'], fn($p) => $p['status'] !== 'On Target'));
?>
<section class="kpi-grid">
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Weak / At-Risk COs</span><span class="kpi-icon <?= !empty($gaps['weak_cos']) ? 'kpi-icon--amber' : 'kpi-icon--emerald' ?>"><?= obe_icon('alert', 18) ?></span></div>
        <div class="kpi-value"><?= e((string) count($gaps['weak_cos'])) ?></div>
        <div class="kpi-foot"><span>Below target or Level &le; 1</span></div>
    </article>
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Unmeasured COs</span><span class="kpi-icon"><?= obe_icon('clock', 18) ?></span></div>
        <div class="kpi-value"><?= e((string) count($gaps['unmeasured_cos'])) ?></div>
        <div class="kpi-foot"><span>Awaiting evaluated assessments</span></div>
    </article>
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">POs Needing Attention</span><span class="kpi-icon <?= $poorOrWeakPos > 0 ? 'kpi-icon--amber' : 'kpi-icon--emerald' ?>"><?= obe_icon('target', 18) ?></span></div>
        <div class="kpi-value"><?= e((string) $poorOrWeakPos) ?></div>
        <div class="kpi-foot"><span>Unmapped, sparse, or below target</span></div>
    </article>
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Measured Outcomes</span><span class="kpi-icon kpi-icon--teal"><?= obe_icon('chart', 18) ?></span></div>
        <div class="kpi-value"><?= e((string) count($gaps['all_measured_cos'])) ?></div>
        <div class="kpi-foot"><span>Across evaluated course assessments</span></div>
    </article>
</section>

<section class="dash-grid" style="margin-bottom:20px;">
    <article class="obe-card col-7">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">PO Attainment vs Target Comparison</h2>
                <p class="obe-card-sub">Live weighted PO achievement vs institutional threshold</p>
            </div>
        </div>
        <div class="obe-card-body">
            <div class="obe-chart-box"><canvas id="gapPoChart"></canvas></div>
        </div>
    </article>

    <article class="obe-card col-5">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Historical Snapshot Trajectory</h2>
                <p class="obe-card-sub">Chronological attainment averages from <code>attainment_snapshots</code></p>
            </div>
        </div>
        <div class="obe-card-body">
            <?php if (empty($gaps['historical_trend'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No snapshot trend history recorded yet</div></div>
            <?php else: ?>
                <div class="obe-chart-box"><canvas id="gapTrendChart"></canvas></div>
            <?php endif; ?>
        </div>
    </article>
</section>

<section class="dash-grid">
    <!-- Weak COs -->
    <article class="obe-card col-6">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Weak &amp; Underperforming Course Outcomes</h2>
                <p class="obe-card-sub">Ranked by target shortfall with remedial action status</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($gaps['weak_cos'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No weak measured Course Outcomes detected</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead><tr><th>Course / CO</th><th class="is-num">Final %</th><th class="is-num">Target</th><th class="is-num">Gap</th><th>Remedials</th></tr></thead>
                        <tbody>
                            <?php foreach ($gaps['weak_cos'] as $wc): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($wc['course_code'] . ' ' . $wc['co_code']) ?></strong>
                                        <span class="obe-badge"><?= e($wc['bloom_level']) ?></span>
                                        <div class="obe-text-xs obe-text-muted"><?= e($wc['faculty_name']) ?></div>
                                    </td>
                                    <td class="is-num"><strong><?= e(number_format((float) $wc['final_pct'], 1)) ?>%</strong></td>
                                    <td class="is-num"><?= e(number_format((float) $wc['target_pct'], 0)) ?>%</td>
                                    <td class="is-num"><span class="obe-badge obe-badge--err"><?= e(number_format((float) $wc['gap_pct'], 1)) ?>%</span></td>
                                    <td><span class="obe-badge <?= $wc['active_remedials'] > 0 ? 'obe-badge--info' : 'obe-badge--warn' ?>"><?= e((string) $wc['active_remedials']) ?> active</span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </article>

    <!-- PO Gap Diagnostic -->
    <article class="obe-card col-6">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Program Outcome Gap Register</h2>
                <p class="obe-card-sub">Highlights unmapped, low-density, and below-target POs</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead><tr><th>PO</th><th class="is-num">Mapped COs</th><th class="is-num">Achieved %</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php foreach ($gaps['po_gaps'] as $pg): ?>
                            <tr>
                                <td><strong><?= e($pg['po_code']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($pg['title']) ?></div></td>
                                <td class="is-num"><?= e((string) $pg['mapped_cos']) ?></td>
                                <td class="is-num"><?= $pg['achieved_pct'] !== null ? e(number_format((float) $pg['achieved_pct'], 1) . '%') : 'N/A' ?></td>
                                <td>
                                    <span class="obe-badge <?= $pg['status'] === 'On Target' ? 'obe-badge--ok' : ($pg['status'] === 'Below Target' || str_contains($pg['status'], 'Unmapped') ? 'obe-badge--err' : 'obe-badge--warn') ?>">
                                        <?= e($pg['status']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </article>
</section>

<script>window.OBE360_CHARTS = <?= json_encode($chartsConfig, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) ?>;</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
