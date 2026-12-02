<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/faculty_service.php';

$user      = require_role(['faculty']);
$fid       = (int) $user['id'];
$pageTitle = 'CO & PO Attainment Engine';
$activeNav = 'attainment';
$breadcrumbs = [['label' => 'Faculty Portal', 'href' => 'faculty/dashboard.php'], ['label' => 'CO/PO Attainment']];

$error = null;
$courses = faculty_list_assigned_courses($fid);

if (isset($_GET['course_id']) && (int) $_GET['course_id'] > 0) {
    require_course_access((int) $_GET['course_id'], false, false);
    $selectedCourseId = (int) $_GET['course_id'];
} else {
    $selectedCourseId = !empty($courses) ? (int) $courses[0]['id'] : 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);
    $action = (string) ($_POST['action'] ?? '');
    $cid = (int) ($_POST['course_id'] ?? $selectedCourseId);
    require_course_access($cid, false, true);
    $selectedCourseId = $cid;

    try {
        if ($action === 'save_indirect') {
            faculty_save_indirect_attainment(
                $cid,
                (int) ($_POST['co_id'] ?? 0),
                (int) ($_POST['survey_responses_count'] ?? 0),
                (float) ($_POST['indirect_attainment_pct'] ?? -1),
                (string) ($_POST['remarks'] ?? ''),
                $fid
            );
            obe_compute_course_attainment($cid, true, $fid);
            set_flash('info', 'Indirect survey saved and CO/PO attainment snapshots recalculated.');
            redirect('faculty/attainment.php?course_id=' . $cid);
        } elseif ($action === 'recalculate') {
            obe_compute_course_attainment($cid, true, $fid);
            set_flash('info', 'Course CO & PO attainment snapshots recalculated and persisted.');
            redirect('faculty/attainment.php?course_id=' . $cid);
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$att = $selectedCourseId > 0 ? obe_compute_course_attainment($selectedCourseId, false, null) : null;
$chartsConfig = [];
if ($att) {
    $labels = [];
    $directs = [];
    $finals = [];
    $targets = [];
    foreach ($att['co_results'] as $cr) {
        $labels[]  = $cr['co_code'];
        $directs[] = $cr['direct_pct'] ?? 0;
        $finals[]  = $cr['final_pct'] ?? 0;
        $targets[] = $cr['target_pct'];
    }
    $chartsConfig['facultyEngineCoChart'] = [
        'type'      => 'bar',
        'isPercent' => true,
        'yMax'      => 100,
        'data'      => [
            'labels'   => $labels,
            'datasets' => [
                ['label' => 'Direct CO %',  'data' => $directs, 'backgroundColor' => '#0D9488', 'borderRadius' => 5],
                ['label' => 'Final CO %',   'data' => $finals,  'backgroundColor' => '#4F46E5', 'borderRadius' => 5],
                ['label' => 'Target %',     'data' => $targets, 'backgroundColor' => '#CBD5E1', 'borderRadius' => 5],
            ],
        ],
    ];
}

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>CO &amp; PO Attainment Engine</h1>
        <p>Direct + Indirect CO normalization (100% Direct when Indirect is absent), configurable NBA Level 0&ndash;3 cutoffs, and weighted PO aggregation.</p>
    </div>
    <div class="page-actions">
        <?php if (!empty($courses)): ?>
            <form method="get" style="display:flex;gap:8px;align-items:center;">
                <select name="course_id" class="obe-select" style="width:auto;min-width:230px;" onchange="this.form.submit()">
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= e((string) $c['id']) ?>" <?= (int) $c['id'] === $selectedCourseId ? 'selected' : '' ?>>
                            <?= e($c['course_code'] . ' — ' . $c['course_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php endif; ?>
        <?php if ($att): ?>
            <form method="post" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="recalculate">
                <input type="hidden" name="course_id" value="<?= e((string) $selectedCourseId) ?>">
                <button class="obe-btn" type="submit"><?= obe_icon('chart', 16) ?> <span>Recalculate &amp; Save Snapshots</span></button>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php if ($error): ?>
    <div class="obe-alert obe-alert--err"><?= e($error) ?></div>
<?php endif; ?>

<?php if (!$att): ?>
    <section class="obe-card"><div class="obe-empty"><div class="obe-empty-title">No assigned courses found</div></div></section>
<?php else:
    $c = $att['course'];
?>
    <?php if ($att['has_incomplete_grading']): ?>
        <div class="obe-alert obe-alert--warn">
            <strong>Incomplete Grading Warning:</strong>
            <?= e(implode(' ', $att['incomplete_warnings'])) ?> Unevaluated rows remain <code>NULL</code> and never distort scores as 0.
        </div>
    <?php endif; ?>

    <section class="kpi-grid">
        <article class="kpi-card">
            <div class="kpi-top"><span class="kpi-label">Configured Weights</span><span class="kpi-icon"><?= obe_icon('sliders', 18) ?></span></div>
            <div class="kpi-value"><?= e(number_format((float) $c['direct_weight_pct'], 0) . '% / ' . number_format((float) $c['indirect_weight_pct'], 0) . '%') ?></div>
            <div class="kpi-foot"><span>Direct / Indirect (normalized when absent)</span></div>
        </article>
        <article class="kpi-card">
            <div class="kpi-top"><span class="kpi-label">Student Pass Cutoff</span><span class="kpi-icon kpi-icon--teal"><?= obe_icon('check-circle', 18) ?></span></div>
            <div class="kpi-value"><?= e(number_format((float) $c['student_pass_threshold_pct'], 0)) ?>%</div>
            <div class="kpi-foot"><span>Absent Policy: <strong><?= e($att['absent_policy']) ?></strong></span></div>
        </article>
        <article class="kpi-card">
            <div class="kpi-top"><span class="kpi-label">NBA Level Cutoffs</span><span class="kpi-icon"><?= obe_icon('award', 18) ?></span></div>
            <div class="kpi-value" style="font-size:18px;">L1 &ge;<?= e((string) (int) $c['level_1_min_pct']) ?> · L2 &ge;<?= e((string) (int) $c['level_2_min_pct']) ?> · L3 &ge;<?= e((string) (int) $c['level_3_min_pct']) ?></div>
            <div class="kpi-foot"><span>HOD-configured percentage thresholds</span></div>
        </article>
    </section>

    <section class="dash-grid" style="margin-bottom:20px;">
        <article class="obe-card col-7">
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title">Course Outcome Attainment Comparison</h2>
                    <p class="obe-card-sub"><?= e($c['course_code'] . ' — ' . $c['course_name']) ?></p>
                </div>
            </div>
            <div class="obe-card-body">
                <div class="obe-chart-box"><canvas id="facultyEngineCoChart"></canvas></div>
            </div>
        </article>

        <article class="obe-card col-5">
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title">Record Indirect Survey Attainment</h2>
                    <p class="obe-card-sub">Academic Year <?= e($c['academic_year']) ?> exit survey per CO</p>
                </div>
            </div>
            <div class="obe-card-body">
                <form method="post" data-prevent-double-submit>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_indirect">
                    <input type="hidden" name="course_id" value="<?= e((string) $selectedCourseId) ?>">

                    <div class="obe-field">
                        <label class="obe-label" for="ind_co">Course Outcome</label>
                        <select class="obe-select" id="ind_co" name="co_id" required>
                            <?php foreach ($att['co_results'] as $cr): ?>
                                <option value="<?= e((string) $cr['co_id']) ?>"><?= e($cr['co_code'] . ' (Target ' . $cr['target_pct'] . '%)') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="obe-grid-2">
                        <div class="obe-field">
                            <label class="obe-label" for="ind_pct">Indirect %</label>
                            <input class="obe-input" id="ind_pct" name="indirect_attainment_pct" type="number" step="0.5" min="0" max="100" required placeholder="e.g. 76">
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="ind_cnt">Responses</label>
                            <input class="obe-input" id="ind_cnt" name="survey_responses_count" type="number" min="0" required value="40">
                        </div>
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="ind_rem">Survey Notes</label>
                        <input class="obe-input" id="ind_rem" name="remarks" placeholder="Course exit feedback summary">
                    </div>
                    <button class="obe-btn obe-btn--secondary obe-btn--full" type="submit">Save Indirect Survey &amp; Recompute</button>
                </form>
            </div>
        </article>
    </section>

    <!-- CO Results Table -->
    <section class="obe-card" style="margin-bottom:20px;">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Course Outcome Attainment Breakdown</h2>
                <p class="obe-card-sub">Normalized weights reflect actual availability (100% / 0% whenever Indirect data is absent)</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead>
                        <tr>
                            <th>CO</th>
                            <th class="is-num">Direct %</th>
                            <th class="is-num">Indirect %</th>
                            <th>Effective Weights (D / I)</th>
                            <th class="is-num">Final %</th>
                            <th class="is-num">Target %</th>
                            <th>NBA Level</th>
                            <th>Cohort Status (P / Att / Abs / Ex / Un)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($att['co_results'] as $cr): ?>
                            <tr>
                                <td><strong><?= e($cr['co_code']) ?></strong> <span class="obe-badge"><?= e($cr['bloom_level']) ?></span></td>
                                <td class="is-num"><?= $cr['direct_pct'] !== null ? e(number_format((float) $cr['direct_pct'], 1) . '%') : 'N/A' ?></td>
                                <td class="is-num"><?= $cr['indirect_pct'] !== null ? e(number_format((float) $cr['indirect_pct'], 1) . '%') : 'Not Recorded' ?></td>
                                <td><span class="obe-badge obe-badge--info"><?= e(number_format((float) $cr['effective_direct_weight_pct'], 0) . '% / ' . number_format((float) $cr['effective_indirect_weight_pct'], 0) . '%') ?></span></td>
                                <td class="is-num"><strong><?= $cr['final_pct'] !== null ? e(number_format((float) $cr['final_pct'], 1) . '%') : 'N/A' ?></strong></td>
                                <td class="is-num"><?= e(number_format((float) $cr['target_pct'], 0)) ?>%</td>
                                <td>
                                    <?php if ($cr['attainment_level'] === null): ?>
                                        <span class="obe-badge obe-badge--muted">N/A</span>
                                    <?php else: ?>
                                        <span class="obe-badge <?= $cr['below_target'] ? 'obe-badge--warn' : 'obe-badge--ok' ?>">Level <?= e((string) $cr['attainment_level']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="obe-text-xs">
                                    <?= e($cr['students_present_evaluated'] . ' / ' . $cr['students_attained'] . ' / ' . $cr['students_absent'] . ' / ' . $cr['students_exempted'] . ' / ' . $cr['students_unevaluated']) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- Course Weighted PO Attainment & Student Mastery -->
    <section class="dash-grid">
        <article class="obe-card col-6">
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title">Course Weighted PO Attainment</h2>
                    <p class="obe-card-sub">Weighted by CO&ndash;PO correlation (0-correlation cells strictly excluded)</p>
                </div>
            </div>
            <div class="obe-card-body obe-card-body--flush">
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead><tr><th>PO</th><th class="is-num">Mapped COs</th><th class="is-num">PO %</th><th class="is-num">Target</th><th>Level</th></tr></thead>
                        <tbody>
                            <?php foreach ($att['po_results'] as $pr): ?>
                                <tr>
                                    <td><strong><?= e($pr['po_code']) ?></strong></td>
                                    <td class="is-num"><?= e((string) $pr['mapped_co_count']) ?></td>
                                    <td class="is-num"><strong><?= $pr['final_pct'] !== null ? e(number_format((float) $pr['final_pct'], 1) . '%') : 'N/A' ?></strong></td>
                                    <td class="is-num"><?= e(number_format((float) $pr['target_pct'], 0)) ?>%</td>
                                    <td><span class="obe-badge <?= $pr['attainment_level'] === null ? 'obe-badge--muted' : 'obe-badge--ok' ?>"><?= $pr['attainment_level'] !== null ? 'Level ' . e((string) $pr['attainment_level']) : 'N/A' ?></span></td>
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
                    <h2 class="obe-card-title">Student CO Mastery Breakdown</h2>
                    <p class="obe-card-sub">Individual evaluated CO mastery % across enrolled cohort</p>
                </div>
            </div>
            <div class="obe-card-body obe-card-body--flush">
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <?php foreach ($att['co_results'] as $cr): ?>
                                    <th class="is-num"><?= e($cr['co_code']) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($att['student_mastery'] as $sm): ?>
                                <tr>
                                    <td><strong><?= e($sm['roll_number']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($sm['full_name']) ?></div></td>
                                    <?php foreach ($att['co_results'] as $cr):
                                        $val = $sm['co_scores'][(int) $cr['co_id']] ?? null;
                                    ?>
                                        <td class="is-num">
                                            <?php if ($val === null): ?>
                                                <span class="obe-text-muted">N/A</span>
                                            <?php else: ?>
                                                <span class="obe-badge <?= $val < (float) $c['student_pass_threshold_pct'] ? 'obe-badge--warn' : 'obe-badge--ok' ?>"><?= e(number_format((float) $val, 1)) ?>%</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </article>
    </section>
<?php endif; ?>

<?php if (!empty($chartsConfig)): ?>
<script>window.OBE360_CHARTS = <?= json_encode($chartsConfig, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) ?>;</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
