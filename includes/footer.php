<?php
/**
 * Shared page footer. Closes the document opened by includes/header.php.
 *
 * Pages can request extra scripts (loaded after Bootstrap's JS bundle)
 * by setting $pageScripts = ['assets/js/dashboard.js']; before including
 * this file.
 */
?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if (!empty($pageScripts)): ?>
<?php foreach ($pageScripts as $script): ?>
    <script src="<?= htmlspecialchars($script) ?>"></script>
<?php endforeach; ?>
<?php endif; ?>
</body>
</html>
