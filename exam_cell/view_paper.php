<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/paper_generator.php';
require_once __DIR__ . '/../includes/dashboard_data.php';

$user      = require_role(['exam_cell', 'hod']);
$pageTitle = 'Official University Examination Paper';
$activeNav = 'papers';
$breadcrumbs = $user['role'] === 'hod'
    ? [['label' => 'HOD Portal', 'href' => 'hod/paper_approvals.php'], ['label' => 'Official Exam Paper']]
    : [['label' => 'Examination Cell', 'href' => 'exam_cell/dashboard.php'], ['label' => 'Official Exam Paper']];

$papers  = hod_list_exam_papers();
$paperId = isset($_GET['paper_id']) && (int) $_GET['paper_id'] > 0
    ? (int) $_GET['paper_id']
    : (!empty($papers) ? (int) $papers[0]['id'] : 0);
$showKey = !empty($_GET['show_key']);

$bundle = null;
if ($paperId > 0) {
    try {
        $bundle = exam_get_full_paper_bundle($paperId);
    } catch (Throwable $e) {
        $bundle = null;
    }
}

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header no-print">
    <div class="page-title-wrap">
        <h1>Official University Examination Paper</h1>
        <p>Print-ready layout formatted for institutional examination conduct and accreditation archival.</p>
    </div>
    <div class="page-actions">
        <form method="get" style="display:flex;gap:8px;align-items:center;">
            <select name="paper_id" class="obe-select" style="width:auto;min-width:230px;" onchange="this.form.submit()">
                <?php foreach ($papers as $p): ?>
                    <option value="<?= e((string) $p['id']) ?>" <?= (int) $p['id'] === $paperId ? 'selected' : '' ?>>
                        <?= e($p['paper_code'] . ' (' . ucfirst((string) $p['status']) . ')') ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if ($showKey): ?>
                <input type="hidden" name="show_key" value="1">
            <?php endif; ?>
        </form>
        <?php if ($bundle): ?>
            <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('exam_cell/view_paper.php?paper_id=' . $paperId . ($showKey ? '' : '&show_key=1'))) ?>">
                <?= e($showKey ? 'Hide Answer Key' : 'Include Answer Key') ?>
            </a>
            <a class="obe-btn obe-btn--ghost" href="<?= e(app_url('reports/examination_report.php?paper_id=' . $paperId)) ?>">
                Blueprint Report
            </a>
        <?php endif; ?>
        <button type="button" class="obe-btn" onclick="window.print()">
            <?= obe_icon('printer', 16) ?>
            <span>Print / Save PDF</span>
        </button>
    </div>
</section>

<?php if (!$bundle): ?>
    <section class="obe-card"><div class="obe-empty"><div class="obe-empty-title">No examination paper selected</div></div></section>
<?php else:
    $ep    = $bundle['paper'];
    $partA = array_values(array_filter($bundle['questions'], fn($q) => $q['section_name'] === 'Part A'));
    $partB = array_values(array_filter($bundle['questions'], fn($q) => $q['section_name'] === 'Part B'));
