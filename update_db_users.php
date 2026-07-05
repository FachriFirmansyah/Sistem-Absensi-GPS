<?php
require 'config/database.php';

try {
    $db = Database::getConnection();
    
    $queries = [
        "ALTER TABLE users ADD COLUMN nip_nik VARCHAR(50);",
        "ALTER TABLE users ADD COLUMN no_telepon VARCHAR(20);",
        "ALTER TABLE users ADD COLUMN alamat TEXT;"
    ];

    foreach ($queries as $query) {
        try {
            $db->exec($query);
            echo "Success: $query\n";
        } catch (PDOException $e) {
            echo "Error or already exists: " . $e->getMessage() . "\n";
        }
    }
    
    echo "Database update finished.\n";
} catch (Exception $e) {
    echo "Connection failed: " . $e->getMessage() . "\n";
}
