<?php
error_reporting(0);
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

header("Content-Type: application/json; charset=UTF-8");
require '../../config/database.php';

// Cek apakah kolom id_dokumen ada pada tabel pemeriksaan
$has_id_dokumen = false;
$col_check = mysqli_query($koneksi, "SHOW COLUMNS FROM pemeriksaan LIKE 'id_dokumen'");
if ($col_check && mysqli_num_rows($col_check) > 0) {
    $has_id_dokumen = true;
} else {
    try {
        if (mysqli_query($koneksi, "ALTER TABLE pemeriksaan ADD COLUMN id_dokumen INT(11) DEFAULT NULL AFTER id_pemeriksaan")) {
            $has_id_dokumen = true;
        }
    } catch (Throwable $e) {
        $has_id_dokumen = false;
    }
}

$filter_not_exists = $has_id_dokumen
    ? "NOT EXISTS (SELECT 1 FROM pemeriksaan p WHERE p.id_dokumen = d.id_dokumen AND p.id_barang = dd.id_barang)"
    : "NOT EXISTS (SELECT 1 FROM pemeriksaan p WHERE p.id_barang = dd.id_barang AND DATE(p.tanggal_pemeriksaan) >= DATE(d.tanggal_buat))";

$query = "
    SELECT d.id_dokumen, d.nomor_dokumen, d.tanggal_buat, d.status_pengiriman,
           u.nama_lengkap AS supir,
           dd.id_barang, b.nama_barang, dd.jumlah_packing as jumlah_diharapkan
    FROM dokumen d
    LEFT JOIN users u ON d.id_supir = u.id_user
    JOIN detail_dokumen dd ON d.id_dokumen = dd.id_dokumen
    JOIN barang b ON dd.id_barang = b.id_barang
    WHERE d.jenis_dokumen = 'Resi Pengambilan' 
    AND $filter_not_exists
    ORDER BY d.tanggal_buat DESC
";

$result = mysqli_query($koneksi, $query);

if ($result) {
    $data = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $data[] = $row;
    }
    echo json_encode(["status" => "success", "data" => $data]);
} else {
    echo json_encode(["status" => "error", "message" => mysqli_error($koneksi)]);
}
?>
