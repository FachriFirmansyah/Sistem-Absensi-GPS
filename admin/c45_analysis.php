<?php
$base = '../';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/C45.php';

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
$activeTab = $_GET['tab'] ?? 'dataset';

// CRUD training dataset handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['btn_add_dataset'])) {
    $hari = $_POST['hari'] ?? '';
    $keterlambatan = $_POST['keterlambatan'] ?? '';
    $jarak = $_POST['jarak'] ?? '';
    $frekuensi = $_POST['frekuensi'] ?? '';
    $kelas = $_POST['kelas'] ?? '';

    if ($hari === '' || $keterlambatan === '' || $jarak === '' || $frekuensi === '' || $kelas === '') {
        $error = 'Semua atribut dataset wajib diisi.';
    } else {
        try {
            $stmt = $db->prepare("INSERT INTO c45_dataset (hari, keterlambatan, jarak, frekuensi, kelas) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$hari, $keterlambatan, $jarak, $frekuensi, $kelas]);
            $message = 'Data training berhasil ditambahkan.';
            $activeTab = 'dataset';
        } catch (Exception $e) {
            $error = 'Gagal menyimpan data training: ' . $e->getMessage();
        }
    }
}

// Delete record dataset
if (isset($_GET['del_id'])) {
    $delId = intval($_GET['del_id']);
    try {
        $stmt = $db->prepare("DELETE FROM c45_dataset WHERE id = ?");
        $stmt->execute([$delId]);
        $message = 'Data training berhasil dihapus.';
        $activeTab = 'dataset';
    } catch (Exception $e) {
        $error = 'Gagal menghapus data training: ' . $e->getMessage();
    }
}

// Fetch all dataset training
$dataset = [];
try {
    $dataset = $db->query("SELECT * FROM c45_dataset ORDER BY id DESC")->fetchAll();
} catch (Exception $e) {
    $error = 'Gagal memuat dataset: ' . $e->getMessage();
}

// C4.5 Build & Run
$tree = null;
$rules = [];
$c45 = null;

if (!empty($dataset)) {
    $attributes = ['hari', 'keterlambatan', 'jarak', 'frekuensi'];
    $targetClass = 'kelas';
    $c45 = new C45($dataset, $attributes, $targetClass);
    $tree = $c45->run();
    $rules = $c45->getRules();
}

// Predict manual input if submitted
$predictionResult = '';
$testInstance = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['btn_predict']) && $c45) {
    $testInstance = [
        'hari' => $_POST['test_hari'] ?? '',
        'keterlambatan' => $_POST['test_keterlambatan'] ?? '',
        'jarak' => $_POST['test_jarak'] ?? '',
        'frekuensi' => $_POST['test_frekuensi'] ?? ''
    ];
    $predictionResult = $c45->classify($tree, $testInstance);
    $activeTab = 'tree';
}

