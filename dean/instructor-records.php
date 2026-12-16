<?php
/**
 * Dean — Read-only Instructor Records
 *
 * Displays student grades and attendance logs for an instructor's classes,
 * with full-screen preview for each table and date filtering on attendance logs.
 */

require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/grading_scale.php';
require_admin_permission('view_instructors');

$pdo = db_connect();
$instructor_id = (int)($_GET['instructor_id'] ?? 0);
$class_id = (int)($_GET['class_id'] ?? 0);
$att_date = trim($_GET['att_date'] ?? '');
$date_from = trim($_GET['date_from'] ?? '');
$date_to = trim($_GET['date_to'] ?? '');

$is_valid_ymd = static function (string $val): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
        return false;
    }
    [$y, $m, $d] = array_map('intval', explode('-', $val));
    return checkdate($m, $d, $y);
};

if ($att_date !== '' && !$is_valid_ymd($att_date)) {
    $att_date = '';
}
if ($date_from !== '' && !$is_valid_ymd($date_from)) {
    $date_from = '';
}
if ($date_to !== '' && !$is_valid_ymd($date_to)) {
    $date_to = '';
}

$profile_stmt = $pdo->prepare(
    'SELECT i.instructor_id, i.first_name, i.middle_name, i.last_name, i.department,
            u.username, u.email, u.account_status
     FROM instructors i
     JOIN users u ON i.user_id = u.user_id
     WHERE i.instructor_id = ? AND u.role = "instructor"'
);
$profile_stmt->execute([$instructor_id]);
$instructor = $profile_stmt->fetch();

