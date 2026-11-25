<?php
/**
 * Instructor — Class Rosters & Manual Student Enrollment
 *
 * Allows faculty to:
 * 1. View enrolled students for each of their assigned courses.
 * 2. Add individual students manually via a form.
 * 3. Remove (unenroll) students from a class.
 *
 * Follows Donezo light design system and WCAG 2.2 AA standards.
 */

ob_start();
require_once __DIR__ . '/../includes/permissions.php';
require_role(['instructor']);

$pdo = db_connect();
$instructor = get_current_instructor($pdo);
$inst_id = (int)$instructor['instructor_id'];

// 1. Fetch all assigned classes for dropdown selector
$stmt = $pdo->prepare(
    'SELECT c.class_id, s.subject_code, s.subject_name, c.school_year, c.school_semester,
            (SELECT COUNT(*) FROM student_classes sc WHERE sc.class_id = c.class_id) AS enrolled_count
     FROM classes c
     JOIN subjects s ON c.subject_id = s.subject_id
     WHERE c.instructor_id = ?
     ORDER BY c.school_year DESC, c.school_semester DESC, s.subject_code ASC'
);
$stmt->execute([$inst_id]);
$my_classes = $stmt->fetchAll();

// Determine active class
$class_id = (int)($_GET['class_id'] ?? ($my_classes[0]['class_id'] ?? 0));
$class_info = null;

if ($class_id > 0) {
    if (!instructor_owns_class($pdo, $class_id)) {
        set_flash('danger', 'Access denied to this class.');
        header('Location: students.php');
        exit;
    }
    $stmt = $pdo->prepare(
        'SELECT c.*, s.subject_code, s.subject_name
         FROM classes c
         JOIN subjects s ON c.subject_id = s.subject_id
         WHERE c.class_id = ? AND c.instructor_id = ?'
    );
    $stmt->execute([$class_id, $inst_id]);
    $class_info = $stmt->fetch();
    if (!$class_info) {
        $class_id = 0;
    }
}

