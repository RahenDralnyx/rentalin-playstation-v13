-- v10: membuat akun database yang dipakai config.php (jalankan sebagai root MariaDB).
-- Ganti password di sini DAN di config.php bila memakai password lain.
CREATE USER IF NOT EXISTS 'rental_app'@'localhost' IDENTIFIED BY 'GantiPasswordKuat123!';
CREATE USER IF NOT EXISTS 'rental_app'@'127.0.0.1' IDENTIFIED BY 'GantiPasswordKuat123!';
GRANT SELECT, INSERT, UPDATE, DELETE ON rental_billing_v3.* TO 'rental_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON rental_billing_v3.* TO 'rental_app'@'127.0.0.1';
FLUSH PRIVILEGES;
