<?php
/**
 * Convert a finalized percentage to the WMSU-style college grade display.
 * Stored grades remain percentages; this helper only formats presentation.
 */
function college_grade_scale(): array {
    return [
        ['minimum' => 96.0, 'grade' => '1.00'],
        ['minimum' => 94.0, 'grade' => '1.25'],
        ['minimum' => 91.0, 'grade' => '1.50'],
        ['minimum' => 89.0, 'grade' => '1.75'],
        ['minimum' => 86.0, 'grade' => '2.00'],
        ['minimum' => 83.0, 'grade' => '2.25'],
        ['minimum' => 80.0, 'grade' => '2.50'],
        ['minimum' => 77.0, 'grade' => '2.75'],
        ['minimum' => 75.0, 'grade' => '3.00'],
    ];
}

function college_grade_from_percentage(?float $percentage, ?string $status): string {
    if ($percentage === null || $status === null || $status === 'Pending') {
        return 'INC';
    }

    if ($status === 'Fail') {
        return '5.00';
    }

    foreach (college_grade_scale() as $band) {
        if ($percentage >= $band['minimum']) {
            return $band['grade'];
        }
    }

    return '3.00';
}

/** Serialize score changes and finalization for the same class. */
function lock_gradebook(PDO $pdo, int $class_id): bool {
    $stmt = $pdo->prepare('SELECT class_id FROM classes WHERE class_id = ? FOR UPDATE');
    $stmt->execute([$class_id]);
    return $stmt->fetchColumn() !== false;
}

function gradebook_is_finalized(PDO $pdo, int $class_id): bool {
    $stmt = $pdo->prepare('SELECT fg.final_grade_id FROM final_grades fg
        JOIN student_classes sc ON sc.student_class_id = fg.student_class_id
        WHERE sc.class_id = ? AND fg.finalized_at IS NOT NULL LIMIT 1 FOR UPDATE');
    $stmt->execute([$class_id]);
    return $stmt->fetchColumn() !== false;
}
