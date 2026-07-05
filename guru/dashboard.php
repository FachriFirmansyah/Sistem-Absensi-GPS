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
$error = '';
$today = date('Y-m-d');
$checkedInToday = false;
$todayLog = null;

try {
    // Check if check-in exists today
    $stmtCheck = $db->prepare("SELECT * FROM absensi WHERE user_id = ? AND tanggal = ? LIMIT 1");
    $stmtCheck->execute([$currentUser['id'], $today]);
    $todayLog = $stmtCheck->fetch();
    if ($todayLog) {
        $checkedInToday = true;
    }

    // Statistics for this teacher
    $stmtStats = $db->prepare("SELECT 
        COUNT(CASE WHEN status_kehadiran = 'Hadir' THEN 1 END) as total_hadir,
        COUNT(CASE WHEN status_keterlambatan = 'Terlambat' AND status_kehadiran = 'Hadir' THEN 1 END) as total_terlambat,
        COUNT(CASE WHEN status_kehadiran IN ('Izin', 'Sakit') THEN 1 END) as total_izin
        FROM absensi WHERE user_id = ?");
    $stmtStats->execute([$currentUser['id']]);
    $stats = $stmtStats->fetch();

    $totalHadir = $stats['total_hadir'] ?? 0;
    $totalTerlambat = $stats['total_terlambat'] ?? 0;
    $totalIzin = $stats['total_izin'] ?? 0;

    $onTimeRate = 100;
    if ($totalHadir > 0) {
        $onTimeRate = round((($totalHadir - $totalTerlambat) / $totalHadir) * 100);
    }
} catch (Exception $e) {
    $error = 'Gagal memuat data dashboard: ' . $e->getMessage();
}

// Prepare minimal calendar variables for this dashboard page
$month = intval(date('m'));
$year = intval(date('Y'));
$firstDayOfMonth = mktime(0, 0, 0, $month, 1, $year);
$numberDays = intval(date('t', $firstDayOfMonth));
$dateComponents = getdate($firstDayOfMonth);
$dayOfWeek = ($dateComponents['wday'] + 6) % 7;

$monthNames = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];

$attendances = [];
try {
    $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $monthStr = sprintf('%02d', $month);
        $datePrefix = "$year-$monthStr-%";
        $stmt = $db->prepare("SELECT * FROM absensi WHERE tanggal LIKE ? AND user_id = ?");
        $stmt->execute([$datePrefix, $currentUser['id']]);
    } else {
        $stmt = $db->prepare("SELECT * FROM absensi WHERE MONTH(tanggal) = ? AND YEAR(tanggal) = ? AND user_id = ?");
        $stmt->execute([$month, $year, $currentUser['id']]);
    }
    $rows = $stmt->fetchAll();
    foreach ($rows as $row) {
        $day = intval(date('d', strtotime($row['tanggal'])));
        $attendances[$day] = $row;
    }
} catch (Exception $e) {
    // Fail silently
}

