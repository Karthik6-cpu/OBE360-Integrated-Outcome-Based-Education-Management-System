<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/paper_generator.php';
require_once __DIR__ . '/../includes/dashboard_data.php';

$user      = require_role(['exam_cell', 'hod']);
$pageTitle = 'Examination Blueprint & Compliance Report';
$activeNav = 'papers';
$breadcrumbs = $user['role'] === 'hod'
    ? [['label' => 'HOD Portal', 'href' => 'hod/paper_approvals.php'], ['label' => 'Examination Report']]
    : [['label' => 'Examination Cell', 'href' => 'exam_cell/dashboard.php'], ['label' => 'Examination Report']];

$papers  = hod_list_exam_papers();
$paperId = isset($_GET['paper_id']) && (int) $_GET['paper_id'] > 0
    ? (int) $_GET['paper_id']
    : (!empty($papers) ? (int) $papers[0]['id'] : 0);

$bundle = $paperId > 0 ? exam_get_full_paper_bundle($paperId) : null;

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header no-print">
    <div class="page-title-wrap">
        <h1>Examination Blueprint &amp; OBE Compliance Report</h1>
        <p>Printable institutional verification of Unit coverage, Bloom&apos;s Taxonomy balance, CO marks, and approval audit trail.</p>
    </div>
    <div class="page-actions">
        <form method="get" style="display:flex;gap:8px;align-items:center;">
            <select name="paper_id" class="obe-select" style="width:auto;min-width:240px;" onchange="this.form.submit()">
                <?php foreach ($papers as $p): ?>
                    <option value="<?= e((string) $p['id']) ?>" <?= (int) $p['id'] === $paperId ? 'selected' : '' ?>>
                        <?= e($p['paper_code'] . ' (' . ucfirst((string) $p['status']) . ')') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
        <?php if ($bundle): ?>
            <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('exam_cell/view_paper.php?paper_id=' . $paperId)) ?>">Official Paper View</a>
        <?php endif; ?>
        <button type="button" class="obe-btn" onclick="window.print()">
            <?= obe_icon('printer', 16) ?>
            <span>Print Compliance Report</span>
        </button>
    </div>
</section>

<?php if (!$bundle): ?>
    <section class="obe-card"><div class="obe-empty"><div class="obe-empty-title">No examination paper selected</div></div></section>
<?php else:
    $ep = $bundle['paper'];
?>
    <article class="obe-card" style="margin-bottom:20px;">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title"><?= e($ep['paper_code']) ?> — Compliance Summary (v<?= e((string) $ep['version_number']) ?>)</h2>
                <p class="obe-card-sub"><?= e($ep['course_code'] . ' ' . $ep['course_name'] . ' · ' . $ep['title']) ?></p>
            </div>
            <span class="obe-badge <?= e(paper_status_badge_class((string) $ep['status'])) ?>"><?= e(ucfirst((string) $ep['status'])) ?></span>
        </div>
        <div class="obe-card-body">
            <div class="obe-grid-2" style="margin-bottom:16px;">
                <div>
                    <h3 style="margin-bottom:8px;">Unit &amp; CO Marks Distribution</h3>
                    <div class="obe-table-wrap" style="border:1px solid var(--obe-border);border-radius:8px;">
                        <table class="obe-table">
                            <thead><tr><th>Dimension</th><th>Marks Breakdown</th></tr></thead>
                            <tbody>
                                <tr><td><strong>Syllabus Units</strong></td><td><?= e(implode(', ', array_map(fn($k, $v) => "$k: {$v}m", array_keys($bundle['unit_dist']), $bundle['unit_dist']))) ?></td></tr>
                                <tr><td><strong>Course Outcomes</strong></td><td><?= e(implode(', ', array_map(fn($k, $v) => "$k: {$v}m", array_keys($bundle['co_dist']), $bundle['co_dist']))) ?></td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div>
                    <h3 style="margin-bottom:8px;">Cognitive &amp; Difficulty Mix</h3>
                    <div class="obe-table-wrap" style="border:1px solid var(--obe-border);border-radius:8px;">
                        <table class="obe-table">
                            <thead><tr><th>Dimension</th><th>Marks Breakdown</th></tr></thead>
                            <tbody>
                                <tr><td><strong>Bloom&apos;s Levels</strong></td><td><?= e(implode(', ', array_map(fn($k, $v) => "$k: {$v}m", array_keys($bundle['bloom_dist']), $bundle['bloom_dist']))) ?></td></tr>
                                <tr><td><strong>Difficulty</strong></td><td><?= e(implode(', ', array_map(fn($k, $v) => "$k: {$v}m", array_keys($bundle['diff_dist']), $bundle['diff_dist']))) ?></td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <h3 style="margin-bottom:8px;">Selected Questions Audit Table</h3>
            <div class="obe-table-wrap" style="margin-bottom:18px;">
                <table class="obe-table">
                    <thead><tr><th>Q#</th><th>Section</th><th>Unit</th><th>CO</th><th>Bloom</th><th>Difficulty</th><th class="is-num">Marks</th></tr></thead>
                    <tbody>
                        <?php foreach ($bundle['questions'] as $q): ?>
                            <tr>
                                <td><strong><?= e($q['question_number']) ?></strong></td>
                                <td><?= e($q['section_name']) ?></td>
                                <td>Unit <?= e((string) $q['unit_number']) ?></td>
                                <td><strong><?= e($q['co_code']) ?></strong></td>
                                <td><span class="obe-badge"><?= e($q['bloom_level']) ?></span></td>
                                <td><?= e(ucfirst((string) $q['difficulty'])) ?></td>
                                <td class="is-num"><?= e(number_format((float) $q['allocated_marks'], 1)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <h3 style="margin-bottom:8px;">Version Governance &amp; Sign-Off History</h3>
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead><tr><th>Version</th><th>Action</th><th>Actor</th><th>Comments / Justification</th><th>Timestamp</th></tr></thead>
                    <tbody>
                        <?php foreach ($bundle['history'] as $h): ?>
                            <tr>
                                <td>v<?= e((string) $h['version_number']) ?></td>
                                <td><span class="obe-badge"><?= e(ucwords(str_replace('_', ' ', (string) $h['action']))) ?></span></td>
                                <td><?= e($h['reviewer_name']) ?></td>
                                <td><?= e($h['comments']) ?></td>
                                <td><?= e(date('d M Y, H:i', strtotime((string) $h['created_at']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </article>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
