<?php
error_reporting(0); // Mencegah output warning/notice yang merusak JSON
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

header("Content-Type: application/json; charset=UTF-8");
require '../../config/database.php';
require '../config/helpers_notif.php';

try {
    $data = json_decode(file_get_contents("php://input"));

    if (!$data) {
        throw new Exception("Format data tidak valid");
    }

    if (
        isset($data->jenis_dokumen) && isset($data->nomor_dokumen) && 
        isset($data->id_supir) && isset($data->id_barang) &&
        isset($data->id_admin) && isset($data->tujuan) && isset($data->jumlah)
    ) {
        $jenis_dokumen = trim($data->jenis_dokumen);
        $nomor_dokumen = trim($data->nomor_dokumen);
        $tujuan = trim($data->tujuan);
        $id_admin = (int)$data->id_admin;
        $id_supir = (int)$data->id_supir;
        $id_barang = (int)$data->id_barang;
        $jumlah = (int)$data->jumlah;

        $allowed_jenis = ['Resi Pengambilan', 'Resi Pengiriman', 'Surat Jalan'];
        if (!in_array($jenis_dokumen, $allowed_jenis, true)) {
            echo json_encode(["status" => "error", "message" => "Jenis dokumen tidak valid!"]);
            exit();
        }
        if ($nomor_dokumen === '' || $tujuan === '' || $id_admin <= 0 || $id_supir <= 0 || $id_barang <= 0 || $jumlah <= 0) {
            echo json_encode(["status" => "error", "message" => "Data form tidak valid atau jumlah harus lebih dari 0!"]);
            exit();
        }

        $koneksi->begin_transaction();

        // PREPARED STATEMENT UNTUK TABEL DOKUMEN
        $stmt_dok = $koneksi->prepare("INSERT INTO dokumen (nomor_dokumen, jenis_dokumen, id_admin, id_supir, tujuan_pengiriman) VALUES (?, ?, ?, ?, ?)");
        if (!$stmt_dok) {
            throw new Exception("Gagal menyiapkan statement dokumen: " . $koneksi->error);
        }
        $stmt_dok->bind_param("ssiis", $nomor_dokumen, $jenis_dokumen, $id_admin, $id_supir, $tujuan);
        
        if (!$stmt_dok->execute()) {
            $err = $stmt_dok->error;
            $stmt_dok->close();
            $koneksi->rollback();
            echo json_encode(["status" => "error", "message" => "Gagal membuat dokumen: " . $err]);
            exit();
        }
        $id_dokumen_baru = $koneksi->insert_id;
        $stmt_dok->close();
        
        // PREPARED STATEMENT UNTUK TABEL DETAIL DOKUMEN
        $stmt_detail = $koneksi->prepare("INSERT INTO detail_dokumen (id_dokumen, id_barang, jumlah_packing) VALUES (?, ?, ?)");
        if (!$stmt_detail) {
            throw new Exception("Gagal menyiapkan statement detail: " . $koneksi->error);
        }
        $stmt_detail->bind_param("iii", $id_dokumen_baru, $id_barang, $jumlah);
        if (!$stmt_detail->execute()) {
            $err = $stmt_detail->error;
            $stmt_detail->close();
            $koneksi->rollback();
            echo json_encode(["status" => "error", "message" => "Gagal menyimpan detail dokumen: " . $err]);
            exit();
        }
        $stmt_detail->close();

        $koneksi->commit();

        // Notifikasi ke Gudang (khusus Resi Pengiriman / Surat Jalan) dan Supir
        if ($jenis_dokumen !== 'Resi Pengambilan') {
            buat_notifikasi_role($koneksi, 'karyawan_gudang', 'Tugas Packing Baru', "Dokumen $nomor_dokumen siap untuk dipacking.");
        }
        buat_notifikasi_user($koneksi, $id_supir, 'Tugas Pengiriman Baru', "Anda ditugaskan untuk mengirimkan dokumen $nomor_dokumen.");

        echo json_encode(["status" => "success", "message" => "Dokumen berhasil dibuat!"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Data form tidak lengkap!"]);
    }
} catch (mysqli_sql_exception $e) {
    if (isset($koneksi)) {
        @$koneksi->rollback();
    }
    if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
        echo json_encode(["status" => "error", "message" => "Nomor Resi / Surat Jalan ini sudah pernah digunakan!"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Terjadi kesalahan database: " . $e->getMessage()]);
    }
} catch (Throwable $e) {
    if (isset($koneksi)) {
        @$koneksi->rollback();
    }
    echo json_encode(["status" => "error", "message" => "Terjadi kesalahan sistem: " . $e->getMessage()]);
}
?>
