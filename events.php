<?php
// events.php - browse published events (filter by category, search, upcoming/past)
require_once 'config.php';
$me = require_login(); $uid = (int)$me['id'];

$q   = trim($_GET['q'] ?? '');
$cat = in_array($_GET['category'] ?? '', EVENT_CATEGORIES, true) ? $_GET['category'] : '';
$when = ($_GET['when'] ?? 'upcoming') === 'past' ? 'past' : 'upcoming';

$where = ["e.status IN ('published','cancelled')"]; $params = [];
$where[] = $when === 'past' ? 'e.event_date < CURDATE()' : 'e.event_date >= CURDATE()';
if ($q !== '')   { $where[] = '(e.title LIKE ? OR e.description LIKE ? OR e.venue LIKE ?)'; $l = '%' . like_escape($q) . '%'; array_push($params, $l, $l, $l); }
if ($cat !== '') { $where[] = 'e.category = ?'; $params[] = $cat; }
$w = implode(' AND ', $where);

$total = (int)q_val("SELECT COUNT(*) FROM events e WHERE $w", $params);
[$off, $pages, $page] = paginate($total, 9);
$events = q_all("SELECT e.*, (SELECT COUNT(*) FROM event_registrations x WHERE x.event_id=e.id AND x.status='registered') AS regs,
                        (SELECT COUNT(*) FROM event_registrations x WHERE x.event_id=e.id AND x.user_id=? AND x.status='registered') AS mine
                 FROM events e WHERE $w ORDER BY e.event_date " . ($when === 'past' ? 'DESC' : 'ASC') . ", e.start_time LIMIT 9 OFFSET " . (int)$off, array_merge([$uid], $params));

$pageTitle = 'Events & Workshops'; $layout = 'app'; $active = 'events';
require 'includes/header.php';
?>
<div class="page-head"><div><h1>Events &amp; workshops</h1><p>Find a workshop or training session and register.</p></div>
    <a class="btn btn-sm btn-outline" href="my-events.php">My registrations</a></div>
<form class="filters" method="get">
    <div><label for="q">Search</label><input id="q" name="q" value="<?= e($q) ?>" placeholder="Title, venue or keyword"></div>
    <div><label for="category">Category</label><select id="category" name="category"><option value="">All categories</option>
        <?php foreach (EVENT_CATEGORIES as $c): ?><option <?= $cat === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></div>
    <div><label for="when">Show</label><select id="when" name="when"><option value="upcoming" <?= $when === 'upcoming' ? 'selected' : '' ?>>Upcoming</option><option value="past" <?= $when === 'past' ? 'selected' : '' ?>>Past events</option></select></div>
    <button class="btn" type="submit" data-keep="1">Filter</button>
</form>
<?php if (!$events): ?><div class="empty"><h3>No events found</h3><p>Try a different search or filter.</p></div><?php else: ?>
<div class="grid-3">
<?php foreach ($events as $ev): $state = event_state($ev, (int)$ev['regs']); ?>
    <article class="item-card">
        <div class="thumb" <?= $ev['image'] ? 'style="background-image:url(\'' . e(url('uploads/' . $ev['image'])) . '\')"' : '' ?>><?= $ev['image'] ? '' : e($ev['category']) ?></div>
        <div class="body">
            <div><span class="date-chip"><?= e(fmt_date($ev['event_date'], 'D, d M Y')) ?></span>
            <?= $ev['mine'] ? badge('Registered', 'green') : '' ?>
            <?= $state === 'open' ? '' : badge(ucfirst($state === 'past' ? 'Ended' : $state), $state === 'cancelled' ? 'red' : 'amber') ?></div>
            <h3><a href="event-details.php?id=<?= (int)$ev['id'] ?>"><?= e($ev['title']) ?></a></h3>
            <p class="meta"><?= e(fmt_time($ev['start_time'])) ?> - <?= e(fmt_time($ev['end_time'])) ?> &middot; <?= e($ev['venue']) ?></p>
            <p class="meta"><?= e($ev['category']) ?> &middot; <?= (int)$ev['capacity'] > 0 ? (int)$ev['regs'] . ' / ' . (int)$ev['capacity'] . ' places taken' : (int)$ev['regs'] . ' registered' ?></p>
            <div class="push"><a class="btn btn-sm" href="event-details.php?id=<?= (int)$ev['id'] ?>">View details</a></div>
        </div>
    </article>
<?php endforeach; ?></div>
<?= pagination_html($pages, $page) ?>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
