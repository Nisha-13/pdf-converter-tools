<?php
include 'layout/connection.php';

// Show all PHP errors (for development)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$success = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['submit'])) {

    $title = trim($_POST['name']);
    $description = trim($_POST['description']);
    $blog_details = trim($_POST['blog_details']);

    // Auto slug generate
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $title)));

    // Image upload
    if (isset($_FILES['fimage']) && $_FILES['fimage']['error'] === 0) {

        $target_dir = "admin/image/upload/";
        // $target_dir = "image/upload/";
        if (!is_dir($target_dir)) { mkdir($target_dir, 0777, true); }

        $image_name = time() . "_" . basename($_FILES['fimage']['name']);
        $target_file = $target_dir . $image_name;

        // Validate image extension
        $allowed = ['jpg','jpeg','png','webp'];
        $ext = strtolower(pathinfo($image_name, PATHINFO_EXTENSION));
        if(!in_array($ext, $allowed)){
            $error = "Invalid image type. Only JPG, PNG, WEBP allowed.";
        } elseif (move_uploaded_file($_FILES["fimage"]["tmp_name"], $target_file)) {

            // Insert into DB
            $stmt = $conn->prepare(
                "INSERT INTO blogs (title, description, blog_details, fimage, slug) 
                 VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->bind_param("sssss", $title, $description, $blog_details, $image_name, $slug);

            if ($stmt->execute()) {
                $success = "Blog added successfully!";
            } else {
                $error = "Database error: " . $stmt->error;
            }

            $stmt->close();

        } else {
            $error = "Image upload failed.";
        }
    } else {
        $error = "Please select an image.";
    }

    $conn->close();
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Add Blog</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- CKEditor -->
     <script src="https://cdn.ckeditor.com/ckeditor5/39.0.1/classic/ckeditor.js"></script>

</head>
<body class="bg-light">

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-xl-12">

            <div class="card shadow-sm">
                <div class="card-header">
                    <h4 class="card-title mb-0">Blog Information</h4>
                </div>
                <div class="card-body">
                    <form method="POST" enctype="multipart/form-data" id="blogForm">

                        <!-- Blog Title -->
                        <div class="mb-3">
                            <label class="form-label">Blog Name</label>
                            <input type="text" class="form-control" name="name" placeholder="Enter blog title" required>
                        </div>

                        <!-- Short Description -->
                        <div class="mb-3">
                            <label class="form-label">Short Description</label>
                            <textarea class="form-control" name="description" rows="4" placeholder="Enter short description" required></textarea>
                        </div>

                        <!-- Blog Details -->
                        <div class="mb-3">
                            <label class="form-label">Blog Details</label>
                            <textarea
                                class="form-control"
                                id="editor"
                                name="blog_details"
                                rows="8"
                                placeholder="Enter blog details">
                            </textarea>
                        </div>

                        <!-- Feature Image -->
                        <div class="mb-3">
                            <label class="form-label">Feature Image</label>
                            <input type="file" class="form-control" name="fimage" accept="image/*" required>
                            <div class="form-text">Upload blog feature image (jpg, png, webp)</div>
                        </div>

                        <!-- Submit -->
                        <div class="text-end">
                            <button type="submit" name="submit" class="btn btn-primary">Add Blog</button>
                        </div>

                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- Success/Error Modal -->
<div class="modal fade" id="feedbackModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content shadow-lg">
      <div class="modal-header" id="feedbackHeader">
        <h5 class="modal-title" id="feedbackTitle"></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="feedbackBody"></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<script>
let editorInstance;

ClassicEditor
    .create(document.querySelector('#editor'))
    .then(editor => {
        editorInstance = editor;
    })
    .catch(error => {
        console.error(error);
    });

document.getElementById('blogForm').addEventListener('submit', function(e) {
    if (editorInstance.getData().trim() === '') {
        e.preventDefault();
        alert('Please enter blog details');
    }
});
</script>



<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<?php if(!empty($success) || !empty($error)): ?>
<script>
  const feedbackModal = new bootstrap.Modal(document.getElementById('feedbackModal'));
  const header = document.getElementById('feedbackHeader');
  const title = document.getElementById('feedbackTitle');
  const body = document.getElementById('feedbackBody');

  <?php if(!empty($success)): ?>
    header.classList.add('bg-success','text-white');
    title.innerText = "Success!";
    body.innerText = "<?php echo $success; ?>";
  <?php elseif(!empty($error)): ?>
    header.classList.add('bg-danger','text-white');
    title.innerText = "Error!";
    body.innerText = "<?php echo $error; ?>";
  <?php endif; ?>

  feedbackModal.show();
</script>
<?php endif; ?>

</body>
</html>
