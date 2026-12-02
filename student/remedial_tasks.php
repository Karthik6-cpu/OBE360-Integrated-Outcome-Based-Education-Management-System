<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/student_service.php';

$user      = require_role(['student']);
$sid       = (int) $user['id'];
$pageTitle = 'Personalized Remedial Learning';
$activeNav = 'remedial';
$breadcrumbs = [['label' => 'Student Portal', 'href' => 'student/dashboard.php'], ['label' => 'Remedial Learning']];

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);
    $remId  = (int) ($_POST['remedial_id'] ?? 0);
    $status = (string) ($_POST['status'] ?? '');
    $notes  = (string) ($_POST['student_notes'] ?? '');

    try {
        student_update_remedial_progress($remId, $sid, $status, $notes);
        set_flash('info', 'Remedial task progress updated cleanly.');
        redirect('student/remedial_tasks.php');
    } catch (RuntimeException $e) {
        render_error_page(403, 'Access Denied', $e->getMessage(), app_url('student/remedial_tasks.php'));
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$remedials = student_list_remedials($sid);

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Personalized Remedial Learning Plan</h1>
        <p>Targeted learning tasks, curated resources, and submission tracking for your underperforming Course Outcomes.</p>
    </div>
    <div class="page-actions">
        <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('student/practice_generator.php')) ?>">
            <?= obe_icon('layers', 16) ?>
            <span>Practice Weak Areas</span>
        </a>
    </div>
</section>

<?php if ($error): ?>
    <div class="obe-alert obe-alert--err"><?= e($error) ?></div>
<?php endif; ?>

<?php if (empty($remedials)): ?>
    <section class="obe-card">
        <div class="obe-empty">
            <div class="obe-empty-icon"><?= obe_icon('check-circle', 22) ?></div>
            <div class="obe-empty-title">No remedial activities assigned</div>
            <div class="obe-text-xs">All evaluated Course Outcomes currently meet target levels.</div>
        </div>
    </section>
<?php else: ?>
    <section class="dash-grid">
        <?php foreach ($remedials as $r):
            $st = (string) $r['status'];
            $isFinal = ($st === 'completed');
        ?>
            <article class="obe-card col-6">
                <div class="obe-card-header">
                    <div>
                        <h2 class="obe-card-title"><?= e($r['title']) ?></h2>
                        <p class="obe-card-sub"><?= e($r['course_code'] . ' — ' . $r['co_code']) ?> &middot; Assigned by <?= e($r['assigned_by_name']) ?></p>
                    </div>
                    <span class="obe-badge <?= $st === 'completed' ? 'obe-badge--ok' : ($st === 'overdue' ? 'obe-badge--err' : ($st === 'submitted' ? 'obe-badge--info' : 'obe-badge--warn')) ?>">
                        <?= e(ucwords(str_replace('_', ' ', $st))) ?>
                    </span>
                </div>
                <div class="obe-card-body">
                    <p style="margin:0 0 12px;font-size:13.5px;"><?= e($r['description']) ?></p>

                    <div class="obe-summary-box" style="margin:0 0 14px;">
                        <div><strong>CO Focus:</strong> <?= e($r['co_code'] . ' — ' . $r['co_description']) ?></div>
                        <div>
                            <strong>Baseline CO %:</strong> <?= $r['baseline_co_pct'] !== null ? e(number_format((float) $r['baseline_co_pct'], 1) . '%') : 'N/A' ?>
                            <?php if ($r['post_remedial_co_pct'] !== null): ?>
                                &rarr; <strong>Post-Remedial:</strong> <?= e(number_format((float) $r['post_remedial_co_pct'], 1) . '%') ?>
                            <?php endif; ?>
                            &middot; <strong>Deadline:</strong> <?= e(date('d M Y', strtotime((string) $r['deadline']))) ?>
                        </div>
                        <?php if (!empty($r['resource_title']) || !empty($r['resource_url'])): ?>
                            <div style="margin-top:6px;">
                                <strong>Resource:</strong>
                                <?php if (!empty($r['resource_url'])): ?>
                                    <a href="<?= e($r['resource_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($r['resource_title'] ?: $r['resource_url']) ?></a>
                                <?php else: ?>
                                    <?= e($r['resource_title']) ?>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($isFinal): ?>
                        <div class="obe-alert obe-alert--info" style="margin:0;">
                            Completed<?= $r['student_notes'] ? ' — Note: ' . e($r['student_notes']) : '' ?>.
                        </div>
                    <?php else: ?>
                        <form method="post" data-prevent-double-submit>
                            <?= csrf_field() ?>
                            <input type="hidden" name="remedial_id" value="<?= e((string) $r['id']) ?>">
                            <div class="obe-field">
                                <label class="obe-label" for="notes_<?= e((string) $r['id']) ?>">My Completion Notes / Exercise Reflection</label>
                                <textarea class="obe-textarea" id="notes_<?= e((string) $r['id']) ?>" name="student_notes" style="min-height:60px;" placeholder="Summarize completed exercises or doubts..."><?= e($r['student_notes'] ?? '') ?></textarea>
                            </div>
                            <div class="obe-grid-2">
                                <div class="obe-field">
                                    <select class="obe-select" name="status" aria-label="Update remedial status">
                                        <option value="in_progress" <?= $st === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                                        <option value="submitted" <?= $st === 'submitted' ? 'selected' : '' ?>>Submit for Faculty Review</option>
                                    </select>
                                </div>
                                <div>
                                    <button class="obe-btn obe-btn--full" type="submit">Update Progress</button>
                                </div>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
