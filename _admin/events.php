<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Admin — screenings at venues nothing scrapes
//
//  Writes into the same `events` table dashboard/event.php's member flow
//  does — same table, same downstream rendering (/list, /events/?id=), the
//  only difference is who's adding it and that it publishes immediately.
//  list/fetch_screenings.php tells the two apart at read time by checking
//  whether the submitting uid belongs to an admin, which is also what lets
//  an admin-added screening into the Instagram admin panel's own lineup
//  (list/instagram.php's ig_arthouse_films()) while a real member
//  submission stays out until public engagement is actually on.
//
//  Everyone else's screenings wait at the top for a yes or no (event_review.php).
// ═══════════════════════════════════════════════════════════════════════════
require __DIR__ . '/_guard.php';
require dirname(__DIR__) . '/v7/_lib.php';

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $conn->prepare("SELECT * FROM `events` WHERE id = :id AND uid = :uid");
    $stmt->execute([':id' => (int) $_GET['edit'], ':uid' => $admin_user['id']]);
    $editing = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

$upcoming = $conn->prepare(
    "SELECT id, title, director, poster, screentime, location, address
     FROM `events` WHERE uid = :uid AND screentime > :now
     ORDER BY screentime ASC LIMIT 60"
);
$upcoming->execute([':uid' => $admin_user['id'], ':now' => $CTX_NOW]);
$upcoming = $upcoming->fetchAll(PDO::FETCH_ASSOC);

// Members' and visitors': waiting first, then the ones already public.
$members = $conn->prepare(
    "SELECT e.*, u.name AS who FROM `events` e LEFT JOIN `users` u ON u.id = e.uid
     WHERE e.active IN (1, 2) AND COALESCE(u.admin, 0) = 0 AND e.screentime > :now
     ORDER BY e.active DESC, e.screentime ASC LIMIT 100"
);
$members->execute([':now' => $CTX_NOW]);
$members = $members->fetchAll(PDO::FETCH_ASSOC);
$waiting = count(array_filter($members, fn($m) => (int)$m['active'] === 2));

