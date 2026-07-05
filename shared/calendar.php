<?php
$base = '../';
require_once __DIR__ . '/../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$currentUser = $_SESSION['user'] ?? null;
if (!$currentUser) {
    header("Location: " . $base . "login.php");
    exit;
}

$db = Database::getConnection();
$error = '';

// Get selected month and year
$month = isset($_GET['month']) ? intval($_GET['month']) : intval(date('m'));
$year = isset($_GET['year']) ? intval($_GET['year']) : intval(date('Y'));

// Validate month & year range
if ($month < 1) { $month = 12; $year--; }
if ($month > 12) { $month = 1; $year++; }

// Date navigation links
$prevMonth = $month - 1;
$prevYear = $year;
if ($prevMonth < 1) { $prevMonth = 12; $prevYear--; }

$nextMonth = $month + 1;
$nextYear = $year;
if ($nextMonth > 12) { $nextMonth = 1; $nextYear++; }

$monthNames = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];

// Admin filter by teacher
$teacherFilter = null;
$teachersList = [];
if ($currentUser['role'] === 'admin') {
    try {
        $teachersList = $db->query("SELECT id, nama FROM users WHERE role = 'guru' ORDER BY nama")->fetchAll();
    } catch (Exception $e) {
        $error = 'Gagal memuat daftar guru: ' . $e->getMessage();
    }
    
    if (isset($_GET['guru_id']) && $_GET['guru_id'] !== '') {
        $teacherFilter = intval($_GET['guru_id']);
    }
}

// Fetch attendances for selected month
$attendances = [];
try {
    if ($currentUser['role'] === 'admin') {
        if ($teacherFilter) {
            $stmt = $db->prepare("SELECT a.*, u.nama as nama_guru FROM absensi a JOIN users u ON a.user_id = u.id WHERE MONTH(a.tanggal) = ? AND YEAR(a.tanggal) = ? AND a.user_id = ?");
            // Wait, for SQLite, MONTH() and YEAR() functions don't exist by default!
            // We should use SQLite date formatting or do query-time parsing.
            // Let's write standard portable query or check driver name.
            $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $monthStr = sprintf('%02d', $month);
                $datePrefix = "$year-$monthStr-%";
                $stmt = $db->prepare("SELECT a.*, u.nama as nama_guru FROM absensi a JOIN users u ON a.user_id = u.id WHERE a.tanggal LIKE ? AND a.user_id = ?");
                $stmt->execute([$datePrefix, $teacherFilter]);
            } else {
                $stmt = $db->prepare("SELECT a.*, u.nama as nama_guru FROM absensi a JOIN users u ON a.user_id = u.id WHERE MONTH(a.tanggal) = ? AND YEAR(a.tanggal) = ? AND a.user_id = ?");
                $stmt->execute([$month, $year, $teacherFilter]);
            }
        } else {
            $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $monthStr = sprintf('%02d', $month);
                $datePrefix = "$year-$monthStr-%";
                $stmt = $db->prepare("SELECT a.*, u.nama as nama_guru FROM absensi a JOIN users u ON a.user_id = u.id WHERE a.tanggal LIKE ?");
                $stmt->execute([$datePrefix]);
            } else {
                $stmt = $db->prepare("SELECT a.*, u.nama as nama_guru FROM absensi a JOIN users u ON a.user_id = u.id WHERE MONTH(a.tanggal) = ? AND YEAR(a.tanggal) = ?");
                $stmt->execute([$month, $year]);
            }
        }
    } else {
        // Guru queries their own attendance
        $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $monthStr = sprintf('%02d', $month);
            $datePrefix = "$year-$monthStr-%";
            $stmt = $db->prepare("SELECT a.*, u.nama as nama_guru FROM absensi a JOIN users u ON a.user_id = u.id WHERE a.tanggal LIKE ? AND a.user_id = ?");
            $stmt->execute([$datePrefix, $currentUser['id']]);
        } else {
            $stmt = $db->prepare("SELECT a.*, u.nama as nama_guru FROM absensi a JOIN users u ON a.user_id = u.id WHERE MONTH(a.tanggal) = ? AND YEAR(a.tanggal) = ? AND a.user_id = ?");
            $stmt->execute([$month, $year, $currentUser['id']]);
        }
    }
    
    $rows = $stmt->fetchAll();
    // Index attendances by day
    foreach ($rows as $row) {
        $day = intval(date('d', strtotime($row['tanggal'])));
        $attendances[$day][] = $row;
    }
} catch (Exception $e) {
    $error = 'Gagal mengambil data kehadiran: ' . $e->getMessage();
}

