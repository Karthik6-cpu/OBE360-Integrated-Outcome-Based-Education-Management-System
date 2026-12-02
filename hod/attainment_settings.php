<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/hod_service.php';

$user        = require_role(['hod']);
$pageTitle   = 'Attainment Configuration';
$activeNav   = 'attainment-settings';
$breadcrumbs = [['label' => 'HOD Portal', 'href' => 'hod/dashboard.php'], ['label' => 'Attainment Settings']];

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'update_institutional') {
            hod_update_institutional_settings($_POST, (int) $user['id']);
            set_flash('info', 'Institutional attainment configuration saved and logged.');
            redirect('hod/attainment_settings.php');
        } elseif ($action === 'update_course') {
            $cid = (int) ($_POST['course_id'] ?? 0);
            hod_update_course_attainment_config($cid, $_POST);
            set_flash('info', 'Course attainment override updated and logged.');
            redirect('hod/attainment_settings.php?course_id=' . $cid);
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$inst    = db()->query("SELECT * FROM obe_settings WHERE setting_scope = 'institutional' LIMIT 1")->fetch() ?: [];
$courses = hod_list_courses();
$selectedCourseId = isset($_GET['course_id']) ? (int) $_GET['course_id'] : (!empty($courses) ? (int) $courses[0]['id'] : 0);
$selectedCourse   = null;
foreach ($courses as $c) {
    if ((int) $c['id'] === $selectedCourseId) {
        $selectedCourse = $c;
        break;
    }
}

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Attainment Methodology &amp; Threshold Configuration</h1>
        <p>Configure direct/indirect weights, pass thresholds, NBA Level 0&ndash;3 cutoffs, and absent policies. Historical snapshots remain untouched.</p>
    </div>
</section>

<?php if ($error !== null): ?>
    <div class="obe-alert obe-alert--err" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<div class="obe-alert obe-alert--info">
    <strong>Weight Normalization Rule:</strong> When indirect survey data is unavailable for a CO, Direct attainment automatically receives <strong>100% effective weight</strong> (never penalized to 80%). Changing settings applies only to future calculations and never alters existing historical snapshots.
</div>

<section class="dash-grid">
    <!-- Institutional Policy -->
    <article class="obe-card col-6">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Institutional OBE Policy Defaults</h2>
                <p class="obe-card-sub">Global baseline stored in <code>obe_settings</code></p>
            </div>
        </div>
        <div class="obe-card-body">
            <form method="post" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_institutional">

                <div class="obe-grid-2">
                    <div class="obe-field">
                        <label class="obe-label" for="inst_direct">Direct Weight (%)</label>
                        <input class="obe-input" id="inst_direct" name="direct_weight_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) ($inst['default_direct_weight_pct'] ?? 80)) ?>">
                        <div class="obe-hint">Weight for exams, tests &amp; rubrics (Direct + Indirect must = 100%).</div>
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="inst_indirect">Indirect Weight (%)</label>
                        <input class="obe-input" id="inst_indirect" name="indirect_weight_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) ($inst['default_indirect_weight_pct'] ?? 20)) ?>">
                        <div class="obe-hint">Weight for course exit surveys when available.</div>
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="inst_pass">Student Pass Threshold (%)</label>
                        <input class="obe-input" id="inst_pass" name="student_pass_threshold_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) ($inst['default_student_pass_threshold_pct'] ?? 50)) ?>">
                        <div class="obe-hint">Minimum % a student must score on CO questions to count as attaining that CO.</div>
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="inst_target">Default CO Target (%)</label>
                        <input class="obe-input" id="inst_target" name="co_target_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) ($inst['default_co_target_pct'] ?? 60)) ?>">
                        <div class="obe-hint">Class % benchmark below which a CO triggers remedial alerts.</div>
                    </div>
                </div>

                <div class="obe-grid-2" style="grid-template-columns:repeat(3,1fr);">
                    <div class="obe-field">
                        <label class="obe-label" for="inst_l1">NBA Level 1 Min (%)</label>
                        <input class="obe-input" id="inst_l1" name="level_1_min_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) ($inst['level_1_min_pct'] ?? 50)) ?>">
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="inst_l2">NBA Level 2 Min (%)</label>
                        <input class="obe-input" id="inst_l2" name="level_2_min_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) ($inst['level_2_min_pct'] ?? 60)) ?>">
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="inst_l3">NBA Level 3 Min (%)</label>
                        <input class="obe-input" id="inst_l3" name="level_3_min_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) ($inst['level_3_min_pct'] ?? 70)) ?>">
                    </div>
                </div>
                <div class="obe-hint" style="margin:-10px 0 14px;">Thresholds must satisfy Level 1 &lt; Level 2 &lt; Level 3.</div>

                <div class="obe-field">
                    <label class="obe-label" for="absent_policy">Absent Student Handling Policy</label>
                    <select class="obe-select" id="absent_policy" name="absent_policy">
                        <option value="exclude" <?= ($inst['absent_policy'] ?? 'exclude') === 'exclude' ? 'selected' : '' ?>>Exclude Absent Students from Class Denominator (Track Separately)</option>
                        <option value="count_not_attained" <?= ($inst['absent_policy'] ?? '') === 'count_not_attained' ? 'selected' : '' ?>>Count Absent Students as Non-Attained in Denominator</option>
                    </select>
                    <div class="obe-hint">Unevaluated &amp; Exempted students are always excluded from denominators and never treated as 0 marks.</div>
                </div>

                <button class="obe-btn" type="submit">Save Institutional Settings</button>
            </form>
        </div>
    </article>

    <!-- Per-Course Overrides -->
    <article class="obe-card col-6">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Course-Level Overrides</h2>
                <p class="obe-card-sub">Customize weights and NBA cutoffs for an individual course</p>
            </div>
            <form method="get">
                <select name="course_id" class="obe-select" onchange="this.form.submit()" aria-label="Select course for override">
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= e((string) $c['id']) ?>" <?= (int) $c['id'] === $selectedCourseId ? 'selected' : '' ?>>
                            <?= e($c['course_code'] . ' — ' . $c['course_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
        <div class="obe-card-body">
            <?php if (!$selectedCourse): ?>
                <div class="obe-empty"><div class="obe-empty-title">No active courses found</div></div>
            <?php else: ?>
                <form method="post" data-prevent-double-submit>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_course">
                    <input type="hidden" name="course_id" value="<?= e((string) $selectedCourse['id']) ?>">

                    <div class="obe-grid-2">
                        <div class="obe-field">
                            <label class="obe-label" for="c_direct">Direct Weight (%)</label>
                            <input class="obe-input" id="c_direct" name="direct_weight_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) $selectedCourse['direct_weight_pct']) ?>">
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="c_indirect">Indirect Weight (%)</label>
                            <input class="obe-input" id="c_indirect" name="indirect_weight_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) $selectedCourse['indirect_weight_pct']) ?>">
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="c_pass">Student Pass Threshold (%)</label>
                            <input class="obe-input" id="c_pass" name="student_pass_threshold_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) $selectedCourse['student_pass_threshold_pct']) ?>">
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="c_target">Course CO Target (%)</label>
                            <input class="obe-input" id="c_target" name="co_target_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) $selectedCourse['co_target_pct']) ?>">
                        </div>
                    </div>

                    <div class="obe-grid-2" style="grid-template-columns:repeat(3,1fr);">
                        <div class="obe-field">
                            <label class="obe-label" for="c_l1">Level 1 Min (%)</label>
                            <input class="obe-input" id="c_l1" name="level_1_min_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) $selectedCourse['level_1_min_pct']) ?>">
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="c_l2">Level 2 Min (%)</label>
                            <input class="obe-input" id="c_l2" name="level_2_min_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) $selectedCourse['level_2_min_pct']) ?>">
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="c_l3">Level 3 Min (%)</label>
                            <input class="obe-input" id="c_l3" name="level_3_min_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) $selectedCourse['level_3_min_pct']) ?>">
                        </div>
                    </div>

                    <button class="obe-btn obe-btn--secondary" type="submit">Save <?= e($selectedCourse['course_code']) ?> Overrides</button>
                </form>
            <?php endif; ?>
        </div>
    </article>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
