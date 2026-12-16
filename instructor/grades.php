<?php
/**
 * Instructor — Grade Entry Matrix & Direct Finalization
 *
 * Matrix interface to enter and edit component scores for each student,
 * view the system-calculated weighted grade in real time, optionally input
 * an actual final grade override, and finalize & lock grades directly.
 */

require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/notifications.php';
require_once __DIR__ . '/../includes/grading_scale.php';
require_role(['instructor']);

$pdo = db_connect();
$instructor = get_current_instructor($pdo);

$class_id = (int)($_GET['class_id'] ?? 0);

// Fetch instructor's classes
$stmt = $pdo->prepare(
    'SELECT c.class_id, s.subject_code, s.subject_name, c.school_year, c.school_semester, c.passing_threshold
     FROM classes c JOIN subjects s ON c.subject_id = s.subject_id
     WHERE c.instructor_id = ?
     ORDER BY c.school_year DESC, s.subject_code ASC'
);
$stmt->execute([$instructor['instructor_id']]);
$my_classes = $stmt->fetchAll();

// Default to first class if not selected
if ($class_id === 0 && !empty($my_classes)) {
    $class_id = (int)$my_classes[0]['class_id'];
}

// Validate ownership
if ($class_id > 0 && !instructor_owns_class($pdo, $class_id)) {
    set_flash('danger', 'Access denied.');
    header('Location: classes.php');
    exit;
}

// Selected class details
$current_class = null;
foreach ($my_classes as $c) {
    if ((int)$c['class_id'] === $class_id) {
        $current_class = $c;
        break;
    }
}

$threshold = $current_class ? (float)$current_class['passing_threshold'] : 75.00;

// Fetch grading components
$components = [];
$total_weight = 0.0;
if ($class_id > 0) {
    $stmt = $pdo->prepare(
        'SELECT * FROM grading_components WHERE class_id = ? ORDER BY component_id ASC'
    );
    $stmt->execute([$class_id]);
    $components = $stmt->fetchAll();
    foreach ($components as $comp) {
        $total_weight += (float)$comp['weight_percentage'];
    }
}
$is_weight_valid = (abs($total_weight - 100.0) < 0.01);

// Fetch enrolled students
$students = [];
if ($class_id > 0) {
    $stmt = $pdo->prepare(
        'SELECT sc.student_class_id, s.student_id, s.student_number, s.first_name, s.middle_name, s.last_name, s.yr_section,
                fg.final_grade, fg.status AS final_status, fg.finalized_at
         FROM student_classes sc
         JOIN students s ON sc.student_id = s.student_id
         LEFT JOIN final_grades fg ON sc.student_class_id = fg.student_class_id
         WHERE sc.class_id = ?
         ORDER BY s.last_name ASC, s.first_name ASC'
    );
    $stmt->execute([$class_id]);
    $students = $stmt->fetchAll();
}

$has_finalized = false;
foreach ($students as $student_row) {
    if (!empty($student_row['finalized_at'])) {
        $has_finalized = true;
        break;
    }
}

