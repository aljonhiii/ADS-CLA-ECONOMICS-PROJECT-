<?php
/**
 * Dean — Subject Catalog & Subject Drill-Down
 *
 * Overview of curriculum subjects, code designations, offerings, and enrollment counts.
 * Clicking a subject displays all assigned professors/offerings and all enrolled students.
 * Donezo light design system.
 */

require_once __DIR__ . '/../includes/permissions.php';
require_admin_permission('view_subjects');

$pdo = db_connect();

$search = trim($_GET['search'] ?? '');
$subject_id = (int)($_GET['subject_id'] ?? 0);
$selected_subject = null;
$subject_not_found = false;
$subject_classes = [];
$subject_professors = [];
$subject_students = [];

if ($subject_id > 0) {
    $sub_stmt = $pdo->prepare('SELECT subject_id, subject_code, subject_name FROM subjects WHERE subject_id = ?');
    $sub_stmt->execute([$subject_id]);
    $selected_subject = $sub_stmt->fetch();

    if (!$selected_subject) {
        http_response_code(404);
        $subject_not_found = true;
    } else {
        // Fetch class offerings & assigned professors for this subject
        $cls_stmt = $pdo->prepare(
            'SELECT c.class_id, c.school_year, c.school_semester, c.passing_threshold,
                    i.instructor_id, i.first_name, i.last_name, i.department,
                    u.email AS instructor_email,
                    (SELECT COUNT(*) FROM student_classes sc WHERE sc.class_id = c.class_id) AS student_count,
                    (SELECT COUNT(*) FROM class_sessions cs WHERE cs.class_id = c.class_id) AS session_count
             FROM classes c
             JOIN instructors i ON c.instructor_id = i.instructor_id
             LEFT JOIN users u ON i.user_id = u.user_id
             WHERE c.subject_id = ?
             ORDER BY c.school_year DESC, c.school_semester ASC, i.last_name ASC, i.first_name ASC'
        );
        $cls_stmt->execute([$subject_id]);
        $subject_classes = $cls_stmt->fetchAll();

        foreach ($subject_classes as $cls) {
            $iid = (int)$cls['instructor_id'];
            if (!isset($subject_professors[$iid])) {
                $subject_professors[$iid] = [
                    'instructor_id' => $iid,
                    'first_name'    => $cls['first_name'],
                    'last_name'     => $cls['last_name'],
                    'department'    => $cls['department'],
                    'email'         => $cls['instructor_email'] ?? '',
                    'class_count'   => 0,
                    'student_count' => 0,
                ];
            }
            $subject_professors[$iid]['class_count']++;
            $subject_professors[$iid]['student_count'] += (int)$cls['student_count'];
        }

        // Fetch all enrolled students across all offerings of this subject
        $stu_stmt = $pdo->prepare(
            'SELECT s.student_id, s.student_number, s.first_name, s.middle_name, s.last_name, s.yr_section,
                    u.email AS student_email, u.account_status,
                    c.class_id, c.school_year, c.school_semester,
                    i.instructor_id, i.first_name AS prof_first_name, i.last_name AS prof_last_name
             FROM student_classes sc
             JOIN classes c ON sc.class_id = c.class_id
             JOIN students s ON sc.student_id = s.student_id
             LEFT JOIN users u ON s.user_id = u.user_id
             JOIN instructors i ON c.instructor_id = i.instructor_id
             WHERE c.subject_id = ?
             ORDER BY c.school_year DESC, c.school_semester ASC, s.last_name ASC, s.first_name ASC'
        );
        $stu_stmt->execute([$subject_id]);
        $subject_students = $stu_stmt->fetchAll();
    }
}

