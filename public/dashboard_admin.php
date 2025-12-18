<?php
require_once '../config/constants.php';
require_once '../lib/auth.php';
require_once '../lib/functions.php';
require_once '../models/Laporan.php';
require_once '../models/Kategori.php';

checkLogin();
checkAdmin();

$database = new Database();
$db = $database->connect();

$auth = new Auth();
$user = $auth->getCurrentUser();

$laporanModel = new Laporan($db);
$kategoriModel = new Kategori($db);

// Get stats
$stats = $laporanModel->getStats();
$categories = $kategoriModel->getAll();
$recentLaporans = array_slice($stats['recent'], 0, 5);

// Count pending reports
$pendingCount = 0;
foreach ($stats['by_status'] as $status) {
    if ($status['status'] === STATUS_PENDING) {
        $pendingCount = $status['count'];
        break;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - <?= SITE_NAME ?></title>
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
                <span class="navbar-text me-4">
                    <i class="bi bi-person-circle"></i> <?= $user['name'] ?> (Admin)
                </span>
            </div>
            <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
        </div>
    </nav>

    
    <div class="container mt-4">
        <!-- Header -->
        <div class="row mb-4">
            <div class="col">
                <h2><i class="bi bi-speedometer2"></i> Dashboard Admin</h2>
                <p class="text-muted">Selamat datang, <?= $user['name'] ?></p>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card text-white bg-primary">
                    <div class="card-body">
                        <h6 class="card-title">Total Laporan</h6>
                        <h2><?= $stats['total'] ?></h2>
                        <a href="laporan.php" class="text-white">Lihat semua →</a>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-white bg-warning">
                    <div class="card-body">
                        <h6 class="card-title">Menunggu Diproses</h6>
                        <h2><?= $pendingCount ?></h2>
                        <a href="laporan.php?filter=pending" class="text-white">Tinjau sekarang →</a>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-white bg-success">
                    <div class="card-body">
                        <h6 class="card-title">Kategori</h6>
                        <h2><?= count($categories) ?></h2>
                        <a href="kategori.php" class="text-white">Kelola kategori →</a>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-white bg-info">
                    <div class="card-body">
                        <h6 class="card-title">Analitik</h6>
                        <h2><i class="bi bi-graph-up"></i></h2>
                        <a href="analitik.php" class="text-white">Lihat statistik →</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="row mb-4">
            <div class="col">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Aksi Cepat</h5>
                    </div>
                    <div class="card-body">
                        <div class="row g-2">
                            <div class="col-md-3">
                                <a href="kategori.php?action=create" class="btn btn-outline-primary w-100">
                                    <i class="bi bi-plus-circle"></i> Tambah Kategori
                                </a>
                            </div>
                            <div class="col-md-3">
                                <a href="laporan.php" class="btn btn-outline-success w-100">
                                    <i class="bi bi-eye"></i> Lihat Laporan
                                </a>
                            </div>
                            <div class="col-md-3">
                                <a href="analitik.php" class="btn btn-outline-info w-100">
                                    <i class="bi bi-bar-chart"></i> Analitik
                                </a>
                            </div>
                            <div class="col-md-3">
                                <a href="notifikasi.php" class="btn btn-outline-warning w-100">
                                    <i class="bi bi-bell"></i> Notifikasi
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Reports -->
        <div class="row">
            <div class="col">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Laporan Terbaru</h5>
                        <a href="laporan.php" class="btn btn-outline-secondary btn-sm">Lihat Semua</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($recentLaporans)): ?>
                            <p class="text-muted text-center">Belum ada laporan</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Judul</th>
                                            <th>Lokasi</th>
                                            <th>Status</th>
                                            <th>Tanggal</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentLaporans as $index => $laporan): ?>
                                        <tr>
                                            <td><?= $index + 1 ?></td>
                                            <td><?= htmlspecialchars($laporan['title']) ?></td>
                                            <td><?= htmlspecialchars($laporan['location_address']) ?></td>
                                            <td>
                                                <span class="badge bg-<?= getStatusBadge($laporan['status']) ?>">
                                                    <?= getStatusText($laporan['status']) ?>
                                                </span>
                                            </td>
                                            <td><?= formatDate($laporan['created_at']) ?></td>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>