// Fetch existing scores: [student_class_id][component_id] => score
$existing_grades = [];
if ($class_id > 0 && !empty($students)) {
    $sc_ids = array_column($students, 'student_class_id');
    $in_placeholders = implode(',', array_fill(0, count($sc_ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT student_class_id, component_id, score FROM grades WHERE student_class_id IN ($in_placeholders)"
    );
    $stmt->execute($sc_ids);
    foreach ($stmt->fetchAll() as $row) {
        $existing_grades[$row['student_class_id']][$row['component_id']] = (float)$row['score'];
    }
}

$students_by_enrollment = [];
foreach ($students as $student_row) {
    $students_by_enrollment[(int)$student_row['student_class_id']] = $student_row;
}
$components_by_id = [];
foreach ($components as $component_row) {
    $components_by_id[(int)$component_row['component_id']] = $component_row;
}

// Handle POST (save_scores or finalize_grades)
$submitted_scores = [];
$submitted_actual_grades = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $class_id > 0) {
    verify_csrf();
    $post_action = $_POST['action'] ?? 'save_scores';
    if (!in_array($post_action, ['save_scores', 'finalize_grades'], true)) {
        $post_action = 'save_scores';
    }

    $lock_check = $pdo->prepare(
        'SELECT COUNT(*)
         FROM final_grades fg
         JOIN student_classes sc ON fg.student_class_id = sc.student_class_id
         WHERE sc.class_id = ? AND fg.finalized_at IS NOT NULL'
    );
    $lock_check->execute([$class_id]);
    if ((int)$lock_check->fetchColumn() > 0) {
        set_flash('warning', 'This class is locked. Use Unlock Grades on the Finalize Grades page before editing scores.');
        header("Location: grades.php?class_id=$class_id");
        exit;
    }

    $scores_input = $_POST['scores'] ?? [];
    if (!is_array($scores_input)) {
        http_response_code(422);
        exit('Expected a grade matrix.');
    }
    $actual_grades_input = $_POST['actual_grades'] ?? [];
    if (!is_array($actual_grades_input)) {
        http_response_code(422);
        exit('Expected an actual grades map.');
    }

    $submitted_scores = $scores_input;
    $submitted_actual_grades = $actual_grades_input;
    $errors = [];
    $saved_count = 0;
    $grade_events = [];

    // Component max score map
    $comp_max = [];
    foreach ($components as $c) {
        $comp_max[(int)$c['component_id']] = (float)$c['maximum_score'];
    }

    // Valid student_class_ids for this class
    $valid_sc_ids = array_flip(array_map('intval', array_column($students, 'student_class_id')));

    // Validate actual_grades values upfront
    $parsed_actual_grades = [];
    foreach ($actual_grades_input as $sc_id_raw => $raw_val) {
        $sc_id_int = (int)$sc_id_raw;
        if (!isset($valid_sc_ids[$sc_id_int]) || !is_scalar($raw_val)) {
            $errors[] = 'Invalid enrollment or actual grade entry.';
            continue;
        }
        $trimmed = trim((string)$raw_val);
        if ($trimmed === '') {
            $parsed_actual_grades[$sc_id_int] = null;
            continue;
        }
        if (!is_numeric($trimmed) || !is_finite((float)$trimmed)) {
            $errors[] = 'Actual final grade must be a valid number between 0 and 100.';
            continue;
        }
        $num = (float)$trimmed;
        if ($num < 0 || $num > 100) {
            $errors[] = "Actual final grade {$num}% must be between 0 and 100.";
            continue;
        }
        if (round($num, 2) !== $num) {
            $errors[] = "Actual final grade {$num}% must have no more than two decimal places.";
            continue;
        }
        $parsed_actual_grades[$sc_id_int] = round($num, 2);
    }

    try {
        $pdo->beginTransaction();
        if (!lock_gradebook($pdo, $class_id) || gradebook_is_finalized($pdo, $class_id)) {
            $pdo->rollBack();
            set_flash('warning', 'Unlock finalized grades before editing scores.');
            header("Location: grades.php?class_id=$class_id");
            exit;
        }

        $stmt_upsert = $pdo->prepare(
            'INSERT INTO grades (student_class_id, component_id, score)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE score = VALUES(score), updated_at = CURRENT_TIMESTAMP'
        );

        $stmt_delete = $pdo->prepare(
            'DELETE FROM grades WHERE student_class_id = ? AND component_id = ?'
        );

        // Track effective component scores after applying submitted changes
        $effective_scores = $existing_grades;

        foreach ($scores_input as $sc_id => $comp_scores) {
            $sc_id = (int)$sc_id;
            if (!isset($valid_sc_ids[$sc_id]) || !is_array($comp_scores)) {
                $errors[] = 'Invalid enrollment or grade row.';
                continue;
            }

            foreach ($comp_scores as $comp_id => $val) {
                $comp_id = (int)$comp_id;
                if (!isset($comp_max[$comp_id]) || !is_scalar($val)) {
                    $errors[] = 'Invalid component or score.';
                    continue;
                }

                $val = trim((string)$val);
                $has_previous_score = isset($existing_grades[$sc_id]) && array_key_exists($comp_id, $existing_grades[$sc_id]);
                $previous_score = $has_previous_score ? (float)$existing_grades[$sc_id][$comp_id] : null;
                $student_row = $students_by_enrollment[$sc_id];
                $component_row = $components_by_id[$comp_id];
                $student_name = trim($student_row['first_name'] . ' ' . $student_row['last_name']);
                if ($val === '') {
                    $stmt_delete->execute([$sc_id, $comp_id]);
                    unset($effective_scores[$sc_id][$comp_id]);
                    if ($has_previous_score) {
                        $grade_events[] = [
                            'student_id' => (int)$student_row['student_id'],
                            'type' => 'grade_cleared',
                            'message' => "Grade cleared for {$student_name}: {$component_row['component_name']} in {$current_class['subject_code']}."
                        ];
                    }
                } else {
                    if (!is_numeric($val) || !is_finite((float)$val)) {
                        $errors[] = "Score must be a valid number for component ID {$comp_id}.";
                        continue;
                    }
                    $num_val = (float)$val;
                    $max = $comp_max[$comp_id];
                    if ($num_val < 0 || $num_val > $max) {
                        $errors[] = "Score {$num_val} exceeds range [0 - {$max}] for component ID {$comp_id}.";
                        continue;
                    }
                    if (round($num_val, 2) !== $num_val) {
                        $errors[] = "Score must have no more than two decimal places for component ID {$comp_id}.";
                        continue;
                    }
                    $stmt_upsert->execute([$sc_id, $comp_id, $num_val]);
                    $effective_scores[$sc_id][$comp_id] = $num_val;
                    $saved_count++;
                    if (!$has_previous_score || number_format($previous_score, 2, '.', '') !== number_format($num_val, 2, '.', '')) {
                        $grade_events[] = [
                            'student_id' => (int)$student_row['student_id'],
                            'type' => $has_previous_score ? 'grade_updated' : 'grade_added',
                            'message' => 'Grade ' . ($has_previous_score ? 'updated' : 'added') . " for {$student_name}: {$component_row['component_name']} {$num_val}/{$comp_max[$comp_id]} in {$current_class['subject_code']}."
                        ];
                    }
                }
            }
        }

        if (!empty($errors)) {
            $pdo->rollBack();
            set_flash('danger', 'Validation failed: ' . implode('<br>', array_map('e', array_slice($errors, 0, 5))));
        } elseif ($post_action === 'finalize_grades') {
            $has_any_manual_actual = false;
            foreach ($parsed_actual_grades as $val) {
                if ($val !== null) {
                    $has_any_manual_actual = true;
                    break;
                }
            }

            if (!$is_weight_valid && !$has_any_manual_actual) {
                $pdo->rollBack();
                set_flash('danger', 'Cannot finalize grades: either configure grading weights to total 100% or enter actual final grades for students.');
                header("Location: grades.php?class_id=$class_id");
                exit;
            }

            $user = current_user();
            $recipient_ids = grade_notification_recipients($pdo, (int)$user['user_id']);
            $stmt_final_upsert = $pdo->prepare(
                'INSERT INTO final_grades (student_class_id, final_grade, status, finalized_at, finalized_by)
                 VALUES (?, ?, ?, NOW(), ?)
                 ON DUPLICATE KEY UPDATE
                    final_grade = VALUES(final_grade),
                    status = VALUES(status),
                    finalized_at = NOW(),
                    finalized_by = VALUES(finalized_by)'
            );

            $pass_count = 0;
            $fail_count = 0;
            $pending_count = 0;
            $override_count = 0;
            $finalized_records = 0;

            foreach ($students as $st) {
                $sc_id = (int)$st['student_class_id'];

                // Compute system-calculated weighted grade from component scores
                $all_present = !empty($components);
                $computed_total = 0.0;
                foreach ($components as $comp) {
                    $cid = (int)$comp['component_id'];
                    $max = (float)$comp['maximum_score'];
                    $wt  = (float)$comp['weight_percentage'];
                    if (isset($effective_scores[$sc_id][$cid])) {
                        $computed_total += ($max > 0) ? ($effective_scores[$sc_id][$cid] / $max) * $wt : 0.0;
                    } else {
                        $all_present = false;
                    }
                }
                $computed_total = round($computed_total, 2);

                $manual_actual = $parsed_actual_grades[$sc_id] ?? null;
                if ($manual_actual !== null) {
                    $final_val = $manual_actual;
                    $status_val = ($final_val >= $threshold) ? 'Pass' : 'Fail';
                    $override_count++;
                } elseif ($is_weight_valid && $all_present) {
                    $final_val = $computed_total;
                    $status_val = ($final_val >= $threshold) ? 'Pass' : 'Fail';
                } else {
                    $final_val = null;
                    $status_val = 'Pending';
                }

                if ($status_val === 'Pass') $pass_count++;
                elseif ($status_val === 'Fail') $fail_count++;
                else $pending_count++;

                $stmt_final_upsert->execute([
                    $sc_id,
                    $final_val,
                    $status_val,
                    $user['user_id']
                ]);
                $finalized_records++;

                $student_name = trim($st['first_name'] . ' ' . $st['last_name']);
                $grade_summary = $final_val === null
                    ? 'Pending'
                    : number_format((float)$final_val, 2) . '% (' . $status_val . ')';
                create_grade_notifications(
                    $pdo,
                    $recipient_ids,
                    (int)$user['user_id'],
                    (int)$st['student_id'],
                    'grade_finalized',
                    "Final grade processed for {$student_name} in {$current_class['subject_code']}: {$grade_summary}."
                );
            }

            $log_stmt = $pdo->prepare('INSERT INTO audit_logs (user_id, action, details) VALUES (?, ?, ?)');
            $log_stmt->execute([
                $user['user_id'],
                'FINALIZE_GRADES',
                "Finalized grades for class #{$class_id} ({$current_class['subject_code']}): {$finalized_records} students processed ({$pass_count} Passed, {$fail_count} Failed, {$pending_count} Pending; {$override_count} manual actual grades). Threshold: {$threshold}%"
            ]);

            $pdo->commit();
            set_flash('success', "Grades finalized and locked for {$finalized_records} students ({$pass_count} Passed, {$fail_count} Failed, {$pending_count} Pending).");
            header("Location: grades.php?class_id=$class_id");
            exit;
        } else {
            // Save draft actual final grade inputs (status remains Pending, finalized_at remains NULL)
            $stmt_draft_upsert = $pdo->prepare(
                'INSERT INTO final_grades (student_class_id, final_grade, status, finalized_at, finalized_by)
                 VALUES (?, ?, "Pending", NULL, NULL)
                 ON DUPLICATE KEY UPDATE final_grade = VALUES(final_grade), status = "Pending", finalized_at = NULL, finalized_by = NULL'
            );
            $stmt_draft_clear = $pdo->prepare(
                'UPDATE final_grades SET final_grade = NULL WHERE student_class_id = ? AND finalized_at IS NULL'
            );
            $draft_actual_count = 0;
            foreach ($parsed_actual_grades as $sc_id_int => $manual_val) {
                if ($manual_val !== null) {
                    $stmt_draft_upsert->execute([$sc_id_int, $manual_val]);
                    $draft_actual_count++;
                } else {
                    $stmt_draft_clear->execute([$sc_id_int]);
                }
            }

            if (!empty($grade_events)) {
                $user = current_user();
                $recipient_ids = grade_notification_recipients($pdo, (int)$user['user_id']);
                foreach ($grade_events as $grade_event) {
                    create_grade_notifications(
                        $pdo,
                        $recipient_ids,
                        (int)$user['user_id'],
                        $grade_event['student_id'],
                        $grade_event['type'],
                        $grade_event['message']
                    );
                }
            }

            // Log audit
            $user = current_user();
            $log_stmt = $pdo->prepare('INSERT INTO audit_logs (user_id, action, details) VALUES (?, ?, ?)');
            $log_stmt->execute([
                $user['user_id'],
                'GRADE_ENTRY',
                "Updated grade scores for class #{$class_id} ({$current_class['subject_code']})" . ($draft_actual_count > 0 ? " with {$draft_actual_count} draft actual final grades" : '')
            ]);

            $pdo->commit();
            $msg = "Grades saved successfully ({$saved_count} component scores recorded/updated";
            if ($draft_actual_count > 0) {
                $msg .= ", {$draft_actual_count} actual final grade drafts saved";
            }
            $msg .= ').';
            set_flash('success', $msg);
            header("Location: grades.php?class_id=$class_id");
            exit;
        }
    } catch (Exception $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Grade save error: ' . $ex->getMessage());
        $debug_msg = (defined('APP_DEBUG') && APP_DEBUG) ? ': ' . $ex->getMessage() : '.';
        set_flash('danger', 'Failed to save grades' . $debug_msg);
    }
}

$page_title = 'Enter Grades';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row align-items-center mb-4">
    <div class="col-md-6">
        <h3 class="fw-bold mb-1" style="color: var(--neutral-900);">Enter Grades</h3>
        <p class="text-muted mb-0">Record component scores, inspect system-calculated grades, optionally set actual final grades, and finalize.</p>
    </div>
    <div class="col-md-6 text-md-end mt-3 mt-md-0 d-flex gap-2 justify-content-md-end">
        <?php if ($class_id > 0): ?>
            <a href="grading-components.php?class_id=<?php echo $class_id; ?>" class="btn btn-subtle">
                <i class="bi bi-sliders me-1"></i> Configure Weights
            </a>
            <a href="finalize-grades.php?class_id=<?php echo $class_id; ?>" class="btn btn-subtle">
                <i class="bi bi-check-circle me-1"></i> Finalize Overview
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Class Selection Card -->
<div class="card mb-4 border-0 shadow-sm">
    <div class="card-body p-4">
        <form method="GET" action="grades.php" class="row g-3 align-items-center">
            <div class="col-auto">
                <label for="classSelect" class="form-label fw-bold mb-0 text-muted small text-uppercase">Select Class</label>
            </div>
            <div class="col-md-6">
                <select id="classSelect" name="class_id" class="form-select" onchange="this.form.submit()">
                    <?php if (empty($my_classes)): ?>
                        <option value="">No classes assigned</option>
                    <?php else: ?>
                        <?php foreach ($my_classes as $c): ?>
                            <option value="<?php echo $c['class_id']; ?>" <?php echo ($c['class_id'] == $class_id) ? 'selected' : ''; ?>>
                                <?php echo e($c['subject_code']); ?> — <?php echo e($c['subject_name']); ?> (<?php echo e($c['school_year']); ?> <?php echo e($c['school_semester']); ?>)
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
            <?php if ($class_id > 0): ?>
                <div class="col-md-auto ms-auto d-flex gap-2">
                    <a href="../api/export_grades.php?class_id=<?php echo $class_id; ?>" class="btn btn-sm btn-subtle text-success" title="Download Excel/CSV grade sheet">
                        <i class="bi bi-file-earmark-arrow-down me-1"></i> Export Grades (Excel)
                    </a>
                </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<?php if ($class_id > 0): ?>
    <!-- Warnings / Status Badges -->
    <?php if (!$is_weight_valid): ?>
        <div class="alert alert-warning border-0 shadow-sm d-flex align-items-center justify-content-between mb-4">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-exclamation-triangle-fill fs-5 text-warning"></i>
                <div>
                    <strong>Grading Weights Incomplete:</strong> Current total is <strong><?php echo number_format($total_weight, 1); ?>%</strong>.
                    Weights must total 100.0% for automatic system-calculated finalization (or enter manual Actual Final Grades).
                </div>
            </div>
            <a href="grading-components.php?class_id=<?php echo $class_id; ?>" class="btn btn-sm btn-subtle">
                Fix Weights
            </a>
        </div>
    <?php endif; ?>

    <?php if ($has_finalized): ?>
        <div class="alert alert-warning border-0 shadow-sm d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-lock-fill me-1 fs-5 text-warning"></i>
                <div>
                    <strong>Grades are finalized &amp; locked.</strong> Unlock the class before editing scores or actual final grades; saved final grades will return to Pending and must be finalized again.
                </div>
            </div>
            <a href="finalize-grades.php?class_id=<?php echo $class_id; ?>" class="btn btn-sm btn-subtle">Unlock Grades</a>
        </div>
    <?php endif; ?>

    <?php if (empty($components)): ?>
        <div class="card border-0 shadow-sm p-5 text-center">
            <div class="stat-card-icon mx-auto mb-3" style="background: var(--forest-50); color: var(--forest-700); width: 64px; height: 64px;">
                <i class="bi bi-sliders fs-2"></i>
            </div>
            <h5 class="fw-bold" style="color: var(--neutral-900);">No Grading Components Configured</h5>
            <p class="text-muted mb-3">You must add grading components (e.g., Quizzes, Midterms, Final Exam) before entering scores.</p>
            <div>
                <a href="grading-components.php?class_id=<?php echo $class_id; ?>" class="btn btn-forest">
                    <i class="bi bi-plus-circle me-1"></i> Add Grading Components
                </a>
            </div>
        </div>
    <?php elseif (empty($students)): ?>
        <div class="card border-0 shadow-sm p-5 text-center">
            <div class="stat-card-icon mx-auto mb-3" style="background: var(--forest-50); color: var(--forest-700); width: 64px; height: 64px;">
                <i class="bi bi-people fs-2"></i>
            </div>
            <h5 class="fw-bold" style="color: var(--neutral-900);">No Students Enrolled</h5>
            <p class="text-muted mb-0">There are no students enrolled in this class yet.</p>
        </div>
    <?php else: ?>
        <!-- Grades Matrix Form -->
        <form method="POST" action="grades.php?class_id=<?php echo $class_id; ?>" id="gradesMatrixForm">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" id="gradesMatrixAction" value="save_scores">
            <div class="card shadow-sm border-0 mb-4" id="gradeMatrixCard">
                <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <div>
                            <h6 class="mb-0 fw-bold" style="color: var(--neutral-900);">
                                <i class="bi bi-table me-2 text-primary"></i>Grade Entry Matrix
                            </h6>
                            <small class="text-muted">
                                <span data-count-for="gradesMatrixTable"><?php echo count($students); ?> students</span> &bull; <?php echo count($components); ?> Components &bull; Pass: <?php echo number_format($threshold, 1); ?>%
                            </small>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <div class="input-group input-group-sm" style="max-width: 220px;">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control form-control-sm border-start-0" placeholder="Filter student..." aria-label="Filter students in grade matrix" data-table-search="gradesMatrixTable">
                        </div>
                        <button type="button" class="btn btn-subtle btn-sm" id="gradeMatrixExpand" aria-label="Expand grade entry" aria-expanded="false" aria-controls="gradeMatrixScrollArea" title="Expand grade entry">
                            <i class="bi bi-arrows-fullscreen" aria-hidden="true"></i>
                        </button>
                        <?php if (!$has_finalized): ?>
                            <button type="submit" class="btn btn-subtle btn-sm fw-semibold" id="saveAllGradesBtn">
                                <i class="bi bi-check-lg me-1 text-success"></i> Save All Grades
                            </button>
                            <button type="button" class="btn btn-forest btn-sm" id="openGradesFinalizeBtn" data-modal-open="#gradesFinalizeConfirmModal">
                                <i class="bi bi-lock-fill me-1"></i> Finalize &amp; Lock
                            </button>
                        <?php else: ?>
                            <a href="finalize-grades.php?class_id=<?php echo $class_id; ?>" class="btn btn-warning text-dark btn-sm fw-semibold">
                                <i class="bi bi-unlock me-1"></i> Unlock Grades
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="table-responsive table-responsive-sticky" id="gradeMatrixScrollArea">
                    <table class="table table-hover align-middle mb-0" id="gradesMatrixTable" data-college-grade-scale="<?php echo e(json_encode(college_grade_scale())); ?>">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 50px;">#</th>
                                <th style="min-width: 135px;">Student Number</th>
                                <th style="min-width: 190px;">Student Name</th>
                                <th style="min-width: 95px;">Yr &amp; Sec</th>
                                <?php foreach ($components as $comp): ?>
                                    <th class="text-center" style="min-width: 135px;">
                                        <div class="fw-bold" style="color: var(--neutral-900);"><?php echo e($comp['component_name']); ?></div>
                                        <span class="badge bg-primary me-1"><?php echo number_format($comp['weight_percentage'], 1); ?>%</span>
                                        <small class="text-muted d-block mt-1">Max: <?php echo number_format($comp['maximum_score'], 1); ?></small>
                                    </th>
                                <?php endforeach; ?>
                                <th class="text-center" style="min-width: 155px;">
                                    <div class="fw-bold" style="color: var(--neutral-900);">System Calculated</div>
                                    <small class="text-muted fw-normal">Weighted formula</small>
                                </th>
                                <th class="text-center" style="min-width: 165px;">
                                    <div class="fw-bold" style="color: var(--neutral-900);">Actual Final Grade</div>
                                    <small class="text-muted fw-normal">Optional override (%)</small>
                                </th>
                                <th class="text-center" style="min-width: 140px;">Saved Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $idx => $st):
                                $sc_id = (int)$st['student_class_id'];
                                $student_full_name = $st['last_name'] . ', ' . $st['first_name'];
                                $is_failing = (($st['final_status'] ?? '') === 'Fail');
                                if (array_key_exists($sc_id, $submitted_actual_grades)) {
                                    $actual_val_display = is_scalar($submitted_actual_grades[$sc_id]) ? (string)$submitted_actual_grades[$sc_id] : '';
                                } elseif ($st['final_grade'] !== null) {
                                    $actual_val_display = number_format((float)$st['final_grade'], 2, '.', '');
                                } else {
                                    $actual_val_display = '';
                                }
                            ?>
                                <tr class="<?php echo $is_failing ? 'row-fail' : ''; ?>" data-sc-id="<?php echo $sc_id; ?>" data-threshold="<?php echo $threshold; ?>" data-weights-valid="<?php echo $is_weight_valid ? 'true' : 'false'; ?>">
                                    <td class="text-muted"><?php echo $idx + 1; ?></td>
                                    <td>
                                        <span class="badge bg-secondary font-monospace">
                                            <?php echo e($st['student_number']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="fw-bold" style="color: var(--neutral-900);">
                                            <?php echo e($st['last_name'] . ', ' . $st['first_name'] . ' ' . $st['middle_name']); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary">
                                            <?php echo e($st['yr_section']); ?>
                                        </span>
                                    </td>
                                    <?php foreach ($components as $comp):
                                        $c_id = (int)$comp['component_id'];
                                        $posted_row = $submitted_scores[$sc_id] ?? null;
                                        $val = is_array($posted_row) && array_key_exists($c_id, $posted_row)
                                            ? $posted_row[$c_id]
                                            : ($existing_grades[$sc_id][$c_id] ?? '');
                                        $val = is_scalar($val) ? (string)$val : '';
                                        $max = (float)$comp['maximum_score'];
                                        $wt  = (float)$comp['weight_percentage'];
                                    ?>
                                        <td class="text-center p-2">
                                            <input type="number"
                                                   name="scores[<?php echo $sc_id; ?>][<?php echo $c_id; ?>]"
                                                   class="form-control form-control-sm text-center fw-bold score-input"
                                                   step="0.01"
                                                   min="0"
                                                   max="<?php echo $max; ?>"
                                                   <?php echo $has_finalized ? 'readonly aria-readonly="true"' : ''; ?>
                                                   value="<?php echo ($val !== '') ? e($val) : ''; ?>"
                                                   placeholder="0 - <?php echo $max; ?>"
                                                   data-max="<?php echo $max; ?>"
                                                   data-weight="<?php echo $wt; ?>"
                                                   data-sc-id="<?php echo $sc_id; ?>"
                                                   data-comp-id="<?php echo $c_id; ?>"
                                                   data-student-name="<?php echo e($student_full_name); ?>"
                                                   aria-label="Score for <?php echo e($student_full_name); ?>, <?php echo e($comp['component_name']); ?>, maximum <?php echo number_format($max, 2); ?>"
                                                   aria-invalid="false">
                                        </td>
                                    <?php endforeach; ?>
                                    <!-- System Calculated Column (Always preserved) -->
                                    <td class="text-center">
                                        <span class="badge bg-light text-secondary student-preview-badge" aria-live="polite">N/A</span>
                                    </td>
                                    <!-- Instructor Actual Final Grade Input Column -->
                                    <td class="text-center p-2">
                                        <input type="number"
                                               name="actual_grades[<?php echo $sc_id; ?>]"
                                               class="form-control form-control-sm text-center fw-bold actual-grade-input"
                                               step="0.01"
                                               min="0"
                                               max="100"
                                               <?php echo $has_finalized ? 'readonly aria-readonly="true"' : ''; ?>
                                               value="<?php echo e($actual_val_display); ?>"
                                               placeholder="Auto"
                                               data-sc-id="<?php echo $sc_id; ?>"
                                               data-threshold="<?php echo $threshold; ?>"
                                               aria-label="Actual final grade percentage for <?php echo e($student_full_name); ?> (leave blank to use system calculation)"
                                               aria-invalid="false">
                                        <small class="d-block mt-1 text-muted actual-grade-preview" aria-live="polite">Uses system grade</small>
                                    </td>
                                    <!-- Saved Status Column -->
                                    <td class="text-center">
                                        <?php if (!empty($st['finalized_at']) && !empty($st['final_status'])): ?>
                                            <?php
                                                $badge_cls = $st['final_status'] === 'Pass' ? 'bg-success' : ($st['final_status'] === 'Fail' ? 'bg-danger' : 'bg-warning');
                                                $saved_college_grade = college_grade_from_percentage(
                                                    $st['final_grade'] !== null ? (float)$st['final_grade'] : null,
                                                    $st['final_status']
                                                );
                                            ?>
                                            <span class="badge <?php echo $badge_cls; ?> student-status-badge" data-sc-id="<?php echo $sc_id; ?>">
                                                <?php echo e($st['final_status']); ?><?php echo $saved_college_grade !== 'N/A' ? ' · ' . e($saved_college_grade) : ''; ?>
                                            </span>
                                            <?php if ($st['final_grade'] !== null && $saved_college_grade !== 'N/A'): ?>
                                                <small class="d-block text-muted mt-1"><?php echo number_format((float)$st['final_grade'], 2); ?>%</small>
                                            <?php endif; ?>
                                        <?php elseif ($st['final_grade'] !== null): ?>
                                            <span class="badge bg-info text-dark student-status-badge" data-sc-id="<?php echo $sc_id; ?>">Draft Override</span>
                                            <small class="d-block text-muted mt-1"><?php echo number_format((float)$st['final_grade'], 2); ?>%</small>
                                        <?php else: ?>
                                            <span class="text-muted small student-status-badge" data-sc-id="<?php echo $sc_id; ?>">N/A</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="card-footer bg-white border-top d-flex flex-wrap justify-content-between align-items-center py-3 gap-2">
                    <span class="text-muted small">
                        <i class="bi bi-lightbulb me-1 text-primary"></i>
                        Leave <strong>Actual Final Grade</strong> blank to use the <strong>System Calculated</strong> weighted score, or type a custom percentage (0–100) to override it while keeping the system calculation visible.
                    </span>
                    <?php if ($has_finalized): ?>
                        <a href="finalize-grades.php?class_id=<?php echo $class_id; ?>" class="btn btn-subtle">
                            <i class="bi bi-unlock me-1"></i> Unlock Grades
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>

        <?php if (!$has_finalized): ?>
            <!-- Finalize & Lock Confirmation Modal -->
            <div class="modal" id="gradesFinalizeConfirmModal" role="dialog" aria-modal="true" aria-labelledby="gradesFinalizeConfirmTitle">
                <div class="modal-dialog">
                    <div class="modal-header">
                        <div>
                            <div class="small text-muted mb-1">Finalize Class Grades</div>
                            <h2 class="modal-title" id="gradesFinalizeConfirmTitle">Finalize and lock grades?</h2>
                        </div>
                        <button type="button" class="btn-close" data-modal-close aria-label="Close confirmation"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2">
                            This will save all entered component scores, commit each student's final grade (using your <strong>Actual Final Grade</strong> input where provided, or the <strong>System Calculated</strong> grade otherwise), and lock this class gradebook.
                        </p>
                        <div class="alert alert-light border small mb-0" id="gradesFinalizeSummary">
                            Ready to finalize grades for <strong><?php echo count($students); ?></strong> enrolled students.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-subtle" data-modal-close>Cancel</button>
                        <button type="button" class="btn btn-forest" id="confirmGradesFinalizeBtn">
                            <i class="bi bi-lock-fill me-1"></i> Confirm Finalize &amp; Lock
                        </button>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
