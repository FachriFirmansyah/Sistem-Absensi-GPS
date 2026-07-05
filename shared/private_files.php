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
$message = '';
$error = '';

// Form Upload Handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['private_file'])) {
    if ($_FILES['private_file']['error'] === UPLOAD_ERR_OK) {
        $fileTmp = $_FILES['private_file']['tmp_name'];
        $originalName = $_FILES['private_file']['name'];
        $fileSize = $_FILES['private_file']['size'];
        
        // Clean filename
        $cleanName = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $originalName);
        $fileExt = strtolower(pathinfo($cleanName, PATHINFO_EXTENSION));
        
        // Max size 10MB
        if ($fileSize > 10 * 1024 * 1024) {
            $error = 'Ukuran berkas terlalu besar. Maksimal 10MB.';
        } else {
            $newFileName = 'user_' . $currentUser['id'] . '_' . time() . '_' . $cleanName;
            $uploadDir = __DIR__ . '/../upload/private_files/';

            // Create dir if not exists
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            $targetPath = $uploadDir . $newFileName;
            if (move_uploaded_file($fileTmp, $targetPath)) {
                try {
                    $fileType = $_FILES['private_file']['type'];
                    if ($fileType === '') {
                        $fileType = 'application/octet-stream';
                    }

                    $stmt = $db->prepare("INSERT INTO private_files (user_id, filename, file_path, file_size, file_type) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([
                        $currentUser['id'],
                        $originalName,
                        'upload/private_files/' . $newFileName,
                        $fileSize,
                        $fileType
                    ]);
                    $message = 'Berkas berhasil diunggah ke ruang pribadi Anda.';
                } catch (Exception $e) {
                    $error = 'Gagal menyimpan info berkas di database: ' . $e->getMessage();
                }
            } else {
                $error = 'Gagal memindahkan berkas yang diunggah.';
            }
        }
    } else {
        $error = 'Kesalahan saat mengunggah berkas. Kode error: ' . $_FILES['private_file']['error'];
    }
}

// Download File Handler
if (isset($_GET['download'])) {
    $fileId = intval($_GET['download']);
    try {
        $stmt = $db->prepare("SELECT * FROM private_files WHERE id = ? AND user_id = ?");
        $stmt->execute([$fileId, $currentUser['id']]);
        $file = $stmt->fetch();

        if ($file) {
            $filePath = __DIR__ . '/../' . $file['file_path'];
            if (file_exists($filePath)) {
                header('Content-Description: File Transfer');
                header('Content-Type: ' . $file['file_type']);
                header('Content-Disposition: attachment; filename="' . basename($file['filename']) . '"');
                header('Expires: 0');
                header('Cache-Control: must-revalidate');
                header('Pragma: public');
                header('Content-Length: ' . $file['file_size']);
                readfile($filePath);
                exit;
            } else {
                $error = 'Berkas fisik tidak ditemukan di server.';
            }
        } else {
            $error = 'Berkas tidak ditemukan atau Anda tidak memiliki akses.';
        }
    } catch (Exception $e) {
        $error = 'Gagal mengunduh berkas: ' . $e->getMessage();
    }
}

// Delete File Handler
if (isset($_GET['delete'])) {
    $fileId = intval($_GET['delete']);
    try {
        $stmt = $db->prepare("SELECT * FROM private_files WHERE id = ? AND user_id = ?");
        $stmt->execute([$fileId, $currentUser['id']]);
        $file = $stmt->fetch();

        if ($file) {
            $filePath = __DIR__ . '/../' . $file['file_path'];
            // Delete record from DB
            $stmtDel = $db->prepare("DELETE FROM private_files WHERE id = ?");
            $stmtDel->execute([$fileId]);
            
            // Delete file from disk
            if (file_exists($filePath)) {
                unlink($filePath);
            }
            $message = 'Berkas berhasil dihapus.';
        } else {
            $error = 'Berkas tidak ditemukan atau Anda tidak memiliki akses.';
        }
    } catch (Exception $e) {
        $error = 'Gagal menghapus berkas: ' . $e->getMessage();
    }
}

