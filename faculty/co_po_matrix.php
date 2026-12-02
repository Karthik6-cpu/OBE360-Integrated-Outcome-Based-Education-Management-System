<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/faculty_service.php';

$user           = require_role(['faculty']);
$fid            = (int) $user['id'];
$pageTitle      = 'CO–PO Mapping Matrix';
$activeNav      = 'co-po';
$loadHodAdminJs = true;
$breadcrumbs    = [['label' => 'Faculty Portal', 'href' => 'faculty/dashboard.php'], ['label' => 'CO–PO Matrix']];

$courses = faculty_list_assigned_courses($fid);

if (isset($_GET['course_id']) && (int) $_GET['course_id'] > 0) {
    require_course_access((int) $_GET['course_id'], false, false);
    $selectedCourseId = (int) $_GET['course_id'];
} else {
    $selectedCourseId = !empty($courses) ? (int) $courses[0]['id'] : 0;
}

$selectedCourse = null;
foreach ($courses as $c) {
    if ((int) $c['id'] === $selectedCourseId) {
        $selectedCourse = $c;
        break;
    }
}

$matrixData = $selectedCourse ? hod_get_co_po_matrix_data((int) $selectedCourse['id']) : null;

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>CO&ndash;PO Articulation Matrix</h1>
        <p>Define correlation strength (0 = None, 1 = Low, 2 = Medium, 3 = High) between your Course Outcomes and Program Outcomes.</p>
    </div>
    <div class="page-actions">
        <?php if (!empty($courses)): ?>
            <form method="get" style="display:flex;gap:8px;align-items:center;">
                <label class="obe-label" for="courseSelect" style="margin:0;">Course:</label>
                <select id="courseSelect" name="course_id" class="obe-select" style="width:auto;min-width:240px;" onchange="this.form.submit()">
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= e((string) $c['id']) ?>" <?= (int) $c['id'] === $selectedCourseId ? 'selected' : '' ?>>
                            <?= e($c['course_code'] . ' — ' . $c['course_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php if ($matrixData === null || empty($matrixData['cos']) || empty($matrixData['pos'])): ?>
    <section class="obe-card">
        <div class="obe-empty">
            <div class="obe-empty-title">CO&ndash;PO Matrix unavailable</div>
            <div class="obe-text-xs">Ensure the selected assigned course has active Course Outcomes configured.</div>
        </div>
    </section>
<?php else: ?>
    <?php if (!empty($matrixData['unmapped_cos']) || !empty($matrixData['unmapped_pos'])): ?>
        <div class="obe-alert obe-alert--warn">
            <strong>Mapping Warnings:</strong>
            <?php if (!empty($matrixData['unmapped_cos'])): ?>
                Unmapped COs: <?= e(implode(', ', $matrixData['unmapped_cos'])) ?>.
            <?php endif; ?>
            <?php if (!empty($matrixData['unmapped_pos'])): ?>
                Unmapped POs in this course: <?= e(implode(', ', $matrixData['unmapped_pos'])) ?>.
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <section class="kpi-grid">
        <article class="kpi-card">
            <div class="kpi-top"><span class="kpi-label">Matrix Coverage</span><span class="kpi-icon"><?= obe_icon('grid', 18) ?></span></div>
            <div class="kpi-value" id="matrixCoverageBadge"><?= e($matrixData['mapped_cells'] . ' / ' . $matrixData['total_cells'] . ' (' . $matrixData['coverage_pct'] . '%)') ?></div>
            <div class="kpi-foot"><span>Active correlations (&gt; 0)</span></div>
        </article>
        <article class="kpi-card">
            <div class="kpi-top"><span class="kpi-label">Unmapped COs</span><span class="kpi-icon <?= !empty($matrixData['unmapped_cos']) ? 'kpi-icon--amber' : 'kpi-icon--emerald' ?>"><?= obe_icon('alert', 18) ?></span></div>
            <div class="kpi-value"><?= e((string) count($matrixData['unmapped_cos'])) ?></div>
            <div class="kpi-foot"><span><?= !empty($matrixData['unmapped_cos']) ? e(implode(', ', $matrixData['unmapped_cos'])) : 'Every CO mapped' ?></span></div>
        </article>
        <article class="kpi-card">
            <div class="kpi-top"><span class="kpi-label">POs Covered</span><span class="kpi-icon kpi-icon--teal"><?= obe_icon('target', 18) ?></span></div>
            <div class="kpi-value"><?= e((string) (count($matrixData['pos']) - count($matrixData['unmapped_pos']))) ?> / <?= e((string) count($matrixData['pos'])) ?></div>
            <div class="kpi-foot"><span>Active Program Outcomes</span></div>
        </article>
    </section>

    <section class="obe-card" style="margin-bottom:20px;">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title"><?= e($selectedCourse['course_code'] . ' — ' . $selectedCourse['course_name']) ?> Correlation Heatmap</h2>
                <p class="obe-card-sub">0 = No correlation &middot; 1 = Low &middot; 2 = Medium &middot; 3 = High (changes saved atomically with audit diff)</p>
            </div>
            <button type="button" class="obe-btn" id="saveCoPoMatrixBtn">
                <?= obe_icon('check-circle', 16) ?>
                <span>Save CO&ndash;PO Matrix</span>
            </button>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <form id="coPoMatrixForm" data-api-url="<?= e(app_url('api/co_po_matrix.php')) ?>" data-course-id="<?= e((string) $selectedCourse['id']) ?>">
                <div class="obe-table-wrap">
                    <table class="obe-table matrix-table">
                        <thead>
                            <tr>
                                <th class="matrix-co-col">Course Outcome</th>
                                <?php foreach ($matrixData['pos'] as $po): ?>
                                    <th title="<?= e($po['title']) ?>"><?= e($po['po_code']) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($matrixData['cos'] as $co): ?>
                                <tr>
                                    <td class="matrix-co-col">
                                        <strong><?= e($co['co_code']) ?></strong>
                                        <span class="obe-badge" style="margin-left:6px;"><?= e($co['bloom_level']) ?></span>
                                        <div class="obe-text-xs obe-text-muted"><?= e(mb_strimwidth((string) $co['description'], 0, 52, '...')) ?></div>
                                    </td>
                                    <?php foreach ($matrixData['pos'] as $po):
                                        $lvl = (int) ($matrixData['matrix'][(int) $co['id']][(int) $po['id']]['level'] ?? 0);
                                    ?>
                                        <td class="hm-<?= e((string) $lvl) ?>">
                                            <select class="matrix-cell-select"
                                                    data-co-id="<?= e((string) $co['id']) ?>"
                                                    data-po-id="<?= e((string) $po['id']) ?>"
                                                    aria-label="<?= e($co['co_code'] . ' to ' . $po['po_code']) ?>">
                                                <?php for ($v = 0; $v <= 3; $v++): ?>
                                                    <option value="<?= $v ?>" <?= $lvl === $v ? 'selected' : '' ?>><?= $v ?></option>
                                                <?php endfor; ?>
                                            </select>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </form>
        </div>
    </section>

    <section class="obe-card">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Program Outcome Coverage Breakdown</h2>
                <p class="obe-card-sub">Count of mapped COs and cumulative correlation weight per PO</p>
            </div>
        </div>
        <div class="obe-card-body">
            <div class="coverage-grid">
                <?php foreach ($matrixData['po_coverage'] as $pc): ?>
                    <div class="coverage-pill <?= (int) $pc['mapped'] === 0 ? 'is-unmapped' : ((int) $pc['sum_weight'] >= 5 ? 'is-strong' : 'is-weak') ?>">
                        <div class="coverage-code"><?= e($pc['po_code']) ?></div>
                        <div class="coverage-stat"><?= e((string) $pc['mapped']) ?> COs</div>
                        <div class="coverage-stat">Weight: <?= e((string) $pc['sum_weight']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
