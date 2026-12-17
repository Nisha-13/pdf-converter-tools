<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
var_dump($_POST);

session_start();
require 'layout/connection.php';

if (!isset($_SESSION['user_id'])) {
  header("Location: index.php");
  exit();
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $user_id = $_SESSION['user_id'];
  $rating = intval($_POST['rating']);
  $review_text = trim($_POST['review_text']);

  $stmt = $conn->prepare("INSERT INTO reviews (user_id, rating, `comment`, created_at) VALUES (?, ?, ?, NOW())");
  $stmt->bind_param("iis", $user_id, $rating, $review_text);

  $redirectBack = $_SERVER['HTTP_REFERER'] ?? 'index.php';

  if ($stmt->execute()) {
    header("Location: $redirectBack");
    exit();
  } else {
    header("Location: $redirectBack");
    exit();
  }
}
?>
