<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_data.php';

$user        = require_role(['admin']);
$pageTitle   = 'System Administration Dashboard';
$activeNav   = 'dashboard';
$breadcrumbs = [['label' => 'Admin Portal'], ['label' => 'System Dashboard']];
$data        = get_admin_dashboard_data();
$m           = $data['metrics'];
$cfg         = $data['obe_settings'];

$roleLabels = [];
$roleTotals = [];
foreach ($data['role_distribution'] as $rd) {
    $roleLabels[] = role_display_name((string) $rd['role']);
    $roleTotals[] = (int) $rd['total'];
}

$chartsConfig = [
    'adminRoleChart' => [
        'type' => 'doughnut',
        'data' => [
            'labels'   => $roleLabels,
            'datasets' => [[
                'data'            => $roleTotals,
                'backgroundColor' => ['#3730A3', '#0D9488', '#D97706', '#2563EB', '#059669'],
                'borderWidth'     => 0,
            ]],
        ],
    ],
];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>System Administration Dashboard</h1>
        <p>User account governance, role distribution, course directory, OBE policy defaults, and audit logs.</p>
    </div>
    <div class="page-actions">
        <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('admin/users.php')) ?>">
            <?= obe_icon('users', 16) ?>
            <span>Manage Users</span>
        </a>
        <a class="obe-btn obe-btn--secondary" href="<?= e(app_url('admin/system_config.php')) ?>">
            <?= obe_icon('sliders', 16) ?>
            <span>System Configuration</span>
        </a>
        <a class="obe-btn" href="<?= e(app_url('admin/audit_logs.php')) ?>">
            <?= obe_icon('shield', 16) ?>
            <span>Audit Log Viewer</span>
        </a>
    </div>
</section>

<section class="kpi-grid" aria-label="Administration KPIs">
    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Registered Users</span>
            <span class="kpi-icon"><?= obe_icon('users', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['total_users']) ?></div>
        <div class="kpi-foot"><span>Across 5 RBAC roles</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Active Accounts</span>
            <span class="kpi-icon kpi-icon--emerald"><?= obe_icon('check-circle', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['active_users']) ?></div>
        <div class="kpi-foot"><span><?= e((string) $m['inactive_users']) ?> inactive</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Course Records</span>
            <span class="kpi-icon kpi-icon--teal"><?= obe_icon('book', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) $m['total_courses']) ?></div>
        <div class="kpi-foot"><span>Active academic catalog</span></div>
    </article>

    <article class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Audit Log Stream</span>
            <span class="kpi-icon"><?= obe_icon('shield', 18) ?></span>
        </div>
        <div class="kpi-value"><?= e((string) count($data['recent_audits'])) ?>+</div>
        <div class="kpi-foot"><span>Append-only DB triggers active</span></div>
    </article>
</section>

<section class="dash-grid">
    <article class="obe-card col-5">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">User Role Distribution</h2>
                <p class="obe-card-sub">Registered accounts segmented by RBAC role</p>
            </div>
        </div>
        <div class="obe-card-body">
            <div class="obe-chart-box obe-chart-box--sm"><canvas id="adminRoleChart"></canvas></div>
        </div>
    </article>

    <article id="sec-config" class="obe-card col-7">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">System &amp; OBE Configuration Overview</h2>
                <p class="obe-card-sub">Institutional defaults from <code>obe_settings</code> and runtime environment</p>
            </div>
            <span class="obe-badge obe-badge--ok">Immutable Audit Active</span>
        </div>
        <div class="obe-card-body">
            <div class="config-kv">
                <div class="config-item">
                    <div class="config-k">Direct / Indirect Weight</div>
                    <div class="config-v"><?= e(number_format((float) ($cfg['default_direct_weight_pct'] ?? 80), 0)) ?>% / <?= e(number_format((float) ($cfg['default_indirect_weight_pct'] ?? 20), 0)) ?>%</div>
                </div>
                <div class="config-item">
                    <div class="config-k">Student Pass Threshold</div>
                    <div class="config-v"><?= e(number_format((float) ($cfg['default_student_pass_threshold_pct'] ?? 50), 0)) ?>%</div>
                </div>
                <div class="config-item">
                    <div class="config-k">Default CO Target</div>
                    <div class="config-v"><?= e(number_format((float) ($cfg['default_co_target_pct'] ?? 60), 0)) ?>%</div>
                </div>
                <div class="config-item">
                    <div class="config-k">NBA Level 1 / 2 / 3</div>
                    <div class="config-v"><?= e(number_format((float) ($cfg['level_1_min_pct'] ?? 50), 0)) ?> / <?= e(number_format((float) ($cfg['level_2_min_pct'] ?? 60), 0)) ?> / <?= e(number_format((float) ($cfg['level_3_min_pct'] ?? 70), 0)) ?>%</div>
                </div>
                <div class="config-item">
                    <div class="config-k">Absent Policy</div>
                    <div class="config-v"><?= e(ucwords(str_replace('_', ' ', (string) ($cfg['absent_policy'] ?? 'exclude')))) ?></div>
                </div>
                <div class="config-item">
                    <div class="config-k">PHP / App Runtime</div>
                    <div class="config-v">PHP <?= e(PHP_VERSION) ?></div>
                </div>
            </div>
        </div>
    </article>
