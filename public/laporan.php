<?php
require_once '../config/constants.php';
require_once '../lib/auth.php';
require_once '../lib/functions.php';
require_once '../lib/maps.php';
require_once '../lib/EmailNotif.php';
require_once '../lib/notifications.php';
require_once '../models/Laporan.php';
require_once '../models/Kategori.php';

checkLogin();

$database = new Database();
$db = $database->connect();

$auth = new Auth();
$user = $auth->getCurrentUser();

$laporanModel = new Laporan($db);
$kategoriModel = new Kategori($db);

$isAdmin = $auth->isAdmin();
$action = $_GET['action'] ?? 'list';
$message = '';
$error = '';

// Initialize Email Notifier
$emailNotifier = new EmailNotif($db);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['create'])) {
        // 📝 CREATE REPORT
        $laporanModel->user_id = $user['id'];
        $laporanModel->kategori_id = $_POST['kategori_id'];
        $laporanModel->title = $_POST['title'];
        $laporanModel->description = $_POST['description'];
        $laporanModel->location_address = $_POST['location_address'];
        $laporanModel->status = STATUS_PENDING;
        
        // Gunakan koordinat dari form jika ada, atau geocode dari alamat
        if (!empty($_POST['latitude']) && !empty($_POST['longitude'])) {
            $laporanModel->latitude = $_POST['latitude'];
            $laporanModel->longitude = $_POST['longitude'];
        } else {
            $coords = Maps::geocode($laporanModel->location_address);
            $laporanModel->latitude = $coords['lat'];
            $laporanModel->longitude = $coords['lng'];
        }
        
        if ($laporanModel->create()) {
            $message = 'Laporan berhasil dibuat!';
            
            try {
                // Notifikasi untuk pelapor
                SimpleNotification::add(
                    $db,
                    $user['id'],
                    "Laporan Baru Dibuat",
                    "Laporan Anda '{$laporanModel->title}' telah berhasil dibuat dan sedang dalam proses review.",
                    $laporanModel->id
                );
        
                // 🔔 NOTIFIKASI UNTUK SEMUA ADMIN
                $stmt = $db->prepare("SELECT id FROM users WHERE role = ?");
                $stmt->execute([ROLE_ADMIN]);
                $admins = $stmt->fetchAll();
        
                foreach ($admins as $admin) {
                    SimpleNotification::add(
                        $db,
                        $admin['id'],
                        "Laporan Baru Masuk",
                        "Laporan baru '{$laporanModel->title}' dari {$user['name']} memerlukan review.",
                        $laporanModel->id
                    );
                }
        
                $message .= ' Notifikasi telah dikirim.';
                
            } catch (Exception $e) {
                error_log("Notification error: " . $e->getMessage());
                $message .= ' (Notifikasi gagal: ' . $e->getMessage() . ')';
            }
            $action = 'list';
        } else {
            $error = 'Gagal membuat laporan';
        }
    }
    elseif (isset($_POST['update'])) {
        // ✏️ UPDATE REPORT
        if (!$isAdmin && $_POST['user_id'] != $user['id']) {
            $error = 'Anda tidak memiliki izin';
        } else {
            // Get old data before update
            $oldLaporan = $laporanModel->getById($_POST['id']);
            $oldStatus = $oldLaporan ? $oldLaporan['status'] : STATUS_PENDING;
            
            $laporanModel->id = $_POST['id'];
            $laporanModel->kategori_id = $_POST['kategori_id'];
            $laporanModel->title = $_POST['title'];
            $laporanModel->description = $_POST['description'];
            $laporanModel->location_address = $_POST['location_address'];
            $newStatus = $_POST['status'] ?? STATUS_PENDING;
            $laporanModel->status = $newStatus;
            
            // Update coordinates if provided
            if (!empty($_POST['latitude']) && !empty($_POST['longitude'])) {
                $laporanModel->latitude = $_POST['latitude'];
                $laporanModel->longitude = $_POST['longitude'];
            }
            
            if ($laporanModel->update()) {
                $message = 'Laporan berhasil diperbarui!';

                $action = 'list';
            } else {
                $error = 'Gagal memperbarui laporan';
            }
        }
    }
    elseif (isset($_POST['delete'])) {
        // 🗑️ DELETE REPORT
        $report = $laporanModel->getById($_POST['id']);
        if (!$report || (!$isAdmin && $report['user_id'] != $user['id'])) {
            $error = 'Anda tidak memiliki izin';
        } else {
            $laporanModel->id = $_POST['id'];
            if ($laporanModel->delete()) {
                $message = 'Laporan berhasil dihapus!';
            } else {
                $error = 'Gagal menghapus laporan';
            }
        }
    }
    elseif (isset($_POST['update_status']) && $isAdmin) {
        // ⚡ UPDATE STATUS ONLY (ADMIN)
        $reportId = $_POST['id'];
        $newStatus = $_POST['status'];
        
        $report = $laporanModel->getById($reportId);
        if ($report) {
            $oldStatus = $report['status'];
            
            $stmt = $db->prepare("UPDATE laporan SET status = ? WHERE id = ?");
            if ($stmt->execute([$newStatus, $reportId])) {
                $message = 'Status berhasil diperbarui!';
                
                if ($oldStatus !== $newStatus) {
                    try {
                        $stmt = $db->prepare("SELECT email, name FROM users WHERE id = ?");
                        $stmt->execute([$report['user_id']]);
                        $reportUser = $stmt->fetch();
                        
                        if ($reportUser) {
                            // KIRIM KE MAHASISWA
                            $result = $emailNotifier->sendReportStatusChange(
                                $reportUser['email'],
                                $reportUser['name'],
                                $reportId,
                                $report['title'],
                                $oldStatus,
                                $newStatus
                            );
                            // NOTIFIKASI UNTUK MAHASISWA
                            SimpleNotification::add(
                                $db,
                                $report['user_id'],
                                "Status Laporan Diperbarui",
                                "Status laporan '{$report['title']}' telah diubah dari " . 
                                getStatusText($oldStatus) . " menjadi " . getStatusText($newStatus),
                                $reportId
                            );
                            if ($result) {
                                $message .= ' Notifikasi telah dikirim ke pelapor.';
                            } else {
                                $message .= ' (Email notification gagal)';
                            }
                        }
                    } catch (Exception $e) {
                        error_log("Quick status email error: " . $e->getMessage());
                        $message .= ' (Email notification gagal: ' . $e->getMessage() . ')';
                    }
                }
            }
        }
    }
}

