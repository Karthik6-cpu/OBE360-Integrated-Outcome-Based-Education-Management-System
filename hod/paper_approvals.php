<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/hod_service.php';
require_once __DIR__ . '/../includes/dashboard_data.php';

$user           = require_role(['hod']);
$pageTitle      = 'Examination Paper Approvals';
$activeNav      = 'paper-approvals';
$loadHodAdminJs = true;
$breadcrumbs    = [['label' => 'HOD Portal', 'href' => 'hod/dashboard.php'], ['label' => 'Paper Approvals']];

$statusFilter    = (string) ($_GET['status'] ?? 'all');
$papers          = hod_list_exam_papers($statusFilter);
$selectedPaperId = isset($_GET['paper_id']) ? (int) $_GET['paper_id'] : (!empty($papers) ? (int) $papers[0]['id'] : 0);

$detail = null;
$detailError = null;
if ($selectedPaperId > 0) {
    try {
        $detail = hod_get_exam_paper_detail($selectedPaperId);
    } catch (Throwable $e) {
        $detailError = $e->getMessage();
    }
}

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Examination Paper Approval Workflow</h1>
        <p>Inspect submitted question papers, review CO/Bloom balance, approve or return with mandatory comments, and inspect immutable snapshots.</p>
    </div>
    <div class="page-actions">
        <form method="get" style="display:flex;gap:8px;align-items:center;">
            <select name="status" class="obe-select" onchange="this.form.submit()" aria-label="Filter paper status">
                <?php foreach (['all'=>'All Statuses','submitted'=>'Submitted (Pending)','approved'=>'Approved','rejected'=>'Rejected','locked'=>'Locked','published'=>'Published','draft'=>'Draft'] as $st => $lbl): ?>
                    <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
</section>

