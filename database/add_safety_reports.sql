USE hotel_manager_db;

ALTER TABLE safety_reports
    ADD COLUMN room_id INT NULL AFTER guest_id,
    ADD COLUMN transferred_to_room_id INT DEFAULT NULL AFTER resolved_by;

UPDATE safety_reports report
INNER JOIN bookings booking ON booking.booking_id = report.booking_id
SET report.room_id = booking.room_id
WHERE report.room_id IS NULL;

ALTER TABLE safety_reports
    MODIFY COLUMN room_id INT NOT NULL,
    ADD CONSTRAINT fk_safety_room
        FOREIGN KEY (room_id) REFERENCES rooms(room_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT fk_safety_transfer_room
        FOREIGN KEY (transferred_to_room_id) REFERENCES rooms(room_id)
        ON DELETE SET NULL ON UPDATE CASCADE;
