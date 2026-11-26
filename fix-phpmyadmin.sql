-- Repairs the standard local XAMPP phpMyAdmin accounts.
-- Run only against a local development MariaDB instance.
--
-- Before running this file:
-- 1. Stop MySQL in XAMPP.
-- 2. In an Administrator terminal, run:
--      C:\xampp\mysql\bin\mysqld --skip-grant-tables --skip-networking
-- 3. In a second Administrator terminal, run:
--      C:\xampp\mysql\bin\mysql -u root
-- 4. Paste the contents of this file into that MariaDB prompt.
-- 5. Exit, close the temporary server terminal, and start MySQL normally in XAMPP.

FLUSH PRIVILEGES;

CREATE USER IF NOT EXISTS 'root'@'localhost' IDENTIFIED BY '';
GRANT ALL PRIVILEGES ON *.* TO 'root'@'localhost' WITH GRANT OPTION;

CREATE USER IF NOT EXISTS 'root'@'127.0.0.1' IDENTIFIED BY '';
GRANT ALL PRIVILEGES ON *.* TO 'root'@'127.0.0.1' WITH GRANT OPTION;

CREATE USER IF NOT EXISTS 'pma'@'localhost' IDENTIFIED BY '';
GRANT SELECT, INSERT, UPDATE, DELETE ON phpmyadmin.* TO 'pma'@'localhost';

FLUSH PRIVILEGES;
exit;