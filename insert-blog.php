<?php
include 'layout/connection.php';

// Show all PHP errors (for development/testing)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['submit'])) {

    $title = trim($_POST['name']);
    $description = trim($_POST['description']);
    $blog_details = trim($_POST['blog_details']);

    // Auto slug generate
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $title)));

    // Image upload
    if (isset($_FILES['fimage']) && $_FILES['fimage']['error'] === 0) {

        $target_dir = "admin/image/upload/";
        if (!is_dir($target_dir)) {
            mkdir($target_dir, 0777, true);
        }

        $image_name = time() . "_" . basename($_FILES['fimage']['name']);
        $target_file = $target_dir . $image_name;

        if (move_uploaded_file($_FILES["fimage"]["tmp_name"], $target_file)) {

            // Prepared statement
            $stmt = $conn->prepare(
                "INSERT INTO blogs (title, description, blog_details, fimage, slug)
                 VALUES (?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "sssss",
                $title,
                $description,
                $blog_details,
                $image_name,
                $slug
            );

            if ($stmt->execute()) {
                echo "<script>
                        alert('Blog added successfully!');
                        window.location='blog.php';
                      </script>";
                exit;
            } else {
                echo "Database Error: " . $stmt->error;
            }

            $stmt->close();
        } else {
            echo "Image upload failed.";
        }
    } else {
        echo "Please select an image.";
    }

    $conn->close();
}
?>