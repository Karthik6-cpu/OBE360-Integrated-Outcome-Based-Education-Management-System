<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/hod_service.php';

/**
 * List users with optional role and search filters (never returns password_hash).
 *
 * @return array<int, array<string, mixed>>
 */
function admin_list_users(string $search = '', string $roleFilter = 'all'): array
{
    $sql = "SELECT id, full_name, email, username, role, department, roll_number, employee_id, semester, is_active, last_login_at, created_at
            FROM users
            WHERE deleted_at IS NULL";
    $params = [];

    if ($roleFilter !== '' && $roleFilter !== 'all' && in_array($roleFilter, OBE360_ROLES, true)) {
        $sql .= ' AND role = ?';
        $params[] = $roleFilter;
    }

    $q = trim($search);
    if ($q !== '') {
        $like = '%' . $q . '%';
        $sql .= ' AND (full_name LIKE ? OR username LIKE ? OR email LIKE ? OR COALESCE(roll_number, "") LIKE ? OR COALESCE(employee_id, "") LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like);
    }

    $sql .= ' ORDER BY FIELD(role, "hod", "admin", "exam_cell", "faculty", "student"), full_name ASC';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Role distribution & active/inactive breakdown for Admin overview.
 *
 * @return array<string, mixed>
 */
function admin_get_role_summary(): array
{
    $rows = db()->query(
        'SELECT role, COUNT(*) AS total,
                SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active_cnt,
                SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS inactive_cnt
         FROM users
         WHERE deleted_at IS NULL
         GROUP BY role
         ORDER BY FIELD(role, "hod", "admin", "exam_cell", "faculty", "student")'
    )->fetchAll();

    return $rows;
}

/**
 * Create a new user account securely with password_hash().
 *
 * @param array<string, mixed> $input
 */
function admin_create_user(array $input): int
{
    $fullName   = trim((string) ($input['full_name'] ?? ''));
    $email      = strtolower(trim((string) ($input['email'] ?? '')));
    $username   = trim((string) ($input['username'] ?? ''));
    $password   = (string) ($input['password'] ?? '');
    $role       = trim((string) ($input['role'] ?? ''));
    $department = trim((string) ($input['department'] ?? APP_INSTITUTION));
    $rollNumber = trim((string) ($input['roll_number'] ?? '')) ?: null;
    $empId      = trim((string) ($input['employee_id'] ?? '')) ?: null;
    $semester   = !empty($input['semester']) ? (int) $input['semester'] : null;
    $isActive   = isset($input['is_active']) ? (int) (bool) $input['is_active'] : 1;

    if ($fullName === '' || mb_strlen($fullName) > 120) {
        throw new InvalidArgumentException('Full name is required (max 120 characters).');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Valid institutional email is required.');
    }
    if (!preg_match('/^[a-zA-Z0-9_.-]{3,60}$/', $username)) {
        throw new InvalidArgumentException('Username must be 3–60 characters (letters, numbers, _, ., -).');
    }
    if (strlen($password) < 8) {
        throw new InvalidArgumentException('Password must be at least 8 characters long.');
    }
    if (!in_array($role, OBE360_ROLES, true)) {
        throw new InvalidArgumentException('Invalid role specified.');
    }
    if ($role === 'student' && ($rollNumber === null || $rollNumber === '')) {
        throw new InvalidArgumentException('Roll number is required for student accounts.');
    }

    $pdo = db();
    $dup = $pdo->prepare('SELECT username, email, roll_number, employee_id FROM users WHERE username = ? OR email = ? OR (? IS NOT NULL AND roll_number = ?) OR (? IS NOT NULL AND employee_id = ?) LIMIT 1');
    $dup->execute([$username, $email, $rollNumber, $rollNumber, $empId, $empId]);
    if ($dup->fetch()) {
        throw new InvalidArgumentException('Username, email, roll number, or employee ID already exists.');
    }

    $hash = password_hash($password, PASSWORD_BCRYPT);
    $pdo->prepare(
        'INSERT INTO users (full_name, email, username, password_hash, role, department, roll_number, employee_id, semester, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$fullName, $email, $username, $hash, $role, $department, $rollNumber, $empId, $semester, $isActive]);

    $newId = (int) $pdo->lastInsertId();
    audit_log('USER_CREATED', 'users', $newId, null, [
        'username' => $username, 'email' => $email, 'role' => $role, 'department' => $department, 'is_active' => $isActive,
    ]);
    return $newId;
}

/**
 * Update permitted user fields (never exposes password hash; prevents self-demotion/deactivation).
 *
 * @param array<string, mixed> $input
 */
function admin_update_user(int $targetId, array $input, int $actorAdminId): void
{
    $pdo  = db();
    $stmt = $pdo->prepare('SELECT id, full_name, email, username, role, department, roll_number, employee_id, semester, is_active FROM users WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$targetId]);
    $existing = $stmt->fetch();
    if (!$existing) {
        throw new RuntimeException('User account not found.');
    }

    $fullName   = trim((string) ($input['full_name'] ?? ''));
    $email      = strtolower(trim((string) ($input['email'] ?? '')));
    $role       = trim((string) ($input['role'] ?? $existing['role']));
    $department = trim((string) ($input['department'] ?? $existing['department']));
    $rollNumber = trim((string) ($input['roll_number'] ?? '')) ?: null;
    $empId      = trim((string) ($input['employee_id'] ?? '')) ?: null;
    $semester   = !empty($input['semester']) ? (int) $input['semester'] : null;
    $isActive   = isset($input['is_active']) ? (int) (bool) $input['is_active'] : (int) $existing['is_active'];

    if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Valid full name and email are required.');
    }
    if (!in_array($role, OBE360_ROLES, true)) {
        throw new InvalidArgumentException('Invalid role assignment.');
    }
    if ($targetId === $actorAdminId && ($role !== 'admin' || $isActive !== 1)) {
        throw new InvalidArgumentException('You cannot demote or deactivate your own active Admin session account.');
    }
    if ($role === 'student' && $rollNumber === null) {
        throw new InvalidArgumentException('Roll number is required for student accounts.');
    }

    $dup = $pdo->prepare('SELECT id FROM users WHERE (email = ? OR (? IS NOT NULL AND roll_number = ?) OR (? IS NOT NULL AND employee_id = ?)) AND id <> ? LIMIT 1');
    $dup->execute([$email, $rollNumber, $rollNumber, $empId, $empId, $targetId]);
    if ($dup->fetch()) {
        throw new InvalidArgumentException('Email, roll number, or employee ID belongs to another user.');
    }

    $after = [
        'full_name'   => $fullName,
        'email'       => $email,
        'role'        => $role,
        'department'  => $department,
        'roll_number' => $rollNumber,
        'employee_id' => $empId,
        'semester'    => $semester,
        'is_active'   => $isActive,
    ];
    $diff = compute_audit_diff($existing, $after);

    $pdo->prepare(
        'UPDATE users SET full_name = ?, email = ?, role = ?, department = ?, roll_number = ?, employee_id = ?, semester = ?, is_active = ? WHERE id = ?'
    )->execute([$fullName, $email, $role, $department, $rollNumber, $empId, $semester, $isActive, $targetId]);

    if (!empty($diff['changed'])) {
        audit_log('USER_UPDATED', 'users', $targetId, $diff['old'], $diff['new'], $diff['changed']);
    }
}

function admin_toggle_user_status(int $targetId, int $actorAdminId): int
{
    if ($targetId === $actorAdminId) {
        throw new InvalidArgumentException('You cannot deactivate your own active Admin account.');
    }
    $pdo  = db();
    $stmt = $pdo->prepare('SELECT id, is_active FROM users WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$targetId]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException('User not found.');
    }
    $newState = (int) $row['is_active'] === 1 ? 0 : 1;
    $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$newState, $targetId]);
    audit_log('USER_STATUS_CHANGED', 'users', $targetId, ['is_active' => (int) $row['is_active']], ['is_active' => $newState], ['is_active']);
    return $newState;
}

