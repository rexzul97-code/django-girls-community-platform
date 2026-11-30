<?php
// community.php - discussion forum: list, search, filter by category, create a discussion
require_once 'config.php';
$me = require_login(); $uid = (int)$me['id'];
$cats = q_all('SELECT id, name, description FROM discussion_categories ORDER BY id');
$errors = []; $title = $body = ''; $catId = 0;
$showForm = isset($_GET['new']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $showForm = true;
    if (!csrf_check()) { $errors[] = 'Invalid form submission. Please try again.'; }
    else {
        $title = clean_line($_POST['title'] ?? '', 200); $body = trim($_POST['body'] ?? ''); $catId = int_param('category_id', 'POST');
        if (!q_one('SELECT id FROM discussion_categories WHERE id = ?', [$catId])) $errors[] = 'Please choose a category.';
        if (mb_strlen($title) < 5)    $errors[] = 'The title must be at least 5 characters.';
        if (mb_strlen($body) < 10)    $errors[] = 'Please write at least 10 characters.';
        if (mb_strlen($body) > 5000)  $errors[] = 'The post is too long (max 5000 characters).';
        if (!$errors) {
            q_run('INSERT INTO discussions (category_id, user_id, title, body) VALUES (?,?,?,?)', [$catId, $uid, $title, $body]);
            $newId = (int)db()->lastInsertId();
            log_activity('discussion_create', 'Started discussion: ' . $title);
            flash('Your discussion has been posted.');
            redirect('discussion.php?id=' . $newId);
        }
    }
}

$q = trim($_GET['q'] ?? ''); $cat = int_param('category');
$where = ["d.status = 'visible'"]; $params = [];
if ($q !== '') { $where[] = '(d.title LIKE ? OR d.body LIKE ?)'; $l = '%' . like_escape($q) . '%'; array_push($params, $l, $l); }
if ($cat)      { $where[] = 'd.category_id = ?'; $params[] = $cat; }
$w = implode(' AND ', $where);
$total = (int)q_val("SELECT COUNT(*) FROM discussions d WHERE $w", $params);
[$off, $pages, $page] = paginate($total, 10);
$rows = q_all("SELECT d.id, d.title, d.created_at, c.name AS category, u.id AS uid, u.full_name, p.photo,
                      (SELECT COUNT(*) FROM discussion_comments m WHERE m.discussion_id = d.id AND m.status='visible') AS replies,
                      (SELECT MAX(m.created_at) FROM discussion_comments m WHERE m.discussion_id = d.id AND m.status='visible') AS last_reply
               FROM discussions d JOIN discussion_categories c ON c.id = d.category_id JOIN users u ON u.id = d.user_id LEFT JOIN profiles p ON p.user_id = u.id
               WHERE $w ORDER BY GREATEST(d.created_at, COALESCE((SELECT MAX(m.created_at) FROM discussion_comments m WHERE m.discussion_id = d.id AND m.status='visible'), d.created_at)) DESC
               LIMIT 10 OFFSET " . (int)$off, $params);
$pageTitle = 'Community'; $layout = 'app'; $active = 'community';
require 'includes/header.php';
?>
<div class="page-head"><div><h1>Community forum</h1><p>Ask questions, share ideas and help each other.</p></div>
    <a class="btn btn-sm" href="?new=1#new-post"><?= icon('plus', 16) ?> New discussion</a></div>

<?php if ($showForm): ?>
<section class="panel" id="new-post"><h2>Start a discussion</h2>
<?php foreach ($errors as $err): ?><div class="alert alert-error" role="alert"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" action="community.php?new=1" novalidate><?= csrf_field() ?>
    <label for="category_id">Category</label>
    <select id="category_id" name="category_id" required><option value="">Choose a category</option>
        <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $catId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
    <label for="title">Title</label><input id="title" name="title" value="<?= e($title) ?>" maxlength="200" required>
    <label for="body">Your post</label><textarea id="body" name="body" maxlength="5000" data-max="5000" required><?= e($body) ?></textarea>
    <div class="actions"><button class="btn" type="submit">Post discussion</button><a class="btn btn-outline" href="community.php">Cancel</a></div>
</form></section>
<?php endif; ?>

<form class="filters" method="get">
    <div><label for="q">Search discussions</label><input id="q" name="q" value="<?= e($q) ?>" placeholder="Search titles and posts"></div>
    <div><label for="category">Category</label><select id="category" name="category"><option value="0">All categories</option>
        <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $cat === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <button class="btn" type="submit" data-keep="1">Search</button>
</form>
<?php if (!$rows): ?><div class="empty"><h3>No discussions found</h3><p>Be the first to start a conversation.</p><a class="btn" href="?new=1#new-post">New discussion</a></div><?php else: ?>
<section class="panel"><ul class="list">
<?php foreach ($rows as $d): ?>
    <li><div style="display:flex;gap:12px"><?= avatar($d['full_name'], $d['photo']) ?>
        <div><span class="t"><a href="discussion.php?id=<?= (int)$d['id'] ?>"><?= e($d['title']) ?></a></span>
        <div class="s"><?= badge($d['category'], 'blue') ?> by <a href="profile.php?id=<?= (int)$d['uid'] ?>"><?= e($d['full_name']) ?></a> &middot; <?= e(time_ago($d['created_at'])) ?>
            <?= $d['last_reply'] ? ' &middot; last reply ' . e(time_ago($d['last_reply'])) : '' ?></div></div></div>
        <?= badge($d['replies'] . ' ' . ($d['replies'] == 1 ? 'reply' : 'replies'), 'grey') ?></li>
<?php endforeach; ?></ul></section>
<?= pagination_html($pages, $page) ?>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
