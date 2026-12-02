<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/hod_service.php';

$user        = require_role(['hod']);
$pageTitle   = 'Program Outcomes Setup';
$activeNav   = 'po-setup';
$breadcrumbs = [['label' => 'HOD Portal', 'href' => 'hod/dashboard.php'], ['label' => 'Program Outcomes']];

$error   = null;
$editId  = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$inspectId = isset($_GET['inspect']) ? (int) $_GET['inspect'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create') {
            hod_create_program_outcome($_POST, (int) $user['id']);
            set_flash('info', 'Program Outcome created successfully.');
            redirect('hod/po_setup.php');
        } elseif ($action === 'update') {
            hod_update_program_outcome((int) ($_POST['po_id'] ?? 0), $_POST);
            set_flash('info', 'Program Outcome updated successfully.');
            redirect('hod/po_setup.php');
        } elseif ($action === 'toggle') {
            $newState = hod_toggle_program_outcome((int) ($_POST['po_id'] ?? 0));
            set_flash('info', $newState === 1 ? 'Program Outcome activated.' : 'Program Outcome deactivated.');
            redirect('hod/po_setup.php');
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$pos     = hod_list_program_outcomes();
$editRow = null;
foreach ($pos as $p) {
    if ((int) $p['id'] === $editId) {
        $editRow = $p;
        break;
    }
}

$associatedCos = [];
$inspectPo = null;
if ($inspectId > 0) {
    foreach ($pos as $p) {
        if ((int) $p['id'] === $inspectId) {
            $inspectPo = $p;
            break;
        }
    }
    if ($inspectPo !== null) {
        $cStmt = db()->prepare(
            'SELECT c.course_code, c.course_name, co.co_code, co.description, m.correlation_level
             FROM co_po_matrix m
             INNER JOIN course_outcomes co ON co.id = m.co_id AND co.deleted_at IS NULL
             INNER JOIN courses c ON c.id = co.course_id AND c.deleted_at IS NULL
             WHERE m.po_id = ? AND m.correlation_level > 0
             ORDER BY c.course_code ASC, co.co_code ASC'
        );
        $cStmt->execute([$inspectId]);
        $associatedCos = $cStmt->fetchAll();
    }
}

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Program Outcome Management (PO1&ndash;PO12)</h1>
        <p>Define institutional Program Outcomes, attainment targets, activation state, and review mapped Course Outcomes.</p>
    </div>
    <div class="page-actions">
        <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('hod/co_po_matrix.php')) ?>">
            <?= obe_icon('grid', 16) ?>
            <span>CO&ndash;PO Mapping Matrix</span>
        </a>
    </div>
</section>

