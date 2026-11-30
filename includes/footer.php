</main>
<?php if (($layout ?? 'public') !== 'public' && !empty($me)): ?></div><!-- /.shell --><?php endif; ?>
<footer class="site-footer">
    <div class="footer-inner">
        <p class="footer-title">Django Girls Community Platform</p>
        <p class="footer-sub">DCOMP207 Web Programming Final Project &middot; <?= e(STUDENT_PROGRAM) ?>, <?= e(STUDENT_SEMESTER) ?> &middot; Limkokwing University of Creative Technology, Sierra Leone</p>
        <p class="footer-leader"><strong>Group Leader:</strong> <?= e(STUDENT_FIRST) ?> <?= e(STUDENT_LAST) ?> (<?= e(STUDENT_ID) ?>)</p>
        <ul class="footer-members" aria-label="Group members">
            <li>Nusaibatu Kabba <span>905004364</span></li>
            <li>Princess Kpundeh <span>905003651</span></li>
            <li>Isatu Bah <span>905004741</span></li>
            <li>Abraham Bobson Turay <span>905004736</span></li>
        </ul>
        <p class="footer-copy">&copy; <?= e(COPYRIGHT_YEAR) ?> <?= e(STUDENT_FIRST) ?> <?= e(STUDENT_LAST) ?> and group members. All rights reserved.</p>
    </div>
</footer>
<script src="<?= e(url('assets/js/main.js')) ?>"></script>
</body>
</html>
