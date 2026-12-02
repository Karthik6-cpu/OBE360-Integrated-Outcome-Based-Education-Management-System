<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/hod_service.php';
require_once __DIR__ . '/../includes/dashboard_data.php';

$user        = require_role(['hod']);
$pageTitle   = 'Faculty & Academic Monitoring';
$activeNav   = 'faculty-monitoring';
$breadcrumbs = [['label' => 'HOD Portal', 'href' => 'hod/dashboard.php'], ['label' => 'Faculty Monitoring']];
$mon         = hod_get_faculty_monitoring_data();

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Faculty &amp; Academic Monitoring</h1>
        <p>Track faculty course allocations, question authoring, assessment progress, and remedial execution.</p>
    </div>
</section>

<section class="dash-grid">
    <article class="obe-card col-12">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Faculty Academic Summary</h2>
                <p class="obe-card-sub">Department teaching allocations and academic deliverables</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead>
                        <tr>
                            <th>Faculty Member</th>
                            <th>Department</th>
                            <th class="is-num">Courses</th>
                            <th class="is-num">Questions Authored</th>
                            <th class="is-num">Remedials (Done / Total)</th>
                            <th>Last Sign-In</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mon['faculty'] as $f): ?>
                            <tr>
                                <td><strong><?= e($f['full_name']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($f['employee_id'] ?? '') ?></div></td>
                                <td><?= e($f['department']) ?></td>
                                <td class="is-num"><?= e((string) $f['assigned_courses']) ?></td>
                                <td class="is-num"><?= e((string) $f['total_questions']) ?></td>
                                <td class="is-num"><?= e((string) $f['remedial_completed']) ?> / <?= e((string) $f['remedial_assigned']) ?></td>
                                <td><?= $f['last_login_at'] ? e(date('d M Y, H:i', strtotime((string) $f['last_login_at']))) : 'Never' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </article>

    <article class="obe-card col-7">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Course Progress &amp; Attainment</h2>
                <p class="obe-card-sub">Outcome definitions, assessments, and measured CO attainment</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead>
                        <tr>
                            <th>Course</th>
                            <th>Faculty</th>
                            <th class="is-num">COs</th>
                            <th class="is-num">Assessments</th>
                            <th class="is-num">Avg CO %</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mon['courses'] as $c): ?>
                            <tr>
                                <td><strong><?= e($c['course_code']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($c['course_name']) ?></div></td>
                                <td><?= e($c['faculty_name'] ?? 'Unassigned') ?></td>
                                <td class="is-num"><?= e((string) $c['co_count']) ?></td>
                                <td class="is-num"><?= e((string) $c['assessment_count']) ?></td>
                                <td class="is-num">
                                    <?php if ($c['avg_co_pct'] !== null): ?>
                                        <span class="obe-badge <?= e(attainment_badge_class((float) $c['avg_co_pct'], (float) $c['co_target_pct'])) ?>">
                                            <?= e(number_format((float) $c['avg_co_pct'], 1)) ?>%
                                        </span>
                                    <?php else: ?>
                                        <span class="obe-badge obe-badge--neutral">Pending</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </article>

    <article class="obe-card col-5">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Recent Faculty Activity</h2>
                <p class="obe-card-sub">Latest academic events logged by faculty accounts</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($mon['activity'])): ?>
                <div class="obe-empty"><div class="obe-empty-title">No faculty activity recorded yet</div></div>
            <?php else: ?>
                <div class="activity-list">
                    <?php foreach ($mon['activity'] as $act): ?>
                        <div class="activity-item">
                            <span class="activity-dot activity-dot--teal"></span>
                            <div class="activity-main">
                                <div class="activity-title"><?= e($act['action']) ?> <span class="obe-text-muted" style="font-weight:400;">on <?= e($act['entity_type']) ?></span></div>
                                <div class="activity-meta"><?= e($act['full_name']) ?> &middot; <?= e(date('d M Y, H:i', strtotime((string) $act['created_at']))) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </article>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
