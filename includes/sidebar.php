<?php
/**
 * Sidebar Navigation
 *
 * Renders role-based and RBAC-filtered navigation links organized by section categories.
 * Highlights the active page with deep forest green pill active indicator and exposes
 * data-tour-id hooks on every navigation component for the interactive Quick Tour.
 */

$current_page = basename($_SERVER['PHP_SELF']);
$current_dir  = basename(dirname($_SERVER['PHP_SELF']));
$user = current_user();
$role = $user['role'] ?? '';

/**
 * Helper to determine if a nav link is active.
 */
function is_active(string $page, string $dir = ''): string {
    global $current_page, $current_dir;
    if ($dir && $current_dir !== $dir) return '';
    return ($current_page === $page) ? 'active' : '';
}
?>

<!-- Sidebar Overlay (mobile) -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- Sidebar -->
<nav class="sidebar" id="sidebar" data-tour-id="sidebar">
    <div class="nav flex-column gap-1" role="navigation" aria-label="Main">
        <?php if ($role === 'dean'): ?>
            <?php
            $can_dash   = has_admin_permission('view_dashboard');
            $can_stu    = has_admin_permission('view_students');
            $can_sub    = has_admin_permission('view_subjects');
            $can_cls    = has_admin_permission('view_classes');
            $can_inst   = has_admin_permission('view_instructors');
            $can_att    = has_admin_permission('view_attendance');
            $can_grd    = has_admin_permission('view_grades');
            $can_admins = has_admin_permission('manage_admins');
            ?>
            <!-- ═══ ADMIN NAV (DEAN / RBAC-FILTERED) ═══ -->
            <?php if ($can_dash): ?>
                <div class="sidebar-section-title">Admin Menu</div>
                <a class="nav-link <?php echo is_active('dashboard.php', 'dean'); ?>" href="<?php echo APP_BASE; ?>/dean/dashboard.php" data-tour-id="sidebar-dean-dashboard">
                    <i class="bi bi-grid-fill"></i><span>Dashboard</span>
                </a>
            <?php endif; ?>

            <?php if ($can_stu || $can_sub || $can_cls || $can_inst): ?>
                <div class="sidebar-section-title">Institutional Management</div>
                <?php if ($can_stu): ?>
                    <a class="nav-link <?php echo is_active('students.php', 'dean'); ?>" href="<?php echo APP_BASE; ?>/dean/students.php" data-tour-id="sidebar-dean-students">
                        <i class="bi bi-people"></i><span>Students</span>
                    </a>
                <?php endif; ?>
                <?php if ($can_sub): ?>
                    <a class="nav-link <?php echo is_active('subjects.php', 'dean'); ?>" href="<?php echo APP_BASE; ?>/dean/subjects.php" data-tour-id="sidebar-dean-subjects">
                        <i class="bi bi-book"></i><span>Subjects</span>
                    </a>
                <?php endif; ?>
                <?php if ($can_cls): ?>
                    <a class="nav-link <?php echo is_active('classes.php', 'dean'); ?>" href="<?php echo APP_BASE; ?>/dean/classes.php" data-tour-id="sidebar-dean-classes">
                        <i class="bi bi-building"></i><span>Classes</span>
                    </a>
                <?php endif; ?>
                <?php if ($can_inst): ?>
                    <a class="nav-link <?php echo is_active('instructors.php', 'dean') ?: is_active('instructor-records.php', 'dean'); ?>" href="<?php echo APP_BASE; ?>/dean/instructors.php" data-tour-id="sidebar-dean-instructors">
                        <i class="bi bi-person-badge"></i><span>Faculty</span>
                    </a>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($can_att || $can_grd): ?>
                <div class="sidebar-section-title">Oversight &amp; Reports</div>
                <?php if ($can_att): ?>
                    <a class="nav-link <?php echo is_active('attendance.php', 'dean'); ?>" href="<?php echo APP_BASE; ?>/dean/attendance.php" data-tour-id="sidebar-dean-attendance">
                        <i class="bi bi-calendar-check"></i><span>Attendance Logs</span>
                    </a>
                <?php endif; ?>
                <?php if ($can_grd): ?>
                    <a class="nav-link <?php echo is_active('grades.php', 'dean'); ?>" href="<?php echo APP_BASE; ?>/dean/grades.php" data-tour-id="sidebar-dean-grades">
                        <i class="bi bi-award"></i><span>Gradebook Audit</span>
                    </a>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($can_admins): ?>
                <div class="sidebar-section-title">Administration</div>
                <a class="nav-link <?php echo is_active('administrators.php', 'dean'); ?>" href="<?php echo APP_BASE; ?>/dean/administrators.php" data-tour-id="sidebar-dean-administrators">
                    <i class="bi bi-shield-lock"></i><span>System Administrator</span>
                </a>
            <?php endif; ?>

        <?php elseif ($role === 'instructor'): ?>
            <!-- ═══ FACULTY NAV (INSTRUCTOR) ═══ -->
            <div class="sidebar-section-title">Faculty Menu</div>
            <a class="nav-link <?php echo is_active('dashboard.php', 'instructor'); ?>" href="<?php echo APP_BASE; ?>/instructor/dashboard.php" data-tour-id="sidebar-inst-dashboard">
                <i class="bi bi-grid-fill"></i><span>Dashboard</span>
            </a>

            <div class="sidebar-section-title">Class Management</div>
            <a class="nav-link <?php echo is_active('classes.php', 'instructor'); ?>" href="<?php echo APP_BASE; ?>/instructor/classes.php" data-tour-id="sidebar-inst-classes">
                <i class="bi bi-building"></i><span>My Classes</span>
            </a>
            <a class="nav-link <?php echo is_active('students.php', 'instructor'); ?>" href="<?php echo APP_BASE; ?>/instructor/students.php" data-tour-id="sidebar-inst-students">
                <i class="bi bi-person-lines-fill"></i><span>Class Rosters</span>
            </a>
            <a class="nav-link <?php echo is_active('sessions.php', 'instructor'); ?>" href="<?php echo APP_BASE; ?>/instructor/sessions.php" data-tour-id="sidebar-inst-sessions">
                <i class="bi bi-calendar-event"></i><span>Class Sessions</span>
            </a>
            <a class="nav-link <?php echo is_active('attendance.php', 'instructor'); ?>" href="<?php echo APP_BASE; ?>/instructor/attendance.php" data-tour-id="sidebar-inst-attendance">
                <i class="bi bi-calendar-check"></i><span>Attendance Record</span>
            </a>

            <div class="sidebar-section-title">Grades &amp; Evaluation</div>
            <a class="nav-link <?php echo is_active('grading-components.php', 'instructor'); ?>" href="<?php echo APP_BASE; ?>/instructor/grading-components.php" data-tour-id="sidebar-inst-components">
                <i class="bi bi-sliders"></i><span>Grading Weights</span>
            </a>
            <a class="nav-link <?php echo is_active('grades.php', 'instructor'); ?>" href="<?php echo APP_BASE; ?>/instructor/grades.php" data-tour-id="sidebar-inst-grades">
                <i class="bi bi-pencil-square"></i><span>Enter Scores</span>
            </a>
            <a class="nav-link <?php echo is_active('finalize-grades.php', 'instructor'); ?>" href="<?php echo APP_BASE; ?>/instructor/finalize-grades.php" data-tour-id="sidebar-inst-finalize">
                <i class="bi bi-check-circle"></i><span>Finalize &amp; Lock</span>
            </a>
        <?php endif; ?>
    </div>
    <div class="sidebar-legal">
        &copy; <?php echo date('Y'); ?> BSE-SPMS. All rights reserved.
    </div>
</nav>
