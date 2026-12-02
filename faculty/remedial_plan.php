<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/faculty_service.php';

$user      = require_role(['faculty']);
$fid       = (int) $user['id'];
$pageTitle = 'Remedial Action Planning';
$activeNav = 'remedial-plan';
$breadcrumbs = [['label' => 'Faculty Portal', 'href' => 'faculty/dashboard.php'], ['label' => 'Remedial Planning']];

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

    try {
        if ($action === 'create_remedial') {
            $cid = (int) ($_POST['course_id'] ?? $selectedCourseId);
            faculty_create_remedial($_POST, $fid);
            set_flash('info', 'Remedial action assigned and student notified.');
            redirect('faculty/remedial_plan.php?course_id=' . $cid);
        } elseif ($action === 'update_remedial') {
            $rid = (int) ($_POST['remedial_id'] ?? 0);
            faculty_update_remedial($rid, $_POST, $fid);
            set_flash('info', 'Remedial progress updated.');
            redirect('faculty/remedial_plan.php?course_id=' . $selectedCourseId);
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$att = $selectedCourseId > 0 ? obe_compute_course_attainment($selectedCourseId, false, null) : null;
$details = $selectedCourseId > 0 ? hod_get_course_details($selectedCourseId) : ['cos' => []];
$remedials = faculty_list_remedials($fid, $selectedCourseId ?: null);

// Identify weak COs and weak students from live calculation
$weakCos = [];
$atRiskPairs = [];
if ($att) {
    $passThreshold = (float) $att['course']['student_pass_threshold_pct'];
    foreach ($att['co_results'] as $cr) {
        if ($cr['below_target']) {
            $weakCos[(int) $cr['co_id']] = $cr;
        }
    }
    foreach ($att['student_mastery'] as $sm) {
        foreach ($att['co_results'] as $cr) {
            $coId = (int) $cr['co_id'];
            $score = $sm['co_scores'][$coId] ?? null;
            if ($score !== null && $score < $passThreshold) {
                $atRiskPairs[] = [
                    'student_id'  => $sm['student_id'],
                    'roll_number' => $sm['roll_number'],
                    'full_name'   => $sm['full_name'],
                    'co_id'       => $coId,
                    'co_code'     => $cr['co_code'],
                    'score'       => $score,
                ];
            }
        }
    }
}

$prefillCoId = isset($_GET['co_id']) ? (int) $_GET['co_id'] : 0;
$prefillStudentId = isset($_GET['student_id']) ? (int) $_GET['student_id'] : 0;
$prefillBaseline = isset($_GET['baseline']) ? (string) $_GET['baseline'] : '';

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Weak CO Detection &amp; Remedial Management</h1>
        <p>Automatically identify underperforming Course Outcomes &amp; students and track remedial effectiveness.</p>
    </div>
    <div class="page-actions">
        <?php if (!empty($courses)): ?>
            <form method="get" style="display:flex;gap:8px;align-items:center;">
                <select name="course_id" class="obe-select" style="width:auto;min-width:230px;" onchange="this.form.submit()">
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= e((string) $c['id']) ?>" <?= (int) $c['id'] === $selectedCourseId ? 'selected' : '' ?>>
                            <?= e($c['course_code'] . ' — ' . $c['course_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php if ($error): ?>
    <div class="obe-alert obe-alert--err"><?= e($error) ?></div>
<?php endif; ?>

<?php if (!$att): ?>
    <section class="obe-card"><div class="obe-empty"><div class="obe-empty-title">No assigned courses found</div></div></section>
<?php else: ?>
    <?php if (!empty($weakCos)): ?>
        <div class="obe-alert obe-alert--warn">
            <strong>Auto-Detected Weak Outcomes:</strong>
            <?php foreach ($weakCos as $wc): ?>
                <?= e($wc['co_code'] . ' (' . number_format((float) $wc['final_pct'], 1) . '% < Target ' . number_format((float) $wc['target_pct'], 0) . '%)') ?>&nbsp;&nbsp;
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <section class="dash-grid" style="margin-bottom:20px;">
        <!-- Assign Remedial Form -->
        <article class="obe-card col-5">
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title">Assign Remedial Intervention</h2>
                    <p class="obe-card-sub">Target a specific Course Outcome and enrolled student</p>
                </div>
            </div>
            <div class="obe-card-body">
                <form method="post" data-prevent-double-submit>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_remedial">
                    <input type="hidden" name="course_id" value="<?= e((string) $selectedCourseId) ?>">

                    <div class="obe-grid-2">
                        <div class="obe-field">
                            <label class="obe-label" for="rem_co">Course Outcome</label>
                            <select class="obe-select" id="rem_co" name="co_id" required>
                                <?php foreach ($details['cos'] as $co): ?>
                                    <option value="<?= e((string) $co['id']) ?>" <?= $prefillCoId === (int) $co['id'] ? 'selected' : '' ?>>
                                        <?= e($co['co_code'] . ' (Target ' . $co['target_attainment_pct'] . '%)') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="rem_student">Enrolled Student</label>
                            <select class="obe-select" id="rem_student" name="student_id" required>
                                <?php foreach ($att['student_mastery'] as $sm): ?>
                                    <option value="<?= e((string) $sm['student_id']) ?>" <?= $prefillStudentId === (int) $sm['student_id'] ? 'selected' : '' ?>>
                                        <?= e($sm['roll_number'] . ' — ' . $sm['full_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="obe-field">
                        <label class="obe-label" for="rem_title">Remedial Task Title</label>
                        <input class="obe-input" id="rem_title" name="title" required placeholder="e.g. Guided Practice Worksheet & Concept Review">
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="rem_desc">Instructions &amp; Milestones</label>
                        <textarea class="obe-textarea" id="rem_desc" name="description" required placeholder="Specify deliverables and revision scope..."></textarea>
                    </div>
                    <div class="obe-grid-2">
                        <div class="obe-field">
                            <label class="obe-label" for="rem_res_title">Learning Resource Title</label>
                            <input class="obe-input" id="rem_res_title" name="resource_title" placeholder="Reference notes / lab sheet">
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="rem_res_url">Resource URL</label>
                            <input class="obe-input" id="rem_res_url" name="resource_url" type="url" placeholder="https://...">
                        </div>
                    </div>
                    <div class="obe-grid-2">
                        <div class="obe-field">
                            <label class="obe-label" for="rem_base">Baseline CO %</label>
                            <input class="obe-input" id="rem_base" name="baseline_co_pct" type="number" step="0.5" min="0" max="100" value="<?= e($prefillBaseline) ?>">
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="rem_due">Deadline</label>
                            <input class="obe-input" id="rem_due" name="deadline" type="date" required value="<?= e(date('Y-m-d', strtotime('+14 days'))) ?>">
                        </div>
                    </div>
                    <button class="obe-btn obe-btn--full" type="submit">Assign Remedial &amp; Notify Student</button>
                </form>
            </div>
        </article>

        <!-- Auto-Detected At-Risk Students -->
        <article class="obe-card col-7">
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title">At-Risk Student &amp; CO Pairs (<?= e((string) count($atRiskPairs)) ?>)</h2>
                    <p class="obe-card-sub">Students scoring below course pass threshold (<?= e((string) $att['course']['student_pass_threshold_pct']) ?>%)</p>
                </div>
            </div>
            <div class="obe-card-body obe-card-body--flush">
                <?php if (empty($atRiskPairs)): ?>
                    <div class="obe-empty"><div class="obe-empty-title">All evaluated students meet the CO threshold</div></div>
                <?php else: ?>
                    <div class="obe-table-wrap">
                        <table class="obe-table">
                            <thead><tr><th>Student</th><th>Weak CO</th><th class="is-num">Score %</th><th>Action</th></tr></thead>
                            <tbody>
                                <?php foreach ($atRiskPairs as $arp): ?>
                                    <tr>
                                        <td><strong><?= e($arp['roll_number']) ?></strong> &middot; <?= e($arp['full_name']) ?></td>
                                        <td><span class="obe-badge obe-badge--warn"><?= e($arp['co_code']) ?></span></td>
                                        <td class="is-num"><strong><?= e(number_format((float) $arp['score'], 1)) ?>%</strong></td>
                                        <td>
                                            <a class="obe-btn obe-btn--secondary obe-btn--sm"
                                               href="<?= e(app_url('faculty/remedial_plan.php?course_id=' . $selectedCourseId . '&co_id=' . $arp['co_id'] . '&student_id=' . $arp['student_id'] . '&baseline=' . $arp['score'])) ?>">
                                                Pre-fill Form
                                            </a>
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

    <!-- Active Remedial Actions Tracker -->
    <section class="obe-card">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Assigned Remedial Actions (<?= e((string) count($remedials)) ?>)</h2>
                <p class="obe-card-sub">Update completion status, deadlines, and post-remedial CO attainment %</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($remedials)): ?>
                <div class="obe-empty"><div class="obe-empty-title">No remedial actions recorded for this course</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead>
                            <tr>
                                <th>Student / CO</th>
                                <th>Remedial Task</th>
                                <th class="is-num">Baseline</th>
                                <th>Post-Remedial % &amp; Status</th>
                                <th>Deadline</th>
                                <th>Save</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($remedials as $r): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($r['roll_number']) ?></strong>
                                        <div class="obe-text-xs obe-text-muted"><?= e($r['student_name']) ?> &middot; <?= e($r['co_code']) ?></div>
                                    </td>
                                    <td>
                                        <strong><?= e($r['title']) ?></strong>
                                        <div class="obe-text-xs obe-text-muted"><?= e(mb_strimwidth((string) $r['description'], 0, 80, '...')) ?></div>
                                    </td>
                                    <td class="is-num"><?= $r['baseline_co_pct'] !== null ? e(number_format((float) $r['baseline_co_pct'], 1) . '%') : '-' ?></td>
                                    <td colspan="3">
                                        <form method="post" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;" data-prevent-double-submit>
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="update_remedial">
                                            <input type="hidden" name="remedial_id" value="<?= e((string) $r['id']) ?>">
                                            <input class="obe-input" name="post_remedial_co_pct" type="number" step="0.5" min="0" max="100"
                                                   value="<?= e((string) ($r['post_remedial_co_pct'] ?? '')) ?>" placeholder="Post %" style="width:76px;">
                                            <select class="obe-select" name="status" style="width:128px;">
                                                <?php foreach (['assigned','in_progress','submitted','completed','overdue'] as $st): ?>
                                                    <option value="<?= $st ?>" <?= $r['status'] === $st ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $st)) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <input class="obe-input" name="deadline" type="date" value="<?= e($r['deadline']) ?>" style="width:136px;">
                                            <button class="obe-btn obe-btn--secondary obe-btn--sm" type="submit">Update</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
