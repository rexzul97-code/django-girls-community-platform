</main>
<?php if (($layout ?? 'public') !== 'public' && !empty($me)): ?></div><!-- /.shell --><?php endif; ?>
<footer class="site-footer">
    &copy; <?= e(STUDENT_FIRST) ?> <?= e(STUDENT_LAST) ?>,
    <?= e(STUDENT_PROGRAM) ?>, <?= e(STUDENT_SEMESTER) ?>,
    <?= e(STUDENT_ID) ?>, <?= e(COPYRIGHT_YEAR) ?>
</footer>
<script src="<?= e(url('assets/js/main.js')) ?>"></script>
</body>
</html>
