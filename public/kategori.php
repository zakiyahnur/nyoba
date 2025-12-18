<?php
require_once '../config/constants.php';
require_once '../lib/auth.php';
require_once '../lib/functions.php';

checkLogin();

$database = new Database();
$db = $database->connect();

$auth = new Auth();
$user = $auth->getCurrentUser();

// Hanya admin yang bisa akses
if ($user['role'] !== ROLE_ADMIN) {
    header('Location: dashboard_admin.php');
    exit;
}

$action = $_GET['action'] ?? 'list';
$message = '';
$error = '';

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['create_kategori'])) {
        $name = trim($_POST['name']);
        $description = trim($_POST['description'] ?? '');
        
        if (empty($name)) {
            $error = 'Nama kategori harus diisi';
        } else {
            // Cek apakah nama kategori sudah ada
            $stmt = $db->prepare("SELECT id FROM kategori WHERE name = ?");
            $stmt->execute([$name]);
            
            if ($stmt->fetch()) {
                $error = 'Nama kategori sudah ada';
            } else {
                $stmt = $db->prepare("INSERT INTO kategori (name, description) VALUES (?, ?)");
                if ($stmt->execute([$name, $description])) {
                    $message = 'Kategori berhasil dibuat!';
                    $action = 'list';
                } else {
                    $error = 'Gagal membuat kategori';
                }
            }
        }
    }
    elseif (isset($_POST['update_kategori'])) {
        $id = $_POST['id'];
        $name = trim($_POST['name']);
        $description = trim($_POST['description'] ?? '');
        
        if (empty($name)) {
            $error = 'Nama kategori harus diisi';
        } else {
            $stmt = $db->prepare("UPDATE kategori SET name = ?, description = ? WHERE id = ?");
            if ($stmt->execute([$name, $description, $id])) {
                $message = 'Kategori berhasil diperbarui!';
                $action = 'list';
            } else {
                $error = 'Gagal memperbarui kategori';
            }
        }
    }
    elseif (isset($_POST['delete_kategori'])) {
        $id = $_POST['id'];
        
        // Cek apakah kategori digunakan di laporan
        $stmt = $db->prepare("SELECT COUNT(*) as count FROM laporan WHERE kategori_id = ?");
        $stmt->execute([$id]);
        $result = $stmt->fetch();
        
        if ($result['count'] > 0) {
            $error = 'Kategori tidak dapat dihapus karena masih digunakan dalam laporan';
        } else {
            $stmt = $db->prepare("DELETE FROM kategori WHERE id = ?");
            if ($stmt->execute([$id])) {
                $message = 'Kategori berhasil dihapus!';
            } else {
                $error = 'Gagal menghapus kategori';
            }
        }
    }
}

