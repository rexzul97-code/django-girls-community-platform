<?php
// resources.php - learning library: search + filter by category and type (published items only)
require_once 'config.php';
$me = require_login();
$q = trim($_GET['q'] ?? ''); $cat = int_param('category'); $type = array_key_exists($_GET['type'] ?? '', RESOURCE_TYPES) ? $_GET['type'] : '';
$where = ['r.is_published = 1']; $params = [];
if ($q !== '')  { $where[] = '(r.title LIKE ? OR r.description LIKE ?)'; $l = '%' . like_escape($q) . '%'; array_push($params, $l, $l); }
if ($cat)       { $where[] = 'r.category_id = ?'; $params[] = $cat; }
if ($type !== ''){ $where[] = 'r.type = ?'; $params[] = $type; }
$w = implode(' AND ', $where);
$total = (int)q_val("SELECT COUNT(*) FROM resources r WHERE $w", $params);
[$off, $pages, $page] = paginate($total, 9);
$items = q_all("SELECT r.*, c.name AS category, u.full_name AS author FROM resources r
                LEFT JOIN resource_categories c ON c.id = r.category_id LEFT JOIN users u ON u.id = r.uploaded_by
                WHERE $w ORDER BY r.created_at DESC LIMIT 9 OFFSET " . (int)$off, $params);
$cats = q_all('SELECT id, name FROM resource_categories ORDER BY name');
$pageTitle = 'Learning Resources'; $layout = 'app'; $active = 'resources';
require 'includes/header.php';
?>
<div class="page-head"><div><h1>Learning resources</h1><p>Tutorials, guides and materials for every member.</p></div></div>
<form class="filters" method="get">
    <div><label for="q">Search</label><input id="q" name="q" value="<?= e($q) ?>" placeholder="Search resources"></div>
    <div><label for="category">Category</label><select id="category" name="category"><option value="0">All categories</option>
        <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $cat === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div><label for="type">Type</label><select id="type" name="type"><option value="">All types</option>
        <?php foreach (RESOURCE_TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <button class="btn" type="submit" data-keep="1">Filter</button>
</form>
<?php if (!$items): ?><div class="empty"><h3>No resources found</h3><p>Try a different search, or check back later for new materials.</p></div><?php else: ?>
<div class="grid-3">
<?php foreach ($items as $r): ?>
    <article class="item-card">
        <div class="thumb" <?= $r['thumbnail'] ? 'style="background-image:url(\'' . e(url('uploads/' . $r['thumbnail'])) . '\')"' : '' ?>><?= $r['thumbnail'] ? '' : e(RESOURCE_TYPES[$r['type']]) ?></div>
        <div class="body">
            <div><?= badge(RESOURCE_TYPES[$r['type']], 'green') ?> <?= badge($r['category'] ?? 'General', 'grey') ?></div>
            <h3><a href="resource.php?id=<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a></h3>
            <p class="meta"><?= e(excerpt($r['description'], 110)) ?></p>
            <p class="meta">Added <?= e(fmt_date($r['created_at'], 'd M Y')) ?><?= $r['author'] ? ' by ' . e($r['author']) : '' ?></p>
            <div class="push"><a class="btn btn-sm" href="resource.php?id=<?= (int)$r['id'] ?>">Open</a></div>
        </div>
    </article>
<?php endforeach; ?></div>
<?= pagination_html($pages, $page) ?>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
