<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/student_service.php';

$user          = require_role(['student']);
$sid           = (int) $user['id'];
$pageTitle     = 'Practice Test Generator';
$activeNav     = 'practice';
$loadStudentJs = true;
$breadcrumbs   = [['label' => 'Student Portal', 'href' => 'student/dashboard.php'], ['label' => 'Practice Generator']];

$error = null;
$courses = student_list_enrolled_courses($sid);
$selectedCourseId = isset($_GET['course_id']) && (int) $_GET['course_id'] > 0
    ? (int) $_GET['course_id']
    : (!empty($courses) ? (int) $courses[0]['id'] : 0);

if ($selectedCourseId > 0) {
    require_course_access($selectedCourseId, false, false);
}

$attemptId = isset($_GET['attempt_id']) && (int) $_GET['attempt_id'] > 0 ? (int) $_GET['attempt_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'start') {
            $started = student_start_practice_attempt($sid, $_POST);
            redirect('student/practice_generator.php?attempt_id=' . (int) $started['attempt_id']);
        } elseif ($action === 'submit') {
            $aid = (int) ($_POST['attempt_id'] ?? 0);
            $res = student_submit_practice_attempt($aid, $sid, is_array($_POST['answers'] ?? null) ? $_POST['answers'] : []);
            set_flash('info', "Practice submitted cleanly! MCQ Score: {$res['mcq_correct']}/{$res['mcq_count']} ({$res['score_pct']}%).");
            redirect('student/practice_generator.php?attempt_id=' . $aid);
        }
    } catch (RuntimeException $e) {
        render_error_page(403, 'Access Denied', $e->getMessage(), app_url('student/practice_generator.php'));
    } catch (Throwable $e) {
        $error = $e->getMessage();
        if (!empty($_POST['attempt_id'])) {
            $attemptId = (int) $_POST['attempt_id'];
        }
    }
}

$attemptDetail = null;
if ($attemptId > 0) {
    try {
        $attemptDetail = student_get_practice_attempt_detail($attemptId, $sid);
        $selectedCourseId = (int) $attemptDetail['attempt']['course_id'];
    } catch (RuntimeException $e) {
        render_error_page(403, 'Access Denied', $e->getMessage(), app_url('student/practice_generator.php'));
    }
}

$poolMeta = $selectedCourseId > 0 ? student_get_practice_pool_meta($sid, $selectedCourseId) : ['units' => [], 'total_practice' => 0, 'mcq_count' => 0, 'desc_count' => 0];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Self-Practice Test Generator</h1>
        <p>Generates custom quizzes strictly from <code>pool_type = 'practice'</code> with instant MCQ grading, explanations, and descriptive study hints.</p>
    </div>
    <div class="page-actions">
        <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('student/practice_history.php')) ?>">
            <?= obe_icon('clock', 16) ?>
            <span>Practice History</span>
        </a>
    </div>
</section>

<?php if ($error): ?>
    <div class="obe-alert obe-alert--err"><?= e($error) ?></div>
<?php endif; ?>

<?php if (empty($courses)): ?>
    <section class="obe-card"><div class="obe-empty"><div class="obe-empty-title">No enrolled courses available for practice</div></div></section>
