<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc !== 2) {
    fwrite(STDERR, "Usage: php tests/assert_api_state.php <private fixture.json>\n");
    exit(1);
}

$fixture = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
if (!preg_match('/^ads_qa_[a-f0-9]{10}$/D', $fixture['DB_NAME'] ?? '')
    || !preg_match('/^ads_app_[a-f0-9]{10}$/D', $fixture['DB_USER'] ?? '')) {
    throw new RuntimeException('Expected an isolated fixture schema and account.');
}
foreach ($fixture as $key => $value) {
    if (str_starts_with($key, 'DB_')) {
        putenv("$key=$value");
    }
}
require dirname(__DIR__) . '/config/database.php';
$pdo = db_connect();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $fixture['DB_NAME']) {
    throw new RuntimeException('Unexpected fixture schema.');
}

$checks = [
    ['updated profile', "SELECT COUNT(*) FROM users JOIN admin_profiles USING(user_id) WHERE username='qa_scoped' AND email='records@example.invalid' AND full_name='QA Records Officer' AND title='Records Lead' AND is_full_access=0", 1],
    ['replaced grants', "SELECT GROUP_CONCAT(permission_key ORDER BY permission_key)='view_dashboard,view_instructors' FROM users JOIN user_admin_permissions USING(user_id) JOIN admin_permissions USING(permission_id) WHERE username='qa_scoped'", 1],
    ['delegated manager remains scoped', "SELECT COUNT(*) FROM users JOIN admin_profiles USING(user_id) JOIN user_admin_permissions USING(user_id) JOIN admin_permissions USING(permission_id) WHERE username='qa_manager' AND is_full_access=0 AND permission_key='manage_admins'", 1],
    ['sole active full admin', "SELECT COUNT(*) FROM users JOIN admin_profiles USING(user_id) WHERE role='dean' AND account_status='active' AND is_full_access=1", 1],
    ['original dean unchanged', "SELECT COUNT(*) FROM users JOIN admin_profiles USING(user_id) WHERE user_id=1 AND username='dean' AND role='dean' AND account_status='active' AND full_name='College Dean' AND is_full_access=1", 1],
    ['profile update audit and actor', "SELECT COUNT(*) FROM audit_logs WHERE user_id=1 AND action='ADMIN_ACCOUNT_UPDATED' AND details LIKE '%qa_scoped%QA Records Officer%view_dashboard%view_instructors%'", 1],
    ['no extra successful admin mutations', "SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'ADMIN_ACCOUNT_%'", 5],
    ['class weight total', "SELECT SUM(weight_percentage)=100 FROM grading_components WHERE class_id=1", 1],
    ['form component persisted', "SELECT COUNT(*) FROM grading_components WHERE class_id=1 AND component_name='Form Component' AND weight_percentage=5", 1],
    ['status audit', "SELECT COUNT(*) FROM audit_logs WHERE action='ADMIN_ACCOUNT_STATUS' AND details LIKE '%qa_scoped%'", 2],
    ['attendance audit', "SELECT COUNT(DISTINCT action) FROM audit_logs WHERE action IN ('ATTENDANCE_EDIT_UNLOCKED','ATTENDANCE_UPDATED') AND details LIKE '%session_id=3%'", 2],
    ['override audit', "SELECT COUNT(*) FROM audit_logs WHERE action='FINALIZE_GRADES' AND details LIKE '%1 manual actual grades%'", 1],
    ['admin created audit', "SELECT COUNT(*) FROM audit_logs WHERE action='ADMIN_ACCOUNT_CREATED' AND details LIKE '%qa_scoped%'", 1],
    ['self protected', "SELECT COUNT(*) FROM users WHERE username='dean' AND account_status='active'", 1],
    ['attendance edited', "SELECT COUNT(*) FROM attendance WHERE student_class_id=1 AND session_id=3 AND status='Late'", 1],
    ['override locked', "SELECT COUNT(*) FROM final_grades WHERE student_class_id=1 AND final_grade=94 AND finalized_at IS NOT NULL", 1],
    ['grade matrix rollback', 'SELECT score FROM grades WHERE student_class_id = 1 AND component_id = 1', 90],
    ['finalization saved completed grade', "SELECT COUNT(*) FROM final_grades WHERE student_class_id = 1 AND status = 'Pass'", 1],
    ['finalization rollback after audit failure', 'SELECT COUNT(*) FROM final_grades fg JOIN student_classes sc USING (student_class_id) WHERE sc.class_id = 2', 0],
    ['bulk attendance rollback after second insert', 'SELECT COUNT(*) FROM attendance WHERE session_id = 4', 0],
    ['no cross-class attendance record', 'SELECT COUNT(*) FROM attendance a JOIN student_classes sc USING (student_class_id) JOIN class_sessions cs USING (session_id) WHERE sc.class_id <> cs.class_id', 0],
    ['notification for recorded absence', 'SELECT COUNT(*) FROM notifications n JOIN attendance a USING (attendance_id) WHERE a.session_id = 3 AND a.student_class_id = 1', 1],
    ['unenrollment persisted', 'SELECT COUNT(*) FROM student_classes WHERE student_class_id = 7', 0],
    ['manual enrollment persisted', "SELECT COUNT(*) FROM v_class_roster WHERE class_id = 1 AND student_number = '2099-8002'", 1],
    ['bulk enrollment persisted once', "SELECT COUNT(*) FROM v_class_roster WHERE class_id = 1 AND student_number = '2099-8001'", 1],
    ['second bulk row persisted', "SELECT COUNT(*) FROM v_class_roster WHERE class_id = 1 AND student_number = '2099-8004'", 1],
    ['class 2 attendance form persisted', "SELECT COUNT(*) FROM attendance WHERE session_id = 8 AND student_class_id = 5 AND status = 'Excused'", 1],
    ['instructor notifications marked read', "SELECT COUNT(*) FROM notifications n JOIN users u ON u.user_id = n.recipient_user_id WHERE u.username = 'prof_smith' AND n.is_read = 0", 0],
    ['dean notifications remain unread', "SELECT COUNT(*) > 0 FROM notifications n JOIN users u ON u.user_id = n.recipient_user_id WHERE u.role = 'dean' AND n.is_read = 0", 1],
    ['grade notifications sent', 'SELECT COUNT(*) > 0 FROM notifications WHERE recipient_user_id IS NOT NULL', 1],
    ['enrollment rollback removed new student profile', "SELECT COUNT(*) FROM students WHERE student_number = '2099-8003'", 0],
    ['enrollment rollback removed new account', "SELECT COUNT(*) FROM users WHERE username = 's_20998003'", 0],
    ['foreign component unchanged', 'SELECT weight_percentage FROM grading_components WHERE component_id = 5', 30],
    ['recorded session protected', 'SELECT COUNT(*) FROM class_sessions WHERE session_id = 1', 1],
];
$failures = 0;
foreach ($checks as [$name, $query, $expected]) {
    $actual = (int)$pdo->query($query)->fetchColumn();
    $passed = $actual === $expected;
    $failures += (int)!$passed;
    printf("%s %s (expected %d, actual %d)\n", $passed ? 'PASS' : 'FAIL', $name, $expected, $actual);
}
exit($failures > 0 ? 1 : 0);
