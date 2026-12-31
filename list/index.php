<?php
// ═══════════════════════════════════════════════════════════════════════════
//  CINEMA, TX — The List
//
//  Everything playing in Austin over the look-ahead window (CTX_LOOKAHEAD_DAYS),
//  grouped by day.
//  Carries forward the old page's controls (Today / Tomorrow / This week and
//  the member-submitted filter) and adds v7's poster grid, row view, venue
//  narrowing and series parsing.
//
//  A content page: it scrolls normally. Only the index is one screen.
// ═══════════════════════════════════════════════════════════════════════════
require dirname(__DIR__) . '/v7/_lib.php';

$now = $CTX_NOW;
$tz  = new DateTimeZone('America/Chicago');
$end = $now + CTX_LOOKAHEAD_DAYS * 86400;
// The window as a phrase, for the header and the empty state. The JS gets it
// as data-week rather than carrying its own copy.
$span_word  = [7 => 'seven', 8 => 'eight', 9 => 'nine', 10 => 'ten', 11 => 'eleven', 12 => 'twelve'][CTX_LOOKAHEAD_DAYS] ?? (string)CTX_LOOKAHEAD_DAYS;
$span_label = 'next ' . $span_word . ' days';

$films = ctx_enrich(fetch_all_screenings($conn, $now, $end));

// Chips and the header count screenings. Folding happens after, so a venue
// that collapses into one card still reports how much it is actually showing.
$venues     = ctx_venues($films);
$counts     = ctx_venue_counts($films);
$by_member  = count(array_filter($films, fn($f) => ($f['source'] ?? '') === 'user'));
$n_screenings = count($films);

// The other way to read the page: one entry per film. See ctx_by_film().
$by_film = ctx_by_film($films, $now);

// Alamo runs five cinemas and books the same film across them; a day of it is
// a schedule rather than a listing. See ctx_fold_venue() and, for why this is
// opt-in via the stack-options popover rather than automatic, ctx_stack_pref().
$ctx_stack = ctx_stack_pref();
if ($ctx_stack) {
    $entries = ctx_fold_venue($films, 'Alamo Drafthouse', 3);
    // Fathom books one title into every chain at once, so a single release is
    // six rows at the same minute — the same shape, folded the same way.
    $entries = ctx_fold_venue($entries, 'Fathom Events', 3);
} else {
    $entries = $films;
}

// A named AFS festival (Pan African Film Festival, etc.) — see
// ctx_fold_festival() for why its threshold counts distinct films rather
// than raw showings, and why it isn't called with a specific name like the
// two folds above are.
$entries = ctx_fold_festival($entries);

// Independent of the stack-options toggle above — that one is about whether
// a whole day of Alamo's schedule collapses behind one "N films" card, this
// is about a single film's own duplicate showings (the same movie at five
// different Alamo locations) collapsing into one card rather than cluttering
// the grid with near-identical posters. $per_day=true keeps a film that
// plays several nights showing on each night's own section — see
// ctx_fold_repeats()'s doc comment for why that differs from the front page.
$entries = ctx_fold_repeats($entries, true);

// Every folded card opens a panel; they are collected as we render.
$ctx_extra_sheets = '';

// Group by calendar day, preserving chronological order.
$days = [];
foreach ($entries as $f) {
    $dt  = (new DateTime('@' . $f['timestamp']))->setTimezone($tz);
    $key = $dt->format('Ymd');
    if (!isset($days[$key])) {
        $days[$key] = ['label' => $dt->format('l, j F'), 'films' => []];
    }
    $days[$key]['films'][] = $f;
}

$today_key = (new DateTime('today', $tz))->format('Ymd');
$tmrw_key  = (new DateTime('tomorrow', $tz))->format('Ymd');

// Shell
$ctx_title  = 'The List — Cinema, TX';
$ctx_active = 'list';
$ctx_scroll = true;
$ctx_video  = false;

$e = 'ctx_e';

