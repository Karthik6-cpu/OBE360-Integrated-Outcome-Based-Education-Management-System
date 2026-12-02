<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/hod_analytics_service.php';

$user            = require_role(['hod']);
$pageTitle       = 'What-If Attainment Simulator';
$activeNav       = 'simulator';
$loadSimulatorJs = true;
$breadcrumbs     = [['label' => 'HOD Portal', 'href' => 'hod/dashboard.php'], ['label' => 'What-If Simulator']];

$courses = hod_list_courses();
$selectedCourseId = isset($_GET['course_id']) && (int) $_GET['course_id'] > 0
    ? (int) $_GET['course_id']
    : (!empty($courses) ? (int) $courses[0]['id'] : 0);

$sim = $selectedCourseId > 0 ? hod_run_whatif_simulation($selectedCourseId, []) : null;

$chartsConfig = [];
if ($sim) {
    $poLabels = [];
    $baseVals = [];
    $simVals  = [];
    foreach ($sim['po_comparison'] as $pr) {
        if ($pr['mapped_co_count'] > 0 || $pr['baseline_final_pct'] !== null) {
            $poLabels[] = $pr['po_code'];
            $baseVals[] = $pr['baseline_final_pct'] ?? 0;
            $simVals[]  = $pr['sim_final_pct'] ?? 0;
        }
    }
    $chartsConfig['simPoChart'] = [
        'type'      => 'bar',
        'isPercent' => true,
        'yMax'      => 100,
        'data'      => [
            'labels'   => $poLabels,
            'datasets' => [
                ['label' => 'Baseline PO %',  'data' => $baseVals, 'backgroundColor' => '#94A3B8', 'borderRadius' => 5],
                ['label' => 'Simulated PO %', 'data' => $simVals,  'backgroundColor' => '#4F46E5', 'borderRadius' => 5],
            ],
        ],
    ];
}

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Non-Destructive Attainment What-If Simulator</h1>
        <p>Model hypothetical Direct/Indirect scores, component weights, and NBA Level cutoffs with live Before vs After projections. <strong>Never modifies database records.</strong></p>
    </div>
    <div class="page-actions">
        <?php if (!empty($courses)): ?>
            <form method="get" style="display:flex;gap:8px;align-items:center;">
                <label class="obe-label" for="simCourseSelect" style="margin:0;">Course:</label>
                <select id="simCourseSelect" name="course_id" class="obe-select" style="width:auto;min-width:230px;" onchange="this.form.submit()">
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= e((string) $c['id']) ?>" <?= (int) $c['id'] === $selectedCourseId ? 'selected' : '' ?>>
                            <?= e($c['course_code'] . ' — ' . $c['course_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php endif; ?>
        <button type="button" id="resetSimBtn" class="obe-btn obe-btn--secondary">Reset Baseline</button>
    </div>
</section>

<div class="obe-alert obe-alert--info">
    <strong>Safe Sandbox Mode:</strong> All simulations compute in-memory projections via <code>api/simulator.php</code> and preserve live marks, surveys, thresholds, and historical snapshots untouched.
</div>

<?php if (!$sim): ?>
    <section class="obe-card"><div class="obe-empty"><div class="obe-empty-title">No active courses available for simulation</div></div></section>
<?php else:
    $c = $sim['course'];
    $sum = $sim['summary'];
?>
    <section class="kpi-grid">
        <article class="kpi-card">
            <div class="kpi-top"><span class="kpi-label">Baseline Avg CO</span><span class="kpi-icon"><?= obe_icon('chart', 18) ?></span></div>
            <div class="kpi-value" id="kpiBaseCo"><?= $sum['baseline_avg_co'] !== null ? e(number_format((float) $sum['baseline_avg_co'], 1) . '%') : 'N/A' ?></div>
            <div class="kpi-foot"><span>Live evaluated baseline</span></div>
        </article>
        <article class="kpi-card">
            <div class="kpi-top"><span class="kpi-label">Simulated Avg CO</span><span class="kpi-icon kpi-icon--teal"><?= obe_icon('trending', 18) ?></span></div>
            <div class="kpi-value" id="kpiSimCo"><?= $sum['sim_avg_co'] !== null ? e(number_format((float) $sum['sim_avg_co'], 1) . '%') : 'N/A' ?></div>
            <div class="kpi-foot"><span>What-if projection</span></div>
        </article>
        <article class="kpi-card">
            <div class="kpi-top"><span class="kpi-label">Baseline Avg PO</span><span class="kpi-icon"><?= obe_icon('target', 18) ?></span></div>
            <div class="kpi-value" id="kpiBasePo"><?= $sum['baseline_avg_po'] !== null ? e(number_format((float) $sum['baseline_avg_po'], 1) . '%') : 'N/A' ?></div>
            <div class="kpi-foot"><span>Weighted CO&ndash;PO rollup</span></div>
        </article>
        <article class="kpi-card">
            <div class="kpi-top"><span class="kpi-label">Simulated Avg PO</span><span class="kpi-icon kpi-icon--emerald"><?= obe_icon('sliders', 18) ?></span></div>
            <div class="kpi-value" id="kpiSimPo"><?= $sum['sim_avg_po'] !== null ? e(number_format((float) $sum['sim_avg_po'], 1) . '%') : 'N/A' ?></div>
            <div class="kpi-foot"><span>Projected PO average</span></div>
        </article>
    </section>

    <form id="simulatorForm" data-api-url="<?= e(app_url('api/simulator.php')) ?>" data-course-id="<?= e((string) $selectedCourseId) ?>">
        <section class="dash-grid" style="margin-bottom:20px;">
            <!-- Parameters & Hypothetical CO Inputs -->
            <article class="obe-card col-6">
                <div class="obe-card-header">
                    <div>
                        <h2 class="obe-card-title">Scenario Controls &mdash; <?= e($c['course_code']) ?></h2>
                        <p class="obe-card-sub">Adjust Direct/Indirect weights (sum = 100%), NBA levels, or hypothetical CO scores</p>
                    </div>
                    <button type="submit" id="runSimBtn" class="obe-btn">Run What-If Simulation</button>
                </div>
                <div class="obe-card-body">
                    <div class="obe-grid-2">
                        <div class="obe-field">
                            <label class="obe-label" for="simDirectW">Direct Weight %</label>
                            <input class="obe-input" id="simDirectW" name="direct_weight_pct" type="number" step="1" min="0" max="100" value="<?= e((string) $c['direct_weight_pct']) ?>">
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="simIndirectW">Indirect Weight %</label>
                            <input class="obe-input" id="simIndirectW" name="indirect_weight_pct" type="number" step="1" min="0" max="100" value="<?= e((string) $c['indirect_weight_pct']) ?>">
                        </div>
                    </div>

                    <div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-bottom:14px;">
                        <div class="obe-field" style="margin:0;">
                            <label class="obe-label" for="simL1">Level 1 Min %</label>
                            <input class="obe-input" id="simL1" name="level_1_min_pct" type="number" step="1" min="0" max="100" value="<?= e((string) $c['level_1_min_pct']) ?>">
                        </div>
                        <div class="obe-field" style="margin:0;">
                            <label class="obe-label" for="simL2">Level 2 Min %</label>
                            <input class="obe-input" id="simL2" name="level_2_min_pct" type="number" step="1" min="0" max="100" value="<?= e((string) $c['level_2_min_pct']) ?>">
                        </div>
                        <div class="obe-field" style="margin:0;">
                            <label class="obe-label" for="simL3">Level 3 Min %</label>
                            <input class="obe-input" id="simL3" name="level_3_min_pct" type="number" step="1" min="0" max="100" value="<?= e((string) $c['level_3_min_pct']) ?>">
                        </div>
                    </div>

                    <div class="obe-table-wrap">
                        <table class="obe-table">
                            <thead>
                                <tr>
                                    <th>CO</th>
                                    <th class="is-num">Base Final</th>
                                    <th>Sim Direct %</th>
                                    <th>Sim Indirect %</th>
                                    <th class="is-num">Sim Final / Delta</th>
                                </tr>
                            </thead>
                            <tbody id="simCoTbody">
                                <?php foreach ($sim['co_comparison'] as $cr): ?>
                                    <tr data-sim-co-id="<?= e((string) $cr['co_id']) ?>">
                                        <td><strong><?= e($cr['co_code']) ?></strong></td>
                                        <td class="is-num"><?= $cr['baseline_final_pct'] !== null ? e(number_format((float) $cr['baseline_final_pct'], 1) . '%') : 'N/A' ?></td>
                                        <td>
                                            <input class="obe-input" type="number" step="0.5" min="0" max="100"
                                                   data-co-direct="<?= e((string) $cr['co_id']) ?>"
                                                   data-default="<?= e($cr['baseline_direct_pct'] !== null ? (string) $cr['baseline_direct_pct'] : '') ?>"
                                                   value="<?= e($cr['baseline_direct_pct'] !== null ? (string) $cr['baseline_direct_pct'] : '') ?>"
                                                   placeholder="NULL" style="width:76px;">
                                        </td>
                                        <td>
                                            <input class="obe-input" type="number" step="0.5" min="0" max="100"
                                                   data-co-indirect="<?= e((string) $cr['co_id']) ?>"
                                                   data-default="<?= e($cr['baseline_indirect_pct'] !== null ? (string) $cr['baseline_indirect_pct'] : '') ?>"
                                                   value="<?= e($cr['baseline_indirect_pct'] !== null ? (string) $cr['baseline_indirect_pct'] : '') ?>"
                                                   placeholder="Absent" style="width:76px;">
                                        </td>
                                        <td class="is-num" data-co-result-cell>
                                            <strong><?= $cr['sim_final_pct'] !== null ? e(number_format((float) $cr['sim_final_pct'], 1) . '%') : 'N/A' ?></strong>
                                            <span class="obe-text-xs obe-text-muted">(0.0%)</span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </article>

            <!-- Live Before vs After PO Chart & Table -->
            <article class="obe-card col-6">
                <div class="obe-card-header">
                    <div>
                        <h2 class="obe-card-title">Before vs After PO Impact</h2>
                        <p class="obe-card-sub">Live weighted PO comparison updating dynamically on simulation run</p>
                    </div>
                </div>
                <div class="obe-card-body">
                    <div class="obe-chart-box" style="margin-bottom:16px;"><canvas id="simPoChart"></canvas></div>

                    <div class="obe-table-wrap">
                        <table class="obe-table">
                            <thead><tr><th>PO</th><th class="is-num">Baseline %</th><th class="is-num">Simulated %</th><th class="is-num">Delta</th><th>Sim Level</th></tr></thead>
                            <tbody id="simPoTbody">
                                <?php foreach ($sim['po_comparison'] as $pr):
                                    if ($pr['mapped_co_count'] === 0 && $pr['baseline_final_pct'] === null) continue;
                                ?>
                                    <tr>
                                        <td><strong><?= e($pr['po_code']) ?></strong></td>
                                        <td class="is-num"><?= $pr['baseline_final_pct'] !== null ? e(number_format((float) $pr['baseline_final_pct'], 1) . '%') : 'N/A' ?></td>
                                        <td class="is-num"><strong><?= $pr['sim_final_pct'] !== null ? e(number_format((float) $pr['sim_final_pct'], 1) . '%') : 'N/A' ?></strong></td>
                                        <td class="is-num">0.0%</td>
                                        <td><span class="obe-badge obe-badge--info"><?= $pr['sim_level'] !== null ? 'L' . e((string) $pr['sim_level']) : 'N/A' ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </article>
        </section>
    </form>
<?php endif; ?>

<?php if (!empty($chartsConfig)): ?>
<script>window.OBE360_CHARTS = <?= json_encode($chartsConfig, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) ?>;</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
