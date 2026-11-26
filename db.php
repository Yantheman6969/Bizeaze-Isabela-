<?php

$host = "localhost";
$username = "root";
$password = "";
$database = "bizease_isabela";

$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

$conn->query("
    CREATE TABLE IF NOT EXISTS user_notifications (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        related_application_id INT UNSIGNED NULL,
        related_permit_id INT UNSIGNED NULL,
        title VARCHAR(180) NOT NULL,
        message TEXT NOT NULL,
        type VARCHAR(40) NOT NULL DEFAULT 'info',
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_user_notifications_user (user_id, is_read, created_at),
        CONSTRAINT fk_user_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB
");

$conn->query("
    ALTER TABLE business_permits
    ADD COLUMN IF NOT EXISTS print_title VARCHAR(180) NOT NULL DEFAULT 'Business Permit',
    ADD COLUMN IF NOT EXISTS print_subtitle VARCHAR(200) NOT NULL DEFAULT 'Permission to operate a business within Isabela',
    ADD COLUMN IF NOT EXISTS print_intro TEXT NOT NULL DEFAULT 'This permit is issued to {{business_name}} under the ownership of {{owner_name}}, subject to applicable local requirements.',
    ADD COLUMN IF NOT EXISTS print_footer VARCHAR(220) NOT NULL DEFAULT 'BIZEASE ISABELA • BUSINESS PERMIT',
    ADD COLUMN IF NOT EXISTS print_office_name VARCHAR(180) NOT NULL DEFAULT 'BIZEASE Isabela',
    ADD COLUMN IF NOT EXISTS word_file_path VARCHAR(255) NULL
");

?>
