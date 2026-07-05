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
$error = '';

// Today's date
$today = date('Y-m-d');

try {
    // 1. Total Teachers (Guru) count
    $stmtGuru = $db->query("SELECT COUNT(*) FROM users WHERE role = 'guru'");
    $totalGuru = $stmtGuru->fetchColumn();

    // 2. Attendance count today
    $stmtHadir = $db->prepare("SELECT COUNT(*) FROM absensi WHERE tanggal = ? AND status_kehadiran = 'Hadir'");
    $stmtHadir->execute([$today]);
    $totalHadirToday = $stmtHadir->fetchColumn();

    // 3. Late count today
    $stmtLate = $db->prepare("SELECT COUNT(*) FROM absensi WHERE tanggal = ? AND status_keterlambatan = 'Terlambat' AND status_kehadiran = 'Hadir'");
    $stmtLate->execute([$today]);
    $totalLateToday = $stmtLate->fetchColumn();

    // 4. Permission (Izin/Sakit) today
    $stmtIzin = $db->prepare("SELECT COUNT(*) FROM absensi WHERE tanggal = ? AND status_kehadiran IN ('Izin', 'Sakit')");
    $stmtIzin->execute([$today]);
    $totalIzinToday = $stmtIzin->fetchColumn();

    // 5. Recent attendances list
    $stmtRecent = $db->prepare("SELECT a.*, u.nama as nama_guru, u.foto as foto_guru FROM absensi a JOIN users u ON a.user_id = u.id ORDER BY a.tanggal DESC, a.jam_masuk DESC LIMIT 5");
    $stmtRecent->execute();
    $recentAttendances = $stmtRecent->fetchAll();

    // 6. Configured coordinate and radius
    $stmtConfig = $db->query("SELECT * FROM school_config LIMIT 1");
    $schoolConfig = $stmtConfig->fetch();
} catch (Exception $e) {
    $error = 'Gagal memuat dashboard: ' . $e->getMessage();
}

