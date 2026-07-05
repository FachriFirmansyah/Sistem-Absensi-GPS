<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Configuration details
define('DB_TYPE', 'sqlite'); // Set to 'mysql' to use MySQL, 'sqlite' to use local SQLite
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'absen');

class Database {
    private static $pdo = null;

    public static function getConnection() {
        if (self::$pdo === null) {
            try {
                if (DB_TYPE === 'mysql') {
                    // Try to connect to MySQL
                    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
                    self::$pdo = new PDO($dsn, DB_USER, DB_PASS, [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES => false,
                    ]);
                } else {
                    // Use SQLite database
                    $dbPath = __DIR__ . '/database.sqlite';
                    $dsn = "sqlite:" . $dbPath;
                    self::$pdo = new PDO($dsn, null, null, [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    ]);
                    self::$pdo->exec("PRAGMA foreign_keys = ON;");
                }
            } catch (PDOException $e) {
                // If MySQL fails, automatically fallback to SQLite for zero-config run
                if (DB_TYPE === 'mysql') {
                    try {
                        $dbPath = __DIR__ . '/database.sqlite';
                        $dsn = "sqlite:" . $dbPath;
                        self::$pdo = new PDO($dsn, null, null, [
                            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        ]);
                        self::$pdo->exec("PRAGMA foreign_keys = ON;");
                        $_SESSION['db_fallback'] = true;
                    } catch (PDOException $ex) {
                        die("Database connection failed: " . $e->getMessage() . " and SQLite fallback also failed: " . $ex->getMessage());
                    }
                } else {
                    die("Database connection failed: " . $e->getMessage());
                }
            }
        }
        return self::$pdo;
    }
}
?>
