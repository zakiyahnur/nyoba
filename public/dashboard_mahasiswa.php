<?php
require_once '../config/constants.php';
require_once '../lib/auth.php';
require_once '../lib/functions.php';
require_once '../lib/notifications.php';

checkLogin();

$database = new Database();
$db = $database->connect();

$auth = new Auth();
$user = $auth->getCurrentUser();

// Pastikan hanya mahasiswa yang bisa akses
if ($user['role'] !== ROLE_MAHASISWA) {
    header('Location: dashboard_admin.php');
    exit;
}

// Ambil data laporan user
$stmt = $db->prepare("
    SELECT laporan.*, kategori.name AS kategori_name 
    FROM laporan 
    LEFT JOIN kategori ON laporan.kategori_id = kategori.id 
    WHERE laporan.user_id = ? 
    ORDER BY laporan.created_at DESC
");
$stmt->execute([$user['id']]);
$laporans = $stmt->fetchAll();


$stmt = $db->prepare("SELECT COUNT(*) as count FROM notifikasi WHERE user_id = ? AND status = 'unread'");
$stmt->execute([$user['id']]);
$unread_count = $stmt->fetch()['count'];

$totalLaporans = count($laporans);
$pendingCount = 0;
$resolvedCount = 0;

foreach ($laporans as $laporan) {
    if ($laporan['status'] === 'Menunggu') {
        $pendingCount++;
    } elseif ($laporan['status'] === 'Selesai') {
        $resolvedCount++;
    }
}

// Ambil 5 laporan terbaru
$recentLaporans = array_slice($laporans, 0, 5);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Mahasiswa - <?= SITE_NAME ?></title>
    <?php include 'header.php'; ?>
    <link rel="stylesheet" href="style.css">
    <style>
        .aksi-cell {
            white-space: nowrap;
            min-width: 100px;
        }
    </style>
    
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark fixed-top">
        <div class="container">
            <a class="navbar-brand" href="dashboard_mahasiswa.php">
                <i class="bi bi-shield-check"></i> <?= SITE_NAME ?>
            </a>
            
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link active" href="dashboard_mahasiswa.php"><i class="bi bi-house"></i> Dashboard</a></li>
                <li class="nav-item"><a class="nav-link active" href="laporan.php"><i class="bi bi-clipboard"></i> Laporan</a></li>
                
            </ul>


            <div class="navbar-nav ms-auto align-items-center">
                <!-- Notifications Dropdown -->
        
                <li class="nav-item">
                    <a class="nav-link active" href="notifikasi.php">
                        <i class="bi bi-bell"></i> 
                        <?php if ($unread_count > 0): ?>
                            <span class="badge bg-danger badge-unread"><?= $unread_count ?></span>
                        <?php endif; ?>
                    </a>
                </li>
            
                <div class="navbar-text me-4">
                    <i class="bi bi-person-circle"></i>
                    <?= $user['name'] ?> (Mahasiswa)
                </div>
                <a href="logout.php" class="btn btn-outline-light btn-sm">
                     Logout
                </a>
            </div>
        </div>
    </nav>


    <div class="container mt-4">
        <h3><i class="bi bi-house"></i> Dashboard Mahasiswa</h3>
    
        <div class="card mt-3">
            <div class="card-body">
                <h5>Halo, <?= $user['name'] ?> 👋</h5>
                <p>Selamat datang di Sistem Pelaporan Keamanan Kampus. Pantau dan laporkan insiden keamanan di area kampus.</p>
                <a href="laporan.php?action=create" class="btn btn-primary">
                    <i class="bi bi-plus-circle"></i> Buat Laporan Baru
                </a>
            </div>
        </div>

        <!-- Quick Stats -->
        <div class="row mt-4">
            <div class="col-md-4">
                <div class="card stat-card text-white bg-primary">
                    <div class="card-body text-center">
                        <i class="bi bi-clipboard-data fs-1 mb-2"></i>
                        <h2><?= $totalLaporans ?></h2>
                        <h6>Total Laporan</h6>
                    </div>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="card stat-card text-white bg-warning">
                    <div class="card-body text-center">
                        <i class="bi bi-clock-history fs-1 mb-2"></i>
                        <h2><?= $pendingCount ?></h2>
                        <h6>Menunggu Diproses</h6>
                    </div>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="card stat-card text-white bg-success">
                    <div class="card-body text-center">
                        <i class="bi bi-check-circle fs-1 mb-2"></i>
                        <h2><?= $resolvedCount ?></h2>
                        <h6>Selesai</h6>
                    </div>
                </div>
            </div>
            
        </div>


        <!-- Recent Reports -->
        <div class="row mt-4">
            <div class="col">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Daftar Laporan Saya </h5>
                        <a href="laporan.php" class="btn btn-outline-secondary btn-sm">Lihat Semua</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($recentLaporans)): ?>
                            <div class="text-center py-4">
                                <i class="bi bi-clipboard-x fs-1 text-muted"></i>
                                <h5 class="mt-3">Belum ada laporan</h5>
                                <p class="text-muted">Mulai dengan membuat laporan pertama Anda</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Judul</th>
                                            <th>Kategori</th>
                                            <th>Lokasi</th>
                                            <th>Status</th>
                                            <th>Tanggal</th>

                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentLaporans as $laporan ): ?>
                                        <tr>
                                            <td>
                                                <strong><?= htmlspecialchars($laporan['title']) ?></strong>
                                            </td>
                                            <td>
                                                <?= htmlspecialchars($laporan['kategori_name']) ?>
                                            </td>
                                            <td>
                                                <small><?= htmlspecialchars($laporan['location_address']) ?></small>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?= getStatusBadge($laporan['status']) ?>">
                                                    <?= getStatusText($laporan['status']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <small><?= formatDate($laporan['created_at']) ?></small>
                                            </td>
                                            
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

</body>
</html>