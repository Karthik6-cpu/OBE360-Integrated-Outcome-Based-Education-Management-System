<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/paper_generator.php';
require_once __DIR__ . '/../includes/dashboard_data.php';

$user      = require_role(['exam_cell']);
$pageTitle = 'Versioned Paper History';
$activeNav = 'history';
$breadcrumbs = [['label' => 'Examination Cell', 'href' => 'exam_cell/dashboard.php'], ['label' => 'Version History']];

$papers = hod_list_exam_papers();
$selectedPaperId = isset($_GET['paper_id']) && (int) $_GET['paper_id'] > 0
    ? (int) $_GET['paper_id']
    : (!empty($papers) ? (int) $papers[0]['id'] : 0);

$bundle = $selectedPaperId > 0 ? exam_get_full_paper_bundle($selectedPaperId) : null;

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Versioned Examination Paper History</h1>
        <p>Audit every version branch (v1, v2, ...) and inspect immutable <code>exam_paper_revisions</code> snapshots.</p>
    </div>
    <div class="page-actions">
        <?php if (!empty($papers)): ?>
            <form method="get" style="display:flex;gap:8px;align-items:center;">
                <label class="obe-label" for="histPaperSelect" style="margin:0;">Paper:</label>
                <select id="histPaperSelect" name="paper_id" class="obe-select" style="width:auto;min-width:260px;" onchange="this.form.submit()">
                    <?php foreach ($papers as $p): ?>
                        <option value="<?= e((string) $p['id']) ?>" <?= (int) $p['id'] === $selectedPaperId ? 'selected' : '' ?>>
                            <?= e($p['paper_code'] . ' (' . ucfirst((string) $p['status']) . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php if (!$bundle): ?>
    <section class="obe-card"><div class="obe-empty"><div class="obe-empty-title">No examination papers recorded</div></div></section>
<?php else:
    $ep = $bundle['paper'];
?>
    <section class="obe-card" style="margin-bottom:20px;">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Version Lineage &mdash; <?= e($ep['course_code'] . ' ' . $ep['title']) ?></h2>
                <p class="obe-card-sub">Every version preserved non-destructively with original revision reason and status</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead><tr><th>Version</th><th>Paper Code</th><th>Status</th><th>Latest</th><th>Revision Reason</th><th>Created</th><th>Inspect</th></tr></thead>
                    <tbody>
                        <?php foreach ($bundle['versions'] as $v): ?>
                            <tr>
                                <td><strong>v<?= e((string) $v['version_number']) ?></strong></td>
                                <td><code><?= e($v['paper_code']) ?></code></td>
                                <td><span class="obe-badge <?= e(paper_status_badge_class((string) $v['status'])) ?>"><?= e(ucfirst((string) $v['status'])) ?></span></td>
                                <td><?= (int) $v['is_latest_version'] === 1 ? '<span class="obe-badge obe-badge--ok">Latest</span>' : '<span class="obe-text-muted">Historical</span>' ?></td>
                                <td><?= e($v['revision_reason'] ?: 'Initial generated version') ?></td>
                                <td><?= e(date('d M Y, H:i', strtotime((string) $v['created_at']))) ?></td>
                                <td>
                                    <div class="obe-toolbar">
                                        <a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('exam_cell/view_paper.php?paper_id=' . (int) $v['id'])) ?>">View</a>
                                        <a class="obe-btn obe-btn--secondary obe-btn--sm" href="<?= e(app_url('exam_cell/approval_status.php?paper_id=' . (int) $v['id'])) ?>">Workflow</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="dash-grid">
        <article class="obe-card col-6">
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title">Series Approval &amp; Audit Trail</h2>
                    <p class="obe-card-sub">Chronological approvals, rejections, resubmissions, locks, and branches</p>
                </div>
            </div>
            <div class="obe-card-body obe-card-body--flush">
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead><tr><th>Version / Code</th><th>Transition</th><th>Actor</th><th>Reason / Comments</th><th>Time</th></tr></thead>
                        <tbody>
                            <?php foreach ($bundle['family_history'] as $fh): ?>
                                <tr>
                                    <td><strong>v<?= e((string) $fh['version_number']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($fh['paper_code']) ?></div></td>
                                    <td><span class="obe-badge"><?= e(ucwords(str_replace('_', ' ', (string) $fh['action']))) ?></span></td>
                                    <td><?= e($fh['reviewer_name']) ?></td>
                                    <td><?= e($fh['comments']) ?></td>
                                    <td style="white-space:nowrap;"><?= e(date('d M, H:i', strtotime((string) $fh['created_at']))) ?></td>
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
                    <h2 class="obe-card-title">Immutable Revision Snapshots</h2>
                    <p class="obe-card-sub">Frozen question arrays archived at submission, approval, lock, publish &amp; supersede</p>
                </div>
            </div>
            <div class="obe-card-body obe-card-body--flush">
                <?php if (empty($bundle['family_snaps'])): ?>
                    <div class="obe-empty"><div class="obe-empty-title">No frozen snapshots recorded yet</div></div>
                <?php else: ?>
                    <div class="obe-table-wrap">
                        <table class="obe-table">
                            <thead><tr><th>Event</th><th>Paper / Version</th><th>Reason</th><th>Questions JSON</th></tr></thead>
                            <tbody>
                                <?php foreach ($bundle['family_snaps'] as $sn): ?>
                                    <tr>
                                        <td><span class="obe-badge obe-badge--info"><?= e(ucfirst((string) $sn['snapshot_event'])) ?></span></td>
                                        <td><strong>v<?= e((string) $sn['version_number']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($sn['paper_code']) ?></div></td>
                                        <td><?= e($sn['reason'] ?: '-') ?></td>
                                        <td><pre class="json-diff-box"><?= e($sn['questions_snapshot_json']) ?></pre></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </article>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
