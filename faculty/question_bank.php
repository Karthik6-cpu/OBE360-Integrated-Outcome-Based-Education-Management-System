<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/faculty_service.php';

$user          = require_role(['faculty']);
$fid           = (int) $user['id'];
$pageTitle     = 'Dual-Pool Question Bank';
$activeNav     = 'qbank';
$loadFacultyJs = true;
$breadcrumbs   = [['label' => 'Faculty Portal', 'href' => 'faculty/dashboard.php'], ['label' => 'Question Bank']];

$error = null;
$courses = faculty_list_assigned_courses($fid);

$selectedCourseId = isset($_GET['course_id']) && (int) $_GET['course_id'] > 0
    ? (int) $_GET['course_id']
    : (!empty($courses) ? (int) $courses[0]['id'] : 0);

if ($selectedCourseId > 0) {
    require_course_access($selectedCourseId, false, false);
}

$editQ = null;
if (isset($_GET['edit']) && (int) $_GET['edit'] > 0) {
    $editQ = faculty_get_question((int) $_GET['edit'], $fid);
    if (!$editQ) {
        render_error_page(403, 'Access Denied', 'Question not found or not assigned to your courses.', app_url('faculty/question_bank.php'));
    }
    $selectedCourseId = (int) $editQ['course_id'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);
    $action = (string) ($_POST['action'] ?? '');
    $cid = (int) ($_POST['course_id'] ?? $selectedCourseId);
    require_course_access($cid, false, true);
    $selectedCourseId = $cid;

    try {
        if ($action === 'create_question') {
            faculty_create_question($_POST, $fid);
            set_flash('info', 'Question added to ' . strtoupper((string) ($_POST['pool_type'] ?? 'practice')) . ' pool.');
            redirect('faculty/question_bank.php?course_id=' . $cid);
        } elseif ($action === 'update_question') {
            $qid = (int) ($_POST['question_id'] ?? 0);
            faculty_update_question($qid, $_POST, $fid);
            set_flash('info', 'Question updated.');
            redirect('faculty/question_bank.php?course_id=' . $cid);
        } elseif ($action === 'import_csv') {
            if (empty($_FILES['csv_file']['tmp_name']) || (int) ($_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException('Please choose a valid CSV file to upload.');
            }
            $res = faculty_import_questions_csv($cid, (string) $_FILES['csv_file']['tmp_name'], $fid);
            set_flash('info', "Imported {$res['inserted']} question(s) into the repository cleanly.");
            redirect('faculty/question_bank.php?course_id=' . $cid);
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$courseDetails = $selectedCourseId > 0 ? hod_get_course_details($selectedCourseId) : ['units' => [], 'cos' => []];
$filters = [
    'course_id'     => $_GET['course_id'] ?? ($selectedCourseId ?: ''),
    'pool_type'     => (string) ($_GET['pool_type'] ?? ''),
    'question_type' => (string) ($_GET['question_type'] ?? ''),
    'bloom_level'   => (string) ($_GET['bloom_level'] ?? ''),
    'difficulty'    => (string) ($_GET['difficulty'] ?? ''),
    'q'             => (string) ($_GET['q'] ?? ''),
];
$questions = faculty_list_questions($fid, $filters);
$examCount = count(array_filter($questions, fn($q) => $q['pool_type'] === 'exam' && (int) $q['is_active'] === 1));
$pracCount = count(array_filter($questions, fn($q) => $q['pool_type'] === 'practice' && (int) $q['is_active'] === 1));

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Dual-Pool Question Bank</h1>
        <p>Strict pool separation: <code>exam</code> items feed balanced papers only; <code>practice</code> items serve student self-assessment.</p>
    </div>
    <div class="page-actions">
        <span class="obe-badge obe-badge--info">Exam Pool: <?= e((string) $examCount) ?></span>
        <span class="obe-badge obe-badge--ok">Practice Pool: <?= e((string) $pracCount) ?></span>
    </div>
</section>

<?php if ($error): ?>
    <div class="obe-alert obe-alert--err"><?= e($error) ?></div>
<?php endif; ?>

<?php if (empty($courses)): ?>
    <section class="obe-card"><div class="obe-empty"><div class="obe-empty-title">No assigned courses found</div></div></section>
<?php else: ?>
<section class="dash-grid">
    <!-- Left Column: Question Editor & CSV Batch Upload -->
    <div class="col-4" style="display:flex;flex-direction:column;gap:20px;">
        <article class="obe-card">
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title"><?= $editQ ? 'Edit Question #' . e((string) $editQ['id']) : 'Add Question' ?></h2>
                    <p class="obe-card-sub">Duplicate question text blocked per course via SHA-256 hash</p>
                </div>
                <?php if ($editQ): ?>
                    <a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('faculty/question_bank.php?course_id=' . $selectedCourseId)) ?>">Cancel</a>
                <?php endif; ?>
            </div>
            <div class="obe-card-body">
                <form method="post" data-prevent-double-submit>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $editQ ? 'update_question' : 'create_question' ?>">
                    <?php if ($editQ): ?>
                        <input type="hidden" name="question_id" value="<?= e((string) $editQ['id']) ?>">
                    <?php endif; ?>

                    <div class="obe-field">
                        <label class="obe-label" for="qb_course">Course</label>
                        <select class="obe-select" id="qb_course" name="course_id" <?= $editQ ? 'disabled' : '' ?>>
                            <?php foreach ($courses as $c): ?>
                                <option value="<?= e((string) $c['id']) ?>" <?= (int) $c['id'] === $selectedCourseId ? 'selected' : '' ?>>
                                    <?= e($c['course_code'] . ' — ' . $c['course_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($editQ): ?>
                            <input type="hidden" name="course_id" value="<?= e((string) $editQ['course_id']) ?>">
                        <?php endif; ?>
                    </div>

                    <div class="obe-grid-2">
                        <div class="obe-field">
                            <label class="obe-label" for="qb_pool">Pool Type</label>
                            <select class="obe-select" id="qb_pool" name="pool_type">
                                <option value="exam" <?= ($editQ['pool_type'] ?? 'exam') === 'exam' ? 'selected' : '' ?>>Exam Pool</option>
                                <option value="practice" <?= ($editQ['pool_type'] ?? '') === 'practice' ? 'selected' : '' ?>>Practice Pool</option>
                            </select>
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="qb_type">Question Type</label>
                            <select class="obe-select" id="qb_type" name="question_type" data-question-type-toggle>
                                <option value="mcq" <?= ($editQ['question_type'] ?? 'mcq') === 'mcq' ? 'selected' : '' ?>>MCQ</option>
                                <option value="descriptive" <?= ($editQ['question_type'] ?? '') === 'descriptive' ? 'selected' : '' ?>>Descriptive</option>
                            </select>
                        </div>
                    </div>

                    <div class="obe-grid-2">
                        <div class="obe-field">
                            <label class="obe-label" for="qb_unit">Syllabus Unit</label>
                            <select class="obe-select" id="qb_unit" name="unit_id" required>
                                <?php foreach ($courseDetails['units'] as $u): ?>
                                    <option value="<?= e((string) $u['id']) ?>" <?= ((int) ($editQ['unit_id'] ?? 0) === (int) $u['id']) ? 'selected' : '' ?>>
                                        Unit <?= e((string) $u['unit_number'] . ': ' . $u['unit_title']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="qb_co">Primary CO</label>
                            <select class="obe-select" id="qb_co" name="primary_co_id" required>
                                <?php foreach ($courseDetails['cos'] as $co): ?>
                                    <option value="<?= e((string) $co['id']) ?>" <?= ((int) ($editQ['primary_co_id'] ?? 0) === (int) $co['id']) ? 'selected' : '' ?>>
                                        <?= e($co['co_code'] . ' (' . $co['bloom_level'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="obe-grid-2">
                        <div class="obe-field">
                            <label class="obe-label" for="qb_bloom">Bloom&apos;s Level</label>
                            <select class="obe-select" id="qb_bloom" name="bloom_level">
                                <?php foreach (['L1','L2','L3','L4','L5','L6'] as $bl): ?>
                                    <option value="<?= $bl ?>" <?= ($editQ['bloom_level'] ?? 'L3') === $bl ? 'selected' : '' ?>><?= $bl ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="qb_diff">Difficulty &amp; Marks</label>
                            <div style="display:flex;gap:6px;">
                                <select class="obe-select" id="qb_diff" name="difficulty">
                                    <?php foreach (['easy','medium','hard'] as $df): ?>
                                        <option value="<?= $df ?>" <?= ($editQ['difficulty'] ?? 'medium') === $df ? 'selected' : '' ?>><?= ucfirst($df) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input class="obe-input" name="marks" type="number" step="0.5" min="0.5" max="100" required style="width:76px;" value="<?= e((string) ($editQ['marks'] ?? '2')) ?>">
                            </div>
                        </div>
                    </div>

                    <div class="obe-field">
                        <label class="obe-label" for="qb_text">Question Stem</label>
                        <textarea class="obe-textarea" id="qb_text" name="question_text" required minlength="10"><?= e($editQ['question_text'] ?? '') ?></textarea>
                    </div>

                    <div data-mcq-fields style="<?= ($editQ['question_type'] ?? 'mcq') === 'descriptive' ? 'display:none;' : '' ?>">
                        <div class="obe-grid-2">
                            <div class="obe-field"><label class="obe-label" for="opt_a">Option A</label><input class="obe-input" id="opt_a" name="option_a" value="<?= e($editQ['option_a'] ?? '') ?>"></div>
                            <div class="obe-field"><label class="obe-label" for="opt_b">Option B</label><input class="obe-input" id="opt_b" name="option_b" value="<?= e($editQ['option_b'] ?? '') ?>"></div>
                            <div class="obe-field"><label class="obe-label" for="opt_c">Option C</label><input class="obe-input" id="opt_c" name="option_c" value="<?= e($editQ['option_c'] ?? '') ?>"></div>
                            <div class="obe-field"><label class="obe-label" for="opt_d">Option D</label><input class="obe-input" id="opt_d" name="option_d" value="<?= e($editQ['option_d'] ?? '') ?>"></div>
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="correct_option">Correct Option</label>
                            <select class="obe-select" id="correct_option" name="correct_option">
                                <?php foreach (['A','B','C','D'] as $op): ?>
                                    <option value="<?= $op ?>" <?= ($editQ['correct_option'] ?? 'A') === $op ? 'selected' : '' ?>><?= $op ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="explanation">Practice Explanation (MCQ)</label>
                            <input class="obe-input" id="explanation" name="explanation" value="<?= e($editQ['explanation'] ?? '') ?>" placeholder="Shown after practice MCQ submission">
                        </div>
                    </div>

                    <div data-desc-fields style="<?= ($editQ['question_type'] ?? 'mcq') === 'descriptive' ? '' : 'display:none;' ?>">
                        <div class="obe-field">
                            <label class="obe-label" for="descriptive_hints">Step-by-Step Hints (Practice)</label>
                            <input class="obe-input" id="descriptive_hints" name="descriptive_hints" value="<?= e($editQ['descriptive_hints'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="obe-field">
                        <label class="obe-label" for="answer_key">Faculty Answer Key (Never shown to students)</label>
                        <input class="obe-input" id="answer_key" name="answer_key" value="<?= e($editQ['answer_key'] ?? '') ?>">
                    </div>

                    <div class="obe-field">
                        <label class="obe-check">
                            <input type="checkbox" name="is_active" value="1" <?= ((int) ($editQ['is_active'] ?? 1) === 1) ? 'checked' : '' ?>>
                            <span>Active question</span>
                        </label>
                    </div>

                    <button class="obe-btn obe-btn--full" type="submit"><?= $editQ ? 'Update Question' : 'Add Question' ?></button>
                </form>
            </div>
        </article>

        <article class="obe-card">
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title">CSV Batch Import</h2>
                    <p class="obe-card-sub">Transactional <code>fgetcsv()</code> loader with full validation</p>
                </div>
            </div>
            <div class="obe-card-body">
                <form method="post" enctype="multipart/form-data" data-prevent-double-submit>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="import_csv">
                    <input type="hidden" name="course_id" value="<?= e((string) $selectedCourseId) ?>">
                    <div class="obe-field">
                        <label class="obe-label" for="qb_csv">Select Questions CSV File</label>
                        <input class="obe-input" id="qb_csv" name="csv_file" type="file" accept=".csv,text/csv" required>
                        <p class="obe-help">Required headers: <code>unit_number,co_code,question_type,pool_type,bloom_level,difficulty,marks,question_text</code></p>
                    </div>
                    <button class="obe-btn obe-btn--secondary obe-btn--full" type="submit">Import Questions CSV</button>
                </form>
            </div>
        </article>
    </div>

    <!-- Right Column: Search/Filter & Repository Table -->
    <article class="obe-card col-8">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Question Repository (<?= e((string) count($questions)) ?>)</h2>
                <p class="obe-card-sub">Filter by course, pool, type, Bloom&apos;s level, difficulty, or keyword</p>
            </div>
        </div>

        <form method="get" class="obe-filter-bar">
            <div class="obe-filter-item">
                <label for="f_course">Course</label>
                <select id="f_course" name="course_id" class="obe-select">
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= e((string) $c['id']) ?>" <?= (int) $c['id'] === $selectedCourseId ? 'selected' : '' ?>><?= e($c['course_code']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="obe-filter-item">
                <label for="f_pool">Pool</label>
                <select id="f_pool" name="pool_type" class="obe-select">
                    <option value="">All Pools</option>
                    <option value="exam" <?= $filters['pool_type'] === 'exam' ? 'selected' : '' ?>>Exam</option>
                    <option value="practice" <?= $filters['pool_type'] === 'practice' ? 'selected' : '' ?>>Practice</option>
                </select>
            </div>
            <div class="obe-filter-item">
                <label for="f_type">Type</label>
                <select id="f_type" name="question_type" class="obe-select">
                    <option value="">All Types</option>
                    <option value="mcq" <?= $filters['question_type'] === 'mcq' ? 'selected' : '' ?>>MCQ</option>
                    <option value="descriptive" <?= $filters['question_type'] === 'descriptive' ? 'selected' : '' ?>>Descriptive</option>
                </select>
            </div>
            <div class="obe-filter-item">
                <label for="f_bloom">Bloom</label>
                <select id="f_bloom" name="bloom_level" class="obe-select">
                    <option value="">All</option>
                    <?php foreach (['L1','L2','L3','L4','L5','L6'] as $bl): ?>
                        <option value="<?= $bl ?>" <?= $filters['bloom_level'] === $bl ? 'selected' : '' ?>><?= $bl ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="obe-filter-item" style="flex:1;min-width:150px;">
                <label for="f_q">Search</label>
                <input id="f_q" name="q" class="obe-input" type="search" value="<?= e($filters['q']) ?>" placeholder="Keyword or CO...">
            </div>
            <button class="obe-btn obe-btn--secondary" type="submit">Filter</button>
        </form>

        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($questions)): ?>
                <div class="obe-empty"><div class="obe-empty-title">No questions match the selected criteria</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead>
                            <tr>
                                <th>Pool / Type</th>
                                <th>Question</th>
                                <th>Unit / CO</th>
                                <th>Bloom / Diff</th>
                                <th class="is-num">Marks</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($questions as $q): ?>
                                <tr>
                                    <td>
                                        <span class="obe-badge <?= $q['pool_type'] === 'exam' ? 'obe-badge--info' : 'obe-badge--ok' ?>">
                                            <?= e(ucfirst((string) $q['pool_type'])) ?>
                                        </span>
                                        <div class="obe-text-xs obe-text-muted" style="margin-top:3px;"><?= e(strtoupper((string) $q['question_type'])) ?></div>
                                    </td>
                                    <td>
                                        <div><?= e(mb_strimwidth((string) $q['question_text'], 0, 105, '...')) ?></div>
                                        <?php if ($q['question_type'] === 'mcq'): ?>
                                            <div class="obe-text-xs obe-text-muted">Key: <?= e((string) $q['correct_option']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>U<?= e((string) $q['unit_number']) ?> &middot; <strong><?= e($q['co_code']) ?></strong></td>
                                    <td><span class="obe-badge"><?= e($q['bloom_level']) ?></span> <span class="obe-text-xs"><?= e(ucfirst((string) $q['difficulty'])) ?></span></td>
                                    <td class="is-num"><?= e(number_format((float) $q['marks'], 1)) ?></td>
                                    <td><span class="obe-badge <?= (int) $q['is_active'] === 1 ? 'obe-badge--ok' : 'obe-badge--muted' ?>"><?= (int) $q['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                                    <td>
                                        <div class="obe-toolbar">
                                            <a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('faculty/question_bank.php?edit=' . (int) $q['id'])) ?>">Edit</a>
                                            <button type="button"
                                                    class="obe-btn obe-btn--secondary obe-btn--sm"
                                                    data-toggle-question-id="<?= e((string) $q['id']) ?>"
                                                    data-api-url="<?= e(app_url('api/questions.php')) ?>">
                                                <?= (int) $q['is_active'] === 1 ? 'Disable' : 'Enable' ?>
                                            </button>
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
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
