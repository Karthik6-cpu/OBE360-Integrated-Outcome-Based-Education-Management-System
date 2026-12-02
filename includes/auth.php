<?php
declare(strict_types=1);

require_once __DIR__ . '/csrf.php';

/**
 * Map a role to its canonical portal dashboard path.
 */
function role_dashboard_path(string $role): string
{
    return match ($role) {
        'hod'       => 'hod/dashboard.php',
        'admin'     => 'admin/dashboard.php',
        'exam_cell' => 'exam_cell/dashboard.php',
        'faculty'   => 'faculty/dashboard.php',
        'student'   => 'student/dashboard.php',
        default     => 'login.php',
    };
}

/**
 * Return currently authenticated user payload from session or null.
 *
 * @return array<string, mixed>|null
 */
function current_user(): ?array
{
    start_secure_session();
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

/**
 * Authenticate a user by username or email + password.
 *
 * @return array{ok: bool, error?: string, user?: array<string, mixed>}
 */
function attempt_login(string $identifier, string $password): array
{
    start_secure_session();

    $trimmedId = trim($identifier);
    if ($trimmedId === '' || $password === '') {
        return ['ok' => false, 'error' => 'Username/email and password are required.'];
    }

    // Per-identifier session throttling (5 failed attempts -> 60s temporary cooldown)
    $throttleKey = strtolower($trimmedId);
    $attempts    = $_SESSION['login_attempts'][$throttleKey] ?? ['count' => 0, 'until' => 0];
    if (($attempts['until'] ?? 0) > time()) {
        $wait = max(1, (int) $attempts['until'] - time());
        return ['ok' => false, 'error' => "Too many failed sign-in attempts. Please wait {$wait} seconds and try again."];
    }

    $pdo  = db();
    $stmt = $pdo->prepare(
        'SELECT id, full_name, email, username, password_hash, role, department, roll_number, employee_id, semester, is_active
         FROM users
         WHERE (username = :id_user OR email = :id_email)
           AND deleted_at IS NULL
         LIMIT 1'
    );
    $stmt->execute([
        ':id_user'  => $trimmedId,
        ':id_email' => $trimmedId,
    ]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
        $attempts['count'] = (int) ($attempts['count'] ?? 0) + 1;
        if ($attempts['count'] >= 5) {
            $attempts['until'] = time() + 60;
            $attempts['count'] = 0;
        }
        $_SESSION['login_attempts'][$throttleKey] = $attempts;
        audit_log(
            'USER_LOGIN_FAILED',
            'users',
            $user ? (int) $user['id'] : null,
            null,
            ['identifier' => $trimmedId],
            null,
            $user ? (int) $user['id'] : null,
            $user['role'] ?? null
        );
        return ['ok' => false, 'error' => 'Invalid username/email or password.'];
    }

    unset($_SESSION['login_attempts'][$throttleKey]);

    if ((int) $user['is_active'] !== 1) {
        audit_log(
            'USER_LOGIN_BLOCKED_INACTIVE',
            'users',
            (int) $user['id'],
            null,
            ['username' => $user['username']],
            null,
            (int) $user['id'],
            (string) $user['role']
        );
        return ['ok' => false, 'error' => 'Your account is deactivated. Please contact the administrator.'];
    }

    // Regenerate session ID to prevent session fixation attacks
    session_regenerate_id(true);
    unset($_SESSION[CSRF_TOKEN_NAME]);
    $_SESSION['last_activity'] = time();
    $_SESSION['login_at']      = date('c');

    $sessionUser = [
        'id'          => (int) $user['id'],
        'full_name'   => (string) $user['full_name'],
        'email'       => (string) $user['email'],
        'username'    => (string) $user['username'],
        'role'        => (string) $user['role'],
        'department'  => (string) $user['department'],
        'roll_number' => $user['roll_number'] !== null ? (string) $user['roll_number'] : null,
        'employee_id' => $user['employee_id'] !== null ? (string) $user['employee_id'] : null,
        'semester'    => $user['semester'] !== null ? (int) $user['semester'] : null,
    ];
    $_SESSION['user'] = $sessionUser;

    // Rehash password automatically if algorithm/cost upgraded in PHP
    if (password_needs_rehash((string) $user['password_hash'], PASSWORD_BCRYPT)) {
        $newHash = password_hash($password, PASSWORD_BCRYPT);
        $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id')
            ->execute([':h' => $newHash, ':id' => (int) $user['id']]);
    }

    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id')
        ->execute([':id' => (int) $user['id']]);

    audit_log(
        'USER_LOGIN',
        'users',
        (int) $user['id'],
        null,
        ['username' => $sessionUser['username'], 'role' => $sessionUser['role']],
        null,
        (int) $user['id'],
        $sessionUser['role']
    );

    return ['ok' => true, 'user' => $sessionUser];
}

/**
 * Destroy session securely and record audit trail.
 */
function logout_user(): void
{
    start_secure_session();
    $user = $_SESSION['user'] ?? null;

    if (is_array($user) && isset($user['id'])) {
        audit_log(
            'USER_LOGOUT',
            'users',
            (int) $user['id'],
            null,
            ['username' => $user['username'] ?? ''],
            null,
            (int) $user['id'],
            (string) ($user['role'] ?? '')
        );
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

/**
 * Ensure request is authenticated and user remains active in database.
 *
 * @return array<string, mixed>
 */
function require_login(bool $isApi = false): array
{
    start_secure_session();
    $user = current_user();

    if ($user === null) {
        if ($isApi) {
            json_response(['ok' => false, 'error' => 'Authentication required.'], 401);
        }
        redirect('login.php');
    }

    // Verify user is still active and not soft-deleted
    try {
        $stmt = db()->prepare('SELECT is_active, role, deleted_at FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int) $user['id']]);
        $row = $stmt->fetch();

        if (!$row || (int) $row['is_active'] !== 1 || $row['deleted_at'] !== null) {
            logout_user();
            if ($isApi) {
                json_response(['ok' => false, 'error' => 'Account session is no longer active.'], 401);
            }
            redirect('login.php');
        }
        $user['role'] = (string) $row['role'];
        $_SESSION['user']['role'] = $user['role'];
    } catch (Throwable $e) {
        if ($isApi) {
            json_response(['ok' => false, 'error' => 'Service temporarily unavailable.'], 503);
        }
        render_error_page(503, 'Service Unavailable', 'Could not verify your session with the database.');
    }

    return $user;
}

/**
 * Enforce role-based access control on pages and APIs.
 *
 * @param string|array<int, string> $allowedRoles
 * @return array<string, mixed>
 */
function require_role(string|array $allowedRoles, bool $isApi = false): array
{
    $user    = require_login($isApi);
    $allowed = is_array($allowedRoles) ? $allowedRoles : [$allowedRoles];

    if (!in_array($user['role'], $allowed, true)) {
        audit_log(
            'UNAUTHORIZED_ACCESS_ATTEMPT',
            'route',
            null,
            null,
            [
                'uri'           => $_SERVER['REQUEST_URI'] ?? '',
                'required_role' => $allowed,
                'actual_role'   => $user['role'],
            ]
        );

        if ($isApi) {
            json_response([
                'ok'    => false,
                'error' => 'Forbidden: You do not have permission to access this resource.',
            ], 403);
        }

        render_error_page(
            403,
            'Access Denied',
            'You do not have permission to view this portal module with your current role (' . role_display_name((string) $user['role']) . ').',
            app_url(role_dashboard_path((string) $user['role']))
        );
    }

    return $user;
}

/**
 * Verify whether a user can read/write a specific course.
 */
function can_access_course(array $user, int $courseId, bool $writeRequired = false): bool
{
    $role = (string) $user['role'];
    if ($role === 'hod' || $role === 'admin') {
        return true;
    }

    $pdo = db();
    if ($role === 'exam_cell') {
        return !$writeRequired; // Exam cell reads courses/units/COs, never mutates course definitions
    }

    if ($role === 'faculty') {
        $stmt = $pdo->prepare('SELECT id FROM courses WHERE id = :cid AND faculty_id = :fid AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([':cid' => $courseId, ':fid' => (int) $user['id']]);
        return (bool) $stmt->fetch();
    }

    if ($role === 'student' && !$writeRequired) {
        $stmt = $pdo->prepare(
            "SELECT sc.id FROM student_courses sc
             INNER JOIN courses c ON c.id = sc.course_id
             WHERE sc.course_id = :cid AND sc.student_id = :sid AND sc.status = 'enrolled' AND c.deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute([':cid' => $courseId, ':sid' => (int) $user['id']]);
        return (bool) $stmt->fetch();
    }

    return false;
}

/**
 * Enforce course-level ownership guard.
 */
function require_course_access(int $courseId, bool $isApi = false, bool $writeRequired = false): array
{
    $user = require_login($isApi);
    if (!can_access_course($user, $courseId, $writeRequired)) {
        audit_log('UNAUTHORIZED_COURSE_ACCESS', 'courses', $courseId, null, ['write' => $writeRequired]);
        if ($isApi) {
            json_response(['ok' => false, 'error' => 'Forbidden: You are not authorized for this course.'], 403);
        }
        render_error_page(403, 'Course Access Denied', 'You are not authorized to access this course.', app_url(role_dashboard_path((string) $user['role'])));
    }
    return $user;
}

/**
 * Prevent students from accessing another student's records.
 */
function require_student_scope(int $targetStudentId, bool $isApi = false): array
{
    $user = require_login($isApi);
    if ($user['role'] === 'student' && (int) $user['id'] !== $targetStudentId) {
        audit_log('CROSS_STUDENT_ACCESS_BLOCKED', 'users', $targetStudentId);
        if ($isApi) {
            json_response(['ok' => false, 'error' => 'Forbidden: You may only access your own academic records.'], 403);
        }
        render_error_page(403, 'Access Denied', 'You are not permitted to view another student\'s academic records.', app_url('student/dashboard.php'));
    }
    return $user;
}
