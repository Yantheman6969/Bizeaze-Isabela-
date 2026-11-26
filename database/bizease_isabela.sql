CREATE DATABASE IF NOT EXISTS bizease_isabela CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bizease_isabela;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(120) NOT NULL,
  username VARCHAR(60) NOT NULL UNIQUE,
  email VARCHAR(160) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('applicant','admin','assessor','inspector','gis','super') NOT NULL DEFAULT 'applicant',
  municipality VARCHAR(120) NOT NULL DEFAULT 'Municipality of Isabela, Negros Occidental',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS businesses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  owner_id INT UNSIGNED NULL,
  business_name VARCHAR(160) NOT NULL,
  business_type VARCHAR(100) NOT NULL,
  address VARCHAR(255) NOT NULL,
  district VARCHAR(80) NOT NULL,
  latitude DECIMAL(10,7) NULL,
  longitude DECIMAL(10,7) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_business_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS applications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  permit_code VARCHAR(40) NOT NULL UNIQUE,
  business_id INT UNSIGNED NOT NULL,
  applicant_id INT UNSIGNED NULL,
  application_type ENUM('New application','Renewal') NOT NULL DEFAULT 'New application',
  status ENUM('Submitted','In assessment','Inspection scheduled','Approved','Released','For review','Complete') NOT NULL DEFAULT 'Submitted',
  submitted_at DATE NOT NULL,
  assessed_fee DECIMAL(12,2) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_application_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_application_applicant FOREIGN KEY (applicant_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_application_status (status),
  INDEX idx_application_submitted (submitted_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS infrastructure_points (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  point_type ENUM('business','road','utility','issue') NOT NULL,
  label VARCHAR(160) NOT NULL,
  latitude DECIMAL(10,7) NOT NULL,
  longitude DECIMAL(10,7) NOT NULL,
  status VARCHAR(40) NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(120) NOT NULL,
  entity_type VARCHAR(80) NOT NULL,
  entity_id INT UNSIGNED NULL,
  details JSON NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT INTO users (full_name, username, email, password_hash, role) VALUES
  ('Juan Dela Cruz', 'juan', 'juan.delacruz@example.test', '$2y$10$GpDIAXvZwKggAH5Gb4BtS.vUqltMeTIc.taMNLZf8VFGVxbFilTL.', 'applicant'),
  ('Maria Santos', 'assessor', 'maria.santos@example.test', '$2y$10$DQk87PlArDc3TkZWaT2OGuCN/Thc9QWqV8uvZcuKW/ZhYv6OO8DLu', 'assessor'),
  ('Alex Reyes', 'admin', 'alex.reyes@example.test', '$2y$10$DBB.d1SAXL4vTwZdkCslM.oN6K7cyuokQmcXnluHxNfBNSw2JVoAu', 'admin'),
  ('Ramon Villanueva', 'inspector', 'ramon.villanueva@example.test', '$2y$10$vbcuM0g4NXM3089wKQfyeO36j3UqJq1f/yO/1oIGM5iD8gfD8vL4.', 'inspector')
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), password_hash = VALUES(password_hash), role = VALUES(role), username = VALUES(username), municipality = VALUES(municipality);

INSERT INTO businesses (owner_id, business_name, business_type, address, district, latitude, longitude) VALUES
  ((SELECT id FROM users WHERE email = 'juan.delacruz@example.test'), 'Bayanihan Cafe', 'Food service', 'Barangay 1, Isabela, Negros Occidental', 'Poblacion', 10.2028, 122.9886),
  ((SELECT id FROM users WHERE email = 'juan.delacruz@example.test'), 'Kabuhi Kitchen', 'Food service', 'Barangay 2, Isabela, Negros Occidental', 'Poblacion', 10.1999, 122.9918),
  ((SELECT id FROM users WHERE email = 'alex.reyes@example.test'), 'Hinigaran Hardware', 'Retail', 'National Highway, Isabela, Negros Occidental', 'Barangay 3', 10.2057, 122.9842),
  ((SELECT id FROM users WHERE email = 'alex.reyes@example.test'), 'Negros Agri Supply', 'Wholesale', 'Barangay 4, Isabela, Negros Occidental', 'Barangay 4', 10.1968, 122.9951)
ON DUPLICATE KEY UPDATE business_name = VALUES(business_name);

INSERT INTO applications (permit_code, business_id, applicant_id, application_type, status, submitted_at, assessed_fee) VALUES
  ('BP-2024-0184', (SELECT id FROM businesses WHERE business_name = 'Bayanihan Cafe' ORDER BY id DESC LIMIT 1), (SELECT id FROM users WHERE email = 'juan.delacruz@example.test'), 'New application', 'In assessment', '2024-11-18', 4850.00),
  ('BP-2024-0179', (SELECT id FROM businesses WHERE business_name = 'Kabuhi Kitchen' ORDER BY id DESC LIMIT 1), (SELECT id FROM users WHERE email = 'juan.delacruz@example.test'), 'Renewal', 'Inspection scheduled', '2024-11-17', 3200.00),
  ('BP-2024-0172', (SELECT id FROM businesses WHERE business_name = 'Negros Agri Supply' ORDER BY id DESC LIMIT 1), (SELECT id FROM users WHERE email = 'alex.reyes@example.test'), 'Renewal', 'Approved', '2024-11-15', 4100.00),
  ('BP-2024-0181', (SELECT id FROM businesses WHERE business_name = 'Hinigaran Hardware' ORDER BY id DESC LIMIT 1), (SELECT id FROM users WHERE email = 'alex.reyes@example.test'), 'New application', 'Complete', '2024-11-18', 5200.00),
  ('BP-2024-0177', (SELECT id FROM businesses WHERE business_name = 'Negros Agri Supply' ORDER BY id DESC LIMIT 1), (SELECT id FROM users WHERE email = 'alex.reyes@example.test'), 'Renewal', 'For review', '2024-11-17', 3900.00)
ON DUPLICATE KEY UPDATE status = VALUES(status), assessed_fee = VALUES(assessed_fee);

INSERT INTO infrastructure_points (point_type, label, latitude, longitude, status) VALUES
  ('business', 'Bayanihan Cafe', 10.2028, 122.9886, 'active'),
  ('business', 'Hinigaran Hardware', 10.2057, 122.9842, 'active'),
  ('road', 'National Highway, Isabela', 10.2041, 122.9867, 'tracked'),
  ('utility', 'Poblacion power line', 10.2005, 122.9910, 'active'),
  ('issue', 'Barangay 4 drainage maintenance area', 10.1968, 122.9951, 'open');