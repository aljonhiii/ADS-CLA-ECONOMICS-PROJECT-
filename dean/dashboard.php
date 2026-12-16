<?php
/**
 * Dean — Executive Dashboard
 * 
 * High-level overview of institution metrics: total enrolled students,
 * active classes, faculty count, and campus-wide passing rates.
 * Styled in the Donezo executive dashboard visual system.
 */

$page_title = 'Admin Dashboard';
require_once __DIR__ . '/../includes/permissions.php';
require_admin_permission('view_dashboard');
require_once __DIR__ . '/../includes/header.php';

$pdo = db_connect();

// 1. Total Students
$stmt = $pdo->query('SELECT COUNT(*) FROM students');
$total_students = (int)$stmt->fetchColumn();

// 2. Total Faculty
$stmt = $pdo->query('SELECT COUNT(*) FROM instructors');
$total_instructors = (int)$stmt->fetchColumn();

// 3. Total Classes
$stmt = $pdo->query('SELECT COUNT(*) FROM classes');
$total_classes = (int)$stmt->fetchColumn();

// 4. Passing rate and separate unfinalized categories.
$grade_stats = $pdo->query(
    'SELECT COALESCE(SUM(passed_count), 0) AS passed,
            COALESCE(SUM(failed_count), 0) AS failed,
            COALESCE(SUM(pending_count), 0) AS pending,
            COALESCE(SUM(missing_count), 0) AS missing
     FROM v_class_academic_performance'
)->fetch();
$passed_count = (int)$grade_stats['passed'];
$failed_count = (int)$grade_stats['failed'];
$pending_count = (int)$grade_stats['pending'];
$missing_count = (int)$grade_stats['missing'];
$total_finalized = $passed_count + $failed_count;
$passing_rate = $total_finalized > 0 ? round($passed_count / $total_finalized * 100, 1) : null;

// 5. Recent Classes Overview
$stmt = $pdo->query(
    "SELECT c.class_id, c.subject_code, c.subject_name, c.school_year, c.school_semester,
            CONCAT(i.last_name, ', ', i.first_name) AS instructor_name,
            c.student_count, c.session_count
     FROM v_class_enrollment_summary c
     JOIN instructors i ON i.instructor_id = c.instructor_id
     ORDER BY c.school_year DESC, c.subject_code ASC, c.class_id ASC
     LIMIT 5"
);
$recent_classes = $stmt->fetchAll();
?>

<!-- Page Header (Donezo Style) -->
<div class="page-header-row" data-tour-id="dean-header">
    <div>
        <h1 class="page-title">
            <i class="bi bi-speedometer2 text-success me-1"></i>Executive Dashboard
        </h1>
        <p class="page-subtitle">Institutional overview of classes, faculty workload, enrollment numbers, and grade performance.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-primary px-3 py-2">
            <i class="bi bi-shield-check me-1"></i> Admin Oversight
        </span>
        <a href="<?php echo APP_BASE; ?>/dean/grades.php" class="btn btn-sm btn-forest">
            <i class="bi bi-award me-1"></i> Grade Reports
        </a>
    </div>
</div>

