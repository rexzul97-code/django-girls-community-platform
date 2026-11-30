<?php
// team.php - public "Meet the team" page (static profiles of the project group)
$pageTitle = 'Meet the Team';
require 'includes/header.php';

$team = [
    ['Joshua Osangie Kamara', '905004108', 'Group Leader',
     'Coordination, system architecture, registration, login, security and the final report.'],
    ['Nusaibatu Kabba', '905004364', 'Events and Workshops',
     'Event listing and details, registration, cancellation, attendance and admin event management.'],
    ['Princess Kpundeh', '905003651', 'Community and Notifications',
     'Discussion forum, replies, reporting, notifications, announcements and moderation.'],
    ['Isatu Bah', '905004741', 'Resources, Mentorship and Profiles',
     'Resource library and protected downloads, mentorship requests, member profiles and photo upload.'],
    ['Abraham Bobson Turay', '905004736', 'Database, Admin and Testing',
     'Database design and migration, admin users and reports, automated testing and the demo guide.'],
];
function team_initials(string $name): string {
    $p = preg_split('/\s+/', trim($name));
    return strtoupper(substr($p[0], 0, 1) . substr(end($p), 0, 1));
}
?>
<style>
.team-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 18px; margin-top: 18px; }
.team-card { background: #fff; border-radius: var(--radius); box-shadow: var(--shadow); padding: 24px; text-align: center; }
.team-card .avatar { margin: 0 auto 12px; }
.team-card h2 { margin: 0 0 4px; font-size: 1.15rem; }
.team-card .sid { color: #555a63; font-size: .85rem; margin: 0 0 8px; }
.team-card p { margin: 8px 0 0; }
.team-card.leader { border-top: 4px solid var(--green); }
</style>
<h1>Meet the Team</h1>
<p>The Django Girls Community Platform was built by a five-member group for the DCOMP207 Web Programming Final Project,
   BIT, Semester 05, Limkokwing University of Creative Technology, Sierra Leone.</p>
<div class="team-grid">
<?php foreach ($team as $i => [$name, $sid, $role, $work]): ?>
    <article class="team-card<?= $i === 0 ? ' leader' : '' ?>">
        <span class="avatar xl" aria-hidden="true"><?= e(team_initials($name)) ?></span>
        <h2><?= e($name) ?></h2>
        <p class="sid">Student ID <?= e($sid) ?></p>
        <span class="badge <?= $i === 0 ? 'badge-blue' : 'badge-green' ?>"><?= e($role) ?></span>
        <p><?= e($work) ?></p>
    </article>
<?php endforeach; ?>
</div>
<?php require 'includes/footer.php'; ?>