?>
    <article class="obe-card" style="max-width:920px;margin:0 auto;">
        <div class="obe-card-body" style="padding:32px 36px;">
            <!-- Institutional Header -->
            <div style="text-align:center;border-bottom:2px solid var(--obe-navy);padding-bottom:14px;margin-bottom:18px;">
                <div style="font-size:12px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:var(--obe-muted);">
                    <?= e(APP_INSTITUTION) ?> &middot; Office of Controller of Examinations
                </div>
                <h2 style="font-size:20px;margin:6px 0 4px;color:var(--obe-navy);"><?= e($ep['title']) ?></h2>
                <div style="font-size:13.5px;font-weight:600;">
                    <?= e($ep['course_code'] . ' — ' . $ep['course_name']) ?>
                </div>
            </div>

            <!-- Metadata Grid -->
            <div class="obe-table-wrap" style="margin-bottom:18px;">
                <table class="obe-table" style="border:1px solid var(--obe-border);">
                    <tbody>
                        <tr>
                            <th>Paper Code</th><td><code><?= e($ep['paper_code']) ?></code> (v<?= e((string) $ep['version_number']) ?>)</td>
                            <th>Exam Date</th><td><?= e(date('d M Y', strtotime((string) $ep['exam_date']))) ?></td>
                        </tr>
                        <tr>
                            <th>Duration</th><td><?= e((string) $ep['duration_minutes']) ?> Minutes</td>
                            <th>Maximum Marks</th><td><strong><?= e(number_format((float) $ep['total_marks'], 0)) ?> Marks</strong></td>
                        </tr>
                        <tr>
                            <th>Department</th><td><?= e($ep['department']) ?></td>
                            <th>Approval State</th><td><span class="obe-badge <?= e(paper_status_badge_class((string) $ep['status'])) ?>"><?= e(ucfirst((string) $ep['status'])) ?></span></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <?php if (!empty($ep['instructions'])): ?>
                <div class="obe-summary-box" style="margin:0 0 20px;">
                    <strong>Instructions to Candidates:</strong> <?= e($ep['instructions']) ?>
                </div>
            <?php endif; ?>

            <!-- PART A -->
            <div style="margin-bottom:24px;">
                <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid var(--obe-border);padding-bottom:6px;margin-bottom:12px;">
                    <h3 style="margin:0;font-size:15px;text-transform:uppercase;letter-spacing:0.04em;">Part A — Objective / Multiple Choice</h3>
                    <span class="obe-text-xs obe-text-muted"><?= e((string) count($partA)) ?> Question(s)</span>
                </div>
                <?php foreach ($partA as $q): ?>
                    <div style="margin-bottom:14px;padding-bottom:10px;border-bottom:1px dashed var(--obe-border);">
                        <div style="display:flex;justify-content:space-between;gap:12px;">
                            <div>
                                <strong><?= e($q['question_number']) ?>.</strong> <?= e($q['question_text']) ?>
                            </div>
                            <div style="white-space:nowrap;font-size:12px;color:var(--obe-muted);">
                                [<?= e($q['co_code']) ?> &middot; <?= e($q['bloom_level']) ?> &middot; <strong><?= e(number_format((float) $q['allocated_marks'], 0)) ?>M</strong>]
                            </div>
                        </div>
                        <?php if ($q['question_type'] === 'mcq'): ?>
                            <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px 18px;margin-top:8px;padding-left:20px;font-size:13px;">
                                <div>(A) <?= e($q['option_a']) ?></div>
                                <div>(B) <?= e($q['option_b']) ?></div>
                                <div>(C) <?= e($q['option_c']) ?></div>
                                <div>(D) <?= e($q['option_d']) ?></div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- PART B -->
            <div>
                <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid var(--obe-border);padding-bottom:6px;margin-bottom:12px;">
                    <h3 style="margin:0;font-size:15px;text-transform:uppercase;letter-spacing:0.04em;">Part B — Analytical / Descriptive</h3>
                    <span class="obe-text-xs obe-text-muted"><?= e((string) count($partB)) ?> Question(s)</span>
                </div>
                <?php foreach ($partB as $q): ?>
                    <div style="margin-bottom:16px;padding-bottom:12px;border-bottom:1px dashed var(--obe-border);">
                        <div style="display:flex;justify-content:space-between;gap:12px;">
                            <div>
                                <strong><?= e($q['question_number']) ?>.</strong> <?= e($q['question_text']) ?>
                            </div>
                            <div style="white-space:nowrap;font-size:12px;color:var(--obe-muted);">
                                [<?= e($q['co_code']) ?> &middot; <?= e($q['bloom_level']) ?> &middot; <strong><?= e(number_format((float) $q['allocated_marks'], 0)) ?>M</strong>]
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($showKey): ?>
                <div style="margin-top:28px;padding-top:16px;border-top:2px solid var(--obe-navy);">
                    <h3 style="margin-bottom:10px;font-size:14px;text-transform:uppercase;">Confidential Evaluation Key (Restricted)</h3>
                    <div class="obe-table-wrap">
                        <table class="obe-table">
                            <thead><tr><th>Q#</th><th>CO / Unit</th><th>Bloom</th><th>Answer Key / Marking Scheme</th></tr></thead>
                            <tbody>
                                <?php foreach ($bundle['questions'] as $q): ?>
                                    <tr>
                                        <td><strong><?= e($q['question_number']) ?></strong></td>
                                        <td><?= e($q['co_code'] . ' / U' . $q['unit_number']) ?></td>
                                        <td><?= e($q['bloom_level']) ?></td>
                                        <td><?= e($q['answer_key'] ?: ($q['correct_option'] ? 'Option ' . $q['correct_option'] : '-')) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>

            <div class="obe-card-footer" style="margin-top:24px;border-radius:8px;">
                <span>Prepared by: <?= e($ep['created_by_name']) ?></span>
                <span>Approved by: <?= e($ep['approved_by_name'] ?: 'Pending HOD Sign-Off') ?></span>
            </div>
        </div>
    </article>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
