<?php
error_reporting(0);
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200); exit();
}

header("Content-Type: application/json; charset=UTF-8");
require '../../config/database.php';
require '../config/helpers_notif.php';

$data = json_decode(file_get_contents("php://input"));

if (isset($data->id_barang) && isset($data->id_spv) && isset($data->id_dokumen)) {
    $id_barang = (int)$data->id_barang;
    $id_spv = (int)$data->id_spv;
    $id_dokumen = (int)$data->id_dokumen;
    $jml_datang = isset($data->jumlah_diharapkan) ? (int)$data->jumlah_diharapkan : 0;
    $jml_bagus = isset($data->jumlah_bagus) ? (int)$data->jumlah_bagus : 0;
    $jml_rusak = isset($data->jumlah_rusak) ? (int)$data->jumlah_rusak : 0;
    $status = trim($data->status_pemeriksaan ?? 'Lengkap');
    $catatan = trim($data->catatan ?? '');

    $allowed_statuses = ['Lengkap', 'Kurang', 'Rusak', 'Perlu Penanganan'];
    if (!in_array($status, $allowed_statuses, true)) {
        echo json_encode(["status" => "error", "message" => "Status pemeriksaan tidak valid"]);
        exit();
    }

    if ($id_barang <= 0 || $id_spv <= 0 || $id_dokumen <= 0) {
        echo json_encode(["status" => "error", "message" => "ID dokumen, barang, atau supervisor tidak valid"]);
        exit();
    }

    if ($jml_bagus < 0 || $jml_rusak < 0 || $jml_datang <= 0) {
        echo json_encode(["status" => "error", "message" => "Jumlah pemeriksaan tidak valid"]);
        exit();
    }

    if (($jml_bagus + $jml_rusak) > $jml_datang) {
        echo json_encode(["status" => "error", "message" => "Total barang bagus dan rusak tidak boleh melebihi jumlah di resi ($jml_datang)"]);
        exit();
    }

    // Pastikan kolom id_dokumen tersedia di tabel pemeriksaan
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

    try {
        if ($has_id_dokumen) {
            $stmt_dup = $koneksi->prepare("SELECT id_pemeriksaan FROM pemeriksaan WHERE id_dokumen = ? AND id_barang = ? LIMIT 1");
            $stmt_dup->bind_param("ii", $id_dokumen, $id_barang);
            $stmt_dup->execute();
            $res_dup = $stmt_dup->get_result();
            if ($res_dup && $res_dup->num_rows > 0) {
                $stmt_dup->close();
                echo json_encode(["status" => "error", "message" => "Dokumen dan barang ini sudah pernah diperiksa"]);
                exit();
            }
            $stmt_dup->close();
        }

        $koneksi->begin_transaction();

        if ($has_id_dokumen) {
            $stmt = $koneksi->prepare("INSERT INTO pemeriksaan (id_dokumen, id_barang, id_supervisor, jumlah_datang, jumlah_bagus, jumlah_rusak, status_pemeriksaan, catatan) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("iiiiiiss", $id_dokumen, $id_barang, $id_spv, $jml_datang, $jml_bagus, $jml_rusak, $status, $catatan);
        } else {
            $stmt = $koneksi->prepare("INSERT INTO pemeriksaan (id_barang, id_supervisor, jumlah_datang, jumlah_bagus, jumlah_rusak, status_pemeriksaan, catatan) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("iiiiiss", $id_barang, $id_spv, $jml_datang, $jml_bagus, $jml_rusak, $status, $catatan);
        }

        if (!$stmt->execute()) {
            throw new Exception($stmt->error);
        }
        $stmt->close();

        $stmt_update = $koneksi->prepare("UPDATE barang SET stok_siap_kirim = stok_siap_kirim + ? WHERE id_barang = ?");
        $stmt_update->bind_param("ii", $jml_bagus, $id_barang);
        if (!$stmt_update->execute()) {
            throw new Exception($stmt_update->error);
        }
        $stmt_update->close();

        $koneksi->commit();

        // Ambil nama barang untuk notifikasi
        $nama_barang = "ID $id_barang";
        $stmt_brg = $koneksi->prepare("SELECT nama_barang FROM barang WHERE id_barang = ? LIMIT 1");
        if ($stmt_brg) {
            $stmt_brg->bind_param("i", $id_barang);
            $stmt_brg->execute();
            $res_brg = $stmt_brg->get_result();
            if ($row_brg = $res_brg->fetch_assoc()) {
                $nama_barang = $row_brg['nama_barang'];
            }
            $stmt_brg->close();
        }

        // Notifikasi ke admin bahwa pemeriksaan telah selesai
        buat_notifikasi_role($koneksi, 'admin', 'Hasil Pemeriksaan QC', "Barang $nama_barang telah selesai diperiksa oleh Supervisor QC dengan status: $status.");

        echo json_encode(["status" => "success", "message" => "Pemeriksaan berhasil!"]);
    } catch (Throwable $e) {
        $koneksi->rollback();
        echo json_encode(["status" => "error", "message" => "Gagal menyimpan: " . $e->getMessage()]);
    }
} else {
    echo json_encode(["status" => "error", "message" => "Data form tidak lengkap"]);
}
?>
