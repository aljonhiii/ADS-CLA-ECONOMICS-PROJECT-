<?php
/**
 * Permissions & Security Helper
 * 
 * Role-based authorization guards, ownership verification,
 * CSRF token management, and XSS output escaping.
 */

require_once __DIR__ . '/auth.php';

/**
 * Require the current user to have one of the specified roles.
 * Terminates with 403 if unauthorized.
 *
 * @param array $allowed_roles Array of allowed role strings (e.g., ['dean', 'instructor']).
 */
function require_role(array $allowed_roles): void {
    require_login();
    $user = current_user();
    if ($user['role'] === 'student') {
        logout();
        set_flash('danger', 'Access restricted: Only Faculty and Admin accounts can access the academic portal.');
        header('Location: ' . APP_BASE . '/auth/login.php');
        exit;
    }
    if (!in_array($user['role'], $allowed_roles, true)) {
        http_response_code(403);
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>403 — Access Denied</title>'
           . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">'
           . '<link href="' . APP_BASE . '/assets/css/style.css" rel="stylesheet">'
           . '</head><body class="d-flex align-items-center justify-content-center min-vh-100" style="background-color: var(--bg-canvas);">'
           . '<div class="card p-5 text-center shadow-md border-0" style="max-width: 440px; border-radius: var(--radius-xl);">'
           . '<div class="brand-icon-emblem mx-auto mb-3" style="width: 54px; height: 54px; font-size: 1.5rem;"><i class="bi bi-shield-lock-fill"></i></div>'
           . '<h1 class="h3 fw-bold mb-2">Access Denied</h1>'
           . '<p class="text-muted small mb-4">You do not have the required permissions to view this academic page.</p>'
           . '<a href="' . APP_BASE . '/" class="btn btn-forest py-2 px-4 mx-auto">Return to Dashboard</a>'
           . '</div></body></html>';
        exit;
    }
}

/**
 * Verify that the current instructor owns the given class.
 *
 * @param PDO $pdo Database connection.
 * @param int $class_id The class ID to verify.
 * @return bool True if the instructor owns this class.
 */
function instructor_owns_class(PDO $pdo, int $class_id): bool {
    $user = current_user();
    if ($user['role'] !== 'instructor') {
        return false;
    }
    $stmt = $pdo->prepare(
        'SELECT c.class_id FROM classes c
         JOIN instructors i ON c.instructor_id = i.instructor_id
         WHERE c.class_id = ? AND i.user_id = ?'
    );
    $stmt->execute([$class_id, $user['user_id']]);
    return (bool) $stmt->fetch();
}

/**
 * Verify that the current student owns the given student_class enrollment.
 *
 * @param PDO $pdo Database connection.
 * @param int $student_class_id The enrollment ID.
 * @return bool True if the student owns this enrollment.
 */
function student_owns_enrollment(PDO $pdo, int $student_class_id): bool {
    $user = current_user();
    if ($user['role'] !== 'student') {
        return false;
    }
    $stmt = $pdo->prepare(
        'SELECT sc.student_class_id FROM student_classes sc
         JOIN students s ON sc.student_id = s.student_id
         WHERE sc.student_class_id = ? AND s.user_id = ?'
    );
    $stmt->execute([$student_class_id, $user['user_id']]);
    return (bool) $stmt->fetch();
}

/**
 * Get the student record for the currently logged-in student.
 *
 * @param PDO $pdo Database connection.
 * @return array|null Student record or null.
 */
function get_current_student(PDO $pdo): ?array {
    $user = current_user();
    if (!$user || $user['role'] !== 'student') return null;
    $stmt = $pdo->prepare('SELECT * FROM students WHERE user_id = ?');
    $stmt->execute([$user['user_id']]);
    return $stmt->fetch() ?: null;
}

/**
 * Get the instructor record for the currently logged-in instructor.
 *
 * @param PDO $pdo Database connection.
 * @return array|null Instructor record or null.
 */
function get_current_instructor(PDO $pdo): ?array {
    $user = current_user();
    if (!$user || $user['role'] !== 'instructor') return null;
    $stmt = $pdo->prepare('SELECT * FROM instructors WHERE user_id = ?');
    $stmt->execute([$user['user_id']]);
    return $stmt->fetch() ?: null;
}

// ─── Admin RBAC (Role-Based Access Control) ───────────────────

/**
 * Return the static per-request cache reference for admin RBAC lookups.
 */
function &_admin_rbac_cache(): array {
    static $cache = [];
    return $cache;
}

