USE bizease_isabela;

ALTER TABLE assessments
  ADD COLUMN payment_status ENUM('unpaid', 'paid') NOT NULL DEFAULT 'unpaid',
  ADD COLUMN paid_at TIMESTAMP NULL DEFAULT NULL,
  ADD COLUMN paid_by INT UNSIGNED NULL DEFAULT NULL,
  ADD KEY idx_assessment_payment_status (payment_status),
  ADD CONSTRAINT fk_assessment_paid_by
    FOREIGN KEY (paid_by) REFERENCES users(id) ON DELETE SET NULL;
