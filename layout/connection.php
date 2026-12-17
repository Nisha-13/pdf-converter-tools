<?php
$servername = "127.0.0.1";
$username = "root";
$password = "";
$db = "pdf-tools";
$port = 3307;

$conn = null;
mysqli_report(MYSQLI_REPORT_OFF);
try {
    $tmp = @new mysqli($servername, $username, $password, $db, $port);
    if ($tmp && !$tmp->connect_errno) {
        $conn = $tmp;
        $conn->set_charset("utf8mb4");
        $conn->query("CREATE TABLE IF NOT EXISTS users (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, password VARCHAR(255) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
        $conn->query("CREATE TABLE IF NOT EXISTS conversions (id INT AUTO_INCREMENT PRIMARY KEY, user_email VARCHAR(190), file_name VARCHAR(255) NOT NULL, tool VARCHAR(100) NOT NULL, download_url VARCHAR(255), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
        $conn->query("CREATE TABLE IF NOT EXISTS contact_messages (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, email VARCHAR(190) NOT NULL, message TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    }
} catch (Throwable $e) {
    $conn = null;
}
?>
