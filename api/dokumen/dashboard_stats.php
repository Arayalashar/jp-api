<?php
error_reporting(0);
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

require '../../config/database.php';

function safe_count($koneksi, $sql) {
    $q = mysqli_query($koneksi, $sql);
    if (!$q) return 0;
    $row = mysqli_fetch_assoc($q);
    return (int)($row['c'] ?? $row['total'] ?? 0);
}

$role = $_GET['role'] ?? '';
$id_user = (int)($_GET['id_user'] ?? 0);

$stats = [];

if ($role === 'admin') {
    $total = safe_count($koneksi, "SELECT COUNT(*) as total FROM dokumen");
    $selesai = safe_count($koneksi, "SELECT COUNT(*) as c FROM dokumen WHERE status_pengiriman = 'Sampai Tujuan'");
    $pending = safe_count($koneksi, "SELECT COUNT(*) as c FROM dokumen WHERE status_pengiriman = 'Menunggu'");
    $gagal = safe_count($koneksi, "SELECT COUNT(*) as c FROM dokumen WHERE status_pengiriman = 'Gagal Kirim'");
    $jalan = safe_count($koneksi, "SELECT COUNT(*) as c FROM dokumen WHERE status_pengiriman = 'Dalam Perjalanan'");

    $chart_data = [0,0,0,0,0,0,0];
    $qChart = mysqli_query($koneksi, "
        SELECT WEEKDAY(tanggal_buat) as day_idx, COUNT(*) as c 
        FROM dokumen 
        WHERE YEARWEEK(tanggal_buat, 1) = YEARWEEK(CURDATE(), 1)
        GROUP BY day_idx
    ");
    if ($qChart) {
        while ($r = mysqli_fetch_assoc($qChart)) {
            $idx = (int)$r['day_idx'];
            if ($idx >= 0 && $idx < 7) {
                $chart_data[$idx] = (int)$r['c'];
            }
        }
    }

    $stats = [
        'total' => $total,
        'selesai' => $selesai,
        'pending' => $pending,
        'gagal' => $gagal,
        'dalam_perjalanan' => $jalan,
        'chart_data' => $chart_data
    ];

} elseif ($role === 'karyawan_gudang') {
    $pending = safe_count($koneksi, "
        SELECT COUNT(*) as c FROM dokumen 
        WHERE status_pengiriman = 'Menunggu' 
        AND (jenis_dokumen LIKE 'Resi Pengi%' OR jenis_dokumen = 'Surat Jalan')
    ");

    $hari_ini = safe_count($koneksi, "
        SELECT COUNT(*) as c FROM sortir_log 
        WHERE DATE(waktu_selesai) = CURDATE()
    ");

    $total = safe_count($koneksi, "SELECT COUNT(*) as c FROM sortir_log");

    $riwayat = [];
    $qLog = mysqli_query($koneksi, "
        SELECT sl.*, d.nomor_dokumen, d.tujuan_pengiriman
        FROM sortir_log sl
        JOIN dokumen d ON sl.id_dokumen = d.id_dokumen
        ORDER BY sl.waktu_selesai DESC LIMIT 3
    ");
    if ($qLog) {
        while($r = mysqli_fetch_assoc($qLog)){
            $riwayat[] = [
                'id' => $r['nomor_dokumen'],
                'title' => 'Packing ' . $r['nomor_dokumen'],
                'subtitle' => 'Selesai: ' . $r['waktu_selesai'],
                'status' => 'Selesai'
            ];
        }
    }

    $chart_data = [0,0,0,0,0,0,0];
    $qChart = mysqli_query($koneksi, "
        SELECT WEEKDAY(waktu_selesai) as day_idx, COUNT(*) as c 
        FROM sortir_log 
        WHERE YEARWEEK(waktu_selesai, 1) = YEARWEEK(CURDATE(), 1)
        GROUP BY day_idx
    ");
    if($qChart) {
        while($r = mysqli_fetch_assoc($qChart)){
            $idx = (int)$r['day_idx'];
            if ($idx >= 0 && $idx < 7) {
                $chart_data[$idx] = (int)$r['c'];
            }
        }
    }

    $stats = [
        'pending' => $pending,
        'selesai_hari_ini' => $hari_ini,
        'total_packing' => $total,
        'riwayat_terbaru' => $riwayat,
        'chart_data' => $chart_data
    ];

} elseif ($role === 'supir') {
    $stmt = $koneksi->prepare("
        SELECT COUNT(*) as c FROM dokumen 
        WHERE id_supir = ? AND status_pengiriman IN ('Siap Dikirim', 'Dalam Perjalanan')
    ");
    $stmt->bind_param("i", $id_user);
    $stmt->execute();
    $aktif = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
    $stmt->close();

    $stmt = $koneksi->prepare("
        SELECT COUNT(*) as c FROM dokumen 
        WHERE id_supir = ? AND status_pengiriman = 'Sampai Tujuan'
    ");
    $stmt->bind_param("i", $id_user);
    $stmt->execute();
    $selesai = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
    $stmt->close();

    $stmt = $koneksi->prepare("SELECT COUNT(*) as c FROM dokumen WHERE id_supir = ?");
    $stmt->bind_param("i", $id_user);
    $stmt->execute();
    $total = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
    $stmt->close();

    $riwayat = [];
    $stmtLog = $koneksi->prepare("
        SELECT nomor_dokumen, tanggal_buat, tujuan_pengiriman, status_pengiriman 
        FROM dokumen 
        WHERE id_supir = ? AND status_pengiriman IN ('Sampai Tujuan', 'Gagal Kirim')
        ORDER BY tanggal_buat DESC LIMIT 3
    ");
    $stmtLog->bind_param("i", $id_user);
    $stmtLog->execute();
    $resLog = $stmtLog->get_result();
    while($r = $resLog->fetch_assoc()){
        $riwayat[] = [
            'id' => $r['nomor_dokumen'],
            'title' => 'Pengiriman ' . $r['nomor_dokumen'],
            'subtitle' => 'Tujuan: ' . $r['tujuan_pengiriman'],
            'status' => $r['status_pengiriman']
        ];
    }
    $stmtLog->close();

    $chart_data = [0,0,0,0,0,0,0];
    $stmtChart = $koneksi->prepare("
        SELECT WEEKDAY(tanggal_buat) as day_idx, COUNT(*) as c 
        FROM dokumen 
        WHERE id_supir = ? AND status_pengiriman = 'Sampai Tujuan'
        AND YEARWEEK(tanggal_buat, 1) = YEARWEEK(CURDATE(), 1)
        GROUP BY day_idx
    ");
    $stmtChart->bind_param("i", $id_user);
    $stmtChart->execute();
    $resChart = $stmtChart->get_result();
    while($r = $resChart->fetch_assoc()){
        $idx = (int)$r['day_idx'];
        if ($idx >= 0 && $idx < 7) {
            $chart_data[$idx] = (int)$r['c'];
        }
    }
    $stmtChart->close();

    $stats = [
        'aktif' => $aktif,
        'selesai' => $selesai,
        'total' => $total,
        'riwayat_terbaru' => $riwayat,
        'chart_data' => $chart_data
    ];

} elseif ($role === 'supervisor') {
    $has_id_dokumen = false;
    $col_check = mysqli_query($koneksi, "SHOW COLUMNS FROM pemeriksaan LIKE 'id_dokumen'");
    if ($col_check && mysqli_num_rows($col_check) > 0) {
        $has_id_dokumen = true;
    }

    if ($has_id_dokumen) {
        $pending = safe_count($koneksi, "
            SELECT COUNT(*) as c FROM dokumen d
            JOIN detail_dokumen dd ON d.id_dokumen = dd.id_dokumen
            WHERE d.jenis_dokumen = 'Resi Pengambilan'
            AND NOT EXISTS (
                SELECT 1 FROM pemeriksaan p
                WHERE p.id_dokumen = d.id_dokumen AND p.id_barang = dd.id_barang
            )
        ");
    } else {
        $pending = safe_count($koneksi, "
            SELECT COUNT(*) as c FROM dokumen d
            JOIN detail_dokumen dd ON d.id_dokumen = dd.id_dokumen
            WHERE d.jenis_dokumen = 'Resi Pengambilan'
            AND NOT EXISTS (
                SELECT 1 FROM pemeriksaan p
                WHERE p.id_barang = dd.id_barang AND DATE(p.tanggal_pemeriksaan) >= DATE(d.tanggal_buat)
            )
        ");
    }

    $total = safe_count($koneksi, "SELECT COUNT(*) as c FROM pemeriksaan");

    $hari_ini = safe_count($koneksi, "
        SELECT COUNT(*) as c FROM pemeriksaan 
        WHERE DATE(tanggal_pemeriksaan) = CURDATE()
    ");

    $riwayat = [];
    $qLog = mysqli_query($koneksi, "
        SELECT p.*, b.nama_barang, b.kode_barang 
        FROM pemeriksaan p
        JOIN barang b ON p.id_barang = b.id_barang
        ORDER BY p.tanggal_pemeriksaan DESC LIMIT 3
    ");
    if ($qLog) {
        while($r = mysqli_fetch_assoc($qLog)){
            $riwayat[] = [
                'id' => $r['kode_barang'],
                'title' => 'QC: ' . $r['nama_barang'],
                'subtitle' => 'Diperiksa: ' . $r['tanggal_pemeriksaan'],
                'status' => $r['status_pemeriksaan']
            ];
        }
    }

    $chart_data = [0,0,0,0,0,0,0];
    $qChart = mysqli_query($koneksi, "
        SELECT WEEKDAY(tanggal_pemeriksaan) as day_idx, COUNT(*) as c 
        FROM pemeriksaan 
        WHERE YEARWEEK(tanggal_pemeriksaan, 1) = YEARWEEK(CURDATE(), 1)
        GROUP BY day_idx
    ");
    if($qChart) {
        while($r = mysqli_fetch_assoc($qChart)){
            $idx = (int)$r['day_idx'];
            if ($idx >= 0 && $idx < 7) {
                $chart_data[$idx] = (int)$r['c'];
            }
        }
    }

    $stats = [
        'pending' => $pending,
        'total_periksa' => $total,
        'hari_ini' => $hari_ini,
        'riwayat_terbaru' => $riwayat,
        'chart_data' => $chart_data
    ];
}

echo json_encode([
    "status" => "success",
    "data" => empty($stats) ? new stdClass() : $stats
]);

mysqli_close($koneksi);
?>
