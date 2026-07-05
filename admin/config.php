<?php
$base = '../';
require_once __DIR__ . '/../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$currentUser = $_SESSION['user'] ?? null;
if (!$currentUser || $currentUser['role'] !== 'admin') {
    header("Location: " . $base . "login.php");
    exit;
}

$db = Database::getConnection();
$message = '';
$error = '';

// Handle configurations update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $schoolName = trim($_POST['school_name'] ?? '');
    $latitude   = floatval($_POST['latitude'] ?? 0);
    $longitude  = floatval($_POST['longitude'] ?? 0);
    $radius     = intval($_POST['radius_meters'] ?? 500);
    $jamMasuk   = trim($_POST['jam_masuk'] ?? '07:30');

    if ($schoolName === '' || $latitude === 0.0 || $longitude === 0.0 || $radius <= 0 || $jamMasuk === '') {
        $error = 'Harap isi semua input konfigurasi dengan nilai valid.';
    } else {
        try {
            if (strlen($jamMasuk) === 5) {
                $jamMasuk .= ':00';
            }
            $stmtUpdate = $db->prepare("UPDATE school_config SET school_name = ?, latitude = ?, longitude = ?, radius_meters = ?, jam_masuk = ? WHERE id = 1");
            $stmtUpdate->execute([$schoolName, $latitude, $longitude, $radius, $jamMasuk]);
            $message = 'Konfigurasi berhasil disimpan.';
        } catch (Exception $e) {
            $error = 'Gagal menyimpan konfigurasi: ' . $e->getMessage();
        }
    }
}

// Fetch current configurations
$config = null;
try {
    $config = $db->query("SELECT * FROM school_config LIMIT 1")->fetch();
} catch (Exception $e) {
    $error = 'Gagal memuat konfigurasi: ' . $e->getMessage();
}

$pageTitle = 'Konfigurasi Sistem';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan - LMS C4.5</title>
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

            <div class="animated" style="max-width: 800px; width: 100%; margin: 0 auto;">
                <div class="content-card glass">
                    <div class="card-title">Pengaturan Koordinat & Jam Masuk</div>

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

                    <form action="config.php" method="POST">
                        <div class="form-group">
                            <label for="school_name" class="form-label">Nama Sekolah / Instansi</label>
                            <input type="text" name="school_name" id="school_name" class="form-control" value="<?php echo htmlspecialchars($config['school_name'] ?? ''); ?>" required>
                        </div>

                        <hr style="border-color: var(--border-color); margin: 20px 0;">
                        <div style="font-weight: 600; color: var(--text-muted); font-size: 13px; margin-bottom: 16px; text-transform: uppercase; letter-spacing: 0.5px;">&#x1F3EB; Koordinat Sekolah (Titik Tujuan)</div>

                        <div class="form-group">
                            <label for="latitude" class="form-label">Latitude Sekolah</label>
                            <input type="number" name="latitude" id="latitude" class="form-control" step="0.00000001" value="<?php echo htmlspecialchars($config['latitude'] ?? ''); ?>" required>
                            <small style="color: var(--text-muted);">Contoh: -6.568300</small>
                        </div>

                        <div class="form-group">
                            <label for="longitude" class="form-label">Longitude Sekolah</label>
                            <input type="number" name="longitude" id="longitude" class="form-control" step="0.00000001" value="<?php echo htmlspecialchars($config['longitude'] ?? ''); ?>" required>
                            <small style="color: var(--text-muted);">Contoh: 107.761000</small>
                        </div>

                        <hr style="border-color: var(--border-color); margin: 20px 0;">
                        <div style="font-weight: 600; color: var(--text-muted); font-size: 13px; margin-bottom: 16px; text-transform: uppercase; letter-spacing: 0.5px;">&#x23F0; Aturan Absensi</div>

                        <div class="form-group">
                            <label for="radius_meters" class="form-label">Batas Radius Maksimal Absensi (Meter)</label>
                            <input type="number" name="radius_meters" id="radius_meters" class="form-control" min="50" max="10000" value="<?php echo htmlspecialchars($config['radius_meters'] ?? 500); ?>" required>
                        </div>

                        <div class="form-group" style="margin-bottom: 30px;">
                            <label for="jam_masuk" class="form-label">Jam Batas Masuk (Format Jam:Menit)</label>
                            <input type="time" name="jam_masuk" id="jam_masuk" class="form-control" value="<?php echo htmlspecialchars(substr($config['jam_masuk'] ?? '07:30', 0, 5)); ?>" required>
                            <small style="color: var(--text-muted);">Check-in melewati jam ini akan otomatis ditandai "Terlambat".</small>
                        </div>

                        <div style="display: flex; gap: 12px; justify-content: flex-end;">
                            <button type="button" onclick="getCurrentCoordinates()" class="btn btn-secondary" style="margin-right: auto;">
                                &#x1F4CD; Dapatkan Koordinat GPS Browser
                            </button>
                            <a href="dashboard.php" class="btn btn-secondary">Batal</a>
                            <button type="submit" class="btn btn-primary">Simpan Pengaturan</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Footer -->
            <?php include __DIR__ . '/../components/footer.php'; ?>
        </main>
    </div>

    <script src="<?php echo $base; ?>assets/js/app.js"></script>
    <script>
        function getCurrentCoordinates() {
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(function(position) {
                    document.getElementById('latitude').value = position.coords.latitude;
                    document.getElementById('longitude').value = position.coords.longitude;
                    alert("Koordinat GPS berhasil diambil dari lokasi saat ini!");
                }, function(error) {
                    alert("Gagal mendapatkan lokasi GPS: " . error.message);
                });
            } else {
                alert("Browser Anda tidak mendukung Geolocation.");
            }
        }
    </script>
</body>
</html>
