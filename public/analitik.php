<?php
require_once '../config/constants.php';
require_once '../lib/auth.php';
require_once '../lib/functions.php';
require_once '../models/Laporan.php';

checkLogin();
checkAdmin();

$auth = new Auth();
$user = $auth->getCurrentUser();

$database = new Database();
$db = $database->connect();

$laporanModel = new Laporan($db);

// Get data for charts
$monthlyData = $laporanModel->getByMonth();
$stats = $laporanModel->getStats();

// === ANALITIK AREA RAWAN ===
$hotspotQuery = "
    SELECT 
        l.location_address,
        k.name as kategori,
        COUNT(*) as jumlah,
        ROUND(AVG(CASE 
            WHEN l.status = 'resolved' THEN 1 
            WHEN l.status = 'processed' THEN 0.5 
            ELSE 0 
        END), 2) as tingkat_penyelesaian
    FROM laporan l
    LEFT JOIN kategori k ON l.kategori_id = k.id
    WHERE l.latitude IS NOT NULL AND l.longitude IS NOT NULL
    GROUP BY l.location_address, k.name
    HAVING COUNT(*) >= 2
    ORDER BY jumlah DESC
    LIMIT 10
";

$hotspotStmt = $db->prepare($hotspotQuery);
$hotspotStmt->execute();
$hotspots = $hotspotStmt->fetchAll();

// === POLA WAKTU KEJADIAN ===
$hourPatternQuery = "
    SELECT 
        HOUR(created_at) as jam,
        COUNT(*) as jumlah
    FROM laporan
    GROUP BY HOUR(created_at)
    ORDER BY jam
";
$hourStmt = $db->prepare($hourPatternQuery);
$hourStmt->execute();
$hourPattern = $hourStmt->fetchAll();

$dayPatternQuery = "
    SELECT 
        DAYNAME(created_at) as hari,
        COUNT(*) as jumlah
    FROM laporan
    GROUP BY DAYNAME(created_at), DAYOFWEEK(created_at)
    ORDER BY DAYOFWEEK(created_at)
";
$dayStmt = $db->prepare($dayPatternQuery);
$dayStmt->execute();
$dayPattern = $dayStmt->fetchAll();

// === ANALISIS KORELASI ===
$correlationQuery = "
    SELECT 
        k.name as kategori,
        HOUR(l.created_at) as jam,
        DAYNAME(l.created_at) as hari,
        COUNT(*) as frekuensi
    FROM laporan l
    JOIN kategori k ON l.kategori_id = k.id
    GROUP BY k.name, HOUR(l.created_at), DAYNAME(l.created_at)
    HAVING COUNT(*) >= 2
    ORDER BY frekuensi DESC
    LIMIT 15
";
$correlationStmt = $db->prepare($correlationQuery);
$correlationStmt->execute();
$correlations = $correlationStmt->fetchAll();

// === DATA UNTUK HEATMAP ===
$heatmapQuery = "
    SELECT 
        latitude,
        longitude,
        location_address,
        COUNT(*) as count
    FROM laporan
    WHERE latitude IS NOT NULL AND longitude IS NOT NULL
    GROUP BY latitude, longitude, location_address
    ORDER BY count DESC
";
$heatmapStmt = $db->prepare($heatmapQuery);
$heatmapStmt->execute();
$heatmapData = $heatmapStmt->fetchAll();

