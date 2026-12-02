<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/accreditation_service.php';

$user      = require_role(['hod']);
$pageTitle = 'Accreditation Evidence & Reports';
$activeNav = 'reports';
$breadcrumbs = [['label' => 'HOD Portal', 'href' => 'hod/dashboard.php'], ['label' => 'Accreditation Evidence']];

$error = null;
$courses = hod_list_courses();
$pos = hod_list_program_outcomes();
$cos = db()->query('SELECT co.id, co.co_code, c.course_code FROM course_outcomes co INNER JOIN courses c ON c.id = co.course_id WHERE co.is_active = 1 AND co.deleted_at IS NULL ORDER BY c.course_code, co.co_code')->fetchAll();

if (isset($_GET['export']) && $_GET['export'] === 'evidence_csv') {
    $rows = accred_list_evidence();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="obe360_accreditation_evidence_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'wb');
    fputcsv($out, ['ID', 'Title', 'Category', 'Criterion', 'Course', 'CO', 'PO', 'File', 'Status', 'Uploaded By', 'Reviewed By', 'Created At']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['id'], $r['title'], $r['category'], $r['criterion'], $r['course_code'], $r['co_code'], $r['po_code'], $r['original_name'], $r['status'], $r['uploader_name'], $r['reviewer_name'], $r['created_at']]);
    }
    fclose($out);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'upload_evidence') {
            accred_create_evidence($_POST, $_FILES['evidence_file'] ?? [], (int) $user['id']);
            set_flash('info', 'Accreditation evidence uploaded and queued for verification.');
            redirect('hod/accreditation_reports.php');
        } elseif ($action === 'review_evidence') {
            accred_review_evidence(
                (int) ($_POST['evidence_id'] ?? 0),
                (string) ($_POST['decision'] ?? ''),
                (string) ($_POST['comments'] ?? ''),
                (int) $user['id']
            );
            set_flash('info', 'Accreditation evidence review status updated.');
            redirect('hod/accreditation_reports.php');
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$catFilter = (string) ($_GET['category'] ?? 'all');
$statusFilter = (string) ($_GET['status'] ?? 'all');
$evidenceList = accred_list_evidence(['category' => $catFilter, 'status' => $statusFilter]);

$approvedCnt = count(array_filter($evidenceList, fn($e) => $e['status'] === 'approved'));
$pendingCnt  = count(array_filter($evidenceList, fn($e) => $e['status'] === 'submitted'));

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Accreditation Evidence Management &amp; Export</h1>
        <p>Collect, map, validate, and archive NBA/NAAC compliance evidence alongside live institutional attainment exports.</p>
    </div>
    <div class="page-actions">
        <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('reports/attainment_report.php')) ?>">Attainment Report</a>
        <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('reports/co_po_report.php')) ?>">CO&ndash;PO Matrix Report</a>
        <a class="obe-btn" href="<?= e(app_url('hod/accreditation_reports.php?export=evidence_csv')) ?>">Export Evidence CSV</a>
    </div>
</section>

<?php if ($error): ?>
    <div class="obe-alert obe-alert--err"><?= e($error) ?></div>
<?php endif; ?>

<section class="kpi-grid">
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Evidence Artifacts</span><span class="kpi-icon"><?= obe_icon('award', 18) ?></span></div>
        <div class="kpi-value"><?= e((string) count($evidenceList)) ?></div>
        <div class="kpi-foot"><span>Total archived records</span></div>
    </article>
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Approved Evidence</span><span class="kpi-icon kpi-icon--emerald"><?= obe_icon('check-circle', 18) ?></span></div>
        <div class="kpi-value"><?= e((string) $approvedCnt) ?></div>
        <div class="kpi-foot"><span>Verified for dossier</span></div>
    </article>
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Awaiting Review</span><span class="kpi-icon kpi-icon--amber"><?= obe_icon('clock', 18) ?></span></div>
        <div class="kpi-value"><?= e((string) $pendingCnt) ?></div>
        <div class="kpi-foot"><span>Submitted artifacts</span></div>
    </article>
</section>

