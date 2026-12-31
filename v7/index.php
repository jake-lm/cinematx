<?php
// ═══════════════════════════════════════════════════════════════════════════
//  CINEMA, TX — front page
//  The List, then the theatres under it; beside them Film Forecast, Film
//  Spotlight and Director Spotlight.
//  (The Journal is parked — see "03 · The Journal" below —
//   The Theatre is parked — see "03 · The Theatre" below —
//   and 4 The Directory is parked too — see "04 · The Directory")
//  Opens on a landing section — the name, a search and what's on next — then
//  scrolls to the cards. (Until 2026-12 the index was locked to one screen;
//  see "The landing" in DESIGN.md.)
// ═══════════════════════════════════════════════════════════════════════════
require __DIR__ . '/_lib.php';
require dirname(__DIR__) . '/list/forecast.php';

$now     = $CTX_NOW;
$state   = ctx_state($conn);
$signed  = $state !== 'guest';

// Someone mid-signup or awaiting an access code gets the gate, not the front
// page. Four states, not two — see ctx_state().
if ($state === 'onboard' || $state === 'gated') {
    $ctx_title  = $state === 'gated' ? 'Access code — Cinema, TX' : 'Welcome — Cinema, TX';
    $ctx_active = 'index';
    $ctx_scroll = true;      // a form should never be trapped in a fixed panel
    $ctx_video  = false;
    $ctx_gate   = $state;

    require __DIR__ . '/_head.php';
    require __DIR__ . '/_chrome.php';
    require __DIR__ . '/_gate.php';
    require __DIR__ . '/_foot.php';
    exit;
}

// Today only — see ctx_day_films(). Every day past this one is fetched by
// list/day.php as its own "Load another day" click rather than pre-rendered here;
// the index page stays light, and most visits never ask for tomorrow at all.
$today = ctx_day_films($conn, $now, 0);

// Only used to leave out the tabs of theatres with nothing on today. From then
// on initList()'s apply() (v7.js) shows and hides them as days are loaded.
$counts = ctx_venue_counts($today['raw']);

// The chip *list* itself can't wait for "See more," though — a venue with
// nothing on today's page still needs its button there from the start, or
// narrowing to it stays impossible even once a later day brings it in.
// Venue is set by the scrapers themselves, before ctx_enrich() ever runs,
// so asking this far ahead costs a handful of cache reads, not a single
// TMDB lookup — nothing here touches ctx_enrich().
$upcoming = fetch_all_screenings($conn, $now, strtotime('+' . CTX_LOOKAHEAD_DAYS . ' days', $now));
$venues   = ctx_venues($upcoming);

$ctx_extra_sheets = ctx_day_sheets($today);

$theatre = ctx_theatre($conn, $now);
$film    = $theatre['film'];
$note    = $theatre['note'];
$is_live = $theatre['is_live'];
$show_ts = $theatre['show_ts'];

$spot = require __DIR__ . '/_spotlight.php';

// The Journal card is parked below (search "03 · The Journal"); these come
// back with it.
// $journal = ctx_journal($conn, 4);
// $lead    = $journal['lead'];
// $items   = $journal['items'];

// The front page's Film Forecast card — always the latest posted episode in
// production, so there's no real "nothing to show" design here. Guarded
// anyway: a genuinely empty forecast_episodes table (a fresh local dev DB,
// say) must not fatal the entire front page over one missing card.
$forecast_episode = forecast_latest_posted_episode($conn);
if ($forecast_episode) {
    $forecast_title      = 'Week of ' . date('M j, Y', strtotime($forecast_episode['week_of'])) . ' — with ' . $forecast_episode['guest_name'];
    $forecast_art_path   = forecast_ensure_podcast_art($forecast_episode, $conn);
    $forecast_art_url    = ig_public_url('/uploads/forecast/' . basename($forecast_art_path), $forecast_art_path);
    $forecast_audio_path = dirname(__DIR__) . '/uploads/forecast/' . $forecast_episode['audio_file'];
    $forecast_audio_url  = ig_public_url('/uploads/forecast/' . rawurlencode($forecast_episode['audio_file']), $forecast_audio_path);
    $forecast_duration   = $forecast_episode['duration_seconds'] ? forecast_format_duration($forecast_episode['duration_seconds']) : null;
}

