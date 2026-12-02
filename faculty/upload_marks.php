<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/faculty_service.php';

$user          = require_role(['faculty']);
$fid           = (int) $user['id'];
$pageTitle     = 'Assessments, Statuses & Marks Upload';
$activeNav     = 'marks';
$loadFacultyJs = true;
$breadcrumbs   = [['label' => 'Faculty Portal', 'href' => 'faculty/dashboard.php'], ['label' => 'Marks Upload']];

$error = null;
$courses = faculty_list_assigned_courses($fid);
$assessmentTypes = faculty_list_assessment_types();
$assessments = faculty_list_assessments($fid);

$selectedAssessmentId = isset($_GET['assessment_id']) && (int) $_GET['assessment_id'] > 0
    ? (int) $_GET['assessment_id']
    : (!empty($assessments) ? (int) $assessments[0]['id'] : 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create_assessment') {
            $newAid = faculty_create_assessment($_POST, $fid);
            set_flash('info', 'Assessment created and all enrolled students initialized as Unevaluated.');
            redirect('faculty/upload_marks.php?assessment_id=' . $newAid);
        } elseif ($action === 'save_marks') {
            $aid = (int) ($_POST['assessment_id'] ?? 0);
            $res = faculty_save_statuses_and_marks(
                $aid,
                is_array($_POST['statuses'] ?? null) ? $_POST['statuses'] : [],
                is_array($_POST['reasons'] ?? null) ? $_POST['reasons'] : [],
                is_array($_POST['marks'] ?? null) ? $_POST['marks'] : [],
                $fid
            );
            set_flash('info', "Saved {$res['statuses_updated']} student status(es) and {$res['marks_saved']} evaluated mark(s).");
            redirect('faculty/upload_marks.php?assessment_id=' . $aid);
        } elseif ($action === 'upload_csv') {
            $aid = (int) ($_POST['assessment_id'] ?? 0);
            if (empty($_FILES['marks_csv']['tmp_name']) || (int) ($_FILES['marks_csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException('Select a valid CSV file to upload.');
            }
            $res = faculty_import_marks_csv($aid, (string) $_FILES['marks_csv']['tmp_name'], $fid);
            set_flash('info', "CSV imported cleanly: {$res['rows_processed']} row(s) ({$res['evaluated_marks']} evaluated, {$res['status_only_rows']} explicit status-only).");
            redirect('faculty/upload_marks.php?assessment_id=' . $aid);
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
        if (!empty($_POST['assessment_id'])) {
            $selectedAssessmentId = (int) $_POST['assessment_id'];
        }
    }
}

$workspace = null;
if ($selectedAssessmentId > 0) {
    try {
        $workspace = faculty_get_assessment_workspace($selectedAssessmentId, $fid);
    } catch (RuntimeException $e) {
        render_error_page(403, 'Access Denied', $e->getMessage(), app_url('faculty/upload_marks.php'));
    }
}

$createCourseId = isset($_GET['create_course_id']) ? (int) $_GET['create_course_id'] : (!empty($courses) ? (int) $courses[0]['id'] : 0);
if ($createCourseId > 0) {
    require_course_access($createCourseId, false, false);
}
$createCourseDetails = $createCourseId > 0 ? hod_get_course_details($createCourseId) : ['cos' => []];
$publishedPapers = $createCourseId > 0 ? faculty_list_published_papers_for_course($createCourseId) : [];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Assessment Marks &amp; Participation Statuses</h1>
        <p>Explicitly track <code>present</code>, <code>absent</code>, <code>exempted</code>, and <code>unevaluated</code> students. Blank cells remain <code>NULL</code> and are never treated as <code>0</code>.</p>
    </div>
    <div class="page-actions">
        <?php if (!empty($assessments)): ?>
            <form method="get" style="display:flex;gap:8px;align-items:center;">
                <label class="obe-label" for="assessSelect" style="margin:0;">Assessment:</label>
                <select id="assessSelect" name="assessment_id" class="obe-select" style="width:auto;min-width:260px;" onchange="this.form.submit()">
                    <?php foreach ($assessments as $a): ?>
                        <option value="<?= e((string) $a['id']) ?>" <?= (int) $a['id'] === $selectedAssessmentId ? 'selected' : '' ?>>
                            <?= e($a['course_code'] . ' — ' . $a['title'] . ' (' . $a['assessment_date'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php endif; ?>
        <?php if ($workspace && !empty($workspace['assessment']['exam_paper_id'])): ?>
            <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('faculty/evaluation_rubrics.php?assessment_id=' . $selectedAssessmentId)) ?>">
                <?= obe_icon('clipboard', 16) ?>
                <span>Descriptive Rubrics</span>
            </a>
        <?php endif; ?>
    </div>
</section>

<?php if ($error): ?>
    <div class="obe-alert obe-alert--err"><?= e($error) ?></div>
<?php endif; ?>

<section class="dash-grid" style="margin-bottom:20px;">
    <!-- Transactional CSV Upload -->
    <article class="obe-card col-6">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Transactional CSV Marks Upload</h2>
                <p class="obe-card-sub">Full rollback on invalid student, out-of-range mark, wrong question, or duplicate row</p>
            </div>
        </div>
        <div class="obe-card-body">
            <?php if (!$workspace): ?>
                <div class="obe-empty"><div class="obe-empty-title">Select or create an assessment first</div></div>
            <?php else: ?>
                <form method="post" enctype="multipart/form-data" data-prevent-double-submit>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="upload_csv">
                    <input type="hidden" name="assessment_id" value="<?= e((string) $selectedAssessmentId) ?>">
                    <div class="obe-field">
                        <label class="obe-label" for="marks_csv">CSV File (<code style="overflow-wrap:anywhere;white-space:normal;">roll_number, question_number, marks_obtained, attendance_status</code>)</label>
                        <input class="obe-input" id="marks_csv" name="marks_csv" type="file" accept=".csv,text/csv" required>
                        <p class="obe-help">
                            Valid slots: <strong><?= e(implode(', ', array_map(fn($s) => $s['question_number'] . ' (/' . $s['max_marks'] . ')', $workspace['slots']))) ?></strong>.
                            Explicit <code>0</code> marks record as Evaluated 0; leave blank or use <code>absent</code>/<code>exempted</code>/<code>unevaluated</code> to preserve <code>NULL</code>.
                        </p>
                    </div>
                    <button class="obe-btn" type="submit">Upload &amp; Validate CSV Marks</button>
                </form>
            <?php endif; ?>
        </div>
    </article>

    <!-- Create New Assessment -->
    <article class="obe-card col-6">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Create New Direct Assessment</h2>
                <p class="obe-card-sub">Link a published exam paper or define direct CO assignment/lab marks</p>
            </div>
        </div>
        <div class="obe-card-body">
            <form method="post" class="obe-grid-2" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_assessment">
                <div class="obe-field">
                    <label class="obe-label" for="ca_course">Course</label>
                    <select class="obe-select" id="ca_course" name="course_id">
                        <?php foreach ($courses as $c): ?>
                            <option value="<?= e((string) $c['id']) ?>" <?= (int) $c['id'] === $createCourseId ? 'selected' : '' ?>>
                                <?= e($c['course_code'] . ' — ' . $c['course_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="obe-field">
                    <label class="obe-label" for="ca_type">Assessment Type</label>
                    <select class="obe-select" id="ca_type" name="assessment_type_id">
                        <?php foreach ($assessmentTypes as $at): ?>
                            <option value="<?= e((string) $at['id']) ?>"><?= e($at['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="obe-field obe-grid-full">
                    <label class="obe-label" for="ca_title">Assessment Title</label>
                    <input class="obe-input" id="ca_title" name="title" required placeholder="e.g. CS301 CIA-2 Internal Test">
                </div>
                <div class="obe-field">
                    <label class="obe-label" for="ca_date">Date</label>
                    <input class="obe-input" id="ca_date" name="assessment_date" type="date" required value="<?= e(date('Y-m-d')) ?>">
                </div>
                <div class="obe-field">
                    <label class="obe-label" for="ca_weight">Direct Weight % &amp; Max Marks</label>
                    <div style="display:flex;gap:6px;">
                        <input class="obe-input" name="weight_in_direct_pct" type="number" step="1" min="1" max="100" value="40" title="Weight in Direct %">
                        <input class="obe-input" name="max_marks" type="number" step="0.5" min="1" max="500" value="20" title="Max Marks">
                    </div>
                </div>
                <div class="obe-field obe-grid-full">
                    <label class="obe-label" for="ca_paper">Linked Exam Paper (Optional)</label>
                    <select class="obe-select" id="ca_paper" name="exam_paper_id">
                        <option value="">None (Non-paper Assignment / Lab mapped directly to COs)</option>
                        <?php foreach ($publishedPapers as $pp): ?>
                            <option value="<?= e((string) $pp['id']) ?>"><?= e($pp['paper_code'] . ' — ' . $pp['title'] . ' (' . $pp['total_marks'] . 'm)') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="obe-field obe-grid-full">
                    <label class="obe-label">CO Mapping (required when no Exam Paper is linked)</label>
                    <div style="display:flex;gap:12px;flex-wrap:wrap;">
                        <?php foreach ($createCourseDetails['cos'] as $co): ?>
                            <label class="obe-check">
                                <input type="checkbox" name="co_ids[]" value="<?= e((string) $co['id']) ?>">
                                <span><?= e($co['co_code']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="obe-grid-full">
                    <button class="obe-btn obe-btn--secondary" type="submit">Create Assessment</button>
                </div>
            </form>
        </div>
    </article>
</section>

<?php if ($workspace): ?>
    <section class="obe-card">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title"><?= e($workspace['assessment']['course_code'] . ' — ' . $workspace['assessment']['title']) ?></h2>
                <p class="obe-card-sub">
                    <?= e($workspace['assessment']['type_name']) ?> &middot; Max <?= e((string) $workspace['assessment']['max_marks']) ?> marks &middot;
                    Weight <?= e((string) $workspace['assessment']['weight_in_direct_pct']) ?>%
                    <?= $workspace['assessment']['paper_code'] ? ' &middot; Paper: ' . e($workspace['assessment']['paper_code']) : '' ?>
                </p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <form method="post" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_marks">
                <input type="hidden" name="assessment_id" value="<?= e((string) $selectedAssessmentId) ?>">

                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Participation Status</th>
                                <th>Reason / Note</th>
                                <?php foreach ($workspace['slots'] as $sl): ?>
                                    <th title="<?= e($sl['label']) ?>">
                                        <?= e($sl['question_number']) ?><br>
                                        <span class="obe-text-xs obe-text-muted"><?= e($sl['co_code']) ?> (/<?= e((string) $sl['max_marks']) ?>)</span>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($workspace['students'] as $st):
                                $sid = (int) $st['student_id'];
                                $att = (string) $st['attendance_status'];
                            ?>
                                <tr data-student-row="<?= e((string) $sid) ?>">
                                    <td>
                                        <strong><?= e($st['roll_number']) ?></strong>
                                        <div class="obe-text-xs obe-text-muted"><?= e($st['full_name']) ?></div>
                                    </td>
                                    <td>
                                        <select class="obe-select" name="statuses[<?= e((string) $sid) ?>]" data-attendance-select style="min-width:128px;">
                                            <?php foreach (['present' => 'Present', 'absent' => 'Absent', 'exempted' => 'Exempted', 'unevaluated' => 'Unevaluated'] as $val => $lbl): ?>
                                                <option value="<?= $val ?>" <?= $att === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <input class="obe-input" name="reasons[<?= e((string) $sid) ?>]" value="<?= e($st['status_reason'] ?? '') ?>" placeholder="Optional reason" style="min-width:130px;">
                                    </td>
                                    <?php foreach ($workspace['slots'] as $sl):
                                        $qNum = $sl['question_number'];
                                        $row = $workspace['marks_map'][$sid][$qNum] ?? null;
                                        $val = ($row && $row['evaluation_status'] === 'evaluated' && $row['marks_obtained'] !== null)
                                            ? (string) $row['marks_obtained']
                                            : '';
                                    ?>
                                        <td>
                                            <input class="obe-input"
                                                   type="number"
                                                   step="0.25"
                                                   min="0"
                                                   max="<?= e((string) $sl['max_marks']) ?>"
                                                   name="marks[<?= e((string) $sid) ?>][<?= e($qNum) ?>]"
                                                   value="<?= e($val) ?>"
                                                   placeholder="NULL"
                                                   data-mark-input
                                                   <?= $att !== 'present' ? 'disabled' : '' ?>
                                                   style="width:74px;">
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div style="padding:16px 22px;display:flex;justify-content:space-between;align-items:center;border-top:1px solid var(--obe-border);">
                    <span class="obe-text-xs obe-text-muted">Non-present students keep <code>marks_obtained = NULL</code> automatically.</span>
                    <button class="obe-btn" type="submit">Save Statuses &amp; Marks</button>
                </div>
            </form>
        </div>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
