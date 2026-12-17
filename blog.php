    <?php include 'layout/header.php'; ?>
    
    
    <!-- Hero Section -->
<section class="page-hero py-24 md:py-28">
  <div class="container mx-auto px-4 text-center">
    <h1 class="text-4xl md:text-4xl font-bold mb-4">PDF Tools Blog</h1>
    <p class="text-xl max-w-3xl mx-auto">
      Discover tips, tutorials, and industry insights about PDF conversions, editing, and document management.
    </p>
  </div>
</section>


    <!-- Main Content -->
<main class="container mx-auto px-4 py-12">
  <div class="flex flex-col gap-8">
    <div class="w-full">
      <div class="mb-8">
        <h2 class="text-2xl font-bold text-brand-700 mb-6">Latest Blogs</h2>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-8">
<?php
include_once 'layout/connection.php';
require_once __DIR__ . '/layout/blog-image.php';

$result = null;
if ($conn) {
    $query = "SELECT * FROM blogs ORDER BY id DESC";
    $result = @mysqli_query($conn, $query);
}

if (!$result) {
    echo '<div style="grid-column:1 / -1;background:#fff;border:1px solid var(--border-soft);border-radius:12px;padding:32px;text-align:center;color:var(--text-muted);">No blog posts available right now. Start MySQL (XAMPP) to load posts from the <code>blogs</code> table.</div>';
}

while ($result && ($row = mysqli_fetch_assoc($result))) {
    $shortDesc = substr($row['description'], 0, 120) . '...';
    $formattedDate = date("F j, Y", strtotime($row['created_at']));
    $fimage = $row['fimage'];
    $imagePath = blog_image_url($fimage, (int) $row['id'], 640, 400);
    $slug = $row['slug'];
    $title = htmlspecialchars($row['title']);
    ?>
    
    <article class="blog-card">
        
        <a href="blog_details.php?slug=<?php echo $slug; ?>">
          <img src="<?php echo htmlspecialchars($imagePath); ?>" alt="<?php echo $title; ?>" class="w-full h-48 object-cover" loading="lazy">
        </a>

        <div class="p-6">
            <div class="flex items-center text-sm text-gray-500 mb-2">
                <span><?php echo $formattedDate; ?></span>
            </div>
            <a href="blog_details.php?slug=<?php echo $slug; ?>" class="text-xl font-bold text-brand-700 mb-3 block">
                <?php echo $title; ?>
            </a>
            <p class="text-gray-600 mb-4"><?php echo htmlspecialchars($shortDesc); ?></p>
            <div class="flex justify-end items-center">
            <!-- <a href="blog/<?php echo $slug; ?>" class="text-brand-700 font-medium hover:underline" >Read More</a> -->
            <a href="blog_details.php?slug=<?php echo $slug; ?>" class="text-brand-700 font-medium hover:underline" >Read More</a>
            </div>
        </div>
    </article>

<?php
}
?>
          <!-- You can add more articles here -->
        </div>
      </div>
    </div>
  </div>
</main>

    <!-- Footer -->
<?php include 'layout/footer.php'; ?>