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

// Ambil data terbaru dari DB agar nip_nik, no_telepon, alamat tersedia
try {
    $stmtUser = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmtUser->execute([$currentUser['id']]);
    $userData = $stmtUser->fetch();
} catch (Exception $e) {
    $userData = $currentUser;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nip_nik    = trim($_POST['nip_nik']    ?? '');
    $nama       = trim($_POST['nama']       ?? '');
    $email      = trim($_POST['email']      ?? '');
    $no_telepon = trim($_POST['no_telepon'] ?? '');
    $alamat     = trim($_POST['alamat']     ?? '');
    $password   = trim($_POST['password']   ?? '');

    if ($nama === '' || $email === '') {
        $error = 'Nama dan Email tidak boleh kosong.';
    } else {
        try {
            // Cek email duplikat
            $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE email = ? AND id != ?");
            $stmt->execute([$email, $currentUser['id']]);
            if ($stmt->fetchColumn() > 0) {
                $error = 'Email sudah digunakan oleh user lain.';
            } else {
                // Update foto profil jika ada
                $fotoPath = $userData['foto'];
                if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
                    $fileTmp  = $_FILES['foto']['tmp_name'];
                    $fileName = $_FILES['foto']['name'];
                    $fileExt  = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

                    if (in_array($fileExt, ['jpg', 'jpeg', 'png'])) {
                        $newFileName = 'profile_' . $currentUser['id'] . '_' . time() . '.' . $fileExt;
                        $uploadDir   = __DIR__ . '/../upload/profile/';
                        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
                        $targetPath = $uploadDir . $newFileName;
                        if (move_uploaded_file($fileTmp, $targetPath)) {
                            $fotoPath = 'upload/profile/' . $newFileName;
                        } else {
                            $error = 'Gagal mengunggah foto profil.';
                        }
                    } else {
                        $error = 'Format file foto tidak valid. Gunakan JPG, JPEG, atau PNG.';
                    }
                }

                if ($error === '') {
                    if ($password !== '') {
                        $hashedPass = password_hash($password, PASSWORD_DEFAULT);
                        $stmtUpdate = $db->prepare("UPDATE users SET nip_nik = ?, nama = ?, email = ?, no_telepon = ?, alamat = ?, foto = ?, password = ? WHERE id = ?");
                        $stmtUpdate->execute([$nip_nik, $nama, $email, $no_telepon, $alamat, $fotoPath, $hashedPass, $currentUser['id']]);
                    } else {
                        $stmtUpdate = $db->prepare("UPDATE users SET nip_nik = ?, nama = ?, email = ?, no_telepon = ?, alamat = ?, foto = ? WHERE id = ?");
                        $stmtUpdate->execute([$nip_nik, $nama, $email, $no_telepon, $alamat, $fotoPath, $currentUser['id']]);
                    }

                    // Update session
                    $_SESSION['user']['nama']  = $nama;
                    $_SESSION['user']['email'] = $email;
                    $_SESSION['user']['foto']  = $fotoPath;
                    $currentUser = $_SESSION['user'];

                    // Refresh userData
                    $stmtUser->execute([$currentUser['id']]);
                    $userData = $stmtUser->fetch();

                    $message = 'Profil berhasil diperbarui.';
                }
            }
        } catch (Exception $e) {
            $error = 'Gagal memperbarui profil: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'Edit Profil';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profil - LMS C4.5</title>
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

            <div class="animated" style="max-width: 800px; width:100%; margin: 0 auto;">
                <div class="content-card glass">
                    <div class="card-title">Pengaturan Profil</div>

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

                    <form action="profile.php" method="POST" enctype="multipart/form-data">
                        <!-- Foto Profil -->
                        <div style="display: flex; flex-direction: column; align-items: center; margin-bottom: 24px; text-align: center;">
                            <img src="<?php echo $base . htmlspecialchars($userData['foto'] ?? 'assets/images/default-avatar.png'); ?>" alt="Profile Picture" class="profile-avatar-large" id="avatar-preview">
                            <label for="foto" class="btn btn-secondary" style="padding: 6px 12px; font-size: 13px; cursor: pointer; border-radius: 8px; margin-top: 12px;">
                                Pilih Foto Baru
                                <input type="file" name="foto" id="foto" style="display: none;" accept="image/png, image/jpeg, image/jpg" onchange="previewImage(event)">
                            </label>
                            <small style="color: var(--text-muted); margin-top: 8px;">Format: JPG, JPEG, PNG</small>
                        </div>

                        <!-- Tidak bisa diubah -->
                        <div class="form-group">
                            <label for="username" class="form-label">Username (Tidak dapat diubah)</label>
                            <input type="text" id="username" class="form-control" value="<?php echo htmlspecialchars($userData['username']); ?>" readonly style="opacity: 0.6; cursor: not-allowed;">
                        </div>

                        <div class="form-group">
                            <label for="role" class="form-label">Peran</label>
                            <input type="text" id="role" class="form-control" value="<?php echo htmlspecialchars($userData['role']); ?>" readonly style="opacity: 0.6; cursor: not-allowed; text-transform: capitalize;">
                        </div>

                        <!-- Bisa diubah -->
                        <div class="form-group">
                            <label for="nip_nik" class="form-label">NIP / NIK</label>
                            <input type="text" name="nip_nik" id="nip_nik" class="form-control" value="<?php echo htmlspecialchars($userData['nip_nik'] ?? ''); ?>" placeholder="Nomor Induk Pegawai / NIK">
                        </div>

                        <div class="form-group">
                            <label for="nama" class="form-label">Nama Lengkap</label>
                            <input type="text" name="nama" id="nama" class="form-control" value="<?php echo htmlspecialchars($userData['nama']); ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="email" class="form-label">Alamat Email</label>
                            <input type="email" name="email" id="email" class="form-control" value="<?php echo htmlspecialchars($userData['email']); ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="no_telepon" class="form-label">No. Telepon</label>
                            <input type="text" name="no_telepon" id="no_telepon" class="form-control" value="<?php echo htmlspecialchars($userData['no_telepon'] ?? ''); ?>" placeholder="08xxxxxxxxxx">
                        </div>

                        <div class="form-group">
                            <label for="alamat" class="form-label">Alamat</label>
                            <textarea name="alamat" id="alamat" class="form-control" rows="3" placeholder="Alamat lengkap"><?php echo htmlspecialchars($userData['alamat'] ?? ''); ?></textarea>
                        </div>

                        <div class="form-group" style="margin-bottom: 30px;">
                            <label for="password" class="form-label">Kata Sandi Baru (Kosongkan jika tidak ingin diubah)</label>
                            <input type="password" name="password" id="password" class="form-control" placeholder="Masukkan kata sandi baru">
                        </div>

                        <div style="display: flex; gap: 12px; justify-content: flex-end;">
                            <a href="<?php echo $base; ?><?php echo $currentUser['role'] === 'admin' ? 'admin/dashboard.php' : 'guru/dashboard.php'; ?>" class="btn btn-secondary">Kembali</a>
                            <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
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
        function previewImage(event) {
            const reader = new FileReader();
            reader.onload = function() {
                document.getElementById('avatar-preview').src = reader.result;
            };
            reader.readAsDataURL(event.target.files[0]);
        }
    </script>
</body>
</html>