<?php if ($error !== null): ?>
    <div class="obe-alert obe-alert--err" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<section class="dash-grid">
    <!-- Create / Edit Form -->
    <article class="obe-card col-4">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title"><?= $editRow ? 'Edit Program Outcome' : 'Add Program Outcome' ?></h2>
                <p class="obe-card-sub"><?= $editRow ? 'Modify ' . e($editRow['po_code']) : 'Create a new PO or PSO outcome' ?></p>
            </div>
            <?php if ($editRow): ?>
                <a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('hod/po_setup.php')) ?>">Cancel</a>
            <?php endif; ?>
        </div>
        <div class="obe-card-body">
            <form method="post" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $editRow ? 'update' : 'create' ?>">
                <?php if ($editRow): ?>
                    <input type="hidden" name="po_id" value="<?= e((string) $editRow['id']) ?>">
                <?php endif; ?>

                <div class="obe-grid-2">
                    <div class="obe-field">
                        <label class="obe-label" for="po_code">PO Identifier</label>
                        <input class="obe-input" id="po_code" name="po_code" type="text" required placeholder="PO1..PO12 or PSO1" value="<?= e($editRow['po_code'] ?? ($_POST['po_code'] ?? '')) ?>">
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="category">Category</label>
                        <select class="obe-select" id="category" name="category">
                            <option value="PO" <?= ($editRow['category'] ?? 'PO') === 'PO' ? 'selected' : '' ?>>PO (Program)</option>
                            <option value="PSO" <?= ($editRow['category'] ?? '') === 'PSO' ? 'selected' : '' ?>>PSO (Specific)</option>
                        </select>
                    </div>
                </div>

                <div class="obe-field">
                    <label class="obe-label" for="title">Outcome Title</label>
                    <input class="obe-input" id="title" name="title" type="text" required value="<?= e($editRow['title'] ?? ($_POST['title'] ?? '')) ?>" placeholder="e.g. Engineering Knowledge">
                </div>

                <div class="obe-field">
                    <label class="obe-label" for="description">Full Description</label>
                    <textarea class="obe-textarea" id="description" name="description" required placeholder="Describe the graduate attribute..."><?= e($editRow['description'] ?? ($_POST['description'] ?? '')) ?></textarea>
                </div>

                <div class="obe-field">
                    <label class="obe-label" for="target_attainment_pct">Target Attainment (%)</label>
                    <input class="obe-input" id="target_attainment_pct" name="target_attainment_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) ($editRow['target_attainment_pct'] ?? ($_POST['target_attainment_pct'] ?? '60.00'))) ?>">
                </div>

                <div class="obe-field">
                    <label class="obe-check">
                        <input type="checkbox" name="is_active" value="1" <?= ((int) ($editRow['is_active'] ?? 1) === 1) ? 'checked' : '' ?>>
                        <span>Active outcome (included in institutional reporting)</span>
                    </label>
                </div>

                <button class="obe-btn obe-btn--full" type="submit"><?= $editRow ? 'Update Program Outcome' : 'Create Program Outcome' ?></button>
            </form>
        </div>
    </article>

    <!-- PO Registry Table -->
    <article class="obe-card col-8">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Institutional Program Outcomes (<?= e((string) count($pos)) ?>)</h2>
                <p class="obe-card-sub">Referenced outcomes cannot be deleted; use Deactivate to preserve historical mapping integrity</p>
            </div>
            <div class="obe-search-box">
                <?= obe_icon('search', 15) ?>
                <input class="obe-input" type="search" data-table-search="poTable" placeholder="Search POs...">
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table id="poTable" class="obe-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Title &amp; Description</th>
                            <th class="is-num">Target</th>
                            <th class="is-num">Mapped COs</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pos as $po): ?>
                            <tr>
                                <td><strong><?= e($po['po_code']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($po['category']) ?></div></td>
                                <td>
                                    <strong><?= e($po['title']) ?></strong>
                                    <div class="obe-text-xs obe-text-muted"><?= e($po['description']) ?></div>
                                </td>
                                <td class="is-num"><?= e(number_format((float) $po['target_attainment_pct'], 1)) ?>%</td>
                                <td class="is-num">
                                    <a class="obe-badge" href="<?= e(app_url('hod/po_setup.php?inspect=' . (int) $po['id'])) ?>">
                                        <?= e((string) $po['mapped_co_count']) ?> COs
                                    </a>
                                </td>
                                <td>
                                    <span class="obe-badge <?= (int) $po['is_active'] === 1 ? 'obe-badge--ok' : 'obe-badge--neutral' ?>">
                                        <?= (int) $po['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="obe-toolbar">
                                        <a class="obe-btn obe-btn--secondary obe-btn--sm" href="<?= e(app_url('hod/po_setup.php?edit=' . (int) $po['id'])) ?>">Edit</a>
                                        <form method="post" style="margin:0;"
                                              data-confirm-title="<?= (int) $po['is_active'] === 1 ? 'Deactivate Outcome' : 'Activate Outcome' ?>"
                                              data-confirm-submit="Change active status for <?= e($po['po_code']) ?>?"
                                              data-confirm-btn="Confirm">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="toggle">
                                            <input type="hidden" name="po_id" value="<?= e((string) $po['id']) ?>">
                                            <button class="obe-btn obe-btn--ghost obe-btn--sm" type="submit">
                                                <?= (int) $po['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </article>

    <?php if ($inspectPo !== null): ?>
        <article class="obe-card col-12">
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title">Associated Course Outcomes for <?= e($inspectPo['po_code'] . ' — ' . $inspectPo['title']) ?></h2>
                    <p class="obe-card-sub">All active CO mappings with correlation level &gt; 0</p>
                </div>
                <a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('hod/po_setup.php')) ?>">Close</a>
            </div>
            <div class="obe-card-body obe-card-body--flush">
                <?php if (empty($associatedCos)): ?>
                    <div class="obe-empty"><div class="obe-empty-title">No Course Outcomes mapped to <?= e($inspectPo['po_code']) ?> yet</div></div>
                <?php else: ?>
                    <div class="obe-table-wrap">
                        <table class="obe-table">
                            <thead>
                                <tr>
                                    <th>Course</th>
                                    <th>CO Code</th>
                                    <th>CO Description</th>
                                    <th class="is-num">Correlation</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($associatedCos as $ac): ?>
                                    <tr>
                                        <td><strong><?= e($ac['course_code']) ?></strong> &mdash; <?= e($ac['course_name']) ?></td>
                                        <td><strong><?= e($ac['co_code']) ?></strong></td>
                                        <td><?= e($ac['description']) ?></td>
                                        <td class="is-num"><span class="obe-badge"><?= e((string) $ac['correlation_level']) ?> / 3</span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </article>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
