<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_service.php';

$user           = require_role(['admin']);
$pageTitle      = 'User & Role Management';
$activeNav      = 'users';
$loadHodAdminJs = true;
$breadcrumbs    = [['label' => 'Admin Portal', 'href' => 'admin/dashboard.php'], ['label' => 'User Management']];

$error      = null;
$search     = (string) ($_GET['q'] ?? '');
$roleFilter = (string) ($_GET['role'] ?? 'all');
$editId     = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
$resetId    = isset($_GET['reset']) ? (int) $_GET['reset'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create_user') {
            admin_create_user($_POST);
            set_flash('info', 'User account created successfully.');
            redirect('admin/users.php');
        } elseif ($action === 'update_user') {
            admin_update_user((int) ($_POST['user_id'] ?? 0), $_POST, (int) $user['id']);
            set_flash('info', 'User account updated.');
            redirect('admin/users.php');
        } elseif ($action === 'reset_password') {
            admin_reset_user_password((int) ($_POST['user_id'] ?? 0), (string) ($_POST['new_password'] ?? ''));
            set_flash('info', 'Password reset completed securely.');
            redirect('admin/users.php');
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$users       = admin_list_users($search, $roleFilter);
$roleSummary = admin_get_role_summary();

$editUser  = null;
$resetUser = null;
foreach (admin_list_users('', 'all') as $uRow) {
    if ((int) $uRow['id'] === $editId) {
        $editUser = $uRow;
    }
    if ((int) $uRow['id'] === $resetId) {
        $resetUser = $uRow;
    }
}

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>User &amp; Role Management</h1>
        <p>Create accounts, assign RBAC roles, manage activation states, and perform secure password resets.</p>
    </div>
</section>

<?php if ($error !== null): ?>
    <div class="obe-alert obe-alert--err" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<!-- Role Summary Strip -->
<section class="kpi-grid">
    <?php foreach ($roleSummary as $rs): ?>
        <article class="kpi-card">
            <div class="kpi-top">
                <span class="kpi-label"><?= e(role_display_name((string) $rs['role'])) ?></span>
                <span class="kpi-icon"><?= obe_icon('users', 18) ?></span>
            </div>
            <div class="kpi-value"><?= e((string) $rs['total']) ?></div>
            <div class="kpi-foot"><span><?= e((string) $rs['active_cnt']) ?> active &middot; <?= e((string) $rs['inactive_cnt']) ?> inactive</span></div>
        </article>
    <?php endforeach; ?>
</section>

<section class="dash-grid">
    <!-- Left Form: Create / Edit / Reset Password -->
    <article class="obe-card col-4">
        <?php if ($resetUser): ?>
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title">Reset Password</h2>
                    <p class="obe-card-sub"><?= e($resetUser['full_name'] . ' (' . $resetUser['username'] . ')') ?></p>
                </div>
                <a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('admin/users.php')) ?>">Cancel</a>
            </div>
            <div class="obe-card-body">
                <form method="post" data-prevent-double-submit>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="user_id" value="<?= e((string) $resetUser['id']) ?>">
                    <div class="obe-field">
                        <label class="obe-label" for="new_password">New Password (min 8 chars)</label>
                        <input class="obe-input" id="new_password" name="new_password" type="password" minlength="8" required autocomplete="new-password">
                        <div class="obe-hint">Hashed immediately with Bcrypt via <code>password_hash()</code>.</div>
                    </div>
                    <button class="obe-btn obe-btn--full" type="submit">Apply Password Reset</button>
                </form>
            </div>
        <?php else: ?>
            <div class="obe-card-header">
                <div>
                    <h2 class="obe-card-title"><?= $editUser ? 'Edit User Account' : 'Create User Account' ?></h2>
                    <p class="obe-card-sub"><?= $editUser ? e($editUser['username']) : 'Provision a new stakeholder account' ?></p>
                </div>
                <?php if ($editUser): ?>
                    <a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('admin/users.php')) ?>">Cancel</a>
                <?php endif; ?>
            </div>
            <div class="obe-card-body">
                <form method="post" data-prevent-double-submit>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $editUser ? 'update_user' : 'create_user' ?>">
                    <?php if ($editUser): ?>
                        <input type="hidden" name="user_id" value="<?= e((string) $editUser['id']) ?>">
                    <?php endif; ?>

                    <div class="obe-field">
                        <label class="obe-label" for="full_name">Full Name</label>
                        <input class="obe-input" id="full_name" name="full_name" type="text" required value="<?= e($editUser['full_name'] ?? '') ?>">
                    </div>

                    <div class="obe-field">
                        <label class="obe-label" for="email">Institutional Email</label>
                        <input class="obe-input" id="email" name="email" type="email" required value="<?= e($editUser['email'] ?? '') ?>">
                    </div>

                    <?php if (!$editUser): ?>
                        <div class="obe-grid-2">
                            <div class="obe-field">
                                <label class="obe-label" for="username">Username</label>
                                <input class="obe-input" id="username" name="username" type="text" required autocomplete="off">
                            </div>
                            <div class="obe-field">
                                <label class="obe-label" for="password">Initial Password</label>
                                <input class="obe-input" id="password" name="password" type="password" minlength="8" required autocomplete="new-password">
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="obe-grid-2">
                        <div class="obe-field">
                            <label class="obe-label" for="role">Role</label>
                            <select class="obe-select" id="role" name="role">
                                <?php foreach (OBE360_ROLES as $r): ?>
                                    <option value="<?= e($r) ?>" <?= ($editUser['role'] ?? 'faculty') === $r ? 'selected' : '' ?>>
                                        <?= e(role_display_name($r)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="department">Department</label>
                            <input class="obe-input" id="department" name="department" type="text" value="<?= e($editUser['department'] ?? APP_INSTITUTION) ?>">
                        </div>
                    </div>

                    <div class="obe-grid-2">
                        <div class="obe-field">
                            <label class="obe-label" for="roll_number">Roll Number (Students)</label>
                            <input class="obe-input" id="roll_number" name="roll_number" type="text" value="<?= e($editUser['roll_number'] ?? '') ?>" placeholder="e.g. 23CS106">
                        </div>
                        <div class="obe-field">
                            <label class="obe-label" for="employee_id">Employee ID (Staff)</label>
                            <input class="obe-input" id="employee_id" name="employee_id" type="text" value="<?= e($editUser['employee_id'] ?? '') ?>" placeholder="e.g. EMP-FAC-03">
                        </div>
                    </div>

                    <div class="obe-field">
                        <label class="obe-check">
                            <input type="checkbox" name="is_active" value="1" <?= ((int) ($editUser['is_active'] ?? 1) === 1) ? 'checked' : '' ?>>
                            <span>Active account (permitted to sign in)</span>
                        </label>
                    </div>

                    <button class="obe-btn obe-btn--full" type="submit"><?= $editUser ? 'Update Account' : 'Create Account' ?></button>
                </form>
            </div>
        <?php endif; ?>
    </article>

    <!-- Right Directory: Search, Filter & Account Actions -->
    <article class="obe-card col-8">
        <div class="obe-card-header">
            <div>
                <h2 class="obe-card-title">Registered Accounts (<?= e((string) count($users)) ?>)</h2>
                <p class="obe-card-sub">Existing passwords are never displayed; accounts linked to academic records are deactivated rather than deleted</p>
            </div>
        </div>

        <form method="get" class="obe-filter-bar">
            <div class="obe-filter-item" style="flex:1;min-width:200px;">
                <label for="q">Search Users</label>
                <input class="obe-input" id="q" name="q" type="search" value="<?= e($search) ?>" placeholder="Name, username, email, roll/emp ID...">
            </div>
            <div class="obe-filter-item">
                <label for="roleFilter">Role</label>
                <select class="obe-select" id="roleFilter" name="role">
                    <option value="all" <?= $roleFilter === 'all' ? 'selected' : '' ?>>All Roles</option>
                    <?php foreach (OBE360_ROLES as $r): ?>
                        <option value="<?= e($r) ?>" <?= $roleFilter === $r ? 'selected' : '' ?>><?= e(role_display_name($r)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="obe-btn obe-btn--secondary" type="submit">Apply Filter</button>
            <?php if ($search !== '' || $roleFilter !== 'all'): ?>
                <a class="obe-btn obe-btn--ghost" href="<?= e(app_url('admin/users.php')) ?>">Reset</a>
            <?php endif; ?>
        </form>

        <div class="obe-card-body obe-card-body--flush">
            <?php if (empty($users)): ?>
                <div class="obe-empty"><div class="obe-empty-title">No users match the selected filters</div></div>
            <?php else: ?>
                <div class="obe-table-wrap">
                    <table class="obe-table">
                        <thead>
                            <tr>
                                <th>User</th>
                                <th>Username / ID</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $u): ?>
                                <tr>
                                    <td><strong><?= e($u['full_name']) ?></strong><div class="obe-text-xs obe-text-muted"><?= e($u['email']) ?></div></td>
                                    <td><code><?= e($u['username']) ?></code><div class="obe-text-xs obe-text-muted"><?= e($u['roll_number'] ?? ($u['employee_id'] ?? '-')) ?></div></td>
                                    <td><span class="obe-badge"><?= e(role_display_name((string) $u['role'])) ?></span></td>
                                    <td>
                                        <span class="obe-badge <?= (int) $u['is_active'] === 1 ? 'obe-badge--ok' : 'obe-badge--err' ?>">
                                            <?= (int) $u['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                                        </span>
                                    </td>
                                    <td style="white-space:nowrap;"><?= e(date('d M y', strtotime((string) $u['created_at']))) ?></td>
                                    <td>
                                        <div class="obe-toolbar">
                                            <a class="obe-btn obe-btn--secondary obe-btn--sm" href="<?= e(app_url('admin/users.php?edit=' . (int) $u['id'])) ?>">Edit</a>
                                            <a class="obe-btn obe-btn--ghost obe-btn--sm" href="<?= e(app_url('admin/users.php?reset=' . (int) $u['id'])) ?>">Reset PW</a>
                                            <?php if ((int) $u['id'] !== (int) $user['id']): ?>
                                                <button type="button"
                                                        class="obe-btn <?= (int) $u['is_active'] === 1 ? 'obe-btn--danger' : 'obe-btn--secondary' ?> obe-btn--sm"
                                                        data-toggle-user-id="<?= e((string) $u['id']) ?>"
                                                        data-is-active="<?= e((string) $u['is_active']) ?>"
                                                        data-api-url="<?= e(app_url('api/admin_users.php')) ?>">
                                                    <?= (int) $u['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>
                                                </button>
                                            <?php endif; ?>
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

<?php require __DIR__ . '/../includes/footer.php'; ?>
