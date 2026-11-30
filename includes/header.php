<?php
// includes/header.php - shared header (Assignment 1 file, extended).
// Pages set $pageTitle, and optionally $layout = 'public' (default) | 'app' | 'admin' and $active.
require_once __DIR__ . '/../config.php';
$layout = $layout ?? 'public';
$active = $active ?? '';
$me = is_logged_in() ? current_user() : null;
$unread = $me ? unread_count((int)$me['id']) : 0;
$flashOk  = $_SESSION['flash'] ?? null;       unset($_SESSION['flash']);
$flashErr = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

$memberNav = [
    ['dashboard.php',     'dashboard',     'grid',     'Dashboard'],
    ['events.php',        'events',        'calendar', 'Events'],
    ['my-events.php',     'my-events',     'check',    'My Events'],
    ['resources.php',     'resources',     'book',     'Resources'],
    ['community.php',     'community',     'message',  'Community'],
    ['mentorship.php',    'mentorship',    'award',    'Mentorship'],
    ['notifications.php', 'notifications', 'bell',     'Notifications'],
    ['profile.php',       'profile',       'user',     'My Profile'],
    ['settings.php',      'settings',      'lock',     'Settings'],
];
$adminNav = [
    ['admin/index.php',         'admin-home',         'chart',   'Admin Dashboard'],
    ['admin/users.php',         'admin-users',        'users',   'Members'],
    ['admin/events.php',        'admin-events',       'calendar','Events'],
    ['admin/resources.php',     'admin-resources',    'book',    'Resources'],
    ['admin/announcements.php', 'admin-announce',     'speaker', 'Announcements'],
    ['admin/community.php',     'admin-community',    'flag',    'Moderation'],
    ['admin/mentorship.php',    'admin-mentorship',   'award',   'Mentorship'],
    ['admin/reports.php',       'admin-reports',      'chart',   'Reports'],
    ['profile.php',             'profile',            'user',    'My Profile'],
    ['settings.php',            'settings',           'lock',    'Settings'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle ?? 'Django Girls Community') ?> | <?= e(ORG_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
    <?php if ($layout !== 'public'): ?><link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>"><?php endif; ?>
</head>
<body class="layout-<?= e($layout) ?>">
<a class="skip-link" href="#main">Skip to main content</a>
<header class="site-header">
    <div class="header-left">
        <?php if ($layout !== 'public'): ?>
            <button class="menu-btn" id="menuBtn" aria-label="Open menu" aria-controls="sidebar" aria-expanded="false"><?= icon('menu', 22) ?></button>
        <?php endif; ?>
        <a href="<?= e(url('index.php')) ?>" class="brand">
            <img src="<?= e(url('assets/images/logo.png')) ?>" alt="Django Girls logo" class="logo"
                 onerror="this.outerHTML='<span class=&quot;logo-text&quot;>Django Girls</span>'">
        </a>
    </div>
    <nav aria-label="Main">
        <a href="<?= e(url('index.php')) ?>">Home</a>
        <a href="<?= e(url('team.php')) ?>">Team</a>
        <?php if ($me): ?>
            <?php if ($me['role'] === 'admin'): ?><a href="<?= e(url('admin/index.php')) ?>">Admin</a><?php endif; ?>
            <a href="<?= e(url('dashboard.php')) ?>">Dashboard</a>
            <a href="<?= e(url('notifications.php')) ?>" class="bell" aria-label="Notifications, <?= (int)$unread ?> unread"><?= icon('bell', 18) ?><?php if ($unread): ?><span class="count"><?= (int)$unread ?></span><?php endif; ?></a>
            <a href="<?= e(url('logout.php')) ?>">Logout</a>
        <?php else: ?>
            <a href="<?= e(url('login.php')) ?>">Login</a>
            <a href="<?= e(url('signup.php')) ?>" class="nav-cta">Sign Up</a>
        <?php endif; ?>
    </nav>
</header>
<?php if ($layout !== 'public' && $me): $nav = $layout === 'admin' ? $adminNav : $memberNav; ?>
<div class="shell">
    <aside class="sidebar" id="sidebar" aria-label="<?= $layout === 'admin' ? 'Admin' : 'Member' ?> menu">
        <div class="side-user">
            <?= avatar($me['full_name'], $me['photo'], 'lg') ?>
            <div><strong><?= e($me['full_name']) ?></strong>
            <small><?= $me['role'] === 'admin' ? 'Administrator' : ($me['is_mentor'] ? 'Mentor' : 'Member') ?></small></div>
        </div>
        <ul>
        <?php foreach ($nav as [$href, $key, $ic, $label]): ?>
            <li><a href="<?= e(url($href)) ?>" class="<?= $active === $key ? 'active' : '' ?>"><?= icon($ic) ?><span><?= e($label) ?></span>
                <?php if ($key === 'notifications' && $unread): ?><span class="count"><?= (int)$unread ?></span><?php endif; ?></a></li>
        <?php endforeach; ?>
        <?php if ($me['role'] === 'admin'): ?>
            <li class="side-sep"></li>
            <li><a href="<?= e(url($layout === 'admin' ? 'dashboard.php' : 'admin/index.php')) ?>"><?= icon('shield') ?><span><?= $layout === 'admin' ? 'Member area' : 'Admin panel' ?></span></a></li>
        <?php endif; ?>
            <li class="side-sep"></li>
            <li><a href="<?= e(url('logout.php')) ?>"><?= icon('logout') ?><span>Logout</span></a></li>
        </ul>
    </aside>
    <div class="shell-backdrop" id="backdrop"></div>
    <main class="content" id="main">
<?php else: ?>
<main class="container" id="main">
<?php endif; ?>
<?php if ($flashOk): ?><div class="alert alert-success" role="status"><?= e($flashOk) ?></div><?php endif; ?>
<?php if ($flashErr): ?><div class="alert alert-error" role="alert"><?= e($flashErr) ?></div><?php endif; ?>
