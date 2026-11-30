<?php
// resource.php - resource details; articles/tutorials are read here, files go through download.php, links open externally.
require_once 'config.php';
$me = require_login();
$id = int_param('id');
$r = q_one('SELECT r.*, c.name AS category, u.full_name AS author FROM resources r
            LEFT JOIN resource_categories c ON c.id = r.category_id LEFT JOIN users u ON u.id = r.uploaded_by
            WHERE r.id = ? AND (r.is_published = 1 OR ? = 1)', [$id, is_admin() ? 1 : 0]);
if (!$r) {
    http_response_code(404); $pageTitle = 'Not found'; $layout = 'app'; $active = 'resources';
    require 'includes/header.php'; echo '<div class="empty"><h2>Resource not found</h2><a class="btn" href="resources.php">Back to resources</a></div>'; require 'includes/footer.php'; exit;
}
q_run('UPDATE resources SET views = views + 1 WHERE id = ?', [$id]);
$safeUrl = ($r['external_url'] && preg_match('#^https?://#i', $r['external_url'])) ? $r['external_url'] : null;
$isImage = $r['file_path'] && preg_match('/\.(jpg|png)$/', $r['file_path']);
$pageTitle = $r['title']; $layout = 'app'; $active = 'resources';
require 'includes/header.php';
?>
<p><a href="resources.php">&larr; All resources</a></p>
<div class="page-head"><div><h1><?= e($r['title']) ?></h1>
    <p><?= badge(RESOURCE_TYPES[$r['type']], 'green') ?> <?= badge($r['category'] ?? 'General', 'grey') ?> <?= $r['is_published'] ? '' : badge('Unpublished (admin preview)', 'amber') ?></p></div></div>
<div class="dash-grid">
<section class="panel">
    <p class="post-body"><?= text_block($r['description']) ?></p>
    <?php if ($isImage): ?><img src="download.php?id=<?= (int)$r['id'] ?>&amp;inline=1" alt="<?= e($r['title']) ?>" style="border-radius:10px"><?php endif; ?>
    <?php if ($r['content']): ?><hr style="border:0;border-top:1px solid var(--line);margin:18px 0"><div class="post-body"><?= text_block($r['content']) ?></div><?php endif; ?>
    <div class="actions">
        <?php if ($r['file_path']): ?><a class="btn" href="download.php?id=<?= (int)$r['id'] ?>">Download file</a><?php endif; ?>
        <?php if ($safeUrl): ?><a class="btn btn-outline" href="<?= e($safeUrl) ?>" target="_blank" rel="noopener noreferrer">Open external link</a><?php endif; ?>
    </div>
</section>
<section class="panel"><h3>Details</h3><dl class="kv">
    <dt>Category</dt><dd><?= e($r['category'] ?? 'General') ?></dd><dt>Type</dt><dd><?= e(RESOURCE_TYPES[$r['type']]) ?></dd>
    <dt>Added</dt><dd><?= e(fmt_date($r['created_at'], 'd M Y')) ?></dd><dt>By</dt><dd><?= e($r['author'] ?? ORG_NAME) ?></dd>
    <dt>Views</dt><dd><?= (int)$r['views'] + 1 ?></dd><dt>Downloads</dt><dd><?= (int)$r['downloads'] ?></dd></dl></section>
</div>
<?php require 'includes/footer.php'; ?>