// Generate calendar helper variables
$firstDayOfMonth = mktime(0, 0, 0, $month, 1, $year);
$numberDays = intval(date('t', $firstDayOfMonth));
$dateComponents = getdate($firstDayOfMonth);
$dayOfWeek = $dateComponents['wday']; // 0 (Sunday) to 6 (Saturday)
// Convert Sunday=0 to Monday=0, Sunday=6
$dayOfWeek = ($dayOfWeek + 6) % 7;

$pageTitle = 'Kalender LMS';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kalender Kehadiran - LMS C4.5</title>
    <link rel="stylesheet" href="<?php echo $base; ?>assets/css/style.css">
    <style>
        .legend-container {
            display: flex;
            gap: 16px;
            margin-bottom: 20px;
            flex-wrap: wrap;
            font-size: 13px;
        }
        .legend-item {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .legend-color {
            width: 14px;
            height: 14px;
            border-radius: 4px;
        }
        .teacher-badge-list {
            display: flex;
            flex-direction: column;
            gap: 4px;
            margin-top: 4px;
            max-height: 50px;
            overflow-y: auto;
        }
        .teacher-mini-badge {
            font-size: 9px;
            padding: 2px 4px;
            border-radius: 4px;
            background: rgba(255, 255, 255, 0.08);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 100%;
        }
    </style>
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
                <!-- Filters (only for Admin) -->
                <?php if ($currentUser['role'] === 'admin'): ?>
                    <div class="content-card glass" style="margin-bottom: 24px;">
                        <div class="card-title">Filter Kalender</div>
                        <form action="calendar.php" method="GET" style="display: flex; gap: 16px; align-items: flex-end; flex-wrap: wrap;">
                            <input type="hidden" name="month" value="<?php echo $month; ?>">
                            <input type="hidden" name="year" value="<?php echo $year; ?>">
                            <div class="form-group" style="margin-bottom: 0; min-width: 250px;">
                                <label for="guru_id" class="form-label">Tampilkan Guru</label>
                                <select name="guru_id" id="guru_id" class="form-control" onchange="this.form.submit()">
                                    <option value="">Semua Guru (Tampilkan Ringkasan)</option>
                                    <?php foreach ($teachersList as $t): ?>
                                        <option value="<?php echo $t['id']; ?>" <?php echo $teacherFilter === intval($t['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($t['nama']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <a href="calendar.php" class="btn btn-secondary">Reset</a>
                        </form>
                    </div>
                <?php endif; ?>

                <!-- Calendar Main Card -->
                <div class="content-card glass">
                    <div class="calendar-wrapper">
                        <!-- Navigation Header -->
                        <div class="calendar-header">
                            <h2 style="font-size: 20px; font-weight: 700;">
                                <?php echo $monthNames[$month] . ' ' . $year; ?>
                            </h2>
                            <div style="display: flex; gap: 8px;">
                                <a href="calendar.php?month=<?php echo $prevMonth; ?>&year=<?php echo $prevYear; ?><?php echo $teacherFilter ? '&guru_id='.$teacherFilter : ''; ?>" class="btn btn-secondary" style="padding: 8px 16px; font-size: 13px;">
                                    &larr; Bulan Lalu
                                </a>
                                <a href="calendar.php?month=<?php echo date('m'); ?>&year=<?php echo date('Y'); ?><?php echo $teacherFilter ? '&guru_id='.$teacherFilter : ''; ?>" class="btn btn-secondary" style="padding: 8px 16px; font-size: 13px;">
                                    Hari Ini
                                </a>
                                <a href="calendar.php?month=<?php echo $nextMonth; ?>&year=<?php echo $nextYear; ?><?php echo $teacherFilter ? '&guru_id='.$teacherFilter : ''; ?>" class="btn btn-secondary" style="padding: 8px 16px; font-size: 13px;">
                                    Bulan Depan &rarr;
                                </a>
                            </div>
                        </div>

                        <!-- Legend -->
                        <div class="legend-container">
                            <div class="legend-item">
                                <div class="legend-color" style="background: var(--success);"></div>
                                <span>Tepat Waktu (Hadir)</span>
                            </div>
                            <div class="legend-item">
                                <div class="legend-color" style="background: var(--warning);"></div>
                                <span>Terlambat</span>
                            </div>
                            <div class="legend-item">
                                <div class="legend-color" style="background: #f59e0b; opacity: 0.7;"></div>
                                <span>Izin / Sakit</span>
                            </div>
                            <div class="legend-item">
                                <div class="legend-color" style="background: var(--danger);"></div>
                                <span>Tanpa Keterangan / Alpa</span>
                            </div>
                        </div>

                        <?php if ($error !== ''): ?>
                            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                        <?php endif; ?>

                        <!-- Calendar Grid -->
                        <div class="calendar-grid">
                            <!-- Weekdays labels -->
                            <div class="calendar-day-label">Senin</div>
                            <div class="calendar-day-label">Selasa</div>
                            <div class="calendar-day-label">Rabu</div>
                            <div class="calendar-day-label">Kamis</div>
                            <div class="calendar-day-label">Jumat</div>
                            <div class="calendar-day-label text-danger">Sabtu</div>
                            <div class="calendar-day-label text-danger">Minggu</div>

                            <!-- Padding days -->
                            <?php for ($i = 0; $i < $dayOfWeek; $i++): ?>
                                <div class="calendar-day empty"></div>
                            <?php endfor; ?>

                            <!-- Days of month -->
                            <?php 
                            $currentDay = 1;
                            while ($currentDay <= $numberDays):
                                $dayDate = sprintf('%04d-%02d-%02d', $year, $month, $currentDay);
                                $isWeekend = (date('N', strtotime($dayDate)) >= 6);
                                $isPast = (strtotime($dayDate) < strtotime(date('Y-m-d')));
                                $isToday = ($dayDate === date('Y-m-d'));

                                $dayLogs = $attendances[$currentDay] ?? [];
                                $dayClass = '';
                                $dayStatusLabel = '';
                                $statusStyle = '';

                                if (!empty($dayLogs)) {
                                    // Attendances exist on this day
                                    // For simplicity in display, show status of first record or a counter
                                    $firstLog = $dayLogs[0];
                                    if ($firstLog['status_kehadiran'] === 'Hadir') {
                                        if ($firstLog['status_keterlambatan'] === 'Tepat Waktu') {
                                            $dayStatusLabel = 'Tepat Waktu';
                                            $statusStyle = 'background: rgba(16, 185, 129, 0.15); color: var(--success); border: 1px solid var(--success);';
                                        } else {
                                            $dayStatusLabel = 'Terlambat';
                                            $statusStyle = 'background: rgba(245, 158, 11, 0.15); color: var(--warning); border: 1px solid var(--warning);';
                                        }
                                    } else {
                                        $dayStatusLabel = $firstLog['status_kehadiran']; // Sakit / Izin
                                        $statusStyle = 'background: rgba(245, 158, 11, 0.1); color: #f59e0b; border: 1px solid #f59e0b;';
                                    }
                                } elseif ($isPast && !$isWeekend) {
                                    // Past day, no attendance record, and not a weekend => Alpha
                                    $dayStatusLabel = 'Alpa';
                                    $statusStyle = 'background: rgba(239, 68, 68, 0.15); color: var(--danger); border: 1px solid var(--danger);';
                                }
                                ?>
                                <div class="calendar-day" style="<?php echo $isToday ? 'border-color: var(--primary); box-shadow: 0 0 10px var(--primary-glow);' : ''; ?>">
                                    <div style="display: flex; justify-content: space-between; width: 100%;">
                                        <span class="calendar-day-number <?php echo $isWeekend ? 'text-danger' : ''; ?>">
                                            <?php echo $currentDay; ?>
                                        </span>
                                        <?php if ($isToday): ?>
                                            <span style="font-size: 9px; font-weight: bold; color: var(--primary); text-transform: uppercase;">Hari Ini</span>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($currentUser['role'] === 'guru' || $teacherFilter): ?>
                                        <!-- Single User View -->
                                        <?php if ($dayStatusLabel !== ''): ?>
                                            <span class="calendar-day-status" style="<?php echo $statusStyle; ?>">
                                                <?php echo $dayStatusLabel; ?>
                                                <?php if (!empty($dayLogs) && $dayLogs[0]['status_kehadiran'] === 'Hadir'): ?>
                                                    <div style="font-size: 8px; font-weight: normal; margin-top: 1px;">
                                                        <?php echo date('H:i', strtotime($dayLogs[0]['jam_masuk'])); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <!-- Admin Overview (multiple users) -->
                                        <?php if (!empty($dayLogs)): ?>
                                            <span class="calendar-day-status" style="background: rgba(99, 102, 241, 0.15); color: var(--primary); border: 1px solid var(--primary);">
                                                <?php echo count($dayLogs); ?> Hadir
                                            </span>
                                            <div class="teacher-badge-list">
                                                <?php foreach ($dayLogs as $log): ?>
                                                    <span class="teacher-mini-badge" title="<?php echo htmlspecialchars($log['nama_guru']); ?>: <?php echo $log['status_keterlambatan']; ?>">
                                                        <?php echo htmlspecialchars($log['nama_guru']); ?>
                                                    </span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php elseif ($isPast && !$isWeekend): ?>
                                            <span class="calendar-day-status" style="background: rgba(239, 68, 68, 0.15); color: var(--danger); border: 1px solid var(--danger);">
                                                Alpa (Semua)
                                            </span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                                <?php 
                                $currentDay++;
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
