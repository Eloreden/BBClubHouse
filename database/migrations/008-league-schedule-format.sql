-- Existing leagues keep their original single round-robin format.
ALTER TABLE leagues
 ADD COLUMN schedule_format VARCHAR(8) NOT NULL DEFAULT 'single' AFTER status;
