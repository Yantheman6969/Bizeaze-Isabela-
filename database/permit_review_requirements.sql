USE bizease_isabela;

CREATE TABLE IF NOT EXISTS application_documents (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  application_id INT UNSIGNED NOT NULL,
  requirement_key VARCHAR(60) NOT NULL,
  document_label VARCHAR(160) NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name VARCHAR(80) NOT NULL UNIQUE,
  mime_type VARCHAR(100) NOT NULL,
  uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_application_document (application_id, requirement_key),
  CONSTRAINT fk_application_document_application
    FOREIGN KEY (application_id) REFERENCES permit_applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS application_checklist_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  application_id INT UNSIGNED NOT NULL,
  reviewer_role ENUM('assessor', 'inspector') NOT NULL,
  requirement_key VARCHAR(60) NOT NULL,
  requirement_label VARCHAR(200) NOT NULL,
  result ENUM('passed', 'needs_correction') NOT NULL,
  notes TEXT NULL,
  reviewer_id INT UNSIGNED NULL,
  reviewed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_application_role_check (application_id, reviewer_role, requirement_key),
  CONSTRAINT fk_application_checklist_application
    FOREIGN KEY (application_id) REFERENCES permit_applications(id) ON DELETE CASCADE,
  CONSTRAINT fk_application_checklist_reviewer
    FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
