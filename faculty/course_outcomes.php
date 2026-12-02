<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/faculty_service.php';

$user      = require_role(['faculty']);
$fid       = (int) $user['id'];
$pageTitle = 'Course Outcomes & Units';
$activeNav = 'co-setup';
$breadcrumbs = [['label' => 'Faculty Portal', 'href' => 'faculty/dashboard.php'], ['label' => 'Course Outcomes']];

$error = null;
$courses = faculty_list_assigned_courses($fid);

if (isset($_GET['course_id']) && (int) $_GET['course_id'] > 0) {
    require_course_access((int) $_GET['course_id'], false, false);
    $selectedCourseId = (int) $_GET['course_id'];
} else {
    $selectedCourseId = !empty($courses) ? (int) $courses[0]['id'] : 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);
    $action = (string) ($_POST['action'] ?? '');
    $cid = (int) ($_POST['course_id'] ?? $selectedCourseId);
    require_course_access($cid, false, true);
    $selectedCourseId = $cid;

    try {
        if ($action === 'save_unit') {
            hod_save_course_unit(
                $cid,
                (int) ($_POST['unit_number'] ?? 0),
                (string) ($_POST['unit_title'] ?? ''),
                (string) ($_POST['description'] ?? '')
            );
            set_flash('info', 'Syllabus unit saved.');
            redirect('faculty/course_outcomes.php?course_id=' . $cid);
        } elseif ($action === 'create_co') {
            hod_create_course_outcome($cid, $_POST);
            set_flash('info', 'Course Outcome created.');
            redirect('faculty/course_outcomes.php?course_id=' . $cid);
        } elseif ($action === 'update_co') {
            hod_update_course_outcome((int) ($_POST['co_id'] ?? 0), $cid, $_POST);
            set_flash('info', 'Course Outcome updated.');
            redirect('faculty/course_outcomes.php?course_id=' . $cid);
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$selectedCourse = null;
foreach ($courses as $c) {
    if ((int) $c['id'] === $selectedCourseId) {
        $selectedCourse = $c;
        break;
    }
}

$details = $selectedCourse ? hod_get_course_details((int) $selectedCourse['id']) : ['units' => [], 'cos' => []];
$editCoId = isset($_GET['edit_co']) ? (int) $_GET['edit_co'] : 0;
$editCo = null;
foreach ($details['cos'] as $co) {
    if ((int) $co['id'] === $editCoId) {
        $editCo = $co;
        break;
    }
}

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Course Outcomes &amp; Syllabus Units</h1>
        <p>Manage Course Outcomes (CO1&ndash;COn), Bloom&apos;s levels, target thresholds, and syllabus unit mapping for your assigned courses.</p>
    </div>
    <div class="page-actions">
        <?php if ($selectedCourse): ?>
            <form method="get" style="display:flex;gap:8px;align-items:center;">
                <label class="obe-label" for="courseSelect" style="margin:0;">Course:</label>
                <select id="courseSelect" name="course_id" class="obe-select" style="width:auto;min-width:240px;" onchange="this.form.submit()">
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= e((string) $c['id']) ?>" <?= (int) $c['id'] === $selectedCourseId ? 'selected' : '' ?>>
                            <?= e($c['course_code'] . ' — ' . $c['course_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <a class="obe-btn" href="<?= e(app_url('faculty/co_po_matrix.php?course_id=' . (int) $selectedCourse['id'])) ?>">
                <?= obe_icon('grid', 16) ?>
                <span>CO&ndash;PO Matrix</span>
            </a>
        <?php endif; ?>
    </div>
</section>

<?php if ($error): ?>
    <div class="obe-alert obe-alert--err"><?= e($error) ?></div>
<?php endif; ?>

<?php if (!$selectedCourse): ?>
    <section class="obe-card">
        <div class="obe-empty"><div class="obe-empty-title">No active courses assigned to your faculty profile</div></div>
    </section>
<?php else: ?>
    <section class="dash-grid" style="margin-bottom:20px;">
        <!-- Syllabus Units Form & Table -->
        <article class="obe-card col-5">
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title">Syllabus Units — <?= e($selectedCourse['course_code']) ?></h2>
                    <p class="obe-card-sub">Add or update Unit 1&ndash;5 titles used for outcomes &amp; blueprints</p>
                </div>
            </div>
            <div class="obe-card-body">
                <form method="post" class="obe-grid-2" style="margin-bottom:16px;" data-prevent-double-submit>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_unit">
                    <input type="hidden" name="course_id" value="<?= e((string) $selectedCourse['id']) ?>">
                    <div class="obe-field">
                        <label class="obe-label" for="unit_number">Unit #</label>
                        <input class="obe-input" id="unit_number" name="unit_number" type="number" min="1" max="10" required value="1">
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="unit_title">Unit Title</label>
                        <input class="obe-input" id="unit_title" name="unit_title" type="text" required placeholder="e.g. Trees and Graphs">
                    </div>
                    <div class="obe-field obe-grid-full">
                        <label class="obe-label" for="unit_desc">Syllabus Topics</label>
                        <input class="obe-input" id="unit_desc" name="description" type="text" placeholder="Optional unit summary">
                    </div>
                    <div class="obe-grid-full">
                        <button class="obe-btn obe-btn--secondary obe-btn--sm" type="submit">Save Unit</button>
                    </div>
                </form>

                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead><tr><th>Unit</th><th>Title</th><th>Topics</th></tr></thead>
                        <tbody>
                            <?php if (empty($details['units'])): ?>
                                <tr><td colspan="3" class="obe-text-muted">No syllabus units configured yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($details['units'] as $u): ?>
                                    <tr>
                                        <td><strong>Unit <?= e((string) $u['unit_number']) ?></strong></td>
                                        <td><?= e($u['unit_title']) ?></td>
                                        <td class="obe-text-xs obe-text-muted"><?= e($u['description'] ?: '-') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </article>

        <!-- Course Outcomes Create/Edit + Directory -->
        <article class="obe-card col-7">
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title"><?= $editCo ? 'Edit ' . e($editCo['co_code']) : 'Course Outcomes (' . count($details['cos']) . ')' ?></h2>
                    <p class="obe-card-sub"><?= e($selectedCourse['course_code'] . ' — ' . $selectedCourse['course_name']) ?></p>
                </div>
                <?php if ($editCo): ?>
                    <a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('faculty/course_outcomes.php?course_id=' . (int) $selectedCourse['id'])) ?>">Cancel Edit</a>
                <?php endif; ?>
            </div>
            <div class="obe-card-body">
                <form method="post" class="obe-grid-2" style="margin-bottom:20px;padding-bottom:16px;border-bottom:1px solid var(--obe-border);" data-prevent-double-submit>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $editCo ? 'update_co' : 'create_co' ?>">
                    <input type="hidden" name="course_id" value="<?= e((string) $selectedCourse['id']) ?>">
                    <?php if ($editCo): ?>
                        <input type="hidden" name="co_id" value="<?= e((string) $editCo['id']) ?>">
                    <?php endif; ?>

                    <div class="obe-field">
                        <label class="obe-label" for="co_code">CO Identifier</label>
                        <input class="obe-input" id="co_code" name="co_code" type="text" required placeholder="CO6" value="<?= e($editCo['co_code'] ?? '') ?>">
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="unit_id">Mapped Syllabus Unit</label>
                        <select class="obe-select" id="unit_id" name="unit_id">
                            <option value="">General / All Units</option>
                            <?php foreach ($details['units'] as $u): ?>
                                <option value="<?= e((string) $u['id']) ?>" <?= ((int) ($editCo['unit_id'] ?? 0) === (int) $u['id']) ? 'selected' : '' ?>>
                                    Unit <?= e((string) $u['unit_number'] . ': ' . $u['unit_title']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="bloom_level">Bloom&apos;s Taxonomy Level</label>
                        <select class="obe-select" id="bloom_level" name="bloom_level">
                            <?php foreach (['L1','L2','L3','L4','L5','L6'] as $bl): ?>
                                <option value="<?= e($bl) ?>" <?= (($editCo['bloom_level'] ?? 'L3') === $bl) ? 'selected' : '' ?>><?= e($bl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="target_attainment_pct">Target Attainment %</label>
                        <input class="obe-input" id="target_attainment_pct" name="target_attainment_pct" type="number" step="0.5" min="0" max="100" value="<?= e((string) ($editCo['target_attainment_pct'] ?? $selectedCourse['co_target_pct'])) ?>">
                    </div>
                    <div class="obe-field obe-grid-full">
                        <label class="obe-label" for="co_desc">Outcome Statement</label>
                        <textarea class="obe-textarea" id="co_desc" name="description" required placeholder="Define measurable learning outcome..."><?= e($editCo['description'] ?? '') ?></textarea>
                    </div>
                    <div class="obe-field obe-grid-full">
                        <label class="obe-check">
                            <input type="checkbox" name="is_active" value="1" <?= ((int) ($editCo['is_active'] ?? 1) === 1) ? 'checked' : '' ?>>
                            <span>Active Course Outcome</span>
                        </label>
                    </div>
                    <div class="obe-grid-full">
                        <button class="obe-btn" type="submit"><?= $editCo ? 'Update Course Outcome' : 'Add Course Outcome' ?></button>
                    </div>
                </form>

                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead>
                            <tr>
                                <th>CO</th>
                                <th>Unit</th>
                                <th>Bloom</th>
                                <th>Description</th>
                                <th class="is-num">Target</th>
                                <th>Mapped POs</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($details['cos'])): ?>
                                <tr><td colspan="8" class="obe-text-muted">No Course Outcomes defined yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($details['cos'] as $co): ?>
                                    <tr>
                                        <td><strong><?= e($co['co_code']) ?></strong></td>
                                        <td><?= $co['unit_number'] ? 'U' . e((string) $co['unit_number']) : '-' ?></td>
                                        <td><span class="obe-badge"><?= e($co['bloom_level']) ?></span></td>
                                        <td><?= e($co['description']) ?></td>
                                        <td class="is-num"><?= e(number_format((float) $co['target_attainment_pct'], 0)) ?>%</td>
                                        <td class="obe-text-xs"><?= e($co['mapped_pos'] ?: 'Unmapped') ?></td>
                                        <td><span class="obe-badge <?= (int) $co['is_active'] === 1 ? 'obe-badge--ok' : 'obe-badge--muted' ?>"><?= (int) $co['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                                        <td><a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('faculty/course_outcomes.php?course_id=' . (int) $selectedCourse['id'] . '&edit_co=' . (int) $co['id'])) ?>">Edit</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </article>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
