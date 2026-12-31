<?php
// ═══════════════════════════════════════════════════════════════════════════
//  CINEMA TEXAS — front page
//  The List; beside it Film Forecast, Film Spotlight and Director Spotlight;
//  under them all, a panel for each theatre.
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
    $ctx_title  = $state === 'gated' ? 'Access code — Cinema Texas' : 'Welcome — Cinema Texas';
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

// Except on a thin day, when today alone would stop well short of the column
// beside it: then the list opens with tomorrow under it. A busy day doesn't.
$tomorrow = count($today['films']) < 16 ? ctx_day_films($conn, $now, 1) : null;

// Only used to leave out the tabs of theatres with nothing on the days shown. From then
// on initList()'s apply() (v7.js) shows and hides them as days are loaded.
$counts = ctx_venue_counts(array_merge($today['raw'], $tomorrow['raw'] ?? []));

// The chip *list* itself can't wait for "See more," though — a venue with
// nothing on today's page still needs its button there from the start, or
// narrowing to it stays impossible even once a later day brings it in.
// Venue is set by the scrapers themselves, before ctx_enrich() ever runs,
// so asking this far ahead costs a handful of cache reads, not a single
// TMDB lookup — nothing here touches ctx_enrich().
$upcoming = fetch_all_screenings($conn, $now, strtotime('+' . CTX_LOOKAHEAD_DAYS . ' days', $now));
$venues   = ctx_venues($upcoming);

$ctx_extra_sheets = ctx_day_sheets($today) . ($tomorrow ? ctx_day_sheets($tomorrow) : '');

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

$pick = ctx_film_spotlight($today['raw'], $now);

/**
 * A section's title, on a dark strip with a scene of its own ("Section titles"
 * in v7.scss). $kind is glow, marquee, slate, spot, mix, set, press or flash; $link [text, href].
 * The words in $own are in lettering of their own, and the rest in the usual dots.
 */
$reel = function ($title, $kind, $link = null) use (&$e) {
    $own  = ['marquee' => ['Film', 'Spotlight'], 'slate' => ['Director'], 'flash' => ['Instagram']][$kind] ?? null;
    $name = $e($title);
    if ($own) $name = implode(' ', array_map(fn($w) => in_array($w, $own, true) ? '<span class="reel__own" data-word="' . $w . '">' . $w . '</span>' : '<span class="reel__dots">' . $w . '</span>', explode(' ', $title)));
    if ($kind === 'marquee') $name = str_replace('<span class="reel__own" data-word="Spotlight">Spotlight</span>',      // one letter's coming loose
        '<span><span class="reel__own" data-word="Spot">Spot</span><i class="reel__slip" data-word="l">l</i><span class="reel__own" data-word="ight">ight</span></span>', $name);
    ?>
          <div class="reel reel--<?php echo str_replace(['set', 'press'], ['mix reel--set', 'mix reel--press'], $kind); ?>">
            <?php if ($kind === 'glow'): ?>
            <span class="reel__light" aria-hidden="true"></span><canvas class="reel__dust" data-dust aria-hidden="true"></canvas>
            <?php elseif (in_array($kind, ['mix', 'set', 'press'], true)): ?>
            <span class="reel__mix" aria-hidden="true"><i></i></span><canvas class="reel__dust" data-dust aria-hidden="true"></canvas>
            <?php elseif ($kind === 'marquee'): ?>
            <span class="reel__bulbs" aria-hidden="true"></span><span class="reel__bulbs reel__bulbs--foot" aria-hidden="true"></span>
            <?php elseif ($kind === 'slate'): ?>
            <span class="reel__stick" aria-hidden="true"></span><span class="reel__stick reel__stick--top" aria-hidden="true"></span>
            <?php elseif ($kind === 'flash'): ?>
            <span class="reel__flash" aria-hidden="true"></span><span class="reel__flash reel__flash--b" aria-hidden="true"></span>
            <?php endif; ?>
            <h2 class="reel__title"><?php echo $name; ?></h2>
            <?php if ($link): ?><a class="reel__more" href="<?php echo $e($link[1]); ?>"><?php echo $e($link[0]); ?> &rarr;</a><?php endif; ?>
          </div>
<?php };

$theatres = [];
foreach (require __DIR__ . '/_theatres.php' as $name => $t) {
    if ($next = ctx_theatre_next($name, $today['raw'], $upcoming, $now)) $theatres[$name] = $t + ['next' => $next];
}


// The Directory card is parked below (search "04 · The Directory") — no
// point paying for this query while nothing renders it.
// $dir = ctx_members($conn, 7);

ob_start();
require __DIR__ . '/_map.php';
require __DIR__ . '/_submit.php';
$ctx_extra_sheets .= ob_get_clean();

