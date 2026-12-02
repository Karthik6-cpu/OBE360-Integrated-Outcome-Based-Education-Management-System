<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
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

$matrix = $selectedCourseId > 0 ? hod_get_co_po_matrix_data($selectedCourseId) : null;

if ($matrix && isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="obe360_co_po_matrix_' . $selectedCourseId . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'wb');
    $hdr = array_merge(['CO Code', 'Bloom'], array_map(fn($p) => $p['po_code'], $matrix['pos']));
    fputcsv($out, $hdr);
    foreach ($matrix['cos'] as $co) {
        $row = [$co['co_code'], $co['bloom_level']];
        foreach ($matrix['pos'] as $po) {
            $row[] = (int) ($matrix['matrix'][(int) $co['id']][(int) $po['id']]['level'] ?? 0);
        }
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

$pageTitle = 'CO–PO Articulation Report';
$activeNav = $user['role'] === 'hod' ? 'reports' : 'co-po';
$breadcrumbs = $user['role'] === 'hod'
    ? [['label' => 'HOD Portal', 'href' => 'hod/accreditation_reports.php'], ['label' => 'CO–PO Report']]
    : [['label' => 'Faculty Portal', 'href' => 'faculty/dashboard.php'], ['label' => 'CO–PO Report']];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header no-print">
    <div class="page-title-wrap">
        <h1>CO&ndash;PO Articulation Matrix Report</h1>
        <p>Official printable &amp; CSV-exportable correlation matrix.</p>
    </div>
    <div class="page-actions">
        <form method="get">
            <select name="course_id" class="obe-select" style="width:auto;min-width:220px;" onchange="this.form.submit()">
                <?php foreach ($courses as $c): ?>
                    <option value="<?= e((string) $c['id']) ?>" <?= (int) $c['id'] === $selectedCourseId ? 'selected' : '' ?>>
                        <?= e($c['course_code'] . ' — ' . $c['course_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
        <?php if ($matrix): ?>
            <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('reports/co_po_report.php?course_id=' . $selectedCourseId . '&export=csv')) ?>">Export CSV</a>
        <?php endif; ?>
        <button type="button" class="obe-btn" onclick="window.print()"><?= obe_icon('printer', 16) ?> <span>Print / PDF</span></button>
    </div>
</section>

<?php if (!$matrix): ?>
    <section class="obe-card"><div class="obe-empty"><div class="obe-empty-title">No matrix available</div></div></section>
<?php else: ?>
    <article class="obe-card">
        <div class="obe-card-header">
            <div><h2 class="obe-card-title">Articulation Matrix (0 = None, 1 = Low, 2 = Medium, 3 = High)</h2></div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table class="obe-table matrix-table">
                    <thead>
                        <tr>
                            <th class="matrix-co-col">CO</th>
                            <?php foreach ($matrix['pos'] as $po): ?>
                                <th><?= e($po['po_code']) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($matrix['cos'] as $co): ?>
                            <tr>
                                <td class="matrix-co-col"><strong><?= e($co['co_code']) ?></strong> (<?= e($co['bloom_level']) ?>)</td>
                                <?php foreach ($matrix['pos'] as $po):
                                    $lvl = (int) ($matrix['matrix'][(int) $co['id']][(int) $po['id']]['level'] ?? 0);
                                ?>
                                    <td class="hm-<?= e((string) $lvl) ?>"><strong><?= e((string) $lvl) ?></strong></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </article>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