$pageTitle = 'Dashboard Admin';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - LMS C4.5</title>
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
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <!-- Stats Summary Cards -->
                <div class="stats-grid">
                    <div class="stat-card glass">
                        <div class="stat-icon">
                            <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                        </div>
                        <div class="stat-details">
                            <h3><?php echo $totalGuru; ?></h3>
                            <p>Total Guru Terdaftar</p>
                        </div>
                    </div>

                    <div class="stat-card glass">
                        <div class="stat-icon green">
                            <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        </div>
                        <div class="stat-details">
                            <h3><?php echo $totalHadirToday; ?></h3>
                            <p>Hadir Hari Ini</p>
                        </div>
                    </div>

                    <div class="stat-card glass">
                        <div class="stat-icon orange">
                            <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        </div>
                        <div class="stat-details">
                            <h3><?php echo $totalLateToday; ?></h3>
                            <p>Terlambat Hari Ini</p>
                        </div>
                    </div>

                    <div class="stat-card glass">
                        <div class="stat-icon red">
                            <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                        </div>
                        <div class="stat-details">
                            <h3><?php echo $totalIzinToday; ?></h3>
                            <p>Sakit/Izin Hari Ini</p>
                        </div>
                    </div>
                </div>

                <!-- Main Layout Grid -->
                <div class="card-grid">
                    <!-- Left Column: Recent Logs -->
                    <div class="content-card glass">
                        <div class="card-title">
                            <span>Kehadiran Terbaru</span>
                            <a href="<?php echo $base; ?>shared/calendar.php" class="btn btn-secondary" style="padding: 6px 12px; font-size: 12px;">
                                Lihat Kalender
                            </a>
                        </div>
                        
                        <div class="table-responsive">
                            <?php if (empty($recentAttendances)): ?>
                                <div style="text-align: center; padding: 24px; color: var(--text-muted);">
                                    Belum ada log kehadiran di sistem.
                                </div>
                            <?php else: ?>
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Nama Guru</th>
                                            <th>Tanggal</th>
                                            <th>Waktu</th>
                                            <th>Jarak (Geotag)</th>
                                            <th>Keterangan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentAttendances as $log): ?>
                                            <tr>
                                                <td style="display: flex; align-items: center; gap: 10px;">
                                                    <img src="<?php echo $base . htmlspecialchars($log['foto_guru']); ?>" alt="Avatar" style="width: 32px; height: 32px; border-radius: 50%; object-fit: cover;">
                                                    <strong><?php echo htmlspecialchars($log['nama_guru']); ?></strong>
                                                </td>
                                                <td><?php echo date('d-m-Y', strtotime($log['tanggal'])); ?></td>
                                                <td><?php echo date('H:i:s', strtotime($log['jam_masuk'])); ?></td>
                                                <td>
                                                    <span class="badge badge-primary">
                                                        <?php echo $log['jarak']; ?> meter
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if ($log['status_kehadiran'] === 'Hadir'): ?>
                                                        <span class="badge <?php echo $log['status_keterlambatan'] === 'Tepat Waktu' ? 'badge-success' : 'badge-warning'; ?>">
                                                            <?php echo $log['status_keterlambatan']; ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge badge-danger">
                                                            <?php echo $log['status_kehadiran']; ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </td>

                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Right Column: Settings Summary & C4.5 shortcut -->
                    <div style="display: flex; flex-direction: column; gap: 24px;">
                        <div class="content-card glass">
                            <div class="card-title">Konfigurasi Sekolah</div>
                            <?php if ($schoolConfig): ?>
                                <div class="gps-info-card" style="padding:0; gap: 12px;">
                                    <div class="gps-field">
                                        <span class="gps-field-name">Nama Sekolah:</span>
                                        <span class="gps-field-value"><?php echo htmlspecialchars($schoolConfig['school_name']); ?></span>
                                    </div>
                                    <div class="gps-field">
                                        <span class="gps-field-name">Titik Latitude:</span>
                                        <span class="gps-field-value"><?php echo $schoolConfig['latitude']; ?></span>
                                    </div>
                                    <div class="gps-field">
                                        <span class="gps-field-name">Titik Longitude:</span>
                                        <span class="gps-field-value"><?php echo $schoolConfig['longitude']; ?></span>
                                    </div>
                                    <div class="gps-field">
                                        <span class="gps-field-name">Batas Radius:</span>
                                        <span class="gps-field-value"><?php echo $schoolConfig['radius_meters']; ?> meter</span>
                                    </div>
                                    <div class="gps-field">
                                        <span class="gps-field-name">Jam Kerja Mulai:</span>
                                        <span class="gps-field-value"><?php echo date('H:i', strtotime($schoolConfig['jam_masuk'])); ?> WIB</span>
                                    </div>
                                    <a href="config.php" class="btn btn-secondary" style="margin-top: 10px; width: 100%; font-size: 13px;">
                                        Ubah Konfigurasi
                                    </a>
                                </div>
                            <?php else: ?>
                                <p style="color: var(--text-muted); font-size:14px;">Pengaturan sekolah belum diset.</p>
                                <a href="config.php" class="btn btn-primary" style="margin-top: 10px; width: 100%;">
                                    Set Sekarang
                                </a>
                            <?php endif; ?>
                        </div>

                        <div class="content-card glass">
                            <div class="card-title">Analytics Pola C4.5</div>
                            <p style="font-size: 13px; color: var(--text-muted); line-height: 1.6; margin-bottom: 16px;">
                                Jalankan perhitungan algoritma C4.5 pada data riwayat kehadiran untuk memprediksi tingkat kedisiplinan dan melihat representasi pohon keputusan dari pola absen guru.
                            </p>
                            <a href="c45_analysis.php" class="btn btn-primary" style="width: 100%; font-size: 13px;">
                                Buka Analisis C4.5 &rarr;
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <?php include __DIR__ . '/../components/footer.php'; ?>
        </main>
    </div>

    <script src="<?php echo $base; ?>assets/js/app.js"></script>
</body>
</html>