</section>

<section class="dash-grid">
    <article id="sec-accounts" class="obe-card col-7">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Account Management Summary</h2>
                <p class="obe-card-sub">Registered system accounts &amp; recent sign-in activity</p>
            </div>
            <div class="obe-search-box">
                <?= obe_icon('search', 15) ?>
                <input class="obe-input" type="search" data-table-search="adminUsersTable" placeholder="Search users...">
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table id="adminUsersTable" class="obe-table">
                    <thead>
                        <tr>
                            <th>Name &amp; Email</th>
                            <th>Username</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Last Sign-In</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($data['account_summary'] as $u): ?>
                            <tr>
                                <td><strong><?= e($u['full_name']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($u['email']) ?></div></td>
                                <td><code><?= e($u['username']) ?></code></td>
                                <td><span class="obe-badge"><?= e(role_display_name((string) $u['role'])) ?></span></td>
                                <td><span class="obe-badge <?= (int) $u['is_active'] === 1 ? 'obe-badge--ok' : 'obe-badge--err' ?>"><?= (int) $u['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                                <td><?= $u['last_login_at'] ? e(date('d M Y, H:i', strtotime((string) $u['last_login_at']))) : 'Never' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </article>

    <article id="sec-audit" class="obe-card col-5">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Recent System Audit Events</h2>
                <p class="obe-card-sub">Protected append-only compliance log</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="activity-list">
                <?php foreach ($data['recent_audits'] as $au): ?>
                    <div class="activity-item">
                        <span class="activity-dot <?= str_contains((string) $au['action'], 'FAIL') || str_contains((string) $au['action'], 'UNAUTHORIZED') ? 'activity-dot--rose' : '' ?>"></span>
                        <div class="activity-main">
                            <div class="activity-title"><?= e($au['action']) ?></div>
                            <div class="activity-meta"><?= e($au['username'] ?? 'anonymous') ?> (<?= e($au['user_role'] ?? 'n/a') ?>) &middot; <?= e($au['ip_address'] ?? 'local') ?> &middot; <?= e(date('d M, H:i', strtotime((string) $au['created_at']))) ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </article>

    <article id="sec-courses" class="obe-card col-12">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Course Records Overview</h2>
                <p class="obe-card-sub">Institutional course directory and faculty assignments</p>
            </div>
        </div>
        <div class="obe-card-body obe-card-body--flush">
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Course Name</th>
                            <th>Department</th>
                            <th>Assigned Faculty</th>
                            <th class="is-num">Semester</th>
                            <th class="is-num">Enrolled Students</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($data['course_records'] as $cr): ?>
                            <tr>
                                <td><strong><?= e($cr['course_code']) ?></strong></td>
                                <td><?= e($cr['course_name']) ?></td>
                                <td><?= e($cr['department']) ?></td>
                                <td><?= e($cr['faculty_name'] ?? 'Unassigned') ?></td>
                                <td class="is-num"><?= e((string) $cr['semester']) ?></td>
                                <td class="is-num"><?= e((string) $cr['enrolled_count']) ?></td>
                                <td><span class="obe-badge <?= (int) $cr['is_active'] === 1 ? 'obe-badge--ok' : 'obe-badge--neutral' ?>"><?= (int) $cr['is_active'] === 1 ? 'Active' : 'Archived' ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </article>
</section>

<script>
window.OBE360_CHARTS = <?= json_encode($chartsConfig, JSON_UNESCAPED_SLASHES) ?>;
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
