<?php
require_once __DIR__ . '/../includes/permissions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function records_error(int $status, string $message): void {
    http_response_code($status);
    echo json_encode(['error' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    records_error(405, 'Use GET.');
}
$user = current_user();
if (!$user) {
    records_error(401, 'Login required.');
}
if (!in_array($user['role'], ['dean', 'instructor'], true)) {
    records_error(403, 'Access denied.');
}

$resource = $_GET['resource'] ?? '';
if (!is_string($resource)) {
    records_error(400, 'Invalid resource.');
}
$pdo = db_connect();
$args = [];
$dean = $user['role'] === 'dean';
// Fixed projections keep credentials, contact details and notification text private.
$directory = [
    'students' => ['view_students', 'SELECT student_id, first_name, last_name, yr_section FROM students ORDER BY student_id'],
    'instructors' => ['view_instructors', 'SELECT instructor_id, first_name, last_name, department, total_classes
        FROM instructors JOIN v_faculty_teaching_workload USING (instructor_id) ORDER BY instructor_id'],
    'admins' => ['manage_admins', "SELECT user_id, username, role, account_status, is_full_access
        FROM users JOIN admin_profiles USING (user_id) WHERE role = 'dean' ORDER BY user_id"],
    'permissions' => ['manage_admins', 'SELECT permission_key, label, category FROM admin_permissions ORDER BY permission_id'],
    'grants' => ['manage_admins', 'SELECT u.user_id, u.username, ap.permission_key FROM user_admin_permissions g
        JOIN users u ON u.user_id = g.user_id JOIN admin_permissions ap ON ap.permission_id = g.permission_id
        JOIN admin_profiles p ON p.user_id = u.user_id ORDER BY u.user_id, ap.permission_key'],
];
$classQueries = [
    'roster' => 'SELECT class_id, student_class_id, student_id, first_name, last_name, yr_section
        FROM v_class_roster WHERE class_id = ? ORDER BY student_class_id',
    'sessions' => 'SELECT class_id, session_id, session_date FROM class_sessions WHERE class_id = ? ORDER BY session_id',
    'attendance' => 'SELECT sc.class_id, sc.student_class_id, cs.session_id, a.status
        FROM attendance a JOIN student_classes sc USING (student_class_id)
        JOIN class_sessions cs ON cs.session_id = a.session_id AND cs.class_id = sc.class_id
        WHERE sc.class_id = ? ORDER BY cs.session_id, sc.student_class_id',
    'components' => 'SELECT class_id, component_id, component_name, weight_percentage, maximum_score
        FROM grading_components WHERE class_id = ? ORDER BY component_id',
    'grades' => 'SELECT sc.class_id, sc.student_class_id, gc.component_id, g.score
        FROM grades g JOIN student_classes sc USING (student_class_id)
        JOIN grading_components gc ON gc.component_id = g.component_id AND gc.class_id = sc.class_id
        WHERE sc.class_id = ? ORDER BY sc.student_class_id, gc.component_id',
    'finals' => 'SELECT class_id, student_class_id, final_grade, final_status, finalized_at
        FROM v_student_final_grade_summary WHERE class_id = ? AND finalized_at IS NOT NULL ORDER BY student_class_id',
];

if ($resource === 'notifications') {
    $sql = 'SELECT notification_id, notification_type, is_read FROM notifications
            WHERE recipient_user_id = ? ORDER BY notification_id DESC';
    $args = [$user['user_id']];
} elseif (isset($directory[$resource])) {
    [$permission, $sql] = $directory[$resource];
    if (!has_admin_permission($permission, $pdo)) {
        records_error(403, 'Access denied.');
    }
} elseif ($resource === 'dashboard' && $dean) {
    if (!has_admin_permission('view_dashboard', $pdo)) {
        records_error(403, 'Access denied.');
    }
    $sql = 'SELECT (SELECT COUNT(*) FROM students) AS students,
                   (SELECT COUNT(*) FROM instructors) AS instructors, COUNT(*) AS classes FROM classes';
} elseif ($resource === 'dashboard' || $resource === 'classes') {
    if ($dean) {
        records_error(403, 'Instructor access required.');
    }
    $sql = $resource === 'dashboard'
        ? 'SELECT total_classes, total_students_taught, subjects_taught
           FROM v_faculty_teaching_workload JOIN instructors USING (instructor_id) WHERE user_id = ?'
        : 'SELECT class_id, subject_code, subject_name, student_count, session_count
           FROM v_class_enrollment_summary JOIN instructors USING (instructor_id) WHERE user_id = ? ORDER BY class_id';
    $args = [$user['user_id']];
} elseif (isset($classQueries[$resource])) {
    $classId = filter_var($_GET['class_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$classId) {
        records_error(400, 'Positive class_id required.');
    }
    if (!instructor_owns_class($pdo, $classId)) {
        records_error(403, 'Access denied.');
    }
    $sql = $classQueries[$resource];
    $args = [$classId];
} else {
    records_error(400, 'Unknown resource.');
}

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($args);
    echo json_encode(['resource' => $resource, 'data' => $stmt->fetchAll()], JSON_THROW_ON_ERROR);
} catch (PDOException | JsonException $e) {
    records_error(500, 'Unable to retrieve records.');
}
