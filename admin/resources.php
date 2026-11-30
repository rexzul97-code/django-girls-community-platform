<?php
// admin/resources.php - add / edit / delete / publish learning resources, upload files, manage categories.
require_once __DIR__ . '/../config.php';
$me = admin_page('Manage Resources', 'admin-resources');
$myId = (int)$me['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) { flash('Invalid form submission. Please try again.', 'error'); redirect('admin/resources.php'); }
    $action = $_POST['action'] ?? ''; $rid = int_param('resource_id', 'POST');

    if ($action === 'save') {
        $title = clean_line($_POST['title'] ?? '', 150); $desc = trim($_POST['description'] ?? ''); $content = trim($_POST['content'] ?? '');
        $type = $_POST['type'] ?? ''; $catId = int_param('category_id', 'POST') ?: null; $url = trim($_POST['external_url'] ?? '');
        $pub = !empty($_POST['is_published']) ? 1 : 0;
        $old = $rid ? q_one('SELECT * FROM resources WHERE id = ?', [$rid]) : null;
        $errs = [];
        if (mb_strlen($title) < 3)                      $errs[] = 'Title is required (at least 3 characters).';
        if (mb_strlen($desc) < 5)                       $errs[] = 'A short description is required.';
        if (!array_key_exists($type, RESOURCE_TYPES))   $errs[] = 'Choose a resource type.';
        if ($catId && !q_one('SELECT id FROM resource_categories WHERE id = ?', [$catId])) $errs[] = 'Choose a valid category.';
        if ($url !== '' && (!preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL) || strlen($url) > 500)) $errs[] = 'The link must be a valid http:// or https:// address.';
        if ($rid && !$old)                              $errs[] = 'Resource not found.';
        if (mb_strlen($content) > 50000)                $errs[] = 'The text content is too long.';

        $file = null; $thumb = null;
        if (!$errs) { [$file, $e1] = save_upload($_FILES['file'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'resources', DOC_TYPES, MAX_RESOURCE_BYTES, ['docx', 'pptx', 'xlsx']); if ($e1) $errs[] = 'File: ' . $e1; }
        if (!$errs) { [$thumb, $e2] = save_upload($_FILES['thumbnail'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'thumbs', IMAGE_TYPES, MAX_IMAGE_BYTES); if ($e2) $errs[] = 'Thumbnail: ' . $e2; }
        $hasFile = $file || ($old && $old['file_path'] && empty($_POST['remove_file']));
        if (!$errs && !$hasFile && $url === '' && $content === '') $errs[] = 'Provide a file, a link, or text content.';
        if ($errs) { foreach ([$file, $thumb] as $f) if ($f) delete_upload($f); $_SESSION['res_form'] = ['errors' => $errs, 'data' => compact('title', 'desc', 'content', 'type', 'url') + ['category_id' => $catId, 'is_published' => $pub], 'id' => $rid]; redirect('admin/resources.php?' . ($rid ? 'edit=' . $rid : 'action=new')); }

        $origName = $file ? mb_substr(basename((string)($_FILES['file']['name'] ?? '')), 0, 255) : ($old['original_name'] ?? null);
        if ($rid) {
            $path = $file ?: $old['file_path']; $oname = $origName;
            if ($file && $old['file_path']) delete_upload($old['file_path']);
            if (!$file && !empty($_POST['remove_file']) && $old['file_path']) { delete_upload($old['file_path']); $path = null; $oname = null; }
            $tpath = $thumb ?: $old['thumbnail']; if ($thumb && $old['thumbnail']) delete_upload($old['thumbnail']);
            q_run('UPDATE resources SET title=?, description=?, content=?, category_id=?, type=?, file_path=?, original_name=?, external_url=?, thumbnail=?, is_published=? WHERE id=?',
                  [$title, $desc, $content !== '' ? $content : null, $catId, $type, $path, $oname, $url !== '' ? $url : null, $tpath, $pub, $rid]);
            log_activity('admin_resource_update', 'Updated resource: ' . $title); flash('Resource updated.');
        } else {
            q_run('INSERT INTO resources (title, description, content, category_id, type, file_path, original_name, external_url, thumbnail, is_published, uploaded_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                  [$title, $desc, $content !== '' ? $content : null, $catId, $type, $file, $origName, $url !== '' ? $url : null, $thumb, $pub, $myId]);
            log_activity('admin_resource_create', 'Added resource: ' . $title); flash('Resource added.');
        }
        unset($_SESSION['res_form']); redirect('admin/resources.php');
    }
    if ($action === 'toggle') {
        $n = q_run('UPDATE resources SET is_published = 1 - is_published WHERE id = ?', [$rid]);
        if ($n) { log_activity('admin_resource_toggle', 'Toggled publication of resource #' . $rid); flash('Publication status changed.'); }
        redirect('admin/resources.php');
    }
    if ($action === 'delete') {
        $r = q_one('SELECT title, file_path, thumbnail FROM resources WHERE id = ?', [$rid]);
        if ($r) { q_run('DELETE FROM resources WHERE id = ?', [$rid]); delete_upload($r['file_path']); delete_upload($r['thumbnail']); log_activity('admin_resource_delete', 'Deleted resource: ' . $r['title']); flash('Resource deleted.'); }
        redirect('admin/resources.php');
    }
    if ($action === 'cat_add' || $action === 'cat_rename') {
        $name = clean_line($_POST['name'] ?? '', 80);
        if (mb_strlen($name) < 2) flash('Category name must be at least 2 characters.', 'error');
        elseif (q_one('SELECT id FROM resource_categories WHERE name = ? AND id <> ?', [$name, int_param('category_id', 'POST')])) flash('That category already exists.', 'error');
        elseif ($action === 'cat_add') { q_run('INSERT INTO resource_categories (name) VALUES (?)', [$name]); flash('Category added.'); }
        else { q_run('UPDATE resource_categories SET name = ? WHERE id = ?', [$name, int_param('category_id', 'POST')]); flash('Category renamed.'); }
        redirect('admin/resources.php#categories');
    }
    if ($action === 'cat_delete') {   // resources keep existing: their category becomes NULL (ON DELETE SET NULL)
        q_run('DELETE FROM resource_categories WHERE id = ?', [int_param('category_id', 'POST')]); flash('Category deleted. Its resources are now uncategorised.'); redirect('admin/resources.php#categories');
    }
    redirect('admin/resources.php');
}

$cats = q_all('SELECT c.*, (SELECT COUNT(*) FROM resources r WHERE r.category_id = c.id) AS n FROM resource_categories c ORDER BY c.name');
$form = $_SESSION['res_form'] ?? null; unset($_SESSION['res_form']);
if (($_GET['action'] ?? '') === 'new' || isset($_GET['edit'])) {
    $editId = int_param('edit'); $r = $editId ? q_one('SELECT * FROM resources WHERE id = ?', [$editId]) : null;
    if ($editId && !$r) { flash('Resource not found.', 'error'); redirect('admin/resources.php'); }
    $v = $r ?: ['title' => '', 'description' => '', 'content' => '', 'type' => 'article', 'category_id' => null, 'external_url' => '', 'is_published' => 1, 'file_path' => null, 'thumbnail' => null];
    if ($form) { $v['title'] = $form['data']['title']; $v['description'] = $form['data']['desc']; $v['content'] = $form['data']['content']; $v['type'] = $form['data']['type']; $v['external_url'] = $form['data']['url']; $v['category_id'] = $form['data']['category_id']; $v['is_published'] = $form['data']['is_published']; }
    require __DIR__ . '/../includes/header.php'; ?>
<p><a href="resources.php">&larr; All resources</a></p>
<div class="page-head"><div><h1><?= $r ? 'Edit resource' : 'Add resource' ?></h1></div></div>
<section class="panel">
<?php foreach (($form['errors'] ?? []) as $er): ?><div class="alert alert-error" role="alert"><?= e($er) ?></div><?php endforeach; ?>
<form method="post" enctype="multipart/form-data" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="resource_id" value="<?= (int)($r['id'] ?? 0) ?>">
  <label for="title">Title</label><input id="title" name="title" value="<?= e($v['title']) ?>" maxlength="150" required>
  <label for="description">Description</label><textarea id="description" name="description" required><?= e($v['description']) ?></textarea>
  <div class="two-col">
    <div><label for="type">Resource type</label><select id="type" name="type"><?php foreach (RESOURCE_TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $v['type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div><label for="category_id">Category</label><select id="category_id" name="category_id"><option value="0">Uncategorised</option><?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$v['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  </div>
  <label for="content">Text content <span class="opt">(for articles and tutorials, optional)</span></label><textarea id="content" name="content" style="min-height:160px"><?= e($v['content']) ?></textarea>
  <label for="file">File upload <span class="opt">(PDF, DOCX, PPTX, XLSX, TXT, JPG, PNG, MP4; max 10 MB)</span></label><input type="file" id="file" name="file">
  <?php if (!empty($r['file_path'])): ?><label class="check"><input type="checkbox" name="remove_file" value="1"> Remove current file (<?= e($r['original_name'] ?? 'file') ?>)</label><?php endif; ?>
  <label for="external_url">External link <span class="opt">(video or website, optional)</span></label><input type="url" id="external_url" name="external_url" value="<?= e($v['external_url']) ?>" placeholder="https://" maxlength="500">
  <label for="thumbnail">Thumbnail <span class="opt">(optional image)</span></label><input type="file" id="thumbnail" name="thumbnail" accept="image/jpeg,image/png,image/webp,image/gif">
  <label class="check"><input type="checkbox" name="is_published" value="1" <?= $v['is_published'] ? 'checked' : '' ?>> Published (visible to members)</label>
  <div class="actions"><button class="btn" type="submit">Save resource</button><a class="btn btn-outline" href="resources.php">Cancel</a></div>
</form></section>
<?php require __DIR__ . '/../includes/footer.php'; exit; }

$items = q_all('SELECT r.*, c.name AS category FROM resources r LEFT JOIN resource_categories c ON c.id = r.category_id ORDER BY r.created_at DESC');
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Learning resources</h1><p><?= count($items) ?> resource(s)</p></div><a class="btn btn-sm" href="?action=new"><?= icon('plus', 16) ?> Add resource</a></div>
<?php if (!$items): ?><div class="empty"><h3>No resources yet</h3><a class="btn" href="?action=new">Add the first resource</a></div><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Resource</th><th>Type</th><th>Category</th><th>Status</th><th>Views / downloads</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($items as $r): ?><tr><td><strong><?= e($r['title']) ?></strong><div class="hint"><?= e(fmt_date($r['created_at'], 'd M Y')) ?></div></td><td><?= e(RESOURCE_TYPES[$r['type']]) ?></td><td><?= e($r['category'] ?? '-') ?></td>
  <td><?= badge($r['is_published'] ? 'Published' : 'Unpublished', $r['is_published'] ? 'green' : 'grey') ?></td><td><?= (int)$r['views'] ?> / <?= (int)$r['downloads'] ?></td>
  <td><div class="actions"><a class="btn btn-sm btn-outline" href="../resource.php?id=<?= (int)$r['id'] ?>">View</a><a class="btn btn-sm btn-outline" href="?edit=<?= (int)$r['id'] ?>">Edit</a>
    <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="resource_id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm" type="submit" data-keep="1"><?= $r['is_published'] ? 'Unpublish' : 'Publish' ?></button></form>
    <form method="post" class="inline-form" data-confirm="Delete this resource and its files?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="resource_id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-danger" type="submit" data-keep="1">Delete</button></form></div></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>

<section class="panel" id="categories" style="margin-top:24px"><h2>Categories</h2>
  <ul class="list"><?php foreach ($cats as $c): ?><li><form method="post" class="actions"><?= csrf_field() ?><input type="hidden" name="category_id" value="<?= (int)$c['id'] ?>">
    <label for="cn<?= (int)$c['id'] ?>" class="hint" style="margin:0">Name</label><input id="cn<?= (int)$c['id'] ?>" name="name" value="<?= e($c['name']) ?>" style="width:240px" maxlength="80">
    <button class="btn btn-sm" name="action" value="cat_rename" type="submit" data-keep="1">Rename</button><span class="hint"><?= (int)$c['n'] ?> resource(s)</span></form>
    <form method="post" data-confirm="Delete this category? Its resources become uncategorised."><?= csrf_field() ?><input type="hidden" name="action" value="cat_delete"><input type="hidden" name="category_id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-danger" type="submit" data-keep="1">Delete</button></form></li><?php endforeach; ?></ul>
  <form method="post" class="actions"><?= csrf_field() ?><input type="hidden" name="action" value="cat_add"><label for="newcat" class="hint" style="margin:0">New category</label><input id="newcat" name="name" maxlength="80" style="width:240px" required><button class="btn btn-sm" type="submit">Add category</button></form>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