$hero = ctx_next_up($conn, $now, $today);

$pick = ctx_film_spotlight($today['raw'], $upcoming, $now, $hero['films'][0]['display_title'] ?? null);

$theatres = [];
foreach (require __DIR__ . '/_theatres.php' as $name => $t) {
    if ($next = ctx_theatre_next($name, $today['raw'], $upcoming, $now)) $theatres[$name] = $t + ['next' => $next];
}

// Cards number themselves in page order, so one that isn't showing leaves no gap.
$card_n = 0;
$no     = function () use (&$card_n) { return sprintf('%02d', ++$card_n); };

// The Directory card is parked below (search "04 · The Directory") — no
// point paying for this query while nothing renders it.
// $dir = ctx_members($conn, 7);

// Shell configuration
$ctx_title   = 'Cinema, TX';
$ctx_active  = 'index';
$ctx_scroll  = true;           // the landing sits above the cards
$ctx_video   = true;
$ctx_theatre = $theatre;

$e = 'ctx_e';

require __DIR__ . '/_head.php';
require __DIR__ . '/_chrome.php';
?>

  <main class="canvas">

    <!-- ── THE LANDING ─────────────────────────────────────────────────── -->
    <div class="landing">
    <?php // Projector light from the bottom-right corner; see initProjector(). ?>
    <div class="beam" aria-hidden="true"><div class="beam__cone"></div><div class="beam__cone beam__cone--b"></div><canvas class="beam__dust" id="beam-dust"></canvas></div>
    <section class="hero">
      <div class="hero__txt">
        <?php $updated = ctx_last_updated(); ?>
        <p class="hero__date"><?php echo $updated ? 'Last updated ' . date('l, F j', $updated) : date('l, F j', $now); ?></p>
        <h1 class="hero__mark">Cinema<span class="c">,</span> <span class="hero__tx">Texas</span></h1>
        <p class="hero__line">What&rsquo;s playing around Austin, tonight and for the next four weeks.</p>

        <div class="finder" id="finder" role="search">
          <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
          <input class="finder__input" id="finder-q" type="search" autocomplete="off" spellcheck="false"
                 placeholder="Search films, directors, venues" aria-label="Search films, directors and venues"
                 aria-controls="finder-hits" />
          <kbd class="finder__key" aria-hidden="true">/</kbd>
          <div class="finder__hits" id="finder-hits" hidden></div>
        </div>

        <div class="hero__jump">
          <a class="btn" href="#tonight">Tonight<?php if ($n = count($today['films'])): ?> <span class="hero__n"><?php echo $n, $n === 1 ? ' film' : ' films'; ?></span><?php endif; ?></a>
          <a class="btn btn--quiet" href="/list">The full list</a>
        </div>
      </div>

      <?php if ($hero['films']): ?>
      <div class="hero__fan" data-n="<?php echo count($hero['films']); ?>">
        <?php foreach ($hero['films'] as $f): ?>
        <a class="hero__poster" href="<?php echo $e($f['url'] ?: '#'); ?>" target="_blank" rel="noopener"
           aria-label="<?php echo $e($f['display_title'] . ', ' . date('g:ia', $f['timestamp']) . ', ' . ctx_venue_short($f['venue'])); ?>">
          <img src="<?php echo $e(str_replace('/t/p/w300/', '/t/p/w500/', $f['poster'])); ?>" alt="" />
          <span class="shot__time"><span class="shot__t"><?php echo date('g:ia', $f['timestamp']); ?></span></span>
        </a>
        <?php endforeach; $next = $hero['films'][0]; ?>
        <p class="hero__next"><span class="hero__next-k"><?php echo $e($hero['label']); ?></span>
          <?php echo $e($next['display_title']); ?> <span class="hero__next-v">&middot; <?php echo $e(ctx_venue_short($next['venue'])); ?></span></p>
      </div>
      <?php endif; ?>
    </section>
    </div>

    <div class="canvas__in canvas__in--index" id="tonight">

      <div class="main-col">

      <!-- ── THE LIST — rank 1 ───────────────────────────────────────── -->
      <section class="card">
        <header class="lister">
          <div class="lister__top">
            <span class="card__n"><?php echo $no(); ?></span>
            <h2 class="lister__title">Tonight in Austin</h2>
            <a class="card__more" href="/list">The full list &rarr;</a>
          </div>
          <p class="lister__say">Everything on today at the theatres we follow, straight from their own calendars. Pick a theatre to narrow it down, or a poster to go to its page.</p>

          <div class="lister__bar">
            <div class="tabs" role="group" aria-label="Theatre">
              <button class="tab is-on" data-narrow="all">All</button>
              <?php foreach ($venues as $v): $vs = ctx_slug($v); ?>
              <button class="tab<?php echo empty($counts[$vs]) ? ' is-hidden' : ''; ?>" data-narrow="venue:<?php echo $e($vs); ?>"><?php echo $e(ctx_venue_short($v)); ?></button>
              <?php endforeach; ?>
            </div>
            <div class="views" role="group" aria-label="View">
              <button class="views__b" data-view="depth" title="In depth" aria-label="In depth"><i class="fa-solid fa-square"></i></button>
              <button class="views__b is-on" data-view="grid" title="Posters" aria-label="Posters"><i class="fa-solid fa-grip"></i></button>
              <button class="views__b" data-view="rows" title="List" aria-label="List"><i class="fa-solid fa-list"></i></button>
            </div>
          </div>
        </header>

        <div class="card__body">
          <div class="list-panel">
            <div class="day-stream" id="day-stream">
              <?php echo ctx_day_section($today, $now); ?>
            </div>

            <p class="empty" id="grid-empty" style="display:none;">Nothing at that venue</p>
            <p class="empty" id="rows-empty" style="display:none;">Nothing at that venue</p>
            <p class="empty" id="depth-empty" style="display:none;">Nothing at that venue</p>

            <?php // Loads one more day per click, always — see ctx_day_films()'s
                  // CTX_LOOKAHEAD_DAYS cap and initList()'s "Load another day"
                  // handler in v7.js, which swaps this for a plain closing line
                  // once list/day.php reports nothing further out. ?>
            <button class="btn btn--quiet btn--block list-more" id="list-more" type="button" data-next-day="1">Load another day</button>
          </div>
        </div>
      </section>

      <?php if ($theatres): ?>
      <!-- ── THE THEATRES — the words live in v7/_theatres.php ───────── -->
      <section class="card" id="theatres">
        <header class="lister lister--plain">
          <div class="lister__top">
            <span class="card__n"><?php echo $no(); ?></span>
            <h2 class="lister__title">The theatres</h2>
          </div>
          <p class="lister__say">Who we follow, and what each one has coming up next.</p>
        </header>

        <?php foreach ($theatres as $name => $t): ?>
        <article class="house">
          <div class="house__about">
            <h3 class="house__name"><a href="<?php echo $e($t['link']); ?>" target="_blank" rel="noopener"><?php echo $e($name); ?></a></h3>
            <p class="house__where"><?php echo $e($t['where']); ?></p>
            <p class="house__say"><?php echo $e($t['about']); ?></p>
          </div>
          <div class="house__next">
            <p class="house__day"><?php echo $e($t['next']['label']); ?></p>
            <?php foreach ($t['next']['films'] as $f): ?>
            <a class="house__film" href="<?php echo $e($f['url'] ?: $t['link']); ?>" target="_blank" rel="noopener"<?php echo ctx_screening_hover($f); ?>>
              <?php if (!empty($f['poster'])): ?><img src="<?php echo $e($f['poster']); ?>" alt="" loading="lazy" /><?php else: ?><span class="house__blank"></span><?php endif; ?>
              <span>
                <span class="house__title"><?php echo $e($f['display_title']); ?></span>
                <span class="house__time"><?php echo $e(ctx_showing_line($f['showings'])); ?></span>
              </span>
            </a>
            <?php endforeach; ?>
            <?php if ($t['next']['more']): ?>
            <a class="house__more" href="/list"><?php echo $t['next']['more'], $t['next']['label'] === 'Today' ? ' more today' : ' more that day'; ?> &rarr;</a>
            <?php endif; ?>
          </div>
        </article>
        <?php endforeach; ?>
      </section>
      <?php endif; ?>

      </div>

      <!-- ── SIDE ────────────────────────────────────────────────────── -->
      <div class="side">

        <?php if ($forecast_episode): ?>
        <!-- Film Forecast -->
        <section class="forecast-card">
          <div class="forecast-card__in">
            <div class="forecast-card__art" style="background-image:url('<?php echo $e($forecast_art_url); ?>')"></div>
            <div class="forecast-card__meta">
              <span class="forecast-card__kicker"><?php echo $no(); ?> &mdash; Film Forecast</span>
              <h2 class="forecast-card__title"><?php echo $e($forecast_title); ?></h2>
              <?php if ($forecast_duration): ?>
              <div class="forecast-card__sub">
                <span class="forecast-card__elapsed" id="forecast-elapsed">0:00 / </span><?php echo $e($forecast_duration); ?>
              </div>
              <?php endif; ?>
            </div>
            <button class="forecast-card__play" id="forecast-play" type="button" aria-label="Play episode" data-src="<?php echo $e($forecast_audio_url); ?>">
              <i class="fa-solid fa-play"></i>
            </button>
          </div>
          <audio id="forecast-audio" preload="none"></audio>
        </section>
        <?php endif; ?>

        <?php if ($pick): ?>
        <!-- Film Spotlight — chosen by ctx_film_spotlight() -->
        <section class="card">
          <div class="card__head">
            <span class="card__n"><?php echo $no(); ?></span>
            <span class="card__title">Film Spotlight</span>
            <a class="card__more" href="<?php echo $e($pick['url'] ?: '/list'); ?>" target="_blank" rel="noopener"><?php echo $e($pick['venue']); ?> &rarr;</a>
          </div>
          <article class="spot">
            <div class="spot__top">
              <a class="spot__poster" href="<?php echo $e($pick['url'] ?: '/list'); ?>" target="_blank" rel="noopener" tabindex="-1" aria-hidden="true">
                <img src="<?php echo $e(str_replace('/t/p/w300/', '/t/p/w500/', $pick['poster'])); ?>" alt="" /></a>
              <div>
                <p class="spot__when">Today, <?php echo $e(ctx_showing_line($pick['showings'])); ?></p>
                <h2 class="spot__name<?php echo mb_strlen($pick['display_title']) > 18 ? ' spot__name--long' : ''; ?>"><?php echo $e($pick['display_title']); ?></h2>
                <p class="spot__deck"><?php echo $e(implode(', ', array_filter([$pick['director'], $pick['year']]))); ?></p>
                <?php if ($pick['why']): ?><p class="spot__why"><?php echo $e($pick['why']); ?></p><?php endif; ?>
              </div>
            </div>
            <p class="spot__body spot__body--clip"><?php echo $e($pick['overview']); ?></p>
          </article>
        </section>
        <?php endif; ?>

        <!-- Director Spotlight — the words live in v7/_spotlight.php -->
        <section class="card">
          <div class="card__head">
            <span class="card__n"><?php echo $no(); ?></span>
            <span class="card__title">Director Spotlight</span>
            <a class="card__more" href="<?php echo $e($spot['link'][1]); ?>" target="_blank" rel="noopener"><?php echo $e($spot['link'][0]); ?> &rarr;</a>
          </div>
          <div class="card__body">
            <article class="spot">
              <div class="spot__top">
                <div class="spot__photo" role="img" aria-label="<?php echo $e($spot['name']); ?>"
                     style="background-image:url('<?php echo $e($spot['photo']); ?>');background-size:<?php echo $e($spot['crop'][0]); ?>;background-position:<?php echo $e($spot['crop'][1]); ?>"></div>
                <div>
                  <h2 class="spot__name"><?php echo $e($spot['name']); ?></h2>
                  <p class="spot__deck"><?php echo $e($spot['deck']); ?></p>
                </div>
              </div>
              <p class="spot__body"><?php echo $spot['body']; ?></p>
              <div class="spot__films">
                <?php foreach ($spot['films'] as [$id, $title, $year, $line, $poster]): ?>
                <a class="spot__film" href="https://www.themoviedb.org/movie/<?php echo (int)$id; ?>" target="_blank" rel="noopener">
                  <img src="https://image.tmdb.org/t/p/w154/<?php echo $e($poster); ?>.jpg" alt="" loading="lazy" />
                  <span>
                    <span class="spot__title"><?php echo $e($title); ?> <span class="spot__year"><?php echo (int)$year; ?></span></span>
                    <span class="spot__line"><?php echo $e($line); ?></span>
                  </span>
                </a>
                <?php endforeach; ?>
              </div>
            </article>
          </div>
        </section>

        <?php // 03 · The Journal — parked, not removed. Flip to `if (true)` and
              // uncomment the ctx_journal() lines above to bring it back.
              // /journal and the articles themselves are untouched. ?>
        <?php if (false): ?>
        <!-- 03 · The Journal -->
        <section class="card">
          <div class="card__head">
            <span class="card__n">03</span>
            <span class="card__title">The Journal</span>
            <a class="card__more" href="/journal">Archive &rarr;</a>
          </div>
          <div class="card__body">
            <?php if ($lead): ?>
            <?php
              $lead_url    = ctx_post_url($lead['id'], $lead['title']);
              $lead_images = ctx_post_images($lead);
            ?>
            <article class="lead">
              <?php // Two or three images fade between each other for the same
                    // reason the alamo stack exists — motion earns a glance a
                    // static card would not get. ?>
              <?php if ($lead_images): ?>
              <a class="lead__art<?php echo count($lead_images) > 1 ? ' lead__art--cycle' : ''; ?>" href="<?php echo $e($lead_url); ?>">
                <?php // Not lazy: this sits near the top of the front page, so deferring
                    // it only delays the one image the page actually leads with. ?>
                <?php foreach ($lead_images as $i => $img): ?>
                <img class="<?php echo $i === 0 ? 'is-on' : ''; ?>" src="/uploads/posts/<?php echo $e($img['file']); ?>" alt="" />
                <?php endforeach; ?>
              </a>
              <?php endif; ?>
              <div class="lead__kicker">
                <span><?php echo $e($lead['type'] ?: 'Essay'); ?></span>
                <span><?php echo date('j F Y', $lead['edited'] ?: $lead['stamp']); ?></span>
              </div>
              <h1 class="lead__title"><a href="<?php echo $e($lead_url); ?>"><?php echo $e($lead['title']); ?></a></h1>
              <?php if (!empty($lead['subtitle'])): ?>
              <p class="lead__deck"><?php echo $e($lead['subtitle']); ?></p>
              <?php endif; ?>
              <div class="lead__by">
                <?php if (!empty($lead['author_name'])): ?>
                <a href="/users/profile.php?id=<?php echo (int)$lead['uid']; ?>"><?php echo $e($lead['author_name']); ?></a>
                <?php endif; ?>
              </div>
              <div class="lead__wrap">
                <div class="lead__body"><?php echo nl2br($e($lead['content'])); ?></div>
                <div class="lead__fade"></div>
              </div>
              <div class="lead__foot"><a class="btn btn--quiet" href="<?php echo $e($lead_url); ?>">Read in full</a></div>
            </article>
            <?php endif; ?>

            <?php if ($items): ?>
            <div class="strip">
              <div class="strip__head">More writing</div>
              <?php foreach ($items as $p): ?>
              <a class="row" href="<?php echo $e(ctx_post_url($p['id'], $p['title'])); ?>">
                <span class="row__type"><?php echo $e($p['type']); ?></span>
                <span class="row__title"><?php echo $e($p['title']); ?></span>
              </a>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>
        </section>
        <?php endif; ?>

        <?php // 03 · The Theatre — parked, not removed. Flip to `if (true)` to
              // bring it back. Everything downstream (ctx_theatre($conn, $now)
              // above, motw/stream.php, the /th1//th2 pages themselves) is
              // untouched and ready; this was always the one place deciding
              // whether the card renders on the front page at all. ?>
        <?php if (false): ?>
        <!-- 03 · The Theatre -->
        <section class="theatre-card<?php echo $is_live ? ' theatre-card--live' : ''; ?>" id="theatre-card">
          <div class="theatre-card__in">
            <div class="theatre-card__poster" <?php if ($film): ?>style="background-image:url('/motw/<?php echo $e($film['poster']); ?>.png')"<?php endif; ?>>
              <?php // A little synced mirror of the real playback — muted, no
                    // controls, the same diff-from-showtime math as the full
                    // overlay. Only when something is actually on screen; the
                    // "next showing" state stays a still poster. ?>
              <?php if ($is_live): ?>
              <video id="theatre-card-preview" muted playsinline preload="none"
                     poster="/motw/<?php echo $e($film['poster']); ?>.png"></video>
              <?php endif; ?>
            </div>
            <div class="theatre-card__meta">
              <?php if ($is_live): ?>
                <span class="theatre-card__kicker"><span class="dot"></span> 03 &mdash; On screen now</span>
              <?php else: ?>
                <span class="theatre-card__kicker">03 &mdash; The Theatre<?php echo $show_ts ? ' · ' . date('D g:ia', $show_ts) : ''; ?></span>
              <?php endif; ?>
              <h2 class="theatre-card__title"><?php echo $film ? $e($film['title']) : 'Dark tonight'; ?></h2>
              <?php if ($film): ?>
              <div class="theatre-card__credits"><?php echo $e($film['director']); ?> &middot; Everyone watches at once</div>
              <?php endif; ?>
            </div>
          </div>

          <?php if (!empty($note['note'])): ?>
          <p class="theatre-card__note">
            <?php echo $e($note['note']); ?>
            <?php if (!empty($film['program'])): ?><span class="prog">— <?php echo $e($film['program']); ?></span><?php endif; ?>
          </p>
          <?php endif; ?>
        </section>
        <?php endif; ?>

        <?php // 04 · The Directory — parked, not removed. Flip to `if (true)`
              // to bring it back; .side's grid-template-rows (css/v7.scss)
              // was widened to give the Journal the space this used to take,
              // and would need a third row again too. ?>
        <?php if (false): ?>
        <!-- 04 · The Directory -->
        <section class="card">
          <div class="card__head">
            <span class="card__n">04</span>
            <span class="card__title">The Directory</span>
            <?php // /directory redirects guests to the front page, so it is a
                  // dead end for them — show the count without the link. ?>
            <?php if ($signed): ?>
            <a class="card__more" href="/directory"><?php echo $dir['count']; ?> members &rarr;</a>
            <?php else: ?>
            <span class="card__more card__more--flat"><?php echo $dir['count']; ?> members</span>
            <?php endif; ?>
          </div>
          <div class="card__body">
            <?php if ($signed): ?>
            <?php foreach ($dir['members'] as $m): ?>
            <a class="dir-row" href="/users/profile.php?id=<?php echo (int)$m['id']; ?>">
              <span class="member__face">
                <?php if (!empty($m['photo'])): ?>
                <img src="/uploads/profiles/<?php echo $e($m['photo']); ?>" alt="" />
                <?php else: ?><?php echo $e(mb_substr($m['name'], 0, 1)); ?><?php endif; ?>
              </span>
              <span class="member__body">
                <span class="member__name"><?php echo $e($m['name']); ?></span>
                <?php $m_top = array_column(ctx_roles_grouped($m['roles']), 'name'); ?>
                <?php if ($m_top): ?><span class="member__role"><?php echo $e(implode(', ', $m_top)); ?></span><?php endif; ?>
              </span>
            </a>
            <?php endforeach; ?>
            <?php else: ?>
            <?php // Say what is behind the door and open it, rather than
                  // showing an empty panel and leaving them to guess. ?>
            <div class="shut">
              <p class="shut__lede">The Directory is for members.</p>
              <button class="btn shut__cta" data-open="account">Become a member</button>
            </div>
            <?php endif; ?>
          </div>
        </section>
        <?php endif; ?>

      </div>
    </div>
  </main>

<?php require __DIR__ . '/_foot.php'; ?>
