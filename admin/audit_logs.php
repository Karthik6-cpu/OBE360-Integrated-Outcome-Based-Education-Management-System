<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_service.php';

$user        = require_role(['admin']);
$pageTitle   = 'Audit Log Viewer';
$activeNav   = 'audit-logs';
$breadcrumbs = [['label' => 'Admin Portal', 'href' => 'admin/dashboard.php'], ['label' => 'Audit Logs']];

$filters = [
    'q'         => (string) ($_GET['q'] ?? ''),
    'user_id'   => (string) ($_GET['user_id'] ?? ''),
    'action'    => (string) ($_GET['action'] ?? 'all'),
    'date_from' => (string) ($_GET['date_from'] ?? ''),
    'date_to'   => (string) ($_GET['date_to'] ?? ''),
];
$page = max(1, (int) ($_GET['page'] ?? 1));
$res  = admin_query_audit_logs($filters, $page, 20);

$baseQuery = http_build_query(array_filter($filters, fn($v) => $v !== '' && $v !== 'all'));

require __DIR__ . '/../includes/header.php';
?>

<section class="page-header">
    <div class="page-title-wrap">
        <h1>Immutable Audit Trail Viewer</h1>
        <p>Read-only security and academic compliance log protected by database append-only triggers.</p>
    </div>
    <div class="page-actions">
        <span class="obe-badge obe-badge--ok">Append-Only Enforced (<?= e((string) $res['total']) ?> events)</span>
    </div>
</section>

<section class="obe-card">
    <form method="get" class="obe-filter-bar">
        <div class="obe-filter-item" style="flex:1;min-width:180px;">
            <label for="auditQ">Search</label>
            <input class="obe-input" id="auditQ" name="q" type="search" value="<?= e($filters['q']) ?>" placeholder="Action, entity, username...">
        </div>
        <div class="obe-filter-item">
            <label for="auditUser">User</label>
            <select class="obe-select" id="auditUser" name="user_id">
                <option value="">All Users</option>
                <?php foreach ($res['users'] as $au): ?>
                    <option value="<?= e((string) $au['id']) ?>" <?= (string) $filters['user_id'] === (string) $au['id'] ? 'selected' : '' ?>>
                        <?= e($au['full_name'] . ' (' . $au['role'] . ')') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="obe-filter-item">
            <label for="auditAction">Action</label>
            <select class="obe-select" id="auditAction" name="action">
                <option value="all">All Actions</option>
                <?php foreach ($res['actions'] as $act): ?>
                    <option value="<?= e($act) ?>" <?= $filters['action'] === $act ? 'selected' : '' ?>><?= e($act) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="obe-filter-item" style="min-width:130px;">
            <label for="date_from">From</label>
            <input class="obe-input" id="date_from" name="date_from" type="date" value="<?= e($filters['date_from']) ?>">
        </div>
        <div class="obe-filter-item" style="min-width:130px;">
            <label for="date_to">To</label>
            <input class="obe-input" id="date_to" name="date_to" type="date" value="<?= e($filters['date_to']) ?>">
        </div>
        <button class="obe-btn obe-btn--secondary" type="submit">Filter</button>
        <a class="obe-btn obe-btn--ghost" href="<?= e(app_url('admin/audit_logs.php')) ?>">Reset</a>
    </form>

    <div class="obe-card-body obe-card-body--flush">
        <?php if (empty($res['rows'])): ?>
            <div class="obe-empty"><div class="obe-empty-title">No audit records match your filters</div></div>
        <?php else: ?>
            <div class="obe-table-wrap">
                <table class="obe-table">
                    <thead>
                        <tr>
                            <th>Timestamp</th>
                            <th>User &amp; Role</th>
                            <th>Action</th>
                            <th>Entity</th>
                            <th>Changed Fields</th>
                            <th>Old Values</th>
                            <th>New Values</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($res['rows'] as $row): ?>
                            <tr>
                                <td style="white-space:nowrap;"><?= e(date('d M Y, H:i:s', strtotime((string) $row['created_at']))) ?></td>
                                <td>
                                    <strong><?= e($row['full_name'] ?? 'System / Guest') ?></strong>
                                    <div class="obe-text-xs obe-text-muted"><?= e(($row['username'] ?? '-') . ' · ' . ($row['user_role'] ?? '-')) ?></div>
                                </td>
                                <td><span class="obe-badge <?= str_contains((string) $row['action'], 'FAIL') || str_contains((string) $row['action'], 'UNAUTHORIZED') ? 'obe-badge--err' : 'obe-badge--info' ?>"><?= e($row['action']) ?></span></td>
                                <td><code><?= e($row['entity_type']) ?></code><?= $row['entity_id'] !== null ? ' #' . e((string) $row['entity_id']) : '' ?></td>
                                <td><?= $row['changed_fields'] ? '<div class="json-diff-box">' . e($row['changed_fields']) . '</div>' : '<span class="obe-text-muted">&mdash;</span>' ?></td>
                                <td><?= $row['old_values'] ? '<div class="json-diff-box">' . e($row['old_values']) . '</div>' : '<span class="obe-text-muted">&mdash;</span>' ?></td>
                                <td><?= $row['new_values'] ? '<div class="json-diff-box">' . e($row['new_values']) . '</div>' : '<span class="obe-text-muted">&mdash;</span>' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="obe-pagination">
                <span>Page <?= e((string) $res['page']) ?> of <?= e((string) $res['pages']) ?> (<?= e((string) $res['total']) ?> total records)</span>
                <div class="obe-page-btns">
                    <?php if ($res['page'] > 1): ?>
                        <a class="obe-btn obe-btn--secondary obe-btn--sm" href="<?= e(app_url('admin/audit_logs.php?' . ($baseQuery ? $baseQuery . '&' : '') . 'page=' . ($res['page'] - 1))) ?>">Previous</a>
                    <?php endif; ?>
                    <?php if ($res['page'] < $res['pages']): ?>
                        <a class="obe-btn obe-btn--secondary obe-btn--sm" href="<?= e(app_url('admin/audit_logs.php?' . ($baseQuery ? $baseQuery . '&' : '') . 'page=' . ($res['page'] + 1))) ?>">Next</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