<!-- Key Stat Cards (Donezo Style: 1 Hero Forest Card + 3 Clean White Cards) -->
<div class="row g-3 mb-4" data-tour-id="dean-kpis">
    <!-- Hero Card: Total Students -->
    <div class="col-sm-6 col-xl-3">
        <a href="students.php" class="text-decoration-none d-block h-100">
            <div class="stat-card stat-card-hero">
                <div class="stat-card-header">
                    <span class="stat-card-title">TOTAL STUDENTS</span>
                    <span class="stat-card-arrow"><i class="bi bi-arrow-up-right"></i></span>
                </div>
                <div class="stat-card-value"><?php echo number_format($total_students); ?></div>
                <div class="stat-card-footer">
                    <span class="trend-pill up">↑ Active</span>
                    <span>Enrolled this academic year</span>
                </div>
            </div>
        </a>
    </div>

    <!-- Card 2: Faculty Members -->
    <div class="col-sm-6 col-xl-3">
        <a href="instructors.php" class="text-decoration-none d-block h-100">
            <div class="stat-card">
                <div class="stat-card-header">
                    <span class="stat-card-title">FACULTY MEMBERS</span>
                    <span class="stat-card-arrow"><i class="bi bi-arrow-up-right"></i></span>
                </div>
                <div class="stat-card-value"><?php echo number_format($total_instructors); ?></div>
                <div class="stat-card-footer">
                    <span class="trend-pill up">Teaching</span>
                    <span>Active instructors assigned</span>
                </div>
            </div>
        </a>
    </div>

    <!-- Card 3: Active Classes -->
    <div class="col-sm-6 col-xl-3">
        <a href="classes.php" class="text-decoration-none d-block h-100">
            <div class="stat-card">
                <div class="stat-card-header">
                    <span class="stat-card-title">ACTIVE CLASSES</span>
                    <span class="stat-card-arrow"><i class="bi bi-arrow-up-right"></i></span>
                </div>
                <div class="stat-card-value"><?php echo number_format($total_classes); ?></div>
                <div class="stat-card-footer">
                    <span class="trend-pill up">Offered</span>
                    <span>Class sections this term</span>
                </div>
            </div>
        </a>
    </div>

    <!-- Card 4: Campus Pass Rate -->
    <div class="col-sm-6 col-xl-3">
        <a href="grades.php" class="text-decoration-none d-block h-100">
            <div class="stat-card">
                <div class="stat-card-header">
                    <span class="stat-card-title">CAMPUS PASS RATE</span>
                    <span class="stat-card-arrow"><i class="bi bi-arrow-up-right"></i></span>
                </div>
                <div class="small text-muted"><?php echo $pending_count; ?> pending · <?php echo $missing_count; ?> missing</div>
                <div class="stat-card-value text-dark"><?php echo $passing_rate === null ? 'N/A' : $passing_rate . '%'; ?></div>
                <div class="stat-card-footer">
                    <span class="<?php echo ($passing_rate !== null && $passing_rate >= 75) ? 'trend-pill up' : 'trend-pill down'; ?>">
                        <?php echo $passing_rate === null ? 'No finalized grades' : ($passing_rate >= 75 ? '↑ High' : '↓ Low'); ?>
                    </span>
                    <span><?php echo $passed_count; ?> Passed / <?php echo $failed_count; ?> Failed</span>
                </div>
            </div>
        </a>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Grade Outcome Distribution -->
    <?php
        $total_outcomes = $passed_count + $failed_count + $pending_count;
        $pass_pct = $total_outcomes > 0 ? round(($passed_count / $total_outcomes) * 100, 1) : 0;
        $fail_pct = $total_outcomes > 0 ? round(($failed_count / $total_outcomes) * 100, 1) : 0;
        $pend_pct = $total_outcomes > 0 ? round(($pending_count / $total_outcomes) * 100, 1) : 0;
    ?>
    <div class="col-lg-7">
        <div class="card h-100" data-tour-id="dean-distribution">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-bar-chart-fill me-2 text-success"></i>Grade Outcome Distribution</span>
                <span class="badge bg-secondary"><?php echo number_format($total_outcomes); ?> Total Records</span>
            </div>
            <div class="card-body d-flex flex-column justify-content-center">
                <div class="progress mb-3" style="height: 14px; border-radius: 9999px; background: var(--bg-subtle); overflow: hidden;">
                    <?php if ($pass_pct > 0): ?>
                        <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo $pass_pct; ?>%" aria-valuenow="<?php echo $pass_pct; ?>" aria-valuemin="0" aria-valuemax="100" title="Passed: <?php echo $pass_pct; ?>%"></div>
                    <?php endif; ?>
                    <?php if ($fail_pct > 0): ?>
                        <div class="progress-bar bg-danger" role="progressbar" style="width: <?php echo $fail_pct; ?>%" aria-valuenow="<?php echo $fail_pct; ?>" aria-valuemin="0" aria-valuemax="100" title="Failed: <?php echo $fail_pct; ?>%"></div>
                    <?php endif; ?>
                    <?php if ($pend_pct > 0): ?>
                        <div class="progress-bar bg-warning" role="progressbar" style="width: <?php echo $pend_pct; ?>%" aria-valuenow="<?php echo $pend_pct; ?>" aria-valuemin="0" aria-valuemax="100" title="Pending: <?php echo $pend_pct; ?>%"></div>
                    <?php endif; ?>
                </div>
                <div class="row g-3 text-center">
                    <div class="col-4">
                        <div class="p-2 rounded-3" style="background: var(--success-bg);">
                            <div class="fw-bold fs-5" style="color: var(--success-text);"><?php echo number_format($passed_count); ?></div>
                            <div class="small fw-semibold" style="color: var(--success-text);">Passed (<?php echo $pass_pct; ?>%)</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 rounded-3" style="background: var(--danger-bg);">
                            <div class="fw-bold fs-5" style="color: var(--danger-text);"><?php echo number_format($failed_count); ?></div>
                            <div class="small fw-semibold" style="color: var(--danger-text);">Failed (<?php echo $fail_pct; ?>%)</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 rounded-3" style="background: var(--warning-bg);">
                            <div class="fw-bold fs-5" style="color: var(--warning-text);"><?php echo number_format($pending_count); ?></div>
                            <div class="small fw-semibold" style="color: var(--warning-text);">Pending (<?php echo $pend_pct; ?>%)</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Oversight Actions -->
    <div class="col-lg-5">
        <div class="card h-100" data-tour-id="dean-quick-oversight">
            <div class="card-header">
                <span><i class="bi bi-lightning-charge-fill me-2 text-success"></i>Quick Oversight</span>
            </div>
            <div class="card-body d-grid gap-2">
                <?php if (has_admin_permission('view_classes')): ?>
                <a href="classes.php" class="btn btn-subtle justify-content-between">
                    <span><i class="bi bi-building me-2 text-success"></i>Manage Class Offerings</span>
                    <i class="bi bi-chevron-right small text-muted"></i>
                </a>
                <?php endif; ?>
                <?php if (has_admin_permission('view_instructors')): ?>
                <a href="instructors.php" class="btn btn-subtle justify-content-between">
                    <span><i class="bi bi-person-badge me-2 text-success"></i>Faculty &amp; Workload</span>
                    <i class="bi bi-chevron-right small text-muted"></i>
                </a>
                <?php endif; ?>
                <?php if (has_admin_permission('view_attendance')): ?>
                <a href="attendance.php" class="btn btn-subtle justify-content-between">
                    <span><i class="bi bi-calendar-check me-2 text-success"></i>Audit Attendance Logs</span>
                    <i class="bi bi-chevron-right small text-muted"></i>
                </a>
                <?php endif; ?>
                <?php if (has_admin_permission('view_grades')): ?>
                <a href="grades.php" class="btn btn-subtle justify-content-between">
                    <span><i class="bi bi-award me-2 text-success"></i>Gradebook Audit</span>
                    <i class="bi bi-chevron-right small text-muted"></i>
                </a>
                <?php endif; ?>
                <?php if (has_admin_permission('manage_admins')): ?>
                <a href="administrators.php" class="btn btn-subtle justify-content-between">
                    <span><i class="bi bi-shield-lock me-2 text-success"></i>System Administrator &amp; RBAC</span>
                    <i class="bi bi-chevron-right small text-muted"></i>
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Active Classes Summary Table (Clean Light Table) -->
    <div class="col-12">
        <div class="card" data-tour-id="dean-recent-classes">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-building me-2 text-success"></i>Active Class Offerings</span>
                <a href="classes.php" class="btn btn-sm btn-subtle">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Term</th>
                            <th>Instructor</th>
                            <th class="text-center">Students</th>
                            <th class="text-center">Sessions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recent_classes)): ?>
                            <tr><td colspan="5" class="text-center py-4 text-muted">No classes on record.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recent_classes as $rc): ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold text-dark"><?php echo e($rc['subject_code']); ?></div>
                                        <small class="text-muted"><?php echo e($rc['subject_name']); ?></small>
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary">
                                            <?php echo e($rc['school_year']); ?> <?php echo e($rc['school_semester']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="text-secondary fw-medium"><?php echo e($rc['instructor_name']); ?></span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-primary rounded-pill"><?php echo $rc['student_count']; ?></span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-secondary rounded-pill"><?php echo $rc['session_count']; ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
