<?php 
include 'layout/header.php'; 
include 'layout/connection.php';
require_once __DIR__ . '/layout/blog-image.php';

// Fetch blog by slug
if (isset($_GET['slug'])) {
    $slug = mysqli_real_escape_string($conn, $_GET['slug']);
    $query = "SELECT * FROM blogs WHERE slug = '$slug' LIMIT 1";
    $result = mysqli_query($conn, $query);

    if (mysqli_num_rows($result) == 1) {
        $blog = mysqli_fetch_assoc($result);

        $title = htmlspecialchars($blog['title']);
        $description = nl2br(htmlspecialchars($blog['description']));
        $blogDetails = $blog['blog_details']; // ✅ No nl2br or htmlspecialchars
        $imagePath = blog_image_url($blog['fimage'], (int) $blog['id'], 960, 480);
        $date = date("F j, Y", strtotime($blog['created_at']));
    } else {
        echo "<main class='container mx-auto px-4 py-12'><p class='text-red-600'>Blog not found.</p></main>";
        include 'layout/footer.php';
        exit;
    }
} else {
    echo "<main class='container mx-auto px-4 py-12'><p class='text-red-600'>Invalid blog link.</p></main>";
    include 'layout/footer.php';
    exit;
}
?>

<!-- Optional CSS for list styling -->
<style>
  .blog-details-content ul {
    list-style-type: disc;
    padding-left: 1.5rem;
    margin-bottom: 1rem;
  }

  .blog-details-content ol {
    list-style-type: decimal;
    padding-left: 1.5rem;
    margin-bottom: 1rem;
  }

  .blog-details-content li {
    margin-bottom: 0.5rem;
  }
  .blog-details-content a {
  color: #1a73e8; /* You can use any color you prefer */
  text-decoration: underline;
  cursor: pointer;
}

.blog-details-content a:hover {
  color: #0d47a1; /* Darker shade on hover */
}

</style>

<!-- Blog Detail Layout -->
<main class="container mx-auto px-4 py-12">
  <article class="content-card w-full">
    <h1 class="text-4xl font-bold text-[#2c3e50] mb-4"><?php echo $title; ?></h1>
    <p class="text-sm text-gray-500 mb-4"><?php echo $date; ?> | By Admin</p>

    <img src="<?php echo htmlspecialchars($imagePath); ?>" alt="<?php echo $title; ?>" 
     class="w-full h-[400px] object-cover rounded-lg mb-6 border border-gray-200 shadow" loading="lazy">

    <p class="text-lg text-gray-600 mb-6 italic"><?php echo $description; ?></p>

    <div class="blog-details-content text-gray-800 leading-relaxed text-[17px] space-y-5">
      <?php echo $blogDetails; ?>
    </div>

    <div class="mt-10">
      <a href="blog.php" class="inline-block bg-brand-600 text-white px-6 py-3 rounded-md hover:bg-brand-700 transition">
        ← Back to Blog
      </a>
    </div>
  </article>
</main>

<?php include 'layout/footer.php'; ?>
