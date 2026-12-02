<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/hod_analytics_service.php';

$user      = require_role(['hod']);
$pageTitle = 'Detailed CO–PO Coverage Heatmap';
$activeNav = 'heatmap';
$breadcrumbs = [['label' => 'HOD Portal', 'href' => 'hod/dashboard.php'], ['label' => 'Coverage Heatmap']];

$courseId = isset($_GET['course_id']) && (int) $_GET['course_id'] > 0 ? (int) $_GET['course_id'] : null;
$category = in_array(strtoupper((string) ($_GET['cat'] ?? 'all')), ['PO', 'PSO'], true)
    ? strtoupper((string) $_GET['cat'])
    : 'all';

$hm = hod_get_institutional_coverage_heatmap($courseId, $category);

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Institutional CO&ndash;PO Coverage Heatmap</h1>
        <p>Cross-course curriculum articulation matrix identifying strong, moderate, poorly covered, and unmapped Program Outcomes.</p>
    </div>
    <div class="page-actions">
        <form method="get" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
            <select name="course_id" class="obe-select" style="width:auto;min-width:210px;" onchange="this.form.submit()" aria-label="Filter by course">
                <option value="0">All Active Courses</option>
                <?php foreach ($hm['courses'] as $c): ?>
                    <option value="<?= e((string) $c['id']) ?>" <?= $courseId === (int) $c['id'] ? 'selected' : '' ?>>
                        <?= e($c['course_code'] . ' — ' . $c['course_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="cat" class="obe-select" style="width:auto;" onchange="this.form.submit()" aria-label="Filter outcome category">
                <option value="all" <?= $category === 'all' ? 'selected' : '' ?>>All POs &amp; PSOs</option>
                <option value="PO" <?= $category === 'PO' ? 'selected' : '' ?>>PO Only</option>
                <option value="PSO" <?= $category === 'PSO' ? 'selected' : '' ?>>PSO Only</option>
            </select>
        </form>
        <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('hod/co_po_matrix.php')) ?>">
            <?= obe_icon('grid', 16) ?>
            <span>Edit Course Matrix</span>
        </a>
    </div>
</section>

<?php if (!empty($hm['unmapped_pos']) || !empty($hm['unmapped_cos'])): ?>
    <div class="obe-alert obe-alert--warn">
        <strong>Curriculum Coverage Warnings:</strong>
        <?php if (!empty($hm['unmapped_pos'])): ?>
            Unmapped POs (0 mapped COs): <strong><?= e(implode(', ', $hm['unmapped_pos'])) ?></strong>.
        <?php endif; ?>
        <?php if (!empty($hm['unmapped_cos'])): ?>
            Unmapped COs: <strong><?= e(implode(', ', $hm['unmapped_cos'])) ?></strong>.
        <?php endif; ?>
    </div>
<?php endif; ?>

<section class="kpi-grid">
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Strong POs</span><span class="kpi-icon kpi-icon--emerald"><?= obe_icon('check-circle', 18) ?></span></div>
        <div class="kpi-value"><?= e((string) count($hm['strong_pos'])) ?></div>
        <div class="kpi-foot"><span><?= !empty($hm['strong_pos']) ? e(implode(', ', $hm['strong_pos'])) : 'Avg weight >= 2.2' ?></span></div>
    </article>
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Poorly Covered POs</span><span class="kpi-icon kpi-icon--amber"><?= obe_icon('alert', 18) ?></span></div>
        <div class="kpi-value"><?= e((string) count($hm['poor_pos'])) ?></div>
        <div class="kpi-foot"><span><?= !empty($hm['poor_pos']) ? e(implode(', ', $hm['poor_pos'])) : 'None detected' ?></span></div>
    </article>
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Unmapped POs</span><span class="kpi-icon <?= !empty($hm['unmapped_pos']) ? 'kpi-icon--amber' : 'kpi-icon--emerald' ?>"><?= obe_icon('target', 18) ?></span></div>
        <div class="kpi-value"><?= e((string) count($hm['unmapped_pos'])) ?></div>
        <div class="kpi-foot"><span><?= !empty($hm['unmapped_pos']) ? e(implode(', ', $hm['unmapped_pos'])) : 'All POs mapped' ?></span></div>
    </article>
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Evaluated COs</span><span class="kpi-icon"><?= obe_icon('book', 18) ?></span></div>
        <div class="kpi-value"><?= e((string) count($hm['cos'])) ?></div>
        <div class="kpi-foot"><span>Across <?= e((string) count($hm['filtered_courses'])) ?> course(s)</span></div>
    </article>
</section>

<!-- Institutional Course x PO Rollup Heatmap -->
<section class="obe-card" style="margin-bottom:20px;">
    <div class="obe-card-header">
        <div>
            <h2 class="obe-card-title">Course &times; Program Outcome Articulation Density</h2>
            <p class="obe-card-sub">Average correlation strength (0&ndash;3) and mapped CO count per course</p>
        </div>
    </div>
    <div class="obe-card-body obe-card-body--flush">
        <?php if (empty($hm['filtered_courses']) || empty($hm['pos'])): ?>
            <div class="obe-empty"><div class="obe-empty-title">No course or PO coverage data available</div></div>
        <?php else: ?>
            <div class="obe-table-wrap">
                <table class="obe-table matrix-table">
                    <thead>
                        <tr>
                            <th class="matrix-co-col">Course</th>
                            <?php foreach ($hm['pos'] as $po): ?>
                                <th title="<?= e($po['title']) ?>"><?= e($po['po_code']) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($hm['filtered_courses'] as $c):
                            $cid = (int) $c['id'];
                        ?>
                            <tr>
                                <td class="matrix-co-col">
                                    <strong><?= e($c['course_code']) ?></strong>
                                    <div class="obe-text-xs obe-text-muted"><?= e($c['course_name']) ?></div>
                                </td>
                                <?php foreach ($hm['pos'] as $po):
                                    $pid = (int) $po['id'];
                                    $cell = $hm['course_po_cells'][$cid][$pid] ?? ['count' => 0, 'avg' => 0.0];
                                    $band = $cell['count'] === 0 ? 0 : ($cell['avg'] >= 2.5 ? 3 : ($cell['avg'] >= 1.5 ? 2 : 1));
                                ?>
                                    <td class="hm-<?= e((string) $band) ?>" title="<?= e($c['course_code'] . ' -> ' . $po['po_code'] . ': ' . $cell['count'] . ' CO(s), Avg ' . $cell['avg']) ?>">
                                        <?php if ($cell['count'] === 0): ?>
                                            <span style="opacity:0.6;">0</span>
                                        <?php else: ?>
                                            <strong><?= e(number_format((float) $cell['avg'], 1)) ?></strong>
                                            <div style="font-size:10px;opacity:0.85;"><?= e((string) $cell['count']) ?> CO</div>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- Detailed Per-CO Heatmap + PO Coverage Directory -->
<section class="dash-grid">
    <article class="obe-card col-7">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Detailed CO &times; PO Correlation Grid</h2>
                <p class="obe-card-sub">Granular correlation levels (0 = None, 1 = Low, 2 = Medium, 3 = High)</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($hm['cos'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No Course Outcomes available</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table matrix-table">
                        <thead>
                            <tr>
                                <th class="matrix-co-col">Outcome</th>
                                <?php foreach ($hm['pos'] as $po): ?>
                                    <th><?= e($po['po_code']) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($hm['cos'] as $co):
                                $coId = (int) $co['co_id'];
                            ?>
                                <tr>
                                    <td class="matrix-co-col">
                                        <strong><?= e($co['course_code'] . ' ' . $co['co_code']) ?></strong>
                                        <span class="obe-badge" style="margin-left:4px;"><?= e($co['bloom_level']) ?></span>
                                    </td>
                                    <?php foreach ($hm['pos'] as $po):
                                        $lvl = (int) ($hm['matrix'][$coId][(int) $po['id']] ?? 0);
                                    ?>
                                        <td class="hm-<?= e((string) $lvl) ?>"><strong><?= e((string) $lvl) ?></strong></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </article>

    <article class="obe-card col-5">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">PO Coverage Health</h2>
                <p class="obe-card-sub">Course participation and mapping intensity per outcome</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead><tr><th>PO</th><th class="is-num">COs</th><th class="is-num">Avg Wt</th><th>Band</th></tr></thead>
                    <tbody>
                        <?php foreach ($hm['po_summary'] as $ps): ?>
                            <tr>
                                <td><strong><?= e($ps['po_code']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($ps['title']) ?></div></td>
                                <td class="is-num"><?= e((string) $ps['mapped_cos']) ?> <span class="obe-text-xs obe-text-muted">(<?= e((string) $ps['course_count']) ?>c)</span></td>
                                <td class="is-num"><?= e(number_format((float) $ps['avg_weight'], 2)) ?></td>
                                <td>
                                    <span class="obe-badge <?= $ps['coverage_band'] === 'Strong' ? 'obe-badge--ok' : ($ps['coverage_band'] === 'Moderate' ? 'obe-badge--info' : ($ps['coverage_band'] === 'Poor' ? 'obe-badge--warn' : 'obe-badge--err')) ?>">
                                        <?= e($ps['coverage_band']) ?>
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

<?php require __DIR__ . '/../includes/footer.php'; ?>
