<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/student_service.php';

$user      = require_role(['student']);
$sid       = (int) $user['id'];
$pageTitle = 'Individual Diagnostic Analysis';
$activeNav = 'diagnostic';
$breadcrumbs = [['label' => 'Student Portal', 'href' => 'student/dashboard.php'], ['label' => 'Diagnostic Breakdown']];

$filterCourseId = isset($_GET['course_id']) && (int) $_GET['course_id'] > 0 ? (int) $_GET['course_id'] : null;
if ($filterCourseId !== null) {
    require_course_access($filterCourseId, false, false);
}

$diag = student_get_diagnostic_analysis($sid, $filterCourseId);

$coLabels = [];
$coScores = [];
$coTargets = [];
foreach ($diag['co_breakdown'] as $c) {
    $coLabels[]  = $c['label'];
    $coScores[]  = $c['pct'] ?? 0;
    $coTargets[] = $c['target'];
}
$bloomLabels = [];
$bloomScores = [];
foreach ($diag['bloom_breakdown'] as $b) {
    $bloomLabels[] = $b['level'];
    $bloomScores[] = $b['pct'];
}

$chartsConfig = [
    'diagCoChart' => [
        'type'      => 'bar',
        'isPercent' => true,
        'yMax'      => 100,
        'data'      => [
            'labels'   => $coLabels,
            'datasets' => [
                ['label' => 'My Evaluated %', 'data' => $coScores,  'backgroundColor' => '#4F46E5', 'borderRadius' => 5],
                ['label' => 'Target %',       'data' => $coTargets, 'backgroundColor' => '#CBD5E1', 'borderRadius' => 5],
            ],
        ],
    ],
    'diagBloomChart' => [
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
        <h1>Individual Diagnostic Analysis</h1>
        <p>Personal CO, Unit 1&ndash;5, and Bloom&apos;s L1&ndash;L6 mastery. Evaluated <code>0</code> marks count as <code>0%</code>; Absent, Exempted, and Unevaluated rows remain <code>NULL</code> and never penalize your average.</p>
    </div>
    <div class="page-actions">
        <form method="get" style="display:flex;gap:8px;align-items:center;">
            <label class="obe-label" for="diagCourseSelect" style="margin:0;">Course:</label>
            <select id="diagCourseSelect" name="course_id" class="obe-select" style="width:auto;min-width:220px;" onchange="this.form.submit()">
                <option value="0">All Enrolled Courses</option>
                <?php foreach ($diag['courses'] as $c): ?>
                    <option value="<?= e((string) $c['id']) ?>" <?= $filterCourseId === (int) $c['id'] ? 'selected' : '' ?>>
                        <?= e($c['course_code'] . ' — ' . $c['course_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
</section>

<section class="kpi-grid">
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Evaluated Average</span><span class="kpi-icon kpi-icon--emerald"><?= obe_icon('award', 18) ?></span></div>
        <div class="kpi-value"><?= $diag['overall_eval_pct'] !== null ? e(number_format((float) $diag['overall_eval_pct'], 1) . '%') : 'Pending' ?></div>
        <div class="kpi-foot"><span>Strictly evaluated items</span></div>
    </article>
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Absent Assessments</span><span class="kpi-icon <?= $diag['absent_count'] > 0 ? 'kpi-icon--amber' : 'kpi-icon--teal' ?>"><?= obe_icon('alert', 18) ?></span></div>
        <div class="kpi-value"><?= e((string) $diag['absent_count']) ?></div>
        <div class="kpi-foot"><span>Marked Absent (NULL)</span></div>
    </article>
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Exempted</span><span class="kpi-icon"><?= obe_icon('check-circle', 18) ?></span></div>
        <div class="kpi-value"><?= e((string) $diag['exempted_count']) ?></div>
        <div class="kpi-foot"><span>Excluded from denominator</span></div>
    </article>
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Pending Evaluation</span><span class="kpi-icon"><?= obe_icon('clock', 18) ?></span></div>
        <div class="kpi-value"><?= e((string) $diag['unevaluated_count']) ?></div>
        <div class="kpi-foot"><span>Awaiting marks (never 0)</span></div>
    </article>
</section>

<section class="dash-grid" style="margin-bottom:20px;">
    <article class="obe-card col-7">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">CO Mastery vs Target</h2>
                <p class="obe-card-sub">Calculated strictly from evaluated scores</p>
            </div>
        </div>
        <div class="obe-card-body">
            <?php if (empty($diag['co_breakdown'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No evaluated CO records in this selection</div></div>
            <?php else: ?>
                <div class="obe-chart-box"><canvas id="diagCoChart"></canvas></div>
            <?php endif; ?>
        </div>
    </article>

    <article class="obe-card col-5">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Bloom&apos;s Taxonomy (L1&ndash;L6)</h2>
                <p class="obe-card-sub">Cognitive level diagnostic profile</p>
            </div>
        </div>
        <div class="obe-card-body">
            <?php if (empty($diag['bloom_breakdown'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No evaluated Bloom scores yet</div></div>
            <?php else: ?>
                <div class="obe-chart-box"><canvas id="diagBloomChart"></canvas></div>
            <?php endif; ?>
        </div>
    </article>
</section>

<section class="dash-grid" style="margin-bottom:20px;">
    <article class="obe-card col-5">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Syllabus Unit Performance</h2>
                <p class="obe-card-sub">Unit 1&ndash;5 evaluated mastery</p>
            </div>
        </div>
        <div class="obe-card-body">
            <?php if (empty($diag['unit_breakdown'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No unit-level evaluated scores yet</div></div>
            <?php else: ?>
                <div class="metric-pair">
                    <?php foreach ($diag['unit_breakdown'] as $up):
                        $bar = $up['pct'] >= 70 ? 'obe-progress-bar--emerald' : ($up['pct'] >= 50 ? 'obe-progress-bar--teal' : 'obe-progress-bar--rose');
                    ?>
                        <div class="meter-row">
                            <div class="meter-head">
                                <span class="meter-label"><?= e($up['label']) ?></span>
                                <span class="meter-val"><?= e($up['obt'] . ' / ' . $up['max'] . ' (' . number_format((float) $up['pct'], 1) . '%)') ?></span>
                            </div>
                            <div class="obe-progress"><div class="obe-progress-bar <?= $bar ?>" style="width:<?= e((string) min(100, $up['pct'])) ?>%;"></div></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </article>

    <article class="obe-card col-7">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Assessment Status &amp; Score Summary</h2>
                <p class="obe-card-sub">Explicit attendance status vs evaluated score</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($diag['assessment_rows'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No published assessments yet</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead><tr><th>Assessment</th><th>Course</th><th>Date</th><th class="is-num">Score</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php foreach ($diag['assessment_rows'] as $ar):
                                $att = (string) $ar['attendance_status'];
                                $evCnt = (int) $ar['eval_q_count'];
                            ?>
                                <tr>
                                    <td><strong><?= e($ar['title']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($ar['type_name']) ?></div></td>
                                    <td><?= e($ar['course_code']) ?></td>
                                    <td><?= e(date('d M Y', strtotime((string) $ar['assessment_date']))) ?></td>
                                    <td class="is-num">
                                        <?php if ($att === 'present' && $evCnt > 0): ?>
                                            <strong><?= e(number_format((float) $ar['scored_marks'], 1) . ' / ' . number_format((float) $ar['eval_max'], 1)) ?></strong>
                                        <?php else: ?>
                                            <span class="obe-text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($att === 'absent'): ?>
                                            <span class="obe-badge obe-badge--err">Absent</span>
                                        <?php elseif ($att === 'exempted'): ?>
                                            <span class="obe-badge obe-badge--info">Exempted</span>
                                        <?php elseif ($att === 'present' && $evCnt > 0): ?>
                                            <span class="obe-badge obe-badge--ok">Evaluated</span>
                                        <?php else: ?>
                                            <span class="obe-badge obe-badge--warn">Pending Evaluation</span>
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
</section>

<section class="obe-card">
    <div class="obe-card-header">
        <div>
            <h2 class="obe-card-title">Question-Level Marks &amp; Rubric Feedback</h2>
            <p class="obe-card-sub">Shows exact <code>evaluation_status</code> and rubric breakdowns for each assessed question</p>
        </div>
    </div>
    <div class="obe-card-body obe-card-body--flush">
        <?php if (empty($diag['question_marks'])): ?>
            <div class="obe-empty"><div class="obe-empty-title">No question-level records yet</div></div>
        <?php else: ?>
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead><tr><th>Assessment</th><th>Q#</th><th>Unit / CO / Bloom</th><th class="is-num">Marks</th><th>Status</th><th>Rubric Feedback</th></tr></thead>
                    <tbody>
                        <?php foreach ($diag['question_marks'] as $qm):
                            $es = (string) $qm['evaluation_status'];
                        ?>
                            <tr>
                                <td><strong><?= e($qm['course_code']) ?></strong> &middot; <?= e($qm['assessment_title']) ?></td>
                                <td><strong><?= e($qm['question_number']) ?></strong></td>
                                <td>U<?= e((string) ($qm['unit_number'] ?? '-')) ?> &middot; <strong><?= e($qm['co_code'] ?? '-') ?></strong> <span class="obe-badge"><?= e($qm['bloom_level'] ?? '-') ?></span></td>
                                <td class="is-num">
                                    <?php if ($es === 'evaluated' && $qm['marks_obtained'] !== null): ?>
                                        <strong><?= e(number_format((float) $qm['marks_obtained'], 2) . ' / ' . number_format((float) $qm['max_marks'], 2)) ?></strong>
                                    <?php else: ?>
                                        <span class="obe-text-muted">NULL</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="obe-badge <?= $es === 'evaluated' ? 'obe-badge--ok' : ($es === 'absent' ? 'obe-badge--err' : ($es === 'exempted' ? 'obe-badge--info' : 'obe-badge--warn')) ?>">
                                        <?= e(ucfirst($es)) ?>
                                    </span>
                                </td>
                                <td class="obe-text-xs"><?= e($qm['rubric_summary'] ?: '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php if (!empty($chartsConfig)): ?>
<script>window.OBE360_CHARTS = <?= json_encode($chartsConfig, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) ?>;</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
