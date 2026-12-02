<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/student_service.php';

$user      = require_role(['student']);
$sid       = (int) $user['id'];
$pageTitle = 'Practice History & Weak Units';
$activeNav = 'history';
$breadcrumbs = [['label' => 'Student Portal', 'href' => 'student/dashboard.php'], ['label' => 'Practice History']];

$attemptId = isset($_GET['attempt_id']) && (int) $_GET['attempt_id'] > 0 ? (int) $_GET['attempt_id'] : 0;
$selectedDetail = null;
if ($attemptId > 0) {
    try {
        $selectedDetail = student_get_practice_attempt_detail($attemptId, $sid);
    } catch (RuntimeException $e) {
        render_error_page(403, 'Access Denied', $e->getMessage(), app_url('student/practice_history.php'));
    }
}

$hist = student_get_practice_history_and_weak_units($sid);

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Self-Practice History &amp; Frequently Weak Units</h1>
        <p>Track past practice attempts, MCQ accuracy trends, and syllabus units needing extra revision.</p>
    </div>
    <div class="page-actions">
        <a class="obe-btn" href="<?= e(app_url('student/practice_generator.php')) ?>">
            <?= obe_icon('layers', 16) ?>
            <span>New Practice Test</span>
        </a>
    </div>
</section>

<section class="dash-grid" style="margin-bottom:20px;">
    <article class="obe-card col-7">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Practice Attempts (<?= e((string) count($hist['attempts'])) ?>)</h2>
                <p class="obe-card-sub">Strictly scoped to your student account</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($hist['attempts'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No self-practice attempts yet</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead><tr><th>Date</th><th>Course / Unit</th><th class="is-num">MCQ Score</th><th>Status</th><th>Inspect</th></tr></thead>
                        <tbody>
                            <?php foreach ($hist['attempts'] as $a): ?>
                                <tr>
                                    <td><?= e(date('d M Y, H:i', strtotime((string) $a['started_at']))) ?></td>
                                    <td>
                                        <strong><?= e($a['course_code']) ?></strong>
                                        <div class="obe-text-xs obe-text-muted"><?= $a['unit_number'] ? 'Unit ' . e((string) $a['unit_number'] . ': ' . $a['unit_title']) : 'All Units' ?></div>
                                    </td>
                                    <td class="is-num">
                                        <?= $a['status'] === 'completed'
                                            ? e($a['mcq_correct'] . '/' . $a['mcq_count'] . ' (' . number_format((float) $a['score_pct'], 1) . '%)')
                                            : '-' ?>
                                    </td>
                                    <td><span class="obe-badge <?= $a['status'] === 'completed' ? 'obe-badge--ok' : 'obe-badge--info' ?>"><?= e(ucwords(str_replace('_', ' ', (string) $a['status']))) ?></span></td>
                                    <td>
                                        <?php if ($a['status'] === 'completed'): ?>
                                            <a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('student/practice_history.php?attempt_id=' . (int) $a['id'])) ?>">Review</a>
                                        <?php else: ?>
                                            <a class="obe-btn obe-btn--secondary obe-btn--sm" href="<?= e(app_url('student/practice_generator.php?attempt_id=' . (int) $a['id'])) ?>">Resume</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </article>

    <article class="obe-card col-5">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Frequently Weak Units</h2>
                <p class="obe-card-sub">Units with incorrect self-practice MCQ responses</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($hist['weak_units'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No weak practice units detected yet</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead><tr><th>Unit</th><th class="is-num">Wrong / Total</th><th class="is-num">Accuracy</th></tr></thead>
                        <tbody>
                            <?php foreach ($hist['weak_units'] as $wu):
                                $acc = (int) $wu['mcq_answered'] > 0 ? round(((int) $wu['mcq_right'] / (int) $wu['mcq_answered']) * 100.0, 1) : 0.0;
                            ?>
                                <tr>
                                    <td><strong><?= e($wu['course_code']) ?> U<?= e((string) $wu['unit_number']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($wu['unit_title']) ?></div></td>
                                    <td class="is-num"><?= e($wu['mcq_wrong'] . ' / ' . $wu['mcq_answered']) ?></td>
                                    <td class="is-num"><span class="obe-badge <?= $acc < 50 ? 'obe-badge--err' : 'obe-badge--warn' ?>"><?= e(number_format($acc, 1)) ?>%</span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </article>
</section>

<?php if ($selectedDetail):
    $sa = $selectedDetail['attempt'];
?>
    <section class="obe-card">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Attempt #<?= e((string) $sa['id']) ?> Review &mdash; <?= e($sa['course_code']) ?></h2>
                <p class="obe-card-sub">Completed <?= e($sa['completed_at'] ? date('d M Y, H:i', strtotime((string) $sa['completed_at'])) : '-') ?></p>
            </div>
            <span class="obe-badge obe-badge--info"><?= e((string) $sa['mcq_correct'] . '/' . (string) $sa['mcq_count']) ?> Correct</span>
        </div>
        <div class="obe-card-body">
            <?php foreach ($selectedDetail['items'] as $idx => $item): ?>
                <div class="obe-summary-box" style="margin-top:0;">
                    <div style="display:flex;justify-content:space-between;gap:12px;margin-bottom:6px;">
                        <strong>Q<?= e((string) ($idx + 1)) ?>. <?= e($item['question_text']) ?></strong>
                        <?php if ($item['question_type'] === 'mcq'): ?>
                            <span class="obe-badge <?= (int) $item['is_correct'] === 1 ? 'obe-badge--ok' : 'obe-badge--err' ?>">
                                <?= (int) $item['is_correct'] === 1 ? 'Correct' : 'Incorrect' ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <?php if ($item['question_type'] === 'mcq'): ?>
                        <div class="obe-text-xs">Selected: <strong><?= e($item['selected_option'] ?? 'None') ?></strong> &middot; Correct: <strong><?= e($item['correct_option'] ?? '-') ?></strong></div>
                        <?php if (!empty($item['explanation'])): ?>
                            <div class="obe-text-xs obe-text-muted" style="margin-top:4px;"><?= e($item['explanation']) ?></div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="obe-text-xs"><strong>Your Outline:</strong> <?= e($item['descriptive_response'] ?: '(Blank)') ?></div>
                        <?php if (!empty($item['descriptive_hints'])): ?>
                            <div class="obe-text-xs obe-text-muted" style="margin-top:4px;"><strong>Study Hints:</strong> <?= e($item['descriptive_hints']) ?></div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
