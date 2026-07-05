<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/setup.php'; // Ensure DB is initialized automatically on first run

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($username !== '' && $password !== '') {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT * FROM users WHERE username = ?");
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                $_SESSION['user'] = [
                    'id' => $user['id'],
                    'username' => $user['username'],
                    'nama' => $user['nama'],
                    'email' => $user['email'],
                    'role' => $user['role'],
                    'foto' => $user['foto']
                ];

                if ($user['role'] === 'admin') {
                    header("Location: admin/dashboard.php");
                    exit;
                } else {
                    header("Location: guru/dashboard.php");
                    exit;
                }
            } else {
                $error = 'Username atau password salah.';
            }
        } catch (Exception $e) {
            $error = 'Terjadi kesalahan sistem: ' . $e->getMessage();
        }
    } else {
        $error = 'Silakan isi semua bidang input.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - LMS C4.5 Kehadiran Guru</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-container">
    <div class="login-card glass animated">
        <div class="login-header">
            <h2>LMS KEHADIRAN</h2>
            <p>Penerapan Algoritma C4.5 untuk Analisis Pola Kehadiran Guru</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger">
                <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['db_fallback'])): ?>
            <div class="alert alert-warning" style="font-size: 12px; padding: 8px 12px; margin-bottom: 15px;">
                <strong>Info:</strong> MySQL tidak terdeteksi aktif. Sistem otomatis beralih ke SQLite.
            </div>
        <?php endif; ?>

        <form action="login.php" method="POST">
            <div class="form-group">
                <label for="username" class="form-label">Username</label>
                <input type="text" name="username" id="username" class="form-control" placeholder="Masukkan username" required autofocus>
            </div>
            
            <div class="form-group">
                <label for="password" class="form-label">Kata Sandi</label>
                <input type="password" name="password" id="password" class="form-control" placeholder="Masukkan kata sandi" required>
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 10px;">
                Masuk ke Sistem
            </button>
        </form>

        <div style="margin-top: 24px; text-align: center; font-size: 12px; color: var(--text-muted);">
            LMS Kehadiran Guru &bull; Analisis Pola dengan C4.5
        </div>
    </div>
    
    <script>
        // Set local storage theme default
        if (!localStorage.getItem('theme')) {
            localStorage.setItem('theme', 'dark');
        }
    </script>
</body>
</html>
