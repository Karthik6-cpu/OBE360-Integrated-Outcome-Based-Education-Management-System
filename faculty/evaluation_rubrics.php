<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/faculty_service.php';

$user      = require_role(['faculty']);
$fid       = (int) $user['id'];
$pageTitle = 'Descriptive Evaluation Rubrics';
$activeNav = 'rubrics';
$breadcrumbs = [['label' => 'Faculty Portal', 'href' => 'faculty/dashboard.php'], ['label' => 'Evaluation Rubrics']];

$error = null;
$descAssessments = faculty_list_descriptive_assessments($fid);

$selectedAssessmentId = isset($_GET['assessment_id']) && (int) $_GET['assessment_id'] > 0
    ? (int) $_GET['assessment_id']
    : (!empty($descAssessments) ? (int) $descAssessments[0]['id'] : 0);
$selectedEpqId = isset($_GET['epq_id']) && (int) $_GET['epq_id'] > 0 ? (int) $_GET['epq_id'] : null;
$selectedStudentId = isset($_GET['student_id']) && (int) $_GET['student_id'] > 0 ? (int) $_GET['student_id'] : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);
    $action = (string) ($_POST['action'] ?? '');
    $aid = (int) ($_POST['assessment_id'] ?? $selectedAssessmentId);
    $epq = (int) ($_POST['epq_id'] ?? 0);
    $sid = (int) ($_POST['student_id'] ?? 0);

    try {
        if ($action === 'save_criteria') {
            $names = is_array($_POST['criterion_name'] ?? null) ? $_POST['criterion_name'] : [];
            $maxes = is_array($_POST['max_marks'] ?? null) ? $_POST['max_marks'] : [];
            $ids   = is_array($_POST['criterion_id'] ?? null) ? $_POST['criterion_id'] : [];
            $rows  = [];
            foreach ($names as $i => $nm) {
                $rows[] = ['id' => $ids[$i] ?? null, 'criterion_name' => $nm, 'max_marks' => $maxes[$i] ?? 0];
            }
            faculty_save_rubric_criteria($aid, $epq, $rows, $fid);
            set_flash('info', 'Descriptive rubric criteria saved.');
            redirect('faculty/evaluation_rubrics.php?assessment_id=' . $aid . '&epq_id=' . $epq . ($sid ? '&student_id=' . $sid : ''));
        } elseif ($action === 'save_scores') {
            $total = faculty_save_rubric_scores(
                $aid,
                $epq,
                $sid,
                is_array($_POST['scores'] ?? null) ? $_POST['scores'] : [],
                is_array($_POST['feedback'] ?? null) ? $_POST['feedback'] : [],
                $fid
            );
            set_flash('info', "Scored {$total} marks via rubric and atomically updated student question marks.");
            redirect('faculty/evaluation_rubrics.php?assessment_id=' . $aid . '&epq_id=' . $epq . '&student_id=' . $sid);
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
        $selectedAssessmentId = $aid;
        $selectedEpqId = $epq ?: null;
        $selectedStudentId = $sid ?: null;
    }
}