// === CSV EXPORT FUNCTIONALITY ===
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    headerExportCSV();
    
    $query = "SELECT 
                l.id,
                l.title,
                l.description,
                l.location_address,
                l.latitude,
                l.longitude,
                l.status,
                DATE_FORMAT(l.created_at, '%Y-%m-%d %H:%i:%s') as tanggal,
                u.name as pelapor,
                u.email,
                k.name as kategori
              FROM laporan l
              LEFT JOIN users u ON l.user_id = u.id
              LEFT JOIN kategori k ON l.kategori_id = k.id
              ORDER BY l.created_at DESC";
    
    $stmt = $db->prepare($query);
    $stmt->execute();
    $reports = $stmt->fetchAll();
    
    $headers = [
        'ID', 'Judul', 'Deskripsi', 'Lokasi', 'Latitude', 'Longitude',
        'Status', 'Status (ID)', 'Tanggal', 'Pelapor', 'Email', 'Kategori',
        'Area Kampus', 'Durasi (hari)'
    ];
    
    outputCSV($headers);
    
    foreach ($reports as $report) {
        $isInsideCampus = isInsideCampus($report['latitude'], $report['longitude']) ? 'Ya' : 'Tidak';
        $statusId = $report['status'];
        $statusText = getStatusText($statusId);
        $duration = date_diff(
            date_create($report['tanggal']),
            date_create()
        )->format('%a');
        
        $row = [
            $report['id'],
            $report['title'],
            $report['description'],
            $report['location_address'],
            $report['latitude'],
            $report['longitude'],
            $statusText,
            $statusId,
            $report['tanggal'],
            $report['pelapor'] ?? '-',
            $report['email'] ?? '-',
            $report['kategori'] ?? '-',
            $isInsideCampus,
            $duration
        ];
        
        outputCSV($row);
    }
    
    exit;
}

function headerExportCSV() {
    $filename = 'laporan_keamanan_' . date('Y-m-d_H-i-s') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
}

function outputCSV($data) {
    $output = fopen('php://output', 'w');
    fputcsv($output, $data);
    fclose($output);
}

function isInsideCampus($lat, $lng) {
    $earthRadius = 6371;
    $dLat = deg2rad($lat - CAMPUS_LAT);
    $dLng = deg2rad($lng - CAMPUS_LNG);
    
    $a = sin($dLat/2) * sin($dLat/2) +
         cos(deg2rad(CAMPUS_LAT)) * cos(deg2rad($lat)) *
         sin($dLng/2) * sin($dLng/2);
    
    $c = 2 * atan2(sqrt($a), sqrt(1-$a));
    $distance = $earthRadius * $c;
    
    return $distance <= 2.5;
}

// Prepare chart data
$months = [];
$counts = [];
foreach (array_reverse($monthlyData) as $data) {
    $months[] = date('M Y', strtotime($data['month'] . '-01'));
    $counts[] = $data['count'];
}

// Status distribution
$statusData = [];
foreach ($stats['by_status'] as $status) {
    $statusData[] = [
        'label' => getStatusText($status['status']),
        'count' => $status['count']
    ];
}

