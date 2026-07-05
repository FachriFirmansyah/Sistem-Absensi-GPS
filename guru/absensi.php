<?php
$base = '../';
require_once __DIR__ . '/../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$currentUser = $_SESSION['user'] ?? null;
if (!$currentUser || $currentUser['role'] !== 'guru') {
    header("Location: " . $base . "login.php");
    exit;
}

$db = Database::getConnection();
$message = '';
$error = '';
$today = date('Y-m-d');
$alreadyCheckedIn = false;

// 1. Fetch school configurations
try {
    $stmtConfig = $db->query("SELECT * FROM school_config LIMIT 1");
    $config = $stmtConfig->fetch();
    if (!$config) {
        $error = 'Konfigurasi GPS sekolah belum diset oleh Admin. Absensi tidak dapat dilakukan.';
    }
    
    // Check if user already checked in today
    $stmtCheck = $db->prepare("SELECT COUNT(*) FROM absensi WHERE user_id = ? AND tanggal = ?");
    $stmtCheck->execute([$currentUser['id'], $today]);
    if ($stmtCheck->fetchColumn() > 0) {
        $alreadyCheckedIn = true;
    }
} catch (Exception $e) {
    $error = 'Terjadi kesalahan sistem: ' . $e->getMessage();
}

// 2. PHP Haversine Distance helper
function calculateDistancePHP($lat1, $lon1, $lat2, $lon2) {
    $earthRadius = 6371000; // in meters
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) * sin($dLat / 2) +
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
         sin($dLon / 2) * sin($dLon / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return $earthRadius * $c;
}

