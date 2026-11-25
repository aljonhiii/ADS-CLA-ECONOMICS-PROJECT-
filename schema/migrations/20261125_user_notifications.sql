-- Add generic user recipients for instructor and dean grade notifications.
ALTER TABLE notifications
    ADD COLUMN recipient_user_id INT DEFAULT NULL AFTER notification_id,
    ADD COLUMN actor_user_id INT DEFAULT NULL AFTER recipient_user_id,
    ADD INDEX idx_notif_user_read (recipient_user_id, is_read),
    ADD CONSTRAINT fk_notif_recipient_user
        FOREIGN KEY (recipient_user_id) REFERENCES users(user_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    ADD CONSTRAINT fk_notif_actor_user
        FOREIGN KEY (actor_user_id) REFERENCES users(user_id)
        ON DELETE SET NULL ON UPDATE CASCADE;