$pageTitle = 'Dashboard Guru';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Guru - LMS C4.5</title>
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

                <!-- Stats summary grid -->
                <div class="stats-grid">
                    <div class="stat-card glass">
                        <div class="stat-icon green">
                            <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                        </div>
                        <div class="stat-details">
                            <h3><?php echo $totalHadir; ?></h3>
                            <p>Kehadiran Bulan Ini</p>
                        </div>
                    </div>

                    <div class="stat-card glass">
                        <div class="stat-icon">
                            <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                        </div>
                        <div class="stat-details">
                            <h3><?php echo $onTimeRate; ?>%</h3>
                            <p>Tingkat Ketepatan Waktu</p>
                        </div>
                    </div>

                    <div class="stat-card glass">
                        <div class="stat-icon orange">
                            <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        </div>
                        <div class="stat-details">
                            <h3><?php echo $totalTerlambat; ?></h3>
                            <p>Total Terlambat</p>
                        </div>
                    </div>

                    <div class="stat-card glass">
                        <div class="stat-icon red">
                            <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                        </div>
                        <div class="stat-details">
                            <h3><?php echo $totalIzin; ?></h3>
                            <p>Sakit / Izin</p>
                        </div>
                    </div>
                </div>

                <div class="card-grid">
                    <!-- Left: Checkin widget today -->
                    <div style="display: flex; flex-direction: column; gap: 24px;">
                        <div class="content-card glass">
                            <div class="card-title">Status Absensi Hari Ini</div>
                            
                            <div style="text-align: center; padding: 24px 0;">
                                <?php if ($checkedInToday): ?>
                                    <div style="display: inline-flex; align-items: center; justify-content: center; width: 64px; height: 64px; border-radius: 50%; background: rgba(16, 185, 129, 0.15); color: var(--success); font-size: 32px; margin-bottom: 16px;">
                                        &check;
                                    </div>
                                    <h4 style="font-size: 18px; font-weight: 700; margin-bottom: 6px;">Anda Sudah Melakukan Absensi</h4>
                                    <p style="font-size: 13px; color: var(--text-muted); margin-bottom: 16px;">
                                        Pukul: <?php echo date('H:i:s', strtotime($todayLog['jam_masuk'])); ?> WIB &bull; Status: <?php echo $todayLog['status_keterlambatan']; ?>
                                    </p>
                                    <a href="riwayat.php" class="btn btn-secondary" style="font-size: 13px;">
                                        Lihat Riwayat Absensi
                                    </a>
                                <?php else: ?>
                                    <div style="display: inline-flex; align-items: center; justify-content: center; width: 64px; height: 64px; border-radius: 50%; background: rgba(239, 68, 68, 0.15); color: var(--danger); font-size: 32px; margin-bottom: 16px;">
                                        !
                                    </div>
                                    <h4 style="font-size: 18px; font-weight: 700; margin-bottom: 6px;">Anda Belum Melakukan Absensi</h4>
                                    <p style="font-size: 13px; color: var(--text-muted); margin-bottom: 20px;">
                                        Silakan persiapkan kamera dan aktifkan GPS untuk check-in.
                                    </p>
                                    <a href="absensi.php" class="btn btn-primary" style="font-size: 14px; padding: 12px 32px;">
                                        Ambil Absen Sekarang &rarr;
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Private files vault quick card -->
                        <div class="content-card glass">
                            <div class="card-title">Ruang Berkas Pribadi</div>
                            <p style="font-size: 13px; color: var(--text-muted); line-height: 1.6; margin-bottom: 16px;">
                                Unggah dokumen pembelajaran, materi presentasi, RPP, atau berkas pribadi secara aman di dalam sistem. Berkas Anda terenkripsi dan hanya dapat diakses oleh Anda sendiri.
                            </p>
                            <a href="<?php echo $base; ?>shared/private_files.php" class="btn btn-secondary" style="width: 100%; font-size: 13px;">
                                Buka File Vault
                            </a>
                        </div>
                    </div>

                    <!-- Right: Embedded Monthly Calendar -->
                    <div class="content-card glass">
                        <div class="card-title">
                            <span>Kalender Kehadiran Anda</span>
                            <span style="font-size: 12px; font-weight: normal; color: var(--text-muted);">
                                <?php echo $monthNames[$month] . ' ' . $year; ?>
                            </span>
                        </div>

                        <div class="calendar-grid" style="grid-template-columns: repeat(7, 1fr); gap: 4px;">
                            <div class="calendar-day-label" style="padding: 4px 0; font-size: 11px;">S</div>
                            <div class="calendar-day-label" style="padding: 4px 0; font-size: 11px;">S</div>
                            <div class="calendar-day-label" style="padding: 4px 0; font-size: 11px;">R</div>
                            <div class="calendar-day-label" style="padding: 4px 0; font-size: 11px;">K</div>
                            <div class="calendar-day-label" style="padding: 4px 0; font-size: 11px;">J</div>
                            <div class="calendar-day-label text-danger" style="padding: 4px 0; font-size: 11px;">S</div>
                            <div class="calendar-day-label text-danger" style="padding: 4px 0; font-size: 11px;">M</div>

                            <!-- Padding days -->
                            <?php for ($i = 0; $i < $dayOfWeek; $i++): ?>
                                <div class="calendar-day empty" style="min-height: 35px; aspect-ratio: 1; padding: 2px;"></div>
                            <?php endfor; ?>

                            <!-- Days -->
                            <?php 
                            $cDay = 1;
                            while ($cDay <= $numberDays):
                                $dDate = sprintf('%04d-%02d-%02d', $year, $month, $cDay);
                                $isWk = (date('N', strtotime($dDate)) >= 6);
                                $isPst = (strtotime($dDate) < strtotime(date('Y-m-d')));
                                $isTdy = ($dDate === date('Y-m-d'));

                                $log = $attendances[$cDay] ?? null;
                                $bgColor = 'background: rgba(255, 255, 255, 0.01);';
                                
                                if ($log) {
                                    if ($log['status_kehadiran'] === 'Hadir') {
                                        if ($log['status_keterlambatan'] === 'Tepat Waktu') {
                                            $bgColor = 'background: rgba(16, 185, 129, 0.2); border-color: var(--success); color: var(--success);';
                                        } else {
                                            $bgColor = 'background: rgba(245, 158, 11, 0.2); border-color: var(--warning); color: var(--warning);';
                                        }
                                    } else {
                                        $bgColor = 'background: rgba(245, 158, 11, 0.1); border-color: #f59e0b; color: #f59e0b;';
                                    }
                                } elseif ($isPst && !$isWk) {
                                    $bgColor = 'background: rgba(239, 68, 68, 0.2); border-color: var(--danger); color: var(--danger);';
                                }
                                ?>
                                <div class="calendar-day" style="<?php echo $bgColor; ?> min-height: 35px; aspect-ratio: 1; padding: 4px; justify-content: center; align-items: center; position: relative; <?php echo $isTdy ? 'box-shadow: 0 0 5px var(--primary); border: 1px solid var(--primary);' : ''; ?>">
                                    <span style="font-size: 11px; font-weight: 600; <?php echo $isWk && !$log ? 'color: var(--danger);' : ''; ?>">
                                        <?php echo $cDay; ?>
                                    </span>
                                </div>
                                <?php
                                $cDay++;
                            endwhile;
                            ?>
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