// Shell configuration
$ctx_title   = 'Cinema Texas';
$ctx_active  = 'index';
$ctx_scroll  = true;           // the landing sits above the cards
$ctx_video   = true;
$ctx_theatre = $theatre;

$e = 'ctx_e';

require __DIR__ . '/_head.php';
require __DIR__ . '/_chrome.php';
?>

  <main class="canvas">

    <?php /* ── THE LANDING ─────────────────────────────────────────────────── */ ?>
    <div class="landing">
    <?php // Projector light from the bottom-right corner; see initProjector(). ?>
    <div class="beam" aria-hidden="true"><div class="beam__cone"></div><div class="beam__cone beam__cone--b"></div><canvas class="beam__dust" data-dust></canvas></div>
    <section class="hero">
      <div class="hero__txt">
        <?php $updated = ctx_last_updated(); ?>
        <p class="hero__date"><?php echo $updated ? 'Last updated ' . date('l, F j', $updated) : date('l, F j', $now); ?></p>
        <h1 class="hero__mark">Cinema<span class="c">,</span> <span class="hero__tx">Texas</span></h1>
        <p class="hero__line">The home base for film culture in Austin: what&rsquo;s playing, who&rsquo;s showing it, and where to go to make your own.</p>

        <div class="finder" id="finder" role="search">
          <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
          <input class="finder__input" id="finder-q" type="search" autocomplete="off" spellcheck="false"
                 placeholder="Search films, directors, venues" aria-label="Search films, directors and venues"
                 aria-controls="finder-hits" />
          <kbd class="finder__key" aria-hidden="true">/</kbd>
          <div class="finder__hits" id="finder-hits" hidden></div>
        </div>

        <div class="hero__jump">
          <div class="hero__set">
          <a class="btn" href="#tonight">Tonight<?php if ($n = count($today['films'])): ?> <span class="hero__n"><?php echo $n, $n === 1 ? ' film' : ' films'; ?></span><?php endif; ?></a>
          <button class="btn btn--quiet" type="button" data-open="map"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Theatre map</button>
          <a class="btn btn--quiet" href="/list">The full list</a>
          </div>
          <div class="hero__set">
          <button class="btn btn--quiet" type="button" data-open="submit"><i class="fa-solid fa-plus" aria-hidden="true"></i> Submit a screening</button>
          <?php if (!$signed): ?>
          <button class="btn btn--quiet" type="button" data-open="account" data-account="up"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Sign up</button>
          <?php endif; ?>
          </div>
        </div>
      </div>

      <?php if ($hero['films']): ?>
      <div class="hero__fan" data-n="<?php echo count($hero['films']); ?>">
        <?php foreach ($hero['films'] as $f): ?>
        <a class="hero__poster" href="<?php echo $e($f['url'] ?: '#'); ?>" target="_blank" rel="noopener"
           aria-label="<?php echo $e($f['display_title'] . ', ' . date('g:ia', $f['timestamp']) . ', ' . ctx_venue_short($f['venue'])); ?>">
          <img src="<?php echo $e(str_replace('/t/p/w300/', '/t/p/w500/', $f['poster'])); ?>" alt="" />
          <?php echo ctx_shot_logo($f, true); ?>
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

      <?php /* ── THE LIST — rank 1 ───────────────────────────────────────── */ ?>
      <section class="card">
        <?php $reel('Screenings', 'glow', ['The full list', '/list']); ?>
        <header class="lister">
          <p class="lister__say">Everything on at the theatres we follow, straight from their own calendars. Pick a theatre to narrow it down, or a poster to go to its page.</p>

          <div class="lister__bar">
            <div class="tabs" role="group" aria-label="Theatre">
              <button class="tab is-on" data-narrow="all">All</button>
              <?php foreach ($venues as $v): $vs = ctx_slug($v); ?>
              <button class="tab<?php echo empty($counts[$vs]) ? ' is-hidden' : ''; ?>" data-narrow="venue:<?php echo $e($vs); ?>"><?php echo $e(ctx_venue_short($v)); ?></button>
              <?php endforeach; ?>
            </div>
            <div class="views" role="group" aria-label="View">
              <button class="views__b views__b--film" data-by="film"><i class="fa-solid fa-film" aria-hidden="true"></i> By film</button>
              <button class="views__b is-on" data-view="grid" title="Posters" aria-label="Posters"><i class="fa-solid fa-grip"></i></button>
              <button class="views__b" data-view="rows" title="List" aria-label="List"><i class="fa-solid fa-list"></i></button>
            </div>
          </div>
        </header>

        <div class="card__body">
          <div class="list-panel">
            <div class="day-stream" id="day-stream">
              <?php echo ctx_day_section($today), $tomorrow ? ctx_day_section($tomorrow) : ''; ?>
            </div>

            <?php // By film: filled from list/films.php when it's first opened. ?>
            <div class="films" id="films" data-src="/list/films.php" data-step="6">
              <div class="films__grid"></div>
              <button class="btn btn--quiet btn--block films__next" type="button" hidden>Show more films</button>
            </div>

            <p class="empty" id="list-empty" style="display:none;">Nothing at that venue</p>

            <?php // Loads one more day per click, always — see ctx_day_films()'s
                  // CTX_LOOKAHEAD_DAYS cap and initList()'s "Load another day"
                  // handler in v7.js, which swaps this for a plain closing line
                  // once list/day.php reports nothing further out. ?>
            <button class="btn btn--quiet btn--block list-more" id="list-more" type="button" data-next-day="<?php echo $tomorrow ? 2 : 1; ?>">Load another day</button>
          </div>
        </div>
      </section>

      </div>

      <?php /* ── SIDE ────────────────────────────────────────────────────── */ ?>
      <div class="side">

        <?php if ($forecast_episode): ?>
        <?php /* Film Forecast */ ?>
        <section class="forecast-card">
          <div class="forecast-card__in">
            <div class="forecast-card__art" style="background-image:url('<?php echo $e($forecast_art_url); ?>')"></div>
            <div class="forecast-card__meta">
              <span class="forecast-card__kicker">Film Forecast</span>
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
        <?php /* Film Spotlight — chosen by ctx_film_spotlight() */ ?>
        <section class="card">
          <?php $reel('Film Spotlight', 'marquee');
                $done  = ctx_spot_status($pick, $now);
                $ahead = array_values(array_filter($pick['showings'], fn($s) => $s['t'] > $now)); ?>
          <?php if ($done): ?><p class="spot__done"><?php echo $e($done); ?></p><?php endif; ?>
          <article class="spot">
            <div class="spot__top">
              <a class="spot__poster" href="<?php echo $e($pick['url'] ?: '/list'); ?>" target="_blank" rel="noopener" tabindex="-1" aria-hidden="true">
                <img src="<?php echo $e(str_replace('/t/p/w300/', '/t/p/w500/', $pick['poster'])); ?>" alt="" />
                <?php echo ctx_shot_logo($pick, false, array_filter(array_column($pick['showings'], 'venue'))); ?></a>
              <div>
                <p class="spot__when<?php echo $done ? ' spot__when--past' : ''; ?>">Tonight, <?php echo $e(ctx_showing_line($ahead ?: $pick['showings'])); ?></p>
                <h3 class="spot__name<?php echo mb_strlen($pick['display_title']) > 18 ? ' spot__name--long' : ''; ?>"><?php echo $e($pick['display_title']); ?></h3>
                <p class="spot__deck"><?php echo $e(implode(', ', array_filter([$pick['director'], $pick['year'], $pick['mpa'] ? 'rated ' . $pick['mpa'] : null]))); ?></p>
                <?php echo ctx_scores($pick); ?>
                <?php if ($pick['why']): ?><p class="spot__why"><?php echo $e($pick['why']); ?></p><?php endif; ?>
              </div>
            </div>
            <p class="spot__body spot__body--clip"><?php echo $e($pick['overview']); ?></p>
            <div class="spot__end">
              <a class="spot__more" href="<?php echo $e($pick['url'] ?: '/list'); ?>" target="_blank" rel="noopener"><?php echo $e($pick['venue']); ?> &rarr;</a>
              <?php echo ctx_keep($pick, true); ?>
            </div>
          </article>
        </section>
        <?php endif; ?>

        <?php /* Director Spotlight — the words live in v7/_spotlight.php */ ?>
        <section class="card">
          <?php $reel('Director Spotlight', 'slate'); ?>
          <div class="card__body">
            <article class="spot">
              <div class="spot__top">
                <div class="spot__photo" role="img" aria-label="<?php echo $e($spot['name']); ?>"
                     style="background-image:url('<?php echo $e($spot['photo']); ?>');background-size:<?php echo $e($spot['crop'][0]); ?>;background-position:<?php echo $e($spot['crop'][1]); ?>"></div>
                <div>
                  <h3 class="spot__name"><?php echo $e($spot['name']); ?></h3>
                  <p class="spot__deck"><?php echo $e($spot['deck']); ?></p>
                </div>
              </div>
              <p class="spot__body"><?php echo $spot['body']; ?> <a class="spot__more spot__more--in" href="<?php echo $e($spot['link'][1]); ?>" target="_blank" rel="noopener"><?php echo $e($spot['link'][0]); ?>&nbsp;&rarr;</a></p>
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
        <?php /* 03 · The Journal */ ?>
        <section class="card">
          <div class="card__head">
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
        <?php /* 03 · The Theatre */ ?>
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
                <span class="theatre-card__kicker"><span class="dot"></span> On screen now</span>
              <?php else: ?>
                <span class="theatre-card__kicker">The Theatre<?php echo $show_ts ? ' · ' . date('D g:ia', $show_ts) : ''; ?></span>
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
        <?php /* 04 · The Directory */ ?>
        <section class="card">
          <div class="card__head">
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
              <button class="btn shut__cta" data-open="account" data-account="up">Become a member</button>
            </div>
            <?php endif; ?>
          </div>
        </section>
        <?php endif; ?>

      </div>

      <?php require __DIR__ . '/_news.php'; ?>

      <?php if ($theatres): ?>
      <?php /* ── COMMUNITY: the theatres — words and photos live in v7/_theatres.php ─── */ ?>
      <section class="houses" id="community">
        <div class="houses__col">
        <header class="card">
          <?php $reel('Community', 'mix'); ?>
          <p class="houses__say">The theatres and film clubs we follow, and what each one has coming up next.</p>
        </header>

        <?php foreach ($theatres as $name => $t):
          $pic   = !empty($t['photo']) && ($t['photo']['ok'] || CTX_DEBUG) ? $t['photo'] : null;
          $films = $t['next']['films'];
          $few   = count($films) < 3;      // room to say something about each ?>
        <article class="card house">
          <header class="house__head<?php echo $pic ? ' house__head--photo' : ''; ?>">
            <?php if ($pic): ?>
            <img class="house__photo" src="<?php echo $e($pic['src']); ?>" alt="" loading="lazy" style="object-position:<?php echo $e($pic['at']); ?>" />
            <?php endif; ?>
            <div class="house__words">
              <?php echo ctx_venue_logo($name, 'house__logo'); ?>
              <h3 class="house__name"><a href="<?php echo $e($t['link']); ?>" target="_blank" rel="noopener"><?php echo $e($name); ?></a></h3>
              <p class="house__where"><?php echo $e($t['where']); ?></p>
              <p class="house__say"><?php echo $e($t['about']); ?></p>
            </div>
            <?php if ($pic): ?><a class="house__by" href="<?php echo $e($pic['href']); ?>" target="_blank" rel="noopener">Photo: <?php echo $e($pic['by']); ?></a><?php endif; ?>
          </header>

          <div class="house__in">
            <div class="house__films<?php echo $few ? ' house__films--few' : ''; ?>">
              <?php foreach ($films as $f):
                // No poster of its own (or only the venue's logo): the title is the poster.
                $art = in_array($f['poster'] ?? '', ['', HYPERREAL_LOGO, WELUVVIDEO_LOGO], true) ? null : $f['poster']; ?>
              <div class="cell cell--bill"><a class="bill" href="<?php echo $e($f['url'] ?: $t['link']); ?>" target="_blank" rel="noopener"<?php echo $few ? '' : ctx_screening_hover($f); ?>>
                <span class="bill__art<?php echo $art ? '' : ' bill__art--title'; ?>">
                  <?php if ($art): ?><img src="<?php echo $e($art); ?>" alt="" loading="lazy" /><?php else: ?><span><?php echo $e($f['display_title']); ?></span><?php endif; ?>
                </span>
                <span class="bill__txt">
                  <span class="bill__day"><?php echo $e($f['day']); ?></span>
                  <?php if ($art || $few): ?><span class="bill__title"><?php echo $e($f['display_title']); ?></span><?php endif; ?>
                  <span class="bill__time"><?php echo $e(ctx_showing_line($f['showings'], $few ? 2 : 1)); ?></span>
                  <?php if ($few && !empty($f['overview'])): ?><span class="bill__plot"><?php echo $e($f['overview']); ?></span><?php endif; ?>
                </span>
              </a><?php echo ctx_keep($f); ?></div>
              <?php endforeach; ?>
            </div>

            <?php if ($t['next']['more']): ?>
            <a class="house__more" href="/list/?at=<?php echo $e(ctx_slug($name)); ?>">Everything coming up here &rarr;</a>
            <?php endif; ?>
          </div>
        </article>
        <?php endforeach; ?>
        </div>
        <div class="houses__side">
        <?php require __DIR__ . '/_gram.php'; require __DIR__ . '/_member.php'; require __DIR__ . '/_resources.php'; ?>
        </div>
      </section>
      <?php endif; ?>

      <?php require __DIR__ . '/_about.php'; ?>
    </div>
  </main>

<?php require __DIR__ . '/_foot.php'; ?>