<section class="dash-grid">
    <!-- Papers List -->
    <article class="obe-card col-4">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Examination Papers (<?= e((string) count($papers)) ?>)</h2>
                <p class="obe-card-sub">Select a paper to inspect details</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($papers)): ?>
                <div class="obe-empty"><div class="obe-empty-title">No papers match this filter</div></div>
            <?php else: ?>
                <div class="activity-list">
                    <?php foreach ($papers as $p): ?>
                        <a href="<?= e(app_url('hod/paper_approvals.php?status=' . urlencode($statusFilter) . '&paper_id=' . (int) $p['id'])) ?>"
                           class="activity-item"
                           style="<?= (int) $p['id'] === $selectedPaperId ? 'background:var(--obe-indigo-soft);' : '' ?>text-decoration:none;">
                            <span class="activity-dot <?= $p['status'] === 'submitted' ? 'activity-dot--amber' : ($p['status'] === 'rejected' ? 'activity-dot--rose' : 'activity-dot--teal') ?>"></span>
                            <div class="activity-main">
                                <div class="activity-title" style="display:flex;justify-content:space-between;gap:8px;">
                                    <span><?= e($p['paper_code']) ?></span>
                                    <span class="obe-badge <?= e(paper_status_badge_class((string) $p['status'])) ?>"><?= e(ucfirst((string) $p['status'])) ?></span>
                                </div>
                                <div class="activity-meta"><?= e($p['course_code']) ?> &middot; v<?= e((string) $p['version_number']) ?> &middot; <?= e(number_format((float) $p['total_marks'], 0)) ?> Marks</div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </article>

    <!-- Paper Inspection & Approval Panel -->
    <article class="obe-card col-8">
        <?php if ($detailError !== null): ?>
            <div class="obe-card-body"><div class="obe-alert obe-alert--err"><?= e($detailError) ?></div></div>
        <?php elseif ($detail === null): ?>
            <div class="obe-empty"><div class="obe-empty-title">Select a paper on the left to inspect</div></div>
        <?php else: ?>
            <?php $p = $detail['paper']; ?>
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title"><?= e($p['paper_code'] . ' — ' . $p['title']) ?></h2>
                    <p class="obe-card-sub"><?= e($p['course_code'] . ' ' . $p['course_name']) ?> &middot; Version <?= e((string) $p['version_number']) ?> &middot; Created by <?= e($p['created_by_name']) ?></p>
                </div>
                <span class="obe-badge <?= e(paper_status_badge_class((string) $p['status'])) ?>"><?= e(ucfirst((string) $p['status'])) ?></span>
            </div>

            <div class="obe-card-body">
                <div class="config-kv" style="margin-bottom:18px;">
                    <div class="config-item"><div class="config-k">Exam Date</div><div class="config-v"><?= e(date('d M Y', strtotime((string) $p['exam_date']))) ?></div></div>
                    <div class="config-item"><div class="config-k">Duration</div><div class="config-v"><?= e((string) $p['duration_minutes']) ?> mins</div></div>
                    <div class="config-item"><div class="config-k">Total Marks</div><div class="config-v"><?= e(number_format((float) $p['total_marks'], 0)) ?></div></div>
                    <div class="config-item"><div class="config-k">Structure</div><div class="config-v"><?= e((string) $p['part_a_count']) ?> Part A + <?= e((string) $p['part_b_count']) ?> Part B</div></div>
                </div>

                <?php if ($p['status'] === 'submitted'): ?>
                    <form data-paper-review-form data-paper-id="<?= e((string) $p['id']) ?>" data-api-url="<?= e(app_url('api/paper_workflow.php')) ?>"
                          style="padding:16px;background:var(--obe-surface-alt);border:1px solid var(--obe-border);border-radius:8px;margin-bottom:20px;">
                        <h3 style="margin-bottom:8px;">HOD Review Decision</h3>
                        <div class="obe-field">
                            <label class="obe-label" for="reviewComments">Review Comments (Mandatory for Reject / Request Corrections)</label>
                            <textarea class="obe-textarea" id="reviewComments" name="comments" placeholder="Enter approval remarks, syllabus alignment notes, or mandatory correction reasons..."></textarea>
                        </div>
                        <div class="obe-toolbar">
                            <button type="button" class="obe-btn" data-review-decision="approve">Approve Paper</button>
                            <button type="button" class="obe-btn obe-btn--secondary" data-review-decision="request_correction">Request Corrections</button>
                            <button type="button" class="obe-btn obe-btn--danger" data-review-decision="reject">Reject Paper</button>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="obe-alert obe-alert--info">
                        Paper is currently <strong><?= e(strtoupper((string) $p['status'])) ?></strong>. Questions and blueprint are protected against modification; only papers in <code>submitted</code> state accept HOD review decisions.
                    </div>
                <?php endif; ?>

                <h3 style="margin-bottom:10px;">Questions Included (<?= e((string) count($detail['questions'])) ?>)</h3>
                <div class="obe-table-wrap" style="margin-bottom:22px;border:1px solid var(--obe-border);border-radius:8px;">
                    <table class="obe-table">
                        <thead>
                            <tr>
                                <th>Slot</th>
                                <th>Question</th>
                                <th>Unit / CO</th>
                                <th>Bloom</th>
                                <th>Difficulty</th>
                                <th class="is-num">Marks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($detail['questions'] as $q): ?>
                                <tr>
                                    <td><strong><?= e($q['question_number']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($q['section_name']) ?></div></td>
                                    <td><?= e($q['question_text']) ?></td>
                                    <td>U<?= e((string) $q['unit_number']) ?> &middot; <strong><?= e($q['co_code']) ?></strong></td>
                                    <td><span class="obe-badge"><?= e($q['bloom_level']) ?></span></td>
                                    <td><?= e(ucfirst((string) $q['difficulty'])) ?></td>
                                    <td class="is-num"><?= e(number_format((float) $q['allocated_marks'], 1)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="obe-grid-2">
                    <div>
                        <h3 style="margin-bottom:10px;">Approval History</h3>
                        <div class="obe-table-wrap" style="border:1px solid var(--obe-border);border-radius:8px;">
                            <table class="obe-table">
                                <thead><tr><th>Action</th><th>Reviewer</th><th>Comments</th><th>Time</th></tr></thead>
                                <tbody>
                                    <?php foreach ($detail['history'] as $h): ?>
                                        <tr>
                                            <td><span class="obe-badge"><?= e(ucwords(str_replace('_', ' ', (string) $h['action']))) ?></span></td>
                                            <td><?= e($h['reviewer_name']) ?></td>
                                            <td><?= e($h['comments']) ?></td>
                                            <td><?= e(date('d M, H:i', strtotime((string) $h['created_at']))) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div>
                        <h3 style="margin-bottom:10px;">Versions &amp; Immutable Snapshots</h3>
                        <div class="obe-table-wrap" style="border:1px solid var(--obe-border);border-radius:8px;">
                            <table class="obe-table">
                                <thead><tr><th>Version / Event</th><th>Reason</th><th>Recorded</th></tr></thead>
                                <tbody>
                                    <?php foreach ($detail['versions'] as $v): ?>
                                        <tr>
                                            <td><strong>v<?= e((string) $v['version_number']) ?></strong> (<?= e($v['status']) ?>)</td>
                                            <td><?= e($v['revision_reason'] ?? 'Initial version') ?></td>
                                            <td><?= e(date('d M Y', strtotime((string) $v['created_at']))) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php foreach ($detail['revisions'] as $rev): ?>
                                        <tr>
                                            <td><span class="obe-badge obe-badge--info">Snapshot v<?= e((string) $rev['version_number']) ?>: <?= e($rev['snapshot_event']) ?></span></td>
                                            <td><?= e($rev['reason'] ?? '-') ?></td>
                                            <td><?= e(date('d M, H:i', strtotime((string) $rev['created_at']))) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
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