$ws = null;
if ($selectedAssessmentId > 0) {
    try {
        $ws = faculty_get_rubric_workspace($selectedAssessmentId, $fid, $selectedEpqId, $selectedStudentId);
    } catch (RuntimeException $e) {
        render_error_page(403, 'Access Denied', $e->getMessage(), app_url('faculty/evaluation_rubrics.php'));
    }
}

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Descriptive Evaluation Rubrics</h1>
        <p>Define criterion breakdowns and grade student responses with transactional sync to <code>student_question_marks</code>.</p>
    </div>
    <div class="page-actions">
        <?php if (!empty($descAssessments)): ?>
            <form method="get" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                <select name="assessment_id" class="obe-select" style="width:auto;min-width:220px;" onchange="this.form.submit()">
                    <?php foreach ($descAssessments as $da): ?>
                        <option value="<?= e((string) $da['id']) ?>" <?= (int) $da['id'] === $selectedAssessmentId ? 'selected' : '' ?>>
                            <?= e($da['course_code'] . ' — ' . $da['title']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($ws && !empty($ws['desc_slots'])): ?>
                    <select name="epq_id" class="obe-select" style="width:auto;min-width:170px;" onchange="this.form.submit()">
                        <?php foreach ($ws['desc_slots'] as $ds): ?>
                            <option value="<?= e((string) $ds['epq_id']) ?>" <?= ((int) ($ws['selected_slot']['epq_id'] ?? 0) === (int) $ds['epq_id']) ? 'selected' : '' ?>>
                                <?= e($ds['question_number'] . ' (' . $ds['co_code'] . ', ' . $ds['max_marks'] . 'm)') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php if ($error): ?>
    <div class="obe-alert obe-alert--err"><?= e($error) ?></div>
<?php endif; ?>

<?php if (!$ws || !$ws['selected_slot']): ?>
    <section class="obe-card"><div class="obe-empty"><div class="obe-empty-title">No paper-linked descriptive questions available</div></div></section>
<?php else:
    $slot = $ws['selected_slot'];
    $selStu = $ws['selected_student'];
?>
<section class="dash-grid">
    <!-- Left Card: Criterion Setup -->
    <article class="obe-card col-5">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Rubric Criteria — <?= e($slot['question_number']) ?></h2>
                <p class="obe-card-sub">Max allocated marks: <strong><?= e((string) $slot['max_marks']) ?></strong> (<?= e($slot['co_code']) ?>)</p>
            </div>
        </div>
        <div class="obe-card-body">
            <form method="post" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_criteria">
                <input type="hidden" name="assessment_id" value="<?= e((string) $selectedAssessmentId) ?>">
                <input type="hidden" name="epq_id" value="<?= e((string) $slot['epq_id']) ?>">
                <input type="hidden" name="student_id" value="<?= e((string) ($selStu['student_id'] ?? 0)) ?>">

                <div class="obe-table-wrap" style="margin-bottom:14px;">
                    <table class="obe-table">
                        <thead><tr><th>Criterion</th><th style="width:95px;">Max Marks</th></tr></thead>
                        <tbody>
                            <?php
                            $rowsToRender = $ws['criteria'];
                            while (count($rowsToRender) < 4) {
                                $rowsToRender[] = ['id' => '', 'criterion_name' => '', 'max_marks' => ''];
                            }
                            foreach ($rowsToRender as $cr):
                            ?>
                                <tr>
                                    <td>
                                        <input type="hidden" name="criterion_id[]" value="<?= e((string) ($cr['id'] ?? '')) ?>">
                                        <input class="obe-input" name="criterion_name[]" value="<?= e((string) ($cr['criterion_name'] ?? '')) ?>" placeholder="Criterion name (leave blank to omit)">
                                    </td>
                                    <td>
                                        <input class="obe-input" name="max_marks[]" type="number" step="0.5" min="0" max="<?= e((string) $slot['max_marks']) ?>" value="<?= e((string) ($cr['max_marks'] ?? '')) ?>">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button class="obe-btn obe-btn--secondary obe-btn--full" type="submit">Save Rubric Criteria</button>
            </form>
        </div>
    </article>

    <!-- Right Card: Student Scoring & Atomic Marks Sync -->
    <article class="obe-card col-7">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Student Rubric Grading</h2>
                <p class="obe-card-sub">Select a student, enter criterion scores &amp; feedback; total syncs atomically</p>
            </div>
            <form method="get" style="display:flex;gap:8px;align-items:center;">
                <input type="hidden" name="assessment_id" value="<?= e((string) $selectedAssessmentId) ?>">
                <input type="hidden" name="epq_id" value="<?= e((string) $slot['epq_id']) ?>">
                <select name="student_id" class="obe-select" style="width:auto;min-width:210px;" onchange="this.form.submit()">
                    <?php foreach ($ws['students'] as $st): ?>
                        <option value="<?= e((string) $st['student_id']) ?>" <?= ((int) ($selStu['student_id'] ?? 0) === (int) $st['student_id']) ? 'selected' : '' ?>>
                            <?= e($st['roll_number'] . ' — ' . $st['full_name'] . ' (' . ucfirst($st['attendance_status']) . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
        <div class="obe-card-body">
            <?php if (!$selStu): ?>
                <div class="obe-empty"><div class="obe-empty-title">No enrolled students</div></div>
            <?php elseif (empty($ws['criteria'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">Add rubric criteria on the left before grading</div></div>
            <?php elseif (in_array((string) $selStu['attendance_status'], ['absent', 'exempted'], true)): ?>
                <div class="obe-alert obe-alert--warn">
                    <strong><?= e($selStu['roll_number'] . ' (' . $selStu['full_name'] . ')') ?></strong> is marked <strong><?= e(ucfirst((string) $selStu['attendance_status'])) ?></strong>. Rubric scores cannot be awarded to absent or exempted students.
                </div>
            <?php else:
                $sqmRow = $ws['marks_map'][(int) $selStu['student_id']][$slot['question_number']] ?? null;
            ?>
                <div class="obe-summary-box" style="margin-top:0;display:flex;justify-content:space-between;align-items:center;">
                    <span>Student: <strong><?= e($selStu['roll_number'] . ' — ' . $selStu['full_name']) ?></strong></span>
                    <span>
                        Synced Question Mark:
                        <strong><?= $sqmRow && $sqmRow['marks_obtained'] !== null ? e($sqmRow['marks_obtained'] . ' / ' . $slot['max_marks'] . ' (' . strtoupper((string) $sqmRow['evaluation_source']) . ')') : 'Unevaluated (NULL)' ?></strong>
                    </span>
                </div>

                <form method="post" data-prevent-double-submit>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_scores">
                    <input type="hidden" name="assessment_id" value="<?= e((string) $selectedAssessmentId) ?>">
                    <input type="hidden" name="epq_id" value="<?= e((string) $slot['epq_id']) ?>">
                    <input type="hidden" name="student_id" value="<?= e((string) $selStu['student_id']) ?>">

                    <div class="obe-table-wrap" style="margin-bottom:14px;">
                        <table class="obe-table">
                            <thead><tr><th>Criterion</th><th class="is-num">Max</th><th style="width:100px;">Awarded</th><th>Feedback</th></tr></thead>
                            <tbody>
                                <?php foreach ($ws['criteria'] as $c):
                                    $rid = (int) $c['id'];
                                    $sc = $ws['scores_map'][$rid] ?? null;
                                ?>
                                    <tr>
                                        <td><strong><?= e($c['criterion_name']) ?></strong></td>
                                        <td class="is-num"><?= e((string) $c['max_marks']) ?></td>
                                        <td>
                                            <input class="obe-input" type="number" step="0.25" min="0" max="<?= e((string) $c['max_marks']) ?>"
                                                   name="scores[<?= e((string) $rid) ?>]" required
                                                   value="<?= e((string) ($sc['marks_awarded'] ?? '')) ?>">
                                        </td>
                                        <td>
                                            <input class="obe-input" name="feedback[<?= e((string) $rid) ?>]" value="<?= e((string) ($sc['feedback'] ?? '')) ?>" placeholder="Criterion feedback">
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <button class="obe-btn" type="submit">Save Rubric Scores &amp; Sync Marks</button>
                </form>
            <?php endif; ?>
        </div>
    </article>
</section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