// 📊 GET DATA BERDASARKAN ROLE
if ($action === 'create' || $action === 'edit' || $action === 'view') {
    $categories = $kategoriModel->getAll();
    if (($action === 'edit' || $action === 'view') && isset($_GET['id'])) {
        $editLaporan = $laporanModel->getById($_GET['id']);
        if (!$editLaporan) {
            $error = 'Laporan tidak ditemukan';
            $action = 'list';
        } elseif ($action === 'edit' && !$isAdmin && $editLaporan['user_id'] != $user['id']) {
            // Mahasiswa hanya bisa edit laporannya sendiri
            $error = 'Anda tidak memiliki izin';
            $action = 'list';
        }
        // Admin bisa view semua, tidak perlu validasi khusus
    }
} else {
    $laporans = $isAdmin ? $laporanModel->getAll() : $laporanModel->getByUser($user['id']);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan - <?= SITE_NAME ?></title>
    <?php include 'header.php'; ?>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="style.css">
    <style>
        /* Geolocation Peta Gratis */
        #liveMap {
            height: 350px;
            border-radius: 8px;
            margin-bottom: 15px;
            border: 1px solid #dee2e6;
            z-index: 1;
        }
        
        .location-controls {
            background: white;
            padding: 10px;
            border-radius: 5px;
            border: 1px solid #ddd;
            margin-top: 10px;
        }
        
        .user-marker {
            background: none;
            border: none;
        }
        
        .pulse-ring {
            position: absolute;
            width: 40px;
            height: 40px;
            border: 3px solid #3498db;
            border-radius: 50%;
            animation: pulsate 1.5s ease-out infinite;
            opacity: 0;
            top: -20px;
            left: -20px;
        }
        
        @keyframes pulsate {
            0% { transform: scale(0.1, 0.1); opacity: 0; }
            50% { opacity: 1; }
            100% { transform: scale(1.2, 1.2); opacity: 0; }
        }
        
        .accuracy-circle {
            stroke-dasharray: 10, 10;
            animation: dash 20s linear infinite;
        }
        
        @keyframes dash {
            to { stroke-dashoffset: 1000; }
        }
        
        .location-loading {
            display: none;
            text-align: center;
            padding: 20px;
        }
        
        .location-loading.active {
            display: block;
        }
        
        .accuracy-indicator {
            display: inline-flex;
            align-items: center;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.75rem;
        }
        
        .accuracy-high { background: #d4edda; color: #155724; }
        .accuracy-medium { background: #fff3cd; color: #856404; }
        .accuracy-low { background: #f8d7da; color: #721c24; }
        
        .email-status {
            font-size: 0.85rem;
            padding: 2px 8px;
            border-radius: 3px;
        }
        
        .email-sent {
            background-color: #d1e7dd;
            color: #0f5132;
        }
        
        .email-failed {
            background-color: #f8d7da;
            color: #842029;
        }
        
        .location-help {
            font-size: 0.875rem;
            color: #6c757d;
        }
        
        .view-mode .form-control-plaintext {
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            padding: 0.375rem 0.75rem;
            border-radius: 0.375rem;
            min-height: 38px;
        }
        
        /* Responsive adjustments */
        @media (max-width: 768px) {
            #liveMap {
                height: 250px;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark fixed-top">
        <div class="container">
            <a class="navbar-brand" href="<?= $isAdmin ? 'dashboard_admin.php' : 'dashboard_mahasiswa.php' ?>">
                <i class="bi bi-shield-check"></i> <?= SITE_NAME ?>
            </a>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text me-3">
                    <?= $user['name'] ?> 
                    <span class="<?= $isAdmin ? 'badge-admin' : 'badge-mahasiswa' ?> ms-1">
                        <?= $isAdmin ? 'Admin' : 'Mahasiswa' ?>
                    </span>
                </span>
            </div>
            <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>
                <i class="bi bi-clipboard"></i> 
                <?= $action === 'create' ? 'Buat Laporan Insiden' : 
                   ($action === 'edit' ? 'Edit Laporan' : 
                   ($action === 'view' ? 'Detail Laporan' : 'Daftar Laporan')) ?>
            </h2>
            <div>
                <a href="<?= $isAdmin ? 'dashboard_admin.php' : 'dashboard_mahasiswa.php' ?>" 
                   class="btn btn-outline-secondary btn-sm">
                   <i class="bi bi-arrow-left"></i> Kembali ke Dashboard
                </a>
            </div>
        </div>

        <!-- Message Alerts -->
        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle me-2"></i>
                <?= htmlspecialchars($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="bi bi-exclamation-triangle me-2"></i>
                <?= htmlspecialchars($error) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Email Status Info -->
        <?php if (EMAIL_ENABLED && ($action === 'create' || $action === 'edit' || $action === 'list' || $action === 'view')): ?>
            <div class="alert alert-info mb-3">
                <div class="d-flex align-items-center">
                    <i class="bi bi-envelope-check fs-4 me-3"></i>
                    <div>
                        <strong>Sistem Notifikasi Email Aktif</strong>
                        <p class="mb-0">
                            <?php if (EMAIL_TEST_MODE): ?>
                                <span class="badge bg-warning">Mode Testing</span> 
                                Semua email dikirim ke: <?= htmlspecialchars(EMAIL_ADMIN_ALERT) ?>
                            <?php else: ?>
                                <span class="badge bg-success">Mode Production</span> 
                                Email dikirim ke penerima sebenarnya
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Main Content -->
        <?php if ($action === 'create' || $action === 'edit' || $action === 'view'): ?>
            <!-- Form Create/Edit/View Laporan -->
            <div class="card <?= $action === 'view' ? 'view-mode' : '' ?>">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="bi bi-<?= 
                            $action === 'create' ? 'plus' : 
                            ($action === 'edit' ? 'pencil' : 'eye')
                        ?>"></i>
                        <?= 
                            $action === 'create' ? 'Formulir Laporan Baru' : 
                            ($action === 'edit' ? 'Edit Laporan' : 'Detail Laporan')
                        ?>
                        <?php if ($isAdmin && $action === 'view'): ?>
                            <span class="badge bg-info ms-2">Mode View</span>
                        <?php endif; ?>
                    </h5>
                </div>
                <div class="card-body">
                    <?php if ($action === 'view'): ?>
                        <!-- Mode View (Readonly) -->
                        <div id="laporanView">
                    <?php else: ?>
                        <!-- Mode Create/Edit -->
                        <form method="POST" id="laporanForm">
                        <?php if ($action === 'create'): ?>
                            <input type="hidden" name="create" value="1">
                        <?php else: ?>
                            <input type="hidden" name="update" value="1">
                        <?php endif; ?>

                        <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                        <?php if ($action === 'edit'): ?>
                            <input type="hidden" name="id" value="<?= $editLaporan['id'] ?>">
                        <?php endif; ?>
                    <?php endif; ?>

                        <!-- Hidden coordinates -->
                        <input type="hidden" name="latitude" id="latitudeInput" value="<?= $editLaporan['latitude'] ?? '' ?>">
                        <input type="hidden" name="longitude" id="longitudeInput" value="<?= $editLaporan['longitude'] ?? '' ?>">
                        <input type="hidden" name="accuracy" id="accuracyInput">

                        <div class="row">
                            <div class="col-md-8">
                                <!-- Status Laporan (hanya untuk admin di mode view/edit) -->
                                <?php if ($isAdmin && ($action === 'view' || $action === 'edit')): ?>
                                    <div class="mb-3">
                                        <label class="form-label">Status Laporan</label>
                                        <?php if ($action === 'view'): ?>
                                            <div class="form-control-plaintext border rounded p-2 bg-light">
                                                <span class="badge bg-<?= getStatusBadge($editLaporan['status'] ?? STATUS_PENDING) ?> fs-6">
                                                    <i class="bi bi-<?= 
                                                        ($editLaporan['status'] ?? STATUS_PENDING) == STATUS_PENDING ? 'clock' : 
                                                        (($editLaporan['status'] ?? STATUS_PENDING) == STATUS_PROCESSED ? 'gear' : 'check-circle')
                                                    ?>"></i>
                                                    <?= getStatusText($editLaporan['status'] ?? STATUS_PENDING) ?>
                                                </span>
                                            </div>
                                        <?php else: ?>
                                            <select class="form-select" name="status">
                                                <option value="<?= STATUS_PENDING ?>" <?= ($editLaporan['status'] ?? '') == STATUS_PENDING ? 'selected' : '' ?>>
                                                    Menunggu
                                                </option>
                                                <option value="<?= STATUS_PROCESSED ?>" <?= ($editLaporan['status'] ?? '') == STATUS_PROCESSED ? 'selected' : '' ?>>
                                                    Diproses
                                                </option>
                                                <option value="<?= STATUS_RESOLVED ?>" <?= ($editLaporan['status'] ?? '') == STATUS_RESOLVED ? 'selected' : '' ?>>
                                                    Selesai
                                                </option>
                                            </select>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <!-- Form Input -->
                                <div class="mb-3">
                                    <label class="form-label">Judul Laporan <?= $action !== 'view' ? '*' : '' ?></label>
                                    <?php if ($action === 'view'): ?>
                                        <div class="form-control-plaintext border rounded p-2 bg-light">
                                            <?= htmlspecialchars($editLaporan['title'] ?? '') ?>
                                        </div>
                                    <?php else: ?>
                                        <input type="text" class="form-control" name="title" 
                                               value="<?= htmlspecialchars($editLaporan['title'] ?? '') ?>" 
                                               placeholder="Contoh: Pencurian Sepeda di Parkiran FT" 
                                               required>
                                    <?php endif; ?>
                                    <?php if ($action !== 'view'): ?>
                                        <div class="form-text">Buat judul yang jelas dan deskriptif</div>
                                    <?php endif; ?>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Kategori Insiden <?= $action !== 'view' ? '*' : '' ?></label>
                                    <?php if ($action === 'view'): ?>
                                        <div class="form-control-plaintext border rounded p-2 bg-light">
                                            <?= htmlspecialchars($editLaporan['kategori_name'] ?? '-') ?>
                                        </div>
                                    <?php else: ?>
                                        <select class="form-select" name="kategori_id" required>
                                            <option value="">Pilih Kategori</option>
                                            <?php foreach ($categories as $kategori): ?>
                                                <option value="<?= $kategori['id'] ?>" 
                                                    <?= (isset($editLaporan) && $editLaporan['kategori_id'] == $kategori['id']) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($kategori['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php endif; ?>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Lokasi Kejadian <?= $action !== 'view' ? '*' : '' ?></label>
                                    <div class="input-group mb-2">
                                        <?php if ($action === 'view'): ?>
                                            <div class="form-control-plaintext border rounded p-2 bg-light w-100">
                                                <?= htmlspecialchars($editLaporan['location_address'] ?? '') ?>
                                            </div>
                                        <?php else: ?>
                                            <input type="text" class="form-control" name="location_address" 
                                                   value="<?= htmlspecialchars($editLaporan['location_address'] ?? '') ?>" 
                                                   placeholder="Contoh: Parkiran Fakultas Teknik, Gedung A Lantai 3" 
                                                   required
                                                   id="locationInput">
                                            <button type="button" class="btn btn-primary" id="detectLocationBtn">
                                                <i class="bi bi-geo-alt"></i> Deteksi Lokasi Saya
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($action !== 'view'): ?>
                                        <div class="location-help">
                                            <i class="bi bi-info-circle"></i>
                                            Klik tombol "Deteksi Lokasi Saya" untuk mendapatkan lokasi otomatis, atau ketik alamat manual
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Deskripsi Lengkap <?= $action !== 'view' ? '*' : '' ?></label>
                                    <?php if ($action === 'view'): ?>
                                        <div class="form-control-plaintext border rounded p-2 bg-light" style="min-height: 120px;">
                                            <?= nl2br(htmlspecialchars($editLaporan['description'] ?? '')) ?>
                                        </div>
                                    <?php else: ?>
                                        <textarea class="form-control" name="description" rows="5" 
                                                  placeholder="Jelaskan insiden secara detail: waktu kejadian, pelaku (jika diketahui), barang yang hilang/rusak, dll." 
                                                  required><?= htmlspecialchars($editLaporan['description'] ?? '') ?></textarea>
                                    <?php endif; ?>
                                    <?php if ($action !== 'view'): ?>
                                        <div class="form-text">Semakin detail, semakin mudah untuk ditindaklanjuti</div>
                                    <?php endif; ?>
                                </div>

                                <!-- Informasi Tambahan (hanya view) -->
                                <?php if ($action === 'view'): ?>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Pelapor</label>
                                                <div class="form-control-plaintext border rounded p-2 bg-light">
                                                    <?= htmlspecialchars($editLaporan['user_name'] ?? '-') ?>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Tanggal Dibuat</label>
                                                <div class="form-control-plaintext border rounded p-2 bg-light">
                                                    <?= formatDate($editLaporan['created_at'] ?? '', 'd/m/Y H:i') ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="col-md-4">
                                <!-- Live Map Container -->
                                <div class="card mb-3">
                                    <div class="card-header d-flex justify-content-between align-items-center">
                                        <h6 class="mb-0"><i class="bi bi-map"></i> Peta Lokasi</h6>
                                        <div class="btn-group btn-group-sm">
                                            <button type="button" id="zoomInBtn" class="btn btn-outline-secondary">
                                                <i class="bi bi-plus"></i>
                                            </button>
                                            <button type="button" id="zoomOutBtn" class="btn btn-outline-secondary">
                                                <i class="bi bi-dash"></i>
                                            </button>
                                            <button type="button" id="locateBtn" class="btn btn-outline-primary">
                                                <i class="bi bi-crosshair"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="card-body p-0">
                                        <!-- Loading State -->
                                        <div class="location-loading" id="mapLoading">
                                            <div class="text-center py-5">
                                                <div class="spinner-border text-primary mb-3" role="status"></div>
                                                <p>Memuat peta...</p>
                                            </div>
                                        </div>
                                        
                                        <!-- Map Container -->
                                        <div id="liveMap"></div>
                                        
                                        <!-- Location Info -->
                                        <div class="p-3 border-top">
                                            <div class="row">
                                                <div class="col-md-6">
                                                    <small class="text-muted">
                                                        <i class="bi bi-info-circle"></i> 
                                                        <span id="locationStatus">
                                                            <?php if ($action === 'view' && isset($editLaporan['latitude'])): ?>
                                                                Lokasi terdeteksi
                                                            <?php else: ?>
                                                                Tekan tombol "Deteksi Lokasi" untuk menentukan lokasi
                                                            <?php endif; ?>
                                                        </span>
                                                    </small>
                                                </div>
                                                <div class="col-md-6 text-end">
                                                    <small>Koordinat: <span id="coordinatesInfo" class="badge bg-secondary">
                                                        <?php if ($action === 'view' && isset($editLaporan['latitude'])): ?>
                                                            <?= round($editLaporan['latitude'], 4) ?>, <?= round($editLaporan['longitude'], 4) ?>
                                                        <?php else: ?>
                                                            -
                                                        <?php endif; ?>
                                                    </span></small>
                                                    <br>
                                                    <small>Akurasi: <span id="accuracyInfo" class="badge bg-info">
                                                        <?php if ($action === 'view'): ?>
                                                            Terdeteksi
                                                        <?php else: ?>
                                                            -
                                                        <?php endif; ?>
                                                    </span></small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Location Controls (hanya untuk create/edit) -->
                                <?php if ($action !== 'view'): ?>
                                    <div class="location-controls mb-3">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <span class="badge bg-light text-dark">
                                                    <i class="bi bi-exclamation-triangle"></i>
                                                    Pastikan lokasi tepat di area kejadian
                                                </span>
                                            </div>
                                            <div>
                                                <button type="button" id="clearLocationBtn" class="btn btn-sm btn-outline-danger" style="display: none;">
                                                    <i class="bi bi-x-circle"></i> Hapus Lokasi
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                
                                <!-- Email Notification Info -->
                                <div class="card mb-3">
                                    <div class="card-body">
                                        <h6><i class="bi bi-envelope"></i> Notifikasi Email</h6>
                                        <ul class="mb-0">
                                            <li><small>Pelapor: Konfirmasi penerimaan laporan</small></li>
                                            <?php if ($isAdmin): ?>
                                                <li><small>Admin: Alert untuk laporan baru</small></li>
                                            <?php endif; ?>
                                            <li><small>Update status: Informasi perubahan status</small></li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mt-4">
                            <div>
                                <!-- Email Status Indicator -->
                                <?php if (EMAIL_ENABLED): ?>
                                    <span class="email-status email-sent">
                                        <i class="bi bi-check-circle"></i> Email Notifikasi Aktif
                                    </span>
                                <?php else: ?>
                                    <span class="email-status email-failed">
                                        <i class="bi bi-x-circle"></i> Email Notifikasi Nonaktif
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div>
                                <?php if ($action === 'view'): ?>
                                    <!-- Tombol kembali untuk view -->
                                    <a href="laporan.php" class="btn btn-secondary">
                                        <i class="bi bi-arrow-left"></i> Kembali ke Daftar
                                    </a>
                                <?php else: ?>
                                    <!-- Tombol submit untuk create/edit -->
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-<?= $action === 'create' ? 'send' : 'save' ?>"></i>
                                        <?= $action === 'create' ? 'Kirim Laporan' : 'Simpan Perubahan' ?>
                                    </button>
                                    
                                    <a href="laporan.php" class="btn btn-secondary ms-2">
                                        <i class="bi bi-x"></i> Batal
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>

                    <?php if ($action === 'view'): ?>
                        </div> <!-- End laporanView -->
                    <?php else: ?>
                        </form> <!-- End laporanForm -->
                    <?php endif; ?>
                </div>
            </div>

        <?php else: ?>
            <!-- List/Tabel Laporan -->
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="mb-0"><i class="bi bi-list-check"></i> Daftar Laporan</h5>
                        
                    </div>
                    <div>
                        <?php if (EMAIL_ENABLED): ?>
                            <span class="badge bg-info me-2">
                                <i class="bi bi-envelope"></i> Email Aktif
                            </span>
                        <?php endif; ?>
                        <?php if (!$isAdmin): ?>
                            <a href="?action=create" class="btn btn-primary btn-sm">
                                <i class="bi bi-plus-circle"></i> Buat Laporan Baru
                            </a>
                        <?php endif; ?>
                    </div>
                    
                </div>
                <div class="card-body">
                    <?php if (empty($laporans)): ?>
                        <!-- Empty State Message -->
                        <div class="text-center py-5">
                            <i class="bi bi-clipboard-x display-1 text-muted mb-3"></i>
                            <h4 class="text-muted">Belum ada laporan</h4>
                            <p class="text-muted mb-4">
                                <?php if ($isAdmin): ?>
                                    Belum ada laporan yang dibuat oleh mahasiswa
                                <?php else: ?>
                                    Mulai dengan membuat laporan insiden pertama Anda
                                <?php endif; ?>
                            </p>
                            <a href="?action=create" class="btn btn-primary btn-lg">
                                <i class="bi bi-plus-circle"></i> Buat Laporan Pertama
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover table-striped <?= $isAdmin ? 'table-admin' : 'table-mahasiswa' ?>">
                                <thead>
                                    <tr>
                                        <th width="50">#</th>
                                        <th>Judul</th>
                                        <?php if ($isAdmin): ?>
                                            <th>Pelapor</th>
                                            <th>Email</th>
                                        <?php endif; ?>
                                        <th>Kategori</th>
                                        <th>Lokasi</th>
                                        <th width="150">Status</th>
                                        <th width="120">Tanggal</th>
                                        <th width="100">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($laporans as $index => $laporan): 
                                        $isOwner = $laporan['user_id'] == $user['id'];
                                    ?>
                                    <tr>
                                        <td class="text-muted"><?= $index + 1 ?></td>
                                        <td>
                                            <strong><?= htmlspecialchars($laporan['title']) ?></strong>
                                            <?php if (!$isAdmin && $isOwner): ?>
                                                <br><small class="text-muted">ID: #<?= $laporan['id'] ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <?php if ($isAdmin): ?>
                                            <td>
                                                <?= htmlspecialchars($laporan['user_name'] ?? '-') ?>
                                                <?php if ($laporan['user_id'] == $user['id']): ?>
                                                    <span class="badge bg-secondary">Anda</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <small class="text-muted">
                                                    <?php 
                                                    $stmt = $db->prepare("SELECT email FROM users WHERE id = ?");
                                                    $stmt->execute([$laporan['user_id']]);
                                                    $userData = $stmt->fetch();
                                                    echo $userData ? htmlspecialchars($userData['email']) : '-';
                                                    ?>
                                                </small>
                                            </td>
                                        <?php endif; ?>
                                        <td>
                                            <span class="badge bg-secondary">
                                                <?= htmlspecialchars($laporan['kategori_name'] ?? '-') ?>
                                            </span>
                                        </td>
                                        <td>
                                            <small><?= htmlspecialchars($laporan['location_address']) ?></small>
                                            <?php if ($laporan['latitude'] && $laporan['longitude']): ?>
                                                <br>
                                                <small class="text-muted">
                                                    <i class="bi bi-geo-alt"></i> 
                                                    <?= round($laporan['latitude'], 4) ?>, <?= round($laporan['longitude'], 4) ?>
                                                </small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($isAdmin): ?>
                                                <!-- Quick Status Update (Admin) di tabel -->
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="update_status" value="1">
                                                    <input type="hidden" name="id" value="<?= $laporan['id'] ?>">
                                                    <select name="status" 
                                                            class="form-select form-select-sm status-select" 
                                                            data-id="<?= $laporan['id'] ?>"
                                                            onchange="updateStatus(this)">
                                                        <option value="<?= STATUS_PENDING ?>" 
                                                            <?= $laporan['status'] == STATUS_PENDING ? 'selected' : '' ?>
                                                            data-class="warning">
                                                            Menunggu
                                                        </option>
                                                        <option value="<?= STATUS_PROCESSED ?>" 
                                                            <?= $laporan['status'] == STATUS_PROCESSED ? 'selected' : '' ?>
                                                            data-class="info">
                                                            Diproses
                                                        </option>
                                                        <option value="<?= STATUS_RESOLVED ?>" 
                                                            <?= $laporan['status'] == STATUS_RESOLVED ? 'selected' : '' ?>
                                                            data-class="success">
                                                            Selesai
                                                        </option>
                                                    </select>
                                                </form>
                                            <?php else: ?>
                                                <!-- Status View (Mahasiswa) -->
                                                <span class="badge bg-<?= getStatusBadge($laporan['status']) ?>">
                                                    <i class="bi bi-<?= 
                                                        $laporan['status'] == STATUS_PENDING ? 'clock' : 
                                                        ($laporan['status'] == STATUS_PROCESSED ? 'gear' : 'check-circle')
                                                    ?>"></i>
                                                    <?= getStatusText($laporan['status']) ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <small><?= formatDate($laporan['created_at'], 'd/m/Y') ?></small>
                                            <br>
                                            <small class="text-muted"><?= formatDate($laporan['created_at'], 'H:i') ?></small>
                                        </td>
                                        <td>
                                            <div class="d-flex gap-1"> 
                                                <!-- Untuk Admin: Tombol Lihat Detail -->
                                                <?php if ($isAdmin): ?>
                                                    <a href="laporan.php?action=view&id=<?= $laporan['id'] ?>" 
                                                    class="btn btn-outline-info btn-sm" 
                                                    title="Lihat Detail">
                                                        <i class="bi bi-eye"></i>
                                                    </a>
                                                <?php else: ?>
                                                    <!-- Untuk Mahasiswa: Tombol Edit (hanya laporannya sendiri) -->
                                                    <?php if ($isOwner): ?>
                                                        <a href="laporan.php?action=edit&id=<?= $laporan['id'] ?>" 
                                                        class="btn btn-outline-primary btn-sm" 
                                                        title="Edit">
                                                            <i class="bi bi-pencil"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                                
                                                <!-- Delete Button -->
                                                <?php if ($isAdmin || $isOwner): ?>
                                                    <button type="button" 
                                                            class="btn btn-outline-danger btn-sm" 
                                                            title="Hapus"
                                                            onclick="confirmDelete(<?= $laporan['id'] ?>, '<?= htmlspecialchars(addslashes($laporan['title'])) ?>')">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                <?php endif; ?>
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
                    <?php if ($isAdmin): ?>
                        <div class="alert alert-warning">
                            <i class="bi bi-exclamation-triangle"></i>
                            <strong>Perhatian Admin:</strong> Penghapusan laporan akan mengirim notifikasi ke pelapor.
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <form method="POST" id="deleteForm">
                        <input type="hidden" name="delete" value="1">
                        <input type="hidden" name="id" id="deleteId">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger">Hapus</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Leaflet JS -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    
    <script>

        let liveMap = null;
        let userMarker = null;
        let accuracyCircle = null;
        let isLocationDetected = false;
        let watchId = null;

        // Initialize Free Map (OpenStreetMap)
        function initFreeMap() {
            // Show loading
            document.getElementById('mapLoading').classList.add('active');
            
            // Default to campus location
            const defaultLat = <?= CAMPUS_LAT ?>;
            const defaultLng = <?= CAMPUS_LNG ?>;
            
            // Initialize map
            liveMap = L.map('liveMap').setView([defaultLat, defaultLng], 15);
            
            // Add OpenStreetMap tiles (FREE)
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
                maxZoom: 19
            }).addTo(liveMap);
            
            // Add campus marker
            L.marker([defaultLat, defaultLng], {
                icon: L.divIcon({
                    className: 'campus-marker',
                    html: '<div class="text-center"><i class="bi bi-building text-primary fs-4"></i><br><small class="text-muted">Kampus</small></div>',
                    iconSize: [40, 40],
                    iconAnchor: [20, 40]
                })
            }).addTo(liveMap)
              .bindPopup('<strong>Pusat Kampus</strong><br>Lokasi default sistem');
            
            // Hide loading
            setTimeout(() => {
                document.getElementById('mapLoading').classList.remove('active');
            }, 500);
            
            // Jika ada lokasi dari laporan yang sedang dilihat/diedit
            <?php if (isset($editLaporan) && $editLaporan['latitude'] && $editLaporan['longitude']): ?>
                setTimeout(() => {
                    updateMapWithLocation(
                        <?= $editLaporan['latitude'] ?>, 
                        <?= $editLaporan['longitude'] ?>, 
                        20
                    );
                    updateLocationInfo(
                        <?= $editLaporan['latitude'] ?>, 
                        <?= $editLaporan['longitude'] ?>, 
                        20
                    );
                    
                    // Update UI jika mode edit
                    <?php if ($action === 'edit'): ?>
                        document.getElementById('detectLocationBtn').innerHTML = '<i class="bi bi-check-circle"></i> Lokasi Terdeteksi';
                        document.getElementById('detectLocationBtn').classList.remove('btn-primary');
                        document.getElementById('detectLocationBtn').classList.add('btn-success');
                        document.getElementById('clearLocationBtn').style.display = 'block';
                        isLocationDetected = true;
                    <?php endif; ?>
                }, 1000);
            <?php endif; ?>
        }

        // Custom user marker icon
        function createUserMarkerIcon() {
            return L.divIcon({
                className: 'user-marker',
                html: `
                    <div style="position: relative;">
                        <div class="pulse-ring"></div>
                        <i class="bi bi-geo-alt-fill text-danger fs-3"></i>
                    </div>
                `,
                iconSize: [30, 30],
                iconAnchor: [15, 30]
            });
        }

        // Detect user location
        function detectUserLocation() {
            const btn = document.getElementById('detectLocationBtn');
            const status = document.getElementById('locationStatus');
            
            // Check browser support
            if (!navigator.geolocation) {
                status.innerHTML = '<span class="text-danger">Browser tidak mendukung geolocation</span>';
                return;
            }
            
            // Set loading state
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Mendeteksi...';
            btn.disabled = true;
            status.innerHTML = '<span class="text-warning">Meminta izin lokasi...</span>';
            
            // Request location with high accuracy
            navigator.geolocation.getCurrentPosition(
                // Success
                function(position) {
                    const lat = position.coords.latitude;
                    const lng = position.coords.longitude;
                    const accuracy = position.coords.accuracy;
                    
                    // Save to hidden inputs
                    document.getElementById('latitudeInput').value = lat;
                    document.getElementById('longitudeInput').value = lng;
                    document.getElementById('accuracyInput').value = accuracy;
                    
                    // Update UI
                    updateLocationInfo(lat, lng, accuracy);
                    
                    // Update map
                    updateMapWithLocation(lat, lng, accuracy);
                    
                    // Get address from coordinates (FREE reverse geocode)
                    getFreeAddress(lat, lng);
                    
                    // Success state
                    isLocationDetected = true;
                    status.innerHTML = '<span class="text-success"><i class="bi bi-check-circle"></i> Lokasi berhasil dideteksi!</span>';
                    btn.innerHTML = '<i class="bi bi-check-circle"></i> Lokasi Terdeteksi';
                    btn.classList.remove('btn-primary');
                    btn.classList.add('btn-success');
                    
                    // Show clear button
                    document.getElementById('clearLocationBtn').style.display = 'block';
                    
                    // Start watching location (for movement)
                    startWatchingLocation();
                },
                // Error
                function(error) {
                    let message = 'Gagal mendeteksi lokasi: ';
                    switch(error.code) {
                        case error.PERMISSION_DENIED:
                            message += 'Izin ditolak. Silakan izinkan akses lokasi di pengaturan browser.';
                            break;
                        case error.POSITION_UNAVAILABLE:
                            message += 'Lokasi tidak tersedia.';
                            break;
                        case error.TIMEOUT:
                            message += 'Waktu habis. Coba lagi.';
                            break;
                        default:
                            message += 'Error tidak diketahui.';
                    }
                    
                    status.innerHTML = `<span class="text-danger"><i class="bi bi-exclamation-triangle"></i> ${message}</span>`;
                    btn.innerHTML = '<i class="bi bi-geo-alt"></i> Coba Lagi';
                    btn.disabled = false;
                    
                    // Show manual input option
                    showManualOption();
                },
                // Options
                {
                    enableHighAccuracy: true,
                    timeout: 15000,
                    maximumAge: 0
                }
            );
        }

        // Update map with user location
        function updateMapWithLocation(lat, lng, accuracy) {
            if (!liveMap) return;
            
            // Clear previous marker and circle
            if (userMarker) liveMap.removeLayer(userMarker);
            if (accuracyCircle) liveMap.removeLayer(accuracyCircle);
            
            // Add user marker with custom icon
            userMarker = L.marker([lat, lng], {
                icon: createUserMarkerIcon(),
                draggable: true // Allow manual adjustment
            }).addTo(liveMap);
            
            // Add accuracy circle
            accuracyCircle = L.circle([lat, lng], {
                color: '#3498db',
                fillColor: '#3498db',
                fillOpacity: 0.1,
                radius: accuracy,
                className: 'accuracy-circle'
            }).addTo(liveMap);
            
            // Center map on user location
            liveMap.setView([lat, lng], 16);
            
            // Add drag event for manual adjustment
            userMarker.on('dragend', function(e) {
                const newLatLng = e.target.getLatLng();
                updateLocationInfo(newLatLng.lat, newLatLng.lng, accuracy);
                getFreeAddress(newLatLng.lat, newLatLng.lng);
            });
            
            // Bind popup
            userMarker.bindPopup(`
                <div class="text-center">
                    <strong><i class="bi bi-person-circle"></i> Lokasi Anda</strong><br>
                    <small>Pindahkan marker jika tidak tepat</small>
                </div>
            `).openPopup();
        }

        // Get address from coordinates (FREE - Nominatim API)
        function getFreeAddress(lat, lng) {
            const status = document.getElementById('locationStatus');
            const addressInput = document.getElementById('locationInput');
            
            status.innerHTML = '<span class="text-info">Mengambil alamat...</span>';
            
            // Use Nominatim (OpenStreetMap's free geocoding service)
            const url = `https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}&zoom=18&addressdetails=1`;
            
            fetch(url, {
                headers: {
                    'Accept-Language': 'id-ID,id;q=0.9',
                    'User-Agent': 'SistemKeamananKampus/1.0'
                }
            })
            .then(response => {
                if (!response.ok) throw new Error('Network error');
                return response.json();
            })
            .then(data => {
                if (data && data.display_name) {
                    // Clean up address (remove country, keep local details)
                    let address = data.display_name;
                    
                    // Prioritize Indonesian address components
                    const components = [];
                    if (data.address.road) components.push(data.address.road);
                    if (data.address.village || data.address.suburb) 
                        components.push(data.address.village || data.address.suburb);
                    if (data.address.city_district) components.push(data.address.city_district);
                    if (data.address.city) components.push(data.address.city);
                    
                    if (components.length > 0) {
                        address = components.join(', ');
                    }
                    
                    addressInput.value = address;
                    status.innerHTML = '<span class="text-success"><i class="bi bi-check-circle"></i> Alamat ditemukan!</span>';
                } else {
                    addressInput.value = `Koordinat: ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
                    status.innerHTML = '<span class="text-warning">Alamat tidak ditemukan, menggunakan koordinat</span>';
                }
            })
            .catch(error => {
                console.error('Reverse geocode error:', error);
                addressInput.value = `Koordinat: ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
                status.innerHTML = '<span class="text-warning">Gagal mengambil alamat, gunakan koordinat</span>';
            });
        }

        // Update location info display
        function updateLocationInfo(lat, lng, accuracy) {
            const coordInfo = document.getElementById('coordinatesInfo');
            const accInfo = document.getElementById('accuracyInfo');
            
            // Format coordinates
            coordInfo.textContent = `${lat.toFixed(6)}, ${lng.toFixed(6)}`;
            coordInfo.className = 'badge bg-success';
            
            // Format accuracy
            const roundedAcc = Math.round(accuracy);
            accInfo.textContent = `${roundedAcc}m`;
            
            // Color code accuracy
            if (accuracy < 50) {
                accInfo.className = 'badge accuracy-high';
            } else if (accuracy < 200) {
                accInfo.className = 'badge accuracy-medium';
            } else {
                accInfo.className = 'badge accuracy-low';
            }
        }

        // Start watching location (for movement)
        function startWatchingLocation() {
            if (watchId) navigator.geolocation.clearWatch(watchId);
            
            watchId = navigator.geolocation.watchPosition(
                function(position) {
                    // Optional: Update location if user moves significantly
                    const newAcc = position.coords.accuracy;
                    if (newAcc < 50) { // Only update if high accuracy
                        updateMapWithLocation(
                            position.coords.latitude,
                            position.coords.longitude,
                            newAcc
                        );
                    }
                },
                function(error) {
                    console.log('Watch position error:', error);
                },
                {
                    enableHighAccuracy: true,
                    maximumAge: 30000,
                    timeout: 10000
                }
            );
        }

        // Clear location
        function clearLocation() {
            if (userMarker) liveMap.removeLayer(userMarker);
            if (accuracyCircle) liveMap.removeLayer(accuracyCircle);
            if (watchId) navigator.geolocation.clearWatch(watchId);
            
            document.getElementById('latitudeInput').value = '';
            document.getElementById('longitudeInput').value = '';
            document.getElementById('accuracyInput').value = '';
            document.getElementById('coordinatesInfo').textContent = '-';
            document.getElementById('accuracyInfo').textContent = '-';
            document.getElementById('locationStatus').innerHTML = 'Lokasi dihapus. Deteksi ulang atau masukkan manual.';
            
            const btn = document.getElementById('detectLocationBtn');
            btn.innerHTML = '<i class="bi bi-geo-alt"></i> Deteksi Lokasi Saya';
            btn.classList.remove('btn-success');
            btn.classList.add('btn-primary');
            btn.disabled = false;
            
            document.getElementById('clearLocationBtn').style.display = 'none';
            isLocationDetected = false;
        }

        // Manual input option
        function showManualOption() {
            const status = document.getElementById('locationStatus');
            status.innerHTML += '<br><small class="text-muted">Anda dapat memasukkan alamat manual di atas</small>';
        }

        // Map controls
        function setupMapControls() {
            // Zoom in
            document.getElementById('zoomInBtn').addEventListener('click', function() {
                liveMap.zoomIn();
            });
            
            // Zoom out
            document.getElementById('zoomOutBtn').addEventListener('click', function() {
                liveMap.zoomOut();
            });
            
            // Locate button (re-center)
            document.getElementById('locateBtn').addEventListener('click', function() {
                if (userMarker) {
                    liveMap.setView(userMarker.getLatLng(), liveMap.getZoom());
                } else {
                    liveMap.setView([<?= CAMPUS_LAT ?>, <?= CAMPUS_LNG ?>], 15);
                }
            });
        }

        // Form validation
        function setupFormValidation() {
            const form = document.getElementById('laporanForm');
            if (!form) return;
            
            form.addEventListener('submit', function(e) {
                if (!isLocationDetected && !document.getElementById('locationInput').value.trim()) {
                    e.preventDefault();
                    alert('Silakan deteksi lokasi atau masukkan alamat manual!');
                    return false;
                }
                
                return true;
            });
        }

        // Initialize everything
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize free map
            initFreeMap();
            
            // Setup event listeners (hanya untuk mode create/edit)
            <?php if ($action !== 'view'): ?>
                document.getElementById('detectLocationBtn').addEventListener('click', detectUserLocation);
                document.getElementById('clearLocationBtn').addEventListener('click', clearLocation);
                
                // Setup map controls
                setupMapControls();
                
                // Setup form validation
                setupFormValidation();
            <?php endif; ?>
        });

        function confirmDelete(id, title) {
            const modal = new bootstrap.Modal(document.getElementById('deleteModal'));
            const message = document.getElementById('deleteMessage');
            const deleteId = document.getElementById('deleteId');
            
            message.innerHTML = `Hapus laporan <strong>"${title}"</strong>?<br><small class="text-danger">Tindakan ini tidak dapat dibatalkan!</small>`;
            deleteId.value = id;
            modal.show();
        }
        
        function updateStatus(select) {
            if (confirm('Update status laporan ini? Notifikasi email akan dikirim ke pelapor.')) {
                select.form.submit();
            } else {
                // Reset to original value
                select.value = select.dataset.original;
            }
        }
        
        // Store original values for status selects
        document.querySelectorAll('.status-select').forEach(select => {
            select.dataset.original = select.value;
        });
        
        // Form validation
        document.getElementById('laporanForm')?.addEventListener('submit', function(e) {
            const location = document.getElementById('locationInput').value;
            if (!location || location.trim().length < 5) {
                e.preventDefault();
                alert('Lokasi harus diisi dengan detail minimal 5 karakter');
                return false;
            }
            return true;
        });
        
        // Auto-hide alerts after 5 seconds
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
    </script>
</body>
</html>