// 3. Post Attendance Handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$alreadyCheckedIn && $config) {
    $keterangan = trim($_POST['keterangan'] ?? '');

    // Koordinat guru dari GPS browser (dikirim via hidden input)
    $latInput = floatval($_POST['latitude'] ?? 0);
    $lngInput = floatval($_POST['longitude'] ?? 0);

    if ($latInput === 0.0 || $lngInput === 0.0) {
        $error = 'Koordinat GPS tidak valid. Pastikan browser Anda mengizinkan akses lokasi.';
    } else {
        // Hitung jarak ke sekolah berdasarkan konfigurasi admin
        $serverDistance = calculateDistancePHP($latInput, $lngInput, $config['latitude'], $config['longitude']);
        $allowedRadius  = floatval($config['radius_meters']);

        // Validasi radius dari pengaturan admin
        if ($serverDistance > $allowedRadius) {
            $error = sprintf(
                'Lokasi Anda di luar jangkauan radius sekolah! Jarak terdeteksi: %.1f meter. Batas maksimal: %.0f meter.',
                $serverDistance,
                $allowedRadius
            );
        } else {
            try {
                // Tentukan status keterlambatan berdasarkan jam_masuk dari admin
                $currentTime = date('H:i:s');
                $limitTime   = $config['jam_masuk'];
                $punctuality = 'Tepat Waktu';
                if (strtotime($currentTime) > strtotime($limitTime)) {
                    $punctuality = 'Terlambat';
                }

                $stmtInsert = $db->prepare("INSERT INTO absensi (user_id, tanggal, jam_masuk, foto_absensi, latitude, longitude, jarak, status_keterlambatan, status_kehadiran, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmtInsert->execute([
                    $currentUser['id'],
                    $today,
                    $currentTime,
                    '',
                    $latInput,
                    $lngInput,
                    $serverDistance,
                    $punctuality,
                    'Hadir',
                    $keterangan
                ]);
                $message = 'Absensi masuk berhasil terekam. Terima kasih!';
                $alreadyCheckedIn = true;
            } catch (Exception $e) {
                $error = 'Gagal merekam absensi ke database: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Ambil Absen';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ambil Absensi - LMS C4.5</title>
    <link rel="stylesheet" href="<?php echo $base; ?>assets/css/style.css">
</head>
<body>
    <div class="app-container">
        <!-- Sidebar -->
        <?php include __DIR__ . '/../components/sidebar.php'; ?>

        <!-- Main Panel -->
        <main class="main-panel">
            <!-- Header -->
            <?php include __DIR__ . '/../components/header.php'; ?>

            <div class="animated">
                <?php if ($message !== ''): ?>
                    <div class="alert alert-success">
                        <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger">
                        <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <?php if ($alreadyCheckedIn): ?>
                    <div class="content-card glass" style="text-align: center; padding: 48px;">
                        <div style="font-size: 48px; color: var(--success); margin-bottom: 16px;">&#10003;</div>
                        <h2>Anda Sudah Melakukan Absensi Hari Ini</h2>
                        <p style="color: var(--text-muted); margin-top: 10px; margin-bottom: 24px;">Anda tidak perlu mengambil absen lagi sampai hari esok.</p>
                        <a href="riwayat.php" class="btn btn-primary">Lihat Riwayat Absensi</a>
                    </div>
                <?php elseif (!$config): ?>
                    <div class="content-card glass" style="text-align: center; padding: 48px;">
                        <h2>Absensi Dinonaktifkan</h2>
                        <p style="color: var(--text-muted); margin-top: 10px;">Hubungi administrator untuk melakukan konfigurasi GPS sekolah terlebih dahulu.</p>
                    </div>
                <?php else: ?>
                    <!-- Kirim data sekolah ke JS via hidden elements -->
                    <input type="hidden" id="school-lat" value="<?php echo $config['latitude']; ?>">
                    <input type="hidden" id="school-lng" value="<?php echo $config['longitude']; ?>">
                    <input type="hidden" id="school-radius" value="<?php echo $config['radius_meters']; ?>">

                    <div style="max-width: 580px; margin: 0 auto;">
                        <div class="content-card glass">
                            <div class="card-title">
                                <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="vertical-align: middle; margin-right: 8px;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path></svg>
                                Form Absensi Harian
                            </div>

                            <!-- Info Box -->
                            <div class="gps-info-card" style="border: 1px solid var(--border-color); border-radius: 12px; background: rgba(0,0,0,0.1); margin-bottom: 24px;">
                                <div class="gps-field">
                                    <span class="gps-field-name">Lokasi Sekolah:</span>
                                    <span class="gps-field-value"><?php echo htmlspecialchars($config['school_name']); ?></span>
                                </div>
                                <div class="gps-field">
                                    <span class="gps-field-name">Latitude Anda:</span>
                                    <span class="gps-field-value" id="ui-latitude">&#x23F3; Mendeteksi...</span>
                                </div>
                                <div class="gps-field">
                                    <span class="gps-field-name">Longitude Anda:</span>
                                    <span class="gps-field-value" id="ui-longitude">&#x23F3; Mendeteksi...</span>
                                </div>
                                <div class="gps-field">
                                    <span class="gps-field-name">Jarak Ke Sekolah:</span>
                                    <span class="gps-field-value" id="ui-distance">-</span>
                                </div>
                                <div class="gps-field">
                                    <span class="gps-field-name">Batas Radius (Admin):</span>
                                    <span class="gps-field-value"><?php echo $config['radius_meters']; ?> meter</span>
                                </div>
                                <div class="gps-field">
                                    <span class="gps-field-name">Batas Jam Masuk (Admin):</span>
                                    <span class="gps-field-value"><?php echo date('H:i', strtotime($config['jam_masuk'])); ?> WIB</span>
                                </div>
                                <div class="gps-field">
                                    <span class="gps-field-name">Status Lokasi:</span>
                                    <span class="gps-field-value" id="ui-status-badge"><span style="color: var(--text-muted); font-size: 13px;">&#x23F3; Menunggu GPS...</span></span>
                                </div>
                            </div>

                            <form id="attendance-form" action="absensi.php" method="POST">
                                <!-- GPS dari browser, dikirim ke PHP -->
                                <input type="hidden" name="latitude"  id="gps-lat" value="">
                                <input type="hidden" name="longitude" id="gps-lng" value="">

                                <div class="form-group">
                                    <label for="keterangan" class="form-label">Keterangan / Catatan Tambahan (Opsional)</label>
                                    <textarea name="keterangan" id="keterangan" class="form-control" rows="2" placeholder="Catatan jika ada..."></textarea>
                                </div>

                                <div id="ui-status-text" style="margin-top: 10px; margin-bottom: 20px; font-weight: 500; font-size: 14px; text-align: center;">
                                    <span style="color: var(--text-muted);">&#x23F3; Mendeteksi lokasi GPS Anda...</span>
                                </div>

                                <button type="submit" id="submit-btn" class="btn btn-primary" style="width: 100%; height: 50px; font-size: 16px;" disabled>
                                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="vertical-align: middle; margin-right: 6px;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                                    Kirim Absensi
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Footer -->
            <?php include __DIR__ . '/../components/footer.php'; ?>
        </main>
    </div>

    <script src="<?php echo $base; ?>assets/js/app.js"></script>
</body>
</html>
