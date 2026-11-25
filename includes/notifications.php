<?php
/**
 * Helpers for notifications addressed to authenticated users.
 */

function grade_notification_recipients(PDO $pdo, int $actor_user_id): array {
    $stmt = $pdo->query("SELECT user_id FROM users WHERE role = 'dean' AND account_status = 'active'");
    $dean_ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    $recipient_ids = array_values(array_unique(array_filter(array_merge([$actor_user_id], $dean_ids))));

    return $recipient_ids;
}

function create_grade_notifications(
    PDO $pdo,
    array $recipient_ids,
    int $actor_user_id,
    int $student_id,
    string $notification_type,
    string $message
): void {
    $stmt = $pdo->prepare(
        'INSERT INTO notifications (recipient_user_id, actor_user_id, student_id, notification_type, message)
         VALUES (?, ?, ?, ?, ?)'
    );

    foreach (array_unique($recipient_ids) as $recipient_id) {
        $stmt->execute([
            (int)$recipient_id,
            $actor_user_id,
            $student_id,
            $notification_type,
            $message
        ]);
    }
}
