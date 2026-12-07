<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200); exit();
}

header("Content-Type: application/json; charset=UTF-8");
require '../../config/database.php';
$data = json_decode(file_get_contents("php://input"));

if (isset($data->nama_barang) && isset($data->kategori)) {
    $nama = trim($data->nama_barang);
    $kategori = trim($data->kategori);

    if ($nama === '' || $kategori === '') {
        echo json_encode(["status" => "error", "message" => "Nama barang dan kategori tidak boleh kosong"]);
        exit();
    }

    // Auto generate kode barang yang unik (hindari tabrakan jika ada gap nomor)
    $alpha = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $kategori), 0, 3));
    if ($alpha === '') {
        $alpha = 'BRG';
    }
    $prefix = "NVG-" . $alpha . "-";
    $like_pattern = $prefix . "%";

    $stmt_max = $koneksi->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(kode_barang, '-', -1) AS UNSIGNED)), 0) AS max_num FROM barang WHERE kode_barang LIKE ?");
    $stmt_max->bind_param("s", $like_pattern);
    $stmt_max->execute();
    $res_max = $stmt_max->get_result();
    $row_max = $res_max ? $res_max->fetch_assoc() : null;
    $next_num = ((int)($row_max['max_num'] ?? 0)) + 1;
    $stmt_max->close();

    // Pastikan kode belum terpakai
    $kode_barang = $prefix . str_pad((string)$next_num, 3, "0", STR_PAD_LEFT);
    $stmt_chk = $koneksi->prepare("SELECT id_barang FROM barang WHERE kode_barang = ? LIMIT 1");
    while (true) {
        $stmt_chk->bind_param("s", $kode_barang);
        $stmt_chk->execute();
        $res_chk = $stmt_chk->get_result();
        if (!$res_chk || $res_chk->num_rows === 0) {
            break;
        }
        $next_num++;
        $kode_barang = $prefix . str_pad((string)$next_num, 3, "0", STR_PAD_LEFT);
    }
    $stmt_chk->close();

    // Insert new barang
    $stmt = $koneksi->prepare("INSERT INTO barang (kode_barang, nama_barang, jenis_kategori, stok_awal, stok_siap_kirim) VALUES (?, ?, ?, 0, 0)");
    $stmt->bind_param("sss", $kode_barang, $nama, $kategori);
    
    if ($stmt->execute()) {
        $new_id = $stmt->insert_id;
        echo json_encode([
            "status" => "success", 
            "message" => "Barang berhasil ditambahkan",
            "data" => [
                "id_barang" => $new_id,
                "kode_barang" => $kode_barang,
                "nama_barang" => $nama
            ]
        ]);
    } else {
        echo json_encode(["status" => "error", "message" => "Gagal menambahkan barang: " . $stmt->error]);
    }
    $stmt->close();
} else {
    echo json_encode(["status" => "error", "message" => "Data tidak lengkap"]);
}
?>
