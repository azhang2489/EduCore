-- Apply once to an existing EduCore database. Fresh schema imports already include these changes.
ALTER TABLE enrollment_period_settings
  ADD COLUMN period_number INT UNSIGNED NOT NULL DEFAULT 0;

CREATE TABLE student_enrollment_periods (
  student_id INT UNSIGNED NOT NULL,
  period_number INT UNSIGNED NOT NULL,
  confirmed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (student_id, period_number),
  CONSTRAINT fk_student_enrollment_periods_student
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB;