<section class="dash-grid">
    <!-- Upload & Map Evidence -->
    <article class="obe-card col-4">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Upload &amp; Map Evidence</h2>
                <p class="obe-card-sub">PDF, CSV, TXT, PNG, JPG (max 5 MB, stored in protected vault)</p>
            </div>
        </div>
        <div class="obe-card-body">
            <form method="post" enctype="multipart/form-data" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="upload_evidence">

                <div class="obe-field">
                    <label class="obe-label" for="ev_title">Evidence Title</label>
                    <input class="obe-input" id="ev_title" name="title" required placeholder="e.g. CS301 Course File & Attainment Dossier">
                </div>

                <div class="obe-grid-2">
                    <div class="obe-field">
                        <label class="obe-label" for="ev_cat">Category</label>
                        <select class="obe-select" id="ev_cat" name="category">
                            <option value="NBA_CRITERION">NBA Criterion</option>
                            <option value="CO_ATTAINMENT">CO Attainment</option>
                            <option value="PO_ATTAINMENT">PO Attainment</option>
                            <option value="COURSE_FILE">Course File</option>
                            <option value="EXAM_AUDIT">Exam Audit</option>
                            <option value="REMEDIAL_ACTION">Remedial Action</option>
                            <option value="INDIRECT_SURVEY">Indirect Survey</option>
                        </select>
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="ev_crit">Criterion</label>
                        <input class="obe-input" id="ev_crit" name="criterion" value="C3" required placeholder="C1..C9">
                    </div>
                </div>

                <div class="obe-field">
                    <label class="obe-label" for="ev_course">Mapped Course (Optional)</label>
                    <select class="obe-select" id="ev_course" name="course_id">
                        <option value="">Institutional / Cross-Course</option>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?= e((string) $c['id']) ?>"><?= e($c['course_code'] . ' — ' . $c['course_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="obe-grid-2">
                    <div class="obe-field">
                        <label class="obe-label" for="ev_co">Mapped CO</label>
                        <select class="obe-select" id="ev_co" name="co_id">
                            <option value="">All / None</option>
                            <?php foreach ($cos as $co): ?>
                                <option value="<?= e((string) $co['id']) ?>"><?= e($co['course_code'] . ' ' . $co['co_code']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="ev_po">Mapped PO</label>
                        <select class="obe-select" id="ev_po" name="po_id">
                            <option value="">All / None</option>
                            <?php foreach ($pos as $po): ?>
                                <option value="<?= e((string) $po['id']) ?>"><?= e($po['po_code']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="obe-field">
                    <label class="obe-label" for="ev_file">Evidence Document</label>
                    <input class="obe-input" id="ev_file" name="evidence_file" type="file" required accept=".pdf,.csv,.txt,.png,.jpg,.jpeg">
                </div>

                <div class="obe-field">
                    <label class="obe-label" for="ev_notes">Notes</label>
                    <input class="obe-input" id="ev_notes" name="notes" placeholder="Optional verification remarks">
                </div>

                <button class="obe-btn obe-btn--full" type="submit">Upload &amp; Register Evidence</button>
            </form>
        </div>
    </article>

    <!-- Evidence Register & Approval Queue -->
    <article class="obe-card col-8">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Accreditation Evidence Register</h2>
                <p class="obe-card-sub">Protected downloads via <code>api/accreditation_evidence.php</code> with approval audit trail</p>
            </div>
            <form method="get" style="display:flex;gap:6px;">
                <select name="status" class="obe-select" style="width:auto;" onchange="this.form.submit()">
                    <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All States</option>
                    <option value="submitted" <?= $statusFilter === 'submitted' ? 'selected' : '' ?>>Submitted</option>
                    <option value="approved" <?= $statusFilter === 'approved' ? 'selected' : '' ?>>Approved</option>
                    <option value="rejected" <?= $statusFilter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                </select>
            </form>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($evidenceList)): ?>
                <div class="obe-empty"><div class="obe-empty-title">No accreditation evidence uploaded yet</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead><tr><th>Title &amp; Mapping</th><th>Category / Crit</th><th>Status</th><th>Actions</th></tr></thead>
                        <tbody>
                            <?php foreach ($evidenceList as $ev): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($ev['title']) ?></strong>
                                        <div class="obe-text-xs obe-text-muted">
                                            <?= e($ev['course_code']) ?> &middot; CO: <?= e($ev['co_code']) ?> &middot; PO: <?= e($ev['po_code']) ?>
                                            &middot; File: <code><?= e($ev['original_name']) ?></code>
                                        </div>
                                    </td>
                                    <td><span class="obe-badge"><?= e($ev['criterion']) ?></span> <span class="obe-text-xs"><?= e($ev['category']) ?></span></td>
                                    <td>
                                        <span class="obe-badge <?= $ev['status'] === 'approved' ? 'obe-badge--ok' : ($ev['status'] === 'rejected' ? 'obe-badge--err' : 'obe-badge--warn') ?>">
                                            <?= e(ucfirst((string) $ev['status'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="obe-toolbar">
                                            <a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('api/accreditation_evidence.php?action=download&id=' . (int) $ev['id'])) ?>">Download</a>
                                            <?php if ($ev['status'] !== 'approved'): ?>
                                                <form method="post" style="display:inline;">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="review_evidence">
                                                    <input type="hidden" name="evidence_id" value="<?= e((string) $ev['id']) ?>">
                                                    <input type="hidden" name="decision" value="approve">
                                                    <button class="obe-btn obe-btn--secondary obe-btn--sm" type="submit">Approve</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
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

<?php require __DIR__ . '/../includes/footer.php'; ?>
