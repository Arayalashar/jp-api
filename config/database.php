<?php
// File: config/database.php

// SURAT IZIN CORS (Wajib ada sebelum output/koneksi agar error juga mengembalikan CORS header)
if (!headers_sent()) {
    header("Access-Control-Allow-Origin: *");
    header("Access-Control-Allow-Headers: Content-Type, Authorization");
    header("Content-Type: application/json; charset=UTF-8");
}

// Deteksi otomatis environment: Localhost (XAMPP) vs Production (InfinityFree)
$http_host = $_SERVER['HTTP_HOST'] ?? '';
$host_only = strtolower(explode(':', $http_host)[0]);
$is_local = in_array($host_only, ['localhost', '127.0.0.1', '10.0.2.2', '::1'], true) || PHP_SAPI === 'cli';

if ($is_local) {
    // PENGATURAN LOCALHOST (XAMPP)
    $host = "localhost";
    $user = "root";
    $pass = "";
    $db   = "db_jp";
} else {
    // PENGATURAN INFINITYFREE
    $host = "sql312.infinityfree.com";
    $user = "if0_42895789";
    $pass = "jakhi1112";
    $db   = "if0_42895789_db_jp";
}

// Melakukan koneksi dengan penanganan exception (PHP 8.1+)
try {
    $koneksi = mysqli_connect($host, $user, $pass, $db);
} catch (Throwable $e) {
    $koneksi = false;
    $connect_err = $e->getMessage();
}

// Cek koneksi
if (!$koneksi) {
    http_response_code(500);
    die(json_encode([
        "status" => "error", 
        "message" => "Gagal terhubung ke database: " . ($connect_err ?? mysqli_connect_error())
    ]));
}

mysqli_set_charset($koneksi, "utf8mb4");
?>
