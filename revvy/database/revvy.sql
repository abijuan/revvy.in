-- revvy.sql : MASTER database file for REVVY.IN
-- Add every new table at the BOTTOM of this file.

CREATE DATABASE IF NOT EXISTS revvy;
USE revvy;

-- ===== LEVEL 0 =====
CREATE TABLE IF NOT EXISTS users (
  user_id INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  phone VARCHAR(15),
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('user','admin') NOT NULL DEFAULT 'user',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