/** One screening — or one folded venue-day — rendered for whichever view. */
function ctx_screening($s, $view) {
    $e      = 'ctx_e';
    $member = ($s['source'] ?? '') === 'user';
    $group  = !empty($s['is_group']);
    $href   = !empty($s['url']) ? $s['url'] : '#';
    $ext    = ($member || $group) ? '' : ' target="_blank" rel="noopener"';

    // data-count is what the header adds up. A folded card stands for all its
    // showings, so counting elements would understate the page and disagree
    // with the venue chips beside it.
    $attrs  = 'data-venue="' . $e(ctx_slug($s['venue'])) . '"'
            . ' data-source="' . ($member ? 'user' : 'venue') . '"'
            . ' data-count="' . ($group ? (int)$s['n_showings'] : 1) . '"'
            . ($group ? ' data-open="' . $e($s['group_id']) . '"' : ctx_screening_hover($s));

    if ($group) { ctx_fold_card($s, $view); ctx_fold_children($s, $view); return; }

    if ($view === 'grid') { ?>
      <a class="shot<?php echo $member ? ' shot--member' : ''; ?>" <?php echo $attrs; ?> href="<?php echo $e($href); ?>"<?php echo $ext; ?>>
        <span class="shot__art">
          <?php if (!empty($s['festival'])): ?><span class="shot__festival"><?php echo $e($s['festival']); ?></span><?php endif; ?>
          <?php if (!empty($s['format'])): ?><span class="shot__format"><?php echo $e($s['format']); ?></span><?php endif; ?>
          <?php if (!empty($s['poster'])): ?>
          <img src="<?php echo $e($s['poster']); ?>" alt="<?php echo $e($s['display_title']); ?>" loading="lazy" />
          <?php else: ?>
          <span class="shot__blank"><?php echo $e($s['display_title']); ?></span>
          <?php endif; ?>
          <span class="shot__time"><span class="shot__t"><?php echo date('g:ia', $s['timestamp']); ?></span></span>
        </span>
        <span class="shot__title"><?php echo $e($s['display_title']); ?><?php if (!empty($s['series'])): ?><span class="shot__series"><?php echo $e($s['series']); ?></span><?php endif; ?></span>
        <span class="shot__venue">
          <?php // Poster cards are ~120px wide, so the venue is abbreviated here
                // to leave room for the year and runtime beside it. Flick
                // Clique is the one exception: "Flick Clique" names the
                // series, not a place, so the card shows its actual venue
                // (the location field) instead — more useful than the
                // abbreviated series name on a card this cramped. The
                // in-depth/row/hover views still show both, venue and
                // location together (see scraper_flickclique.php). ?>
          <?php
            $venue_label = ($s['venue'] === 'Flick Clique' && !empty($s['location']))
                ? $s['location']
                : ctx_venue_short($s['venue']);
          ?>
          <?php if ($member): ?><span class="shot__by">&#9679; By a member</span>
          <?php else: ?><?php echo $e(implode(' · ', array_merge([$venue_label], ctx_bits($s, false, false)))); ?><?php endif; ?>
        </span>
      </a>
    <?php } else { ?>
      <a class="line<?php echo $member ? ' line--member' : ''; ?>" <?php echo $attrs; ?> href="<?php echo $e($href); ?>"<?php echo $ext; ?>>
        <span class="line__time"><?php echo date('g:ia', $s['timestamp']); ?></span>
        <span>
          <span class="line__title"><?php echo $e($s['display_title']); ?>
            <?php if (!empty($s['festival'])): ?><span class="line__festival"><?php echo $e($s['festival']); ?></span>
            <?php elseif (!empty($s['series'])): ?><span class="line__series"><?php echo $e($s['series']); ?></span><?php endif; ?>
          </span>
          <span class="line__sub">
            <?php if ($member): ?><span class="shot__by">&#9679; By a member</span> &middot; <?php endif; ?>
            <?php echo $e(implode(' · ', ctx_bits($s))); ?>
          </span>
        </span>
        <span class="line__venue"><?php echo date('D', $s['timestamp']); ?></span>
      </a>
    <?php }
}

/** One film in the by-film view, with the days it's on. */
function ctx_film_entry($f) {
    $e    = 'ctx_e';
    $url  = fn($u) => $u ? ' href="' . $e($u) . '" target="_blank" rel="noopener"' : '';
    $bits = ctx_bits($f, false);
    if ($f['only_format']) $bits[] = $f['only_format'];
    if ($f['only_venue'])  $bits[] = $f['only_venue']; ?>
        <article class="film">
          <a class="film__art"<?php echo $url($f['url'] ?? null) . ctx_screening_hover($f); ?> tabindex="-1" aria-hidden="true">
            <?php if (!empty($f['poster'])): ?><img src="<?php echo $e($f['poster']); ?>" alt="" loading="lazy" />
            <?php else: ?><span class="film__blank"><?php echo $e($f['display_title']); ?></span><?php endif; ?>
          </a>
          <div class="film__txt">
            <h2 class="film__title"><a<?php echo $url($f['url'] ?? null); ?>><?php echo $e($f['display_title']); ?></a></h2>
            <?php if (!empty($f['director'])): ?><p class="film__by"><?php echo $e($f['director']); ?></p><?php endif; ?>
            <?php if ($bits): ?><p class="film__bits"><?php echo $e(implode(' · ', $bits)); ?></p><?php endif; ?>
            <ul class="film__days">
              <?php foreach ($f['lines'] as $l):
                $places = [];     // a chain's cinemas each said once: "3:15pm, 7pm South Lamar"
                foreach ($l['times'] as $t) {
                    $places[$t['loc']][] = '<a' . $url($t['url']) . '>' . str_replace(':00', '', date('g:ia', $t['t'])) . '</a>';
                }
                $times = [];
                foreach ($places as $loc => $at) $times[] = implode(', ', $at) . ($loc !== '' ? ' ' . $e($loc) : '');
                $tail = array_filter([$f['only_format'] ? null : $l['format'], $f['only_venue'] ? null : ctx_venue_short($l['venue']), $l['member'] ? 'By a member' : null]); ?>
              <li class="film__day" data-day="<?php echo $l['day']; ?>" data-t="<?php echo $l['t']; ?>" data-venue="<?php echo $e(ctx_slug($l['venue'])); ?>" data-source="<?php echo $l['member'] ? 'user' : 'venue'; ?>" data-count="<?php echo count($l['times']); ?>">
                <span class="film__date"><?php echo $e($l['label']); ?></span>
                <span class="film__times"><?php echo implode(' · ', $times); ?><?php if ($tail) echo ' · ' . $e(implode(' · ', $tail)); ?></span>
              </li>
              <?php endforeach; ?>
            </ul>
            <button class="film__more" type="button" aria-expanded="false" hidden></button>
          </div>
        </article>
<?php }