function admin_reset_user_password(int $targetId, string $newPassword): void
{
    if (strlen($newPassword) < 8) {
        throw new InvalidArgumentException('New password must be at least 8 characters.');
    }
    $pdo  = db();
    $stmt = $pdo->prepare('SELECT id, username FROM users WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$targetId]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException('User not found.');
    }

    $hash = password_hash($newPassword, PASSWORD_BCRYPT);
    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $targetId]);
    audit_log('USER_PASSWORD_RESET', 'users', $targetId, null, ['username' => $row['username'], 'password_reset' => true], ['password_hash']);
}

/**
 * Searchable, paginated, strictly read-only Audit Log Viewer query.
 *
 * @return array{rows: array<int, array<string, mixed>>, total: int, page: int, pages: int, actions: array<int, string>, users: array<int, array<string, mixed>>}
 */
function admin_query_audit_logs(array $filters, int $page = 1, int $perPage = 20): array
{
    $pdo    = db();
    $where  = ['1=1'];
    $params = [];

    if (!empty($filters['user_id'])) {
        $where[]  = 'a.user_id = ?';
        $params[] = (int) $filters['user_id'];
    }
    if (!empty($filters['action']) && $filters['action'] !== 'all') {
        $where[]  = 'a.action = ?';
        $params[] = (string) $filters['action'];
    }
    if (!empty($filters['date_from'])) {
        $where[]  = 'DATE(a.created_at) >= ?';
        $params[] = (string) $filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $where[]  = 'DATE(a.created_at) <= ?';
        $params[] = (string) $filters['date_to'];
    }
    if (!empty($filters['q'])) {
        $like = '%' . trim((string) $filters['q']) . '%';
        $where[] = '(a.action LIKE ? OR a.entity_type LIKE ? OR COALESCE(u.username, "") LIKE ? OR COALESCE(u.full_name, "") LIKE ?)';
        array_push($params, $like, $like, $like, $like);
    }

    $whereSql = implode(' AND ', $where);
    $cntStmt  = $pdo->prepare("SELECT COUNT(*) FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE {$whereSql}");
    $cntStmt->execute($params);
    $total = (int) $cntStmt->fetchColumn();

    $pages  = max(1, (int) ceil($total / $perPage));
    $page   = max(1, min($pages, $page));
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare(
        "SELECT a.*, u.username, u.full_name
         FROM audit_logs a
         LEFT JOIN users u ON u.id = a.user_id
         WHERE {$whereSql}
         ORDER BY a.created_at DESC, a.id DESC
         LIMIT {$perPage} OFFSET {$offset}"
    );
    $stmt->execute($params);

    $actions = $pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN);
    $users   = $pdo->query('SELECT id, username, full_name, role FROM users ORDER BY full_name ASC')->fetchAll();

    return [
        'rows'    => $stmt->fetchAll(),
        'total'   => $total,
        'page'    => $page,
        'pages'   => $pages,
        'actions' => $actions,
        'users'   => $users,
    ];
}
