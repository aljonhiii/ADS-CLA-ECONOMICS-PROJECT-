<?php
/**
 * Instructor — Class Sessions
 * 
 * Manage meeting dates and schedules for assigned classes.
 * Donezo light design system.
 */

require_once __DIR__ . '/../includes/permissions.php';
require_role(['instructor']);

$pdo = db_connect();
$instructor = get_current_instructor($pdo);

// Fetch instructor's classes for the selector
$stmt = $pdo->prepare(
    'SELECT c.class_id, s.subject_code, s.subject_name, c.school_year, c.school_semester
     FROM classes c
     JOIN subjects s ON c.subject_id = s.subject_id
     WHERE c.instructor_id = ?
     ORDER BY c.school_year DESC, s.subject_code ASC'
);
$stmt->execute([$instructor['instructor_id']]);
$my_classes = $stmt->fetchAll();

// Selected class (defaults to first assigned class)
$class_id = (int)($_GET['class_id'] ?? ($my_classes[0]['class_id'] ?? 0));

// Verify ownership
if ($class_id > 0 && !instructor_owns_class($pdo, $class_id)) {
    set_flash('danger', 'You do not have permission to manage sessions for this class.');
    header('Location: classes.php');
    exit;
}

// Handle form submissions (Add / Delete session)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add' && $class_id > 0) {
        $session_date = trim($_POST['session_date'] ?? '');
        $start_time   = trim($_POST['start_time'] ?? '') ?: null;
        $end_time     = trim($_POST['end_time'] ?? '') ?: null;

        $errors = [];

        // 1. Validate session date format and calendar validity
        if ($session_date === '') {
            $errors[] = 'Session date is required.';
        } else {
            $dt = DateTime::createFromFormat('Y-m-d', $session_date);
            if (!$dt || $dt->format('Y-m-d') !== $session_date) {
                $errors[] = 'Please enter a valid session date (YYYY-MM-DD).';
            } else {
                $year = (int)$dt->format('Y');
                if ($year < 2000 || $year > 2100) {
                    $errors[] = 'Session year must be between 2000 and 2100.';
                }
            }
        }

        // 2. Validate time formats (HH:MM or HH:MM:SS)
        $time_pattern = '/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/';
        if ($start_time !== null && !preg_match($time_pattern, $start_time)) {
            $errors[] = 'Start time must be a valid 24-hour time.';
        }
        if ($end_time !== null && !preg_match($time_pattern, $end_time)) {
            $errors[] = 'End time must be a valid 24-hour time.';
        }

        // 3. Validate start/end time pairing and ordering
        if ($end_time !== null && $start_time === null) {
            $errors[] = 'Please enter a start time when setting an end time.';
        } elseif ($start_time !== null && $end_time !== null && $end_time <= $start_time) {
            $errors[] = 'End time must be later than start time.';
        }

        // 4. Prevent exact duplicate session for the same class/date/schedule
        if (empty($errors)) {
            $dup_stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM class_sessions
                 WHERE class_id = ? AND session_date = ?
                   AND ((start_time IS NULL AND ? IS NULL) OR start_time = ?)
                   AND ((end_time IS NULL AND ? IS NULL) OR end_time = ?)'
            );
            $dup_stmt->execute([$class_id, $session_date, $start_time, $start_time, $end_time, $end_time]);
            if ((int)$dup_stmt->fetchColumn() > 0) {
                $errors[] = 'A session with this exact date and time is already scheduled for this class.';
            }
        }

        if (!empty($errors)) {
            set_flash('danger', implode(' ', $errors));
        } else {
            // Keep session_time in sync with start_time for backwards compatibility
            $session_time = $start_time;
            $stmt = $pdo->prepare(
                'INSERT INTO class_sessions (class_id, session_date, session_time, start_time, end_time) VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$class_id, $session_date, $session_time, $start_time, $end_time]);
            set_flash('success', 'Class session added successfully.');
        }
        header("Location: sessions.php?class_id=$class_id");
        exit;
    }

    if ($action === 'delete') {
        $session_id = (int)($_POST['session_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM attendance WHERE session_id = ?');
        $stmt->execute([$session_id]);
        if ($stmt->fetchColumn() > 0) {
            set_flash('warning', 'Cannot delete session — student attendance records already exist.');
        } else {
            $stmt = $pdo->prepare('DELETE FROM class_sessions WHERE session_id = ? AND class_id = ?');
            $stmt->execute([$session_id, $class_id]);
            set_flash('success', 'Session deleted successfully.');
        }
        header("Location: sessions.php?class_id=$class_id");
        exit;
    }
}

