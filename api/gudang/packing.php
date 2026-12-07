<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200); exit();
}

error_reporting(0);
header("Content-Type: application/json; charset=UTF-8");
require '../../config/database.php';
require '../config/helpers_notif.php';
$data = json_decode(file_get_contents("php://input"));

if (isset($data->id_dokumen) && isset($data->id_karyawan)) {
    $id_dokumen = (int)$data->id_dokumen;
    $id_karyawan = (int)$data->id_karyawan;

    if ($id_dokumen <= 0 || $id_karyawan <= 0) {
        echo json_encode(["status" => "error", "message" => "ID dokumen atau karyawan tidak valid!"]);
        exit();
    }

    try {
        $koneksi->begin_transaction();

        // Update hanya jika status masih Menunggu untuk mencegah duplikasi log packing
        $stmt_update = $koneksi->prepare("UPDATE dokumen SET status_pengiriman = 'Siap Dikirim' WHERE id_dokumen = ? AND status_pengiriman = 'Menunggu'");
        $stmt_update->bind_param("i", $id_dokumen);
        $update_success = $stmt_update->execute();
        $affected = $stmt_update->affected_rows;
        $stmt_update->close();

        if (!$update_success || $affected === 0) {
            $koneksi->rollback();
            echo json_encode(["status" => "error", "message" => "Dokumen sudah dipacking atau tidak ditemukan!"]);
            exit();
        }

        $stmt_log = $koneksi->prepare("INSERT INTO sortir_log (id_dokumen, id_karyawan, keterangan_packing) VALUES (?, ?, 'Selesai dipacking dan siap diserahkan ke supir')");
        $stmt_log->bind_param("ii", $id_dokumen, $id_karyawan);
        $log_success = $stmt_log->execute();
        $stmt_log->close();

        if (!$log_success) {
            throw new Exception("Gagal menyimpan log sortir");
        }

        $koneksi->commit();

        // Cari id_supir dari dokumen ini
        $stmt_get_supir = $koneksi->prepare("SELECT id_supir, nomor_dokumen FROM dokumen WHERE id_dokumen = ?");
        if ($stmt_get_supir) {
            $stmt_get_supir->bind_param("i", $id_dokumen);
            $stmt_get_supir->execute();
            $res_supir = $stmt_get_supir->get_result();
            if ($row_supir = $res_supir->fetch_assoc()) {
                if (!empty($row_supir['id_supir'])) {
                    buat_notifikasi_user($koneksi, $row_supir['id_supir'], 'Barang Siap Dikirim', "Dokumen {$row_supir['nomor_dokumen']} sudah dipacking dan siap dikirim.");
                }
            }
            $stmt_get_supir->close();
        }

        echo json_encode(["status" => "success", "message" => "Barang berhasil dipacking dan Siap Dikirim!"]);
    } catch (Throwable $e) {
        $koneksi->rollback();
        echo json_encode(["status" => "error", "message" => "Gagal memproses data"]);
    }
} else {
    echo json_encode(["status" => "error", "message" => "Data tidak lengkap!"]);
}
?>
