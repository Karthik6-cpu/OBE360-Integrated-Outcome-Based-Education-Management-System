<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/hod_service.php';

$user        = require_role(['hod']);
$pageTitle   = 'Courses & Course Outcomes';
$activeNav   = 'courses';
$breadcrumbs = [['label' => 'HOD Portal', 'href' => 'hod/dashboard.php'], ['label' => 'Courses & Outcomes']];

$error = null;
$courses = hod_list_courses();
$facultyList = hod_list_active_faculty();

$selectedCourseId = isset($_GET['course_id']) ? (int) $_GET['course_id'] : (!empty($courses) ? (int) $courses[0]['id'] : 0);
$editCourseId     = isset($_GET['edit_course']) ? (int) $_GET['edit_course'] : 0;
$editCoId         = isset($_GET['edit_co']) ? (int) $_GET['edit_co'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create_course') {
            $newCid = hod_create_course($_POST);
            set_flash('info', 'Course created successfully.');
            redirect('hod/courses.php?course_id=' . $newCid);
        } elseif ($action === 'update_course') {
            $cid = (int) ($_POST['course_id'] ?? 0);
            hod_update_course($cid, $_POST);
            set_flash('info', 'Course details updated.');
            redirect('hod/courses.php?course_id=' . $cid);
        } elseif ($action === 'save_unit') {
            $cid = (int) ($_POST['course_id'] ?? 0);
            hod_save_course_unit($cid, (int) ($_POST['unit_number'] ?? 0), (string) ($_POST['unit_title'] ?? ''), (string) ($_POST['description'] ?? ''));
            set_flash('info', 'Syllabus unit saved.');
            redirect('hod/courses.php?course_id=' . $cid);
        } elseif ($action === 'create_co') {
            $cid = (int) ($_POST['course_id'] ?? 0);
            hod_create_course_outcome($cid, $_POST);
            set_flash('info', 'Course Outcome created.');
            redirect('hod/courses.php?course_id=' . $cid);
        } elseif ($action === 'update_co') {
            $cid  = (int) ($_POST['course_id'] ?? 0);
            $coId = (int) ($_POST['co_id'] ?? 0);
            hod_update_course_outcome($coId, $cid, $_POST);
            set_flash('info', 'Course Outcome updated.');
            redirect('hod/courses.php?course_id=' . $cid);
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$selectedCourse = null;
$editCourse     = null;
foreach ($courses as $c) {
    if ((int) $c['id'] === $selectedCourseId) {
        $selectedCourse = $c;
    }
    if ((int) $c['id'] === $editCourseId) {
        $editCourse = $c;
    }
}

$courseDetail = $selectedCourse ? hod_get_course_details((int) $selectedCourse['id']) : ['units' => [], 'cos' => []];
$editCo = null;
foreach ($courseDetail['cos'] as $co) {
    if ((int) $co['id'] === $editCoId) {
        $editCo = $co;
        break;
    }
}

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Course &amp; Course Outcome Management</h1>
        <p>Manage courses, faculty allocations, syllabus units, and Course Outcomes (CO1&ndash;COn).</p>
    </div>
    <div class="page-actions">
        <?php if ($selectedCourse): ?>
            <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('hod/co_po_matrix.php?course_id=' . (int) $selectedCourse['id'])) ?>">
                <?= obe_icon('grid', 16) ?>
                <span>Map <?= e($selectedCourse['course_code']) ?> CO&ndash;PO</span>
            </a>
        <?php endif; ?>
    </div>
</section>