// Calculate actual teacher behavior for predictive analysis
$teachersAnalysis = [];
if ($c45) {
    try {
        // Fetch all teachers
        $teachers = $db->query("SELECT id, nama, foto FROM users WHERE role = 'guru'")->fetchAll();
        
        foreach ($teachers as $t) {
            $tid = $t['id'];
            
            // Check logs for this teacher
            // Total school days this month (approx or actual)
            $stmtLogs = $db->prepare("SELECT * FROM absensi WHERE user_id = ? AND status_kehadiran = 'Hadir'");
            $stmtLogs->execute([$tid]);
            $logs = $stmtLogs->fetchAll();
            
            $totalPresent = count($logs);
            
            // Default parameters if no attendance yet
            if ($totalPresent === 0) {
                $teachersAnalysis[] = [
                    'nama' => $t['nama'],
                    'foto' => $t['foto'],
                    'hari' => 'Awal Pekan',
                    'keterlambatan' => 'Ya',
                    'jarak' => 'Sedang',
                    'frekuensi' => 'Rendah',
                    'pola_prediksi' => 'Kurang Disiplin',
                    'is_dummy' => true
                ];
                continue;
            }

            // 1. Calculate attribute "frekuensi" (Attendance frequency rate)
            // Assuming 22 work days in a month
            $rate = ($totalPresent / 20) * 100;
            $frekuensiAttr = 'Rendah';
            if ($rate >= 90) {
                $frekuensiAttr = 'Tinggi';
            } elseif ($rate >= 70) {
                $frekuensiAttr = 'Sedang';
            }

            // 2. Calculate attribute "keterlambatan" (Late check-in rate)
            $lateCount = 0;
            foreach ($logs as $log) {
                if ($log['status_keterlambatan'] === 'Terlambat') {
                    $lateCount++;
                }
            }
            $lateRatio = $totalPresent > 0 ? ($lateCount / $totalPresent) : 0;
            $keterlambatanAttr = ($lateRatio >= 0.2) ? 'Ya' : 'Tidak'; // Late more than 20% of times

            // 3. Calculate attribute "jarak" (Average distance)
            $totalDistance = 0;
            foreach ($logs as $log) {
                $totalDistance += $log['jarak'];
            }
            $avgDistance = $totalPresent > 0 ? ($totalDistance / $totalPresent) : 0;
            
            $jarakAttr = 'Sedang';
            if ($avgDistance <= 100) {
                $jarakAttr = 'Sangat Dekat';
            } elseif ($avgDistance <= 300) {
                $jarakAttr = 'Dekat';
            }

            // 4. Calculate attribute "hari" (Most frequent day type)
            // Group by weekday type
            $earlyCount = 0; // Mon-Tue
            $midCount = 0;   // Wed-Thu
            $lateWkCount = 0; // Fri
            foreach ($logs as $log) {
                $dayNum = date('N', strtotime($log['tanggal']));
                if ($dayNum <= 2) $earlyCount++;
                elseif ($dayNum <= 4) $midCount++;
                else $lateWkCount++;
            }
            $max = max($earlyCount, $midCount, $lateWkCount);
            if ($max === $earlyCount) $hariAttr = 'Awal Pekan';
            elseif ($max === $midCount) $hariAttr = 'Tengah Pekan';
            else $hariAttr = 'Akhir Pekan';

            // Feed actual teacher metrics into classification model
            $teacherVector = [
                'hari' => $hariAttr,
                'keterlambatan' => $keterlambatanAttr,
                'jarak' => $jarakAttr,
                'frekuensi' => $frekuensiAttr
            ];
            $predictedClass = $c45->classify($tree, $teacherVector);

            $teachersAnalysis[] = [
                'nama' => $t['nama'],
                'foto' => $t['foto'],
                'hari' => $hariAttr,
                'keterlambatan' => $keterlambatanAttr,
                'jarak' => $jarakAttr,
                'frekuensi' => $frekuensiAttr,
                'pola_prediksi' => $predictedClass,
                'is_dummy' => false,
                'late_count' => $lateCount,
                'avg_dist' => round($avgDistance, 1),
                'present_count' => $totalPresent
            ];
        }
    } catch (Exception $e) {
        $error = 'Gagal memproses analisis guru: ' . $e->getMessage();
    }
}