<?php else: ?>
<section class="dash-grid">
    <!-- Left Card: Generator Settings -->
    <article class="obe-card col-4">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Configure Practice Session</h2>
                <p class="obe-card-sub">Zero examination paper leakage guaranteed</p>
            </div>
        </div>
        <div class="obe-card-body">
            <form method="post" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="start">

                <div class="obe-field">
                    <label class="obe-label" for="pr_course">Enrolled Course</label>
                    <select class="obe-select" id="pr_course" name="course_id" data-practice-course-select data-api-url="<?= e(app_url('api/practice.php')) ?>">
                        <?php foreach ($courses as $c): ?>
                            <option value="<?= e((string) $c['id']) ?>" <?= (int) $c['id'] === $selectedCourseId ? 'selected' : '' ?>>
                                <?= e($c['course_code'] . ' — ' . $c['course_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="obe-help" id="practicePoolHint">Practice Pool: <?= e((string) $poolMeta['mcq_count']) ?> MCQs, <?= e((string) $poolMeta['desc_count']) ?> Descriptive items</p>
                </div>

                <div class="obe-field">
                    <label class="obe-label" for="pr_unit">Syllabus Unit</label>
                    <select class="obe-select" id="pr_unit" name="unit_id">
                        <option value="">All Units</option>
                        <?php foreach ($poolMeta['units'] as $u): ?>
                            <option value="<?= e((string) $u['id']) ?>">Unit <?= e((string) $u['unit_number'] . ': ' . $u['unit_title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="obe-grid-2">
                    <div class="obe-field">
                        <label class="obe-label" for="pr_type">Question Type</label>
                        <select class="obe-select" id="pr_type" name="question_type_filter">
                            <option value="all">All (MCQ + Desc)</option>
                            <option value="mcq">MCQ Only</option>
                            <option value="descriptive">Descriptive Only</option>
                        </select>
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="pr_diff">Difficulty</label>
                        <select class="obe-select" id="pr_diff" name="difficulty_filter">
                            <option value="all">All Levels</option>
                            <option value="easy">Easy</option>
                            <option value="medium">Medium</option>
                            <option value="hard">Hard</option>
                        </select>
                    </div>
                </div>

                <div class="obe-field">
                    <label class="obe-label" for="pr_cnt">Number of Questions (1&ndash;20)</label>
                    <input class="obe-input" id="pr_cnt" name="question_count" type="number" min="1" max="20" value="5" required>
                </div>

                <button class="obe-btn obe-btn--full" type="submit">Generate Practice Quiz</button>
            </form>
        </div>
    </article>

    <!-- Right Card: Active Quiz or Instant Graded Review -->
    <article class="obe-card col-8">
        <?php if (!$attemptDetail): ?>
            <div class="obe-empty">
                <div class="obe-empty-icon"><?= obe_icon('layers', 22) ?></div>
                <div class="obe-empty-title">Ready to start a practice test</div>
                <div class="obe-text-xs">Choose a course, unit, type, and difficulty on the left to start practicing.</div>
            </div>
        <?php else:
            $att = $attemptDetail['attempt'];
            $isDone = ($att['status'] === 'completed');
        ?>
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title">Attempt #<?= e((string) $att['id']) ?> &mdash; <?= e($att['course_code']) ?></h2>
                    <p class="obe-card-sub">
                        <?= e((string) $att['total_questions']) ?> Question(s) &middot;
                        Difficulty: <?= e(ucfirst((string) $att['difficulty_filter'])) ?> &middot;
                        Type: <?= e(strtoupper((string) $att['question_type_filter'])) ?>
                    </p>
                </div>
                <?php if ($isDone): ?>
                    <span class="obe-badge <?= (float) $att['score_pct'] >= 60 ? 'obe-badge--ok' : 'obe-badge--warn' ?>">
                        MCQ Score: <?= e((string) $att['mcq_correct'] . '/' . (string) $att['mcq_count'] . ' (' . number_format((float) $att['score_pct'], 1) . '%)') ?>
                    </span>
                <?php else: ?>
                    <span class="obe-badge obe-badge--info">In Progress</span>
                <?php endif; ?>
            </div>
            <div class="obe-card-body">
                <?php if (!$isDone): ?>
                    <form method="post" data-prevent-double-submit>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="submit">
                        <input type="hidden" name="attempt_id" value="<?= e((string) $att['id']) ?>">

                        <?php foreach ($attemptDetail['items'] as $idx => $item):
                            $qid = (int) $item['question_id'];
                        ?>
                            <div class="obe-summary-box" style="margin-top:0;">
                                <div style="display:flex;justify-content:space-between;gap:12px;margin-bottom:8px;">
                                    <strong>Q<?= e((string) ($idx + 1)) ?>. <?= e($item['question_text']) ?></strong>
                                    <span class="obe-badge" style="white-space:nowrap;">U<?= e((string) $item['unit_number']) ?> &middot; <?= e($item['co_code']) ?> &middot; <?= e($item['bloom_level']) ?></span>
                                </div>
                                <?php if ($item['question_type'] === 'mcq'): ?>
                                    <div style="display:grid;gap:6px;">
                                        <?php foreach (['A' => $item['option_a'], 'B' => $item['option_b'], 'C' => $item['option_c'], 'D' => $item['option_d']] as $optKey => $optText): ?>
                                            <label class="obe-check">
                                                <input type="radio" name="answers[<?= e((string) $qid) ?>]" value="<?= $optKey ?>">
                                                <span><strong>(<?= $optKey ?>)</strong> <?= e($optText) ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <textarea class="obe-textarea" name="answers[<?= e((string) $qid) ?>]" placeholder="Write your self-practice structured outline/solution..."></textarea>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <button class="obe-btn" type="submit">Submit &amp; Grade Practice Quiz</button>
                    </form>
                <?php else: ?>
                    <?php foreach ($attemptDetail['items'] as $idx => $item): ?>
                        <div class="obe-summary-box" style="margin-top:0;">
                            <div style="display:flex;justify-content:space-between;gap:12px;margin-bottom:8px;">
                                <strong>Q<?= e((string) ($idx + 1)) ?>. <?= e($item['question_text']) ?></strong>
                                <?php if ($item['question_type'] === 'mcq'): ?>
                                    <span class="obe-badge <?= (int) $item['is_correct'] === 1 ? 'obe-badge--ok' : 'obe-badge--err' ?>">
                                        <?= (int) $item['is_correct'] === 1 ? 'Correct' : 'Incorrect' ?>
                                    </span>
                                <?php else: ?>
                                    <span class="obe-badge obe-badge--info">Self-Check Hint</span>
                                <?php endif; ?>
                            </div>

                            <?php if ($item['question_type'] === 'mcq'): ?>
                                <div class="obe-text-xs" style="margin-bottom:6px;">
                                    Your Answer: <strong><?= e($item['selected_option'] ?? 'Unanswered') ?></strong> &middot;
                                    Correct Answer: <strong><?= e($item['correct_option'] ?? '-') ?></strong>
                                </div>
                                <?php if (!empty($item['explanation'])): ?>
                                    <div class="obe-alert obe-alert--info" style="margin:0;"><?= e($item['explanation']) ?></div>
                                <?php endif; ?>
                            <?php else: ?>
                                <div class="obe-text-xs" style="margin-bottom:6px;"><strong>Your Response:</strong> <?= e($item['descriptive_response'] ?: '(Blank)') ?></div>
                                <?php if (!empty($item['descriptive_hints'])): ?>
                                    <div class="obe-alert obe-alert--info" style="margin:0;"><strong>Study Hints:</strong> <?= e($item['descriptive_hints']) ?></div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </article>
</section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
