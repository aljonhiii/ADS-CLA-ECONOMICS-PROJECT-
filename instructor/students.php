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

/**
 * Duplicate student/class pairs are an idempotent retry. Propagate other failures.
 */
function insert_class_enrollment(PDOStatement $stmt, int $student_id, int $class_id): bool {
    try {
        $stmt->execute([$student_id, $class_id]);
        return true;
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) !== 1062) {
            throw $e;
        }
        return false;
    }
}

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

    // ─── ACTION A: Manual Student Enrollment (Single or Multiple) ───
    if ($action === 'manual_enroll') {
        // Support both multi-student array `students[i][...]` and single-student fields
        $raw_students = $_POST['students'] ?? [];
        if (empty($raw_students) || !is_array($raw_students)) {
            $raw_students = [[
                'student_number' => $_POST['student_number'] ?? '',
                'first_name'     => $_POST['first_name'] ?? '',
                'middle_name'    => $_POST['middle_name'] ?? '',
                'last_name'      => $_POST['last_name'] ?? '',
                'yr_section'     => $_POST['yr_section'] ?? '1-A',
                'email'          => $_POST['email'] ?? '',
            ]];
        }

        $valid_entries = [];
        $incomplete_count = 0;
        foreach ($raw_students as $entry) {
            if (!is_array($entry)) continue;
            $s_num   = trim($entry['student_number'] ?? '');
            $f_name  = trim($entry['first_name'] ?? '');
            $m_name  = trim($entry['middle_name'] ?? '');
            $l_name  = trim($entry['last_name'] ?? '');
            $section = trim($entry['yr_section'] ?? '1-A') ?: '1-A';
            $email   = trim($entry['email'] ?? '');

            if ($s_num === '' && $f_name === '' && $l_name === '') {
                continue; // Completely blank row
            }
            if ($s_num === '' || $f_name === '' || $l_name === '') {
                $incomplete_count++;
                continue;
            }
            $valid_entries[] = [
                'student_number' => $s_num,
                'first_name'     => $f_name,
                'middle_name'    => $m_name,
                'last_name'      => $l_name,
                'yr_section'     => $section,
                'email'          => $email,
            ];
        }

        if (empty($valid_entries)) {
            set_flash('danger', 'Please fill in Student Number, First Name, and Last Name for at least one student.');
        } else {
            try {
                $pdo->beginTransaction();

                $stmt_find = $pdo->prepare('SELECT student_id, user_id FROM students WHERE student_number = ?');
                $u_check   = $pdo->prepare('SELECT user_id FROM users WHERE username = ?');
                $u_stmt    = $pdo->prepare(
                    'INSERT INTO users (username, email, password_hash, role, account_status)
                     VALUES (?, ?, ?, "student", "active")'
                );
                $s_stmt    = $pdo->prepare(
                    'INSERT INTO students (user_id, student_number, first_name, middle_name, last_name, yr_section)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $sc_stmt   = $pdo->prepare('INSERT INTO student_classes (student_id, class_id) VALUES (?, ?)');
                $a_stmt    = $pdo->prepare('INSERT INTO audit_logs (user_id, action, details) VALUES (?, ?, ?)');
                $pwd_hash  = password_hash('password123', PASSWORD_DEFAULT);

                $enrolled_count = 0;
                $already_count  = 0;

                foreach ($valid_entries as $st) {
                    $stmt_find->execute([$st['student_number']]);
                    $existing = $stmt_find->fetch();

                    if ($existing) {
                        $student_id = (int)$existing['student_id'];
                    } else {
                        $base_user = 's_' . preg_replace('/[^a-zA-Z0-9]/', '', $st['student_number']);
                        if ($base_user === 's_') {
                            $base_user = 's_' . time();
                        }
                        $username = $base_user;
                        $suffix = 1;
                        while (true) {
                            $u_check->execute([$username]);
                            if (!$u_check->fetch()) {
                                break;
                            }
                            $username = $base_user . '_' . $suffix++;
                        }

                        $u_stmt->execute([$username, $st['email'] ?: null, $pwd_hash]);
                        $user_id = (int)$pdo->lastInsertId();

                        $s_stmt->execute([
                            $user_id,
                            $st['student_number'],
                            $st['first_name'],
                            $st['middle_name'] ?: null,
                            $st['last_name'],
                            $st['yr_section']
                        ]);
                        $student_id = (int)$pdo->lastInsertId();
                    }

                    if (insert_class_enrollment($sc_stmt, $student_id, $class_id)) {
                        $enrolled_count++;
                        $a_stmt->execute([
                            current_user()['user_id'],
                            'STUDENT_ENROLLED_MANUAL',
                            "Enrolled student #{$st['student_number']} into class_id $class_id"
                        ]);
                    } else {
                        $already_count++;
                    }
                }

                $pdo->commit();

                if ($enrolled_count > 0) {
                    $msg = "Enrolled {$enrolled_count} student(s) successfully.";
                    if ($already_count > 0) $msg .= " ({$already_count} already enrolled.)";
                    if ($incomplete_count > 0) $msg .= " ({$incomplete_count} incomplete row(s) skipped.)";
                    set_flash('success', $msg);
                } elseif ($already_count > 0) {
                    set_flash('info', "{$already_count} student(s) are already enrolled in this class.");
                } else {
                    set_flash('warning', 'No students were enrolled. Please check required fields.');
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Enrollment error: ' . $e->getMessage());
                set_flash('danger', 'Failed to enroll student(s).');
            }
        }
        header("Location: students.php?class_id=$class_id");
        exit;
    }

    // ─── ACTION B: Remove Student Enrollment from this Class ──
    elseif ($action === 'unenroll') {
        $sc_id = (int)($_POST['student_class_id'] ?? 0);
        try {
            $pdo->beginTransaction();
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
            $pdo->commit();
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Unenrollment failed: ' . $ex->getMessage());
            set_flash('danger', 'Unable to remove enrollment. Check whether it has attendance or grade records.');
        }
        header("Location: students.php?class_id=$class_id");
        exit;
    }
}

// Fetch currently enrolled students for active class
$enrolled_students = [];
if ($class_id > 0) {
    $stmt = $pdo->prepare(
        'SELECT st.student_class_id, st.student_id, st.student_number, st.first_name, st.middle_name, st.last_name,
                st.yr_section, u.email, u.username
         FROM v_class_roster st
         JOIN students s ON s.student_id = st.student_id
         JOIN users u ON u.user_id = s.user_id
         WHERE st.class_id = ?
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
                    <i class="bi bi-person-plus text-success me-1"></i> Add Students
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
     MANUAL ENROLLMENT MODAL (SINGLE OR MULTIPLE STUDENTS)
     ═══════════════════════════════════════════════════════ -->
<div class="modal" id="manualAddModal" role="dialog" aria-modal="true" aria-labelledby="manualAddModalTitle">
    <div class="modal-dialog" style="max-width: 720px;">
        <form method="POST" id="manualAddForm">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="manual_enroll">
            <div class="modal-header">
                <h5 class="modal-title" id="manualAddModalTitle">
                    <i class="bi bi-person-plus text-success me-2"></i>Add Students Manually
                </h5>
                <button type="button" class="btn-close" data-modal-close aria-label="Close"></button>
            </div>
            <div class="modal-body" style="max-height: 68vh; overflow-y: auto;">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-3 mb-3 rounded border bg-light">
                    <div>
                        <label for="studentRowCountInput" class="form-label small fw-bold text-dark mb-0">How many students to add?</label>
                        <div class="text-muted small">Enter a number (1–20) to generate student fields automatically.</div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <input type="number" id="studentRowCountInput" class="form-control form-control-sm text-center fw-bold" min="1" max="20" value="1" style="width: 80px;">
                        <button type="button" class="btn btn-sm btn-subtle" id="applyStudentCountBtn">
                            <i class="bi bi-plus-slash-minus me-1"></i>Set Fields
                        </button>
                    </div>
                </div>

                <div id="studentFieldsContainer" class="d-flex flex-column gap-3">
                    <!-- Dynamic student cards rendered here -->
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-subtle" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-forest px-4" id="manualEnrollSubmitBtn">
                    <i class="bi bi-check-lg me-1"></i> Enroll Student(s)
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const countInput = document.getElementById('studentRowCountInput');
    const applyBtn   = document.getElementById('applyStudentCountBtn');
    const container  = document.getElementById('studentFieldsContainer');
    const submitBtn  = document.getElementById('manualEnrollSubmitBtn');
    if (!countInput || !container) return;

    function snapshotCurrentValues() {
        const values = [];
        container.querySelectorAll('.student-entry-card').forEach(function (card) {
            values.push({
                student_number: card.querySelector('[data-field="student_number"]')?.value || '',
                first_name:     card.querySelector('[data-field="first_name"]')?.value || '',
                last_name:      card.querySelector('[data-field="last_name"]')?.value || '',
                middle_name:    card.querySelector('[data-field="middle_name"]')?.value || '',
                yr_section:     card.querySelector('[data-field="yr_section"]')?.value || '1-A',
                email:          card.querySelector('[data-field="email"]')?.value || ''
            });
        });
        return values;
    }

    function escapeAttr(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function renderStudentFields(targetCount) {
        let count = parseInt(targetCount, 10);
        if (isNaN(count) || count < 1) count = 1;
        if (count > 20) count = 20;
        countInput.value = count;

        const saved = snapshotCurrentValues();
        let html = '';

        for (let i = 0; i < count; i++) {
            const v = saved[i] || {
                student_number: '',
                first_name: '',
                last_name: '',
                middle_name: '',
                yr_section: '1-A',
                email: ''
            };
            html += `
                <div class="student-entry-card p-3 rounded border bg-white">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="badge bg-primary">Student #${i + 1}</span>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-muted mb-1">Student Number <span class="text-danger">*</span></label>
                            <input type="text" name="students[${i}][student_number]" data-field="student_number" value="${escapeAttr(v.student_number)}" class="form-control form-control-sm font-monospace" placeholder="e.g. 2023-00123" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-muted mb-1">First Name <span class="text-danger">*</span></label>
                            <input type="text" name="students[${i}][first_name]" data-field="first_name" value="${escapeAttr(v.first_name)}" class="form-control form-control-sm" placeholder="Juan" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-muted mb-1">Last Name <span class="text-danger">*</span></label>
                            <input type="text" name="students[${i}][last_name]" data-field="last_name" value="${escapeAttr(v.last_name)}" class="form-control form-control-sm" placeholder="Dela Cruz" required>
                        </div>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-muted mb-1">Middle Name</label>
                            <input type="text" name="students[${i}][middle_name]" data-field="middle_name" value="${escapeAttr(v.middle_name)}" class="form-control form-control-sm" placeholder="Santos">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-muted mb-1">Year &amp; Section</label>
                            <input type="text" name="students[${i}][yr_section]" data-field="yr_section" value="${escapeAttr(v.yr_section)}" class="form-control form-control-sm" placeholder="e.g. 1-A">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold text-muted mb-1">Email (Optional)</label>
                            <input type="email" name="students[${i}][email]" data-field="email" value="${escapeAttr(v.email)}" class="form-control form-control-sm" placeholder="juan@school.edu">
                        </div>
                    </div>
                </div>
            `;
        }

        container.innerHTML = html;
        if (submitBtn) {
            submitBtn.innerHTML = count > 1
                ? `<i class="bi bi-check-lg me-1"></i> Enroll ${count} Students`
                : `<i class="bi bi-check-lg me-1"></i> Enroll Student`;
        }
    }

    renderStudentFields(1);

    countInput.addEventListener('change', function () {
        renderStudentFields(this.value);
    });
    if (applyBtn) {
        applyBtn.addEventListener('click', function () {
            renderStudentFields(countInput.value);
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
