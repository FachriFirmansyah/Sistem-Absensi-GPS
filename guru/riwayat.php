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

// Month & Year Filter
$filterMonth = isset($_GET['month']) ? intval($_GET['month']) : intval(date('m'));
$filterYear = isset($_GET['year']) ? intval($_GET['year']) : intval(date('Y'));

$monthNames = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];

try {
    // Fetch logs with filter
    $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $monthStr = sprintf('%02d', $filterMonth);
        $datePrefix = "$filterYear-$monthStr-%";
        $stmt = $db->prepare("SELECT * FROM absensi WHERE user_id = ? AND tanggal LIKE ? ORDER BY tanggal DESC, jam_masuk DESC");
        $stmt->execute([$currentUser['id'], $datePrefix]);
    } else {
        $stmt = $db->prepare("SELECT * FROM absensi WHERE user_id = ? AND MONTH(tanggal) = ? AND YEAR(tanggal) = ? ORDER BY tanggal DESC, jam_masuk DESC");
        $stmt->execute([$currentUser['id'], $filterMonth, $filterYear]);
    }
    $logs = $stmt->fetchAll();
} catch (Exception $e) {
    $error = 'Gagal memuat riwayat absensi: ' . $e->getMessage();
    $logs = [];
}

$pageTitle = 'Riwayat Absensi';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Absensi - LMS C4.5</title>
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
                <!-- Filter Section -->
                <div class="content-card glass" style="margin-bottom: 24px;">
                    <div class="card-title">Filter Riwayat</div>
                    <form action="riwayat.php" method="GET" style="display: flex; gap: 16px; align-items: flex-end; flex-wrap: wrap;">
                        <div class="form-group" style="margin-bottom: 0; min-width: 150px;">
                            <label for="month" class="form-label">Bulan</label>
                            <select name="month" id="month" class="form-control">
                                <?php foreach ($monthNames as $num => $name): ?>
                                    <option value="<?php echo $num; ?>" <?php echo $filterMonth === $num ? 'selected' : ''; ?>>
                                        <?php echo $name; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group" style="margin-bottom: 0; min-width: 120px;">
                            <label for="year" class="form-label">Tahun</label>
                            <select name="year" id="year" class="form-control">
                                <?php 
                                $startYear = intval(date('Y')) - 3;
                                $endYear = intval(date('Y'));
                                for ($y = $endYear; $y >= $startYear; $y--):
                                ?>
                                    <option value="<?php echo $y; ?>" <?php echo $filterYear === $y ? 'selected' : ''; ?>>
                                        <?php echo $y; ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-primary" style="height: 45px;">
                            Terapkan Filter
                        </button>
                        <a href="riwayat.php" class="btn btn-secondary">Reset</a>
                    </form>
                </div>

                <!-- History Table Card -->
                <div class="content-card glass">
                    <div class="card-title">
                        <span>Catatan Kehadiran Anda</span>
                        <span style="font-size: 13px; font-weight: normal; color: var(--text-muted);">
                            Total: <?php echo count($logs); ?> hari hadir
                        </span>
                    </div>

                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                    <?php endif; ?>

                    <div class="table-responsive">
                        <?php if (empty($logs)): ?>
                            <div style="text-align: center; padding: 48px 0; color: var(--text-muted);">
                                <svg width="48" height="48" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="margin-bottom: 12px; opacity: 0.5;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path></svg>
                                <p>Tidak ada catatan kehadiran pada bulan/tahun yang dipilih.</p>
                            </div>
                        <?php else: ?>
                            <table>
                                <thead>
                                    <tr>
                                        <th>Hari & Tanggal</th>
                                        <th>Jam Check-in</th>
                                        <th>Jarak Geotag</th>
                                        <th>Koordinat</th>
                                        <th>Status Kehadiran</th>
                                        <th>Status Waktu</th>
                                        <th>Catatan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($logs as $log): 
                                        $dayName = date('l', strtotime($log['tanggal']));
                                        // Translate to Indonesian
                                        $daysIndo = [
                                            'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu',
                                            'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu', 'Sunday' => 'Minggu'
                                        ];
                                        $dayNameIndo = $daysIndo[$dayName] ?? $dayName;
                                    ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo $dayNameIndo; ?></strong>, 
                                                <span style="color: var(--text-muted);"><?php echo date('d-m-Y', strtotime($log['tanggal'])); ?></span>
                                            </td>
                                            <td>
                                                <strong><?php echo date('H:i:s', strtotime($log['jam_masuk'])); ?></strong>
                                            </td>
                                            <td>
                                                <span class="badge badge-primary">
                                                    <?php echo $log['jarak']; ?> meter
                                                </span>
                                            </td>
                                            <td style="font-family: monospace; font-size: 12px; color: var(--text-muted);">
                                                <?php echo round($log['latitude'], 6) . ', ' . round($log['longitude'], 6); ?>
                                            </td>
                                            <td>
                                                <span class="badge badge-success">
                                                    <?php echo $log['status_kehadiran']; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge <?php echo $log['status_keterlambatan'] === 'Tepat Waktu' ? 'badge-success' : 'badge-warning'; ?>">
                                                    <?php echo $log['status_keterlambatan']; ?>
                                                </span>
                                            </td>
                                            <td style="font-size: 13px; max-width: 150px; text-overflow: ellipsis; overflow: hidden; white-space: nowrap;">
                                                <?php echo htmlspecialchars($log['keterangan'] ?? '-'); ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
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