// Fetch sessions for the selected class
$sessions = [];
$class_info = null;
if ($class_id > 0) {
    $stmt = $pdo->prepare(
        'SELECT c.*, s.subject_code, s.subject_name
         FROM classes c JOIN subjects s ON c.subject_id = s.subject_id
         WHERE c.class_id = ?'
    );
    $stmt->execute([$class_id]);
    $class_info = $stmt->fetch();

    $stmt = $pdo->prepare(
        'SELECT cs.*,
                (SELECT COUNT(*) FROM attendance a WHERE a.session_id = cs.session_id) AS attendance_count
         FROM class_sessions cs
         WHERE cs.class_id = ?
         ORDER BY cs.session_date DESC, cs.start_time DESC, cs.session_time DESC'
    );
    $stmt->execute([$class_id]);
    $sessions = $stmt->fetchAll();
}

$page_title = 'Class Sessions';
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header (Donezo Style) -->
<div class="page-header-row">
    <div>
        <h1 class="page-title">
            <i class="bi bi-calendar-event text-success me-1"></i>Class Sessions
        </h1>
        <p class="page-subtitle">Schedule upcoming class meeting dates, times, and manage attendance sessions.</p>
    </div>
    <div>
        <?php if ($class_info): ?>
            <span class="badge bg-primary px-3 py-2">
                Selected: <strong><?php echo e($class_info['subject_code']); ?></strong>
            </span>
        <?php endif; ?>
    </div>
</div>