<?php if ($error !== null): ?>
    <div class="obe-alert obe-alert--err" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<section class="dash-grid">
    <!-- Add / Edit Course -->
    <article class="obe-card col-4">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title"><?= $editCourse ? 'Edit Course' : 'Create Academic Course' ?></h2>
                <p class="obe-card-sub"><?= $editCourse ? e($editCourse['course_code']) : 'Add course &amp; assign faculty' ?></p>
            </div>
            <?php if ($editCourse): ?>
                <a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('hod/courses.php?course_id=' . $selectedCourseId)) ?>">Cancel</a>
            <?php endif; ?>
        </div>
        <div class="obe-card-body">
            <form method="post" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $editCourse ? 'update_course' : 'create_course' ?>">
                <?php if ($editCourse): ?>
                    <input type="hidden" name="course_id" value="<?= e((string) $editCourse['id']) ?>">
                <?php endif; ?>

                <div class="obe-grid-2">
                    <div class="obe-field">
                        <label class="obe-label" for="course_code">Course Code</label>
                        <input class="obe-input" id="course_code" name="course_code" type="text" required placeholder="CS304" value="<?= e($editCourse['course_code'] ?? '') ?>">
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="academic_year">Academic Year</label>
                        <input class="obe-input" id="academic_year" name="academic_year" type="text" required value="<?= e($editCourse['academic_year'] ?? '2026-27') ?>">
                    </div>
                </div>

                <div class="obe-field">
                    <label class="obe-label" for="course_name">Course Title</label>
                    <input class="obe-input" id="course_name" name="course_name" type="text" required placeholder="Computer Networks" value="<?= e($editCourse['course_name'] ?? '') ?>">
                </div>

                <div class="obe-field">
                    <label class="obe-label" for="department">Department</label>
                    <input class="obe-input" id="department" name="department" type="text" required value="<?= e($editCourse['department'] ?? APP_INSTITUTION) ?>">
                </div>

                <div class="obe-grid-2">
                    <div class="obe-field">
                        <label class="obe-label" for="semester">Semester</label>
                        <input class="obe-input" id="semester" name="semester" type="number" min="1" max="12" required value="<?= e((string) ($editCourse['semester'] ?? 4)) ?>">
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="credits">Credits</label>
                        <input class="obe-input" id="credits" name="credits" type="number" min="1" max="10" required value="<?= e((string) ($editCourse['credits'] ?? 4)) ?>">
                    </div>
                </div>

                <div class="obe-field">
                    <label class="obe-label" for="faculty_id">Assigned Faculty</label>
                    <select class="obe-select" id="faculty_id" name="faculty_id">
                        <option value="">-- Unassigned --</option>
                        <?php foreach ($facultyList as $f): ?>
                            <option value="<?= e((string) $f['id']) ?>" <?= ((int) ($editCourse['faculty_id'] ?? 0) === (int) $f['id']) ? 'selected' : '' ?>>
                                <?= e($f['full_name']) ?> (<?= e($f['employee_id'] ?? 'FAC') ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="obe-field">
                    <label class="obe-check">
                        <input type="checkbox" name="is_active" value="1" <?= ((int) ($editCourse['is_active'] ?? 1) === 1) ? 'checked' : '' ?>>
                        <span>Active course</span>
                    </label>
                </div>

                <?php if (!$editCourse): ?>
                    <div class="obe-field">
                        <label class="obe-check">
                            <input type="checkbox" name="create_default_units" value="1" checked>
                            <span>Initialize Units 1&ndash;5 automatically</span>
                        </label>
                    </div>
                <?php endif; ?>

                <button class="obe-btn obe-btn--full" type="submit"><?= $editCourse ? 'Save Course Changes' : 'Create Course' ?></button>
            </form>
        </div>
    </article>

    <!-- Courses Registry -->
    <article class="obe-card col-8">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Courses Directory (<?= e((string) count($courses)) ?>)</h2>
                <p class="obe-card-sub">Select a course to manage its syllabus units and Course Outcomes</p>
            </div>
            <div class="obe-search-box">
                <?= obe_icon('search', 15) ?>
                <input class="obe-input" type="search" data-table-search="coursesTable" placeholder="Filter courses...">
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table id="coursesTable" class="obe-table">
                    <thead>
                        <tr>
                            <th>Code &amp; Title</th>
                            <th>Faculty</th>
                            <th class="is-num">Sem</th>
                            <th class="is-num">Units / COs</th>
                            <th class="is-num">Students</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($courses as $c): ?>
                            <tr>
                                <td><strong><?= e($c['course_code']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($c['course_name']) ?></div></td>
                                <td><?= e($c['faculty_name'] ?? 'Unassigned') ?></td>
                                <td class="is-num"><?= e((string) $c['semester']) ?></td>
                                <td class="is-num"><?= e((string) $c['unit_count']) ?>U / <?= e((string) $c['co_count']) ?>CO</td>
                                <td class="is-num"><?= e((string) $c['student_count']) ?></td>
                                <td><span class="obe-badge <?= (int) $c['is_active'] === 1 ? 'obe-badge--ok' : 'obe-badge--neutral' ?>"><?= (int) $c['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                                <td>
                                    <div class="obe-toolbar">
                                        <a class="obe-btn <?= (int) $c['id'] === $selectedCourseId ? '' : 'obe-btn--secondary' ?> obe-btn--sm" href="<?= e(app_url('hod/courses.php?course_id=' . (int) $c['id'])) ?>">Manage COs</a>
                                        <a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('hod/courses.php?course_id=' . (int) $c['id'] . '&edit_course=' . (int) $c['id'])) ?>">Edit</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </article>
</section>

<?php if ($selectedCourse): ?>
<section class="dash-grid">
    <!-- Syllabus Units -->
    <article class="obe-card col-4">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title"><?= e($selectedCourse['course_code']) ?> &middot; Syllabus Units</h2>
                <p class="obe-card-sub">Add or update unit titles</p>
            </div>
        </div>
        <div class="obe-card-body">
            <form method="post" style="margin-bottom:18px;" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_unit">
                <input type="hidden" name="course_id" value="<?= e((string) $selectedCourse['id']) ?>">
                <div class="obe-grid-2">
                    <div class="obe-field">
                        <label class="obe-label" for="unit_number">Unit #</label>
                        <input class="obe-input" id="unit_number" name="unit_number" type="number" min="1" max="10" required value="<?= e((string) (count($courseDetail['units']) + 1)) ?>">
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="unit_title">Unit Title</label>
                        <input class="obe-input" id="unit_title" name="unit_title" type="text" required placeholder="Unit topic">
                    </div>
                </div>
                <button class="obe-btn obe-btn--secondary obe-btn--sm" type="submit">Save Unit</button>
            </form>

            <?php if (empty($courseDetail['units'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No units defined yet</div></div>
            <?php else: ?>
                <div class="metric-pair">
                    <?php foreach ($courseDetail['units'] as $u): ?>
                        <div class="config-item">
                            <div class="config-k">Unit <?= e((string) $u['unit_number']) ?></div>
                            <div class="obe-text-strong" style="font-size:13px;margin-top:2px;"><?= e($u['unit_title']) ?></div>
                            <?php if (!empty($u['description'])): ?>
                                <div class="obe-text-xs obe-text-muted"><?= e($u['description']) ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </article>

    <!-- Course Outcomes (COs) for Selected Course -->
    <article class="obe-card col-8">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title"><?= e($selectedCourse['course_code']) ?> &middot; Course Outcomes (<?= e((string) count($courseDetail['cos'])) ?>)</h2>
                <p class="obe-card-sub">Create or edit COs linked to syllabus units and Bloom's taxonomy</p>
            </div>
        </div>
        <div class="obe-card-body">
            <form method="post" style="padding:16px;background:var(--obe-surface-alt);border:1px solid var(--obe-border);border-radius:8px;margin-bottom:18px;" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $editCo ? 'update_co' : 'create_co' ?>">
                <input type="hidden" name="course_id" value="<?= e((string) $selectedCourse['id']) ?>">
                <?php if ($editCo): ?>
                    <input type="hidden" name="co_id" value="<?= e((string) $editCo['id']) ?>">
                <?php endif; ?>

                <div class="obe-grid-2">
                    <div class="obe-field">
                        <label class="obe-label" for="co_code">CO Identifier</label>
                        <input class="obe-input" id="co_code" name="co_code" type="text" required placeholder="CO1..CO6" value="<?= e($editCo['co_code'] ?? '') ?>">
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="unit_id">Syllabus Unit</label>
                        <select class="obe-select" id="unit_id" name="unit_id">
                            <option value="">-- Optional --</option>
                            <?php foreach ($courseDetail['units'] as $u): ?>
                                <option value="<?= e((string) $u['id']) ?>" <?= ((int) ($editCo['unit_id'] ?? 0) === (int) $u['id']) ? 'selected' : '' ?>>
                                    Unit <?= e((string) $u['unit_number']) ?>: <?= e($u['unit_title']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="bloom_level">Bloom's Level</label>
                        <select class="obe-select" id="bloom_level" name="bloom_level">
                            <?php foreach (['L1'=>'L1: Remember','L2'=>'L2: Understand','L3'=>'L3: Apply','L4'=>'L4: Analyze','L5'=>'L5: Evaluate','L6'=>'L6: Create'] as $bl => $blLabel): ?>
                                <option value="<?= e($bl) ?>" <?= ($editCo['bloom_level'] ?? 'L3') === $bl ? 'selected' : '' ?>><?= e($blLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="co_target">Target Attainment (%)</label>
                        <input class="obe-input" id="co_target" name="target_attainment_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) ($editCo['target_attainment_pct'] ?? '60.00')) ?>">
                    </div>
                </div>
                <div class="obe-field">
                    <label class="obe-label" for="co_desc">CO Description</label>
                    <textarea class="obe-textarea" id="co_desc" name="description" required placeholder="Describe what students will be able to demonstrate..."><?= e($editCo['description'] ?? '') ?></textarea>
                </div>
                <div class="obe-toolbar">
                    <button class="obe-btn obe-btn--sm" type="submit"><?= $editCo ? 'Update Course Outcome' : 'Add Course Outcome' ?></button>
                    <?php if ($editCo): ?>
                        <a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('hod/courses.php?course_id=' . (int) $selectedCourse['id'])) ?>">Cancel Edit</a>
                    <?php endif; ?>
                </div>
            </form>

            <?php if (empty($courseDetail['cos'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No Course Outcomes defined for this course yet</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead>
                            <tr>
                                <th>CO</th>
                                <th>Description</th>
                                <th>Unit</th>
                                <th>Bloom</th>
                                <th>Mapped POs</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($courseDetail['cos'] as $co): ?>
                                <tr>
                                    <td><strong><?= e($co['co_code']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e(number_format((float) $co['target_attainment_pct'], 0)) ?>% target</div></td>
                                    <td><?= e($co['description']) ?></td>
                                    <td><?= $co['unit_number'] ? e('Unit ' . $co['unit_number']) : '<span class="obe-text-muted">-</span>' ?></td>
                                    <td><span class="obe-badge"><?= e($co['bloom_level']) ?></span></td>
                                    <td><?= $co['mapped_pos'] ? '<span class="obe-text-xs">' . e($co['mapped_pos']) . '</span>' : '<span class="obe-badge obe-badge--warn">Unmapped</span>' ?></td>
                                    <td><a class="obe-btn obe-btn--secondary obe-btn--sm" href="<?= e(app_url('hod/courses.php?course_id=' . (int) $selectedCourse['id'] . '&edit_co=' . (int) $co['id'])) ?>">Edit</a></td>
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
