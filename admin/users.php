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

$action = $_GET['act'] ?? 'list';
$editUserId = intval($_GET['id'] ?? 0);

// Add User Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['btn_add'])) {
    $nip_nik = trim($_POST['nip_nik'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $nama = trim($_POST['nama'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $no_telepon = trim($_POST['no_telepon'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $role = $_POST['role'] ?? 'guru';

    if ($username === '' || $nama === '' || $email === '' || $password === '') {
        $error = 'Field Username, Nama, Email, dan Password wajib diisi.';
    } else {
        try {
            // Check username & email uniqueness
            $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE username = ? OR email = ?");
            $stmt->execute([$username, $email]);
            if ($stmt->fetchColumn() > 0) {
                $error = 'Username atau Email sudah digunakan.';
            } else {
                $hashedPass = password_hash($password, PASSWORD_DEFAULT);
                $stmtInsert = $db->prepare("INSERT INTO users (nip_nik, username, password, nama, email, no_telepon, alamat, role) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmtInsert->execute([$nip_nik, $username, $hashedPass, $nama, $email, $no_telepon, $alamat, $role]);
                $message = 'User berhasil ditambahkan.';
                $action = 'list';
            }
        } catch (Exception $e) {
            $error = 'Gagal menambah user: ' . $e->getMessage();
        }
    }
}

// Edit User Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['btn_edit'])) {
    $userId = intval($_POST['user_id'] ?? 0);
    $nip_nik = trim($_POST['nip_nik'] ?? '');
    $nama = trim($_POST['nama'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $no_telepon = trim($_POST['no_telepon'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $role = $_POST['role'] ?? 'guru';

    if ($nama === '' || $email === '') {
        $error = 'Nama dan Email wajib diisi.';
    } else {
        try {
            // Check email uniqueness
            $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE email = ? AND id != ?");
            $stmt->execute([$email, $userId]);
            if ($stmt->fetchColumn() > 0) {
                $error = 'Email sudah digunakan oleh user lain.';
            } else {
                if ($password !== '') {
                    $hashedPass = password_hash($password, PASSWORD_DEFAULT);
                    $stmtUpdate = $db->prepare("UPDATE users SET nip_nik = ?, nama = ?, email = ?, no_telepon = ?, alamat = ?, role = ?, password = ? WHERE id = ?");
                    $stmtUpdate->execute([$nip_nik, $nama, $email, $no_telepon, $alamat, $role, $hashedPass, $userId]);
                } else {
                    $stmtUpdate = $db->prepare("UPDATE users SET nip_nik = ?, nama = ?, email = ?, no_telepon = ?, alamat = ?, role = ? WHERE id = ?");
                    $stmtUpdate->execute([$nip_nik, $nama, $email, $no_telepon, $alamat, $role, $userId]);
                }
                
                // If editing self, update session
                if ($userId === $currentUser['id']) {
                    $_SESSION['user']['nama'] = $nama;
                    $_SESSION['user']['email'] = $email;
                    $_SESSION['user']['role'] = $role;
                    $currentUser = $_SESSION['user'];
                }

                $message = 'User berhasil diperbarui.';
                $action = 'list';
            }
        } catch (Exception $e) {
            $error = 'Gagal memperbarui user: ' . $e->getMessage();
        }
    }
}

// Delete User Action
if ($action === 'delete' && $editUserId > 0) {
    if ($editUserId === $currentUser['id']) {
        $error = 'Anda tidak dapat menghapus akun Anda sendiri yang sedang aktif.';
    } else {
        try {
            $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$editUserId]);
            $message = 'User berhasil dihapus.';
        } catch (Exception $e) {
            $error = 'Gagal menghapus user: ' . $e->getMessage();
        }
    }
    $action = 'list';
}

// Get user for editing
$editUser = null;
if ($action === 'edit' && $editUserId > 0) {
    try {
        $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$editUserId]);
        $editUser = $stmt->fetch();
        if (!$editUser) {
            $error = 'User tidak ditemukan.';
            $action = 'list';
        }
    } catch (Exception $e) {
        $error = 'Gagal memuat user: ' . $e->getMessage();
    }
}

// Fetch all users for display
$users = [];
try {
    $users = $db->query("SELECT * FROM users ORDER BY role, nama")->fetchAll();
} catch (Exception $e) {
    $error = 'Gagal mengambil data user: ' . $e->getMessage();
}

$pageTitle = 'Kelola User';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola User - LMS C4.5</title>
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

                <div class="card-grid">
                    <!-- Left: Users list -->
                    <div class="content-card glass">
                        <div class="card-title">Daftar Pengguna</div>
                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th>NIP/NIK</th>
                                        <th>Nama</th>
                                        <th>Email</th>
                                        <th>No Telepon</th>
                                        <th>Peran</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($users as $u): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($u['nip_nik']); ?></td>
                                            <td style="display: flex; align-items: center; gap: 8px;">
                                                <img src="<?php echo $base . htmlspecialchars($u['foto']); ?>" alt="Avatar" style="width: 32px; height: 32px; border-radius: 50%; object-fit: cover; border: 1px solid var(--border-color);">
                                                <strong><?php echo htmlspecialchars($u['nama']); ?></strong>
                                            </td>
                                            <td><?php echo htmlspecialchars($u['email']); ?></td>
                                            <td><?php echo htmlspecialchars($u['no_telepon']); ?></td>
                                            <td>
                                                <span class="badge <?php echo $u['role'] === 'admin' ? 'badge-primary' : 'badge-success'; ?>">
                                                    <?php echo $u['role']; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div style="display: flex; gap: 8px;">
                                                    <a href="users.php?act=edit&id=<?php echo $u['id']; ?>" class="btn btn-secondary" style="padding: 6px 12px; font-size: 12px;">Edit</a>
                                                    <?php if ($u['id'] !== $currentUser['id']): ?>
                                                        <button onclick="confirmDelete(<?php echo $u['id']; ?>, '<?php echo addslashes($u['nama']); ?>')" class="btn btn-danger" style="padding: 6px 12px; font-size: 12px; background: rgba(239, 68, 68, 0.15); color: var(--danger); border: 1px solid rgba(239, 68, 68, 0.3);">Hapus</button>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Right: Add / Edit User Form -->
                    <div class="content-card glass" style="height: fit-content;">
                        <?php if ($action === 'edit' && $editUser): ?>
                            <!-- Edit User Form -->
                            <div class="card-title">Edit Pengguna</div>
                            <form action="users.php" method="POST">
                                <input type="hidden" name="user_id" value="<?php echo $editUser['id']; ?>">
                                
                                <div class="form-group">
                                    <label class="form-label">Username (Tidak bisa diubah)</label>
                                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($editUser['username']); ?>" readonly style="opacity: 0.6; cursor: not-allowed;">
                                </div>
                                
                                <div class="form-group">
                                    <label for="nip_nik" class="form-label">NIP / NIK</label>
                                    <input type="text" name="nip_nik" id="nip_nik" class="form-control" value="<?php echo htmlspecialchars($editUser['nip_nik']); ?>" placeholder="NIP / NIK">
                                </div>
                                
                                <div class="form-group">
                                    <label for="nama" class="form-label">Nama Lengkap</label>
                                    <input type="text" name="nama" id="nama" class="form-control" value="<?php echo htmlspecialchars($editUser['nama']); ?>" required>
                                </div>

                                <div class="form-group">
                                    <label for="email" class="form-label">Email</label>
                                    <input type="email" name="email" id="email" class="form-control" value="<?php echo htmlspecialchars($editUser['email']); ?>" required>
                                </div>

                                <div class="form-group">
                                    <label for="no_telepon" class="form-label">No Telepon</label>
                                    <input type="text" name="no_telepon" id="no_telepon" class="form-control" value="<?php echo htmlspecialchars($editUser['no_telepon']); ?>" placeholder="08xxx">
                                </div>

                                <div class="form-group">
                                    <label for="alamat" class="form-label">Alamat</label>
                                    <textarea name="alamat" id="alamat" class="form-control" rows="2" placeholder="Alamat lengkap"><?php echo htmlspecialchars($editUser['alamat']); ?></textarea>
                                </div>

                                <div class="form-group">
                                    <label for="role" class="form-label">Peran</label>
                                    <select name="role" id="role" class="form-control">
                                        <option value="guru" <?php echo $editUser['role'] === 'guru' ? 'selected' : ''; ?>>Guru</option>
                                        <option value="admin" <?php echo $editUser['role'] === 'admin' ? 'selected' : ''; ?>>Admin</option>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="password" class="form-label">Sandi Baru (Kosongkan jika tidak diubah)</label>
                                    <input type="password" name="password" id="password" class="form-control" placeholder="Kata sandi baru">
                                </div>

                                <div style="display: flex; gap: 8px; justify-content: flex-end; margin-top: 24px;">
                                    <a href="users.php" class="btn btn-secondary">Batal</a>
                                    <button type="submit" name="btn_edit" class="btn btn-primary">Simpan</button>
                                </div>
                            </form>
                        <?php else: ?>
                            <!-- Add User Form -->
                            <div class="card-title">Tambah Pengguna Baru</div>
                            <form action="users.php" method="POST">
                                <div class="form-group">
                                    <label for="nip_nik" class="form-label">NIP / NIK</label>
                                    <input type="text" name="nip_nik" id="nip_nik" class="form-control" placeholder="NIP atau NIK">
                                </div>

                                <div class="form-group">
                                    <label for="nama" class="form-label">Nama Lengkap</label>
                                    <input type="text" name="nama" id="nama" class="form-control" placeholder="Nama lengkap & gelar" required>
                                </div>

                                <div class="form-group">
                                    <label for="username" class="form-label">Username</label>
                                    <input type="text" name="username" id="username" class="form-control" placeholder="Username unik" required>
                                </div>

                                <div class="form-group">
                                    <label for="email" class="form-label">Email</label>
                                    <input type="email" name="email" id="email" class="form-control" placeholder="alamat@domain.com" required>
                                </div>

                                <div class="form-group">
                                    <label for="no_telepon" class="form-label">No Telepon</label>
                                    <input type="text" name="no_telepon" id="no_telepon" class="form-control" placeholder="08xxx">
                                </div>

                                <div class="form-group">
                                    <label for="alamat" class="form-label">Alamat</label>
                                    <textarea name="alamat" id="alamat" class="form-control" rows="2" placeholder="Alamat lengkap"></textarea>
                                </div>

                                <div class="form-group">
                                    <label for="role" class="form-label">Peran</label>
                                    <select name="role" id="role" class="form-control">
                                        <option value="guru" selected>Guru</option>
                                        <option value="admin">Admin</option>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="password" class="form-label">Kata Sandi</label>
                                    <input type="password" name="password" id="password" class="form-control" placeholder="Minimal 4 karakter" required>
                                </div>

                                <button type="submit" name="btn_add" class="btn btn-primary" style="width: 100%; margin-top: 16px;">
                                    Tambah User
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <?php include __DIR__ . '/../components/footer.php'; ?>
        </main>
    </div>

    <script src="<?php echo $base; ?>assets/js/app.js"></script>
    <script>
        function confirmDelete(id, name) {
            if (confirm("Apakah Anda yakin ingin menghapus user '" + name + "'?")) {
                window.location.href = "users.php?act=delete&id=" + id;
            }
        }
    </script>
</body>
</html>
