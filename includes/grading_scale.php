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

    if ($status === 'Fail' || $percentage < 75.0) {
        return '5.00';
    }

    foreach (college_grade_scale() as $band) {
        if ($percentage >= $band['minimum']) {
            return $band['grade'];
        }
    }

    return '3.00';
}
