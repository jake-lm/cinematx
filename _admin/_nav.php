<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Admin rail links
//
//  Included by v7/_chrome.php, inside the same <nav class="rail__nav"> the
//  public site uses, when a page sets $ctx_admin_nav = true. Shares
//  _chrome.php's local scope, so $on() (the active-link closure) is already
//  defined here — this file is link markup only, nothing else.
//
//  No "back to site" link needed: the rail's wordmark at the top (outside
//  this nav) already goes to CTX_HOME regardless of which nav variant renders.
// ═══════════════════════════════════════════════════════════════════════════
?>
<a class="rail__link<?php echo $on('dashboard'); ?>" href="/_admin/">
  <span class="ico"><i class="fa-solid fa-gauge"></i></span><span class="txt">Dashboard</span></a>
<a class="rail__link<?php echo $on('films'); ?>" href="/_admin/films.php">
  <span class="ico"><i class="fa-solid fa-film"></i></span><span class="txt">Films</span></a>
<a class="rail__link<?php echo $on('showtimes'); ?>" href="/_admin/showtimes.php">
  <span class="ico"><i class="fa-solid fa-calendar-days"></i></span><span class="txt">Showtimes</span></a>
<a class="rail__link<?php echo $on('instagram'); ?>" href="/_admin/instagram.php">
  <span class="ico"><i class="fa-brands fa-instagram"></i></span><span class="txt">Instagram</span></a>
<a class="rail__link<?php echo $on('tiktok'); ?>" href="/_admin/tiktok.php">
  <span class="ico"><i class="fa-brands fa-tiktok"></i></span><span class="txt">TikTok</span></a>
<?php $nav_waiting = $conn->prepare("SELECT COUNT(*) FROM `events` e LEFT JOIN `users` u ON u.id = e.uid WHERE e.active = 2 AND COALESCE(u.admin, 0) = 0 AND e.screentime > ?");
$nav_waiting->execute([$CTX_NOW]); $nav_waiting = (int)$nav_waiting->fetchColumn();
require_once dirname(__DIR__) . '/list/classes.php'; $nav_waiting += ctx_classes_waiting($conn, $CTX_NOW);
$nav_waiting += (int)$conn->query("SELECT COUNT(*) FROM `posts` WHERE active = 2")->fetchColumn();
require_once dirname(__DIR__) . '/v7/jobs.php'; $nav_waiting += ctx_jobs_waiting($conn); ?>
<a class="rail__link<?php echo $on('events'), $nav_waiting ? ' has-news' : ''; ?>" href="/_admin/events.php"<?php if ($nav_waiting) echo ' title="' . $nav_waiting . ' waiting for approval"'; ?>>
  <span class="ico"><i class="fa-solid fa-map-location-dot"></i></span><span class="txt">Screenings<?php if ($nav_waiting) echo ' <b class="rail__n">' . $nav_waiting . '</b>'; ?></span></a>
<?php $nav_notes = 0; try { $nav_notes = (int)$conn->query("SELECT COUNT(*) FROM `messages` WHERE done = 0")->fetchColumn(); } catch (PDOException $x) {} ?>
<a class="rail__link<?php echo $on('messages'), $nav_notes ? ' has-news' : ''; ?>" href="/_admin/messages.php"<?php if ($nav_notes) echo ' title="' . $nav_notes . ' new"'; ?>>
  <span class="ico"><i class="fa-solid fa-envelope"></i></span><span class="txt">Messages<?php if ($nav_notes) echo ' <b class="rail__n">' . $nav_notes . '</b>'; ?></span></a>
<a class="rail__link<?php echo $on('members'); ?>" href="/_admin/members.php">
  <span class="ico"><i class="fa-solid fa-users"></i></span><span class="txt">Members</span></a>
<a class="rail__link<?php echo $on('member_films'); ?>" href="/_admin/member_films.php">
  <span class="ico"><i class="fa-solid fa-clapperboard"></i></span><span class="txt">Member Films</span></a>
<a class="rail__link<?php echo $on('forecast'); ?>" href="/_admin/forecast.php">
  <span class="ico"><i class="fa-solid fa-microphone"></i></span><span class="txt">Film Forecast</span></a>
<a class="rail__link<?php echo $on('news'); ?>" href="/_admin/news.php">
  <span class="ico"><i class="fa-solid fa-newspaper"></i></span><span class="txt">Film News</span></a>
<a class="rail__link<?php echo $on('visitors'); ?>" href="/_admin/visitors.php">
  <span class="ico"><i class="fa-solid fa-chart-simple"></i></span><span class="txt">Visitors</span></a>