// ═══════════════════════════════════════════════════════════
// POST ACTION HANDLERS
// ═══════════════════════════════════════════════════════════

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $class_id > 0) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // ─── ACTION A: Manual Single Student Enrollment ─────────
    if ($action === 'manual_enroll') {
        $s_num  = trim($_POST['student_number'] ?? '');
        $f_name = trim($_POST['first_name'] ?? '');
        $m_name = trim($_POST['middle_name'] ?? '');
        $l_name = trim($_POST['last_name'] ?? '');
        $section = trim($_POST['yr_section'] ?? '1-A');
        $email  = trim($_POST['email'] ?? '');

        if ($s_num === '' || $f_name === '' || $l_name === '') {
            set_flash('danger', 'Student number, first name, and last name are required.');
        } else {
            try {
                $pdo->beginTransaction();

                // Check if student exists
                $stmt = $pdo->prepare('SELECT student_id, user_id FROM students WHERE student_number = ?');
                $stmt->execute([$s_num]);
                $existing = $stmt->fetch();

                if ($existing) {
                    $student_id = (int)$existing['student_id'];
                } else {
                    // Create user
                    $base_user = 's_' . preg_replace('/[^a-zA-Z0-9]/', '', $s_num);
                    if ($base_user === 's_') {
                        $base_user = 's_' . time();
                    }
                    $username = $base_user;
                    $suffix = 1;
                    $u_check = $pdo->prepare('SELECT user_id FROM users WHERE username = ?');
                    while (true) {
                        $u_check->execute([$username]);
                        if (!$u_check->fetch()) {
                            break;
                        }
                        $username = $base_user . '_' . $suffix++;
                    }

                    $pwd_hash = password_hash('password123', PASSWORD_DEFAULT);
                    $u_stmt = $pdo->prepare(
                        'INSERT INTO users (username, email, password_hash, role, account_status)
                         VALUES (?, ?, ?, "student", "active")'
                    );
                    $u_stmt->execute([$username, $email ?: null, $pwd_hash]);
                    $user_id = (int)$pdo->lastInsertId();

                    // Insert student
                    $s_stmt = $pdo->prepare(
                        'INSERT INTO students (user_id, student_number, first_name, middle_name, last_name, yr_section)
                         VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    $s_stmt->execute([$user_id, $s_num, $f_name, $m_name ?: null, $l_name, $section]);
                    $student_id = (int)$pdo->lastInsertId();
                }

                // Enroll into class
                $sc_stmt = $pdo->prepare(
                    'INSERT IGNORE INTO student_classes (student_id, class_id) VALUES (?, ?)'
                );
                $sc_stmt->execute([$student_id, $class_id]);
                $enrolled = ($sc_stmt->rowCount() > 0);

                if ($enrolled) {
                    // Audit log
                    $a_stmt = $pdo->prepare('INSERT INTO audit_logs (user_id, action, details) VALUES (?, ?, ?)');
                    $a_stmt->execute([
                        current_user()['user_id'],
                        'STUDENT_ENROLLED_MANUAL',
                        "Enrolled student #$s_num into class_id $class_id"
                    ]);
                    $pdo->commit();
                    set_flash('success', "Student {$f_name} {$l_name} ({$s_num}) enrolled successfully.");
                } else {
                    $pdo->commit();
                    set_flash('info', "Student {$f_name} {$l_name} ({$s_num}) is already enrolled in this class.");
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Enrollment error: ' . $e->getMessage());
                set_flash('danger', 'Failed to enroll student: ' . $e->getMessage());
            }
        }
        header("Location: students.php?class_id=$class_id");
        exit;
    }

    // ─── ACTION B: Remove Student Enrollment from this Class ──
    elseif ($action === 'unenroll') {
        $sc_id = (int)($_POST['student_class_id'] ?? 0);
        if ($sc_id > 0) {
            $stmt = $pdo->prepare('DELETE FROM student_classes WHERE student_class_id = ? AND class_id = ?');
            $stmt->execute([$sc_id, $class_id]);
            if ($stmt->rowCount() > 0) {
                $stmt_audit = $pdo->prepare('INSERT INTO audit_logs (user_id, action, details) VALUES (?, ?, ?)');
                $stmt_audit->execute([
                    current_user()['user_id'],
                    'STUDENT_UNENROLLED',
                    "Removed student_class_id $sc_id from class_id $class_id"
                ]);
                set_flash('info', 'Student removed from class enrollment.');
            }
        }
        header("Location: students.php?class_id=$class_id");
        exit;
    }
}

// Fetch currently enrolled students for active class
$enrolled_students = [];
if ($class_id > 0) {
    $stmt = $pdo->prepare(
        'SELECT sc.student_class_id, st.student_id, st.student_number, st.first_name, st.middle_name, st.last_name,
                st.yr_section, u.email, u.username
         FROM student_classes sc
         JOIN students st ON sc.student_id = st.student_id
         JOIN users u ON st.user_id = u.user_id
         WHERE sc.class_id = ?
         ORDER BY st.last_name ASC, st.first_name ASC'
    );
    $stmt->execute([$class_id]);
    $enrolled_students = $stmt->fetchAll();
}

$page_title = 'Class Rosters';
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header (Donezo Style) -->
<div class="page-header-row mb-3">
    <div>
        <h1 class="page-title">
            <i class="bi bi-person-lines-fill text-success me-1"></i>Class Rosters
        </h1>
        <p class="page-subtitle">Manage enrolled students and add new students manually.</p>
    </div>
    <div>
        <?php if ($class_info): ?>
            <span class="badge bg-secondary px-3 py-2">
                Course: <strong class="text-dark ms-1"><?php echo e($class_info['subject_code']); ?></strong>
            </span>
        <?php endif; ?>
    </div>
</div>

<!-- Class Selector Card -->
<div class="card mb-3">
    <div class="card-body p-3">
        <form method="GET" class="row g-2 align-items-center">
            <div class="col-md-9">
                <label class="form-label small text-muted mb-1">Select Course Section</label>
                <select name="class_id" class="form-select" onchange="this.form.submit()">
                    <option value="">— Choose a class —</option>
                    <?php foreach ($my_classes as $cls): ?>
                        <option value="<?php echo $cls['class_id']; ?>" <?php echo $cls['class_id'] == $class_id ? 'selected' : ''; ?>>
                            <?php echo e($cls['subject_code'] . ' — ' . $cls['subject_name'] . ' (' . $cls['school_year'] . ' ' . $cls['school_semester'] . ') — ' . $cls['enrolled_count'] . ' enrolled'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="button" class="btn btn-subtle w-100" data-modal-open="#manualAddModal" <?php echo $class_id === 0 ? 'disabled' : ''; ?>>
                    <i class="bi bi-person-plus text-success me-1"></i> Add Single Student
                </button>
            </div>
        </form>
    </div>
</div>

<?php if ($class_id > 0 && $class_info): ?>
    <!-- ═══════════════════════════════════════════════════════
         ENROLLED STUDENT ROSTER
         ═══════════════════════════════════════════════════════ -->
    <div class="card shadow-sm border-0 mb-4" id="classRosterCard">
        <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2">
                <span class="fw-bold text-dark"><i class="bi bi-list-check text-success me-1"></i>Enrolled Students</span>
                <span class="badge bg-secondary" data-count-for="enrolledStudentsTable"><?php echo count($enrolled_students); ?> students</span>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="input-group input-group-sm" style="max-width: 240px;">
                    <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control form-control-sm border-start-0" placeholder="Filter student..." data-table-search="enrolledStudentsTable">
                </div>
                <button type="button" class="btn btn-sm btn-subtle" data-fullscreen-target="#classRosterCard" aria-expanded="false" aria-label="View class roster in full screen" title="Full screen mode">
                    <i class="bi bi-arrows-fullscreen me-1" aria-hidden="true"></i>Full Screen
                </button>
                <a href="../api/export_roster.php?class_id=<?php echo $class_id; ?>" class="btn btn-sm btn-subtle text-success" title="Download Excel/CSV roster">
                    <i class="bi bi-file-earmark-arrow-down me-1"></i> Export Excel
                </a>
                <a href="grades.php?class_id=<?php echo $class_id; ?>" class="btn btn-sm btn-subtle">
                    <i class="bi bi-pencil-square text-primary me-1"></i> Grades
                </a>
                <a href="attendance.php?class_id=<?php echo $class_id; ?>" class="btn btn-sm btn-subtle">
                    <i class="bi bi-calendar-check text-success me-1"></i> Attendance
                </a>
            </div>
        </div>
        <div class="table-responsive table-responsive-sticky" style="max-height: 600px;">
            <table class="table table-hover align-middle mb-0" id="enrolledStudentsTable">
                <thead class="table-light">
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th>Student Number</th>
                        <th>Full Name</th>
                        <th>Year &amp; Section</th>
                        <th>Email</th>
                        <th class="text-center" style="width: 100px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($enrolled_students)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-5 text-muted">
                                <i class="bi bi-person-x fs-1 d-block mb-2 text-subtle"></i>
                                No students enrolled in this course section yet.<br>
                                Click <strong>Add Single Student</strong> to enroll students.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($enrolled_students as $idx => $st): ?>
                            <tr>
                                <td class="text-muted small"><?php echo $idx + 1; ?></td>
                                <td>
                                    <span class="font-monospace fw-bold text-dark"><?php echo e($st['student_number']); ?></span>
                                </td>
                                <td>
                                    <div class="fw-bold text-dark">
                                        <?php echo e($st['last_name'] . ', ' . $st['first_name'] . ($st['middle_name'] ? ' ' . $st['middle_name'] : '')); ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-secondary"><?php echo e($st['yr_section']); ?></span>
                                </td>
                                <td class="small text-muted">
                                    <?php echo e($st['email'] ?: 'No email set'); ?>
                                </td>
                                <td class="text-center">
                                    <form method="POST" onsubmit="return confirm('Remove student <?php echo e($st['first_name'] . ' ' . $st['last_name']); ?> from this class?');">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="unenroll">
                                        <input type="hidden" name="student_class_id" value="<?php echo $st['student_class_id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-subtle text-danger" title="Unenroll Student">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else: ?>
    <!-- No class selected state -->
    <div class="card shadow-sm border-0">
        <div class="card-body text-center py-5 text-muted">
            <i class="bi bi-arrow-up-circle fs-1 d-block mb-2 text-subtle"></i>
            Select a course section above to view and manage its enrolled students.
        </div>
    </div>
<?php endif; ?>

<!-- ═══════════════════════════════════════════════════════
     MANUAL ENROLLMENT MODAL
     ═══════════════════════════════════════════════════════ -->
<div class="modal" id="manualAddModal" role="dialog" aria-modal="true" aria-labelledby="manualAddModalTitle">
    <div class="modal-dialog">
        <form method="POST">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="manual_enroll">
            <div class="modal-header">
                <h5 class="modal-title" id="manualAddModalTitle">
                    <i class="bi bi-person-plus text-success me-2"></i>Add Student Manually
                </h5>
                <button type="button" class="btn-close" data-modal-close aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    <div class="col-md-12">
                        <label class="form-label small fw-semibold text-muted">Student Number <span class="text-danger">*</span></label>
                        <input type="text" name="student_number" class="form-control font-monospace" placeholder="e.g. 2023-00123" required>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">First Name <span class="text-danger">*</span></label>
                        <input type="text" name="first_name" class="form-control" placeholder="Juan" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Last Name <span class="text-danger">*</span></label>
                        <input type="text" name="last_name" class="form-control" placeholder="Dela Cruz" required>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Middle Name</label>
                        <input type="text" name="middle_name" class="form-control" placeholder="Santos">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Year &amp; Section</label>
                        <input type="text" name="yr_section" class="form-control" placeholder="e.g. BSCS 3-A" value="1-A">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold text-muted">Email Address (Optional)</label>
                    <input type="email" name="email" class="form-control" placeholder="juan.delacruz@school.edu">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-subtle" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-forest px-4">
                    <i class="bi bi-check-lg me-1"></i> Enroll Student
                </button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
