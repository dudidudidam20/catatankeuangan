<?php
/**
 * Footer Template
 * Aplikasi: Catatan Keuangan "Catatan Keuangan"
 */
?>
<?php if (is_logged_in()): ?>
        </main>
        <!-- Footer -->
        <footer class="py-3 px-4 text-center text-muted small border-top bg-white no-print">
            &copy; <?= date('Y'); ?> <strong><?= e(APP_NAME); ?></strong> &mdash; Aplikasi Manajemen Keuangan Pribadi. Dibuat dengan PHP Native & MySQL.
        </footer>
    </div><!-- /.main-content -->
</div><!-- /.app-wrapper -->
<?php endif; ?>

<!-- Bootstrap 5.3.3 JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>

<!-- Chart.js 4.4.3 CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>

<!-- Main JS -->
<script src="assets/js/main.js"></script>
</body>
</html>