/**
 * Clear the in-request admin RBAC cache (e.g. after updating permissions).
 */
function clear_admin_access_cache(?int $user_id = null): void {
    $cache = &_admin_rbac_cache();
    if ($user_id === null) {
        $cache = [];
    } else {
        unset($cache[$user_id]);
    }
}

/**
 * Fetch the normalized RBAC profile and granted permission keys for a Dean/Admin user.
 * Always reads live from database (cached once per request) so revocations take effect immediately.
 */
function get_admin_access_profile(?PDO $pdo = null, ?int $user_id = null): array {
    $user = current_user();
    if ($user_id === null) {
        if (!$user || $user['role'] !== 'dean') {
            return ['is_full_access' => false, 'permissions' => [], 'full_name' => '', 'title' => ''];
        }
        $user_id = (int)$user['user_id'];
    }

    $cache = &_admin_rbac_cache();
    if (isset($cache[$user_id])) {
        return $cache[$user_id];
    }

    $pdo = $pdo ?: db_connect();
    try {
        $stmt = $pdo->prepare('SELECT full_name, title, is_full_access FROM admin_profiles WHERE user_id = ?');
        $stmt->execute([$user_id]);
        $profile = $stmt->fetch();

        if (!$profile) {
            // Backward compatibility: legacy dean user with no admin_profiles row defaults to full access
            $u_stmt = $pdo->prepare('SELECT username, role FROM users WHERE user_id = ?');
            $u_stmt->execute([$user_id]);
            $u_row = $u_stmt->fetch();
            if ($u_row && $u_row['role'] === 'dean') {
                $all_keys = $pdo->query('SELECT permission_key FROM admin_permissions ORDER BY permission_id ASC')->fetchAll(PDO::FETCH_COLUMN);
                $cache[$user_id] = [
                    'is_full_access' => true,
                    'permissions'    => $all_keys,
                    'full_name'      => $u_row['username'],
                    'title'          => 'System Administrator',
                ];
                return $cache[$user_id];
            }
            $cache[$user_id] = ['is_full_access' => false, 'permissions' => [], 'full_name' => '', 'title' => ''];
            return $cache[$user_id];
        }

        if ((int)$profile['is_full_access'] === 1) {
            $all_keys = $pdo->query('SELECT permission_key FROM admin_permissions ORDER BY permission_id ASC')->fetchAll(PDO::FETCH_COLUMN);
            $cache[$user_id] = [
                'is_full_access' => true,
                'permissions'    => $all_keys,
                'full_name'      => (string)$profile['full_name'],
                'title'          => (string)($profile['title'] ?? ''),
            ];
            return $cache[$user_id];
        }

        $p_stmt = $pdo->prepare(
            'SELECT ap.permission_key
             FROM user_admin_permissions uap
             JOIN admin_permissions ap ON uap.permission_id = ap.permission_id
             WHERE uap.user_id = ?'
        );
        $p_stmt->execute([$user_id]);
        $keys = $p_stmt->fetchAll(PDO::FETCH_COLUMN);

        // Managing faculty implies viewing faculty & records
        if (in_array('manage_instructors', $keys, true) && !in_array('view_instructors', $keys, true)) {
            $keys[] = 'view_instructors';
        }

        $cache[$user_id] = [
            'is_full_access' => false,
            'permissions'    => array_values(array_unique($keys)),
            'full_name'      => (string)$profile['full_name'],
            'title'          => (string)($profile['title'] ?? ''),
        ];
        return $cache[$user_id];
    } catch (PDOException $e) {
        // Fallback if RBAC tables are not yet migrated
        $is_dean = ($user && $user['role'] === 'dean');
        return [
            'is_full_access' => $is_dean,
            'permissions'    => [],
            'full_name'      => $user['name'] ?? 'Admin',
            'title'          => 'Administrator',
        ];
    }
}

/**
 * Check whether the currently logged-in Dean/Admin has a specific RBAC permission.
 */
function has_admin_permission(string $permission_key, ?PDO $pdo = null): bool {
    $user = current_user();
    if (!$user || $user['role'] !== 'dean') {
        return false;
    }
    $profile = get_admin_access_profile($pdo, (int)$user['user_id']);
    return $profile['is_full_access'] || in_array($permission_key, $profile['permissions'], true);
}

/**
 * Check whether the currently logged-in Dean/Admin has unrestricted Full Access.
 */