require dirname(__DIR__) . '/v7/_head.php';
require dirname(__DIR__) . '/v7/_chrome.php';
?>

  <main class="canvas">
    <div class="listing" id="listing" data-today="<?php echo $today_key; ?>" data-tmrw="<?php echo $tmrw_key; ?>">

      <div class="listing__head">
        <div class="listing__title">
          <h1 class="listing__h">The List</h1>
          <?php // The scope word is driven by the Week/Today/Tomorrow control,
                // not baked in — it used to keep saying the week's span while
                // the number beside it changed to today's. ?>
          <span class="listing__sub"><span id="list-count"><?php echo $n_screenings; ?></span>
            <span id="list-noun"><?php echo $n_screenings === 1 ? 'screening' : 'screenings'; ?></span>
            &middot; <span id="list-scope" data-week="<?php echo $span_label; ?>"><?php echo $span_label; ?></span></span>
        </div>

        <div class="listing__controls">
          <div class="seg" role="group" aria-label="Arrange the list">
            <button class="seg__btn is-on" data-by="time">By time</button>
            <button class="seg__btn" data-by="film">By film</button>
          </div>

          <div class="seg">
            <button class="seg__btn is-on" data-when="week">Week</button>
            <button class="seg__btn" data-when="today">Today</button>
            <button class="seg__btn" data-when="tmrw">Tomorrow</button>
          </div>

          <div class="seg seg--view">
            <button class="seg__btn is-on" data-view="grid" title="Posters"><i class="fa-solid fa-grip"></i></button>
            <button class="seg__btn" data-view="rows" title="List"><i class="fa-solid fa-list"></i></button>
          </div>

          <button class="ibtn" id="stack-trigger" type="button" title="Display options" aria-expanded="false" aria-haspopup="true">
            <i class="fa-solid fa-sliders"></i>
          </button>
          <div class="stack-menu" id="stack-menu">
            <label class="stack-menu__opt">
              <input type="checkbox" id="stack-toggle" <?php echo $ctx_stack ? 'checked' : ''; ?>>
              <span>Stack films</span>
            </label>
          </div>

          <!-- Venue and member-submitted collapse into one narrowing control,
               so the page asks for two decisions rather than three. -->
          <div class="chips">
            <button class="chip is-on" data-narrow="all">All<span class="chip__n"><?php echo $n_screenings; ?></span></button>
            <?php foreach ($venues as $v): $vs = ctx_slug($v); ?>
            <button class="chip" data-narrow="venue:<?php echo $e($vs); ?>">
              <?php echo $e(ctx_venue_short($v)); ?><span class="chip__n"><?php echo (int)($counts[$vs] ?? 0); ?></span>
            </button>
            <?php endforeach; ?>
            <?php if ($by_member): ?>
            <button class="chip chip--member" data-narrow="source:user">By members<span class="chip__n"><?php echo $by_member; ?></span></button>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <?php if (!$days): ?>
        <p class="empty">Nothing listed in the <?php echo $span_label; ?>.</p>
      <?php else: foreach ($days as $key => $day): ?>
      <section class="day" data-day="<?php echo $key; ?>">
        <div class="day__label">
          <span class="day__name"><?php echo $e($day['label']); ?></span>
          <?php // Cast: PHP turns numeric-string array keys into ints, so a
                // strict compare against the string key silently never matches. ?>
          <?php if ((string)$key === $today_key): ?><span class="day__flag">Today</span>
          <?php elseif ((string)$key === $tmrw_key): ?><span class="day__flag day__flag--soft">Tomorrow</span><?php endif; ?>
          <span class="day__rule"></span>
          <span class="day__count"><?php echo count($day['films']); ?></span>
        </div>

        <div class="grid-view">
          <?php foreach ($day['films'] as $s) {
                  if (!empty($s['is_group'])) $ctx_extra_sheets .= ctx_group_sheet($s);
                  ctx_screening($s, 'grid');
                } ?>
        </div>
        <div class="rows-view">
          <?php foreach ($day['films'] as $s) ctx_screening($s, 'rows'); ?>
        </div>
      </section>
      <?php endforeach; endif; ?>

      <div class="films" id="films">
        <?php foreach ($by_film as $f) ctx_film_entry($f); ?>
      </div>

      <p class="empty" id="list-empty" style="display:none;">Nothing matches that.</p>
    </div>
  </main>

<?php require dirname(__DIR__) . '/v7/_foot.php'; ?>
