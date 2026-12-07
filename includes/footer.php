<?php
/**
 * HadirQu — Layout Footer
 */
if (!defined('HADIRQU')) {
    exit('Akses langsung tidak diizinkan');
}
?>
</main>

<footer class="app-footer">
    <div class="container footer-inner">
        <span>&copy; <?= date('Y') ?> <strong><?= e(APP_NAME) ?></strong> — <?= e(APP_DESC) ?></span>
        <span class="footer-version">v<?= e(APP_VERSION) ?></span>
    </div>
</footer>

<script src="<?= BASE_URL ?>assets/vendor/chart.umd.js"></script>
<script src="<?= BASE_URL ?>assets/js/app.js"></script>
<?php if (!empty($pageScripts)) echo $pageScripts; ?>
</body>
</html>