$page_title = 'Instructor Records';
if (!$instructor) {
    http_response_code(404);
    require_once __DIR__ . '/../includes/header.php';
    ?>
    <div class="alert alert-warning" role="alert">Instructor record not found.</div>
    <a class="btn btn-subtle" href="instructors.php">Back to Faculty</a>
    <?php
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

$classes_stmt = $pdo->prepare(
    'SELECT c.class_id, c.school_year, c.school_semester, c.passing_threshold,
            s.subject_code, s.subject_name
     FROM classes c
     JOIN subjects s ON c.subject_id = s.subject_id
     WHERE c.instructor_id = ?
     ORDER BY c.school_year DESC, c.school_semester DESC, s.subject_code ASC'
);
$classes_stmt->execute([$instructor_id]);
$classes = $classes_stmt->fetchAll();

if ($class_id === 0 && !empty($classes)) {
    $class_id = (int)$classes[0]['class_id'];
}

$selected_class = null;
foreach ($classes as $class) {
    if ((int)$class['class_id'] === $class_id) {
        $selected_class = $class;
        break;
    }
}

if ($class_id > 0 && !$selected_class) {
    http_response_code(404);
}

$components = [];
$students = [];
$attendance_records = [];
$session_dates_by_month = [];
$valid_session_dates = [];
$grade_map = [];
$session_count = 0;

if ($selected_class) {
    $component_stmt = $pdo->prepare(
        'SELECT component_id, component_name, weight_percentage, maximum_score
         FROM grading_components WHERE class_id = ? ORDER BY component_id ASC'
    );
    $component_stmt->execute([$class_id]);
    $components = $component_stmt->fetchAll();

    $student_stmt = $pdo->prepare(
        'SELECT sc.student_class_id, st.student_id, st.student_number,
                st.first_name, st.middle_name, st.last_name, st.yr_section,
                fg.final_grade, fg.status AS final_status, fg.finalized_at,
                COALESCE(att.record_count, 0) AS attendance_count,
                COALESCE(att.present_count, 0) AS present_count,
                COALESCE(att.late_count, 0) AS late_count,
                COALESCE(att.absent_count, 0) AS absent_count,
                COALESCE(att.excused_count, 0) AS excused_count
         FROM student_classes sc
         JOIN students st ON sc.student_id = st.student_id
         LEFT JOIN final_grades fg ON sc.student_class_id = fg.student_class_id
         LEFT JOIN (
             SELECT sc2.student_class_id,
                    COUNT(a.attendance_id) AS record_count,
                    SUM(CASE WHEN a.status = "Present" THEN 1 ELSE 0 END) AS present_count,
                    SUM(CASE WHEN a.status = "Late" THEN 1 ELSE 0 END) AS late_count,
                    SUM(CASE WHEN a.status = "Absent" THEN 1 ELSE 0 END) AS absent_count,
                    SUM(CASE WHEN a.status = "Excused" THEN 1 ELSE 0 END) AS excused_count
             FROM student_classes sc2
             LEFT JOIN class_sessions cs ON cs.class_id = sc2.class_id
             LEFT JOIN attendance a ON a.student_class_id = sc2.student_class_id AND a.session_id = cs.session_id
             WHERE sc2.class_id = ?
             GROUP BY sc2.student_class_id
         ) att ON att.student_class_id = sc.student_class_id
         WHERE sc.class_id = ?
         ORDER BY st.last_name ASC, st.first_name ASC'
    );
    $student_stmt->execute([$class_id, $class_id]);
    $students = $student_stmt->fetchAll();

    if (!empty($students)) {
        $student_class_ids = array_column($students, 'student_class_id');
        $placeholders = implode(',', array_fill(0, count($student_class_ids), '?'));
        $grade_stmt = $pdo->prepare(
            "SELECT g.student_class_id, g.component_id, g.score
             FROM grades g
             JOIN student_classes sc ON g.student_class_id = sc.student_class_id
             WHERE sc.class_id = ? AND g.student_class_id IN ($placeholders)"
        );
        $grade_stmt->execute(array_merge([$class_id], $student_class_ids));
        foreach ($grade_stmt->fetchAll() as $grade) {
            $grade_map[$grade['student_class_id']][$grade['component_id']] = (float)$grade['score'];
        }
    }

    // Available session dates for this class (grouped by month)
    $dates_stmt = $pdo->prepare(
        'SELECT DISTINCT cs.session_date
         FROM class_sessions cs
         WHERE cs.class_id = ? AND cs.session_date IS NOT NULL AND cs.session_date <> "0000-00-00"
         ORDER BY cs.session_date DESC'
    );
    $dates_stmt->execute([$class_id]);
    foreach ($dates_stmt->fetchAll(PDO::FETCH_COLUMN) as $sd) {
        $ts = strtotime($sd);
        if ($ts === false) continue;
        $session_dates_by_month[date('F Y', $ts)][] = $sd;
        $valid_session_dates[] = $sd;
    }
    if ($att_date !== '' && !in_array($att_date, $valid_session_dates, true)) {
        $att_date = '';
    }

    $attendance_sql =
        'SELECT a.status, a.recorded_at, cs.session_date, cs.start_time, cs.end_time, cs.session_time,
                st.student_number, st.first_name, st.middle_name, st.last_name, st.yr_section
         FROM attendance a
         JOIN class_sessions cs ON a.session_id = cs.session_id
         JOIN student_classes sc ON a.student_class_id = sc.student_class_id
         JOIN students st ON sc.student_id = st.student_id
         WHERE sc.class_id = ? AND cs.class_id = ?';
    $attendance_params = [$class_id, $class_id];

    if ($att_date !== '') {
        $attendance_sql .= ' AND cs.session_date = ?';
        $attendance_params[] = $att_date;
    }
    if ($date_from !== '') {
        $attendance_sql .= ' AND cs.session_date >= ?';
        $attendance_params[] = $date_from;
    }
    if ($date_to !== '') {
        $attendance_sql .= ' AND cs.session_date <= ?';
        $attendance_params[] = $date_to;
    }

    $attendance_sql .= ' ORDER BY cs.session_date DESC, st.last_name ASC, st.first_name ASC';
    $attendance_stmt = $pdo->prepare($attendance_sql);
    $attendance_stmt->execute($attendance_params);
    $attendance_records = $attendance_stmt->fetchAll();

    $session_stmt = $pdo->prepare('SELECT COUNT(*) FROM class_sessions WHERE class_id = ?');
    $session_stmt->execute([$class_id]);
    $session_count = (int)$session_stmt->fetchColumn();
}

$has_date_filter = ($att_date !== '' || $date_from !== '' || $date_to !== '');
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header-row">
    <div>
        <a href="instructors.php" class="small text-muted text-decoration-none">&larr; Faculty &amp; Instructors</a>
        <h1 class="page-title mt-2"><?php echo e($instructor['last_name'] . ', ' . $instructor['first_name'] . ' ' . ($instructor['middle_name'] ?? '')); ?></h1>
        <p class="page-subtitle">
            <?php echo e($instructor['department']); ?>
            <span class="mx-1">&bull;</span>
            @<?php echo e($instructor['username']); ?>
            <span class="mx-1">&bull;</span>
            <?php echo $instructor['account_status'] === 'active' ? 'Active account' : 'Inactive account'; ?>
        </p>
    </div>
    <span class="badge bg-secondary px-3 py-2"><?php echo count($classes); ?> assigned classes</span>
</div>

<?php if ($class_id > 0 && !$selected_class): ?>
    <div class="alert alert-warning" role="alert">That class is not assigned to this professor.</div>
<?php elseif (empty($classes)): ?>
    <div class="card">
        <div class="card-body py-5 text-center text-muted">No class records are assigned to this professor.</div>
    </div>
<?php else: ?>
    <div class="card mb-4">
        <div class="card-body p-3">
            <form method="GET" action="instructor-records.php" class="row g-2 align-items-center">
                <input type="hidden" name="instructor_id" value="<?php echo $instructor_id; ?>">
                <div class="col-md-3">
                    <label class="form-label small text-muted mb-1" for="recordClassSelect">Class records</label>
                </div>
                <div class="col-md-9">
                    <select class="form-select" name="class_id" id="recordClassSelect" onchange="this.form.submit()">
                        <?php foreach ($classes as $class): ?>
                            <option value="<?php echo (int)$class['class_id']; ?>" <?php echo (int)$class['class_id'] === $class_id ? 'selected' : ''; ?>>
                                <?php echo e($class['subject_code'] . ' - ' . $class['subject_name'] . ' (' . $class['school_year'] . ' ' . $class['school_semester'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>
    </div>

    <?php if ($selected_class): ?>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
                <h2 class="h5 mb-1"><?php echo e($selected_class['subject_code'] . ' - ' . $selected_class['subject_name']); ?></h2>
                <div class="small text-muted">
                    <?php echo e($selected_class['school_year'] . ' ' . $selected_class['school_semester']); ?>
                    <span class="mx-1">&bull;</span>
                    <?php echo count($students); ?> students
                    <span class="mx-1">&bull;</span>
                    <?php echo $session_count; ?> sessions
                    <span class="mx-1">&bull;</span>
                    Passing threshold <?php echo number_format((float)$selected_class['passing_threshold'], 1); ?>%
                </div>
            </div>
            <span class="badge bg-light text-secondary border">Read-only records</span>
        </div>

        <!-- Table 1: Student Grades (with Full Screen Preview) -->
        <section class="mb-4" aria-labelledby="gradeRecordsHeading">
            <div class="card" id="instructorGradesRecordsCard">
                <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <h2 class="h6 mb-0 fw-bold" id="gradeRecordsHeading">
                            <i class="bi bi-award text-success me-1"></i>Student Grades
                        </h2>
                        <span class="badge bg-secondary"><?php echo count($components); ?> components</span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <div class="input-group input-group-sm" style="max-width: 220px;">
                            <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control border-start-0 ps-0" placeholder="Filter student..." data-table-search="instructorGradesTable">
                        </div>
                        <button type="button"
                                class="btn btn-subtle btn-sm"
                                data-fullscreen-target="#instructorGradesRecordsCard"
                                data-fullscreen-mode="viewport"
                                aria-expanded="false"
                                aria-label="View student grades in full screen"
                                title="View full screen">
                            <i class="bi bi-arrows-fullscreen me-1" aria-hidden="true"></i>Full Screen
                        </button>
                    </div>
                </div>
                <div class="table-responsive table-responsive-sticky">
                    <table class="table table-hover align-middle mb-0" id="instructorGradesTable">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Year &amp; Section</th>
                                <?php foreach ($components as $component): ?>
                                    <th class="text-center">
                                        <?php echo e($component['component_name']); ?>
                                        <small class="d-block text-muted fw-normal"><?php echo number_format((float)$component['weight_percentage'], 1); ?>% / max <?php echo number_format((float)$component['maximum_score'], 2); ?></small>
                                    </th>
                                <?php endforeach; ?>
                                <th class="text-center">Attendance</th>
                                <th class="text-center">College Grade</th>
                                <th class="text-center">Status</th>
                                <th>Finalized</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($students)): ?>
                                <tr><td colspan="<?php echo count($components) + 6; ?>" class="text-center py-4 text-muted">No students are enrolled in this class.</td></tr>
                            <?php else: ?>
                                <?php foreach ($students as $student): ?>
                                    <?php
                                    $student_class_id = (int)$student['student_class_id'];
                                    $attendance_count = (int)$student['attendance_count'];
                                    $attendance_rate = $attendance_count > 0
                                        ? round(((int)$student['present_count'] + (int)$student['late_count']) / $attendance_count * 100, 1)
                                        : null;
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold"><?php echo e($student['last_name'] . ', ' . $student['first_name'] . ' ' . ($student['middle_name'] ?? '')); ?></div>
                                            <small class="text-muted"><?php echo e($student['student_number']); ?></small>
                                        </td>
                                        <td><?php echo e($student['yr_section']); ?></td>
                                        <?php foreach ($components as $component): ?>
                                            <?php $score = $grade_map[$student_class_id][$component['component_id']] ?? null; ?>
                                            <td class="text-center"><?php echo $score === null ? '<span class="text-muted">&mdash;</span>' : number_format((float)$score, 2); ?></td>
                                        <?php endforeach; ?>
                                        <td class="text-center">
                                            <?php echo $attendance_rate === null ? '&mdash;' : number_format($attendance_rate, 1) . '%'; ?>
                                            <small class="d-block text-muted"><?php echo (int)$student['present_count']; ?>P / <?php echo (int)$student['late_count']; ?>L / <?php echo (int)$student['absent_count']; ?>A / <?php echo (int)$student['excused_count']; ?>E</small>
                                        </td>
                                        <td class="text-center">
                                            <?php
                                                $college_grade = college_grade_from_percentage($student['final_grade'] !== null ? (float)$student['final_grade'] : null, $student['final_status']);
                                                $grade_color_cls = ($college_grade === 'N/A')
                                                    ? 'text-muted'
                                                    : ($student['final_status'] === 'Fail' ? 'text-danger' : 'text-success');
                                            ?>
                                            <span class="fw-bold <?php echo $grade_color_cls; ?>"><?php echo e($college_grade); ?></span>
                                            <?php if ($student['final_grade'] !== null && $college_grade !== 'N/A'): ?>
                                                <small class="d-block text-muted"><?php echo number_format((float)$student['final_grade'], 2); ?>%</small>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center"><?php echo e($student['final_status'] ?: 'Not finalized'); ?></td>
                                        <td class="small text-muted"><?php echo empty($student['finalized_at']) ? '&mdash;' : e(date('M j, Y', strtotime($student['finalized_at']))); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- Table 2: Attendance Log (with Date Filtering & Full Screen Preview) -->
        <section id="attendanceRecordsSection" aria-labelledby="attendanceRecordsHeading">
            <div class="card" id="instructorAttendanceRecordsCard">
                <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <h2 class="h6 mb-0 fw-bold" id="attendanceRecordsHeading">
                            <i class="bi bi-calendar-check text-success me-1"></i>Attendance Log
                        </h2>
                        <span class="badge bg-secondary" data-count-for="instructorAttendanceTable">
                            <?php echo count($attendance_records); ?> recorded entries
                        </span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <div class="input-group input-group-sm" style="max-width: 220px;">
                            <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" id="instructorAttendanceSearchInput" class="form-control border-start-0 ps-0" placeholder="Filter student/status..." data-table-search="instructorAttendanceTable">
                        </div>
                        <button type="button"
                                class="btn btn-subtle btn-sm"
                                data-fullscreen-target="#instructorAttendanceRecordsCard"
                                data-fullscreen-mode="viewport"
                                aria-expanded="false"
                                aria-label="View attendance log in full screen"
                                title="View full screen">
                            <i class="bi bi-arrows-fullscreen me-1" aria-hidden="true"></i>Full Screen
                        </button>
                    </div>
                </div>

                <!-- Date Filtering Bar for Attendance Log (In-Place AJAX so Full Screen stays active) -->
                <div class="p-3 border-bottom bg-light records-fullscreen-toolbar">
                    <form method="GET" action="instructor-records.php#attendanceRecordsSection" class="row g-2 align-items-end" id="instructorAttendanceDateFilterForm">
                        <input type="hidden" name="instructor_id" value="<?php echo $instructor_id; ?>">
                        <input type="hidden" name="class_id" value="<?php echo $class_id; ?>">
                        <div class="col-md-4">
                            <label for="instAttDateSelect" class="form-label small text-muted mb-1">Specific Session Date</label>
                            <select name="att_date" id="instAttDateSelect" class="form-select form-select-sm">
                                <option value="">All session dates</option>
                                <?php foreach ($session_dates_by_month as $month_label => $month_dates): ?>
                                    <optgroup label="<?php echo e($month_label); ?>">
                                        <?php foreach ($month_dates as $sd): ?>
                                            <option value="<?php echo e($sd); ?>" <?php echo $att_date === $sd ? 'selected' : ''; ?>>
                                                <?php echo date('M d, Y', strtotime($sd)); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label for="instAttDateFrom" class="form-label small text-muted mb-1">From Date</label>
                            <input type="date" name="date_from" id="instAttDateFrom" class="form-control form-control-sm" value="<?php echo e($date_from); ?>">
                        </div>
                        <div class="col-6 col-md-3">
                            <label for="instAttDateTo" class="form-label small text-muted mb-1">To Date</label>
                            <input type="date" name="date_to" id="instAttDateTo" class="form-control form-control-sm" value="<?php echo e($date_to); ?>">
                        </div>
                        <div class="col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn-forest btn-sm flex-grow-1" id="instAttFilterSubmitBtn">
                                <i class="bi bi-funnel me-1"></i>Filter
                            </button>
                            <a href="instructor-records.php?instructor_id=<?php echo $instructor_id; ?>&amp;class_id=<?php echo $class_id; ?>#attendanceRecordsSection"
                               id="instAttResetBtn"
                               class="btn btn-subtle btn-sm<?php echo $has_date_filter ? '' : ' d-none'; ?>">Reset</a>
                        </div>
                    </form>
                </div>

                <div class="table-responsive table-responsive-sticky" style="max-height: 520px;">
                    <table class="table table-hover align-middle mb-0" id="instructorAttendanceTable">
                        <thead>
                            <tr>
                                <th>Date &amp; Time</th>
                                <th>Student</th>
                                <th>Year &amp; Section</th>
                                <th class="text-center">Status</th>
                                <th>Recorded At</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($attendance_records)): ?>
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">
                                        <?php echo $has_date_filter
                                            ? 'No attendance entries match the selected date filter.'
                                            : 'No attendance entries have been recorded for this class.'; ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($attendance_records as $record): ?>
                                    <?php
                                    $start_time = $record['start_time'] ?: $record['session_time'];
                                    $session_time_label = $start_time ? date('g:i A', strtotime($start_time)) : 'Time not set';
                                    if (!empty($record['end_time'])) {
                                        $session_time_label .= ' - ' . date('g:i A', strtotime($record['end_time']));
                                    }
                                    $status_badge_cls = match ($record['status']) {
                                        'Present' => 'bg-success',
                                        'Absent'  => 'bg-danger',
                                        'Late'    => 'bg-warning',
                                        default   => 'bg-info',
                                    };
                                    ?>
                                    <tr>
                                        <td><?php echo date('M j, Y', strtotime($record['session_date'])); ?><small class="d-block text-muted"><?php echo e($session_time_label); ?></small></td>
                                        <td><?php echo e($record['last_name'] . ', ' . $record['first_name'] . ' ' . ($record['middle_name'] ?? '')); ?><small class="d-block text-muted"><?php echo e($record['student_number']); ?></small></td>
                                        <td><span class="badge bg-secondary"><?php echo e($record['yr_section']); ?></span></td>
                                        <td class="text-center"><span class="badge <?php echo $status_badge_cls; ?>"><?php echo e($record['status']); ?></span></td>
                                        <td class="small text-muted"><?php echo e(date('M j, Y g:i A', strtotime($record['recorded_at']))); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    <?php endif; ?>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const filterForm = document.getElementById('instructorAttendanceDateFilterForm');
    const attTable = document.getElementById('instructorAttendanceTable');
    if (!filterForm || !attTable) return;

    const dateSelect = document.getElementById('instAttDateSelect');
    const dateFrom = document.getElementById('instAttDateFrom');
    const dateTo = document.getElementById('instAttDateTo');
    const resetBtn = document.getElementById('instAttResetBtn');
    const searchInput = document.getElementById('instructorAttendanceSearchInput');
    const countBadge = document.querySelector('[data-count-for="instructorAttendanceTable"]');

    let activeFetchController = null;

    function syncResetVisibility() {
        if (!resetBtn) return;
        const hasFilter = Boolean(dateSelect.value || dateFrom.value || dateTo.value);
        resetBtn.classList.toggle('d-none', !hasFilter);
    }

    async function applyInPlaceDateFilter() {
        const params = new URLSearchParams(new FormData(filterForm));
        const url = 'instructor-records.php?' + params.toString();

        if (activeFetchController) activeFetchController.abort();
        activeFetchController = new AbortController();

        const tbody = attTable.querySelector('tbody');
        if (tbody) tbody.style.opacity = '0.5';

        try {
            const res = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: activeFetchController.signal
            });
            if (!res.ok) throw new Error('Filter request failed');
            const html = await res.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const freshTbody = doc.querySelector('#instructorAttendanceTable tbody');
            const freshCount = doc.querySelector('[data-count-for="instructorAttendanceTable"]');

            if (freshTbody && tbody) {
                tbody.innerHTML = freshTbody.innerHTML;
            }
            if (freshCount && countBadge) {
                countBadge.textContent = freshCount.textContent;
            }
            if (window.history && window.history.replaceState) {
                window.history.replaceState({}, '', url + '#attendanceRecordsSection');
            }
            syncResetVisibility();

            // Re-apply live text search on the newly filtered rows
            if (searchInput && searchInput.value.trim() !== '') {
                searchInput.dispatchEvent(new Event('input'));
            }
        } catch (err) {
            if (err.name !== 'AbortError') {
                // Graceful fallback to standard navigation only on network failure
                window.location.href = url + '#attendanceRecordsSection';
            }
        } finally {
            if (tbody) tbody.style.opacity = '1';
        }
    }

    dateSelect.addEventListener('change', function () {
        dateFrom.value = '';
        dateTo.value = '';
        applyInPlaceDateFilter();
    });

    filterForm.addEventListener('submit', function (e) {
        e.preventDefault();
        if (dateFrom.value || dateTo.value) {
            dateSelect.value = '';
        }
        applyInPlaceDateFilter();
    });

    if (resetBtn) {
        resetBtn.addEventListener('click', function (e) {
            e.preventDefault();
            dateSelect.value = '';
            dateFrom.value = '';
            dateTo.value = '';
            applyInPlaceDateFilter();
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
