<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/paper_generator.php';
require_once __DIR__ . '/../includes/dashboard_data.php';

$user         = require_role(['exam_cell']);
$pageTitle    = 'Blueprint & Balanced Paper Generator';
$activeNav    = 'generate';
$loadExamJs   = true;
$breadcrumbs  = [['label' => 'Examination Cell', 'href' => 'exam_cell/dashboard.php'], ['label' => 'Paper Generator']];

$error = null;
$courses = db()->query('SELECT id, course_code, course_name, semester FROM courses WHERE is_active = 1 AND deleted_at IS NULL ORDER BY course_code ASC')->fetchAll();
$papers  = hod_list_exam_papers();

$selectedCourseId = isset($_GET['course_id']) && (int) $_GET['course_id'] > 0
    ? (int) $_GET['course_id']
    : (!empty($courses) ? (int) $courses[0]['id'] : 0);
$selectedPaperId  = isset($_GET['paper_id']) && (int) $_GET['paper_id'] > 0
    ? (int) $_GET['paper_id']
    : (!empty($papers) ? (int) $papers[0]['id'] : 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'generate_paper') {
            $selectedCourseId = (int) ($_POST['course_id'] ?? $selectedCourseId);
            $newPaperId = exam_create_generated_paper($_POST, (int) $user['id']);
            set_flash('info', 'Balanced draft examination paper generated from Exam Pool (v1).');
            redirect('exam_cell/generate_paper.php?course_id=' . $selectedCourseId . '&paper_id=' . $newPaperId);
        } elseif ($action === 'swap_question') {
            $pid  = (int) ($_POST['paper_id'] ?? 0);
            $sid  = (int) ($_POST['slot_id'] ?? 0);
            $newQ = (int) ($_POST['new_question_id'] ?? 0);
            $res  = exam_swap_paper_question($pid, $sid, $newQ, (int) $user['id']);
            set_flash('info', "Swapped {$res['question_number']} cleanly with Exam Pool question #{$res['new_question_id']}.");
            redirect('exam_cell/generate_paper.php?paper_id=' . $pid);
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
        if (!empty($_POST['paper_id'])) {
            $selectedPaperId = (int) $_POST['paper_id'];
        }
    }
}

$poolReadiness = $selectedCourseId > 0 ? exam_get_pool_readiness($selectedCourseId) : null;
$paperBundle   = null;
if ($selectedPaperId > 0) {
    try {
        $paperBundle = exam_get_full_paper_bundle($selectedPaperId);
    } catch (Throwable $e) {
        $paperBundle = null;
    }
}

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Blueprint Configuration &amp; Balanced Paper Generator</h1>
        <p>Generates duplicate-free balanced question papers strictly from <code>pool_type = 'exam'</code> with shortfall detection.</p>
    </div>
    <div class="page-actions">
        <?php if (!empty($papers)): ?>
            <form method="get" style="display:flex;gap:8px;align-items:center;">
                <input type="hidden" name="course_id" value="<?= e((string) $selectedCourseId) ?>">
                <label class="obe-label" for="inspectPaperSelect" style="margin:0;">Inspect Paper:</label>
                <select id="inspectPaperSelect" name="paper_id" class="obe-select" style="width:auto;min-width:250px;" onchange="this.form.submit()">
                    <?php foreach ($papers as $p): ?>
                        <option value="<?= e((string) $p['id']) ?>" <?= (int) $p['id'] === $selectedPaperId ? 'selected' : '' ?>>
                            <?= e($p['paper_code'] . ' (' . ucfirst((string) $p['status']) . ')') ?>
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