// Classes people sent in for the front page. None until bin/setup-classes.php has run.
$classes = [];
try {
    $q = $conn->prepare("SELECT c.*, u.name AS who FROM `classes` c LEFT JOIN `users` u ON u.id = c.uid
                         WHERE c.active IN (1, 2) AND c.starts > ? ORDER BY c.active DESC, c.starts ASC LIMIT 100");
    $q->execute([$CTX_NOW]);
    $classes = $q->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $x) {}
$classes_waiting = count(array_filter($classes, fn($c) => (int)$c['active'] === 2));

// The job board: what's waiting, then what's up. None until bin/setup-jobs.php has run.
require_once dirname(__DIR__) . '/v7/jobs.php';
$jobs = [];
try {
    $q = $conn->prepare("SELECT j.*, u.name AS who FROM `jobs` j JOIN `users` u ON u.id = j.uid
                         WHERE j.active = 2 OR (j.active = 1 AND j.until > ?) ORDER BY j.active DESC, j.stamp DESC LIMIT 100");
    $q->execute([$CTX_NOW]);
    $jobs = $q->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $x) {}
$jobs_waiting = count(array_filter($jobs, fn($j) => (int)$j['active'] === 2));

// Members' writing, waiting to be read. The live ones are on their profiles.
$posts = $conn->query("SELECT p.*, u.name AS who FROM `posts` p JOIN `users` u ON u.id = p.uid WHERE p.active = 2 ORDER BY COALESCE(p.edited, p.stamp) LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);

$e  = 'ctx_e';
$tz = new DateTimeZone('America/Chicago');

$ctx_title     = 'Screenings — Cinema Texas Admin';
$ctx_active    = 'events';
$ctx_admin_nav = true;
$ctx_shell     = 'admin-shell';
$ctx_scroll    = true;
$ctx_video     = false;
require dirname(__DIR__) . '/v7/_head.php';
require dirname(__DIR__) . '/v7/_chrome.php';
?>

  <main class="canvas">
    <div class="adm">

      <div class="adm__head">
        <h1 class="adm__title">Screenings</h1>
        <span class="adm__meta"><?php echo count($upcoming); ?> upcoming</span>
      </div>

      <?php if (isset($_GET['error'])): ?>
        <div class="alert" style="margin-bottom:var(--s-5)"><?php echo $e($_GET['error']); ?></div>
      <?php endif; ?>

      <?php if ($members): ?>
      <section class="card adm-card" style="margin-bottom:var(--s-5)">
        <div class="card__head">
          <span class="card__title">Sent in</span>
          <span class="adm-count"><?php echo $waiting ? $waiting . ' waiting' : 'none waiting'; ?></span>
        </div>
        <div class="card__body card__body--flush">
          <?php foreach ($members as $m): $is_new = (int)$m['active'] === 2; ?>
          <div class="adm-row">
            <span class="adm-row__thumb">
              <?php if ($m['poster']): ?><a href="/uploads/events/<?php echo $e($m['poster']); ?>" target="_blank"><img src="/uploads/events/<?php echo $e($m['poster']); ?>" alt="Poster" loading="lazy" /></a><?php endif; ?>
            </span>
            <span class="adm-row__text">
              <span class="adm-row__title adm-row__title--full"><?php echo $e($m['title']); ?></span>
              <span class="adm-row__sub"><?php echo $e(date('D, M j, g:ia', $m['screentime']) . ' · ' . $m['location'] . ($m['address'] ? ', ' . $m['address'] : '')); ?></span>
              <span class="adm-row__sub"><?php if ($m['who']): ?>From <a href="<?php echo ctx_member_url($m['uid'], $m['who']); ?>" target="_blank"><?php echo $e($m['who']); ?></a><?php else: ?>From a visitor<?php endif; ?></span>
            </span>
            <form class="adm-row__end" action="/_admin/event_review.php" method="post">
              <?php echo admin_csrf_field(); ?>
              <input type="hidden" name="event_id" value="<?php echo (int)$m['id']; ?>">
              <input type="hidden" name="seen" value="<?php echo (int)($m['edited'] ?: $m['stamp']); ?>">
              <?php if ($is_new): ?>
              <button class="btn btn--sm" name="do" value="approve">Approve</button>
              <button class="btn btn--quiet btn--sm" name="do" value="decline">Decline</button>
              <?php else: ?>
              <span class="post-status status-live">live</span>
              <button class="btn btn--quiet btn--sm" name="do" value="takedown">Take down</button>
              <?php endif; ?>
            </form>
          </div>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>

      <?php if ($classes): ?>
      <section class="card adm-card" style="margin-bottom:var(--s-5)">
        <div class="card__head">
          <span class="card__title">Classes sent in</span>
          <span class="adm-count"><?php echo $classes_waiting ? $classes_waiting . ' waiting' : 'none waiting'; ?></span>
        </div>
        <div class="card__body card__body--flush">
          <?php foreach ($classes as $c): ?>
          <div class="adm-row">
            <span class="adm-row__text">
              <span class="adm-row__title adm-row__title--full"><?php echo $e($c['title']); ?></span>
              <span class="adm-row__sub"><?php echo $e(date('D, M j, g:ia', $c['starts']) . ' · ' . $c['teacher'] . ' · ' . $c['location']); ?></span>
              <span class="adm-row__sub"><a href="<?php echo $e($c['url']); ?>" target="_blank" rel="noopener noreferrer nofollow"><?php echo $e($c['url']); ?></a></span>
              <span class="adm-row__sub"><?php if ($c['who']): ?>From <a href="<?php echo ctx_member_url($c['uid'], $c['who']); ?>" target="_blank"><?php echo $e($c['who']); ?></a><?php else: ?>From a visitor<?php endif; ?></span>
            </span>
            <form class="adm-row__end" action="/_admin/event_review.php" method="post">
              <?php echo admin_csrf_field(); ?>
              <input type="hidden" name="what" value="class">
              <input type="hidden" name="event_id" value="<?php echo (int)$c['id']; ?>">
              <input type="hidden" name="seen" value="<?php echo (int)$c['stamp']; ?>">
              <?php if ((int)$c['active'] === 2): ?>
              <button class="btn btn--sm" name="do" value="approve">Approve</button>
              <button class="btn btn--quiet btn--sm" name="do" value="decline">Decline</button>
              <?php else: ?>
              <span class="post-status status-live">live</span>
              <button class="btn btn--quiet btn--sm" name="do" value="takedown">Take down</button>
              <?php endif; ?>
            </form>
          </div>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>

      <?php if ($jobs): ?>
      <section class="card adm-card" style="margin-bottom:var(--s-5)">
        <div class="card__head">
          <span class="card__title">Jobs</span>
          <span class="adm-count"><?php echo $jobs_waiting ? $jobs_waiting . ' waiting' : 'none waiting'; ?></span>
        </div>
        <div class="card__body card__body--flush">
          <?php foreach ($jobs as $j): ?>
          <div class="adm-row">
            <span class="adm-row__text">
              <span class="adm-row__title adm-row__title--full"><?php echo $e($j['title']); ?></span>
              <span class="adm-row__sub"><?php echo $e(implode(' · ', array_filter([JOB_KINDS[$j['kind']] ?? 'Other', $j['paid'] ? ($j['rate'] ?: 'Paid') : 'Unpaid', $j['place'], $j['dates'], 'down after ' . date('M j', $j['until'])]))); ?></span>
              <span class="adm-row__sub">From <a href="<?php echo ctx_member_url($j['uid'], $j['who']); ?>" target="_blank"><?php echo $e($j['who']); ?></a>, replies to <?php echo $e($j['reach']); ?></span>
              <details class="adm-row__read"><summary>Read it</summary><p><?php echo nl2br($e($j['body'])); ?></p></details>
            </span>
            <form class="adm-row__end" action="/_admin/event_review.php" method="post">
              <?php echo admin_csrf_field(); ?>
              <input type="hidden" name="what" value="job">
              <input type="hidden" name="event_id" value="<?php echo (int)$j['id']; ?>">
              <input type="hidden" name="seen" value="<?php echo (int)($j['edited'] ?: $j['stamp']); ?>">
              <?php if ((int)$j['active'] === 2): ?>
              <button class="btn btn--sm" name="do" value="approve">Approve</button>
              <button class="btn btn--quiet btn--sm" name="do" value="decline">Decline</button>
              <?php else: ?>
              <span class="post-status status-live">live</span>
              <button class="btn btn--quiet btn--sm" name="do" value="takedown">Take down</button>
              <?php endif; ?>
            </form>
          </div>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>

      <?php if ($posts): ?>
      <section class="card adm-card" style="margin-bottom:var(--s-5)">
        <div class="card__head">
          <span class="card__title">Writing sent in</span>
          <span class="adm-count"><?php echo count($posts); ?> waiting</span>
        </div>
        <div class="card__body card__body--flush">
          <?php foreach ($posts as $p): ?>
          <div class="adm-row">
            <span class="adm-row__text">
              <span class="adm-row__title adm-row__title--full"><?php echo $e($p['title'] ?: 'Untitled'); ?></span>
              <span class="adm-row__sub"><?php echo $e(ucfirst($p['type'] ?: 'post')); ?> by <a href="<?php echo ctx_member_url($p['uid'], $p['who']); ?>" target="_blank"><?php echo $e($p['who']); ?></a></span>
              <details class="adm-row__read"><summary>Read it</summary>
                <?php if ($p['subtitle']): ?><p><b><?php echo $e($p['subtitle']); ?></b></p><?php endif; ?>
                <?php foreach (ctx_post_images($p) as $img): ?><img src="/uploads/posts/<?php echo $e($img['file']); ?>" alt="" loading="lazy" /><?php endforeach; ?>
                <p><?php echo nl2br($e($p['content'])); ?></p></details>
            </span>
            <form class="adm-row__end" action="/_admin/event_review.php" method="post">
              <?php echo admin_csrf_field(); ?>
              <input type="hidden" name="what" value="post">
              <input type="hidden" name="event_id" value="<?php echo (int)$p['id']; ?>">
              <input type="hidden" name="seen" value="<?php echo (int)($p['edited'] ?: $p['stamp']); ?>">
              <button class="btn btn--sm" name="do" value="approve">Approve</button>
              <button class="btn btn--quiet btn--sm" name="do" value="decline">Decline</button>
            </form>
          </div>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>

      <div class="adm-two">

        <section class="card adm-card">
          <div class="card__head">
            <span class="card__title"><?php echo $editing ? 'Edit screening' : 'Add a screening'; ?></span>
          </div>
          <div class="card__body">
            <form action="/_admin/event_save.php" method="post" enctype="multipart/form-data">
              <?php echo admin_csrf_field(); ?>
              <?php if ($editing): ?>
              <input type="hidden" name="event_id" value="<?php echo (int) $editing['id']; ?>">
              <?php endif; ?>
              <div class="field"><label class="field__label" for="ev-title">Title</label>
                <input class="field__input" id="ev-title" name="title" type="text" required
                       value="<?php echo $e($editing['title'] ?? ''); ?>"></div>
              <div class="field"><label class="field__label" for="ev-director">Director <span class="admin-tz">optional</span></label>
                <input class="field__input" id="ev-director" name="director" type="text"
                       value="<?php echo $e($editing['director'] ?? ''); ?>"></div>
              <div class="field"><label class="field__label" for="ev-year">Year <span class="admin-tz">optional</span></label>
                <input class="field__input" id="ev-year" name="year" type="number" min="1880" max="2100"
                       value="<?php echo $e($editing['year'] ?? ''); ?>"></div>
              <div class="field"><label class="field__label" for="ev-runtime">Runtime (minutes) <span class="admin-tz">optional</span></label>
                <input class="field__input" id="ev-runtime" name="runtime" type="number" min="1"
                       value="<?php echo $e($editing['runtime'] ?? ''); ?>"></div>
              <div class="field"><label class="field__label" for="ev-genres">Genre <span class="admin-tz">optional</span></label>
                <input class="field__input" id="ev-genres" name="genres" type="text" placeholder="e.g. Drama, Comedy"
                       value="<?php echo $e($editing['genres'] ?? ''); ?>"></div>
              <div class="field"><label class="field__label" for="ev-venue">Venue</label>
                <input class="field__input" id="ev-venue" name="location" type="text" required
                       placeholder="e.g. The Marchesa"
                       value="<?php echo $e($editing['location'] ?? ''); ?>"></div>
              <div class="field"><label class="field__label" for="ev-address">Address <span class="admin-tz">optional</span></label>
                <input class="field__input" id="ev-address" name="address" type="text"
                       value="<?php echo $e($editing['address'] ?? ''); ?>"></div>
              <div class="field"><label class="field__label" for="ev-tickets">Ticket link <span class="admin-tz">optional</span></label>
                <input class="field__input" id="ev-tickets" name="ticket_url" type="url" placeholder="https://…"
                       value="<?php echo $e($editing['ticket_url'] ?? ''); ?>"></div>
              <div class="field"><label class="field__label" for="ev-synopsis">Synopsis <span class="admin-tz">optional</span></label>
                <textarea class="field__input admin-textarea" id="ev-synopsis" name="synopsis" rows="4"><?php echo $e($editing['synopsis'] ?? ''); ?></textarea></div>
              <div class="field"><label class="field__label" for="ev-when">Date &amp; time <span class="admin-tz">America/Chicago</span></label>
                <input class="field__input" id="ev-when" name="screentime" type="datetime-local" required
                       value="<?php echo $editing ? $e((new DateTime('@' . $editing['screentime']))->setTimezone($tz)->format('Y-m-d\TH:i')) : ''; ?>"></div>
              <div class="field"><label class="field__label" for="ev-poster">Poster <span class="admin-tz">optional</span></label>
                <input class="field__input" id="ev-poster" name="poster" type="file" accept="image/jpeg,image/png,image/webp,image/gif">
                <?php if ($editing && !empty($editing['poster'])): ?>
                <div class="admin-note" style="margin:var(--s-2) 0 0">Leave blank to keep the current poster.</div>
                <?php endif; ?>
              </div>
              <button class="btn btn--block" type="submit"><?php echo $editing ? 'Save changes' : 'Add screening'; ?></button>
            </form>
            <?php if ($editing): ?>
            <div style="margin-top:var(--s-3)">
              <a class="btn btn--quiet btn--sm" href="/_admin/events.php">Cancel edit</a>
            </div>
            <?php endif; ?>
          </div>
        </section>

        <section class="card adm-card">
          <div class="card__head">
            <span class="card__title">Upcoming</span>
            <span class="adm-count"><?php echo count($upcoming); ?></span>
          </div>
          <div class="card__body card__body--flush">
            <?php
            $current_day = null;
            foreach ($upcoming as $ev):
              $day = date('Y-m-d', $ev['screentime']);
              if ($day !== $current_day):
                $current_day = $day; ?>
                <div class="adm-row" style="background:var(--surface-2)">
                  <span class="adm-row__text">
                    <span class="adm-row__sub" style="font-weight:600;color:var(--text-2)">
                      <?php echo date('l j F', $ev['screentime']); ?>
                    </span>
                  </span>
                </div>
            <?php endif; ?>
            <div class="adm-row">
              <span class="adm-row__thumb">
                <?php if ($ev['poster']): ?>
                <img src="/uploads/events/<?php echo $e($ev['poster']); ?>" alt="" loading="lazy" />
                <?php endif; ?>
              </span>
              <span class="adm-row__text">
                <span class="adm-row__title"><?php echo $e($ev['title']); ?></span>
                <span class="adm-row__sub">
                  <?php echo $e($ev['location']); ?><?php if ($ev['director']): ?> &middot; dir. <?php echo $e($ev['director']); ?><?php endif; ?>
                </span>
              </span>
              <span class="adm-row__when"><?php echo date('g:ia', $ev['screentime']); ?></span>
              <span class="adm-row__end">
                <a class="event-edit" href="/_admin/events.php?edit=<?php echo (int) $ev['id']; ?>" title="Edit">
                  <i class="fa-solid fa-pen"></i>
                </a>
                <form action="/_admin/event_delete.php" method="post"
                      onsubmit="return confirm('Delete this screening?');">
                  <?php echo admin_csrf_field(); ?>
                  <input type="hidden" name="event_id" value="<?php echo (int) $ev['id']; ?>">
                  <button class="event-delete" type="submit" title="Delete"><i class="fa-solid fa-trash"></i></button>
                </form>
              </span>
            </div>
            <?php endforeach; ?>
            <?php if (!$upcoming): ?>
            <div class="adm-empty">Nothing added yet</div>
            <?php endif; ?>
          </div>
        </section>

      </div>
    </div>
  </main>

<?php require dirname(__DIR__) . '/v7/_foot.php'; ?>
