<?php
/**
 * AJAX API: Save Individual Grade Score
 * 
 * Auto-saves a single student's score for a specific grading component,
 * validates against maximum score limits, dynamically recalculates the
 * student's cumulative grade, and returns updated metrics in JSON.
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/notifications.php';
require_once __DIR__ . '/../includes/write_api.php';
require_once __DIR__ . '/../includes/grading_scale.php';

// Ensure instructor is logged in
if (!is_logged_in() || current_user()['role'] !== 'instructor') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

$input_data = write_api_input();

$pdo = db_connect();
$instructor = get_current_instructor($pdo);
if (!$instructor) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Instructor profile not found.']);
    exit;
}

// Read parameters (supports JSON and form-urlencoded POST)
$student_class_id = (write_api_id($input_data['student_class_id'] ?? null) ?? 0);
$component_id     = (write_api_id($input_data['component_id'] ?? null) ?? 0);
if (!array_key_exists('score', $input_data)) {
    write_api_error(400, 'Include score or explicitly clear it with null.');
}
$raw_score_val    = $input_data['score'] ?? null;

if ($student_class_id <= 0 || $component_id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid student enrollment or component ID.']);
    exit;
}
// Verify that the instructor owns the class for this student_class_id and component_id
$stmt = $pdo->prepare(
    'SELECT sc.class_id, sc.student_id, c.passing_threshold, gc.maximum_score, gc.weight_percentage,
            gc.component_name, s.first_name, s.last_name, sub.subject_code
     FROM student_classes sc
     JOIN classes c ON sc.class_id = c.class_id
     JOIN grading_components gc ON gc.component_id = ? AND gc.class_id = c.class_id
     JOIN students s ON sc.student_id = s.student_id
     JOIN subjects sub ON c.subject_id = sub.subject_id
     WHERE sc.student_class_id = ? AND c.instructor_id = ?'
);
$stmt->execute([$component_id, $student_class_id, $instructor['instructor_id']]);
$class_info = $stmt->fetch();

if (!$class_info) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Permission denied: class not assigned to you.']);
    exit;
}

$class_id    = (int)$class_info['class_id'];
$max_score   = (float)$class_info['maximum_score'];
$threshold   = (float)$class_info['passing_threshold'];

try {
    $pdo->beginTransaction();
    if (!lock_gradebook($pdo, $class_id) || gradebook_is_finalized($pdo, $class_id)) {
        $pdo->rollBack();
        write_api_error(409, 'This gradebook is unavailable or locked. Unlock finalized grades before editing.');
    }

    $existing_stmt = $pdo->prepare(
        'SELECT score FROM grades WHERE student_class_id = ? AND component_id = ? FOR UPDATE'
    );
    $existing_stmt->execute([$student_class_id, $component_id]);
    $existing_score = $existing_stmt->fetchColumn();
    $has_existing_score = $existing_score !== false;
    $notification_type = null;

    $new_score = null;
    if ($raw_score_val === '' || $raw_score_val === null) {
        // Clear / remove score
        $del = $pdo->prepare('DELETE FROM grades WHERE student_class_id = ? AND component_id = ?');
        $del->execute([$student_class_id, $component_id]);
        if ($has_existing_score) {
            $notification_type = 'grade_cleared';
        }
    } else {
        $num_val = write_api_number($raw_score_val);
        if ($num_val === null || $num_val < 0 || $num_val > $max_score || round($num_val, 2) !== $num_val) {
            $pdo->rollBack();
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => "Score must be numeric and between 0 and {$max_score} with no more than two decimal places."
            ]);
            exit;
        }

        $upsert = $pdo->prepare(
            'INSERT INTO grades (student_class_id, component_id, score)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE score = VALUES(score), updated_at = CURRENT_TIMESTAMP'
        );
        $upsert->execute([$student_class_id, $component_id, $num_val]);
        $new_score = $num_val;
        if (!$has_existing_score || number_format((float)$existing_score, 2, '.', '') !== number_format($num_val, 2, '.', '')) {
            $notification_type = $has_existing_score ? 'grade_updated' : 'grade_added';
        }
    }

    // Recalculate this student's weighted grade across all components
    $comp_stmt = $pdo->prepare(
        'SELECT gc.component_id, gc.weight_percentage, gc.maximum_score, g.score
         FROM grading_components gc
         LEFT JOIN grades g ON gc.component_id = g.component_id AND g.student_class_id = ?
         WHERE gc.class_id = ?
         ORDER BY gc.component_id ASC'
    );
    $comp_stmt->execute([$student_class_id, $class_id]);
    $all_components = $comp_stmt->fetchAll();

    $student_total_weighted = 0.0;
    $all_graded = true;
    $total_weight = 0.0;
    $has_any_score = false;

    foreach ($all_components as $comp) {
        $c_max = (float)$comp['maximum_score'];
        $c_wt  = (float)$comp['weight_percentage'];
        $total_weight += $c_wt;
        if ($comp['score'] !== null) {
            $has_any_score = true;
            $contribution = ($c_max > 0) ? (((float)$comp['score']) / $c_max) * $c_wt : 0;
            $student_total_weighted += $contribution;
        } else {
            $all_graded = false;
        }
    }

    $student_total_weighted = round($student_total_weighted, 2);
    $status = 'Pending';
    if ($all_graded && !empty($all_components) && abs($total_weight - 100.0) < 0.01) {
        $status = ($student_total_weighted >= $threshold) ? 'Pass' : 'Fail';
    } elseif ($has_any_score) {
        $status = 'In Progress';
    }

    if ($notification_type !== null) {
        $actor_user_id = (int)current_user()['user_id'];
        $recipient_ids = grade_notification_recipients($pdo, $actor_user_id);
        $student_name = trim($class_info['first_name'] . ' ' . $class_info['last_name']);
        $message = $notification_type === 'grade_cleared'
            ? "Grade cleared for {$student_name}: {$class_info['component_name']} in {$class_info['subject_code']}."
            : 'Grade ' . ($notification_type === 'grade_added' ? 'added' : 'updated')
                . " for {$student_name}: {$class_info['component_name']} {$num_val}/{$max_score} in {$class_info['subject_code']}.";
        create_grade_notifications(
            $pdo,
            $recipient_ids,
            $actor_user_id,
            (int)$class_info['student_id'],
            $notification_type,
            $message
        );
    }

    $pdo->commit();

    echo json_encode([
        'success'          => true,
        'message'          => 'Score updated successfully.',
        'student_class_id' => $student_class_id,
        'component_id'     => $component_id,
        'score'            => $new_score,
        'student_total'    => $student_total_weighted,
        'status'           => $status,
        'all_graded'       => $all_graded
    ]);
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    error_log($e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Unable to save changes.']);
}