<!-- Class Selector Card -->
<div class="card mb-4">
    <div class="card-body p-3">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-9">
                <label class="form-label small text-muted mb-1">Select Course Section</label>
                <select name="class_id" class="form-select" onchange="this.form.submit()">
                    <option value="">— Choose a class —</option>
                    <?php foreach ($my_classes as $cls): ?>
                        <option value="<?php echo $cls['class_id']; ?>"
                                <?php echo $cls['class_id'] == $class_id ? 'selected' : ''; ?>>
                            <?php echo e($cls['subject_code'] . ' — ' . $cls['subject_name'] . ' (' . $cls['school_year'] . ' ' . $cls['school_semester'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button type="button"
                        class="btn btn-forest w-100"
                        data-modal-open="#addSessionModal"
                        <?php echo ($class_id === 0 || !$class_info) ? 'disabled' : ''; ?>>
                    <i class="bi bi-calendar-plus me-1"></i> Schedule Session
                </button>
            </div>
        </form>
    </div>
</div>

<?php if ($class_id > 0 && $class_info): ?>
    <!-- Sessions List (Clean Light Data Table) -->
    <div class="card" id="sessionsHistoryCard">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span><i class="bi bi-list-ul me-2 text-success"></i>Session History & Attendance</span>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-secondary"><?php echo count($sessions); ?> total sessions</span>
                <button type="button" class="btn btn-subtle btn-sm" data-fullscreen-target="#sessionsHistoryCard" aria-expanded="false" aria-label="View class sessions in full screen" title="Full screen mode">
                    <i class="bi bi-arrows-fullscreen me-1" aria-hidden="true"></i>Full Screen
                </button>
            </div>
        </div>
        <div class="table-responsive table-responsive-sticky" style="max-height: 550px;">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th>Session Date</th>
                        <th style="min-width: 160px;">Time (Start – End)</th>
                        <th>Attendance Recorded</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sessions)): ?>
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i class="bi bi-calendar-x fs-2 d-block mb-2 text-subtle"></i>
                                No sessions scheduled for this class yet.<br>
                                Click <strong>Schedule Session</strong> above to create one.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($sessions as $i => $sess): ?>
                            <tr>
                                <td class="text-muted small"><?php echo $i + 1; ?></td>
                                <td>
                                    <div class="fw-bold text-dark"><?php echo date('M d, Y', strtotime($sess['session_date'])); ?></div>
                                </td>
                                <td>
                                    <span class="badge bg-secondary">
                                        <?php 
                                        $st = $sess['start_time'] ?? $sess['session_time'] ?? null;
                                        $et = $sess['end_time'] ?? null;
                                        if ($st && $et) {
                                            echo date('h:i A', strtotime($st)) . ' – ' . date('h:i A', strtotime($et));
                                        } elseif ($st) {
                                            echo date('h:i A', strtotime($st));
                                        } else {
                                            echo 'Regular Schedule';
                                        }
                                        ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($sess['attendance_count'] > 0): ?>
                                        <span class="badge bg-success">
                                            <i class="bi bi-lock-fill me-1"></i><?php echo $sess['attendance_count']; ?> Records Locked
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-warning">
                                            <i class="bi bi-clock me-1"></i>Not recorded
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        <?php if ($sess['attendance_count'] > 0): ?>
                                            <a href="attendance.php?class_id=<?php echo $class_id; ?>&session_id=<?php echo $sess['session_id']; ?>"
                                               class="btn btn-subtle" title="View Attendance (Read-Only)">
                                                <i class="bi bi-eye text-secondary me-1"></i> View (Read-Only)
                                            </a>
                                        <?php else: ?>
                                            <a href="attendance.php?class_id=<?php echo $class_id; ?>&session_id=<?php echo $sess['session_id']; ?>"
                                               class="btn btn-subtle" title="Record Attendance">
                                                <i class="bi bi-calendar-check text-success me-1"></i> Record
                                            </a>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this session?');">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="session_id" value="<?php echo $sess['session_id']; ?>">
                                                <?php echo csrf_field(); ?>
                                                <button type="submit" class="btn btn-subtle text-danger" title="Delete Session">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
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
    <!-- Schedule New Meeting Session Modal -->
    <div class="modal" id="addSessionModal" role="dialog" aria-modal="true" aria-labelledby="addSessionModalTitle">
        <div class="modal-dialog">
            <form method="POST" id="addSessionForm" novalidate>
                <input type="hidden" name="action" value="add">
                <?php echo csrf_field(); ?>
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="addSessionModalTitle">
                            <i class="bi bi-calendar-plus text-success me-2"></i>Schedule New Meeting Session
                        </h5>
                        <div class="small text-muted mt-1">
                            <?php echo e($class_info['subject_code']); ?> — <?php echo e($class_info['subject_name']); ?>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-modal-close aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger py-2 px-3 small mb-3 is-hidden" id="sessionFormAlert" role="alert"></div>

                    <div class="mb-3">
                        <label for="sessionDateInput" class="form-label">Session Date <span class="text-danger">*</span></label>
                        <input type="date"
                               id="sessionDateInput"
                               name="session_date"
                               class="form-control"
                               min="2000-01-01"
                               max="2100-12-31"
                               required
                               value="<?php echo date('Y-m-d'); ?>">
                        <div class="invalid-feedback" id="sessionDateError"></div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="sessionStartTimeInput" class="form-label">Start Time <span class="text-muted fw-normal">(optional)</span></label>
                            <input type="time"
                                   id="sessionStartTimeInput"
                                   name="start_time"
                                   class="form-control">
                            <div class="invalid-feedback" id="sessionStartTimeError"></div>
                        </div>
                        <div class="col-md-6">
                            <label for="sessionEndTimeInput" class="form-label">End Time <span class="text-muted fw-normal">(optional)</span></label>
                            <input type="time"
                                   id="sessionEndTimeInput"
                                   name="end_time"
                                   class="form-control">
                            <div class="invalid-feedback" id="sessionEndTimeError"></div>
                        </div>
                    </div>

                    <div class="form-text mt-2">
                        <i class="bi bi-info-circle me-1"></i> Leave both times blank for a regular schedule, or set both with End Time later than Start Time.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-subtle" data-modal-close>Cancel</button>
                    <button type="submit" class="btn btn-forest px-4">
                        <i class="bi bi-calendar-plus me-1"></i> Add Session
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const form       = document.getElementById('addSessionForm');
        const dateInput  = document.getElementById('sessionDateInput');
        const startInput = document.getElementById('sessionStartTimeInput');
        const endInput   = document.getElementById('sessionEndTimeInput');
        const dateErr    = document.getElementById('sessionDateError');
        const startErr   = document.getElementById('sessionStartTimeError');
        const endErr     = document.getElementById('sessionEndTimeError');
        const alertBox   = document.getElementById('sessionFormAlert');
        if (!form || !dateInput || !startInput || !endInput) return;

        function setFieldError(input, errEl, message) {
            if (message) {
                input.classList.add('is-invalid');
                input.setAttribute('aria-invalid', 'true');
                if (errEl) errEl.textContent = message;
            } else {
                input.classList.remove('is-invalid');
                input.removeAttribute('aria-invalid');
                if (errEl) errEl.textContent = '';
            }
        }

        function validateSessionForm() {
            const dateVal  = dateInput.value.trim();
            const startVal = startInput.value.trim();
            const endVal   = endInput.value.trim();

            let firstInvalid = null;
            const summary = [];

            // 1. Validate Date
            if (!dateVal) {
                setFieldError(dateInput, dateErr, 'Session date is required.');
                summary.push('Session date is required.');
                firstInvalid = firstInvalid || dateInput;
            } else if (!/^\d{4}-\d{2}-\d{2}$/.test(dateVal)) {
                setFieldError(dateInput, dateErr, 'Enter a valid date (YYYY-MM-DD).');
                summary.push('Enter a valid session date.');
                firstInvalid = firstInvalid || dateInput;
            } else {
                const year = parseInt(dateVal.slice(0, 4), 10);
                if (year < 2000 || year > 2100) {
                    setFieldError(dateInput, dateErr, 'Session year must be between 2000 and 2100.');
                    summary.push('Session year must be between 2000 and 2100.');
                    firstInvalid = firstInvalid || dateInput;
                } else {
                    setFieldError(dateInput, dateErr, '');
                }
            }

            // 2. Validate Start/End Time pairing & order
            setFieldError(startInput, startErr, '');
            setFieldError(endInput, endErr, '');

            if (endVal && !startVal) {
                setFieldError(startInput, startErr, 'Enter a start time when setting an end time.');
                summary.push('Start time is required when an end time is set.');
                firstInvalid = firstInvalid || startInput;
            } else if (startVal && endVal && endVal <= startVal) {
                setFieldError(endInput, endErr, 'End time must be later than start time.');
                summary.push('End time must be later than start time.');
                firstInvalid = firstInvalid || endInput;
            }

            if (alertBox) {
                if (summary.length > 0) {
                    alertBox.textContent = summary[0];
                    alertBox.classList.remove('is-hidden');
                } else {
                    alertBox.textContent = '';
                    alertBox.classList.add('is-hidden');
                }
            }

            return firstInvalid;
        }

        [dateInput, startInput, endInput].forEach(function (inp) {
            inp.addEventListener('input', validateSessionForm);
            inp.addEventListener('change', validateSessionForm);
        });

        form.addEventListener('submit', function (e) {
            const firstInvalid = validateSessionForm();
            if (firstInvalid) {
                e.preventDefault();
                firstInvalid.focus();
            }
        });
    });
    </script>
<?php elseif ($class_id === 0): ?>
    <div class="card p-5 text-center text-muted">
        <i class="bi bi-arrow-up-circle fs-1 d-block mb-3 text-success"></i>
        <h5>Select a Course Section</h5>
        <p class="small text-muted mb-0">Please choose an active course above to view and schedule sessions.</p>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
