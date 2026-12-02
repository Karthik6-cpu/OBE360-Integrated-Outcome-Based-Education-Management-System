<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/paper_generator.php';
require_once __DIR__ . '/../includes/dashboard_data.php';

$user      = require_role(['exam_cell']);
$pageTitle = 'Approval Tracking & Paper Locking';
$activeNav = 'approval-track';
$breadcrumbs = [['label' => 'Examination Cell', 'href' => 'exam_cell/dashboard.php'], ['label' => 'Approval & Locking']];

$error = null;
$statusFilter = trim((string) ($_GET['status'] ?? 'all'));
$papers = hod_list_exam_papers($statusFilter);
$selectedPaperId = isset($_GET['paper_id']) && (int) $_GET['paper_id'] > 0
    ? (int) $_GET['paper_id']
    : (!empty($papers) ? (int) $papers[0]['id'] : 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);
    $paperId = (int) ($_POST['paper_id'] ?? 0);
    $action  = (string) ($_POST['action'] ?? '');
    $reason  = (string) ($_POST['reason'] ?? '');

    try {
        $res = exam_transition_paper($paperId, $action, $reason, (int) $user['id']);
        set_flash('info', 'Workflow updated: paper transitioned cleanly to ' . strtoupper((string) $res['status']) . '.');
        redirect('exam_cell/approval_status.php?paper_id=' . (int) $res['paper_id']);
    } catch (Throwable $e) {
        $error = $e->getMessage();
        $selectedPaperId = $paperId ?: $selectedPaperId;
    }
}

$bundle = null;
if ($selectedPaperId > 0) {
    try {
        $bundle = exam_get_full_paper_bundle($selectedPaperId);
    } catch (Throwable $e) {
        $bundle = null;
    }
}

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Paper Workflow, Locking &amp; Version Branching</h1>
        <p>Manage <code>Draft &rarr; Submitted &rarr; Approved &rarr; Locked &rarr; Published</code> transitions and non-destructive <code>v(N+1)</code> branching.</p>
    </div>
    <div class="page-actions">
        <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('exam_cell/generate_paper.php')) ?>">
            <?= obe_icon('sliders', 16) ?>
            <span>New Blueprint</span>
        </a>
        <form method="get" style="display:flex;gap:8px;align-items:center;">
            <select name="status" class="obe-select" style="width:auto;" onchange="this.form.submit()">
                <?php foreach (['all' => 'All States', 'draft' => 'Draft', 'submitted' => 'Submitted', 'rejected' => 'Rejected', 'approved' => 'Approved', 'locked' => 'Locked', 'published' => 'Published', 'superseded' => 'Superseded'] as $k => $lbl): ?>
                    <option value="<?= $k ?>" <?= $statusFilter === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
</section>

<?php if ($error): ?>
    <div class="obe-alert obe-alert--err"><?= e($error) ?></div>
<?php endif; ?>

