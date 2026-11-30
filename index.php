<?php
// index.php - public homepage (Assignment 1 hero kept; extended with live previews from the database)
$pageTitle = 'Home';
require 'includes/header.php';

$events    = q_all("SELECT id, title, event_date, start_time, venue, category, image FROM events
                    WHERE status = 'published' AND event_date >= CURDATE() ORDER BY event_date, start_time LIMIT 3");
$resources = q_all("SELECT r.id, r.title, r.type, c.name AS category FROM resources r
                    LEFT JOIN resource_categories c ON c.id = r.category_id
                    WHERE r.is_published = 1 ORDER BY r.created_at DESC LIMIT 3");
$nMembers  = (int)q_val("SELECT COUNT(*) FROM users WHERE status = 'active'");
$nEvents   = (int)q_val("SELECT COUNT(*) FROM events WHERE status = 'published'");
$nRes      = (int)q_val("SELECT COUNT(*) FROM resources WHERE is_published = 1");
$nDisc     = (int)q_val("SELECT COUNT(*) FROM discussions WHERE status = 'visible'");
?>
<section class="hero">
    <h1>Welcome to <?= e(ORG_NAME) ?></h1>
    <p>A community where women learn to code, share what they build and support each other.
       Create a free account to join workshops, use learning resources, take part in discussions and find a mentor.</p>
    <?php if (is_logged_in()): ?>
        <a class="btn btn-light" href="dashboard.php">Go to Dashboard</a>
    <?php else: ?>
        <a class="btn btn-light" href="signup.php">Create an Account</a>
        <a class="btn btn-outline" href="login.php">Login</a>
    <?php endif; ?>
</section>

<!-- EDITABLE CONTENT: replace the text below with your chapter's own wording if needed -->
<section class="section two-col">
    <div class="feature"><h2>Our mission</h2>
        <p>Django Girls is a non-profit organisation and community that helps women discover programming through free, beginner-friendly workshops and learning materials.</p></div>
    <div class="feature"><h2>Our vision</h2>
        <p>A tech community where anyone, whatever their background, can learn to build for the web and find support to keep growing.</p></div>
</section>

<section class="section">
    <h2>Why join?</h2>
    <div class="grid-3">
        <div class="feature"><div class="ico"><?= icon('calendar', 22) ?></div><h3>Events &amp; workshops</h3><p>Register for upcoming workshops and training sessions and track your participation.</p></div>
        <div class="feature"><div class="ico"><?= icon('book', 22) ?></div><h3>Learning resources</h3><p>A library of tutorials, guides and documents you can read or download at any time.</p></div>
        <div class="feature"><div class="ico"><?= icon('message', 22) ?></div><h3>Community forum</h3><p>Ask questions, share projects and collaborate with other members.</p></div>
        <div class="feature"><div class="ico"><?= icon('award', 22) ?></div><h3>Mentorship</h3><p>Connect with experienced members who can guide you through your learning journey.</p></div>
    </div>
</section>

<section class="grid">
    <div class="stat"><div class="ico"><?= icon('users') ?></div><div><strong><?= $nMembers ?></strong><span class="lbl">Active members</span></div></div>
    <div class="stat"><div class="ico"><?= icon('calendar') ?></div><div><strong><?= $nEvents ?></strong><span class="lbl">Events published</span></div></div>
    <div class="stat"><div class="ico"><?= icon('book') ?></div><div><strong><?= $nRes ?></strong><span class="lbl">Learning resources</span></div></div>
    <div class="stat"><div class="ico"><?= icon('message') ?></div><div><strong><?= $nDisc ?></strong><span class="lbl">Discussions</span></div></div>
</section>

<section class="section">
    <div class="section-head"><h2>Upcoming events</h2><a href="<?= is_logged_in() ? 'events.php' : 'login.php' ?>">See all events</a></div>
    <?php if (!$events): ?>
        <div class="empty"><h3>No upcoming events yet</h3><p>New workshops will appear here as soon as they are published.</p></div>
    <?php else: ?>
    <div class="grid-3">
        <?php foreach ($events as $ev): ?>
        <article class="item-card">
            <div class="thumb" <?= $ev['image'] ? 'style="background-image:url(\'' . e(url('uploads/' . $ev['image'])) . '\')"' : '' ?>><?= $ev['image'] ? '' : e($ev['category']) ?></div>
            <div class="body">
                <span class="date-chip"><?= e(fmt_date($ev['event_date'])) ?></span>
                <h3><?= e($ev['title']) ?></h3>
                <p class="meta"><?= e(fmt_time($ev['start_time'])) ?> &middot; <?= e($ev['venue']) ?></p>
                <div class="push"><a class="btn btn-sm btn-outline" href="<?= is_logged_in() ? 'event-details.php?id=' . (int)$ev['id'] : 'login.php' ?>"><?= is_logged_in() ? 'View details' : 'Login to register' ?></a></div>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>

<section class="section">
    <div class="section-head"><h2>Latest learning resources</h2><a href="<?= is_logged_in() ? 'resources.php' : 'login.php' ?>">Browse the library</a></div>
    <?php if (!$resources): ?>
        <div class="empty"><h3>The library is being prepared</h3><p>Resources will be listed here once they are published.</p></div>
    <?php else: ?>
    <div class="grid-3">
        <?php foreach ($resources as $r): ?>
        <article class="feature"><?= badge(RESOURCE_TYPES[$r['type']] ?? $r['type'], 'green') ?>
            <h3 style="margin-top:8px"><?= e($r['title']) ?></h3><p class="muted"><?= e($r['category'] ?? 'General') ?></p></article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>

<?php if (!is_logged_in()): ?>
<section class="cta-band">
    <h2>Ready to start learning?</h2>
    <p>Registration is free and takes less than a minute.</p>
    <a class="btn" href="signup.php">Create an Account</a> <a class="btn btn-outline" href="login.php">Login</a>
</section>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
