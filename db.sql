-- SQL Database schema for absen
-- Can be imported directly into phpMyAdmin / MySQL

CREATE DATABASE IF NOT EXISTS absen;
USE absen;

-- 1. Users Table
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nip_nik VARCHAR(50),
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    nama VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    no_telepon VARCHAR(20),
    alamat TEXT,
    role ENUM('admin', 'guru') NOT NULL,
    foto VARCHAR(255) DEFAULT 'assets/images/default-avatar.png',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. School Configurations Table
CREATE TABLE IF NOT EXISTS school_config (
    id INT AUTO_INCREMENT PRIMARY KEY,
    school_name VARCHAR(100) NOT NULL,
    latitude DECIMAL(10, 8) NOT NULL,
    longitude DECIMAL(11, 8) NOT NULL,
    user_latitude DECIMAL(10, 8) NOT NULL DEFAULT -6.553672,
    user_longitude DECIMAL(11, 8) NOT NULL DEFAULT 107.804742,
    radius_meters INT NOT NULL DEFAULT 500,
    jam_masuk TIME NOT NULL DEFAULT '07:30:00'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Attendance Table
CREATE TABLE IF NOT EXISTS absensi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    tanggal DATE NOT NULL,
    jam_masuk TIME NOT NULL,
    foto_absensi VARCHAR(255) NOT NULL DEFAULT '',
    latitude DECIMAL(10, 8) NOT NULL,
    longitude DECIMAL(11, 8) NOT NULL,
    jarak DECIMAL(8, 2) NOT NULL,
    status_keterlambatan ENUM('Tepat Waktu', 'Terlambat') NOT NULL,
    status_kehadiran ENUM('Hadir', 'Sakit', 'Izin', 'Alpa') DEFAULT 'Hadir',
    keterangan TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Private Files Table
CREATE TABLE IF NOT EXISTS private_files (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    filename VARCHAR(255) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    file_size INT NOT NULL,
    file_type VARCHAR(100) NOT NULL,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. C4.5 Training Dataset Table
CREATE TABLE IF NOT EXISTS c45_dataset (
    id INT AUTO_INCREMENT PRIMARY KEY,
    hari VARCHAR(50) NOT NULL,
    keterlambatan VARCHAR(50) NOT NULL,
    jarak VARCHAR(50) NOT NULL,
    frekuensi VARCHAR(50) NOT NULL,
    kelas VARCHAR(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed Default Config
INSERT INTO school_config (school_name, latitude, longitude, radius_meters, jam_masuk)
SELECT 'SDN Cinangsi, Jl. Letjen Suprapto Subang', -6.568300, 107.761000, 500, '07:30:00'
WHERE NOT EXISTS (SELECT 1 FROM school_config);

-- Seed Users (Passwords are 'admin' and 'guru')
INSERT INTO users (username, password, nama, email, role, foto)
SELECT 'admin', '$2y$10$wKjV6B5eQ9jKzO1Yy268xusXbWk04a/hX917.4nF05xJc7V.XwT4e', 'Administrator LMS', 'admin@lms.com', 'admin', 'assets/images/default-avatar.png'
WHERE NOT EXISTS (SELECT 1 FROM users WHERE username = 'admin');

INSERT INTO users (username, password, nama, email, role, foto)
SELECT 'guru', '$2y$10$tZ261jVz1Wv1.4K0lC.y1ODw.5V/m2UqJd16/4G1jG/V8U/8s11B.', 'Budi Santoso, S.Pd.', 'budi@lms.com', 'guru', 'assets/images/default-avatar.png'
WHERE NOT EXISTS (SELECT 1 FROM users WHERE username = 'guru');

-- Seed Training Dataset
INSERT INTO c45_dataset (hari, keterlambatan, jarak, frekuensi, kelas) VALUES
('Awal Pekan', 'Tidak', 'Sangat Dekat', 'Tinggi', 'Disiplin'),
('Awal Pekan', 'Ya', 'Dekat', 'Tinggi', 'Cukup Disiplin'),
('Tengah Pekan', 'Tidak', 'Dekat', 'Tinggi', 'Disiplin'),
('Tengah Pekan', 'Tidak', 'Sedang', 'Sedang', 'Cukup Disiplin'),
('Akhir Pekan', 'Tidak', 'Sangat Dekat', 'Tinggi', 'Disiplin'),
('Akhir Pekan', 'Ya', 'Sedang', 'Rendah', 'Kurang Disiplin'),
('Awal Pekan', 'Ya', 'Sedang', 'Rendah', 'Kurang Disiplin'),
('Tengah Pekan', 'Ya', 'Dekat', 'Sedang', 'Cukup Disiplin'),
('Akhir Pekan', 'Tidak', 'Dekat', 'Tinggi', 'Disiplin'),
('Tengah Pekan', 'Tidak', 'Sangat Dekat', 'Tinggi', 'Disiplin'),
('Awal Pekan', 'Tidak', 'Sedang', 'Sedang', 'Cukup Disiplin'),
('Akhir Pekan', 'Ya', 'Dekat', 'Rendah', 'Kurang Disiplin'),
('Tengah Pekan', 'Ya', 'Sedang', 'Rendah', 'Kurang Disiplin'),
('Awal Pekan', 'Tidak', 'Dekat', 'Tinggi', 'Disiplin'),
('Akhir Pekan', 'Tidak', 'Sedang', 'Sedang', 'Cukup Disiplin');