<section class="dash-grid">
    <!-- Left Column: Pool Readiness & Blueprint Solver Form -->
    <div class="col-5" style="display:flex;flex-direction:column;gap:20px;">
        <article class="obe-card">
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title">Exam Pool Inventory</h2>
                    <p class="obe-card-sub">Live count of active questions in <code>pool_type = 'exam'</code></p>
                </div>
                <form method="get">
                    <input type="hidden" name="paper_id" value="<?= e((string) $selectedPaperId) ?>">
                    <select name="course_id" class="obe-select" style="width:auto;" onchange="this.form.submit()" aria-label="Select course for pool check">
                        <?php foreach ($courses as $c): ?>
                            <option value="<?= e((string) $c['id']) ?>" <?= (int) $c['id'] === $selectedCourseId ? 'selected' : '' ?>><?= e($c['course_code']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
            <div class="obe-card-body">
                <?php if (!$poolReadiness): ?>
                    <div class="obe-empty"><div class="obe-empty-title">No active courses found</div></div>
                <?php else: ?>
                    <div class="obe-grid-2" style="margin-bottom:12px;">
                        <div class="obe-summary-box" style="margin:0;">
                            <div class="obe-text-xs obe-text-muted">Part A Eligible (MCQ)</div>
                            <strong style="font-size:18px;"><?= e((string) $poolReadiness['mcq_count']) ?> items</strong>
                            <div class="obe-text-xs"><?= e((string) $poolReadiness['mcq_total_marks']) ?> total marks</div>
                        </div>
                        <div class="obe-summary-box" style="margin:0;">
                            <div class="obe-text-xs obe-text-muted">Part B Eligible (Descriptive)</div>
                            <strong style="font-size:18px;"><?= e((string) $poolReadiness['desc_count']) ?> items</strong>
                            <div class="obe-text-xs"><?= e((string) $poolReadiness['desc_total_marks']) ?> total marks</div>
                        </div>
                    </div>
                    <div class="obe-text-xs obe-text-muted">
                        <strong>Units:</strong>
                        <?php foreach ($poolReadiness['by_unit'] as $u => $cnt): ?>
                            U<?= e((string) $u) ?> (<?= e((string) $cnt) ?>)&nbsp;
                        <?php endforeach; ?>
                        <br>
                        <strong>Bloom:</strong>
                        <?php foreach ($poolReadiness['by_bloom'] as $b => $cnt): ?>
                            <?= e($b) ?> (<?= e((string) $cnt) ?>)&nbsp;
                        <?php endforeach; ?>
                        &middot; <strong>Diff:</strong> E:<?= e((string) $poolReadiness['by_difficulty']['easy']) ?> / M:<?= e((string) $poolReadiness['by_difficulty']['medium']) ?> / H:<?= e((string) $poolReadiness['by_difficulty']['hard']) ?>
                    </div>
                <?php endif; ?>
            </div>
        </article>

        <article class="obe-card">
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title">Blueprint Configuration &amp; Solver</h2>
                    <p class="obe-card-sub">Generates Draft v1 matching exact section counts &amp; marks</p>
                </div>
            </div>
            <div class="obe-card-body">
                <form method="post" data-prevent-double-submit>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="generate_paper">

                    <div class="obe-field">
                        <label class="obe-label" for="bp_course">Course</label>
                        <select class="obe-select" id="bp_course" name="course_id" required>
                            <?php foreach ($courses as $c): ?>
                                <option value="<?= e((string) $c['id']) ?>" <?= (int) $c['id'] === $selectedCourseId ? 'selected' : '' ?>>
                                    <?= e($c['course_code'] . ' — ' . $c['course_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="obe-field">
                        <label class="obe-label" for="bp_title">Examination Title</label>
                        <input class="obe-input" id="bp_title" name="title" required placeholder="e.g. CS301 CIA-2 Model Examination" value="<?= e($_POST['title'] ?? '') ?>">
                    </div>

                    <div class="obe-grid-2">
                        <div class="obe-field">
                            <label class="obe-label" for="bp_date">Exam Date</label>
                            <input class="obe-input" id="bp_date" name="exam_date" type="date" required value="<?= e($_POST['exam_date'] ?? date('Y-m-d', strtotime('+7 days'))) ?>">
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="bp_dur">Duration (min)</label>
                            <input class="obe-input" id="bp_dur" name="duration_minutes" type="number" min="15" max="480" required value="<?= e($_POST['duration_minutes'] ?? '90') ?>">
                        </div>
                    </div>

                    <div class="obe-grid-2">
                        <div class="obe-field">
                            <label class="obe-label" for="bp_pa_cnt">Part A MCQs (Count / Marks)</label>
                            <div style="display:flex;gap:6px;">
                                <input class="obe-input" id="bp_pa_cnt" name="part_a_count" type="number" min="0" max="50" required value="<?= e($_POST['part_a_count'] ?? '5') ?>" title="Part A Count">
                                <input class="obe-input" name="part_a_marks" type="number" step="0.5" min="0" max="200" value="<?= e($_POST['part_a_marks'] ?? '10') ?>" placeholder="Marks">
                            </div>
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="bp_pb_cnt">Part B Desc (Count / Marks)</label>
                            <div style="display:flex;gap:6px;">
                                <input class="obe-input" id="bp_pb_cnt" name="part_b_count" type="number" min="0" max="20" required value="<?= e($_POST['part_b_count'] ?? '2') ?>" title="Part B Count">
                                <input class="obe-input" name="part_b_marks" type="number" step="0.5" min="0" max="200" value="<?= e($_POST['part_b_marks'] ?? '16') ?>" placeholder="Marks">
                            </div>
                        </div>
                    </div>

                    <div class="obe-field">
                        <label class="obe-label" for="bp_total">Total Marks</label>
                        <input class="obe-input" id="bp_total" name="total_marks" type="number" step="0.5" min="1" max="500" required value="<?= e($_POST['total_marks'] ?? '26') ?>">
                    </div>

                    <div class="obe-field">
                        <label class="obe-label">Optional Unit Marks Targets (U1&ndash;U5)</label>
                        <div style="display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:6px;">
                            <?php for ($u = 1; $u <= 5; $u++): ?>
                                <input class="obe-input" name="unit_targets[<?= $u ?>]" type="number" min="0" step="1" placeholder="U<?= $u ?>" value="<?= e($_POST['unit_targets'][$u] ?? '') ?>">
                            <?php endfor; ?>
                        </div>
                    </div>

                    <div class="obe-field">
                        <label class="obe-label">Optional Bloom&apos;s Marks Targets (L1&ndash;L6)</label>
                        <div style="display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:6px;">
                            <?php foreach (['L1','L2','L3','L4','L5','L6'] as $bl): ?>
                                <input class="obe-input" name="bloom_targets[<?= $bl ?>]" type="number" min="0" step="1" placeholder="<?= $bl ?>" value="<?= e($_POST['bloom_targets'][$bl] ?? '') ?>">
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="obe-field">
                        <label class="obe-label" for="bp_instr">Candidate Instructions</label>
                        <textarea class="obe-textarea" id="bp_instr" name="instructions" style="min-height:60px;"><?= e($_POST['instructions'] ?? 'Answer all Part A MCQs and all Part B descriptive questions.') ?></textarea>
                    </div>

                    <button class="obe-btn obe-btn--full" type="submit">Run Balanced Solver &amp; Generate Draft</button>
                </form>
            </div>
        </article>
    </div>

    <!-- Right Column: Selected Paper & Interactive AJAX Question Swapping -->
    <article class="obe-card col-7">
        <?php if (!$paperBundle): ?>
            <div class="obe-empty"><div class="obe-empty-title">Generate or select an examination paper to inspect slots</div></div>
        <?php else:
            $ep = $paperBundle['paper'];
            $isEditable = in_array((string) $ep['status'], ['draft', 'rejected'], true);
        ?>
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title"><?= e($ep['paper_code']) ?> &middot; v<?= e((string) $ep['version_number']) ?></h2>
                    <p class="obe-card-sub"><?= e($ep['course_code'] . ' — ' . $ep['title']) ?> &middot; <?= e((string) $ep['total_marks']) ?> marks</p>
                </div>
                <div class="obe-toolbar">
                    <span class="obe-badge <?= e(paper_status_badge_class((string) $ep['status'])) ?>"><?= e(ucfirst((string) $ep['status'])) ?></span>
                    <a class="obe-btn obe-btn--secondary obe-btn--sm" href="<?= e(app_url('exam_cell/approval_status.php?paper_id=' . (int) $ep['id'])) ?>">Workflow</a>
                    <a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('exam_cell/view_paper.php?paper_id=' . (int) $ep['id'])) ?>">Print View</a>
                </div>
            </div>
            <div class="obe-card-body">
                <?php if (!$isEditable): ?>
                    <div class="obe-alert obe-alert--info" style="margin-bottom:14px;">
                        This paper is <strong><?= e(strtoupper((string) $ep['status'])) ?></strong> and immutable. Question swapping is disabled; to revise an approved paper, branch v<?= e((string) ((int) $ep['version_number'] + 1)) ?> in Workflow.
                    </div>
                <?php endif; ?>

                <div class="obe-summary-box" style="margin-top:0;">
                    <div><strong>Units:</strong> <?= e(implode(', ', array_map(fn($k, $v) => "$k ({$v}m)", array_keys($paperBundle['unit_dist']), $paperBundle['unit_dist']))) ?></div>
                    <div><strong>COs:</strong> <?= e(implode(', ', array_map(fn($k, $v) => "$k ({$v}m)", array_keys($paperBundle['co_dist']), $paperBundle['co_dist']))) ?> &middot; <strong>Bloom:</strong> <?= e(implode(', ', array_map(fn($k, $v) => "$k ({$v}m)", array_keys($paperBundle['bloom_dist']), $paperBundle['bloom_dist']))) ?></div>
                </div>

                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead>
                            <tr>
                                <th>Slot</th>
                                <th>Question Text</th>
                                <th>Unit / CO / Bloom</th>
                                <th class="is-num">Marks</th>
                                <th>AJAX Swap</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($paperBundle['questions'] as $q):
                                $slotId = (int) $q['slot_id'];
                                $candidates = $isEditable ? exam_list_swap_candidates((int) $ep['id'], $slotId) : [];
                            ?>
                                <tr>
                                    <td><strong><?= e($q['question_number']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($q['section_name']) ?></div></td>
                                    <td><?= e($q['question_text']) ?></td>
                                    <td>U<?= e((string) $q['unit_number']) ?> &middot; <strong><?= e($q['co_code']) ?></strong> <span class="obe-badge"><?= e($q['bloom_level']) ?></span></td>
                                    <td class="is-num"><?= e(number_format((float) $q['allocated_marks'], 1)) ?></td>
                                    <td>
                                        <?php if (!$isEditable): ?>
                                            <span class="obe-badge obe-badge--muted">Locked</span>
                                        <?php elseif (empty($candidates)): ?>
                                            <span class="obe-text-xs obe-text-muted">No alt in pool</span>
                                        <?php else: ?>
                                            <div style="display:flex;gap:4px;align-items:center;" data-swap-row>
                                                <select class="obe-select" data-swap-select style="min-width:160px;font-size:12px;">
                                                    <?php foreach ($candidates as $cand): ?>
                                                        <option value="<?= e((string) $cand['id']) ?>">
                                                            #<?= e((string) $cand['id']) ?> (U<?= e((string) $cand['unit_number']) ?> <?= e($cand['co_code']) ?> <?= e($cand['bloom_level']) ?>) — <?= e(mb_strimwidth((string) $cand['question_text'], 0, 32, '...')) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button type="button"
                                                        class="obe-btn obe-btn--secondary obe-btn--sm"
                                                        data-swap-btn
                                                        data-api-url="<?= e(app_url('api/swap_question.php')) ?>"
                                                        data-paper-id="<?= e((string) $ep['id']) ?>"
                                                        data-slot-id="<?= e((string) $slotId) ?>">
                                                    Swap
                                                </button>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </article>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
