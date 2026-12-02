<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_service.php';

$user        = require_role(['admin']);
$pageTitle   = 'System Configuration';
$activeNav   = 'system-config';
$breadcrumbs = [['label' => 'Admin Portal', 'href' => 'admin/dashboard.php'], ['label' => 'System Configuration']];

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);
    try {
        hod_update_institutional_settings($_POST, (int) $user['id']);
        set_flash('info', 'Institutional system defaults updated and recorded in audit_logs.');
        redirect('admin/system_config.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$inst = db()->query("SELECT * FROM obe_settings WHERE setting_scope = 'institutional' LIMIT 1")->fetch() ?: [];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>System Configuration</h1>
        <p>Manage institutional policy defaults and inspect non-sensitive runtime status. Database credentials are never exposed.</p>
    </div>
</section>

<?php if ($error !== null): ?>
    <div class="obe-alert obe-alert--err" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<section class="dash-grid">
    <article class="obe-card col-7">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Institutional OBE Policy Defaults</h2>
                <p class="obe-card-sub">Validated server-side and recorded in <code>audit_logs</code></p>
            </div>
        </div>
        <div class="obe-card-body">
            <form method="post" data-prevent-double-submit>
                <?= csrf_field() ?>
                <div class="obe-grid-2">
                    <div class="obe-field">
                        <label class="obe-label" for="sys_direct">Default Direct Weight (%)</label>
                        <input class="obe-input" id="sys_direct" name="direct_weight_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) ($inst['default_direct_weight_pct'] ?? 80)) ?>">
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="sys_indirect">Default Indirect Weight (%)</label>
                        <input class="obe-input" id="sys_indirect" name="indirect_weight_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) ($inst['default_indirect_weight_pct'] ?? 20)) ?>">
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="sys_pass">Default Pass Threshold (%)</label>
                        <input class="obe-input" id="sys_pass" name="student_pass_threshold_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) ($inst['default_student_pass_threshold_pct'] ?? 50)) ?>">
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="sys_target">Default CO Target (%)</label>
                        <input class="obe-input" id="sys_target" name="co_target_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) ($inst['default_co_target_pct'] ?? 60)) ?>">
                    </div>
                </div>

                <div class="obe-grid-2" style="grid-template-columns:repeat(3,1fr);">
                    <div class="obe-field">
                        <label class="obe-label" for="sys_l1">Level 1 Min (%)</label>
                        <input class="obe-input" id="sys_l1" name="level_1_min_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) ($inst['level_1_min_pct'] ?? 50)) ?>">
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="sys_l2">Level 2 Min (%)</label>
                        <input class="obe-input" id="sys_l2" name="level_2_min_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) ($inst['level_2_min_pct'] ?? 60)) ?>">
                    </div>
                    <div class="obe-field">
                        <label class="obe-label" for="sys_l3">Level 3 Min (%)</label>
                        <input class="obe-input" id="sys_l3" name="level_3_min_pct" type="number" min="0" max="100" step="0.5" required value="<?= e((string) ($inst['level_3_min_pct'] ?? 70)) ?>">
                    </div>
                </div>

                <div class="obe-field">
                    <label class="obe-label" for="sys_absent">Absent Policy</label>
                    <select class="obe-select" id="sys_absent" name="absent_policy">
                        <option value="exclude" <?= ($inst['absent_policy'] ?? 'exclude') === 'exclude' ? 'selected' : '' ?>>Exclude Absent Students from Denominator</option>
                        <option value="count_not_attained" <?= ($inst['absent_policy'] ?? '') === 'count_not_attained' ? 'selected' : '' ?>>Count Absent Students as Non-Attained</option>
                    </select>
                </div>

                <button class="obe-btn" type="submit">Save System Configuration</button>
            </form>
        </div>
    </article>

    <article class="obe-card col-5">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Runtime &amp; Security Posture</h2>
                <p class="obe-card-sub">Read-only environment indicators</p>
            </div>
        </div>
        <div class="obe-card-body">
            <div class="config-kv">
                <div class="config-item"><div class="config-k">Application</div><div class="config-v"><?= e(APP_NAME . ' v' . APP_VERSION) ?></div></div>
                <div class="config-item"><div class="config-k">PHP Runtime</div><div class="config-v"><?= e(PHP_VERSION) ?></div></div>
                <div class="config-item"><div class="config-k">Installer Lock</div><div class="config-v"><?= is_file(INSTALL_LOCK_PATH) ? 'Locked' : 'Unlocked' ?></div></div>
                <div class="config-item"><div class="config-k">Session Idle Limit</div><div class="config-v"><?= e((string) (SESSION_IDLE_TIMEOUT / 60)) ?> mins</div></div>
                <div class="config-item"><div class="config-k">Max CSV Size</div><div class="config-v"><?= e((string) (MAX_CSV_UPLOAD_BYTES / 1048576)) ?> MB</div></div>
                <div class="config-item"><div class="config-k">DB Credentials</div><div class="config-v">Protected (Hidden)</div></div>
            </div>
        </div>
    </article>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