// Fetch user files
try {
    $stmt = $db->prepare("SELECT * FROM private_files WHERE user_id = ? ORDER BY uploaded_at DESC");
    $stmt->execute([$currentUser['id']]);
    $files = $stmt->fetchAll();
} catch (Exception $e) {
    $files = [];
    $error = 'Gagal mengambil daftar berkas: ' . $e->getMessage();
}

// Helper to format file size
function formatBytes($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}

// Helper to get file icons based on extension/mime type
function getFileIconSVG($filename) {
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    
    // Default document icon SVG
    $docIcon = '<svg class="file-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>';
    
    switch ($ext) {
        case 'pdf':
            return '<svg class="file-icon" style="color: #ef4444;" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>';
        case 'doc':
        case 'docx':
            return '<svg class="file-icon" style="color: #3b82f6;" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path></svg>';
        case 'xls':
        case 'xlsx':
            return '<svg class="file-icon" style="color: #10b981;" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>';
        case 'png':
        case 'jpg':
        case 'jpeg':
        case 'gif':
            return '<svg class="file-icon" style="color: #a855f7;" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>';
        default:
            return $docIcon;
    }
}

$pageTitle = 'Private File';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Private File Vault - LMS C4.5</title>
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
                <!-- Upload Panel -->
                <div class="content-card glass" style="margin-bottom: 24px;">
                    <div class="card-title">Unggah Berkas Baru</div>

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

                    <form action="private_files.php" method="POST" enctype="multipart/form-data" style="display: flex; gap: 16px; align-items: flex-end; flex-wrap: wrap;">
                        <div class="form-group" style="flex-grow: 1; margin-bottom: 0; min-width: 250px;">
                            <label for="private_file" class="form-label">Pilih Berkas (Dokumen, Gambar, PDF - Maks 10MB)</label>
                            <input type="file" name="private_file" id="private_file" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-primary" style="height: 45px;">
                            <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                            Unggah Berkas
                        </button>
                    </form>
                </div>

                <!-- Files Vault Gallery -->
                <div class="content-card glass">
                    <div class="card-title">
                        <span>Berkas Pribadi Anda</span>
                        <span style="font-size: 13px; font-weight: normal; color: var(--text-muted);">
                            Total: <?php echo count($files); ?> berkas
                        </span>
                    </div>

                    <?php if (empty($files)): ?>
                        <div style="text-align: center; padding: 48px 0; color: var(--text-muted);">
                            <svg width="48" height="48" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="margin-bottom: 12px; opacity: 0.5;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 13h6m-3-3v6m-9 1V7a2 2 0 012-2h6l2 2h6a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2z"></path></svg>
                            <p>Belum ada berkas yang diunggah. Gunakan panel di atas untuk mengunggah berkas.</p>
                        </div>
                    <?php else: ?>
                        <div class="file-list">
                            <?php foreach ($files as $file): ?>
                                <div class="file-item">
                                    <?php echo getFileIconSVG($file['filename']); ?>
                                    <div class="file-name" title="<?php echo htmlspecialchars($file['filename']); ?>">
                                        <?php echo htmlspecialchars($file['filename']); ?>
                                    </div>
                                    <div class="file-size">
                                        <?php echo formatBytes($file['file_size']); ?>
                                    </div>
                                    <div style="font-size: 10px; color: var(--text-muted); margin-bottom: 12px;">
                                        <?php echo date('d M Y, H:i', strtotime($file['uploaded_at'])); ?>
                                    </div>
                                    <div class="file-actions">
                                        <a href="private_files.php?download=<?php echo $file['id']; ?>" class="btn btn-primary" title="Unduh">
                                            Unduh
                                        </a>
                                        <button onclick="confirmDelete(<?php echo $file['id']; ?>, '<?php echo addslashes($file['filename']); ?>')" class="btn btn-danger" style="background: rgba(239, 68, 68, 0.15); color: var(--danger); border: 1px solid rgba(239, 68, 68, 0.3);" title="Hapus">
                                            Hapus
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Footer -->
            <?php include __DIR__ . '/../components/footer.php'; ?>
        </main>
    </div>

    <script src="<?php echo $base; ?>assets/js/app.js"></script>
    <script>
        function confirmDelete(id, name) {
            if (confirm("Apakah Anda yakin ingin menghapus berkas '" + name + "'?")) {
                window.location.href = "private_files.php?delete=" + id;
            }
        }
    </script>
</body>
</html>