// Get data
if ($action === 'list') {
    $stmt = $db->query("SELECT k.*, 
                        (SELECT COUNT(*) FROM laporan WHERE kategori_id = k.id) as laporan_count
                        FROM kategori k ORDER BY name ASC");
    $kategories = $stmt->fetchAll();
} elseif ($action === 'edit' && isset($_GET['id'])) {
    $id = $_GET['id'];
    $stmt = $db->prepare("SELECT * FROM kategori WHERE id = ?");
    $stmt->execute([$id]);
    $kategori = $stmt->fetch();
    
    if (!$kategori) {
        $error = 'Kategori tidak ditemukan';
        $action = 'list';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Kategori - <?= SITE_NAME ?></title>
    <?php include 'header.php'; ?>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark fixed-top">
        <div class="container">
            <a class="navbar-brand" href="dashboard_admin.php">
                <i class="bi bi-shield-check"></i> <?= SITE_NAME ?>
            </a>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text me-3">
                    <i class="bi bi-person-circle"></i> <?= $user['name'] ?> (Admin)</span>
            </div>
            <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>
                <i class="bi bi-tags"></i> 
                <?= $action === 'create' ? 'Tambah Kategori' : ($action === 'edit' ? 'Edit Kategori' : 'Kelola Kategori') ?>
            </h2>
            <div>
                <a href="dashboard_admin.php" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left"></i> Kembali ke Dashboard
                </a>
            </div>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <?= $message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?= $error ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Content -->
        <?php if ($action === 'create' || $action === 'edit'): ?>
            <!-- Form Create/Edit -->
            <div class="card">
                <div class="card-body">
                    <form method="POST">
                        <?php if ($action === 'edit'): ?>
                            <input type="hidden" name="id" value="<?= $kategori['id'] ?>">
                        <?php endif; ?>
                        
                        <div class="mb-3">
                            <label class="form-label">Nama Kategori *</label>
                            <input type="text" class="form-control" name="name" 
                                   value="<?= htmlspecialchars($kategori['name'] ?? '') ?>" 
                                   placeholder="Contoh: Pencurian" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Deskripsi</label>
                            <textarea class="form-control" name="description" rows="3" 
                                      placeholder="Deskripsi kategori (opsional)"><?= htmlspecialchars($kategori['description'] ?? '') ?></textarea>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" name="<?= $action === 'create' ? 'create_kategori' : 'update_kategori' ?>" 
                                    class="btn btn-primary">
                                <?= $action === 'create' ? 'Simpan Kategori' : 'Perbarui Kategori' ?>
                            </button>
                            <a href="kategori.php" class="btn btn-secondary">Batal</a>
                        </div>
                    </form>
                </div>
            </div>

        <?php else: ?>
            <!-- List Categories -->
            <div class="card">
                <div class="card-header d-flex justify-content-end mb-3">
                    <a href="kategori.php?action=create" class="btn btn-primary btn-sm">
                        <i class="bi bi-plus-lg"></i> Buat Kategori
                    </a>
                </div>
                <div class="card-body">
                    <?php if (empty($kategories)): ?>
                        <div class="text-center py-4">
                            <i class="bi bi-tag fs-1 text-muted"></i>
                            <h5 class="mt-3">Belum ada kategori</h5>
                            <p class="text-muted">Mulai dengan menambahkan kategori pertama</p>
                            <a href="?action=create" class="btn btn-primary">Tambah Kategori</a>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Nama Kategori</th>
                                        <th>Deskripsi</th>
                                        <th>Jumlah Laporan</th>
                                        <th>Tanggal Dibuat</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($kategories as $index => $kat): ?>
                                    <tr>
                                        <td><?= $index + 1 ?></td>
                                        <td>
                                            <strong><?= htmlspecialchars($kat['name']) ?></strong>
                                        </td>
                                        <td>
                                            <?= $kat['description'] ? htmlspecialchars($kat['description']) : '<span class="text-muted">-</span>' ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-primary"><?= $kat['laporan_count'] ?> laporan</span>
                                        </td>
                                        <td>
                                            <small class="text-muted"><?= formatDate($kat['created_at']) ?></small>
                                        </td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <a href="?action=edit&id=<?= $kat['id'] ?>" 
                                                   class="btn btn-outline-warning" title="Edit">
                                                    <i class="bi bi-pencil"></i>
                                                </a>
                                                
                                                <button type="button" 
                                                        class="btn btn-outline-danger" 
                                                        title="Hapus"
                                                        onclick="confirmDelete(<?= $kat['id'] ?>, '<?= htmlspecialchars(addslashes($kat['name'])) ?>', <?= $kat['laporan_count'] ?>)">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Konfirmasi Hapus</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p id="deleteMessage"></p>
                </div>
                <div class="modal-footer">
                    <form method="POST" id="deleteForm">
                        <input type="hidden" name="delete_kategori" value="1">
                        <input type="hidden" name="id" id="deleteId">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger">Hapus</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function confirmDelete(id, name, count) {
            const modal = new bootstrap.Modal(document.getElementById('deleteModal'));
            const message = document.getElementById('deleteMessage');
            const deleteId = document.getElementById('deleteId');
            
            if (count > 0) {
                message.innerHTML = `Kategori <strong>${name}</strong> memiliki ${count} laporan. Tidak dapat dihapus.`;
                document.querySelector('#deleteForm button[type="submit"]').disabled = true;
                document.querySelector('#deleteForm button[type="submit"]').classList.add('d-none');
            } else {
                message.innerHTML = `Hapus kategori <strong>${name}</strong>? Tindakan ini tidak dapat dibatalkan.`;
                document.querySelector('#deleteForm button[type="submit"]').disabled = false;
                document.querySelector('#deleteForm button[type="submit"]').classList.remove('d-none');
            }
            
            deleteId.value = id;
            modal.show();
        }
    </script>
</body>
</html>