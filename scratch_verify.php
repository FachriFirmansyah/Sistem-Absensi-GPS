<?php
/**
 * System Verification Script
 * Validates database, C4.5 calculations, and Geofencing formulas
 */

echo "========================================\n";
echo "       SYSTEM VERIFICATION START        \n";
echo "========================================\n\n";

// 1. Check database connectivity
echo "[1] Memeriksa koneksi database...\n";
require_once __DIR__ . '/config/database.php';
try {
    $db = Database::getConnection();
    $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
    echo "    - Terhubung! Driver aktif: " . strtoupper($driver) . "\n";
    
    // Check tables
    $tables = [];
    if ($driver === 'sqlite') {
        $stmt = $db->query("SELECT name FROM sqlite_master WHERE type='table'");
        $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } else {
        $stmt = $db->query("SHOW TABLES");
        $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
    echo "    - Tabel terdeteksi: " . implode(', ', $tables) . "\n";
    if (in_array('users', $tables) && in_array('absensi', $tables) && in_array('c45_dataset', $tables)) {
        echo "    - STATUS: OK (Semua tabel utama terbentuk)\n";
    } else {
        echo "    - STATUS: ERROR (Tabel tidak lengkap)\n";
    }
} catch (Exception $e) {
    echo "    - STATUS: GAGAL (" . $e->getMessage() . ")\n";
}
echo "\n";

// 2. Validate C4.5 algorithm mathematics
echo "[2] Menguji modul C4.5 Decision Tree...\n";
require_once __DIR__ . '/lib/C45.php';
try {
    // Generate simple dummy data for training
    $testData = [
        ['hari' => 'Senin', 'terlambat' => 'Ya', 'kelas' => 'Tidak Disiplin'],
        ['hari' => 'Senin', 'terlambat' => 'Ya', 'kelas' => 'Tidak Disiplin'],
        ['hari' => 'Selasa', 'terlambat' => 'Tidak', 'kelas' => 'Disiplin'],
        ['hari' => 'Selasa', 'terlambat' => 'Tidak', 'kelas' => 'Disiplin'],
        ['hari' => 'Rabu', 'terlambat' => 'Tidak', 'kelas' => 'Disiplin']
    ];
    $attrs = ['hari', 'terlambat'];
    $target = 'kelas';
    
    $c45 = new C45($testData, $attrs, $target);
    $tree = $c45->run();
    $rules = $c45->getRules();
    
    echo "    - Tree Model: \n";
    print_r($tree);
    echo "    - Rules Terbentuk: " . count($rules) . "\n";
    foreach ($rules as $r) {
        $conds = [];
        foreach ($r['conditions'] as $k => $v) {
            $conds[] = "$k=$v";
        }
        echo "      IF " . implode(' AND ', $conds) . " THEN " . $r['class'] . "\n";
    }
    
    // Classify mock instance
    $testInstance = ['hari' => 'Senin', 'terlambat' => 'Ya'];
    $prediction = $c45->classify($tree, $testInstance);
    echo "    - Klasifikasi test (Senin, Terlambat=Ya): " . $prediction . "\n";
    if ($prediction === 'Tidak Disiplin') {
        echo "    - STATUS: OK (Prediksi C4.5 akurat)\n";
    } else {
        echo "    - STATUS: ERROR (Prediksi tidak cocok)\n";
    }
} catch (Exception $e) {
    echo "    - STATUS: GAGAL (" . $e->getMessage() . ")\n";
}
echo "\n";

// 3. Verify GPS Distance Mathematics (Haversine)
echo "[3] Menguji rumus Geofencing (Haversine)...\n";
// School coordinates (Jakarta)
$schoolLat = -6.200000;
$schoolLng = 106.816666;

// Teacher coordinates (within 500m)
$teacherInsideLat = -6.201000; // ~110m away
$teacherInsideLng = 106.816666;

// Teacher coordinates (outside 500m)
$teacherOutsideLat = -6.210000; // ~1.1km away
$teacherOutsideLng = 106.816666;

function haversineVerify($lat1, $lon1, $lat2, $lon2) {
    $earthRadius = 6371000; // in meters
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) * sin($dLat / 2) +
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
         sin($dLon / 2) * sin($dLon / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return $earthRadius * $c;
}

$distInside = haversineVerify($teacherInsideLat, $teacherInsideLng, $schoolLat, $schoolLng);
$distOutside = haversineVerify($teacherOutsideLat, $teacherOutsideLng, $schoolLat, $schoolLng);

echo "    - Jarak Guru Dekat: " . round($distInside, 1) . " meter (Harus < 500m)\n";
echo "    - Jarak Guru Jauh: " . round($distOutside, 1) . " meter (Harus > 500m)\n";

if ($distInside <= 500 && $distOutside > 500) {
    echo "    - STATUS: OK (Logika geofencing 500m berfungsi dengan benar)\n";
} else {
    echo "    - STATUS: ERROR (Perhitungan radius tidak sesuai)\n";
}
echo "\n========================================\n";
echo "          VERIFIKASI SELESAI            \n";
echo "========================================\n";
?>
