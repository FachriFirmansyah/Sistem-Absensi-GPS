<?php
require_once __DIR__ . '/database.php';

function runSetup() {
    $db = Database::getConnection();
    $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);

    // Create Tables based on SQL driver
    if ($driver === 'sqlite') {
        // SQLite Schema
        $queries = [
            "CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT NOT NULL UNIQUE,
                password TEXT NOT NULL,
                nama TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                role TEXT CHECK(role IN ('admin', 'guru')) NOT NULL,
                foto TEXT DEFAULT 'assets/images/default-avatar.png',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )",
            "CREATE TABLE IF NOT EXISTS school_config (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                school_name TEXT NOT NULL,
                latitude REAL NOT NULL,
                longitude REAL NOT NULL,
                radius_meters INTEGER NOT NULL DEFAULT 500,
                jam_masuk TEXT NOT NULL DEFAULT '07:30:00'
            )",
            "CREATE TABLE IF NOT EXISTS absensi (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                tanggal TEXT NOT NULL,
                jam_masuk TEXT NOT NULL,
                foto_absensi TEXT NOT NULL,
                latitude REAL NOT NULL,
                longitude REAL NOT NULL,
                jarak REAL NOT NULL,
                status_keterlambatan TEXT CHECK(status_keterlambatan IN ('Tepat Waktu', 'Terlambat')) NOT NULL,
                status_kehadiran TEXT CHECK(status_kehadiran IN ('Hadir', 'Sakit', 'Izin', 'Alpa')) DEFAULT 'Hadir',
                keterangan TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            )",
            "CREATE TABLE IF NOT EXISTS private_files (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                filename TEXT NOT NULL,
                file_path TEXT NOT NULL,
                file_size INTEGER NOT NULL,
                file_type TEXT NOT NULL,
                uploaded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            )",
            "CREATE TABLE IF NOT EXISTS c45_dataset (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                hari TEXT NOT NULL,
                keterlambatan TEXT NOT NULL,
                jarak TEXT NOT NULL,
                frekuensi TEXT NOT NULL,
                kelas TEXT NOT NULL
            )"
        ];
    } else {
        // MySQL Schema
        $queries = [
            "CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(50) NOT NULL UNIQUE,
                password VARCHAR(255) NOT NULL,
                nama VARCHAR(100) NOT NULL,
                email VARCHAR(100) NOT NULL UNIQUE,
                role ENUM('admin', 'guru') NOT NULL,
                foto VARCHAR(255) DEFAULT 'assets/images/default-avatar.png',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS school_config (
                id INT AUTO_INCREMENT PRIMARY KEY,
                school_name VARCHAR(100) NOT NULL,
                latitude DECIMAL(10, 8) NOT NULL,
                longitude DECIMAL(11, 8) NOT NULL,
                radius_meters INT NOT NULL DEFAULT 500,
                jam_masuk TIME NOT NULL DEFAULT '07:30:00'
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS absensi (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                tanggal DATE NOT NULL,
                jam_masuk TIME NOT NULL,
                foto_absensi VARCHAR(255) NOT NULL,
                latitude DECIMAL(10, 8) NOT NULL,
                longitude DECIMAL(11, 8) NOT NULL,
                jarak DECIMAL(8, 2) NOT NULL,
                status_keterlambatan ENUM('Tepat Waktu', 'Terlambat') NOT NULL,
                status_kehadiran ENUM('Hadir', 'Sakit', 'Izin', 'Alpa') DEFAULT 'Hadir',
                keterangan TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS private_files (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                filename VARCHAR(255) NOT NULL,
                file_path VARCHAR(255) NOT NULL,
                file_size INT NOT NULL,
                file_type VARCHAR(100) NOT NULL,
                uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS c45_dataset (
                id INT AUTO_INCREMENT PRIMARY KEY,
                hari VARCHAR(50) NOT NULL,
                keterlambatan VARCHAR(50) NOT NULL,
                jarak VARCHAR(50) NOT NULL,
                frekuensi VARCHAR(50) NOT NULL,
                kelas VARCHAR(50) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        ];
    }

    // Execute queries
    foreach ($queries as $query) {
        $db->exec($query);
    }

    // Seed config if empty
    $stmt = $db->query("SELECT COUNT(*) FROM school_config");
    if ($stmt->fetchColumn() == 0) {
        $stmtInsert = $db->prepare("INSERT INTO school_config (school_name, latitude, longitude, radius_meters, jam_masuk) VALUES (?, ?, ?, ?, ?)");
        $stmtInsert->execute(['SMA N 1 Jakarta', -6.200000, 106.816666, 500, '07:30:00']);
    }

    // Seed default users if empty
    $stmt = $db->query("SELECT COUNT(*) FROM users");
    if ($stmt->fetchColumn() == 0) {
        $passwordAdmin = password_hash('admin', PASSWORD_DEFAULT);
        $passwordGuru = password_hash('guru', PASSWORD_DEFAULT);

        $stmtInsert = $db->prepare("INSERT INTO users (username, password, nama, email, role, foto) VALUES (?, ?, ?, ?, ?, ?)");
        $stmtInsert->execute(['admin', $passwordAdmin, 'Administrator LMS', 'admin@lms.com', 'admin', 'assets/images/default-avatar.png']);
        $stmtInsert->execute(['guru', $passwordGuru, 'Budi Santoso, S.Pd.', 'budi@lms.com', 'guru', 'assets/images/default-avatar.png']);
    }

    // Seed dataset for C4.5 if empty
    $stmt = $db->query("SELECT COUNT(*) FROM c45_dataset");
    if ($stmt->fetchColumn() == 0) {
        $dataset = [
            // [hari, keterlambatan, jarak, frekuensi, kelas]
            ['Awal Pekan', 'Tidak', 'Sangat Dekat', 'Tinggi', 'Disiplin'],
            ['Awal Pekan', 'Ya', 'Dekat', 'Tinggi', 'Cukup Disiplin'],
            ['Tengah Pekan', 'Tidak', 'Dekat', 'Tinggi', 'Disiplin'],
            ['Tengah Pekan', 'Tidak', 'Sedang', 'Sedang', 'Cukup Disiplin'],
            ['Akhir Pekan', 'Tidak', 'Sangat Dekat', 'Tinggi', 'Disiplin'],
            ['Akhir Pekan', 'Ya', 'Sedang', 'Rendah', 'Kurang Disiplin'],
            ['Awal Pekan', 'Ya', 'Sedang', 'Rendah', 'Kurang Disiplin'],
            ['Tengah Pekan', 'Ya', 'Dekat', 'Sedang', 'Cukup Disiplin'],
            ['Akhir Pekan', 'Tidak', 'Dekat', 'Tinggi', 'Disiplin'],
            ['Tengah Pekan', 'Tidak', 'Sangat Dekat', 'Tinggi', 'Disiplin'],
            ['Awal Pekan', 'Tidak', 'Sedang', 'Sedang', 'Cukup Disiplin'],
            ['Akhir Pekan', 'Ya', 'Dekat', 'Rendah', 'Kurang Disiplin'],
            ['Tengah Pekan', 'Ya', 'Sedang', 'Rendah', 'Kurang Disiplin'],
            ['Awal Pekan', 'Tidak', 'Dekat', 'Tinggi', 'Disiplin'],
            ['Akhir Pekan', 'Tidak', 'Sedang', 'Sedang', 'Cukup Disiplin']
        ];

        $stmtInsert = $db->prepare("INSERT INTO c45_dataset (hari, keterlambatan, jarak, frekuensi, kelas) VALUES (?, ?, ?, ?, ?)");
        foreach ($dataset as $row) {
            $stmtInsert->execute($row);
        }
    }
}

// Auto-run on include
try {
    runSetup();
} catch (Exception $e) {
    // Fail silently or handle error appropriately in development
}
?>