$pageTitle = 'Analisis Pola C4.5';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analisis C4.5 - LMS C4.5</title>
    <link rel="stylesheet" href="<?php echo $base; ?>assets/css/style.css">
    <style>
        .tabs-header {
            display: flex;
            gap: 8px;
            border-bottom: 2px solid var(--border-color);
            margin-bottom: 24px;
        }
        .tab-btn {
            background: none;
            border: none;
            color: var(--text-muted);
            padding: 12px 24px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            border-bottom: 3px solid transparent;
            transition: all 0.2s;
        }
        .tab-btn.active, .tab-btn:hover {
            color: var(--text-main);
            border-bottom-color: var(--primary);
        }
        
        .c45-rules-list {
            list-style: none;
            padding: 0;
        }
        .c45-rule-item {
            padding: 12px;
            margin-bottom: 8px;
            border-radius: 8px;
            background: rgba(255,255,255,0.02);
            border-left: 3px solid var(--primary);
            font-size: 13px;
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
                <!-- Navigation Tabs -->
                <div class="tabs-header">
                    <button onclick="switchTab('dataset')" class="tab-btn <?php echo $activeTab === 'dataset' ? 'active' : ''; ?>" id="tab-dataset-btn">Dataset Training</button>
                    <button onclick="switchTab('tree')" class="tab-btn <?php echo $activeTab === 'tree' ? 'active' : ''; ?>" id="tab-tree-btn">Pohon Keputusan & Simulasi</button>
                    <button onclick="switchTab('guru')" class="tab-btn <?php echo $activeTab === 'guru' ? 'active' : ''; ?>" id="tab-guru-btn">Hasil Analisis Guru</button>
                </div>

                <?php if ($message !== ''): ?>
                    <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
                <?php endif; ?>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <!-- Tab 1: Dataset Training CRUD -->
                <div id="tab-dataset" style="display: <?php echo $activeTab === 'dataset' ? 'block' : 'none'; ?>;">
                    <div class="card-grid">
                        <div class="content-card glass">
                            <div class="card-title">Data Training C4.5</div>
                            <div class="table-responsive">
                                <?php if (empty($dataset)): ?>
                                    <p style="color: var(--text-muted); text-align: center; padding: 24px;">Dataset kosong. Silakan masukkan data di panel kanan.</p>
                                <?php else: ?>
                                    <table>
                                        <thead>
                                            <tr>
                                                <th>No</th>
                                                <th>Hari</th>
                                                <th>Terlambat</th>
                                                <th>Jarak</th>
                                                <th>Frekuensi</th>
                                                <th>Hasil Pola (Kelas)</th>
                                                <th>Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php $no = 1; foreach ($dataset as $row): ?>
                                                <tr>
                                                    <td><?php echo $no++; ?></td>
                                                    <td><?php echo htmlspecialchars($row['hari']); ?></td>
                                                    <td>
                                                        <span class="badge <?php echo $row['keterlambatan'] === 'Ya' ? 'badge-danger' : 'badge-success'; ?>">
                                                            <?php echo htmlspecialchars($row['keterlambatan']); ?>
                                                        </span>
                                                    </td>
                                                    <td><?php echo htmlspecialchars($row['jarak']); ?></td>
                                                    <td><?php echo htmlspecialchars($row['frekuensi']); ?></td>
                                                    <td>
                                                        <span class="badge <?php 
                                                            if ($row['kelas'] === 'Disiplin') echo 'badge-success';
                                                            elseif ($row['kelas'] === 'Cukup Disiplin') echo 'badge-warning';
                                                            else echo 'badge-danger';
                                                        ?>">
                                                            <?php echo htmlspecialchars($row['kelas']); ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <a href="c45_analysis.php?tab=dataset&del_id=<?php echo $row['id']; ?>" class="btn btn-danger" style="padding: 4px 8px; font-size: 11px; background: rgba(239, 68, 68, 0.15); color: var(--danger); border: 1px solid rgba(239, 68, 68, 0.3);" onclick="return confirm('Hapus data ini?')">Hapus</a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="content-card glass" style="height: fit-content;">
                            <div class="card-title">Tambah Data Dataset</div>
                            <form action="c45_analysis.php" method="POST">
                                <div class="form-group">
                                    <label for="hari" class="form-label">Hari</label>
                                    <select name="hari" id="hari" class="form-control">
                                        <option value="Awal Pekan">Awal Pekan (Senin - Selasa)</option>
                                        <option value="Tengah Pekan">Tengah Pekan (Rabu - Kamis)</option>
                                        <option value="Akhir Pekan">Akhir Pekan (Jumat)</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="keterlambatan" class="form-label">Keterlambatan</label>
                                    <select name="keterlambatan" id="keterlambatan" class="form-control">
                                        <option value="Tidak">Tidak Terlambat</option>
                                        <option value="Ya">Terlambat</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="jarak" class="form-label">Jarak</label>
                                    <select name="jarak" id="jarak" class="form-control">
                                        <option value="Sangat Dekat">Sangat Dekat (&le; 100m)</option>
                                        <option value="Dekat">Dekat (101m - 300m)</option>
                                        <option value="Sedang">Sedang (301m - 500m)</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="frekuensi" class="form-label">Frekuensi Kehadiran</label>
                                    <select name="frekuensi" id="frekuensi" class="form-control">
                                        <option value="Tinggi">Tinggi (&ge; 90%)</option>
                                        <option value="Sedang">Sedang (70% - 89%)</option>
                                        <option value="Rendah">Rendah (&lt; 70%)</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="kelas" class="form-label">Hasil Pola (Kelas)</label>
                                    <select name="kelas" id="kelas" class="form-control">
                                        <option value="Disiplin">Disiplin</option>
                                        <option value="Cukup Disiplin">Cukup Disiplin</option>
                                        <option value="Kurang Disiplin">Kurang Disiplin</option>
                                    </select>
                                </div>
                                <button type="submit" name="btn_add_dataset" class="btn btn-primary" style="width: 100%; margin-top: 16px;">
                                    Simpan Data Training
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Tab 2: Decision Tree Visualizer & Simulation Test -->
                <div id="tab-tree" style="display: <?php echo $activeTab === 'tree' ? 'block' : 'none'; ?>;">
                    <div class="card-grid">
                        <!-- Left: Visual Tree -->
                        <div class="content-card glass">
                            <div class="card-title">Visualisasi Pohon Keputusan C4.5</div>
                            
                            <?php if ($tree): ?>
                                <div style="overflow-x: auto; padding: 12px 0;">
                                    <?php echo $c45->renderHTML($tree); ?>
                                </div>
                                
                                <div class="card-title" style="margin-top: 32px;">Aturan Klasifikasi (Rules)</div>
                                <ul class="c45-rules-list">
                                    <?php foreach ($rules as $r): ?>
                                        <li class="c45-rule-item">
                                            <strong>IF</strong> 
                                            <?php 
                                            $conds = [];
                                            foreach ($r['conditions'] as $attr => $val) {
                                                $conds[] = "<span class='text-primary'>$attr</span> = '$val'";
                                            }
                                            echo implode(' <strong>AND</strong> ', $conds);
                                            ?>
                                            <strong>THEN</strong> Kelas = 
                                            <span class="badge <?php 
                                                if ($r['class'] === 'Disiplin') echo 'badge-success';
                                                elseif ($r['class'] === 'Cukup Disiplin') echo 'badge-warning';
                                                else echo 'badge-danger';
                                            ?>">
                                                <?php echo htmlspecialchars($r['class']); ?>
                                            </span>
                                            <small style="color: var(--text-muted);"> (dari <?php echo $r['count']; ?> kasus)</small>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <p style="color: var(--text-muted);">Masukkan dataset terlebih dahulu untuk menghasilkan pohon keputusan.</p>
                            <?php endif; ?>
                        </div>

                        <!-- Right: Predict Test simulation -->
                        <div class="content-card glass" style="height: fit-content;">
                            <div class="card-title">Simulasi Klasifikasi</div>
                            <?php if ($tree): ?>
                                <form action="c45_analysis.php?tab=tree" method="POST">
                                    <div class="form-group">
                                        <label for="test_hari" class="form-label">Hari</label>
                                        <select name="test_hari" id="test_hari" class="form-control">
                                            <option value="Awal Pekan" <?php echo ($testInstance['hari'] ?? '') === 'Awal Pekan' ? 'selected' : ''; ?>>Awal Pekan (Senin - Selasa)</option>
                                            <option value="Tengah Pekan" <?php echo ($testInstance['hari'] ?? '') === 'Tengah Pekan' ? 'selected' : ''; ?>>Tengah Pekan (Rabu - Kamis)</option>
                                            <option value="Akhir Pekan" <?php echo ($testInstance['hari'] ?? '') === 'Akhir Pekan' ? 'selected' : ''; ?>>Akhir Pekan (Jumat)</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="test_keterlambatan" class="form-label">Keterlambatan</label>
                                        <select name="test_keterlambatan" id="test_keterlambatan" class="form-control">
                                            <option value="Tidak" <?php echo ($testInstance['keterlambatan'] ?? '') === 'Tidak' ? 'selected' : ''; ?>>Tidak Terlambat</option>
                                            <option value="Ya" <?php echo ($testInstance['keterlambatan'] ?? '') === 'Ya' ? 'selected' : ''; ?>>Terlambat</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="test_jarak" class="form-label">Jarak</label>
                                        <select name="test_jarak" id="test_jarak" class="form-control">
                                            <option value="Sangat Dekat" <?php echo ($testInstance['jarak'] ?? '') === 'Sangat Dekat' ? 'selected' : ''; ?>>Sangat Dekat (&le; 100m)</option>
                                            <option value="Dekat" <?php echo ($testInstance['jarak'] ?? '') === 'Dekat' ? 'selected' : ''; ?>>Dekat (101m - 300m)</option>
                                            <option value="Sedang" <?php echo ($testInstance['jarak'] ?? '') === 'Sedang' ? 'selected' : ''; ?>>Sedang (301m - 500m)</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="test_frekuensi" class="form-label">Frekuensi</label>
                                        <select name="test_frekuensi" id="test_frekuensi" class="form-control">
                                            <option value="Tinggi" <?php echo ($testInstance['frekuensi'] ?? '') === 'Tinggi' ? 'selected' : ''; ?>>Tinggi (&ge; 90%)</option>
                                            <option value="Sedang" <?php echo ($testInstance['frekuensi'] ?? '') === 'Sedang' ? 'selected' : ''; ?>>Sedang (70% - 89%)</option>
                                            <option value="Rendah" <?php echo ($testInstance['frekuensi'] ?? '') === 'Rendah' ? 'selected' : ''; ?>>Rendah (&lt; 70%)</option>
                                        </select>
                                    </div>
                                    <button type="submit" name="btn_predict" class="btn btn-primary" style="width: 100%; margin-top: 16px;">
                                        Uji Klasifikasi C4.5
                                    </button>
                                </form>

                                <?php if ($predictionResult !== ''): ?>
                                    <div class="content-card glass" style="margin-top: 24px; padding: 16px; border: 1px solid var(--primary); text-align: center;">
                                        <div style="font-size: 13px; color: var(--text-muted); margin-bottom: 4px;">Hasil Klasifikasi Model:</div>
                                        <div class="badge <?php 
                                            if ($predictionResult === 'Disiplin') echo 'badge-success';
                                            elseif ($predictionResult === 'Cukup Disiplin') echo 'badge-warning';
                                            else echo 'badge-danger';
                                        ?>" style="font-size: 16px; padding: 8px 16px;">
                                            <?php echo htmlspecialchars($predictionResult); ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <p style="color: var(--text-muted);">Fitur simulasi tidak aktif tanpa pohon keputusan.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Tab 3: Actual Teacher Performance Analysis -->
                <div id="tab-guru" style="display: <?php echo $activeTab === 'guru' ? 'block' : 'none'; ?>;">
                    <div class="content-card glass">
                        <div class="card-title">
                            <span>Hasil Analisis Klasifikasi Riwayat Absensi Guru</span>
                            <span style="font-weight: normal; font-size: 13px; color: var(--text-muted);">Diperbarui otomatis berdasarkan log aktual</span>
                        </div>
                        
                        <p style="font-size: 13px; color: var(--text-muted); margin-bottom: 20px; line-height: 1.6;">
                            Tabel ini menampilkan hasil pemetaan perilaku riwayat absensi aktual guru bulan ini ke dalam 4 atribut C4.5 (Hari kehadiran terbanyak, Tingkat keterlambatan, Jarak rata-rata saat check-in, dan Rasio kehadiran). Nilai tersebut kemudian diklasifikasikan menggunakan Decision Tree C4.5 yang telah dibangun.
                        </p>

                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Guru</th>
                                        <th>Log Hadir</th>
                                        <th>Hari Terbanyak</th>
                                        <th>Rasio Terlambat</th>
                                        <th>Rata Jarak</th>
                                        <th>Frekuensi Kehadiran</th>
                                        <th>Prediksi Pola (Hasil C4.5)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($teachersAnalysis as $ta): ?>
                                        <tr>
                                            <td style="display: flex; align-items: center; gap: 8px;">
                                                <img src="<?php echo $base . htmlspecialchars($ta['foto']); ?>" alt="Avatar" style="width: 32px; height: 32px; border-radius: 50%; object-fit: cover;">
                                                <strong><?php echo htmlspecialchars($ta['nama']); ?></strong>
                                            </td>
                                            <td>
                                                <?php if (isset($ta['is_dummy']) && $ta['is_dummy']): ?>
                                                    <span class="badge badge-danger">0 Absen</span>
                                                <?php else: ?>
                                                    <span class="badge badge-primary"><?php echo $ta['present_count']; ?> Kali</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($ta['hari']); ?></td>
                                            <td>
                                                <?php if (isset($ta['is_dummy']) && $ta['is_dummy']): ?>
                                                    -
                                                <?php else: ?>
                                                    <?php echo $ta['keterlambatan'] === 'Ya' ? 'Kerap Terlambat' : 'Tepat Waktu'; ?>
                                                    <small class="opacity-75" style="display: block;">(<?php echo $ta['late_count']; ?> kali)</small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (isset($ta['is_dummy']) && $ta['is_dummy']): ?>
                                                    -
                                                <?php else: ?>
                                                    <?php echo htmlspecialchars($ta['jarak']); ?>
                                                    <small class="opacity-75" style="display: block;">(avg: <?php echo $ta['avg_dist']; ?>m)</small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge <?php 
                                                    if ($ta['frekuensi'] === 'Tinggi') echo 'badge-success';
                                                    elseif ($ta['frekuensi'] === 'Sedang') echo 'badge-warning';
                                                    else echo 'badge-danger';
                                                ?>">
                                                    <?php echo htmlspecialchars($ta['frekuensi']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge <?php 
                                                    if ($ta['pola_prediksi'] === 'Disiplin') echo 'badge-success';
                                                    elseif ($ta['pola_prediksi'] === 'Cukup Disiplin') echo 'badge-warning';
                                                    else echo 'badge-danger';
                                                ?>" style="padding: 6px 12px; font-weight: 700;">
                                                    <?php echo htmlspecialchars($ta['pola_prediksi']); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <?php include __DIR__ . '/../components/footer.php'; ?>
        </main>
    </div>

    <script src="<?php echo $base; ?>assets/js/app.js"></script>
    <script>
        function switchTab(tabId) {
            // Hide all tabs
            document.getElementById('tab-dataset').style.display = 'none';
            document.getElementById('tab-tree').style.display = 'none';
            document.getElementById('tab-guru').style.display = 'none';
            
            // Remove active classes
            document.getElementById('tab-dataset-btn').classList.remove('active');
            document.getElementById('tab-tree-btn').classList.remove('active');
            document.getElementById('tab-guru-btn').classList.remove('active');
            
            // Show selected tab
            document.getElementById('tab-' + tabId).style.display = 'block';
            document.getElementById('tab-' + tabId + '-btn').classList.add('active');
            
            // Update URL parameter without reloading
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tabId);
            window.history.pushState(null, '', url.toString());
        }
    </script>
</body>
</html>
