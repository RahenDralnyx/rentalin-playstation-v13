<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$configPath = __DIR__ . '/config.php';
if (!file_exists($configPath)) $configPath = __DIR__ . '/config.example.php';
$config = require $configPath;
date_default_timezone_set($config['timezone'] ?? 'Asia/Makassar');
try {
    $pdo = new PDO(
        "mysql:host={$config['host']};dbname={$config['database']};charset={$config['charset']}",
        $config['username'], $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $pdo->exec("SET time_zone = '" . date('P') . "'");
} catch (PDOException $e) {
    http_response_code(500);
    if (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'api.php') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Koneksi database gagal. Periksa service MariaDB dan pengaturan config.php.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    die('Koneksi database gagal. Periksa service MariaDB dan pengaturan config.php.');
}
