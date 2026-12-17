<?php
require_once __DIR__ . '/tools-data.php';
?>
<?php foreach ($pdf_tools as $tool): ?>
      <div class="tool-card p-6 flex flex-col">
        <div class="flex items-center mb-4">
          <div class="tool-icon-wrap mr-4">
            <i class="fas <?= htmlspecialchars($tool[1]) ?> text-brand-600 dark:text-brand-400 text-xl"></i>
          </div>
          <h3 class="text-xl font-semibold text-gray-800 dark:text-white"><?= htmlspecialchars($tool[2]) ?></h3>
        </div>
        <p class="text-gray-600 dark:text-gray-300 mb-4"><?= htmlspecialchars($tool[3]) ?></p>
        <a href="<?= htmlspecialchars($tool[0]) ?>" class="btn-primary block w-full text-center mt-auto">Use Tool</a>
      </div>
<?php endforeach; ?>