function is_full_access_admin(?PDO $pdo = null): bool {
    $user = current_user();
    if (!$user || $user['role'] !== 'dean') {
        return false;
    }
    return get_admin_access_profile($pdo, (int)$user['user_id'])['is_full_access'];
}

/**
 * Resolve the first Dean page the current admin user is permitted to open.
 */
function first_permitted_dean_url(?PDO $pdo = null): string {
    $routes = [
        'view_dashboard'     => APP_BASE . '/dean/dashboard.php',
        'view_students'      => APP_BASE . '/dean/students.php',
        'view_subjects'      => APP_BASE . '/dean/subjects.php',
        'view_classes'       => APP_BASE . '/dean/classes.php',
        'view_instructors'   => APP_BASE . '/dean/instructors.php',
        'manage_instructors' => APP_BASE . '/dean/instructors.php',
        'view_attendance'    => APP_BASE . '/dean/attendance.php',
        'view_grades'        => APP_BASE . '/dean/grades.php',
        'manage_admins'      => APP_BASE . '/dean/administrators.php',
    ];
    foreach ($routes as $perm => $url) {
        if (has_admin_permission($perm, $pdo)) {
            return $url;
        }
    }
    return APP_BASE . '/auth/logout.php';
}

/**
 * Enforce that the current user is an active Dean/Admin holding the required RBAC permission.
 * Terminates with HTTP 403 if the permission is not granted.
 */
function require_admin_permission(string $permission_key, ?PDO $pdo = null): void {
    require_role(['dean']);
    if (!has_admin_permission($permission_key, $pdo)) {
        http_response_code(403);
        $fallback_url = first_permitted_dean_url($pdo);
        $btn_label = ($fallback_url === APP_BASE . '/auth/logout.php') ? 'Sign Out' : 'Return to Permitted Workspace';
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>403 — Insufficient Permissions</title>'
           . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">'
           . '<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">'
           . '<link href="' . APP_BASE . '/assets/css/style.css" rel="stylesheet">'
           . '</head><body class="d-flex align-items-center justify-content-center min-vh-100" style="background-color: var(--bg-canvas);">'
           . '<div class="card p-5 text-center shadow-md border-0" style="max-width: 460px; border-radius: var(--radius-xl);">'
           . '<div class="brand-icon-emblem mx-auto mb-3" style="width: 54px; height: 54px; font-size: 1.5rem;"><i class="bi bi-shield-exclamation"></i></div>'
           . '<h1 class="h3 fw-bold mb-2">Permission Required</h1>'
           . '<p class="text-muted small mb-4">Your administrator account does not have the <code>' . e($permission_key) . '</code> permission assigned under RBAC policy. Contact a Full-Access System Administrator if you require access.</p>'
           . '<a href="' . e($fallback_url) . '" class="btn btn-forest py-2 px-4 mx-auto">' . e($btn_label) . '</a>'
           . '</div></body></html>';
        exit;
    }
}

// ─── CSRF Protection ──────────────────────────────────────────

/**
 * Generate or retrieve the current CSRF token.
 *
 * @return string The CSRF token.
 */
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Output a hidden CSRF input field for use in forms.
 *
 * @return string HTML hidden input element.
 */
function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

/**
 * Verify the CSRF token from a POST request.
 * Terminates with 403 on failure.
 */
function verify_csrf(): void {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    
    // Check php://input if JSON body
    if (empty($token)) {
        $raw = file_get_contents('php://input');
        if (!empty($raw)) {
            $json = json_decode($raw, true);
            if (is_array($json) && isset($json['csrf_token'])) {
                $token = $json['csrf_token'];
            }
        }
    }

    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        $is_ajax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
                || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
                || !empty($_SERVER['HTTP_X_CSRF_TOKEN']);
        
        if ($is_ajax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'CSRF token validation failed.']);
        } else {
            die('CSRF token validation failed. Please refresh the page and try again.');
        }
        exit;
    }
}

// ─── Output Escaping ──────────────────────────────────────────

/**
 * Escape a string for safe HTML output (prevents XSS).
 *
 * @param mixed $value The value to escape.
 * @return string The escaped string.
 */
function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// ─── Flash Messages ──────────────────────────────────────────

/**
 * Set a flash message to display on the next page load.
 *
 * @param string $type    Message type ('success', 'danger', 'warning', 'info').
 * @param string $message The message text.
 */
function set_flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/**
 * Get and clear the flash message.
 *
 * @return array|null Flash message array or null.
 */
function get_flash(): ?array {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}