$subjects = [];
if (!$selected_subject) {
    $query = 'SELECT s.subject_id, s.subject_code, s.subject_name,
                     COUNT(DISTINCT c.class_id) AS total_classes,
                     COUNT(DISTINCT c.instructor_id) AS total_professors,
                     COUNT(DISTINCT sc.student_id) AS total_enrolled_students
              FROM subjects s
              LEFT JOIN classes c ON s.subject_id = c.subject_id
              LEFT JOIN student_classes sc ON c.class_id = sc.class_id
              WHERE 1=1';

    $params = [];

    if ($search !== '') {
        $query .= ' AND (s.subject_code LIKE ? OR s.subject_name LIKE ?)';
        $like = "%$search%";
        $params[] = $like;
        $params[] = $like;
    }

    $query .= ' GROUP BY s.subject_id ORDER BY s.subject_code ASC';

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $subjects = $stmt->fetchAll();
}

$page_title = $selected_subject
    ? $selected_subject['subject_code'] . ' — Subject Details'
    : 'Subject Catalog';
require_once __DIR__ . '/../includes/header.php';
?>

<?php if ($selected_subject): ?>
    <!-- Subject Drill-Down Header -->
    <div class="page-header-row">
        <div>
            <div class="mb-2">
                <a href="subjects.php" class="btn btn-sm btn-subtle">
                    <i class="bi bi-arrow-left me-1"></i>Back to Subject Catalog
                </a>
            </div>
            <h1 class="page-title">
                <span class="badge bg-primary font-monospace me-2 align-middle" style="font-size: 0.9rem;">
                    <?php echo e($selected_subject['subject_code']); ?>
                </span>
                <?php echo e($selected_subject['subject_name']); ?>
            </h1>
            <p class="page-subtitle">Assigned faculty members, active class sections, and all enrolled students for this subject.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <span class="badge bg-secondary px-3 py-2">
                Professors: <strong class="text-dark ms-1"><?php echo count($subject_professors); ?></strong>
            </span>
            <span class="badge bg-secondary px-3 py-2">
                Offerings: <strong class="text-dark ms-1"><?php echo count($subject_classes); ?></strong>
            </span>
            <span class="badge bg-primary px-3 py-2">
                Enrolled Students: <strong class="ms-1"><?php echo count($subject_students); ?></strong>
            </span>
        </div>
    </div>

    <!-- Assigned Professors & Class Offerings -->
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-person-badge-fill me-2 text-success"></i>Assigned Professor(s) &amp; Class Offerings</span>
            <span class="badge bg-secondary"><?php echo count($subject_classes); ?> Section(s)</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="subjectProfessorsTable">
                <thead>
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th>Professor</th>
                        <th>Department</th>
                        <th>Academic Term</th>
                        <th class="text-center">Students</th>
                        <th class="text-center">Sessions</th>
                        <th class="text-center">Audit Links</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($subject_classes)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">
                                <i class="bi bi-person-x fs-3 d-block mb-2 text-subtle"></i>
                                No professor or class offering is assigned to this subject yet.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($subject_classes as $idx => $cls): ?>
                            <tr>
                                <td class="text-muted small"><?php echo $idx + 1; ?></td>
                                <td>
                                    <div class="fw-bold text-dark">
                                        Prof. <?php echo e($cls['first_name'] . ' ' . $cls['last_name']); ?>
                                    </div>
                                    <?php if (!empty($cls['instructor_email'])): ?>
                                        <small class="text-muted"><?php echo e($cls['instructor_email']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border"><?php echo e($cls['department']); ?></span>
                                </td>
                                <td>
                                    <span class="badge bg-secondary">
                                        <?php echo e($cls['school_year'] . ' — ' . $cls['school_semester']); ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-primary"><?php echo (int)$cls['student_count']; ?> Students</span>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-secondary"><?php echo (int)$cls['session_count']; ?> Sessions</span>
                                </td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        <?php if (has_admin_permission('view_instructors')): ?>
                                            <a href="instructor-records.php?instructor_id=<?php echo (int)$cls['instructor_id']; ?>&amp;class_id=<?php echo (int)$cls['class_id']; ?>"
                                               class="btn btn-subtle btn-sm" title="Instructor Records">
                                                <i class="bi bi-folder2-open text-primary me-1"></i>Records
                                            </a>
                                        <?php endif; ?>
                                        <?php if (has_admin_permission('view_attendance')): ?>
                                            <a href="attendance.php?class_id=<?php echo (int)$cls['class_id']; ?>"
                                               class="btn btn-subtle btn-sm" title="Attendance Audit">
                                                <i class="bi bi-calendar-check text-success"></i>
                                            </a>
                                        <?php endif; ?>
                                        <?php if (has_admin_permission('view_grades')): ?>
                                            <a href="grades.php?class_id=<?php echo (int)$cls['class_id']; ?>"
                                               class="btn btn-subtle btn-sm" title="Grades Audit">
                                                <i class="bi bi-award text-dark"></i>
                                            </a>
                                        <?php endif; ?>
                                        <?php if (!has_admin_permission('view_instructors') && !has_admin_permission('view_attendance') && !has_admin_permission('view_grades')): ?>
                                            <span class="text-muted small">&mdash;</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Enrolled Students in Subject -->
    <div class="card" id="subjectStudentsCard">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span><i class="bi bi-people-fill me-2 text-success"></i>Enrolled Students in <?php echo e($selected_subject['subject_code']); ?></span>
            <div class="d-flex align-items-center gap-2">
                <div class="input-group input-group-sm" style="max-width: 260px;">
                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-search"></i></span>
                    <input type="text" data-table-search="subjectStudentsTable" class="form-control border-start-0 ps-0" placeholder="Filter students or prof...">
                </div>
                <span class="badge bg-secondary" data-count-for="subjectStudentsTable"><?php echo count($subject_students); ?> shown</span>
                <button type="button" class="btn btn-sm btn-subtle" data-fullscreen-target="#subjectStudentsCard" aria-expanded="false" title="View students in full screen">
                    <i class="bi bi-arrows-fullscreen me-1"></i>Full Screen
                </button>
            </div>
        </div>
        <div class="table-responsive table-responsive-sticky" style="max-height: 650px;">
            <table class="table table-hover align-middle mb-0" id="subjectStudentsTable">
                <thead>
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th>Student Number</th>
                        <th>Student Name</th>
                        <th class="text-center">Yr &amp; Sec</th>
                        <th>Email</th>
                        <th>Assigned Professor</th>
                        <th>Term</th>
                        <th class="text-center">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($subject_students)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="bi bi-people fs-2 d-block mb-2 text-subtle"></i>
                                No students are currently enrolled in this subject.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($subject_students as $idx => $stu):
                            $full_name = $stu['last_name'] . ', ' . $stu['first_name'] . ($stu['middle_name'] ? ' ' . $stu['middle_name'] : '');
                        ?>
                            <tr>
                                <td class="text-muted small"><?php echo $idx + 1; ?></td>
                                <td class="font-monospace fw-bold text-dark"><?php echo e($stu['student_number']); ?></td>
                                <td class="fw-semibold text-dark"><?php echo e($full_name); ?></td>
                                <td class="text-center">
                                    <span class="badge bg-light text-dark border"><?php echo e($stu['yr_section']); ?></span>
                                </td>
                                <td class="small text-muted"><?php echo e($stu['student_email'] ?: '—'); ?></td>
                                <td>
                                    <a href="instructor-records.php?instructor_id=<?php echo (int)$stu['instructor_id']; ?>&amp;class_id=<?php echo (int)$stu['class_id']; ?>"
                                       class="text-decoration-none fw-medium text-dark">
                                        Prof. <?php echo e($stu['prof_first_name'] . ' ' . $stu['prof_last_name']); ?>
                                    </a>
                                </td>
                                <td>
                                    <span class="badge bg-secondary">
                                        <?php echo e($stu['school_year'] . ' ' . $stu['school_semester']); ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <?php if (($stu['account_status'] ?? 'active') === 'active'): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary"><?php echo e(ucfirst($stu['account_status'] ?? 'Inactive')); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php else: ?>
    <!-- Page Header (Donezo Style) -->
    <div class="page-header-row">
        <div>
            <h1 class="page-title">
                <i class="bi bi-book text-success me-1"></i>Subject Catalog
            </h1>
            <p class="page-subtitle">Click any subject to inspect its assigned professors and complete list of enrolled students.</p>
        </div>
        <div>
            <span class="badge bg-secondary px-3 py-2">
                Total Subjects: <strong class="text-dark ms-1"><?php echo count($subjects); ?></strong>
            </span>
        </div>
    </div>

    <?php if ($subject_not_found): ?>
        <div class="alert alert-warning d-flex align-items-center justify-content-between mb-4">
            <div>
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                The requested subject could not be found. Select a valid subject from the catalog below.
            </div>
            <a href="subjects.php" class="btn btn-sm btn-subtle ms-3">Reset</a>
        </div>
    <?php endif; ?>

    <!-- Search Form Card -->
    <div class="card mb-4">
        <div class="card-body p-3">
            <form method="GET" action="subjects.php" class="row g-2">
                <div class="col-md-9">
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0 text-muted">
                            <i class="bi bi-search"></i>
                        </span>
                        <input type="text" name="search" class="form-control border-start-0 ps-0" placeholder="Search subject code or title..." value="<?php echo e($search); ?>">
                    </div>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-forest flex-grow-1">
                        <i class="bi bi-search me-1"></i> Search
                    </button>
                    <?php if ($search !== ''): ?>
                        <a href="subjects.php" class="btn btn-subtle">Reset</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Subjects Table (Clean Light Data Table) -->
    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="deanSubjectsTable">
                <thead>
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th>Subject Code</th>
                        <th>Subject Title</th>
                        <th class="text-center">Professors</th>
                        <th class="text-center">Class Offerings</th>
                        <th class="text-center">Total Students Enrolled</th>
                        <th class="text-end" style="width: 170px;">Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($subjects)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="bi bi-journal-x fs-2 d-block mb-2 text-subtle"></i>
                                No subjects found matching your query.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($subjects as $idx => $sub):
                            $detail_url = 'subjects.php?subject_id=' . (int)$sub['subject_id'];
                        ?>
                            <tr class="subject-clickable-row" data-row-href="<?php echo $detail_url; ?>" style="cursor: pointer;">
                                <td class="text-muted small"><?php echo $idx + 1; ?></td>
                                <td>
                                    <a href="<?php echo $detail_url; ?>" class="text-decoration-none">
                                        <span class="badge bg-primary fs-6 px-3 py-1 font-monospace">
                                            <?php echo e($sub['subject_code']); ?>
                                        </span>
                                    </a>
                                </td>
                                <td>
                                    <a href="<?php echo $detail_url; ?>" class="fw-bold text-dark text-decoration-none d-block">
                                        <?php echo e($sub['subject_name']); ?>
                                    </a>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-light text-dark border">
                                        <?php echo (int)$sub['total_professors']; ?> Prof<?php echo (int)$sub['total_professors'] === 1 ? '' : 's'; ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-secondary">
                                        <?php echo (int)$sub['total_classes']; ?> Offering<?php echo (int)$sub['total_classes'] === 1 ? '' : 's'; ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-primary">
                                        <?php echo (int)$sub['total_enrolled_students']; ?> Student<?php echo (int)$sub['total_enrolled_students'] === 1 ? '' : 's'; ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a href="<?php echo $detail_url; ?>" class="btn btn-sm btn-subtle">
                                        <i class="bi bi-people me-1 text-success"></i>View Roster
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
    document.querySelectorAll('.subject-clickable-row[data-row-href]').forEach(function (row) {
        row.addEventListener('click', function (e) {
            if (e.target.closest('a, button, input, select')) return;
            window.location.href = this.getAttribute('data-row-href');
        });
    });
    </script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
