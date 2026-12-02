<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/attainment_engine.php';
require_once __DIR__ . '/../includes/hod_service.php';
require_once __DIR__ . '/../includes/faculty_service.php';

$user = require_role(['hod', 'faculty']);
$courses = $user['role'] === 'hod' ? hod_list_courses() : faculty_list_assigned_courses((int) $user['id']);

$selectedCourseId = isset($_GET['course_id']) && (int) $_GET['course_id'] > 0
    ? (int) $_GET['course_id']
    : (!empty($courses) ? (int) $courses[0]['id'] : 0);

if ($selectedCourseId > 0) {
    require_course_access($selectedCourseId, false, false);
}

$att = $selectedCourseId > 0 ? obe_compute_course_attainment($selectedCourseId, false, null) : null;

if ($att && isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="obe360_attainment_' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $att['course']['course_code']) . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'wb');
    fputcsv($out, ['Course', 'Outcome Type', 'Code', 'Direct %', 'Indirect %', 'Eff Direct Wt %', 'Eff Indirect Wt %', 'Final %', 'Target %', 'NBA Level']);
    foreach ($att['co_results'] as $cr) {
        fputcsv($out, [$att['course']['course_code'], 'CO', $cr['co_code'], $cr['direct_pct'] ?? 'N/A', $cr['indirect_pct'] ?? 'N/A', $cr['effective_direct_weight_pct'], $cr['effective_indirect_weight_pct'], $cr['final_pct'] ?? 'N/A', $cr['target_pct'], $cr['attainment_level'] ?? 'N/A']);
    }
    foreach ($att['po_results'] as $pr) {
        if ($pr['mapped_co_count'] === 0) continue;
        fputcsv($out, [$att['course']['course_code'], 'PO', $pr['po_code'], '-', '-', '-', '-', $pr['final_pct'] ?? 'N/A', $pr['target_pct'], $pr['attainment_level'] ?? 'N/A']);
    }
    fclose($out);
    exit;
}

$pageTitle = 'Accreditation Attainment Report';
$activeNav = $user['role'] === 'hod' ? 'reports' : 'attainment';
$breadcrumbs = $user['role'] === 'hod'
    ? [['label' => 'HOD Portal', 'href' => 'hod/accreditation_reports.php'], ['label' => 'Attainment Report']]
    : [['label' => 'Faculty Portal', 'href' => 'faculty/dashboard.php'], ['label' => 'Attainment Report']];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header no-print">
    <div class="page-title-wrap">
        <h1>Course CO &amp; PO Attainment Report</h1>
        <p>Printable &amp; CSV-exportable NBA attainment dossier generated directly from live MySQL evaluations.</p>
    </div>
    <div class="page-actions">
        <form method="get" style="display:flex;gap:8px;">
            <select name="course_id" class="obe-select" style="width:auto;min-width:220px;" onchange="this.form.submit()">
                <?php foreach ($courses as $c): ?>
                    <option value="<?= e((string) $c['id']) ?>" <?= (int) $c['id'] === $selectedCourseId ? 'selected' : '' ?>>
                        <?= e($c['course_code'] . ' — ' . $c['course_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
        <?php if ($att): ?>
            <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('reports/attainment_report.php?course_id=' . $selectedCourseId . '&export=csv')) ?>">Export CSV</a>
        <?php endif; ?>
        <button type="button" class="obe-btn" onclick="window.print()"><?= obe_icon('printer', 16) ?> <span>Print / PDF</span></button>
    </div>
</section>

<?php if (!$att): ?>
    <section class="obe-card"><div class="obe-empty"><div class="obe-empty-title">No course available</div></div></section>
<?php else: $c = $att['course']; ?>
    <article class="obe-card" style="margin-bottom:20px;">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title"><?= e($c['course_code'] . ' — ' . $c['course_name']) ?> (AY <?= e($c['academic_year']) ?>)</h2>
                <p class="obe-card-sub">Absent Policy: <?= e($att['absent_policy']) ?> &middot; Pass Cutoff: <?= e((string) $c['student_pass_threshold_pct']) ?>% &middot; Weights: <?= e((string) $c['direct_weight_pct']) ?>% / <?= e((string) $c['indirect_weight_pct']) ?>%</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead><tr><th>CO</th><th class="is-num">Direct %</th><th class="is-num">Indirect %</th><th>Eff. Weights</th><th class="is-num">Final %</th><th class="is-num">Target</th><th>NBA Level</th></tr></thead>
                    <tbody>
                        <?php foreach ($att['co_results'] as $cr): ?>
                            <tr>
                                <td><strong><?= e($cr['co_code']) ?></strong></td>
                                <td class="is-num"><?= $cr['direct_pct'] !== null ? e(number_format((float) $cr['direct_pct'], 1) . '%') : 'N/A' ?></td>
                                <td class="is-num"><?= $cr['indirect_pct'] !== null ? e(number_format((float) $cr['indirect_pct'], 1) . '%') : 'N/A' ?></td>
                                <td><?= e((int) $cr['effective_direct_weight_pct'] . '% / ' . (int) $cr['effective_indirect_weight_pct'] . '%') ?></td>
                                <td class="is-num"><strong><?= $cr['final_pct'] !== null ? e(number_format((float) $cr['final_pct'], 1) . '%') : 'N/A' ?></strong></td>
                                <td class="is-num"><?= e(number_format((float) $cr['target_pct'], 0)) ?>%</td>
                                <td><?= $cr['attainment_level'] !== null ? 'Level ' . e((string) $cr['attainment_level']) : 'N/A' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </article>

    <article class="obe-card">
        <div class="obe-card-header">
            <div><h2 class="obe-card-title">Weighted PO Attainment Summary</h2></div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead><tr><th>PO</th><th>Title</th><th class="is-num">Mapped COs</th><th class="is-num">PO %</th><th class="is-num">Target</th><th>Level</th></tr></thead>
                    <tbody>
                        <?php foreach ($att['po_results'] as $pr): if ($pr['mapped_co_count'] === 0) continue; ?>
                            <tr>
                                <td><strong><?= e($pr['po_code']) ?></strong></td>
                                <td><?= e($pr['title']) ?></td>
                                <td class="is-num"><?= e((string) $pr['mapped_co_count']) ?></td>
                                <td class="is-num"><strong><?= $pr['final_pct'] !== null ? e(number_format((float) $pr['final_pct'], 1) . '%') : 'N/A' ?></strong></td>
                                <td class="is-num"><?= e(number_format((float) $pr['target_pct'], 0)) ?>%</td>
                                <td><?= $pr['attainment_level'] !== null ? 'Level ' . e((string) $pr['attainment_level']) : 'N/A' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </article>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
