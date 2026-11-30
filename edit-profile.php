<?php
// edit-profile.php - members edit ONLY their own record (the id always comes from the session, never from the form).
// Note: role, status and is_mentor are NOT editable here, so a member cannot promote themselves.
require_once 'config.php';
$me = require_login();
$uid = (int)$me['id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) { $errors[] = 'Invalid form submission. Please try again.'; }
    else {
        $name  = clean_line($_POST['full_name'] ?? '', 100);
        $phone = trim($_POST['phone'] ?? '');
        $loc   = clean_line($_POST['location'] ?? '', 100);
        $bio   = trim($_POST['bio'] ?? '');
        $int   = clean_line($_POST['interests'] ?? '', 255);
        $skl   = clean_line($_POST['skills'] ?? '', 255);
        $action = $_POST['photo_action'] ?? 'keep';           // keep | remove (a new file replaces)

        if ($name === '')                 $errors[] = 'Full name is required.';
        if (!valid_phone($phone))         $errors[] = 'Phone number is not valid.';
        if (mb_strlen($bio) > 1000)       $errors[] = 'Biography must be at most 1000 characters.';

        $newPhoto = null; $photoErr = null;
        if (!$errors && isset($_FILES['photo'])) { [$newPhoto, $photoErr] = save_upload($_FILES['photo'], 'profiles', IMAGE_TYPES, MAX_IMAGE_BYTES); }
        if ($photoErr) { $errors[] = $photoErr; }

        if (!$errors) {
            $old = $me['photo'];
            $photo = $old;
            if ($newPhoto)            { $photo = $newPhoto; }
            elseif ($action === 'remove') { $photo = null; }
            db()->beginTransaction();
            q_run('UPDATE users SET full_name=?, phone=? WHERE id=?', [$name, $phone !== '' ? $phone : null, $uid]);
            q_run('INSERT INTO profiles (user_id, photo, bio, interests, skills, location) VALUES (?,?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE photo=VALUES(photo), bio=VALUES(bio), interests=VALUES(interests), skills=VALUES(skills), location=VALUES(location)',
                  [$uid, $photo, $bio !== '' ? $bio : null, $int !== '' ? $int : null, $skl !== '' ? $skl : null, $loc !== '' ? $loc : null]);
            db()->commit();
            if ($old && $old !== $photo) { delete_upload($old); }   // remove the replaced file from disk
            $_SESSION['user_name'] = $name;
            log_activity('profile_update', 'Updated profile');
            flash('Profile updated successfully.');
            redirect('profile.php');
        } elseif ($newPhoto) { delete_upload($newPhoto); }
        $me = array_merge($me, ['full_name' => $name, 'phone' => $phone, 'location' => $loc, 'bio' => $bio, 'interests' => $int, 'skills' => $skl]);
    }
}
$pageTitle = 'Edit Profile'; $layout = 'app'; $active = 'profile';
require 'includes/header.php';
?>
<div class="page-head"><div><h1>Edit profile</h1><p>Your email address cannot be changed here.</p></div></div>
<div class="panel">
<?php foreach ($errors as $err): ?><div class="alert alert-error" role="alert"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>
    <div class="profile-head">
        <?= avatar($me['full_name'], $me['photo'], 'xl') ?>
        <div style="flex:1;min-width:220px">
            <label for="photo">Profile photo <span class="opt">(JPG, PNG, WebP or GIF, max 2 MB)</span></label>
            <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp,image/gif">
            <?php if ($me['photo']): ?>
            <label class="check"><input type="radio" name="photo_action" value="keep" checked> Keep current photo</label>
            <label class="check"><input type="radio" name="photo_action" value="remove"> Remove photo (use my initials)</label>
            <?php endif; ?>
        </div>
    </div>
    <div class="two-col">
        <div><label for="full_name">Full name</label><input id="full_name" name="full_name" value="<?= e($me['full_name']) ?>" maxlength="100" required></div>
        <div><label for="phone">Phone <span class="opt">(optional)</span></label><input id="phone" name="phone" value="<?= e($me['phone']) ?>" maxlength="20"></div>
        <div><label for="location">Location <span class="opt">(optional)</span></label><input id="location" name="location" value="<?= e($me['location']) ?>" maxlength="100"></div>
        <div><label for="email">Email</label><input id="email" value="<?= e($me['email']) ?>" disabled></div>
    </div>
    <label for="bio">About me</label>
    <textarea id="bio" name="bio" maxlength="1000" data-max="1000"><?= e($me['bio']) ?></textarea>
    <label for="interests">Interests <span class="opt">(comma separated, e.g. Python, web design)</span></label>
    <input id="interests" name="interests" value="<?= e($me['interests']) ?>" maxlength="255">
    <label for="skills">Skills <span class="opt">(comma separated)</span></label>
    <input id="skills" name="skills" value="<?= e($me['skills']) ?>" maxlength="255">
    <div class="actions"><button class="btn" type="submit">Save changes</button><a class="btn btn-outline" href="profile.php">Cancel</a></div>
</form>
</div>
<?php require 'includes/footer.php'; ?>