// Hitung statistik frekuensi
$avgIncidents = count($counts) > 0 ? number_format(array_sum($counts)/count($counts), 1) : 0;
$maxIncidents = count($counts) > 0 ? max($counts) : 0;
$minIncidents = count($counts) > 0 ? min($counts) : 0;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analitik - <?= SITE_NAME ?></title>
    <?php include 'header.php'; ?>
    <!-- Leaflet untuk Heatmap -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="https://unpkg.com/leaflet.heat@0.2.0/dist/leaflet-heat.css" />
    <link rel="stylesheet" href="style.css">
    <style>
        .chart-container {
        position: relative;
        height: 300px;
        width: 100%;
    }
    </style>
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
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-bar-chart"></i> Analitik Frekuensi Insiden</h2>
            <div>
                <div class="btn-group" role="group">
                    <button type="button" class="btn btn-primary dropdown-toggle btn-sm ms-2" data-bs-toggle="dropdown">
                        <i class="bi bi-download"></i> Export
                    </button>
                    <ul class="dropdown-menu">
                        <li>
                            <a class="dropdown-item" href="?export=csv">
                                <i class="bi bi-file-earmark-spreadsheet"></i> Export CSV (Semua Data)
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="#" onclick="exportChartData()">
                                <i class="bi bi-bar-chart-line"></i> Export Data Grafik (JSON)
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="analitik.php?export=csv&filter=monthly">
                                <i class="bi bi-calendar-month"></i> Export Data Bulanan
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="#" onclick="exportHotspotData()">
                                <i class="bi bi-geo-alt"></i> Export Data Area Rawan
                            </a>
                        </li>
                    </ul>
                </div>
                <a href="dashboard_admin.php" class="btn btn-outline-secondary btn-sm ms-2">
                    <i class="bi bi-arrow-left"></i> Kembali ke Dashboard
                </a>
            </div>
        </div>

        <!-- Frekuensi Statistik -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="card bg-info text-white">
                    <div class="card-body text-center">
                        <h5><?= $avgIncidents ?></h5>
                        <p>Rata-rata Insiden/Bulan</p>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-warning text-dark">
                    <div class="card-body text-center">
                        <h5><?= $maxIncidents ?></h5>
                        <p>Insiden Tertinggi (Bulan)</p>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-success text-white">
                    <div class="card-body text-center">
                        <h5><?= $minIncidents ?></h5>
                        <p>Insiden Terendah (Bulan)</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Section -->
        <div class="row g-4">
            <div class="col-md-8">
                <div class="card ">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Frekuensi Insiden per Bulan</h5>
                        <button class="btn btn-sm btn-outline-primary" onclick="downloadChart('monthlyChart', 'frekuensi_insiden_per_bulan.png')">
                            <i class="bi bi-download"></i> Simpan Grafik
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="chart-container">
                            <canvas id="monthlyChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Distribusi Status</h5>
                        <button class="btn btn-sm btn-outline-primary" onclick="downloadChart('statusChart', 'distribusi_status.png')">
                            <i class="bi bi-download"></i> Simpan Grafik
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="chart-container">
                            <canvas id="statusChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ANALITIK AREA RAWAN DAN POLA KEJADIAN -->
        <div class="row mt-4">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="bi bi-map"></i> Area Rawan (Hotspot)</h5>
                        <span class="badge bg-danger">Top 10 Lokasi</span>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead>
                                    <tr>
                                        <th>Lokasi</th>
                                        <th>Kategori</th>
                                        <th>Frekuensi</th>
                                        <th>% Selesai</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($hotspots as $hotspot): ?>
                                    <tr>
                                        <td>
                                            <small title="<?= htmlspecialchars($hotspot['location_address']) ?>">
                                                <?= substr(htmlspecialchars($hotspot['location_address']), 0, 30) ?>...
                                            </small>
                                        </td>
                                        <td><span class="badge bg-secondary"><?= htmlspecialchars($hotspot['kategori']) ?></span></td>
                                        <td>
                                            <span class="badge bg-<?= $hotspot['jumlah'] >= 5 ? 'danger' : ($hotspot['jumlah'] >= 3 ? 'warning' : 'info') ?>">
                                                <?= $hotspot['jumlah'] ?>x
                                            </span>
                                        </td>
                                        <td>
                                            <div class="progress progress-thin">
                                                <div class="progress-bar bg-<?= $hotspot['tingkat_penyelesaian'] >= 0.7 ? 'success' : ($hotspot['tingkat_penyelesaian'] >= 0.4 ? 'warning' : 'danger') ?>" 
                                                     style="width: <?= $hotspot['tingkat_penyelesaian'] * 100 ?>%">
                                                </div>
                                            </div>
                                            <small class="text-muted"><?= round($hotspot['tingkat_penyelesaian'] * 100) ?>%</small>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="bi bi-clock-history"></i> Pola Waktu Kejadian</h5>
                    </div>
                    <div class="card-body">
                        <div class="chart-container">
                            <canvas id="timePatternChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- HEATMAP LOKASI KEJADIAN -->
        <div class="card mt-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-geo-alt"></i> Heatmap Lokasi Kejadian</h5>
            </div>
            <div class="card-body">
                <div id="heatmapContainer">
                    <!-- Peta akan dimuat via JavaScript -->
                    <div class="text-center py-5">
                        <i class="bi bi-map fs-1 text-muted"></i>
                        <p class="mt-2">Memuat peta lokasi kejadian...</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- POLA KORELASI KATEGORI & WAKTU -->
        <div class="card mt-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-diagram-3"></i> Pola Kejadian Berdasarkan Kategori & Waktu</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm pattern-table">
                        <thead>
                            <tr>
                                <th>Kategori Insiden</th>
                                <th>Jam Umum</th>
                                <th>Hari Umum</th>
                                <th>Frekuensi Pola</th>
                                <th>Rekomendasi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($correlations as $pattern): ?>
                            <tr>
                                <td><span class="badge bg-primary"><?= htmlspecialchars($pattern['kategori']) ?></span></td>
                                <td><?= $pattern['jam'] . ':00' ?></td>
                                <td><?= $pattern['hari'] ?></td>
                                <td>
                                    <span class="badge bg-<?= $pattern['frekuensi'] >= 5 ? 'danger' : ($pattern['frekuensi'] >= 3 ? 'warning' : 'info') ?>">
                                        <?= $pattern['frekuensi'] ?>x
                                    </span>
                                </td>
                                <td>
                                    <small>
                                        <?php
                                        $recommendation = "";
                                        if ($pattern['jam'] >= 18 || $pattern['jam'] <= 6) {
                                            $recommendation = "🕶️ Perkuat patroli malam";
                                        } elseif ($pattern['hari'] == 'Friday' || $pattern['hari'] == 'Saturday') {
                                            $recommendation = "🎯 Fokus akhir pekan";
                                        } else {
                                            $recommendation = "👁️ Tingkatkan pengawasan";
                                        }
                                        echo $recommendation;
                                        ?>
                                    </small>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Data Table for Export -->
        <div class="card mt-4">
            <div class="card-header">
                <h5 class="mb-0">Data Mentah untuk Ekspor</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Bulan</th>
                                <th>Frekuensi Insiden</th>
                                <th>Pending</th>
                                <th>Diproses</th>
                                <th>Selesai</th>
                                <th>Trend</th>
                                <th>Export</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $monthlyStatusQuery = "
                                SELECT 
                                    DATE_FORMAT(created_at, '%Y-%m') as bulan,
                                    COUNT(*) as total,
                                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                                    SUM(CASE WHEN status = 'processed' THEN 1 ELSE 0 END) as processed,
                                    SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved
                                FROM laporan 
                                GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                                ORDER BY bulan DESC
                                LIMIT 6
                            ";
                            $stmt = $db->prepare($monthlyStatusQuery);
                            $stmt->execute();
                            $monthlyBreakdown = $stmt->fetchAll();
                            
                            $previousCount = null;
                            foreach ($monthlyBreakdown as $row):
                                $currentCount = $row['total'];
                                $trendIcon = '';
                                $trendColor = '';
                                
                                if ($previousCount !== null) {
                                    if ($currentCount > $previousCount) {
                                        $trendIcon = 'bi-arrow-up';
                                        $trendColor = 'text-danger';
                                    } elseif ($currentCount < $previousCount) {
                                        $trendIcon = 'bi-arrow-down';
                                        $trendColor = 'text-success';
                                    } else {
                                        $trendIcon = 'bi-dash';
                                        $trendColor = 'text-secondary';
                                    }
                                }
                                $previousCount = $currentCount;
                            ?>
                            <tr>
                                <td><?= date('M Y', strtotime($row['bulan'] . '-01')) ?></td>
                                <td><strong><?= $row['total'] ?></strong> insiden</td>
                                <td><?= $row['pending'] ?></td>
                                <td><?= $row['processed'] ?></td>
                                <td><?= $row['resolved'] ?></td>
                                <td>
                                    <?php if ($trendIcon): ?>
                                        <i class="bi <?= $trendIcon ?> <?= $trendColor ?>"></i>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="analitik.php?export=csv&month=<?= $row['bulan'] ?>" 
                                       class="btn btn-sm btn-outline-success" title="Export bulan ini">
                                        <i class="bi bi-download"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Monthly Trend Chart - BAR CHART
        const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
        const monthlyChart = new Chart(monthlyCtx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($months) ?>,
                datasets: [{
                    label: 'Frekuensi Insiden',
                    data: <?= json_encode($counts) ?>,
                    backgroundColor: (context) => {
                        const value = context.dataset.data[context.dataIndex];
                        const maxValue = Math.max(...<?= json_encode($counts) ?>);
                        const ratio = value / maxValue;
                        
                        if (ratio > 0.7) return 'rgba(220, 53, 69, 0.8)';
                        if (ratio > 0.4) return 'rgba(255, 193, 7, 0.8)';
                        return 'rgba(25, 135, 84, 0.8)';
                    },
                    borderColor: (context) => {
                        const value = context.dataset.data[context.dataIndex];
                        const maxValue = Math.max(...<?= json_encode($counts) ?>);
                        const ratio = value / maxValue;
                        
                        if (ratio > 0.7) return '#dc3545';
                        if (ratio > 0.4) return '#ffc107';
                        return '#198754';
                    },
                    borderWidth: 2,
                    borderRadius: 6,
                    borderSkipped: false
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    title: {
                        display: true,
                        text: 'Trend Frekuensi Insiden Keamanan'
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return `Frekuensi: ${context.parsed.y} insiden`;
                            }
                        }
                    },
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Jumlah Insiden'
                        },
                        ticks: {
                            precision: 0
                        }
                    },
                    x: {
                        title: {
                            display: true,
                            text: 'Periode Bulanan'
                        }
                    }
                }
            }
        });

        // Status Distribution Chart
        const statusCtx = document.getElementById('statusChart').getContext('2d');
        const statusChart = new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode(array_column($statusData, 'label')) ?>,
                datasets: [{
                    data: <?= json_encode(array_column($statusData, 'count')) ?>,
                    backgroundColor: [
                        '#ffc107',
                        '#0dcaf0',
                        '#198754'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    },
                    title: {
                        display: true,
                        text: 'Distribusi Status Laporan'
                    }
                }
            }
        });

        // Time Pattern Chart
        const timeCtx = document.getElementById('timePatternChart').getContext('2d');
        const timePatternChart = new Chart(timeCtx, {
            type: 'line',
            data: {
                labels: <?= json_encode(array_column($hourPattern, 'jam')) ?>,
                datasets: [{
                    label: 'Frekuensi per Jam',
                    data: <?= json_encode(array_column($hourPattern, 'jumlah')) ?>,
                    borderColor: '#dc3545',
                    backgroundColor: 'rgba(220, 53, 69, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    title: {
                        display: true,
                        text: 'Pola Kejadian per Jam (24 Jam)'
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: { text: 'Jumlah Kejadian' }
                    },
                    x: {
                        title: { text: 'Jam dalam Sehari' }
                    }
                }
            }
        });

        // Heatmap Loader
        function loadHeatmap() {
            const heatmapData = <?= json_encode($heatmapData) ?>;
            
            if (heatmapData.length === 0) {
                document.getElementById('heatmapContainer').innerHTML = 
                    '<div class="text-center py-5 text-muted">Tidak ada data lokasi tersedia</div>';
                return;
            }
            
            // Inisialisasi peta
            const map = L.map('heatmapContainer').setView([<?= CAMPUS_LAT ?>, <?= CAMPUS_LNG ?>], 15);
            
            // Add tile layer
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© OpenStreetMap'
            }).addTo(map);
            
            // Prepare heatmap data
            const heatPoints = heatmapData.map(point => [
                parseFloat(point.latitude),
                parseFloat(point.longitude),
                point.count || 1
            ]);
            
            // Add heatmap layer
            L.heatLayer(heatPoints, {
                radius: 25,
                blur: 15,
                maxZoom: 17,
                gradient: {0.4: 'blue', 0.65: 'lime', 1: 'red'}
            }).addTo(map);
            
            // Add circle markers for hotspots
            heatmapData.forEach(point => {
                if (point.count >= 2) {
                    const circle = L.circleMarker([point.latitude, point.longitude], {
                        color: point.count >= 5 ? '#dc3545' : (point.count >= 3 ? '#ffc107' : '#198754'),
                        radius: Math.min(point.count * 2, 15),
                        weight: 2,
                        fillOpacity: 0.3
                    }).addTo(map);
                    
                    circle.bindPopup(`
                        <strong>${point.location_address || 'Lokasi'}</strong><br>
                        <span class="badge bg-${point.count >= 5 ? 'danger' : (point.count >= 3 ? 'warning' : 'success')}">
                            ${point.count} kejadian
                        </span>
                    `);
                }
            });
            
            // Add campus marker
            L.marker([<?= CAMPUS_LAT ?>, <?= CAMPUS_LNG ?>])
                .addTo(map)
                .bindPopup('<strong>Pusat Kampus</strong>')
                .openPopup();
        }

        // Export Functions
        function exportChartData() {
            const chartData = {
                frekuensi_insiden: {
                    labels: <?= json_encode($months) ?>,
                    data: <?= json_encode($counts) ?>,
                    metadata: {
                        rata_rata: <?= $avgIncidents ?>,
                        tertinggi: <?= $maxIncidents ?>,
                        terendah: <?= $minIncidents ?>,
                        total_periode: <?= array_sum($counts) ?>
                    }
                },
                status_distribusi: {
                    labels: <?= json_encode(array_column($statusData, 'label')) ?>,
                    data: <?= json_encode(array_column($statusData, 'count')) ?>
                },
                pola_waktu: {
                    jam: <?= json_encode(array_column($hourPattern, 'jam')) ?>,
                    frekuensi: <?= json_encode(array_column($hourPattern, 'jumlah')) ?>
                },
                exportDate: new Date().toISOString(),
                totalReports: <?= $stats['total'] ?>
            };
            
            const dataStr = JSON.stringify(chartData, null, 2);
            const dataUri = 'data:application/json;charset=utf-8,'+ encodeURIComponent(dataStr);
            
            const exportFileDefaultName = 'analitik_keamanan_' + new Date().toISOString().slice(0,10) + '.json';
            
            const linkElement = document.createElement('a');
            linkElement.setAttribute('href', dataUri);
            linkElement.setAttribute('download', exportFileDefaultName);
            linkElement.click();
        }

        function exportHotspotData() {
            const hotspotData = <?= json_encode($hotspots) ?>;
            const csvContent = "data:text/csv;charset=utf-8," 
                + "Lokasi,Kategori,Frekuensi,Tingkat Penyelesaian\n"
                + hotspotData.map(row => 
                    `"${row.location_address}","${row.kategori}",${row.jumlah},${row.tingkat_penyelesaian}`
                ).join("\n");
            
            const encodedUri = encodeURI(csvContent);
            const link = document.createElement("a");
            link.setAttribute("href", encodedUri);
            link.setAttribute("download", "area_rawan_" + new Date().toISOString().slice(0,10) + ".csv");
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }

        function downloadChart(chartId, filename) {
            let chart;
            if (chartId === 'monthlyChart') chart = monthlyChart;
            else if (chartId === 'statusChart') chart = statusChart;
            else if (chartId === 'timePatternChart') chart = timePatternChart;
            
            if (chart) {
                const link = document.createElement('a');
                link.download = filename;
                link.href = chart.toBase64Image();
                link.click();
            }
        }

        // Load heatmap when page is ready
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(loadHeatmap, 500); // Delay sedikit untuk memastikan kontainer siap
        });
    </script>
</body>
</html>