<section class="dash-grid">
    <!-- Left Queue -->
    <article class="obe-card col-4">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Examination Papers (<?= e((string) count($papers)) ?>)</h2>
                <p class="obe-card-sub">Select a version to transition or inspect</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($papers)): ?>
                <div class="obe-empty"><div class="obe-empty-title">No papers in this state</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead><tr><th>Paper</th><th>Status</th><th>Open</th></tr></thead>
                        <tbody>
                            <?php foreach ($papers as $p): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($p['paper_code']) ?></strong>
                                        <div class="obe-text-xs obe-text-muted"><?= e($p['course_code']) ?> &middot; v<?= e((string) $p['version_number']) ?></div>
                                    </td>
                                    <td><span class="obe-badge <?= e(paper_status_badge_class((string) $p['status'])) ?>"><?= e(ucfirst((string) $p['status'])) ?></span></td>
                                    <td><a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('exam_cell/approval_status.php?status=' . urlencode($statusFilter) . '&paper_id=' . (int) $p['id'])) ?>">Select</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </article>

    <!-- Right Workflow Detail -->
    <article class="obe-card col-8">
        <?php if (!$bundle): ?>
            <div class="obe-empty"><div class="obe-empty-title">Select a paper from the registry</div></div>
        <?php else:
            $ep = $bundle['paper'];
            $st = (string) $ep['status'];
        ?>
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title"><?= e($ep['paper_code']) ?> &mdash; v<?= e((string) $ep['version_number']) ?></h2>
                    <p class="obe-card-sub"><?= e($ep['course_code'] . ' — ' . $ep['title']) ?> &middot; <?= e(number_format((float) $ep['total_marks'], 0)) ?> marks</p>
                </div>
                <div class="obe-toolbar">
                    <span class="obe-badge <?= e(paper_status_badge_class($st)) ?>"><?= e(ucfirst($st)) ?></span>
                    <a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('exam_cell/view_paper.php?paper_id=' . (int) $ep['id'])) ?>">Official Print View</a>
                    <a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('reports/examination_report.php?paper_id=' . (int) $ep['id'])) ?>">Compliance Report</a>
                </div>
            </div>
            <div class="obe-card-body">
                <?php if ($st === 'draft'): ?>
                    <div class="obe-summary-box" style="margin-top:0;">
                        <h3 style="margin-bottom:8px;">Draft Actions</h3>
                        <p class="obe-text-xs obe-text-muted" style="margin-bottom:10px;">Submit this balanced draft to HOD for review, or edit questions first.</p>
                        <form method="post" class="obe-toolbar" data-prevent-double-submit>
                            <?= csrf_field() ?>
                            <input type="hidden" name="paper_id" value="<?= e((string) $ep['id']) ?>">
                            <input type="hidden" name="action" value="submit">
                            <input class="obe-input" name="reason" placeholder="Optional submission note..." style="flex:1;min-width:220px;">
                            <button class="obe-btn" type="submit">Submit to HOD</button>
                            <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('exam_cell/generate_paper.php?paper_id=' . (int) $ep['id'])) ?>">Swap Questions</a>
                        </form>
                    </div>
                <?php elseif ($st === 'rejected'): ?>
                    <div class="obe-alert obe-alert--warn">
                        <strong>Returned for Revision:</strong> Edit/swap questions as needed, then provide a mandatory correction summary before resubmitting.
                    </div>
                    <form method="post" class="obe-summary-box" data-prevent-double-submit>
                        <?= csrf_field() ?>
                        <input type="hidden" name="paper_id" value="<?= e((string) $ep['id']) ?>">
                        <input type="hidden" name="action" value="resubmit">
                        <div class="obe-field">
                            <label class="obe-label" for="resubmit_reason">Mandatory Correction / Resubmission Reason</label>
                            <textarea class="obe-textarea" id="resubmit_reason" name="reason" required placeholder="Document what was corrected before resubmitting to HOD..."></textarea>
                        </div>
                        <div class="obe-toolbar">
                            <button class="obe-btn" type="submit">Resubmit to HOD</button>
                            <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('exam_cell/generate_paper.php?paper_id=' . (int) $ep['id'])) ?>">Swap Questions</a>
                        </div>
                    </form>
                <?php elseif ($st === 'approved'): ?>
                    <div class="obe-grid-2" style="margin-bottom:16px;">
                        <form method="post" class="obe-summary-box" style="margin:0;" data-prevent-double-submit>
                            <?= csrf_field() ?>
                            <input type="hidden" name="paper_id" value="<?= e((string) $ep['id']) ?>">
                            <input type="hidden" name="action" value="lock">
                            <h3 style="margin-bottom:6px;">Lock Approved Paper</h3>
                            <p class="obe-text-xs obe-text-muted" style="margin-bottom:10px;">Finalizes and seals v<?= e((string) $ep['version_number']) ?> for printing.</p>
                            <input class="obe-input" name="reason" placeholder="Optional lock note..." style="margin-bottom:10px;">
                            <button class="obe-btn obe-btn--full" type="submit">Lock Paper</button>
                        </form>

                        <form method="post" class="obe-summary-box" style="margin:0;" data-prevent-double-submit>
                            <?= csrf_field() ?>
                            <input type="hidden" name="paper_id" value="<?= e((string) $ep['id']) ?>">
                            <input type="hidden" name="action" value="create_revision">
                            <h3 style="margin-bottom:6px;">Branch v<?= e((string) ((int) $ep['version_number'] + 1)) ?> (Non-Destructive)</h3>
                            <p class="obe-text-xs obe-text-muted" style="margin-bottom:10px;">Preserves approved v<?= e((string) $ep['version_number']) ?> intact while creating editable v<?= e((string) ((int) $ep['version_number'] + 1)) ?>.</p>
                            <input class="obe-input" name="reason" required placeholder="Mandatory revision reason..." style="margin-bottom:10px;">
                            <button class="obe-btn obe-btn--secondary obe-btn--full" type="submit">Create Revision v<?= e((string) ((int) $ep['version_number'] + 1)) ?></button>
                        </form>
                    </div>
                <?php elseif ($st === 'locked'): ?>
                    <form method="post" class="obe-summary-box" style="margin-top:0;" data-prevent-double-submit>
                        <?= csrf_field() ?>
                        <input type="hidden" name="paper_id" value="<?= e((string) $ep['id']) ?>">
                        <input type="hidden" name="action" value="publish">
                        <h3 style="margin-bottom:6px;">Publish Locked Paper</h3>
                        <p class="obe-text-xs obe-text-muted" style="margin-bottom:10px;">Makes this locked paper available to Faculty for CIA/End-Sem marks upload and rubric evaluation.</p>
                        <button class="obe-btn" type="submit">Publish to Faculty Portal</button>
                    </form>
                <?php else: ?>
                    <div class="obe-alert obe-alert--info">
                        Paper is currently <strong><?= e(ucfirst($st)) ?></strong> and immutable.
                    </div>
                <?php endif; ?>

                <div class="obe-grid-2">
                    <div>
                        <h3 style="margin-bottom:10px;">Approval Timeline</h3>
                        <div class="obe-table-wrap" style="border:1px solid var(--obe-border);border-radius:8px;">
                            <table class="obe-table">
                                <thead><tr><th>Action</th><th>Actor</th><th>Comments</th><th>Time</th></tr></thead>
                                <tbody>
                                    <?php foreach ($bundle['history'] as $h): ?>
                                        <tr>
                                            <td><span class="obe-badge"><?= e(ucwords(str_replace('_', ' ', (string) $h['action']))) ?></span></td>
                                            <td><?= e($h['reviewer_name']) ?></td>
                                            <td><?= e($h['comments']) ?></td>
                                            <td style="white-space:nowrap;"><?= e(date('d M, H:i', strtotime((string) $h['created_at']))) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div>
                        <h3 style="margin-bottom:10px;">Frozen Snapshots</h3>
                        <div class="obe-table-wrap" style="border:1px solid var(--obe-border);border-radius:8px;">
                            <table class="obe-table">
                                <thead><tr><th>Snapshot</th><th>Reason</th><th>Recorded</th></tr></thead>
                                <tbody>
                                    <?php if (empty($bundle['revisions'])): ?>
                                        <tr><td colspan="3" class="obe-text-muted">Snapshots created upon submission/approval.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($bundle['revisions'] as $rev): ?>
                                            <tr>
                                                <td><span class="obe-badge obe-badge--info">v<?= e((string) $rev['version_number']) ?>: <?= e($rev['snapshot_event']) ?></span></td>
                                                <td><?= e($rev['reason'] ?? '-') ?></td>
                                                <td style="white-space:nowrap;"><?= e(date('d M, H:i', strtotime((string) $rev['created_at']))) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </article>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
