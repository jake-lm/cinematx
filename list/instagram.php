<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Daily "Today in Austin" Instagram card
//
//  Renders today's real-venue + member screenings (the same feed The List
//  page shows) into a branded PNG via GD, builds a matching caption, and
//  posts both through the Instagram Graph API (Content Publishing).
//
//  GD, not Imagick — the project has no image-processing dependency yet and
//  GD ships with PHP. The two brand fonts are static instances pulled out of
//  Google's variable-font sources (assets/fonts/), since GD's imagettftext
//  can't select a weight from a variable font.
// ═══════════════════════════════════════════════════════════════════════════

require_once __DIR__ . '/fetch_screenings.php';
require_once dirname(__DIR__) . '/v7/screenings.php';
require_once __DIR__ . '/instagram_animation.php';

define('IG_GRAPH_VERSION', 'v21.0');
define('IG_FONT_HEADLINE', dirname(__DIR__) . '/assets/fonts/Fraunces-Bold.ttf');
define('IG_FONT_BODY',     dirname(__DIR__) . '/assets/fonts/InstrumentSans-SemiBold.ttf');
// Marquee's title face — bold, tall and condensed, the closest a Google Font
// gets to a real letter-board headline without hand-drawing tile panels.
// Themes are otherwise free to keep using IG_FONT_HEADLINE/IG_FONT_BODY;
// this exists because Marquee specifically wanted its own identity, not
// because every theme needs its own font.
define('IG_FONT_MARQUEE_TITLE', dirname(__DIR__) . '/assets/fonts/Anton-Regular.ttf');
// Zine's title face — a distressed typewriter face rather than a display
// font, for the photocopied-flyer read. Its ascent/descent at the sizes
// used here (measured) are close enough to Fraunces' that zine reuses the
// paper theme's exact spacing constants rather than needing its own.
define('IG_FONT_ZINE_TITLE', dirname(__DIR__) . '/assets/fonts/SpecialElite-Regular.ttf');
// Newsprint's title face — a bold slab serif, extracted as a static Bold
// instance from Roboto Slab's variable source (fonttools, same as
// Fraunces/Instrument Sans originally were). Also carries the masthead
// nameplate, not just film titles, since the wordmark needed the same
// "printed newspaper name" character.
define('IG_FONT_NEWSPRINT_TITLE', dirname(__DIR__) . '/assets/fonts/RobotoSlab-Bold.ttf');
// Neon/VHS's title face. First attempt was Monoton, an actual neon-tube
// novelty font — but its glyphs are drawn with several parallel strokes
// per letter (real neon signage sometimes bends one tube back and forth
// for a bold look, and the font mimics that), and stacked with the glow on
// top that read as noise rather than legible type. A clean single-stroke
// rounded sans reads as neon just as well once glowed, and reads far
// better as text — the glow is what's doing the "neon" work either way.
define('IG_FONT_NEON_TITLE', dirname(__DIR__) . '/assets/fonts/Baloo2-Bold.ttf');
// Terminal's face, for everything it draws — a monospaced pixel font built
// for exactly this retro command-line/departure-board read, so the "board"
// identity comes from the font itself rather than a drawn segment trick like
// the star/arrow primitives elsewhere.
define('IG_FONT_TERMINAL', dirname(__DIR__) . '/assets/fonts/DepartureMono-Regular.otf');
// Darkroom's title face — a clean single-weight stencil, the way a film can
// or a darkroom equipment label is actually lettered. All-caps only, which
// suits it: stencils don't have a lowercase to skip.
define('IG_FONT_DARKROOM_TITLE', dirname(__DIR__) . '/assets/fonts/AllertaStencil-Regular.ttf');

// ── Data ─────────────────────────────────────────────────────────────────

// The arthouse venues this post is meant to promote (We Luv Video, the North Loop video
// store, included) — not the chains
// (Alamo Drafthouse, Fathom Events) and not real member-submitted `events`
// (source 'user', kept out until public engagement is actually on). Alamo
// is still selectable on a per-day basis, though — see ig_alamo_films().
// An admin-added screening (source 'admin', see _admin/events.php) is let
// in regardless of venue name — see ig_arthouse_films()'s filter.
const IG_VENUES = ['Austin Film Society', 'Paramount Theatre', 'Hyperreal Film Club', 'Flick Clique', 'We Luv Video'];
const IG_ALAMO_VENUE = 'Alamo Drafthouse';

// The admin page's own "today." Past IG_ADMIN_CUTOVER_HOUR (10pm Central —
// this project's only timezone, see database.php) it rolls forward to
// tomorrow's date, so the evening before can be spent setting tomorrow's
// post up rather than waiting past midnight to touch it. Every admin
// page/handler should read this instead of calling time()/strtotime('today')
// directly. The cron job is the one exception and must never call this: by
// the time it runs (7-8am) the literal calendar day already IS the day that
// was prepared the night before, so it always wants straight today.
const IG_ADMIN_CUTOVER_HOUR = 22;

function ig_admin_target_date() {
    $today = strtotime('today');
    return (int) date('G') >= IG_ADMIN_CUTOVER_HOUR ? strtotime('+1 day', $today) : $today;
}

// Today's raw arthouse lineup (IG_VENUES) — always the full day, regardless
// of what a prior save excluded, the same "full day, independent of the
// selection" shape ig_alamo_films() uses. ig_today_films() is what actually
// applies exclusions; this is what the admin checklist offers to exclude
// from, so unchecking something is always reversible.
//
// $date defaults to the real strtotime('today') — not ig_admin_target_date()
// — so bin/post-instagram.php's plain ig_arthouse_films($conn) call keeps
// fetching the literal current day unchanged; admin callers pass the target
// date explicitly.
function ig_arthouse_films($conn, $date = null) {
    $start = $date ?? strtotime('today');
    $end   = strtotime('+1 day', $start) - 1;
    $films = fetch_all_screenings($conn, $start, $end, false);
    // A scraped screening qualifies by venue name; an admin-added one (see
    // _admin/events.php) qualifies regardless of what venue it names, since
    // that's the whole point — a one-off venue no scraper covers. A real
    // member submission (source 'user') matches neither and stays out.
    $films = array_values(array_filter(
        $films,
        fn($f) => in_array($f['venue'], IG_VENUES, true) || ($f['source'] ?? null) === 'admin'
    ));
    // The raw scrape misses posters for anything a venue re-bills with extra
    // billing baked into the title — "PHAT GIRLZ (20th Anniversary)" doesn't
    // match TMDB, "PHAT GIRLZ" does. v7/screenings.php's ctx_enrich() already
    // solves this with a cleaned-title second-chance lookup (that's what
    // fixes it on /list and the homepage); this just needed to run here too.
    $films = ctx_enrich($films);

    // Every card/caption renderer here reads $film['title'] directly rather
    // than knowing about display_title vs. the raw scrape — folding the
    // enriched title in here means the poster fix and the title cleanup
    // land together everywhere at once, not just wherever someone remembers
    // to check for display_title.
    foreach ($films as &$f) {
        if (!empty($f['display_title'])) $f['title'] = $f['display_title'];
    }
    unset($f);

    return ig_group_showtimes($films);
}

// Today's window in the project's own timezone (America/Chicago, set in
// database.php). $force is false — this rides on whatever warm-cache.php
// has already scraped, same as a normal page request.
function ig_today_films($conn, $date = null) {
    $start = $date ?? strtotime('today');

    // Every arthouse screening is on the card by default — the admin
    // checklist is opt-*out*, the mirror image of Alamo's opt-in below, so
    // an empty/absent exclude-list (every day nobody's touched) reproduces
    // today's exact current behavior.
    $excluded = ig_excluded_read($start);
    $films = array_values(array_filter(
        ig_arthouse_films($conn, $start),
        fn($f) => !in_array(ig_film_key($f), $excluded, true)
    ));

    // Alamo is left out of IG_VENUES above (a chain, not the arthouse lineup
    // this post is meant to promote) but can be opted into per day through
    // the admin checklist — fold in whichever ones were checked, or, on a
    // day nobody's touched that checklist, the last couple Alamo screenings
    // of the night by default (see ig_alamo_selected_keys()). Fetches
    // ig_alamo_films() (a second scrape-cache read, see list/cache.php —
    // cheap, not a live re-scrape) every day now rather than only when a
    // selection exists, since even the default needs to know what's
    // actually playing tonight to pick the last two.
    $alamoFilms    = ig_alamo_films($conn, $start);
    $alamoSelected = ig_alamo_selected_keys($start, $alamoFilms);
    if ($alamoSelected) {
        $alamo = array_values(array_filter(
            $alamoFilms,
            fn($f) => in_array(ig_alamo_key($f), $alamoSelected, true)
        ));
        $films = array_merge($films, $alamo);
        usort($films, fn($a, $b) => min($a['timestamps']) <=> min($b['timestamps']));
    }

    return $films;
}

/**
 * Today's Alamo Drafthouse screenings, one row per film with every location
 * and showtime folded together — Alamo books the same title into up to 5
 * Austin cinemas, sometimes several times a night, and per-location rows
 * would make the opt-in checklist unusably long.
 *
 * When every showing of a title happens to share one cinema, `venue` becomes
 * that cinema's own name ("Alamo Village") instead of the generic chain
 * name — the same way AFS, the Paramount, and Hyperreal already show their
 * own names, so Alamo reads the same way whenever it can. The moment two
 * different cinemas are folded into the same line, no single one of them is
 * accurate, so it falls back to IG_ALAMO_VENUE. `location` itself is still
 * dropped on the merged row either way, since the per-location detail
 * already lives in `venue` when it survives the merge at all, and every
 * card renderer already appends `location` after `venue` when it's set —
 * appending it too here would double it up.
 *
 * Not filtered into the card by default — this is purely what the admin
 * checklist offers. See ig_today_films() for where a day's selections
 * actually get merged in.
 */
function ig_alamo_films($conn, $date = null) {
    $start = $date ?? strtotime('today');
    $end   = strtotime('+1 day', $start) - 1;
    $films = fetch_all_screenings($conn, $start, $end, false);
    $films = array_values(array_filter($films, fn($f) => ($f['venue'] ?? '') === IG_ALAMO_VENUE));
    $films = ctx_enrich($films);
    foreach ($films as &$f) {
        if (!empty($f['display_title'])) $f['title'] = $f['display_title'];
    }
    unset($f);

    $locationsByKey = $formatsByKey = [];
    foreach ($films as $f) {
        $locationsByKey[ig_alamo_key($f)][$f['location']] = true;
        $formatsByKey[ig_alamo_key($f)][$f['format'] ?? ''] = true;
    }

    $grouped = ig_group_showtimes($films, 'ig_alamo_key');
    foreach ($grouped as &$g) {
        $locs = array_keys($locationsByKey[ig_alamo_key($g)] ?? []);
        $g['venue']    = (count($locs) === 1 && $locs[0] !== '') ? 'Alamo ' . $locs[0] : IG_ALAMO_VENUE;
        $g['location'] = null;
        if (count($formatsByKey[ig_alamo_key($g)] ?? []) > 1) $g['format'] = null;   // some showings on film and some not: no one tag is true of the row
    }
    unset($g);

    return $grouped;
}

// Alamo's checklist identity — title only, deliberately coarser than
// ig_film_key() (title+venue+location), since every Alamo location is
// meant to collapse into the same checkbox rather than getting one each.
// A new release showing on film is an entry of its own, so the 70mm run of a
// title never swallows a special screening of it the same day.
function ig_alamo_key(array $film) {
    return mb_strtolower(trim($film['title'])) . (!empty($film['first_run']) ? '|' . $film['format'] : '');
}

// Same identity a film has for grouping repeat showtimes and for the
// On the Carousel checkboxes — title+venue+location, already unique enough
// within one day's window that nothing else is needed.
function ig_film_key(array $film) {
    return mb_strtolower(trim($film['title'])) . '|' . $film['venue'] . '|' . ($film['location'] ?? '');
}

// "A:B", "A : B" and "A:  B" all become "A: B", and runs of spaces collapse to one. Only a colon
// that is followed by a letter is touched, so a time or a ratio in a title ("9:30", "16:9") is
// left alone.
function ig_tidy_title($title) {
    $title = preg_replace('/(?<=[\p{L}\p{N}\)\]!?\'"])\s*:\s*(?=\p{L})/u', ': ', (string) $title);
    return trim(preg_replace('/\s{2,}/u', ' ', $title));
}

/**
 * A film playing twice in one day at the same venue (a scraper row per
 * showing, since the AFS parser fix) is one listing here, not two — one
 * poster, one row, one spotlight page, with every time on it. Same title,
 * same venue, same location (already same day — ig_today_films() only ever
 * fetches one day) collapse into a single entry carrying a `timestamps`
 * array; every other field is kept from whichever showing was seen first,
 * since it comes from the same TMDB lookup either way.
 *
 * $keyFn defaults to ig_film_key() (title+venue+location) but takes
 * ig_alamo_key() (title only) too, for folding every Alamo location into
 * one row instead of one per location.
 */
function ig_group_showtimes(array $films, $keyFn = 'ig_film_key') {
    $groups = [];
    foreach ($films as $film) {
        // A venue sometimes types one event's title two ways across its showings — "MIASMA:THE VHS
        // TOUR" and "MIASMA: THE VHS TOUR" — which would make two rows of one screening. Tidy the
        // spacing around colons (and runs of spaces) first; a title already written with ": "
        // comes out unchanged, so every other key and title is as it was.
        $film['title'] = ig_tidy_title($film['title']);
        $key = $keyFn($film);
        if (isset($groups[$key])) {
            $groups[$key]['timestamps'][] = $film['timestamp'];
        } else {
            $film['timestamps'] = [$film['timestamp']];
            $groups[$key] = $film;
        }
    }

    $out = [];
    foreach ($groups as $g) {
        // Folding several Alamo locations together can carry in the same
        // showtime twice (two cinemas running the same 7:00 print) — a
        // plain ig_film_key() grouping never hits this since one venue+
        // location doesn't repeat a showing, but it costs nothing to guard
        // here for both.
        $g['timestamps'] = array_values(array_unique($g['timestamps']));
        sort($g['timestamps']);
        $out[] = $g;
    }
    usort($out, fn($a, $b) => min($a['timestamps']) <=> min($b['timestamps']));
    return $out;
}

// "7:00 PM" for one showing, "7:00 PM & 9:30 PM" for two, an Oxford-joined
// list for more than that — every card/caption line that shows a time reads
// off this instead of the single `timestamp` field once ig_today_films()
// has grouped same-day repeats together.
function ig_format_times(array $timestamps) {
    sort($timestamps);
    $times = array_map(fn($t) => date('g:i A', $t), $timestamps);
    if (count($times) === 1) return $times[0];
    $last = array_pop($times);
    return implode(', ', $times) . ' & ' . $last;
}

// The same, saying AM and PM only where it changes: "11:30 AM, 3:15, 7:00 & 10:30 PM".
function ig_format_times_short(array $timestamps) {
    sort($timestamps);
    $n = count($timestamps); $times = [];
    foreach (array_values($timestamps) as $i => $t) {
        $same = $i < $n - 1 && date('A', $t) === date('A', array_values($timestamps)[$i + 1]);
        $times[] = date($same ? 'g:i' : 'g:i A', $t);
    }
    $last = array_pop($times);
    return $times ? implode(', ', $times) . ' & ' . $last : $last;
}

// ── Image ────────────────────────────────────────────────────────────────

function ig_hex($im, $hex) {
    $hex = ltrim($hex, '#');
    return imagecolorallocate(
        $im,
        hexdec(substr($hex, 0, 2)),
        hexdec(substr($hex, 2, 2)),
        hexdec(substr($hex, 4, 2))
    );
}

// Trims $text until it fits $maxWidth at $size, appending an ellipsis.
function ig_fit_text($text, $font, $size, $maxWidth) {
    $bbox = imagettfbbox($size, 0, $font, $text);
    if ($bbox[2] - $bbox[0] <= $maxWidth) return $text;
    while (mb_strlen($text) > 1) {
        $text = mb_substr($text, 0, -1);
        $bbox = imagettfbbox($size, 0, $font, $text . '…');
        if ($bbox[2] - $bbox[0] <= $maxWidth) return $text . '…';
    }
    return $text;
}

// The compact "w/ Org" form of ctx_billing()'s "Presented with/by Org" —
// for tight spaces (right next to a row title) where the full phrase
// doesn't fit. Live-score billing has no compact form and returns null;
// it's spelled out in full elsewhere (the spotlight page) instead.
function ig_presented_with($billing) {
    if ($billing && preg_match('/^Presented (?:with|by) (.+)$/i', $billing, $m)) {
        return 'w/ ' . trim($m[1]);
    }
    return null;
}

// A pill — rectangle with semicircular ends — for the wordmark chip and
// showtime pills. Carries its own weak drop shadow (an offset, low-alpha
// copy of the same shape, drawn first) so it reads as
// sitting slightly above whatever it's on — hero photo, paper, or marquee's
// black — rather than flat against it. GD has no blur filter worth reaching
// for here, so this is the shadow: a soft edge would need compositing onto
// a separate canvas first, more than a "weak" shadow calls for.
function ig_pill($im, $x1, $y1, $x2, $y2, $color) {
    $r = (int) round(($y2 - $y1) / 2);

    $shadow = imagecolorallocatealpha($im, 0, 0, 0, 105);
    $dx = 3;
    $dy = 4;
    imagefilledrectangle($im, $x1 + $r + $dx, $y1 + $dy, $x2 - $r + $dx, $y2 + $dy, $shadow);
    imagefilledellipse($im, $x1 + $r + $dx, $y1 + $r + $dy, $r * 2, $r * 2, $shadow);
    imagefilledellipse($im, $x2 - $r + $dx, $y1 + $r + $dy, $r * 2, $r * 2, $shadow);

    imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $color);
    imagefilledellipse($im, $x1 + $r, $y1 + $r, $r * 2, $r * 2, $color);
    imagefilledellipse($im, $x2 - $r, $y1 + $r, $r * 2, $r * 2, $color);
}

// The print format worth calling out — a real 16mm, 35mm or 70mm print — as "35MM"
// etc., or null. The scrapers only ever record a format when there is something to
// say (DCP, the ordinary digital case, is deliberately never captured), so anything
// here is a print.
function ig_print_format(array $film) {
    $f = strtolower(str_replace(' ', '', (string) ($film['format'] ?? '')));
    return preg_match('/^(16|35|70)mm$/', $f) ? strtoupper($f) : null;
}

// The tag for a print, the same in every theme: a solid brick-red block with white
// text and slightly squared-off corners, no shadow. Drawn at ($x, $yTop), $h tall;
// returns its right edge.
const IG_PRINT_TAG_RED = '#A8372C';

function ig_format_tag($im, $x, $yTop, $h, $text, $font = IG_FONT_BODY) {
    $size = max(10, (int) round($h * 0.5));
    $box  = imagettfbbox($size, 0, $font, $text);
    $padX = (int) round($h * 0.42);
    $x1 = (int) round($x); $y1 = (int) round($yTop);
    $x2 = (int) round($x + ($box[2] - $box[0]) + 2 * $padX); $y2 = (int) round($yTop + $h);
    $red = ig_hex($im, IG_PRINT_TAG_RED);
    $r = max(2, (int) round($h * 0.16));
    imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $red);
    imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $red);
    foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
        imagefilledellipse($im, $cx, $cy, $r * 2, $r * 2, $red);
    }
    imagettftext($im, $size, 0, (int) round($x1 + $padX - $box[0]), (int) round($y1 + $h / 2 + $size * 0.36), imagecolorallocate($im, 255, 255, 255), $font, $text);
    return $x2;
}

// The width ig_format_tag() will draw $text at, for a tag $h tall.
function ig_format_tag_width($h, $text, $font = IG_FONT_BODY) {
    $box = imagettfbbox(max(10, (int) round($h * 0.5)), 0, $font, $text);
    return ($box[2] - $box[0]) + 2 * (int) round($h * 0.42);
}

// The tag sits just after a film's title, and is sized to it: $titleSize is the title's
// font size, so a small list-row title gets a small tag and a spotlight's large one a big one.
function ig_print_tag_h($titleSize) { return max(22, (int) round($titleSize * 0.8)); }

// How much width to take off a title's allowance to leave room for its tag (0 if the
// film is not on a print).
function ig_print_tag_reserve(array $film, $titleSize) {
    $fmt = ig_print_format($film);
    return $fmt ? ig_format_tag_width(ig_print_tag_h($titleSize), $fmt) + 16 : 0;
}

// Draws the tag after $text (the title line just drawn at $x, with its baseline at
// $baseline). $align 'middle' centres it on the capitals (list rows); 'top' hangs it from
// their top edge (spotlights, where the title is large). Returns the tag's right edge, or
// null if the film is not on a print.
function ig_format_tag_title($im, array $film, $x, $baseline, $titleSize, $text, $font, $align = 'middle') {
    $fmt = ig_print_format($film);
    if (!$fmt) return null;
    $box = imagettfbbox($titleSize, 0, $font, $text);
    $h   = ig_print_tag_h($titleSize);
    if ($align === 'top') {
        $cap  = imagettfbbox($titleSize, 0, $font, 'H');
        $yTop = $baseline + $cap[7];          // $cap[7] is the (negative) height of a capital
    } else {
        $yTop = $baseline - $titleSize * 0.36 - $h / 2;
    }
    return ig_format_tag($im, $x + ($box[2] - $box[0]) + 16, $yTop, $h, $fmt);
}

// A drawn arrow — shaft plus a filled triangular head — rather than a "→"
// glyph, since nothing guarantees an arrow character is in either font, so
// it's drawn instead of trusted to render. Runs from $x1 to $x2 at height $y.
function ig_draw_arrow($im, $x1, $y, $x2, $color, $thickness = 3, $headSize = 9) {
    imagesetthickness($im, $thickness);
    imageline($im, (int) $x1, (int) $y, (int) ($x2 - $headSize), (int) $y, $color);
    imagesetthickness($im, 1);
    imagefilledpolygon($im, [
        $x2, $y,
        $x2 - $headSize, $y - $headSize,
        $x2 - $headSize, $y + $headSize,
    ], $color);
}

// A soft halo behind crisp text — eight low-alpha copies at a small radius,
// then the real text on top. GD has no blur to reach for, so this is the
// glow: cheap, and convincing at the sizes these cards render at.
function ig_neon_text($im, $size, $x, $y, $font, $text, $color, $glowColor) {
    foreach ([[-2, 0], [2, 0], [0, -2], [0, 2], [-2, -2], [2, 2], [-2, 2], [2, -2]] as [$dx, $dy]) {
        imagettftext($im, $size, 0, $x + $dx, $y + $dy, $glowColor, $font, $text);
    }
    imagettftext($im, $size, 0, $x, $y, $color, $font, $text);
}

// A glowing rectangle frame — a thick low-alpha outline, then a thin bright
// one on top — the CRT-screen-edge equivalent of Marquee's bulb border.
function ig_neon_border($im, $x1, $y1, $x2, $y2, $glowColor, $lineColor) {
    imagesetthickness($im, 10);
    imagerectangle($im, $x1, $y1, $x2, $y2, $glowColor);
    imagesetthickness($im, 2);
    imagerectangle($im, $x1, $y1, $x2, $y2, $lineColor);
    imagesetthickness($im, 1);
}

// ── October's neon accents ───────────────────────────────────────────────────
// Glowing tubes for the Neon theme's Halloween look: each stroke is a wide dim
// halo, a narrower brighter one, then the coloured tube itself with a hotter
// core — the same low-alpha-then-crisp idea as ig_neon_text(), for shapes.
// $pts is a list of [x, y]; $closed joins the last point back to the first.
//
// $level (0..1) dims the whole tube — the halo thins and the colour sinks
// toward the card's background — which is how the animated version makes
// tubes flicker and fade; 1, the default, is the still.
function ig_neon_tube($im, array $pts, array $rgb, $closed = false, $core = 3, $level = 1.0) {
    $n = count($pts);
    $haloA = fn($a) => $a;
    if ($level < 1.0) {
        $level = max(0.0, $level);
        if ($level < 0.03) return;
        $bgc = [0x15, 0x08, 0x29];
        $rgb = [(int) round($bgc[0] + ($rgb[0] - $bgc[0]) * $level), (int) round($bgc[1] + ($rgb[1] - $bgc[1]) * $level), (int) round($bgc[2] + ($rgb[2] - $bgc[2]) * $level)];
        $haloA = fn($a) => (int) round(127 - (127 - $a) * $level);
    }
    $draw = function ($color) use ($im, $pts, $n, $closed) {
        for ($i = 0; $i < $n - 1; $i++) imageline($im, (int) round($pts[$i][0]), (int) round($pts[$i][1]), (int) round($pts[$i + 1][0]), (int) round($pts[$i + 1][1]), $color);
        if ($closed) imageline($im, (int) round($pts[$n - 1][0]), (int) round($pts[$n - 1][1]), (int) round($pts[0][0]), (int) round($pts[0][1]), $color);
    };
    foreach ([[14, 118, $rgb], [8, 100, $rgb], [$core + 1, 40, $rgb]] as [$th, $a, $c]) {
        imagesetthickness($im, $th);
        $draw(imagecolorallocatealpha($im, $c[0], $c[1], $c[2], $haloA($a)));
    }
    imagesetthickness($im, max(1, $core - 1));
    $draw(imagecolorallocate($im, min(255, $rgb[0] + 70), min(255, $rgb[1] + 70), min(255, $rgb[2] + 70)));
    imagesetthickness($im, 1);
}

// Points along an elliptical arc ($a0..$a1 degrees, 0 = right, clockwise on
// screen) — the building block for rounded tube shapes.
function ig_neon_arc($cx, $cy, $rx, $ry, $a0 = 0, $a1 = 360, $steps = 32) {
    $pts = [];
    for ($i = 0; $i <= $steps; $i++) {
        $a = deg2rad($a0 + ($a1 - $a0) * $i / $steps);
        $pts[] = [$cx + $rx * cos($a), $cy + $ry * sin($a)];
    }
    return $pts;
}

// A skull in violet tube with pink eyes and nose and cyan teeth, $r px from
// its centre to the edge of the cranium.
//
// Animated, $st = ['outline' => 0..1, 'eyes' => 0..1] dims the cranium and the
// eyes/nose independently; null is the still.
function ig_neon_skull($im, $cx, $cy, $r, $st = null) {
    $lo = $st['outline'] ?? 1.0; $le = $st['eyes'] ?? 1.0;
    $violet = [170, 110, 255]; $pink = [255, 46, 154]; $cyan = [45, 226, 230];
    $outline = ig_neon_arc($cx, $cy - 0.1 * $r, 0.7 * $r, 0.72 * $r, 150, 390, 32);
    array_push($outline,
        [$cx + 0.42 * $r, $cy + 0.55 * $r], [$cx + 0.42 * $r, $cy + 0.9 * $r],
        [$cx - 0.42 * $r, $cy + 0.9 * $r],  [$cx - 0.42 * $r, $cy + 0.55 * $r]);
    $k = $r / 68;   // stroke weights were drawn for r=68; smaller skulls get lighter tubes
    $t4 = max(2, (int) round(4 * $k)); $t3 = max(2, (int) round(3 * $k)); $t2 = max(1, (int) round(2 * $k));
    ig_neon_tube($im, $outline, $violet, true, $t4, $lo);
    foreach ([-1, 1] as $m) {
        ig_neon_tube($im, ig_neon_arc($cx + $m * 0.28 * $r, $cy - 0.05 * $r, 0.2 * $r, 0.22 * $r, 0, 360, 20), $pink, true, $t3, $le);
    }
    ig_neon_tube($im, [[$cx, $cy + 0.2 * $r], [$cx - 0.09 * $r, $cy + 0.4 * $r], [$cx + 0.09 * $r, $cy + 0.4 * $r]], $pink, true, $t3, $le);
    foreach ([-0.2, 0.0, 0.2] as $dx) {
        ig_neon_tube($im, [[$cx + $dx * $r, $cy + 0.62 * $r], [$cx + $dx * $r, $cy + 0.9 * $r]], $cyan, false, $t2, $lo);
    }
}

// "CINEMA TEXAS" with its E burnt out: the title drawn a letter at a time, the
// E an unlit plum tube with no glow, the M beside it sagging to half
// brightness, and a few sparks jumping off the dead tube. Drawn exactly where
// the plain title sits ($x, $baseline) so nothing around it shifts. Letter
// positions come from the width of everything before each letter.
//
// Animated, $st = ['e' => 0..1, 'm' => 0..1, 'spark' => 0..1, 'seed' => int]
// says how lit the E is (0 dead, 1 full neon), how bright the M is, how
// hard the sparks are firing, and which way they jump; null is the still.
function ig_neon_dying_title($im, $size, $x, $baseline, $font, $pink, $pinkGlow, $st = null) {
    $text = 'CINEMA TEXAS';
    $dead = ig_hex($im, '#5B1B48');
    $dim  = imagecolorallocatealpha($im, 0xFF, 0x2E, 0x9A, 58);
    $span = function ($s) use ($size, $font) { $b = imagettfbbox($size, 0, $font, $s . 'l'); $l = imagettfbbox($size, 0, $font, 'l'); return $b[2] - $l[2]; };
    $eX = $x;
    for ($i = 0; $i < strlen($text); $i++) {
        $ch = $text[$i];
        $px = $x + ($i === 0 ? 0 : $span(substr($text, 0, $i)));
        if ($i === 3) {       // CINEMA's E, not TEXAS's
            $eX = $px;
            $e = $st['e'] ?? 0.0;
            if ($e <= 0.0) {
                imagettftext($im, $size, 0, $px, $baseline, $dead, $font, $ch);
            } else {
                // Lit: blend from the dead plum up to the full pink, and only
                // once it is mostly up does it throw a glow.
                $dr = ($dead >> 16) & 255; $dg = ($dead >> 8) & 255; $db = $dead & 255;
                $lit = imagecolorallocate($im, (int) round($dr + (0xFF - $dr) * $e), (int) round($dg + (0x2E - $dg) * $e), (int) round($db + (0x9A - $db) * $e));
                if ($e >= 0.5) ig_neon_text($im, $size, $px, $baseline, $font, $ch, $lit, imagecolorallocatealpha($im, 0xFF, 0x2E, 0x9A, (int) round(127 - 27 * $e)));
                else           imagettftext($im, $size, 0, $px, $baseline, $lit, $font, $ch);
            }
        }
        elseif ($ch === 'M') {
            $mc = isset($st['m']) ? imagecolorallocatealpha($im, 0xFF, 0x2E, 0x9A, (int) round(127 - 127 * min(1.0, max(0.0, $st['m'])))) : $dim;
            if (isset($st['m']) && $st['m'] > 0.9) ig_neon_text($im, $size, $px, $baseline, $font, $ch, $pink, $pinkGlow);
            else                                   imagettftext($im, $size, 0, $px, $baseline, $mc, $font, $ch);
        }
        else                  ig_neon_text($im, $size, $px, $baseline, $font, $ch, $pink, $pinkGlow);
    }
    // Sparks: short bright strokes jumping off the top of the E.
    $spark = imagecolorallocate($im, 255, 214, 100);
    $hot   = imagecolorallocatealpha($im, 255, 180, 60, 90);
    $k = $size / 34;
    $level = $st['spark'] ?? 1.0;
    $seed  = $st['seed'] ?? 0;
    foreach ([[10, -26, -10, -48], [18, -26, 30, -44], [14, -28, 14, -54], [24, -22, 44, -30]] as $si => [$x1, $y1, $x2, $y2]) {
        if ($level <= 0.0) break;
        if ($st !== null) {
            // Each frame the sparks jump a little differently, and a weak
            // burst drops the outer ones.
            if ($si >= 2 && $level < 0.75) continue;
            $x2 += (int) round(9 * sin($seed * 2.31 + $si * 1.7));
            $y2 += (int) round(7 * sin($seed * 1.37 + $si * 2.9));
            $scale = $k * (0.55 + 0.45 * $level);
        } else $scale = $k;
        [$x1, $y1, $x2, $y2] = [(int) round($eX + $x1 * $scale), (int) round($baseline + $y1 * $scale), (int) round($eX + $x2 * $scale), (int) round($baseline + $y2 * $scale)];
        imagesetthickness($im, 6); imageline($im, $x1, $y1, $x2, $y2, $hot);
        imagesetthickness($im, 2); imageline($im, $x1, $y1, $x2, $y2, $spark);
    }
    imagesetthickness($im, 1);
}

// A little graveyard along the ground, in tube: a ground line, four stones
// (rounded RIP slab, cross, tall arch, a slab leaning the other way) and a few
// grass tufts. $x0..$x1 is the span, $base the ground's y.
//
// Animated ($anim = ['frame', 'frames', ...]): the cross flickers once in a
// while, and a small ghost rises out of the RIP slab, sways its way up the
// right-hand side of the card (clear of the skull and, mostly, of the list
// text) and out through the top edge. It is off-screen for the loop's first
// and last stretch, so the loop closes on an empty graveyard.
function ig_neon_tombstones($im, $x0, $x1, $base, $anim = null) {
    $crossLevel = 1.0; $ghost = null;
    if ($anim !== null) {
        $f = $anim['frame'] % IG_ANIM_FRAMES;
        if (in_array($f, [40, 41, 44], true)) $crossLevel = 0.15;
        elseif (in_array($f, [42, 45], true)) $crossLevel = 0.6;
        // The ghost's single journey spans the whole video, not one cycle.
        $gp = ($anim['frame'] / $anim['frames'] - 0.03) / 0.895;
        if ($gp > 0 && $gp < 1) {
            // Fades in as it leaves the slab, then climbs steadily until it is
            // past the top edge (centre at -40, so the whole ghost and its
            // glow are clear of the frame by the time it stops being drawn).
            $ghost = [$x0 + 150 + 14 * sin(2 * M_PI * 10 * $gp), ($base - 96) - (($base - 96) + 40) * $gp, min(1.0, $gp / 0.08) * 0.9];
        }
    }
    $pink = [255, 46, 154]; $violet = [170, 110, 255]; $cyan = [45, 226, 230]; $green = [120, 255, 90];
    ig_neon_tube($im, [[$x0, $base], [$x1, $base]], $violet, false, 2);
    $slab = function ($cx, $w, $h, $color, $lean = 0) use ($im, $base) {
        $half = $w / 2;
        $pts = [[$cx - $half, $base]];
        foreach (ig_neon_arc($cx, $base - $h + $half, $half, $half, 180, 360, 14) as $p) $pts[] = $p;
        $pts[] = [$cx + $half, $base];
        if ($lean) foreach ($pts as &$p) $p[0] += $lean * ($base - $p[1]) / $h;
        unset($p);
        ig_neon_tube($im, $pts, $color, false, 3);
    };
    $slab($x0 + 150, 66, 84, $pink);
    $slab($x0 + 40,  44, 50, $cyan, -8);
    $slab($x0 + 262, 40, 76, $violet);
    // Cross.
    $cxm = $x0 + 214;
    ig_neon_tube($im, [[$cxm, $base], [$cxm, $base - 62]], $cyan, false, 3, $crossLevel);
    ig_neon_tube($im, [[$cxm - 17, $base - 44], [$cxm + 17, $base - 44]], $cyan, false, 3, $crossLevel);
    // Grass.
    foreach ([$x0 + 92, $x0 + 188, $x0 + 300] as $gx) {
        foreach ([[-7, -11], [0, -15], [7, -11]] as [$dx, $dy]) ig_neon_tube($im, [[$gx, $base], [$gx + $dx, $base + $dy]], $green, false, 2);
    }
    // R.I.P. on the big slab.
    $rip = imagecolorallocatealpha($im, 255, 46, 154, 100);
    ig_neon_text($im, 15, $x0 + 150 - 17, $base - 40, IG_FONT_NEON_TITLE, 'RIP', ig_hex($im, '#FF7FC4'), $rip);
    if ($ghost) ig_neon_ghost($im, $ghost[0], $ghost[1], 20, $ghost[2]);
}

// A small cyan ghost, pink-eyed, $r px across its dome, drawn at $level.
function ig_neon_ghost($im, $cx, $cy, $r, $level = 1.0) {
    $cyan = [45, 226, 230]; $pink = [255, 46, 154];
    $pts = ig_neon_arc($cx, $cy - 0.2 * $r, 0.62 * $r, 0.7 * $r, 180, 360, 20);
    $pts[] = [$cx + 0.62 * $r, $cy + 0.7 * $r];
    for ($i = 1; $i <= 6; $i++) $pts[] = [$cx + 0.62 * $r - 1.24 * $r * $i / 6, $cy + 0.7 * $r + ($i % 2 === 0 ? 0 : 0.28 * $r)];
    ig_neon_tube($im, $pts, $cyan, true, 2, $level);
    foreach ([-1, 1] as $m) ig_neon_tube($im, ig_neon_arc($cx + $m * 0.24 * $r, $cy - 0.28 * $r, 0.08 * $r, 0.13 * $r, 0, 360, 10), $pink, true, 2, $level);
    ig_neon_tube($im, ig_neon_arc($cx, $cy + 0.12 * $r, 0.1 * $r, 0.14 * $r, 0, 360, 10), $pink, true, 2, $level);
}

// ── October's newsprint accents ──────────────────────────────────────────────
// Kept to the page's own two inks (black and the brick red) and its own
// vocabulary: a halftone moon, engraved clouds, a classifieds box.

// An engraved cloud: a puffy outline in ink, painted opaque so it covers
// whatever it floats in front of, with ink hatching across its underside that
// gets closer together toward the bottom. ($cx, $cy) is its centre, $s its
// scale (1 is about 100 px wide).
function ig_news_cloud($im, $cx, $cy, $s, $ink, $paper) {
    $puffs = [[-34, 9, 15], [-15, -2, 21], [12, -6, 23], [36, 6, 17], [2, 10, 20]];
    foreach ($puffs as [$dx, $dy, $r]) imagefilledellipse($im, (int) round($cx + $dx * $s), (int) round($cy + $dy * $s), (int) round(2 * ($r * $s + 2)), (int) round(2 * ($r * $s + 2)), $ink);
    foreach ($puffs as [$dx, $dy, $r]) imagefilledellipse($im, (int) round($cx + $dx * $s), (int) round($cy + $dy * $s), (int) round(2 * $r * $s), (int) round(2 * $r * $s), $paper);
    $inside = function ($x, $y) use ($puffs, $cx, $cy, $s) {
        foreach ($puffs as [$dx, $dy, $r]) if (hypot($x - ($cx + $dx * $s), $y - ($cy + $dy * $s)) < $r * $s - 3) return true;
        return false;
    };
    $y = $cy + 8 * $s; $gap = 6 * $s;
    while ($y < $cy + 30 * $s) {
        $runStart = null;
        for ($x = (int) round($cx - 60 * $s); $x <= (int) round($cx + 60 * $s); $x++) {
            $in = $inside($x, $y);
            if ($in && $runStart === null) $runStart = $x;
            if ((!$in || $x === (int) round($cx + 60 * $s)) && $runStart !== null) { imageline($im, $runStart + 2, (int) round($y), $x - 3, (int) round($y), $ink); $runStart = null; }
        }
        $y += $gap; $gap = max(2.5 * $s, $gap - 1.1 * $s);
    }
}

// A halftone-engraved moon: a staggered grid of dots whose size follows the
// shading — bare paper on the lit (left) side, heavy dots in the shadow and
// toward the rim — with a few cratered patches, and a thin outline.
function ig_halftone_moon($im, $cx, $cy, $r, $ink) {
    $g = 9;
    for ($y = -$r; $y <= $r; $y += $g) {
        for ($x = -$r; $x <= $r; $x += $g) {
            $xo = $x + (((int) ($y / $g)) % 2 ? $g / 2 : 0);
            $d = sqrt($xo * $xo + $y * $y);
            if ($d > $r - 1) continue;
            $shade = 0.12 + 0.88 * pow(($xo + $r) / (2 * $r), 1.3) + 0.25 * pow($d / $r, 4);
            $dot = max(0.0, min(1.0, $shade)) * 4.4;
            foreach ([[-0.35, -0.25, 0.22], [0.1, 0.35, 0.18], [-0.1, -0.5, 0.12]] as [$ox, $oy, $orr]) {
                if (hypot($xo - $ox * $r, $y - $oy * $r) < $orr * $r) $dot *= 0.55;
            }
            if ($dot > 0.6) imagefilledellipse($im, (int) ($cx + $xo), (int) ($cy + $y), (int) round($dot * 2), (int) round($dot * 2), $ink);
        }
    }
    imageellipse($im, $cx, $cy, 2 * $r, 2 * $r, $ink);
}

// The classifieds' three ads, three short lines each (the first line opens
// with a category that is set in red), which the list page cycles through.
function ig_news_ads() {
    return [
        ['MISSING: projectionist. Last', 'seen entering the booth. The', 'film is still running.'],
        ['FOR SALE: haunted theatre', 'seats, row F. Sold as-is.', 'They talk during previews.'],
        ['NOTICE: will the person', 'screaming in row C please', 'keep it down? — Management'],
    ];
}

// The little classifieds box: an ink title bar, then a few lines of ad. $ads is
// a list of 3-line ads; the still shows the first. Animated, the ads cycle like
// a reel being advanced a frame at a time: the video is split evenly among the
// ads, and at the end of each one's share it rolls up and out as the next
// rolls up from below (a six-frame, smoothstepped slip); the last rolls into
// the first at the loop's wrap so the cycle closes. Drawn with the clip set to the ad window
// so a rolling ad is cut off at the box edge.
function ig_news_classifieds($im, $x1, $y1, $x2, $y2, $ink, $red, $paper, array $ads, $anim = null) {
    imagerectangle($im, $x1, $y1, $x2, $y2, $ink);
    imagefilledrectangle($im, $x1, $y1, $x2, $y1 + 22, $ink);
    imagettftext($im, 11, 0, $x1 + 10, $y1 + 16, $paper, IG_FONT_BODY, 'CLASSIFIEDS');

    $cur = 0; $next = 0; $p = 0.0;
    if ($anim !== null) {
        $n = count($ads);
        $f = $anim['frame'] % $anim['frames'];
        $per = $anim['frames'] / $n;
        $cur = (int) floor($f / $per);
        $phase = $f - $cur * $per;
        $roll = 6;
        if ($phase >= $per - $roll) {
            $p = ig_ease(($phase - ($per - $roll) + 1) / $roll);
            $next = ($cur + 1) % $n;
        }
    }

    $winTop = $y1 + 24; $winH = $y2 - $winTop - 1;
    imagesetclip($im, $x1 + 1, $winTop, $x2 - 1, $y2 - 1);
    foreach ($p > 0 ? [[$cur, -$p * $winH], [$next, (1 - $p) * $winH]] : [[$cur, 0]] as [$ai, $dy]) {
        $y = $y1 + 46 + (int) round($dy);
        foreach ($ads[$ai] as $li => $line) {
            // The first line opens with the ad's category ("FOR SALE:"), which
            // alone is in red, like a classified's headline word.
            $colon = $li === 0 ? strpos($line, ':') : false;
            if ($colon !== false) {
                $label = substr($line, 0, $colon + 1);
                $lw = imagettfbbox(15, 0, IG_FONT_BODY, $label . 'l')[2] - imagettfbbox(15, 0, IG_FONT_BODY, 'l')[2];
                imagettftext($im, 15, 0, $x1 + 10, $y, $red, IG_FONT_BODY, $label);
                imagettftext($im, 15, 0, $x1 + 10 + $lw, $y, $ink, IG_FONT_BODY, substr($line, $colon + 1));
            } else {
                imagettftext($im, 15, 0, $x1 + 10, $y, $ink, IG_FONT_BODY, $line);
            }
            $y += 21;
        }
    }
    imagesetclip($im, 0, 0, imagesx($im) - 1, imagesy($im) - 1);
}

// ── October's darkroom accents ───────────────────────────────────────────────
// Spirit photography, in the safelight's one warm family: a print with
// something developing in it, eyes watching from the film's sprocket holes,
// and a strip of film with something approaching frame by frame.

// A cream ghost standing on $by at scale $s (about 44*$s tall), with dark eyes.
function ig_ghost_shape($im, $cx, $by, $s, $col, $eye) {
    $h = 44 * $s; $w = 34 * $s; $r = $w / 2; $top = $by - $h; $pts = [];
    for ($a = 180; $a <= 360; $a += 15) { $pts[] = (int) round($cx + $r * cos(deg2rad($a))); $pts[] = (int) round($top + $r + $r * sin(deg2rad($a))); }
    $pts[] = (int) round($cx + $r); $pts[] = (int) round($by);
    for ($i = 1; $i <= 8; $i++) { $pts[] = (int) round($cx + $r - $w * $i / 8); $pts[] = (int) round($by - ($i % 2 ? 0 : 5 * $s)); }
    imagefilledpolygon($im, $pts, $col);
    foreach ([-0.2, 0.2] as $dx) imagefilledellipse($im, (int) round($cx + $dx * $w), (int) round($top + $r + $s), (int) round(5 * $s + 1), (int) round(8 * $s + 1), $eye);
    imagefilledellipse($im, (int) $cx, (int) round($top + $r + 12 * $s), (int) round(5 * $s + 1), (int) round(7 * $s + 1), $eye);
}

// A print lying at $angle degrees with a ghost showing in it. $develop (0..1)
// is how far the image has come up in the developer: 0 is a blank, warmly lit
// print, 1 the ghost in full (the still). Instant film comes out of the camera
// as a milky white cloud that slowly clears, the picture showing through it
// first as faint outlines: $milk (0..1) is how much of that cloud is still
// over the image, and $flash (0..1) is a burst of white light round the print
// at the instant it is taken. All zero (the still) leaves the finished print.
//
// $subject says what is in the picture ('scream', the still, 'sonofman',
// 'psycho' or 'gothic' — each a famous picture or film with one of the October
// characters in the lead; 'ghost', 'cat', 'pumpkin' and 'cinema' are the plain
// originals) and $caption is what is written under it.
function ig_darkroom_print($im, $cx, $cy, $angle, $develop = 1.0, $milk = 0.0, $flash = 0.0, $subject = 'scream', $caption = 'booooo') {
    $W = 128; $H = 158;
    if ($flash > 0.02) {
        // Twenty faint rings (about 2% each) so the burst reads as a smooth
        // glow rather than bands, kept inside the header: clear of the date on
        // the left and of the rule underneath.
        imagesetclip($im, (int) $cx - 125, 20, (int) $cx + 135, 258);
        $ring = imagecolorallocatealpha($im, 0xFF, 0xF4, 0xE0, 127 - (int) round(3 * $flash));
        for ($g = 20; $g >= 1; $g--) imagefilledellipse($im, (int) $cx, (int) $cy, 100 + $g * 7, 118 + $g * 8, $ring);
        imagesetclip($im, 0, 0, imagesx($im) - 1, imagesy($im) - 1);
    }
    $S = imagecreatetruecolor($W + 30, $H + 30);
    imagesavealpha($S, true); imagealphablending($S, false);
    $clear = imagecolorallocatealpha($S, 0, 0, 0, 127);
    imagefill($S, 0, 0, $clear); imagealphablending($S, true);
    imagefilledrectangle($S, 15, 15, 15 + $W, 15 + $H, imagecolorallocate($S, 0xE9, 0xDF, 0xCB));
    $ix1 = 15 + 10; $iy1 = 15 + 10; $ix2 = 15 + $W - 10; $iy2 = 15 + $H - 32;
    imagefilledrectangle($S, $ix1, $iy1, $ix2, $iy2, imagecolorallocate($S, 0x1B, 0x12, 0x0C));
    $gx = (int) (($ix1 + $ix2) / 2);
    for ($i = 0; $i < 14; $i++) imagefilledellipse($S, $gx, (int) (($iy1 + $iy2) / 2) + 3, 90 - $i * 5, 100 - $i * 5, imagecolorallocatealpha($S, 0xE0, 0x8A, 0x3E, 118 - $i));
    $gb = $iy2 - 11;
    if ($develop > 0.02 && $subject === 'cat') {
        // A black cat in silhouette against the amber glow: ears, head and
        // shoulders, whiskers, and a pair of lit slit-pupilled eyes that come
        // up last, once the picture is mostly there.
        $a   = (int) round(127 * (1 - $develop));
        $blk = imagecolorallocatealpha($S, 0x0A, 0x07, 0x05, $a);
        imagesetclip($S, $ix1, $iy1, $ix2, $iy2);
        imagefilledellipse($S, $gx, $iy2 + 2, 84, 62, $blk);
        imagefilledellipse($S, $gx, $iy2 - 40, 54, 46, $blk);
        foreach ([-1, 1] as $m) {
            imagefilledpolygon($S, [$gx + $m * 25, $iy2 - 46, $gx + $m * 20, $iy2 - 84, $gx + $m * 4, $iy2 - 60], $blk);
            foreach ([-6, 0, 6] as $wy) imageline($S, $gx + $m * 18, $iy2 - 34 + (int) ($wy / 2), $gx + $m * 50, $iy2 - 38 + $wy, imagecolorallocatealpha($S, 0xE0, 0xA0, 0x60, (int) round(127 - 70 * $develop)));
        }
        $ea = max(0.0, min(1.0, ($develop - 0.55) / 0.45));
        foreach ([-1, 1] as $m) {
            $ex = $gx + $m * 10; $ey = $iy2 - 42;
            if ($ea > 0.02) {
                for ($g = 3; $g >= 1; $g--) imagefilledellipse($S, $ex, $ey, 12 + $g * 6, 9 + $g * 5, imagecolorallocatealpha($S, 0xFF, 0xB8, 0x4A, (int) round(127 - (127 - (116 - $g * 2)) * $ea)));
                imagefilledellipse($S, $ex, $ey, 12, 9, imagecolorallocatealpha($S, 0xFF, 0xC8, 0x5A, (int) round(127 * (1 - $ea))));
                imagefilledellipse($S, $ex, $ey, 2, 9, imagecolorallocatealpha($S, 0x0A, 0x07, 0x05, (int) round(127 * (1 - $ea))));
            }
        }
        imagesetclip($S, 0, 0, imagesx($S) - 1, imagesy($S) - 1);
    } elseif ($develop > 0.02 && $subject === 'scream') {
        // The Scream's setting — Munch's swirling bands of sky in the
        // safelight's ambers and rusts, the bridge, two small figures walking
        // away — with the ordinary little ghost standing where the screamer
        // stood.
        $a  = (int) round(127 * (1 - $develop));
        $fa = max(0.0, min(1.0, ($develop - 0.55) / 0.45));
        ['c' => $c, 'poly' => $poly, 'ell' => $ell, 'line' => $line, 'X' => $X, 'Y' => $Y, 'k' => $k] = ig_dr_tools($S, $ix1, $iy1, $a, 1.25, 56, 58);
        imagesetclip($S, $ix1, $iy1, $ix2, $iy2);
        foreach ([[0, 0x5A, 0x24, 0x18], [8, 0xB3, 0x3B, 0x1E], [17, 0xE0, 0x8A, 0x3E], [26, 0xF2, 0xB0, 0x4A], [35, 0xE0, 0x8A, 0x3E], [44, 0xB3, 0x3B, 0x1E], [52, 0x7A, 0x2A, 0x16], [60, 0x2A, 0x1E, 0x16]] as $bi => [$y0, $r, $g, $b]) {
            $pts = [];
            for ($x = -30; $x <= 140; $x += 4) $pts[] = [$x, $y0 + 4.5 * sin($x / 11.0 + $bi * 1.3)];
            $pts[] = [140, 140]; $pts[] = [-30, 140];
            $poly($pts, $c($r, $g, $b));
        }
        for ($i = 0; $i < 3; $i++) {
            for ($x = -30; $x <= 140; $x += 4) $line($x, 68 + $i * 7 + 2 * sin($x / 7.0 + $i), $x + 4, 68 + $i * 7 + 2 * sin(($x + 4) / 7.0 + $i), $c(0x4A, 0x32, 0x20));
        }
        // the bridge, running up to the right, with its railing
        $dark = $c(0x1A, 0x12, 0x0C);
        $poly([[-30, 98], [140, 53], [140, 67], [-30, 116]], $dark);
        $line(-30, 88, 140, 43, $dark, 2);
        foreach ([-20, -2, 16, 34, 52, 70, 88, 106, 124] as $px) $line($px, 88 - 0.268 * ($px + 30), $px, 98 - 0.268 * ($px + 30), $dark);
        foreach ([86, 94] as $bx) {
            $by = 98 - 0.268 * ($bx + 30);
            $poly([[$bx - 2, $by - 14], [$bx + 2, $by - 14], [$bx + 2.5, $by], [$bx - 2.5, $by]], $dark);
            $ell($bx, $by - 16, 2.3, 2.3, $dark); $poly([[$bx - 4, $by - 17], [$bx + 4, $by - 17], [$bx + 2, $by - 20], [$bx - 2, $by - 20]], $dark);
        }
        // the ghost: the original cute one, standing on the bridge. Its eyes
        // come up last.
        $ghostEye = imagecolorallocatealpha($S, 0x1B, 0x12, 0x0C, (int) round(127 * (1 - $fa)));
        ig_ghost_shape($S, $X(38), $Y(97), 1.15 * $k, $c(0xF0, 0xE6, 0xD8), $ghostEye);
        imagesetclip($S, 0, 0, imagesx($S) - 1, imagesy($S) - 1);
    } elseif ($develop > 0.02 && $subject === 'sonofman') {
        // Magritte's Son of Man, with the pumpkin for the apple: a man in a
        // dark overcoat, red tie and bowler hat before a low wall, a cloudy
        // sky and the sea behind him, a pumpkin hanging where his face
        // should be. Its carved face lights up last.
        $a  = (int) round(127 * (1 - $develop));
        $fa = max(0.0, min(1.0, ($develop - 0.55) / 0.45));
        ['c' => $c, 'poly' => $poly, 'ell' => $ell, 'rect' => $rect, 'line' => $line, 'X' => $X, 'Y' => $Y, 'k' => $k] = ig_dr_tools($S, $ix1, $iy1, $a, 1.25, 54, 60);
        imagesetclip($S, $ix1, $iy1, $ix2, $iy2);
        foreach ([[0, 0x4A, 0x3A, 0x2E], [14, 0x5E, 0x48, 0x34], [28, 0x76, 0x5A, 0x3C], [42, 0x92, 0x70, 0x46], [56, 0xA8, 0x84, 0x52]] as [$y0, $r, $g, $b]) $rect(-40, $y0 - ($y0 === 0 ? 40 : 0), 150, 74, $c($r, $g, $b));
        foreach ([[22, 34, 14, 5], [30, 38, 12, 4], [80, 24, 16, 5], [90, 48, 12, 4], [70, 58, 14, 4]] as [$x, $y, $rx, $ry]) $ell($x, $y, $rx, $ry, $c(0xC8, 0xA8, 0x78, min($a + 40, 127)));
        $rect(-40, 72, 150, 82, $c(0x2A, 0x20, 0x18));
        $rect(-40, 82, 150, 150, $c(0x4A, 0x36, 0x26));
        $line(-40, 82, 150, 82, $c(0x6E, 0x52, 0x38), 2);
        for ($x = -30; $x < 140; $x += 18) $line($x, 83, $x, 150, $c(0x38, 0x28, 0x1C));
        // the man
        $coat = $c(0x0C, 0x09, 0x07);
        $poly([[10, 118], [18, 86], [54, 74], [90, 86], [98, 118]], $coat);
        $poly([[44, 74], [54, 90], [64, 74]], $c(0xE6, 0xDE, 0xCC));
        $poly([[54, 82], [50, 90], [54, 114], [58, 90]], $c(0xB3, 0x3B, 0x1E)); $ell(54, 82.5, 3, 2.4, $c(0xB3, 0x3B, 0x1E));
        $poly([[44, 74], [48, 82], [40, 84]], $coat); $poly([[64, 74], [60, 82], [68, 84]], $coat);
        // the pumpkin where the face should be
        foreach ([[44.5, 56, 14, 17, 0xC8, 0x66, 0x1A], [63.5, 56, 14, 17, 0xC8, 0x66, 0x1A], [54, 56, 15, 18, 0xE0, 0x7A, 0x22]] as [$px, $py, $rx, $ry, $r, $g, $b]) $ell($px, $py, $rx, $ry, $c($r, $g, $b));
        foreach ([44.5, 63.5] as $px) imageellipse($S, $X($px), $Y(56), (int) round(28 * $k), (int) round(34 * $k), $c(0x8A, 0x3A, 0x0C));
        // the bowler hat
        $poly([[40, 40], [68, 40], [66, 22], [54, 17], [42, 22]], $coat); $ell(54, 26, 14.5, 10, $coat);
        $ell(54, 39, 22, 4.2, $coat); $line(40, 36, 68, 36, $c(0x2A, 0x21, 0x18), 2);
        // the leaf, in front of the brim
        $poly([[60, 41], [68, 38], [66, 45]], $c(0x5E, 0x6B, 0x2A)); $line(57, 42, 62, 41, $c(0x5E, 0x6B, 0x2A), 2);
        if ($fa > 0.02) {
            for ($g = 4; $g >= 1; $g--) imagefilledellipse($S, $X(54), $Y(56), (int) round((38 + $g * 6) * $k), (int) round((44 + $g * 6) * $k), imagecolorallocatealpha($S, 0xFF, 0xC0, 0x40, (int) round(127 - (127 - (121 - $g)) * $fa)));
            $lit = imagecolorallocatealpha($S, 0xFF, 0xDC, 0x6A, (int) round(127 * (1 - $fa)));
            foreach ([-1, 1] as $m) $poly([[54 + $m * 14, 52], [54 + $m * 5, 52], [54 + $m * 9.5, 41]], $lit);
            $poly([[51, 58], [57, 58], [54, 53]], $lit);
            $poly([[40, 63], [47, 70], [51, 64], [54, 71], [57, 64], [61, 70], [68, 63]], $lit);
        }
        imagesetclip($S, 0, 0, imagesx($S) - 1, imagesy($S) - 1);
    } elseif ($develop > 0.02 && $subject === 'psycho') {
        // Psycho: the Bates house on its hill under the moon — mansard roof,
        // steep gable, a porch — with a figure standing in the lit upstairs
        // window. The windows and the door light last.
        $a   = (int) round(127 * (1 - $develop));
        $fa  = max(0.0, min(1.0, ($develop - 0.55) / 0.45));
        ['c' => $c, 'poly' => $poly, 'ell' => $ell, 'rect' => $rect, 'line' => $line] = ig_dr_tools($S, $ix1, $iy1, $a);
        imagesetclip($S, $ix1, $iy1, $ix2, $iy2);
        for ($g = 4; $g >= 1; $g--) $ell(26, 24, 15 + $g * 4, 15 + $g * 4, imagecolorallocatealpha($S, 0xFF, 0xE2, 0xA0, (int) round(127 - (127 - (118 - $g)) * $develop)));
        $ell(26, 24, 15, 15, $c(0xF6, 0xE6, 0xB8));
        $blk = $c(0x0A, 0x07, 0x05);
        foreach ([[40, 18, 9], [50, 28, 6]] as [$bx, $by, $bs]) ig_bat_silhouette($S, $ix1 + $bx, $iy1 + $by, $bs, $blk);
        if ($fa > 0.02) {
            for ($g = 4; $g >= 1; $g--) $ell(54, 62, 40 + $g * 9, 50 + $g * 9, imagecolorallocatealpha($S, 0xFF, 0xB8, 0x40, (int) round(127 - (127 - (120 - $g)) * $fa)));
        }
        $poly([[-2, 102], [18, 94], [54, 88], [90, 94], [110, 100], [110, 118], [-2, 118]], $blk);
        $rect(30, 58, 78, 94, $blk);
        $poly([[26, 58], [32, 44], [76, 44], [82, 58]], $blk); $rect(32, 40, 76, 44, $blk);
        $poly([[44, 58], [54, 26], [64, 58]], $blk); $line(54, 26, 54, 17, $blk, 2);
        $poly([[36, 46], [40, 38], [44, 46]], $blk); $poly([[64, 46], [68, 38], [72, 46]], $blk);
        $rect(72, 34, 77, 46, $blk);
        $rect(78, 74, 94, 94, $blk); $poly([[76, 74], [86, 64], [96, 74]], $blk);
        imagesetthickness($S, 2);
        foreach ([[10, 100, 10, 66], [10, 82, 2, 70], [10, 88, 18, 74], [10, 72, 14, 62], [10, 76, 4, 62]] as [$x1, $y1, $x2, $y2]) imageline($S, $ix1 + $x1, $iy1 + $y1, $ix1 + $x2, $iy1 + $y2, $blk);
        imagesetthickness($S, 1);
        if ($fa > 0.02) {
            $lit = imagecolorallocatealpha($S, 0xFF, 0xD8, 0x62, (int) round(127 * (1 - $fa)));
            $rect(49, 42, 59, 58, $lit);                           // the gable window...
            $rect(35, 62, 40, 74, $lit); $rect(68, 62, 73, 74, $lit); $rect(50, 82, 58, 94, $lit); $rect(82, 80, 88, 88, $lit);
            $fig = imagecolorallocatealpha($S, 0x0A, 0x07, 0x05, (int) round(127 * (1 - $fa)));
            $ell(54, 48.5, 2.8, 3.4, $fig); $ell(54, 44.6, 1.7, 1.5, $fig); $poly([[50, 58], [51, 53.5], [57, 53.5], [58, 58]], $fig);  // ...and who is standing in it
        }
        imagesetclip($S, 0, 0, imagesx($S) - 1, imagesy($S) - 1);
    } elseif ($develop > 0.02 && $subject === 'gothic') {
        // American Gothic, with a skeleton for the farmer (and his pitchfork)
        // and a zombie for his daughter, in front of the farmhouse's pointed
        // window. Drawn in a 108 x 116 design space, then zoomed in $k times
        // about ($fx, $fy) so the faces fill the little picture: every point,
        // radius and line weight goes through that. The bodies come up first;
        // the window lights and the zombie's eyes catch last.
        $a  = (int) round(127 * (1 - $develop));
        $fa = max(0.0, min(1.0, ($develop - 0.55) / 0.45));
        $ox = $ix1; $oy = $iy1; $k = 1.45; $fx = 54; $fy = 60;
        $X = fn($x) => (int) round($ox + $fx + ($x - $fx) * $k);
        $Y = fn($y) => (int) round($oy + $fy + ($y - $fy) * $k);
        $c   = fn($r, $g, $b, $al = null) => imagecolorallocatealpha($S, $r, $g, $b, $al ?? $a);
        $poly = function (array $pts, $col) use ($S, $X, $Y) { $o = []; foreach ($pts as [$x, $y]) { $o[] = $X($x); $o[] = $Y($y); } imagefilledpolygon($S, $o, $col); };
        $ell  = fn($x, $y, $rx, $ry, $col) => imagefilledellipse($S, $X($x), $Y($y), (int) round($rx * 2 * $k), (int) round($ry * 2 * $k), $col);
        $rect = fn($x1, $y1, $x2, $y2, $col) => imagefilledrectangle($S, $X($x1), $Y($y1), $X($x2), $Y($y2), $col);
        $line = function ($x1, $y1, $x2, $y2, $col, $t = 1) use ($S, $X, $Y, $k) { imagesetthickness($S, max(1, (int) round($t * $k))); imageline($S, $X($x1), $Y($y1), $X($x2), $Y($y2), $col); imagesetthickness($S, 1); };
        $wall = $c(0x22, 0x17, 0x0E); $plank = $c(0x2C, 0x1E, 0x12); $black = $c(0x0C, 0x09, 0x07);
        $bone = $c(0xF0, 0xE6, 0xD0); $boneSh = $c(0xB8, 0xAC, 0x92); $fork = $c(0xC8, 0xBE, 0xA6);
        $skin = $c(0x8F, 0xA6, 0x7A); $skinD = $c(0x62, 0x7A, 0x52); $hair = $c(0x1E, 0x18, 0x14); $dress = $c(0x1D, 0x18, 0x15);
        $blood = $c(0x6E, 0x1E, 0x1A); $white = $c(0xE6, 0xDE, 0xCC); $trim = $c(0x3A, 0x32, 0x2A);
        imagesetclip($S, $ix1, $iy1, $ix2, $iy2);
        // the farmhouse wall and its pointed window (dark until it lights)
        $rect(4, 8, 104, 116, $wall);
        for ($y = 12; $y < 116; $y += 6) $line(4, $y, 104, $y, $plank);
        $win = [[48, 66], [48, 40], [55, 26], [62, 40], [62, 66]];
        $poly($win, $c(0x3A, 0x2A, 0x1C));
        if ($fa > 0.02) {
            for ($g = 4; $g >= 1; $g--) imagefilledellipse($S, $X(55), $Y(46), (int) round((14 + $g * 9) * $k), (int) round((40 + $g * 9) * $k), imagecolorallocatealpha($S, 0xFF, 0xB8, 0x40, (int) round(127 - (127 - (124 - $g)) * $fa)));
            $poly($win, imagecolorallocatealpha($S, 0xFF, 0xC2, 0x4A, (int) round(127 * (1 - $fa))));
            $mun = imagecolorallocatealpha($S, 0xC9, 0x84, 0x20, (int) round(127 * (1 - $fa)));
            $line(55, 26, 55, 66, $mun); $line(48, 52, 62, 52, $mun); $line(48, 40, 62, 40, $mun);
        }
        // him: the skeleton
        $poly([[18, 116], [19, 76], [29, 66], [38, 68], [47, 66], [57, 76], [58, 116]], $black);
        $poly([[32, 66], [38, 82], [44, 66]], $white);
        $line(32, 66, 36, 70, $boneSh); $line(44, 66, 40, 70, $boneSh);
        $rect(36, 56, 40, 66, $bone); foreach ([58, 61, 64] as $vy) $line(35, $vy, 41, $vy, $boneSh);
        $ell(38, 45, 10, 11, $bone); $rect(32, 50, 44, 59, $bone);
        $ell(33, 44, 3, 3.6, $black); $ell(43, 44, 3, 3.6, $black);
        $poly([[38, 48], [36, 52], [40, 52]], $black);
        $line(32, 55, 44, 55, $black);
        foreach ([34, 36, 38, 40, 42] as $tx) $line($tx, 55, $tx, 59, $boneSh);
        $line(26, 30, 26, 116, $fork, 2);
        foreach ([20, 26, 32] as $px) $line($px, 20, $px, 36, $fork, 2);
        $line(20, 36, 32, 36, $fork, 2);
        $rect(23, 84, 29, 88, $bone); foreach ([24, 26, 28] as $hx) $line($hx, 88, $hx, 91, $bone);
        // her: the zombie
        $poly([[56, 116], [58, 88], [64, 80], [72, 82], [80, 80], [86, 88], [88, 116]], $dress);
        $line(68, 84, 68, 116, $trim); $line(76, 84, 76, 116, $trim);
        $rect(69, 70, 75, 80, $skinD);
        $ell(72, 80, 8, 3.4, $white); $ell(72, 83, 1.6, 1.6, $c(0xD8, 0xC8, 0x9C));
        $ell(72, 46, 10, 8, $hair); $ell(72, 36, 4.5, 3.5, $hair);
        $ell(72, 57, 9.5, 12, $skin);
        $ell(72, 47, 10.2, 6.5, $hair); $line(72, 40, 72, 47, $c(0x3A, 0x30, 0x28));
        $ell(66, 60, 3, 4, $skinD);
        $ell(67, 57, 2.4, 2.8, $black); $ell(77, 57, 2.4, 2.8, $black);
        $line(68, 66, 76, 66, $black);
        foreach ([69, 72, 75] as $sx) $line($sx, 64, $sx, 68, $black);
        $ell(78, 62, 2.2, 3.2, $blood); $line(77, 59, 79, 65, $black);
        if ($fa > 0.02) {
            $glint = imagecolorallocatealpha($S, 0xC8, 0xE0, 0x7A, (int) round(127 * (1 - $fa)));
            $ell(67, 57, 0.9, 0.9, $glint); $ell(77, 57, 0.9, 0.9, $glint);
        }
        imagesetclip($S, 0, 0, imagesx($S) - 1, imagesy($S) - 1);
    } elseif ($develop > 0.02 && $subject === 'cinema') {
        // A haunted cinema against a big moon: a black silhouette with a
        // peaked tower whose two slanted windows are eyes and whose lit marquee
        // is a jagged grin, a gabled wing either side, a bare tree and two
        // bats. The lit parts (eyes, grin, windows, door) come up last.
        $a   = (int) round(127 * (1 - $develop));
        $blk = imagecolorallocatealpha($S, 0x0A, 0x07, 0x05, $a);
        $gb  = $iy2 - 6;
        imagesetclip($S, $ix1, $iy1, $ix2, $iy2);
        // moon, with a halo
        $mx = $gx - 30; $my = $iy1 + 28;
        for ($g = 4; $g >= 1; $g--) imagefilledellipse($S, $mx, $my, 34 + $g * 7, 34 + $g * 7, imagecolorallocatealpha($S, 0xFF, 0xE2, 0xA0, (int) round(127 - (127 - (118 - $g)) * $develop)));
        imagefilledellipse($S, $mx, $my, 34, 34, imagecolorallocatealpha($S, 0xF6, 0xE6, 0xB8, (int) round(127 - 127 * min(1.0, $develop * 1.2))));
        foreach ([[$mx + 4, $my - 22, 9], [$mx + 14, $my - 14, 6]] as [$bx, $by, $bs]) ig_bat_silhouette($S, $bx, $by, $bs, $blk);
        // the lit windows' glow, behind the building so only a rim of it shows
        $fa = max(0.0, min(1.0, ($develop - 0.55) / 0.45));
        if ($fa > 0.02) {
            for ($g = 4; $g >= 1; $g--) imagefilledellipse($S, $gx, $gb - 34, 56 + $g * 11, 70 + $g * 11, imagecolorallocatealpha($S, 0xFF, 0xB8, 0x40, (int) round(127 - (127 - (119 - $g)) * $fa)));
        }
        // building
        imagefilledrectangle($S, $ix1, $gb, $ix2, $iy2, $blk);
        imagefilledrectangle($S, $gx - 52, $gb - 34, $gx - 20, $gb, $blk);
        imagefilledpolygon($S, [$gx - 54, $gb - 34, $gx - 36, $gb - 52, $gx - 18, $gb - 34], $blk);
        imagefilledrectangle($S, $gx + 20, $gb - 30, $gx + 52, $gb, $blk);
        imagefilledpolygon($S, [$gx + 18, $gb - 30, $gx + 36, $gb - 44, $gx + 54, $gb - 30], $blk);
        imagefilledrectangle($S, $gx + 42, $gb - 52, $gx + 47, $gb - 38, $blk);
        imagefilledrectangle($S, $gx - 20, $gb - 56, $gx + 20, $gb, $blk);
        imagefilledpolygon($S, [$gx - 24, $gb - 56, $gx, $gb - 86, $gx + 24, $gb - 56], $blk);
        imagesetthickness($S, 2); imageline($S, $gx, $gb - 86, $gx, $gb - 97, $blk); imagesetthickness($S, 1);
        imagefilledpolygon($S, [$gx - 25, $gb - 22, $gx + 25, $gb - 22, $gx + 21, $gb - 8, $gx - 21, $gb - 8], $blk);
        // bare tree, foreground left
        imagefilledpolygon($S, [$ix1 + 5, $gb, $ix1 + 8, $gb - 40, $ix1 + 13, $gb], $blk);
        imagesetthickness($S, 2);
        foreach ([[8, 28, 0, 46], [9, 33, 20, 52], [8, 40, 10, 62], [3, 40, -3, 52], [16, 46, 24, 56]] as [$x1, $y1, $x2, $y2]) imageline($S, $ix1 + $x1, $gb - $y1, $ix1 + $x2, $gb - $y2, $blk);
        imagesetthickness($S, 1);
        // the lights
        if ($fa > 0.02) {
            $lit = imagecolorallocatealpha($S, 0xFF, 0xD8, 0x62, (int) round(127 * (1 - $fa)));
            imagefilledpolygon($S, [$gx - 16, $gb - 45, $gx - 5, $gb - 38, $gx - 7, $gb - 32, $gx - 16, $gb - 35], $lit);
            imagefilledpolygon($S, [$gx + 16, $gb - 45, $gx + 5, $gb - 38, $gx + 7, $gb - 32, $gx + 16, $gb - 35], $lit);
            imagefilledpolygon($S, [$gx - 19, $gb - 21, $gx + 19, $gb - 21, $gx + 17, $gb - 16, $gx + 12, $gb - 10, $gx + 6, $gb - 16, $gx, $gb - 10, $gx - 6, $gb - 16, $gx - 12, $gb - 10, $gx - 17, $gb - 16], $lit);
            imagefilledrectangle($S, $gx - 4, $gb - 7, $gx + 4, $gb, $lit);
            foreach ([[-46, -26], [-33, -26], [28, -22], [40, -22]] as [$wx, $wy]) imagefilledrectangle($S, $gx + $wx, $gb + $wy, $gx + $wx + 5, $gb + $wy + 7, $lit);
        }
        imagesetclip($S, 0, 0, imagesx($S) - 1, imagesy($S) - 1);
    } elseif ($develop > 0.02 && $subject === 'pumpkin') {
        // A jack-o'-lantern: the carved face lights up last, once the pumpkin
        // itself has come up out of the dark.
        $a  = (int) round(127 * (1 - $develop));
        $pc = $iy2 - 38;
        imagesetclip($S, $ix1, $iy1, $ix2, $iy2);
        foreach ([[-15, 38, 52, 0xC8, 0x66, 0x1A], [15, 38, 52, 0xC8, 0x66, 0x1A], [0, 40, 56, 0xE0, 0x7A, 0x22]] as [$dx, $lw, $lh, $r, $g, $b]) {
            imagefilledellipse($S, $gx + $dx, $pc, $lw, $lh, imagecolorallocatealpha($S, $r, $g, $b, $a));
        }
        foreach ([-15, 15] as $dx) imageellipse($S, $gx + $dx, $pc, 38, 52, imagecolorallocatealpha($S, 0x8A, 0x3A, 0x0C, $a));
        imagefilledpolygon($S, [$gx - 3, $pc - 26, $gx - 5, $pc - 40, $gx + 6, $pc - 42, $gx + 4, $pc - 26], imagecolorallocatealpha($S, 0x5E, 0x6B, 0x2A, $a));
        $fa = max(0.0, min(1.0, ($develop - 0.55) / 0.45));
        if ($fa > 0.02) {
            for ($g = 4; $g >= 1; $g--) imagefilledellipse($S, $gx, $pc + 2, 40 + $g * 9, 34 + $g * 8, imagecolorallocatealpha($S, 0xFF, 0xC0, 0x40, (int) round(127 - (127 - (118 - $g * 2)) * $fa)));
            $lit = imagecolorallocatealpha($S, 0xFF, 0xDC, 0x6A, (int) round(127 * (1 - $fa)));
            foreach ([-1, 1] as $m) imagefilledpolygon($S, [$gx + $m * 17, $pc - 6, $gx + $m * 6, $pc - 6, $gx + $m * 12, $pc - 19], $lit);
            imagefilledpolygon($S, [$gx - 3, $pc + 1, $gx + 3, $pc + 1, $gx, $pc - 5], $lit);
            imagefilledpolygon($S, [$gx - 19, $pc + 9, $gx - 12, $pc + 17, $gx - 6, $pc + 11, $gx, $pc + 18, $gx + 6, $pc + 11, $gx + 12, $pc + 17, $gx + 19, $pc + 9], $lit);
        }
        imagesetclip($S, 0, 0, imagesx($S) - 1, imagesy($S) - 1);
    } elseif ($develop > 0.02) {
        $a = fn($full) => (int) round(127 - (127 - $full) * $develop);   // alpha of the ghost at $full, scaled in
        for ($g = 3; $g >= 1; $g--) ig_ghost_shape($S, $gx, $gb + 2, 1.45 + $g * 0.14, imagecolorallocatealpha($S, 0xF0, 0xE6, 0xD8, $a(118)), imagecolorallocatealpha($S, 0, 0, 0, 127));
        ig_ghost_shape($S, $gx, $gb, 1.45, imagecolorallocatealpha($S, 0xF0, 0xE6, 0xD8, $a(25)), imagecolorallocate($S, 0x1B, 0x12, 0x0C));
    }
    mt_srand(5);
    for ($i = 0; $i < 600; $i++) imagesetpixel($S, mt_rand($ix1, $ix2), mt_rand($iy1, $iy2), imagecolorallocatealpha($S, 0xE0, 0xC0, 0x90, mt_rand(90, 120)));
    if ($milk > 0.01) {
        // The cloud: opaque milky white at 1, clear at 0, over the picture only.
        imagefilledrectangle($S, $ix1, $iy1, $ix2, $iy2, imagecolorallocatealpha($S, 0xF3, 0xEE, 0xE2, (int) round(127 * (1 - min(1.0, $milk)))));
    }
    imagettftext($S, 9, 0, 15 + 11, 15 + $H - 11, imagecolorallocate($S, 0x5A, 0x44, 0x30), IG_FONT_BODY, $caption);
    $R = imagerotate($S, $angle, $clear);
    imagesavealpha($R, true);
    imagecopy($im, $R, (int) ($cx - imagesx($R) / 2), (int) ($cy - imagesy($R) / 2), 0, 0, imagesx($R), imagesy($R));
}

// November's leaves, falling down the film's edges past the sprocket holes. Each is a
// function of the frame alone and makes a whole number of falls per loop, so the video
// joins up; the still is the same scene caught at frame 140.
function ig_darkroom_leaves($im, $h, $anim) {
    $T = $anim['frames'] ?? 4 * IG_ANIM_FRAMES; $f = ($anim['frame'] ?? 140) % $T;
    //        x   falls  phase  len  swings  turns  colour
    $leaves = [[30, 1, 0.05, 38, 3, 2, 0], [1050, 1, 0.55, 36, 3, 2, 2], [26, 2, 0.30, 32, 5, 3, 1], [1054, 2, 0.80, 32, 5, 3, 0],
               [34, 1, 0.55, 36, 2, 1, 2], [1046, 1, 0.05, 38, 2, 1, 1], [24, 2, 0.80, 28, 6, 4, 2], [1056, 2, 0.30, 28, 6, 4, 1]];
    $cols = [[0xE0, 0x8A, 0x3E], [0xB3, 0x3B, 0x1E], [0xF2, 0xB0, 0x4A]];
    foreach ($leaves as $i => [$x0, $falls, $ph, $len, $swings, $turns, $ci]) {
        $u = fmod($f / $T * $falls + $ph, 1.0);
        $y = -30 + $u * ($h + 60);
        $x = $x0 + 16 * sin(2 * M_PI * ($u * $swings) + $i);
        $rot = 2 * M_PI * $u * $turns + $i;
        $flip = 0.45 + 0.55 * abs(cos(2 * M_PI * $u * $turns * 1.5 + $i * 2));
        [$r, $g, $b] = $cols[$ci];
        ig_autumn_leaf($im, (int) round($x), (int) round($y), $len, $rot, $flip, imagecolorallocate($im, $r, $g, $b), imagecolorallocate($im, 0x4A, 0x2A, 0x14));
    }
}

// A pair of amber slit-pupilled eyes looking out of a sprocket hole centred
// at ($x, $cy). $level (0..1) fades them in and out of the dark, $open
// (0..1) is the lid (a blink is a frame or two near 0), $look (-2..2) slides
// the pupils sideways.
function ig_sprocket_eyes($im, $x, $cy, $level = 1.0, $open = 1.0, $look = 0) {
    if ($level < 0.05) return;
    $hh = max(1, (int) round(7 * $open));
    foreach ([-7, 7] as $dx) {
        for ($g = 3; $g >= 1; $g--) {
            imagefilledellipse($im, $x + $dx, $cy, 8 + $g * 5, $hh + $g * 5, imagecolorallocatealpha($im, 0xE0, 0x8A, 0x3E, (int) round(127 - (127 - (118 - $g * 3)) * $level)));
        }
        imagefilledellipse($im, $x + $dx, $cy, 9, $hh, imagecolorallocatealpha($im, 0xFF, 0xB0, 0x5C, (int) round(127 * (1 - $level))));
        if ($open > 0.4) imagefilledellipse($im, $x + $dx + $look, $cy, 2, $hh, imagecolorallocatealpha($im, 0x12, 0x0D, 0x0A, (int) round(127 * (1 - $level))));
    }
}

// Drawing tools for one darkroom picture, all in its own 108 x 116 design
// space (origin at the picture's top-left corner at ($ox, $oy)) and all at
// colour alpha $a unless a colour says otherwise — which is how a picture
// comes up out of the developer: $a falls from 127 (nothing) to 0 (solid).
// $k zooms the whole picture in about the design-space point ($fx, $fy):
// every point, radius and line weight goes through it, so a picture drawn at
// 1x can be framed tighter without being redrawn. 'X'/'Y' map a point for
// the odd call that has to talk to GD directly.
function ig_dr_tools($S, $ox, $oy, $a, $k = 1.0, $fx = 54, $fy = 58) {
    $X = fn($x) => (int) round($ox + $fx + ($x - $fx) * $k);
    $Y = fn($y) => (int) round($oy + $fy + ($y - $fy) * $k);
    return [
        'c'    => fn($r, $g, $b, $al = null) => imagecolorallocatealpha($S, $r, $g, $b, $al ?? $a),
        'X'    => $X, 'Y' => $Y, 'k' => $k,
        'poly' => function (array $pts, $col) use ($S, $X, $Y) { $o = []; foreach ($pts as [$x, $y]) { $o[] = $X($x); $o[] = $Y($y); } imagefilledpolygon($S, $o, $col); },
        'ell'  => fn($x, $y, $rx, $ry, $col) => imagefilledellipse($S, $X($x), $Y($y), (int) round($rx * 2 * $k), (int) round($ry * 2 * $k), $col),
        'rect' => fn($x1, $y1, $x2, $y2, $col) => imagefilledrectangle($S, $X($x1), $Y($y1), $X($x2), $Y($y2), $col),
        'line' => function ($x1, $y1, $x2, $y2, $col, $th = 1) use ($S, $X, $Y, $k) { imagesetthickness($S, max(1, (int) round($th * $k))); imageline($S, $X($x1), $Y($y1), $X($x2), $Y($y2), $col); imagesetthickness($S, 1); },
    ];
}

// ── The film in the footer ───────────────────────────────────────────────────
// A loop of film eight frames long: a four-frame countdown leader (4, 3, 2, 1),
// then a hallway with a ghost coming down it, bigger in each of the next four
// frames — and then, the film being a loop, the countdown again. The strip
// shows whichever four are in view.
const IG_REEL_FRAMES = 8;

// The hallway, in one-point perspective, in an 88 x 52 frame at ($ox, $fy):
// $flicker (0..1) is how bright the lights are, $o (0..1) how far the door at the
// far end is open.
function ig_reel_hall($im, $ox, $fy, $flicker, $o) {
    $col = fn($r, $g, $b, $al = 0) => imagecolorallocatealpha($im, (int) $r, (int) $g, (int) $b, $al);
    $d   = fn($r, $g, $b) => $col(round($r * $flicker), round($g * $flicker), round($b * $flicker));
    $poly = function (array $pts, $c) use ($im, $ox, $fy) { $q = []; foreach ($pts as [$x, $y]) { $q[] = (int) round($ox + $x); $q[] = (int) round($fy + $y); } imagefilledpolygon($im, $q, $c); };
    $poly([[0, 0], [34, 12], [34, 30], [0, 52]], $d(0x4A, 0x32, 0x1C));
    $poly([[88, 0], [54, 12], [54, 30], [88, 52]], $d(0x4A, 0x32, 0x1C));
    $poly([[0, 0], [88, 0], [54, 12], [34, 12]], $d(0x2A, 0x1C, 0x10));
    $poly([[34, 12], [54, 12], [54, 30], [34, 30]], $d(0x36, 0x24, 0x16));
    $poly([[34, 30], [54, 30], [88, 52], [0, 52]], $d(0x66, 0x44, 0x26));
    foreach ([8, 28, 44, 60, 80] as $lx) imageline($im, (int) round($ox + 44), $fy + 30, (int) round($ox + $lx), $fy + 52, $d(0x80, 0x58, 0x32));
    $poly([[39, 16], [49, 16], [49, 30], [39, 30]], $col(0x0F, 0x0A, 0x07));
    if ($o > 0) {
        imagefilledellipse($im, (int) round($ox + 44), $fy + 23, (int) round(16 + 16 * $o), (int) round(18 + 16 * $o), $col(0xFF, 0xB8, 0x40, (int) round(127 - 60 * $o)));
        $poly([[44 - 4 * $o, 30], [44 + 4 * $o, 30], [44 + 22 * $o, 52], [44 - 22 * $o, 52]], $col(0xFF, 0xB8, 0x40, 104));
        $poly([[44 - 5 * $o, 16], [44 + 5 * $o, 16], [44 + 5 * $o, 30], [44 - 5 * $o, 30]], $col(0xFF, 0xC2, 0x4A));
    }
}

// Frame $idx of the film, drawn into the $W x $H box at ($fx, $fy) (clipped
// to $clipX1..$clipX2 horizontally, the part of it that is on the strip).
function ig_reel_frame($im, $fx, $fy, $W, $H, $idx, $clipX1, $clipX2, $leaf = false) {
    $col  = fn($r, $g, $b, $al = 0) => imagecolorallocatealpha($im, (int) $r, (int) $g, (int) $b, $al);
    $x1 = max($fx, $clipX1); $x2 = min($fx + $W - 1, $clipX2);
    if ($x2 <= $x1) return;
    imagesetclip($im, $x1, $fy, $x2, $fy + $H - 1);
    imagefilledrectangle($im, $fx, $fy, $fx + $W - 1, $fy + $H - 1, $col(0x0A, 0x07, 0x05));
    $cream = $col(0xF0, 0xE6, 0xD8);
    if ($idx >= 0 && $idx <= 3) {
        // The countdown leader: a ring, crosshairs and a big numeral.
        $cx = $fx + $W / 2; $cy = $fy + $H / 2; $amber = $col(0xE0, 0x8A, 0x3E);
        imageline($im, $fx, (int) $cy, $fx + $W - 1, (int) $cy, $col(0x5A, 0x3A, 0x1E));
        imageline($im, (int) $cx, $fy, (int) $cx, $fy + $H - 1, $col(0x5A, 0x3A, 0x1E));
        imagesetthickness($im, 2); imageellipse($im, (int) $cx, (int) $cy, 42, 42, $amber); imagesetthickness($im, 1);
        imageellipse($im, (int) $cx, (int) $cy, 34, 34, $col(0x7A, 0x4E, 0x26));
        $n = (string) (4 - $idx);
        $b = imagettfbbox(26, 0, IG_FONT_DARKROOM_TITLE, $n);
        imagettftext($im, 26, 0, (int) round($cx - ($b[2] - $b[0]) / 2 - $b[0]), (int) round($cy + ($b[1] - $b[7]) / 2 - $b[1]), $cream, IG_FONT_DARKROOM_TITLE, $n);
    } elseif ($idx >= 4 && $idx <= 7 && $leaf) {
        // November: a leaf coming down through the lamplight — high, then
        // turning over, then low, then on the ground in a little heap.
        imagefilledellipse($im, (int) round($fx + $W / 2), (int) round($fy + $H / 2), 70, 44, $col(0xE0, 0x8A, 0x3E, 118));
        $ground = $fy + $H - 7;
        imagefilledrectangle($im, $fx, $ground, $fx + $W - 1, $fy + $H - 1, $col(0x2A, 0x1C, 0x10));
        $k = $idx - 4;
        $pose = [[$W * 0.34, 12, 30, -0.6, 0.95], [$W * 0.6, 22, 30, 0.5, 0.5], [$W * 0.4, 33, 30, -0.3, 0.95], [$W * 0.5, $H - 12, 30, 1.45, 0.45]][$k];
        if ($k === 3) foreach ([[-22, 0, 0.3], [21, 1, -0.4], [-7, 3, 0.9]] as [$dx, $dy, $rt]) ig_autumn_leaf($im, (int) round($fx + $W / 2 + $dx), $fy + $H - 9 + $dy, 20, $rt, 0.5, $col(0xB3, 0x3B, 0x1E), $col(0x4A, 0x2A, 0x14));
        ig_autumn_leaf($im, (int) round($fx + $pose[0]), $fy + $pose[1], $pose[2], $pose[3], $pose[4], $col(0xE0, 0x8A, 0x3E), $col(0x4A, 0x2A, 0x14));
    } elseif ($idx >= 4 && $idx <= 7) {
        // The ghost, coming down the hall: small and far, then closer, then
        // right up at the lens with its eyes lit.
        $k = $idx - 4;
        ig_reel_hall($im, $fx, $fy, 0.85, 1.0);
        $sc = [0.22, 0.5, 1.05, 2.4][$k];
        $by = $sc <= 1.0 ? 30 + 22 * $sc : 52 + ($sc - 1) * 30;
        $glow = $k >= 2;
        if ($glow) imagefilledellipse($im, (int) round($fx + $W / 2), (int) round($fy + $by - 20 * $sc), (int) round(34 * $sc + 14), (int) round(44 * $sc + 14), $col(0xFF, 0xB8, 0x40, 118));
        ig_ghost_shape($im, $fx + $W / 2, $fy + $by, $sc, $cream, $glow ? $col(0xFF, 0xC2, 0x4A) : $col(0x1B, 0x12, 0x0C));
    }
    imagesetclip($im, 0, 0, imagesx($im) - 1, imagesy($im) - 1);
}

// The strip itself: four frames visible, the film running through. $p is the
// (fractional) index of the film frame sitting in the gate — the second slot,
// outlined in amber, the other three dimmed — so the countdown reads as
// 4, 3, 2, 1 passing through it. The film is a loop, so $p and $p + 8 look
// the same. The sprocket holes travel with the film.
// The still shows the film caught with the ghost close.
function ig_darkroom_reel($im, $x1, $y1, $x2, $y2, $p = 6.0, $leaf = false) {
    $bar = imagecolorallocate($im, 0x1D, 0x16, 0x11); $hole = imagecolorallocate($im, 0x12, 0x0D, 0x0A);
    imagefilledrectangle($im, $x1, $y1, $x2, $y2, $bar);
    $fw = ($x2 - $x1 - 10) / 4; $sp = $fw / 6;
    imagesetclip($im, $x1, $y1, $x2, $y2);
    $kmin = (int) floor((-14 - (1 - $p) * $fw) / $sp);
    for ($k = $kmin; $k < $kmin + 48; $k++) {
        $hx = (int) round($x1 + 6 + $k * $sp + (1 - $p) * $fw);
        if ($hx < $x1 - 8 || $hx > $x2) continue;
        imagefilledrectangle($im, $hx, $y1 + 4, $hx + 7, $y1 + 9, $hole);
        imagefilledrectangle($im, $hx, $y2 - 9, $hx + 7, $y2 - 4, $hole);
    }
    $fy1 = $y1 + 13; $fy2 = $y2 - 13; $W = (int) round($fw - 4); $H = $fy2 - $fy1 + 1;
    for ($m = (int) floor($p) - 2; $m <= (int) floor($p) + 3; $m++) {
        $X = $x1 + 5 + ($m - $p + 1) * $fw;
        ig_reel_frame($im, (int) round($X + 2), $fy1, $W, $H, (($m % IG_REEL_FRAMES) + IG_REEL_FRAMES) % IG_REEL_FRAMES, $x1 + 4, $x2 - 4, $leaf);
    }
    imagesetclip($im, $x1, $y1, $x2, $y2);
    $dim = imagecolorallocatealpha($im, 0x0A, 0x07, 0x05, 70);
    foreach ([0, 2, 3] as $slot) imagefilledrectangle($im, (int) round($x1 + 5 + $slot * $fw), $fy1 - 1, (int) round($x1 + 5 + ($slot + 1) * $fw), $fy2 + 1, $dim);
    $amber = imagecolorallocate($im, 0xE0, 0x8A, 0x3E);
    imagesetthickness($im, 2);
    imagerectangle($im, (int) round($x1 + 5 + $fw) + 1, $fy1 - 2, (int) round($x1 + 5 + 2 * $fw) - 1, $fy2 + 2, $amber);
    imagesetthickness($im, 1);
    imagesetclip($im, 0, 0, imagesx($im) - 1, imagesy($im) - 1);
}

// ── October's zine accents ───────────────────────────────────────────────────
// Cut-and-paste, photocopied, taped: a ransom-note headline, blood running
// from the masthead bar, and a xerox skull on a black card.

// imagerotate(), but never called with an angle of zero (or, if $guardSmall, a
// hair off it): this GD build crashes the whole process on those, and a
// rotation that small is no rotation, so the image comes back as it is.
function ig_rotate($img, $ang, $clear, $guardSmall = false) {
    if ($ang == 0.0 || ($guardSmall && abs($ang) < 0.5)) return $img;
    $R = imagerotate($img, $ang, $clear); imagesavealpha($R, true);
    return $R;
}

// Text as a ransom note: every letter its own cut-out tile, in a different
// font and tile colour, at its own size and tilt with a slightly ragged cut.
// Runs left to right from $x with the tiles' baseline near $y; $seed makes the
// jumble the same every time. Returns the x the note ends at.
// $frame (a video frame, or null for the still) re-poses every tile every other
// frame — a nudge of tilt and position each, as if someone were moving the
// paper between shots of a stop-motion film. The jitter comes from a hash, not
// from mt_rand(), so the jumble itself is identical with or without it.
function ig_zine_ransom($im, $x, $y, $text, $size, $seed, $frame = null, $jit = 1.0, $spot = 'FF3D8A') {
    $dir = dirname(__DIR__) . '/assets/fonts/';
    $fonts = ['Anton-Regular.ttf', 'Fraunces-Bold.ttf', 'RobotoSlab-Bold.ttf', 'SpecialElite-Regular.ttf', 'Baloo2-Bold.ttf', 'AllertaStencil-Regular.ttf', 'InstrumentSans-SemiBold.ttf'];
    $tiles = [['FBF9F2', '161513'], ['161513', 'F0EEE4'], [$spot, '161513'], ['E3D8BC', '161513'], ['FBF9F2', $spot], ['2A2724', 'FBF9F2']];
    $hex = fn($T, $h) => imagecolorallocate($T, hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2)));
    mt_srand($seed);
    $cx = $x; $li = 0;
    $f2 = $frame === null ? 0 : intdiv($frame, 2);
    foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
        if ($ch === ' ') { $cx += $size * 0.55; continue; }
        $li++;
        $font = $dir . $fonts[mt_rand(0, count($fonts) - 1)];
        $sz = (int) round($size * (0.78 + mt_rand(0, 40) / 100));
        $b = imagettfbbox($sz, 0, $font, $ch);
        $tw = $b[2] - $b[0]; $th = $b[1] - $b[7]; $pad = 7; $W = $tw + 2 * $pad; $H = $th + 2 * $pad;
        $T = imagecreatetruecolor($W + 10, $H + 10); imagesavealpha($T, true); imagealphablending($T, false);
        $clear = imagecolorallocatealpha($T, 0, 0, 0, 127); imagefill($T, 0, 0, $clear); imagealphablending($T, true);
        [$bg, $fg] = $tiles[mt_rand(0, count($tiles) - 1)];
        $j = fn() => mt_rand(-2, 2);
        imagefilledpolygon($T, [5 + $j(), 5 + $j(), 5 + $W + $j(), 5 + $j(), 5 + $W + $j(), 5 + $H + $j(), 5 + $j(), 5 + $H + $j()], $hex($T, $bg));
        imagettftext($T, $sz, 0, 5 + $pad - $b[0], 5 + $pad - $b[7], $hex($T, $fg), $font, $ch);
        $jr = fn($k) => (crc32("$seed:$li:$f2:$k") % 1000) / 1000 - 0.5;
        $ja = $frame === null ? 0.0 : 5 * $jit * $jr(0);
        $ang = mt_rand(-70, 70) / 10 + $ja;
        $R = ig_rotate($T, $ang, $clear, $frame !== null);
        $oy = mt_rand(-6, 6);
        $jx = $frame === null ? 0 : (int) round(3 * $jit * $jr(1)); $jy = $frame === null ? 0 : (int) round(3 * $jit * $jr(2));
        imagecopy($im, $R, (int) $cx + $jx, (int) ($y - $H + $oy) + $jy, 0, 0, imagesx($R), imagesy($R));
        $cx += $W + mt_rand(-1, 4);
    }
    return $cx;
}

// Blood running down from the edge of the masthead bar ($y0 is the bar's
// bottom): a ragged pooled edge hanging off it, and runs of every width and
// length that flare out of the pool, narrow to a neck, lean a little and end in
// a small bulb — thick and thin, some long, a few with a drop that has let go.
// A darker edge down one side and a glossy streak down the other give them
// volume. Runs in the chip's column and the headline's stay short so they do
// not run over either. Returns the runs ([x, length, lean] each) so
// ig_zine_blood_drops() can let the beads go.
// $wind (0..1) leans the runs to the right. $phase (0..1 round a cycle, or null for the still): each run's bulb swells
// over the first part of its own turn of the cycle (they are staggered by the
// golden ratio so they do not all go at once), stretching the run a few pixels,
// then pinches off and snaps back small to start again.
function ig_zine_blood($im, $x1, $x2, $y0, $seed, $clearUpTo = 0, $maxNearChip = 0, $maxNearText = 80, $phase = null, $wind = 0.0) {
    mt_srand($seed);
    $red  = imagecolorallocate($im, 0xB0, 0x12, 0x1A);
    $dark = imagecolorallocate($im, 0x78, 0x0A, 0x10);
    $gloss = imagecolorallocatealpha($im, 0xFF, 0x9A, 0x9A, 78);
    // the pool
    $pool = [[$x1 - 5, $y0 - 3]];
    for ($x = $x1 - 5; $x <= $x2 + 5; $x += 5) $pool[] = [$x, $y0 + 7 + 5 * sin($x / 17) + 3 * sin($x / 6.5 + 1) + mt_rand(0, 3)];
    $pool[] = [$x2 + 5, $y0 - 3];
    $flat = []; foreach ($pool as [$px, $py]) { $flat[] = (int) round($px); $flat[] = (int) round($py); }
    imagefilledpolygon($im, $flat, $red);
    // the runs
    $x = $x1 + mt_rand(14, 40);
    $runs = [];
    while ($x < $x2 - 12) {
        $w = mt_rand(5, 12);
        $long = mt_rand(0, 3) === 0;
        $len = $long ? mt_rand(85, 140) : mt_rand(22, 64);
        if ($x < 330) $len = min($len, $maxNearChip);                    // the chip's column
        elseif ($x < $clearUpTo) $len = min($len, $maxNearText);         // the headline's column
        $lean = mt_rand(-4, 4);
        $runs[] = [$x, $len, $lean];
        $lean += (int) round(8 * $wind);                                   // the gust leans every run to the right
        $phi = $phase === null ? null : fmod($phase + (count($runs) - 1) * 0.381966, 1.0);
        $bs = 1.0;                                                         // the bulb's size, as a fraction of full
        if ($phi !== null) {
            if ($phi < 0.6) { $e = ig_ease($phi / 0.6); $bs = 0.55 + 0.45 * $e; $len += 6 * $e; }
            else            { $bs = max(0.55, 1 - ($phi - 0.6) / 0.06 * 0.45); }
        }
        $at = fn($t) => $x + $lean * $t;                                   // the run's centre line at fraction $t down it
        $pts = [];
        for ($k = 0; $k <= 6; $k++) { $t = $k / 6; $pts[] = [$at(0) - $w / 2 - 1.3 * $w * (1 - $t) ** 2, $y0 + 4 + $t * 18]; }   // left side, flaring out of the pool
        $pts[] = [$at(1) - $w / 2, $y0 + $len - $w * 0.4];
        for ($a = 180; $a >= 0; $a -= 30) $pts[] = [$at(1) + ($w / 2 + 2) * $bs * cos(deg2rad($a)), $y0 + $len + ($w / 2 + 3) * $bs * sin(deg2rad($a))];   // the bulb, left to right
        $pts[] = [$at(1) + $w / 2, $y0 + $len - $w * 0.4];
        for ($k = 6; $k >= 0; $k--) { $t = $k / 6; $pts[] = [$at(0) + $w / 2 + 1.3 * $w * (1 - $t) ** 2, $y0 + 4 + $t * 18]; }   // right side
        $flat = []; foreach ($pts as [$px, $py]) { $flat[] = (int) round($px); $flat[] = (int) round($py); }
        imagefilledpolygon($im, $flat, $red);
        // shading: dark down the right edge, a glossy streak down the left, a shine on the bulb
        imagesetthickness($im, 2); imageline($im, (int) round($at(0.18) + $w / 2 - 1), (int) round($y0 + 0.18 * $len), (int) round($at(1) + $w / 2 - 1), (int) round($y0 + $len - 2), $dark); imagesetthickness($im, 1);
        imageline($im, (int) round($at(0.2) - $w / 2 + 2), (int) round($y0 + 0.2 * $len), (int) round($at(0.9) - $w / 2 + 2), (int) round($y0 + 0.9 * $len), $gloss);
        imagefilledellipse($im, (int) round($at(1) - 2), (int) round($y0 + $len + 1), 3, 4, imagecolorallocatealpha($im, 0xFF, 0xC0, 0xC0, 40));
        $dropAt = mt_rand(16, 28);
        if (mt_rand(0, 2) === 0 && $x >= $clearUpTo && $phase === null) imagefilledellipse($im, (int) round($at(1)), (int) round($y0 + $len + $dropAt), 5, 8, $red);   // a drop that has let go (only where it has clear space; animated, the beads really fall)
        $x += mt_rand(30, 96);
    }
    return $runs;
}

// The beads that pinch off the blood's runs and fall: for each run at or beyond
// $dropFrom (clear of the date and the headline), the bead leaves the bulb at
// 60% of that run's turn of the cycle and falls with gravity for a stretch of
// the page, over the listings, fading out before it stops. Drawn last, so it
// passes over everything. Same staggering as ig_zine_blood().
function ig_zine_blood_drops($im, array $runs, $y0, $phase, $dropFrom, $wind = 0.0) {
    foreach ($runs as $i => [$x, $len, $lean]) {
        if ($x < $dropFrom) continue;
        $phi = fmod($phase + $i * 0.381966, 1.0);
        if ($phi < 0.6 || $phi >= 0.97) continue;
        $u = ($phi - 0.6) / 0.37;
        $bx = $x + $lean + 1.5 * sin($u * 9 + $i) + 70 * $wind * $u;
        $by = $y0 + $len + 8 + 400 * $u * $u;
        $a = $u < 0.8 ? 0 : (int) round(127 * ($u - 0.8) / 0.2);
        $red = imagecolorallocatealpha($im, 0xB0, 0x12, 0x1A, $a);
        imagefilledellipse($im, (int) round($bx), (int) round($by), 7, 10, $red);
        imagefilledpolygon($im, [(int) round($bx) - 3, (int) round($by) - 2, (int) round($bx) + 3, (int) round($by) - 2, (int) round($bx), (int) round($by) - 10], $red);
        imagefilledellipse($im, (int) round($bx) - 1, (int) round($by) + 1, 2, 3, imagecolorallocatealpha($im, 0xFF, 0xC0, 0xC0, min(127, 40 + $a)));
    }
}

// A strip of translucent tape at ($cx, $cy), $w x $h, turned $ang degrees.
function ig_zine_tape($im, $cx, $cy, $w, $h, $ang) {
    $w = (int) round($w); $h = (int) round($h);
    $ang = fmod($ang, 360.0);
    if (abs(abs($ang) - 360) < 0.5) $ang = 0.0;
    $T = imagecreatetruecolor($w + 4, $h + 4); imagesavealpha($T, true); imagealphablending($T, false);
    $clear = imagecolorallocatealpha($T, 0, 0, 0, 127); imagefill($T, 0, 0, $clear); imagealphablending($T, true);
    imagefilledrectangle($T, 2, 2, $w + 1, $h + 1, imagecolorallocatealpha($T, 0xE8, 0xDC, 0xA8, 40));
    $R = ig_rotate($T, $ang, $clear, true);
    imagecopy($im, $R, (int) round($cx - imagesx($R) / 2), (int) round($cy - imagesy($R) / 2), 0, 0, imagesx($R), imagesy($R));
}

// The photocopied skull's card as an image (before it is turned or scaled): a
// roughly cut black card with a white skull and the photocopier's grain.
function ig_zine_skull_front() {
    $W = 170; $H = 200;
    $T = imagecreatetruecolor($W + 40, $H + 40); imagesavealpha($T, true); imagealphablending($T, false);
    $clear = imagecolorallocatealpha($T, 0, 0, 0, 127); imagefill($T, 0, 0, $clear); imagealphablending($T, true);
    $blk = imagecolorallocate($T, 0x16, 0x15, 0x13); $wh = imagecolorallocate($T, 0xF4, 0xF1, 0xE6);
    mt_srand(9);
    $pts = []; foreach ([[20, 20], [20 + $W, 22], [18 + $W, 20 + $H], [22, 18 + $H]] as [$px, $py]) { $pts[] = $px + mt_rand(-3, 3); $pts[] = $py + mt_rand(-3, 3); }
    imagefilledpolygon($T, $pts, $blk);
    $x0 = 20 + $W / 2; $y0 = 20 + $H / 2 - 8;
    imagefilledellipse($T, (int) $x0, (int) ($y0 - 14), 112, 104, $wh);
    imagefilledrectangle($T, (int) ($x0 - 34), (int) ($y0 + 20), (int) ($x0 + 34), (int) ($y0 + 62), $wh);
    imagefilledellipse($T, (int) ($x0 - 24), (int) ($y0 - 6), 34, 38, $blk); imagefilledellipse($T, (int) ($x0 + 24), (int) ($y0 - 6), 34, 38, $blk);
    imagefilledpolygon($T, [(int) $x0, (int) ($y0 + 8), (int) $x0 - 9, (int) ($y0 + 28), (int) $x0 + 9, (int) ($y0 + 28)], $blk);
    foreach ([-24, -12, 0, 12, 24] as $dx) imageline($T, (int) ($x0 + $dx), (int) ($y0 + 42), (int) ($x0 + $dx), (int) ($y0 + 62), $blk);
    imageline($T, (int) ($x0 - 34), (int) ($y0 + 42), (int) ($x0 + 34), (int) ($y0 + 42), $blk);
    for ($i = 0; $i < 1100; $i++) imagesetpixel($T, mt_rand(22, $W + 16), mt_rand(22, $H + 14), mt_rand(0, 1) ? $wh : $blk);
    return $T;
}

// A card's blank canvas (transparent, 210 x 240) and its roughly cut outline
// (170 x 200 with a little wobble at each corner, from the seed).
function ig_zine_card_blank($seed) {
    $T = imagecreatetruecolor(210, 240); imagesavealpha($T, true); imagealphablending($T, false);
    imagefill($T, 0, 0, imagecolorallocatealpha($T, 0, 0, 0, 127)); imagealphablending($T, true);
    mt_srand($seed);
    $pts = []; foreach ([[20, 20], [190, 22], [188, 220], [22, 218]] as [$px, $py]) { $pts[] = $px + mt_rand(-3, 3); $pts[] = $py + mt_rand(-3, 3); }
    return [$T, $pts];
}

// Poster two: a photocopied eye. Cream paper, a heavy black outline, a pink
// iris with the lines of an ink drawing, bloodshot veins creeping in from the
// corners, lashes — and the photocopier's grain.
function ig_zine_eye_front() {
    [$T, $pts] = ig_zine_card_blank(13);
    $paper = imagecolorallocate($T, 0xF4, 0xF1, 0xE6); $blk = imagecolorallocate($T, 0x16, 0x15, 0x13);
    $pink = imagecolorallocate($T, 0xFF, 0x3D, 0x8A); $red = imagecolorallocate($T, 0xB0, 0x12, 0x1A); $white = imagecolorallocate($T, 0xFB, 0xF9, 0xF2);
    imagefilledpolygon($T, $pts, $paper);
    $cx = 105; $cy = 120;
    $eye = [];
    for ($i = 0; $i <= 20; $i++) { $u = $i / 20; $eye[] = 34 + $u * 142; $eye[] = $cy - 52 * pow(sin(M_PI * $u), 0.85); }
    for ($i = 20; $i >= 0; $i--) { $u = $i / 20; $eye[] = 34 + $u * 142; $eye[] = $cy + 42 * pow(sin(M_PI * $u), 0.85); }
    imagefilledpolygon($T, $eye, $white);
    // veins, drawn before the iris so it sits over their ends
    imagesetthickness($T, 2);
    foreach ([[40, 119, 78, 112], [44, 123, 76, 130], [60, 108, 82, 118], [170, 119, 132, 113], [166, 124, 134, 130], [150, 106, 128, 117]] as [$x1, $y1, $x2, $y2]) imageline($T, $x1, $y1, $x2, $y2, $red);
    imagesetthickness($T, 1);
    imagefilledellipse($T, $cx, $cy, 78, 78, $pink);
    imagesetthickness($T, 5); imageellipse($T, $cx, $cy, 78, 78, $blk); imagesetthickness($T, 1);
    for ($a = 0; $a < 360; $a += 18) imageline($T, (int) round($cx + 16 * cos(deg2rad($a))), (int) round($cy + 16 * sin(deg2rad($a))), (int) round($cx + 36 * cos(deg2rad($a))), (int) round($cy + 36 * sin(deg2rad($a))), $blk);
    imagefilledellipse($T, $cx, $cy, 32, 32, $blk);
    imagefilledellipse($T, $cx - 11, $cy - 13, 13, 15, $white);
    imagesetthickness($T, 6); imagepolygon($T, $eye, $blk);
    imagesetthickness($T, 4);
    for ($i = 1; $i <= 9; $i++) { $u = $i / 10; $x = 34 + $u * 142; $y = $cy - 52 * pow(sin(M_PI * $u), 0.85); $a = deg2rad(-90 + ($u - 0.5) * 100); imageline($T, (int) $x, (int) $y, (int) round($x + 22 * cos($a)), (int) round($y + 22 * sin($a)), $blk); }
    imagesetthickness($T, 1);
    mt_srand(31);
    for ($i = 0; $i < 700; $i++) imagesetpixel($T, mt_rand(24, 184), mt_rand(24, 216), mt_rand(0, 3) ? imagecolorallocate($T, 0xD6, 0xD0, 0xBE) : $blk);
    return $T;
}

// Poster three: a hot-pink flier, the page's one spot colour, with a heavy
// black frame and the cinema's etiquette in Anton — the last line reversed out
// of a black bar.
function ig_zine_rules_front() {
    [$T, $pts] = ig_zine_card_blank(17);
    $pink = imagecolorallocate($T, 0xFF, 0x3D, 0x8A); $blk = imagecolorallocate($T, 0x16, 0x15, 0x13);
    imagefilledpolygon($T, $pts, $pink);
    imagesetthickness($T, 5); imagerectangle($T, 32, 32, 178, 208, $blk); imagesetthickness($T, 1);
    $font = dirname(__DIR__) . '/assets/fonts/Anton-Regular.ttf';
    $fit = function ($text, $maxW) use ($font) { for ($sz = 44; $sz > 8; $sz--) { $b = imagettfbbox($sz, 0, $font, $text); if ($b[2] - $b[0] <= $maxW) return [$sz, $b]; } return [8, imagettfbbox(8, 0, $font, $text)]; };
    $lines = [['NO PHONES.', 78, false], ['NO TALKING.', 128, false], ['NO SURVIVORS.', 182, true]];
    foreach ($lines as [$text, $base, $inv]) {
        [$sz, $b] = $fit($text, 126);
        $tw = $b[2] - $b[0]; $x = 105 - $tw / 2 - $b[0];
        if ($inv) { imagefilledrectangle($T, 38, $base - $sz - 8, 172, $base + 10, $blk); imagettftext($T, $sz, 0, (int) round($x), $base, $pink, $font, $text); }
        else imagettftext($T, $sz, 0, (int) round($x), $base, $blk, $font, $text);
    }
    mt_srand(41);
    for ($i = 0; $i < 600; $i++) imagesetpixel($T, mt_rand(24, 184), mt_rand(24, 216), mt_rand(0, 2) ? imagecolorallocate($T, 0xE8, 0x2E, 0x7A) : $blk);
    return $T;
}

// Poster $i of the three the flier is replaced with.
function ig_zine_poster_front($i) {
    return [ig_zine_skull_front(), ig_zine_eye_front(), ig_zine_rules_front()][$i % 3];
}

// The gust's leaves: five paper leaves swept in from the left edge, one flight each, worked out
// frame by frame from the leaf's own spawn. The wind drives it sideways (its speed follows
// ig_zine_wind(), with a little inertia); gravity pulls it down against the leaf's drag, so it
// accelerates at first and settles into a steady sink, and a leaf in the thick of the gust is
// tumbled down a little faster. It flutters, and turns over, as it goes. The flight ends the moment
// the leaf has left the card (off the right edge or the bottom) — nothing fades — and a leaf that
// would not get out before the cycle ends is sped up until it does, so the loop closes.
// Sets 'start' (the frame it spawns on) and 'path' (x, y, turn, flip per frame of its life).
function ig_zine_gust_path($i) {
    static $cache = [];
    if (isset($cache[$i])) return $cache[$i];
    [$s0, $y0, $dir] = [[52, 170, 1], [54, 330, -1], [56, 520, 1], [58, 240, -1], [60, 620, 1]][$i];
    $k = 1.0;
    for ($try = 0; $try < 14; $try++) {
        $x = -50.0; $y = (float) $y0; $vx = 6.0 * $k; $vy = 0.0; $rot = $i * 1.7; $ph = $i * 1.3;
        $path = []; $exit = null;
        for ($n = $s0; $n < 96; $n++) {
            $w = ig_zine_wind($n);
            $vx += ((10 + 48 * $w) * $k - $vx) * 0.3;
            $vy += ((17 + 5 * $w) * $k - $vy) * 0.12;
            $x += $vx; $y += $vy;
            $rot += $dir * (0.12 + 0.22 * $w);
            $ph  += 0.35 + 0.3 * $w;
            $px = $x + 5 * sin($ph);
            $py = $y + 9 * sin(0.8 * $ph + $i);
            $path[] = [$px, $py, $rot, 0.4 + 0.6 * abs(cos($ph * 0.7))];
            if ($px > 1130 || $py > 1400) { $exit = $n; break; }
        }
        if ($exit !== null && $exit < 94) break;
        $k *= 1.12; $path = [];
    }
    return $cache[$i] = ['start' => $s0, 'path' => $path];
}

// The gust's leaves, at frame $f of the 96-frame cycle (posed on twos, like the rest of the page).
function ig_zine_gust_leaves($im, $f) {
    $fe = intdiv($f, 2) * 2;
    $cols = [[0xE5, 0x59, 0x1B], [0xA8, 0x3A, 0x1A], [0xD9, 0xA0, 0x2A], [0xE5, 0x59, 0x1B], [0xA8, 0x3A, 0x1A]];
    $vein = imagecolorallocate($im, 0x16, 0x15, 0x13);
    foreach ($cols as $i => [$r, $g, $b]) {
        $L = ig_zine_gust_path($i);
        $n = $fe - $L['start'];
        if ($n < 0 || $n >= count($L['path'])) continue;
        [$x, $y, $rot, $flip] = $L['path'][$n];
        ig_autumn_leaf($im, (int) round($x), (int) round($y), [40, 46, 38, 44, 42][$i], $rot, $flip, imagecolorallocate($im, $r, $g, $b), $vein);
    }
}

// A string of paper leaves hung from the masthead bar, across the right of the page (clear of
// the chip and the headline), each swinging on its own thread. $g is the video's frame (the
// leaves are re-posed on twos, like the rest of the page) out of $T, or null for the still;
// $wind (0..1) leans every leaf to the right and sets it fluttering. Each leaf makes a whole
// number of swings per loop, so the video joins up.
function ig_zine_garland($im, $g, $T, $wind) {
    $x1 = 540; $x2 = 1042; $y0 = 20; $sag = 62;
    $pt = fn($u) => [$x1 + ($x2 - $x1) * $u, $y0 + 3 + $sag * 4 * $u * (1 - $u)];
    $twine = imagecolorallocate($im, 0x6A, 0x54, 0x3A);
    imagesetthickness($im, 2);
    [$px, $py] = $pt(0);
    for ($i = 1; $i <= 40; $i++) { [$x, $y] = $pt($i / 40); imageline($im, (int) round($px), (int) round($py), (int) round($x), (int) round($y), $twine); [$px, $py] = [$x, $y]; }
    imagesetthickness($im, 1);
    $cols = [[0xE5, 0x59, 0x1B], [0xA8, 0x3A, 0x1A], [0xD9, 0xA0, 0x2A], [0x16, 0x15, 0x13], [0xFB, 0xF9, 0xF2]];
    $ink = imagecolorallocate($im, 0x16, 0x15, 0x13);
    $still = [4, -3, 6, -5, 3, -4, 5];
    //       along, length, colour, swings per loop
    foreach ([[0.08, 48, 0, 9], [0.22, 56, 1, 11], [0.36, 46, 2, 10], [0.50, 58, 3, 12], [0.64, 48, 4, 9], [0.78, 56, 0, 11], [0.92, 46, 1, 10]] as $i => [$u, $len, $ci, $sw]) {
        [$ax, $ay] = $pt($u);
        if ($g === null) $th = $still[$i];
        else {
            $ph = 2 * M_PI * (intdiv($g, 2) * 2 / $T * $sw) + $i * 1.7;
            $th = 7 * sin($ph) + 24 * $wind + 7 * $wind * sin(3 * $ph + $i);
        }
        $rad = deg2rad($th);
        [$r, $gr, $b] = $cols[$ci];
        $col = imagecolorallocate($im, $r, $gr, $b);
        ig_autumn_leaf($im, (int) round($ax + 0.62 * $len * sin($rad)), (int) round($ay + 0.62 * $len * cos($rad)), $len, M_PI / 2 - $rad, 1.0, $col, $ci === 3 ? imagecolorallocate($im, 0xF4, 0xF1, 0xE6) : $ink);
        imagefilledellipse($im, (int) round($ax), (int) round($ay), 7, 7, $ink);
    }
}

// The back of that card: plain paper, same cut.
function ig_zine_skull_back() {
    $W = 170; $H = 200;
    $T = imagecreatetruecolor($W + 40, $H + 40); imagesavealpha($T, true); imagealphablending($T, false);
    $clear = imagecolorallocatealpha($T, 0, 0, 0, 127); imagefill($T, 0, 0, $clear); imagealphablending($T, true);
    mt_srand(9);
    $pts = []; foreach ([[20, 20], [20 + $W, 22], [18 + $W, 20 + $H], [22, 18 + $H]] as [$px, $py]) { $pts[] = $px + mt_rand(-3, 3); $pts[] = $py + mt_rand(-3, 3); }
    imagefilledpolygon($T, $pts, imagecolorallocate($T, 0xD9, 0xD2, 0xBA));
    imagesetthickness($T, 3); imagepolygon($T, $pts, imagecolorallocate($T, 0x9C, 0x95, 0x80)); imagesetthickness($T, 1);
    mt_srand(11);
    for ($i = 0; $i < 500; $i++) imagesetpixel($T, mt_rand(26, $W + 12), mt_rand(26, $H + 10), imagecolorallocate($T, 0xC4, 0xBD, 0xA4));
    return $T;
}

// A taped poster: poster number $idx (see ig_zine_poster_front()) turned $ang
// degrees and scaled by $k (1 is 170 x 200), taped down at two corners.
function ig_zine_poster_card($im, $cx, $cy, $k, $ang, $idx = 0) {
    $T = ig_zine_poster_front($idx);
    $clear = imagecolorallocatealpha($T, 0, 0, 0, 127);
    $R = ig_rotate($T, $ang, $clear, true);
    $sw = (int) round(imagesx($R) * $k); $sh = (int) round(imagesy($R) * $k);
    imagecopyresampled($im, $R, (int) round($cx - $sw / 2), (int) round($cy - $sh / 2), 0, 0, $sw, $sh, imagesx($R), imagesy($R));
    ig_zine_tape($im, $cx - 68 * $k, $cy - 100 * $k, 64 * $k, 24 * $k, -32);
    ig_zine_tape($im, $cx + 68 * $k, $cy + 102 * $k, 64 * $k, 24 * $k, -28);
}

// The photocopied skull: poster 0, taped down.
function ig_zine_skull_card($im, $cx, $cy, $k, $ang) {
    ig_zine_poster_card($im, $cx, $cy, $k, $ang, 0);
}

// The card in flight: $sx (0..1) squashes it sideways (a turn about its
// vertical axis), $back shows the plain reverse, $ang turns it in the plane.
function ig_zine_card_blit($im, $front, $back, $cx, $cy, $k, $ang, $sx, $showBack) {
    $src = $showBack ? $back : $front;
    $ang = fmod($ang, 360.0);
    if (abs(abs($ang) - 360) < 0.5) $ang = 0.0;
    $w = max(2, (int) round(imagesx($src) * $sx));
    $tmp = imagecreatetruecolor($w, imagesy($src)); imagesavealpha($tmp, true); imagealphablending($tmp, false);
    $clear = imagecolorallocatealpha($tmp, 0, 0, 0, 127); imagefill($tmp, 0, 0, $clear);
    imagecopyresampled($tmp, $src, 0, 0, 0, 0, $w, imagesy($src), imagesx($src), imagesy($src));
    $R = ig_rotate($tmp, $ang, $clear, true);
    $sw = (int) round(imagesx($R) * $k); $sh = (int) round(imagesy($R) * $k);
    if ($sw < 1 || $sh < 1) return;
    imagealphablending($im, true);
    imagecopyresampled($im, $R, (int) round($cx - $sw / 2), (int) round($cy - $sh / 2), 0, 0, $sw, $sh, imagesx($R), imagesy($R));
}

// The wind (0..1) at video frame $f of the 96-frame loop: it rises over frames
// 52-60, blows through 66, and dies away by 78.
function ig_zine_wind($f) {
    if ($f < 52 || $f >= 78) return 0.0;
    if ($f < 60) return ig_ease(($f - 52) / 8);
    if ($f <= 66) return 1.0;
    return 1 - ig_ease(($f - 66) / 12);
}

// The flier on its tape at ($cx, $cy), scale $k, at frame $f of the 96-frame
// cycle $cyc: a poster sits and wobbles (on threes), the flutter builds and the
// top-left tape peels (50-57), then the card tears free and sails off to the
// right, spinning and flipping to show its blank back, and both strips of tape
// go with it (58-70) — and at frame 74 the next poster is slapped on with fresh
// tape, a little oversized and settling in four frames, and wobbles on.
// Poster number $cyc is the one on the wall at the start of cycle $cyc, so the
// last cycle of the video hands the first poster back and the loop closes.
function ig_zine_flier_anim($im, $cx, $cy, $k, $f, $cyc) {
    $nowIdx = $f >= 74 ? ($cyc + 1) % 3 : $cyc;
    $front = ig_zine_poster_front($nowIdx); $back = ig_zine_skull_back();
    $poses = [[0, 0, 5.0], [1, -1, 6.4], [-1, 1, 3.8]];
    $tlx = $cx - 68 * $k; $tly = $cy - 100 * $k; $brx = $cx + 68 * $k; $bry = $cy + 102 * $k;
    if ($f < 58 || $f >= 74) {
        $p = $poses[intdiv($f, 3) % 3]; $m = 1.0; $peel = 0.0; $sc = 1.0; $ang0 = 0.0;
        if ($f >= 50 && $f < 58) { $q = ($f - 50) / 7; $m = 1 + 2.5 * $q; $peel = ig_ease($q); }
        if ($f >= 74 && $f < 77) { $sc = [1.15, 1.07, 1.0][$f - 74]; $ang0 = [4.0, 2.0, 0.0][$f - 74]; }
        $ang = 5.0 + ($p[2] - 5.0) * $m + 5 * $peel + $ang0;
        ig_zine_card_blit($im, $front, $back, $cx + $p[0] * $m, $cy + $p[1] * $m, $k * $sc, $ang, 1.0, false);
        ig_zine_tape($im, $brx, $bry, 64 * $k, 24 * $k, -28);
        ig_zine_tape($im, $tlx - 6 * $peel, $tly - 10 * $peel, 64 * $k * (1 - 0.25 * $peel), 24 * $k, -32 + 65 * $peel);
        return;
    }
    if ($f < 71) {
        $t = ($f - 58) / 12;
        $x = $cx + 400 * pow($t, 1.8); $y = $cy - 140 * $t + 35 * sin(2 * M_PI * 1.3 * $t);
        $ang = 5.0 + 560 * $t; $flip = 2 * M_PI * 1.4 * $t; $c = cos($flip);
        if ($x < 1080 + 160) ig_zine_card_blit($im, $front, $back, $x, $y, $k * (1 - 0.1 * $t), $ang, max(0.12, abs($c)), $c < 0);
        // the two strips of tape go too, each on its own path and spin: the
        // top-left one carries on from where it had peeled to
        $tx1 = $tlx - 6 + 430 * pow($t, 1.7); $ty1 = $tly - 10 - 170 * $t + 40 * sin(2 * M_PI * 1.7 * $t);
        if ($tx1 < 1080 + 60) ig_zine_tape($im, $tx1, $ty1, 48 * $k, 24 * $k, 33 + 700 * $t);
        $tx2 = $brx + 390 * pow($t, 1.9); $ty2 = $bry - 90 * $t + 50 * sin(2 * M_PI * 1.2 * $t + 1);
        if ($tx2 < 1080 + 60) ig_zine_tape($im, $tx2, $ty2, 64 * $k, 24 * $k, -28 + 520 * $t);
    }
    // frames 71-73: bare wall, nothing left to see, for a beat
}

// Marker whoosh lines trailing to the right of where the card was, sweeping
// off to the right between frames 56 and 70.
function ig_zine_whoosh($im, $f) {
    if ($f < 56 || $f > 70) return;
    $ink = imagecolorallocatealpha($im, 0x16, 0x15, 0x13, (int) round(127 - 105 * ig_zine_wind($f)));
    imagesetthickness($im, 3);
    foreach ([[690, 1188, 150], [740, 1232, 180], [700, 1276, 140], [790, 1160, 120]] as $i => [$x0, $y0, $len]) {
        $ox = 14 * ($f - 56) + $i * 6;
        $px = null;
        for ($u = 0; $u <= 1.001; $u += 0.1) {
            $x = $x0 + $ox + $u * $len; $y = $y0 + 5 * sin($u * 6 + $i * 1.5);
            if ($px !== null) imageline($im, (int) round($px[0]), (int) round($px[1]), (int) round($x), (int) round($y), $ink);
            $px = [$x, $y];
        }
    }
    imagesetthickness($im, 1);
}

// A final overlay pass — faint horizontal lines the full width of the
// card — the one texture that has to be drawn last, over everything else,
// since a real CRT's scanlines sit in front of the whole picture.
function ig_scanlines($im, $w, $h, $color, $spacing = 4) {
    for ($y = 0; $y < $h; $y += $spacing) {
        imageline($im, 0, $y, $w, $y, $color);
    }
}

// A row-by-row interpolated vertical gradient — GD has no linear-gradient
// primitive, so every theme so far has hand-rolled a single-purpose alpha
// fade for one hardcoded pair of colors (the hero-to-background fades,
// ig_neon_text()'s glow). This is the general form: any two RGB colors,
// top to bottom, for anything that needs an actual gradient rather than a
// fade-to-one-color.
function ig_gradient_fill($im, $x1, $y1, $x2, $y2, $topColor, $bottomColor) {
    $h = max(1, $y2 - $y1);
    $top = imagecolorsforindex($im, $topColor);
    $bot = imagecolorsforindex($im, $bottomColor);
    for ($i = 0; $i <= $h; $i++) {
        $t = $i / $h;
        $r = (int) round($top['red']   + ($bot['red']   - $top['red'])   * $t);
        $g = (int) round($top['green'] + ($bot['green'] - $top['green']) * $t);
        $b = (int) round($top['blue']  + ($bot['blue']  - $top['blue'])  * $t);
        $row = imagecolorallocate($im, $r, $g, $b);
        imagefilledrectangle($im, $x1, $y1 + $i, $x2, $y1 + $i, $row);
    }
}

// A soft radial glow — concentric circles fading in alpha from center to
// edge, the same halo trick ig_neon_text() uses for type, applied to a
// point instead: a sun, a moon, a firefly, anything that should read as a
// light source rather than a flat drawn shape.
function ig_glow_circle($im, $cx, $cy, $r, $color, $glowColor) {
    $rgb = imagecolorsforindex($im, $glowColor);
    $steps = 5;
    for ($i = $steps; $i >= 1; $i--) {
        $rr = (int) round($r * (1 + $i * 0.35));
        $alpha = (int) round(115 - ($steps - $i) * 6);
        $c = imagecolorallocatealpha($im, $rgb['red'], $rgb['green'], $rgb['blue'], max(70, $alpha));
        imagefilledellipse($im, $cx, $cy, $rr * 2, $rr * 2, $c);
    }
    imagefilledellipse($im, $cx, $cy, $r * 2, $r * 2, $color);
}

// A softer, more natural glow than ig_glow_circle()'s flat-color rings —
// finer-grained falloff (16 steps, not 5, so the rings blend rather than
// band) and a color shift from a bright near-white core out to a warm edge
// tone, the way a real setting sun actually reads hot at the center rather
// than one flat color throughout.
function ig_glow_sun($im, $cx, $cy, $r, $coreColor, $edgeColor) {
    $core = imagecolorsforindex($im, $coreColor);
    $edge = imagecolorsforindex($im, $edgeColor);
    $steps = 16;
    for ($i = $steps; $i >= 1; $i--) {
        $t  = $i / $steps;
        $rr = (int) round($r * (1 + $t * 2.4));
        $alpha = (int) round(118 * $t);
        $rC = (int) round($edge['red']   + ($core['red']   - $edge['red'])   * (1 - $t));
        $gC = (int) round($edge['green'] + ($core['green'] - $edge['green']) * (1 - $t));
        $bC = (int) round($edge['blue']  + ($core['blue']  - $edge['blue'])  * (1 - $t));
        $c  = imagecolorallocatealpha($im, $rC, $gC, $bC, $alpha);
        imagefilledellipse($im, $cx, $cy, $rr * 2, $rr * 2, $c);
    }
    imagefilledellipse($im, $cx, $cy, $r * 2, $r * 2, $coreColor);
}

// Text with manual letter-spacing — GD's imagettftext has no tracking
// parameter, so wide-tracked labels (the one unmistakable "airport board"
// typographic tell) are drawn one character at a time, each advanced by its
// own width plus $tracking.
function ig_tracked_text($im, $size, $x, $y, $font, $text, $color, $tracking = 6) {
    $cx = $x;
    foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
        imagettftext($im, $size, 0, (int) $cx, $y, $color, $font, $ch);
        $box = imagettfbbox($size, 0, $font, $ch);
        $cx += ($box[2] - $box[0]) + $tracking;
    }
    return $cx - $tracking;
}

// Small square indicator lights evenly spaced around a frame — the Terminal
// theme's border, playing the same role Marquee's round glowing bulbs do,
// but square and dim/monochrome: an information-display bezel rather than a
// theatre marquee.
function ig_led_border($im, $x1, $y1, $x2, $y2, $spacing, $color) {
    $top   = $x2 - $x1;
    $side  = $y2 - $y1;
    $perim = 2 * $top + 2 * $side;
    $n     = max(4, (int) round($perim / $spacing));

    for ($i = 0; $i < $n; $i++) {
        $d = ($i / $n) * $perim;
        if ($d < $top) {
            $x = $x1 + $d; $y = $y1;
        } elseif ($d < $top + $side) {
            $x = $x2; $y = $y1 + ($d - $top);
        } elseif ($d < 2 * $top + $side) {
            $x = $x2 - ($d - $top - $side); $y = $y2;
        } else {
            $x = $x1; $y = $y2 - ($d - 2 * $top - $side);
        }
        imagefilledrectangle($im, (int) $x - 2, (int) $y - 2, (int) $x + 2, (int) $y + 2, $color);
    }
}

// A torn-paper edge instead of a ruled line — short segments alternating up
// and down rather than one straight stroke.
function ig_torn_line($im, $x1, $x2, $y, $color, $amplitude = 4, $segment = 14) {
    $x = $x1;
    $py = $y;
    $up = true;
    while ($x < $x2) {
        $nx = min($x2, $x + $segment);
        $ny = $y + ($up ? -$amplitude : $amplitude);
        imageline($im, (int) $x, (int) $py, (int) $nx, (int) $ny, $color);
        $x  = $nx;
        $py = $ny;
        $up = !$up;
    }
}

// One bat in flight — two shallow arcs meeting at a center point, the same
// minimalist shorthand real bat-silhouette icons use. Dusk is when they
// actually fly, so this is only ever called on the after-dark tone.
function ig_bat_mark($im, $x, $y, $size, $color) {
    imagesetthickness($im, 2);
    imagearc($im, (int) ($x - $size * 0.4), (int) $y, $size, $size, 200, 340, $color);
    imagearc($im, (int) ($x + $size * 0.4), (int) $y, $size, $size, 200, 340, $color);
    imagesetthickness($im, 1);
}

// A 35mm filmstrip's sprocket-hole edge — a side margin the full height of
// the card, punched with evenly spaced perforations, the same rect+circle-
// ends construction ig_pill() uses for a rounded shape, just oriented as a
// short vertical stadium instead of a wide horizontal one.
function ig_sprocket_edge($im, $x, $h, $stripW, $stripColor, $holeColor, $spacing = 64) {
    imagefilledrectangle($im, $x, 0, $x + $stripW, $h, $stripColor);

    $holeW = (int) round($stripW * 0.5);
    $holeH = (int) round($holeW * 1.5);
    $cx    = $x + (int) round($stripW / 2);
    $r     = (int) round($holeW / 2);

    for ($cy = (int) round($spacing / 2); $cy < $h; $cy += $spacing) {
        $top = $cy - (int) round($holeH / 2) + $r;
        $bot = $cy + (int) round($holeH / 2) - $r;
        imagefilledrectangle($im, $cx - $r, $top, $cx + $r, $bot, $holeColor);
        imagefilledellipse($im, $cx, $top, $holeW, $holeW, $holeColor);
        imagefilledellipse($im, $cx, $bot, $holeW, $holeW, $holeColor);
    }
}

// The circle-and-tick countdown leader a 35mm print used to open with — a
// small decorative corner mark, the same role Neon's REC dot or Marquee's
// bulb corner plays: one unmistakable "this is film" flourish. Four ticks
// read as a dial without trying to be a literal stopwatch face.
function ig_leader_mark($im, $cx, $cy, $r, $color) {
    imagesetthickness($im, 2);
    imageellipse($im, $cx, $cy, $r * 2, $r * 2, $color);
    imageellipse($im, $cx, $cy, (int) ($r * 1.15), (int) ($r * 1.15), $color);
    for ($i = 0; $i < 4; $i++) {
        $angle = $i * (M_PI / 2);
        $x1 = $cx + ($r * 0.55) * cos($angle);
        $y1 = $cy + ($r * 0.55) * sin($angle);
        $x2 = $cx + $r * cos($angle);
        $y2 = $cy + $r * sin($angle);
        imageline($im, (int) $x1, (int) $y1, (int) $x2, (int) $y2, $color);
    }
    imagesetthickness($im, 1);
}

// A splice mark instead of a ruled line — the dashed cut-guide a film
// editor's tape splicer prints across the frame line, not a printer's rule.
function ig_dashed_line($im, $x1, $x2, $y, $color, $dash = 10, $gap = 8) {
    for ($x = $x1; $x < $x2; $x += $dash + $gap) {
        imageline($im, (int) $x, (int) $y, (int) min($x2, $x + $dash), (int) $y, $color);
    }
}

// Downloads a poster (TMDB, w300) once and caches it — the same handful of
// repertory titles recur night after night, no reason to refetch. Returns a
// cropped-to-cover GD image sized exactly $w x $h, or null on any miss/failure
// so the caller can fall back to a placeholder rather than breaking the row.
//
// $vBias controls where the vertical crop window sits when the source is
// taller than the target (the common case: a portrait poster against a
// landscape spotlight hero) — 0.0 is the top of the poster, 1.0 the bottom,
// 0.5 (the default) is dead center, i.e. today's exact prior behavior for
// every caller that doesn't pass one. Horizontal cropping always stays
// centered; posters are essentially always portrait, so that axis was never
// the problem ig_poster_crop_bias() exists to fix.
function ig_fetch_thumb($url, $w, $h, $vBias = 0.5) {
    if (!$url) return null;

    $cacheDir = dirname(__DIR__) . '/list/poster_cache';
    if (!is_dir($cacheDir)) mkdir($cacheDir, 0775, true);
    $cacheFile = $cacheDir . '/' . md5($url) . '.jpg';

    if (!file_exists($cacheFile)) {
        // A site-root-relative path — an admin-uploaded event poster (see
        // _admin/events.php, list/fetch_screenings.php's events query) —
        // is already a file on this box. Reading it directly is simpler
        // and more reliable than a self-referential HTTP fetch, and
        // doesn't depend on the box being able to reach its own public
        // URL. Every scraped/TMDB poster is a genuine absolute URL and
        // still goes through curl exactly as before.
        if ($url[0] === '/' && ($url[1] ?? '') !== '/') {
            $data = @file_get_contents(dirname(__DIR__) . $url);
        } else {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_USERAGENT      => 'CinemaTX/1.0 (+https://cinematx.net)',
                // TMDB's own poster URLs never redirect, so this never
                // mattered until HYPERREAL_LOGO — Squarespace's static asset
                // host 301s to its actual CDN URL, and without this the
                // fetch silently returns an empty body and every Hyperreal
                // fallback card fell through to the plain initial-letter
                // placeholder.
                CURLOPT_FOLLOWLOCATION => true,
            ]);
            $data = curl_exec($ch);
            curl_close($ch);
        }
        if (!$data) return null;
        file_put_contents($cacheFile, $data);
    }

    $src = @imagecreatefromstring(file_get_contents($cacheFile));
    if (!$src) { @unlink($cacheFile); return null; }

    $srcW = imagesx($src);
    $srcH = imagesy($src);
    $thumb = imagecreatetruecolor($w, $h);

    // Every scraped/TMDB poster is an opaque JPEG, so this never mattered
    // before — but a transparent-background PNG fallback (HYPERREAL_LOGO in
    // scraper_hyperreal.php) needs its alpha preserved through the resize
    // rather than pre-blended onto imagecreatetruecolor()'s default opaque
    // black canvas. Every caller already paints $im with its own card
    // background before pasting a thumb into it, and a truecolor image's
    // alpha blending defaults to on — so a $thumb with real per-pixel alpha
    // composites correctly wherever it lands with no change at any call site.
    imagealphablending($thumb, false);
    imagesavealpha($thumb, true);

    // Cover-crop to the target ratio rather than squashing the poster.
    if ($srcW / $srcH > $w / $h) {
        $cropW = (int) round($srcH * $w / $h);
        imagecopyresampled($thumb, $src, 0, 0, (int) (($srcW - $cropW) / 2), 0, $w, $h, $cropW, $srcH);
    } else {
        $cropH = (int) round($srcW * $h / $w);
        $offsetY = (int) (($srcH - $cropH) * $vBias);
        imagecopyresampled($thumb, $src, 0, 0, 0, $offsetY, $w, $h, $srcW, $cropH);
    }
    imagedestroy($src);
    return $thumb;
}

// Where today's admin has manually repositioned a poster's spotlight-hero
// crop — keyed by the hero URL itself (md5, same identity ig_fetch_thumb()'s
// own cache file uses) rather than by date or film, since the preference
// belongs to the poster image and should carry forward every time that
// film's poster is used again, not just for today's screening of it.
// Absent key returns 0.5 (dead center, today's prior behavior) so a poster
// nobody has touched renders pixel-identical to before this existed.
function ig_poster_crop_path() {
    return dirname(__DIR__) . '/uploads/social/poster-crops.json';
}

function ig_poster_crop_read() {
    $file = ig_poster_crop_path();
    if (!file_exists($file)) return [];
    $data = json_decode(file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function ig_poster_crop_bias($posterUrl) {
    if (!$posterUrl) return 0.5;
    $crops = ig_poster_crop_read();
    $key = md5($posterUrl);
    return isset($crops[$key]) ? max(0, min(1, (float) $crops[$key])) : 0.5;
}

function ig_poster_crop_write($posterUrl, $bias) {
    if (!$posterUrl) return;
    $dir = dirname(__DIR__) . '/uploads/social';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $crops = ig_poster_crop_read();
    $crops[md5($posterUrl)] = round(max(0, min(1, (float) $bias)), 3);
    file_put_contents(ig_poster_crop_path(), json_encode($crops));
}

// ── Pagination ───────────────────────────────────────────────────────────

/**
 * Splits $films into ceil(n / $maxPerPage) pages, sized as evenly as
 * possible (no page differs from another by more than one film). Used by
 * Auto and Manual composition modes only — Default mode never paginates, it
 * keeps today's single-card "+N more" behaviour via ig_build_list_page().
 *
 * Capped at 10 pages, Instagram's carousel limit — not a real-world case for
 * a single day's screenings, but keeps the resulting API call legal.
 */
function ig_paginate(array $films, $maxPerPage, $fill = false) {
    $n = count($films);
    if ($n === 0) return [];
    // $fill: each page takes as many as it can and the last has whatever is left, rather than
    // the films being shared out evenly. The number of pages is the same either way.
    $maxPerPage = max(1, (int) $maxPerPage);
    if ($fill && $n <= 10 * $maxPerPage) return array_chunk($films, $maxPerPage);

    $pages = min(10, max(1, (int) ceil($n / max(1, $maxPerPage))));
    $base  = intdiv($n, $pages);
    $rem   = $n % $pages;

    $out = [];
    $i = 0;
    for ($p = 0; $p < $pages; $p++) {
        $size = $base + ($p < $rem ? 1 : 0);
        $out[] = array_slice($films, $i, $size);
        $i += $size;
    }
    return $out;
}

// A list panel with 2 screenings on it shouldn't use the same tiny row a
// panel with 10 needs — rows get larger as the list gets shorter and
// smaller as it grows, on 4 steps. Deliberately the one exception to "no
// shared abstraction" below: palette and decoration stay fully independent
// per theme, but duplicating this table by hand in all 8 would be a real
// maintenance hazard for zero benefit, since it's pure size math with
// nothing theme-specific in it.
//
// Row height can't just track the thumbnail — the text block (title +
// venue + time) has a legibility floor that shrinks slower than the
// thumbnail does, so past Tier 2 the text block, not the thumbnail, is
// actually the taller thing in the row (Tier 4's own $timeOffsetY sits
// below its $thumbH on purpose). rowHeight is sized to whichever is
// taller, plus a gap, not to the thumbnail alone.
//
// All four tiers fit within 876px — Terminal's own available height
// before its footer zone, the tightest of the 8 themes — so every other
// theme has a little extra room to spare rather than being the binding
// constraint. First-draft pixel values, tuned against real rendered
// output before this shipped (see the Film Forecast session that added
// this — the same "render, look, adjust" discipline as everywhere else
// in this codebase).
function ig_list_row_geometry($count) {
    static $tiers = [
        // items => [thumbW, thumbH, rowHeight, titleSize, metaSize, titleOffsetY, metaOffsetY, timeOffsetY]
        // Two lines of type a row (see ig_row_text()); timeOffsetY is the second line's too.
        4  => [113, 170, 215, 44, 28, 50, 98, 98],
        6  => [79,  118, 145, 36, 24, 42, 84, 84],
        8  => [56,  84,  108, 31, 21, 35, 71, 71],
        10 => [41,  62,  85,  27, 19, 30, 61, 61],
    ];
    $count = max(1, (int) $count);
    $tier = 1;
    foreach ($tiers as $maxItems => $t) {
        if ($count <= $maxItems) break;
        $tier++;
    }
    return [
        'tier'         => $tier,
        'thumbW'       => $t[0],
        'thumbH'       => $t[1],
        'rowHeight'    => $t[2],
        'titleSize'    => $t[3],
        'metaSize'     => $t[4],
        'titleOffsetY' => $t[5],
        'metaOffsetY'  => $t[6],
        'timeOffsetY'  => $t[7],
    ];
}

// ── A list row's small type ──────────────────────────────────────────────
//
// Each row is two lines: the title, with the director after it in the small type
// where there's room; then the showtimes and, after them, the venue. (It was three:
// title, venue and director, times. Two lines let the type be larger, for reading
// on a phone.) The times go first because they're what's wanted and, when the line
// runs out, the venue is what gets cut short, not them.

// Where a venue's named on a row. Flick Clique names the monthly series, not a place,
// so it's its location that's useful (as on the website's own poster card,
// list/index.php); every other venue with a location (Alamo, opted in per day) needs
// both to say which of five it is.
function ig_row_venue(array $film) {
    return $film['venue'] === 'Flick Clique' && $film['location']
        ? $film['location']
        : ($film['location'] ? "{$film['venue']} — {$film['location']}" : $film['venue']);
}

// Where the title line ends: the title, set in $font at $size from $x, and its print tag.
function ig_row_title_end(array $film, $size, $font, $title, $x) {
    $box = imagettfbbox($size, 0, $font, $title);
    return $x + ($box[2] - $box[0]) + ig_print_tag_reserve($film, $size);
}

// The row's small type, fitted: the director after the title line (which ends at
// $after), or null when there's no room left there for it; the times, never cut
// short (set a little smaller if they must be, to fit); the venue after the times, or,
// in the larger rows of a short list, on a line of its own under them when it won't
// fit there in full. Each is [text, x, size, line], line 0 being the title's.
function ig_row_text(array $film, $metaSize, $textX, $after, $maxW) {
    $width = fn($s, $sz) => ($b = imagettfbbox($sz, 0, IG_FONT_BODY, $s)) ? $b[2] - $b[0] : 0;
    $dir = null;
    if (!empty($film['director'])) {
        $x = $after + (int) round($metaSize * 0.8);
        $room = $textX + $maxW - $x;
        if ($room >= 5 * $metaSize) $dir = [ig_fit_text('dir. ' . $film['director'], IG_FONT_BODY, $metaSize, $room), $x, $metaSize, 0];
    }
    $times = ig_format_times($film['timestamps'] ?? [$film['timestamp']]);
    $place = ig_row_venue($film);
    // Several showings, and no room for the venue beside them: say AM and PM less often.
    if (count($film['timestamps'] ?? []) > 2 && $width($times . '  ·  ' . $place, $metaSize) > $maxW) $times = ig_format_times_short($film['timestamps']);
    $ts = $metaSize;
    if (count($film['timestamps'] ?? []) > 2 && $metaSize < 23) while ($ts > 0.85 * $metaSize && $width($times, $ts) + $width('  ·  ' . $place, $metaSize) > $maxW) $ts--;
    while ($ts > 0.75 * $metaSize && $width($times, $ts) > $maxW) $ts--;
    $times = ig_fit_text($times, IG_FONT_BODY, $ts, $maxW);
    $x = $textX + $width($times, $ts);
    $room = $textX + $maxW - $x;
    if ($metaSize >= 23 && $width('  ·  ' . $place, $metaSize) > $room) $venue = [ig_fit_text($place, IG_FONT_BODY, $metaSize, $maxW), $textX, $metaSize, 2];
    elseif ($room >= 5 * $metaSize) $venue = [ig_fit_text('  ·  ' . $place, IG_FONT_BODY, $metaSize, $room), $x, $metaSize, 1];
    else $venue = null;
    return ['dir' => $dir, 'times' => [$times, $textX, $ts, 1], 'venue' => $venue];
}

// Draws it: line 0 on the title's baseline ($titleY), line 1 on $metaY, line 2 under
// that. $draw($size, $x, $y, $color, $font, $text) is how a theme sets its type,
// imagettftext() by default; with $halo set it lays only ig_cold_halo()'s margins,
// in that ground, for a theme to draw the type over afterwards.
function ig_row_draw($im, array $row, $metaSize, $titleY, $metaY, $muted, $accent, $draw = null, $halo = null) {
    $draw ??= fn($s, $x, $y, $c, $f, $t) => imagettftext($im, $s, 0, $x, $y, $c, $f, $t);
    $ys = [$titleY, $metaY, $metaY + (int) round(1.4 * $metaSize)];
    foreach (['dir' => $muted, 'times' => $accent, 'venue' => $muted] as $k => $c) {
        if (!$row[$k]) continue;
        [$text, $x, $size, $line] = $row[$k];
        if ($halo !== null) ig_cold_halo($im, $size, (int) $x, $ys[$line], IG_FONT_BODY, $text, $halo);
        else $draw($size, (int) $x, $ys[$line], $c, IG_FONT_BODY, $text);
    }
}

// ── Themes ───────────────────────────────────────────────────────────────
//
// Every theme draws its own complete list page and feature page — no shared
// "layout with a color map" abstraction. The two designs are meant to look
// like different things, not the same skeleton recolored, and a self-
// contained function per theme is easier to read and safer to touch than
// unpicking a color parameter passed through several drawing calls. Row
// geometry no longer stays fixed across themes (see ig_list_row_geometry()
// above) — each theme now computes it from that page's own row count — but
// palette and decoration remain fully independent per theme.
const IG_THEMES = [
    'paper'     => 'Paper',
    'marquee'   => 'Marquee',
    'zine'      => 'Zine',
    'newsprint' => 'Newsprint',
    'neon'      => 'Neon',
    'terminal'  => 'Terminal',
    'darkroom'  => 'Darkroom',
    'austin'    => 'Evening in Austin',
];

// Each day of the week has its own standing theme — chosen editorially, well
// ahead of any particular day's admin session. date('w') is 0 (Sunday)
// through 6 (Saturday), already timezone-correct for whatever midnight
// timestamp a caller passes in (ig_admin_target_date()/strtotime('today')
// are both already resolved in America/Chicago). Terminal isn't part of the
// weekly rotation; it just stays reachable from the theme picker like always.
const IG_THEME_SCHEDULE = [
    0 => 'neon',       // Sunday
    1 => 'newsprint',  // Monday
    2 => 'darkroom',   // Tuesday — "Film Reel"
    3 => 'zine',       // Wednesday
    4 => 'austin',     // Thursday — "Night in Austin"
    5 => 'marquee',    // Friday
    6 => 'paper',      // Saturday
];

function ig_theme_for_date($date) {
    return IG_THEME_SCHEDULE[(int) date('w', $date)] ?? 'paper';
}

// $moreCount is screenings that exist on a *later* list page — not this
// page's own row-capacity overflow, which each renderer still tracks
// internally. Only Auto/Manual multi-page days ever pass a nonzero value;
// it's what turns the quiet "+N more" line into a "keep swiping" one.
function ig_build_list_page(array $films, $date, $theme = 'paper', $moreCount = 0, $anim = null) {
    switch ($theme) {
        // $anim (one frame of a looping version) is only honoured by themes
        // that animate — see ig_theme_animates(); the rest ignore it.
        case 'marquee':   return ig_build_list_page_marquee($films, $date, $moreCount, $anim);
        case 'zine':      return ig_build_list_page_zine($films, $date, $moreCount, $anim);
        case 'newsprint': return ig_build_list_page_newsprint($films, $date, $moreCount, $anim);
        case 'neon':      return ig_build_list_page_neon($films, $date, $moreCount, $anim);
        case 'terminal':  return ig_build_list_page_terminal($films, $date, $moreCount);
        case 'darkroom':  return ig_build_list_page_darkroom($films, $date, $moreCount, $anim);
        case 'austin':    return ig_build_list_page_austin($films, $date, $moreCount, $anim);
        default:          return ig_build_list_page_paper($films, $date, $moreCount, $anim);
    }
}

function ig_build_feature_page(array $film, $date, $theme = 'paper') {
    switch ($theme) {
        case 'marquee':   return ig_build_feature_page_marquee($film, $date);
        case 'zine':      return ig_build_feature_page_zine($film, $date);
        case 'newsprint': return ig_build_feature_page_newsprint($film, $date);
        case 'neon':      return ig_build_feature_page_neon($film, $date);
        case 'terminal':  return ig_build_feature_page_terminal($film, $date);
        case 'darkroom':  return ig_build_feature_page_darkroom($film, $date);
        case 'austin':    return ig_build_feature_page_austin($film, $date);
        default:          return ig_build_feature_page_paper($film, $date);
    }
}

// Evenly spaced "bulb" dots walking the perimeter of a rect, each a soft
// glow behind a bright core — GD has no light-bleed primitive, so the glow
// is just a larger, low-alpha circle drawn first. The marquee theme's
// signature: every page gets framed by it, list and feature alike.
function ig_marquee_bulbs($im, $x1, $y1, $x2, $y2, $spacing, $glow, $bulb, $haunted = false, $anim = null) {
    $top   = $x2 - $x1;
    $side  = $y2 - $y1;
    $perim = 2 * $top + 2 * $side;
    $n     = max(4, (int) round($perim / $spacing));
    // Animated: a marquee chase — one bulb in four at full strength,
    // stepping around the frame in distinct beats rather than gliding. The
    // count is rounded to a multiple of four so the pattern joins up at the
    // seam instead of leaving one odd gap where the loop wraps. $anim = a
    // frame spec (see ig_build_list_page_marquee()); a still render passes
    // null and is unaffected.
    if ($anim !== null) {
        $n = 4 * max(2, (int) round($n / 4));
        // One step every twelve frames (12 fps: a beat a second) — it was every six, and read as
        // frantic; the 384-frame loop is a whole number of fours of these, so it still closes.
        $step = intdiv($anim['frame'], 12) % 4;
    }

    // Haunted: a fixed, index-keyed handful of bulbs are burnt out and a
    // few more flicker at half strength. Keyed on the bulb's own position
    // rather than rand(), so the same card always renders identically — a
    // regenerated preview must match what posts.
    if ($haunted) {
        $rgb      = imagecolorsforindex($im, $glow);
        $dimGlow  = imagecolorallocatealpha($im, $rgb['red'], $rgb['green'], $rgb['blue'], 122);
        $deadBulb = imagecolorallocate($im, 0x3A, 0x36, 0x2E);
    }

    // The still's pattern is kept as it is (it is what already posts).
    // The animation uses a hash chosen for balance: an arbitrary one
    // clusters the burnt-out bulbs on some phases of the chase (the
    // original crc32('bulb'.$i) % 7 put 14 of 39 on one phase against
    // 5-6 on the others), and the sweep then visibly pulses as it
    // travels. This key was searched for at the 116-bulb count: exactly
    // four burnt-out bulbs on each of the four phases.
    $stateOf = function ($i) use ($haunted, $anim) {
        return $haunted
            ? ($anim !== null ? (crc32('mq32:' . $i) >> 7) % 7 : crc32('bulb' . $i) % 7)
            : 99;
    };

    // Weak bulbs (animation only): a few live bulbs that stay on all the
    // time but dimly, outside the chase, as if on their last legs — and the
    // first one on each phase also gutters. Searched for like the burnt-out
    // key above: eight of them, exactly two per phase and none adjacent, so
    // taking them out of the chase leaves it just as even.
    // $weakFlicker maps bulb index => whether it flickers.
    $weakFlicker = [];
    if ($anim !== null && $haunted) {
        $seenPhase = [];
        for ($i = 0; $i < $n; $i++) {
            if ($stateOf($i) === 0) continue;
            if (((crc32('wk33:' . $i) >> 8) % 14) !== 0) continue;
            $p = $i % 4;
            $weakFlicker[$i] = !isset($seenPhase[$p]);
            $seenPhase[$p] = true;
        }
    }

    for ($i = 0; $i < $n; $i++) {
        $state = $stateOf($i);
        $d = ($i / $n) * $perim;
        if ($d < $top) {
            $x = $x1 + $d; $y = $y1;
        } elseif ($d < $top + $side) {
            $x = $x2; $y = $y1 + ($d - $top);
        } elseif ($d < 2 * $top + $side) {
            $x = $x2 - ($d - $top - $side); $y = $y2;
        } else {
            $x = $x1; $y = $y2 - ($d - 2 * $top - $side);
        }
        if ($anim !== null) {
            if ($state === 0) {
                imagefilledellipse($im, (int) $x, (int) $y, 7, 7, $deadBulb);
                continue;
            }
            if (isset($weakFlicker[$i])) {
                // Steady weak bulbs sit at a low level; the flickering ones
                // wander between nearly out and a little brighter, changing
                // every other frame.
                $level = $weakFlicker[$i]
                    ? [0.10, 0.35, 0.55, 0.30][crc32('wf' . $i . ':' . intdiv($anim['frame'], 2)) % 4]
                    : 0.38;
                $rgbG = imagecolorsforindex($im, $glow);
                $weakGlow = imagecolorallocatealpha($im, $rgbG['red'], $rgbG['green'], $rgbG['blue'], 127 - (int) round(32 * $level));
                $rgbB = imagecolorsforindex($im, $bulb);
                $weakCore = imagecolorallocate(
                    $im,
                    (int) round(0x3A + ($rgbB['red']   - 0x3A) * $level * 1.2),
                    (int) round(0x36 + ($rgbB['green'] - 0x36) * $level * 1.2),
                    (int) round(0x2E + ($rgbB['blue']  - 0x2E) * $level * 1.2)
                );
                imagefilledellipse($im, (int) $x, (int) $y, 15, 15, $weakGlow);
                imagefilledellipse($im, (int) $x, (int) $y, 6, 6, $weakCore);
                continue;
            }
            // Every live bulb follows the chase, so the sweep stays regular
            // with only the burnt-out ones leaving gaps; the flickerers
            // additionally drop out now and then when it reaches them.
            $lit = ((($i - $step) % 4) + 4) % 4 === 0;
            if ($lit && $state === 1 && crc32('f' . $i . ':' . intdiv($anim['frame'], 12)) % 3 === 0) {
                $lit = false;
            }
            if ($lit) {
                imagefilledellipse($im, (int) $x, (int) $y, 20, 20, $glow);
                imagefilledellipse($im, (int) $x, (int) $y, 8, 8, $bulb);
            } else {
                imagefilledellipse($im, (int) $x, (int) $y, 12, 12, $haunted ? $dimGlow : $glow);
                imagefilledellipse($im, (int) $x, (int) $y, 5, 5, $deadBulb ?? $bulb);
            }
            continue;
        }
        if ($state === 0) {
            imagefilledellipse($im, (int) $x, (int) $y, 7, 7, $deadBulb);
        } elseif ($state === 1) {
            imagefilledellipse($im, (int) $x, (int) $y, 16, 16, $dimGlow);
            imagefilledellipse($im, (int) $x, (int) $y, 6, 6, $bulb);
        } else {
            imagefilledellipse($im, (int) $x, (int) $y, 16, 16, $glow);
            imagefilledellipse($im, (int) $x, (int) $y, 7, 7, $bulb);
        }
    }
}

// October's seasonal accents (fall + Halloween as one look, since the
// theatres around town run horror all month). Keyed on the post's own date,
// not today's, so tomorrow's preview and a regenerated card agree with what
// will actually post, and every accent drops out on its own on Nov 1.
function ig_halloween_season($date) {
    return (int) date('n', $date) === 10;
}

// November: the autumn without the Halloween. A theme joins this list once its
// November look is drawn (and animated); the rest stay plain until then.
const IG_NOVEMBER_ANIMATED = ['darkroom', 'zine'];
function ig_november($date) {
    return (int) date('n', $date) === 11;
}

// December: winter and the holidays, theme by theme, on the same terms as November.
const IG_DECEMBER_ANIMATED = ['paper', 'neon', 'newsprint', 'darkroom', 'zine', 'austin', 'marquee'];
function ig_december($date) {
    return (int) date('n', $date) === 12;
}

// A corner cobweb: spokes fanning from ($cx,$cy) across a quarter turn,
// joined by sagging rings. $sx/$sy (+1/-1) pick which corner it hangs in.
// $wobble (about -0.4..0.4) deepens or relaxes every strand's sag, so
// animating it from frame to frame makes the web shiver as if in a breeze;
// 0, the default, is the still web.
function ig_cobweb($im, $cx, $cy, $len, $color, $sx = 1, $sy = 1, $wobble = 0.0) {
    $angles = [0, 22.5, 45, 67.5, 90];
    $pt = function ($deg, $r) use ($cx, $cy, $sx, $sy) {
        $rad = deg2rad($deg);
        return [$cx + $sx * $r * cos($rad), $cy + $sy * $r * sin($rad)];
    };
    foreach ($angles as $a) {
        [$x, $y] = $pt($a, $len);
        imageline($im, (int) $cx, (int) $cy, (int) $x, (int) $y, $color);
    }
    foreach ([0.26, 0.46, 0.68, 0.92] as $f) {
        for ($k = 0; $k < count($angles) - 1; $k++) {
            [$x1, $y1] = $pt($angles[$k], $len * $f);
            [$x2, $y2] = $pt($angles[$k + 1], $len * $f);
            // Each strand is a short polyline bowed toward the corner — a
            // chord with a sine-shaped dip, so it hangs in a smooth curve
            // instead of kinking at a single pulled-in midpoint.
            $sag = 0.09 * $len * $f * (1 + $wobble);
            $px = $x1; $py = $y1;
            for ($s = 1; $s <= 6; $s++) {
                $t  = $s / 6;
                $bx = $x1 + ($x2 - $x1) * $t;
                $by = $y1 + ($y2 - $y1) * $t;
                $dx = $cx - $bx; $dy = $cy - $by;
                $d  = max(1.0, sqrt($dx * $dx + $dy * $dy));
                $dip = $sag * sin(M_PI * $t);
                $qx = $bx + $dx / $d * $dip;
                $qy = $by + $dy / $d * $dip;
                imageline($im, (int) round($px), (int) round($py), (int) round($qx), (int) round($qy), $color);
                $px = $qx; $py = $qy;
            }
        }
    }
}

// A small, calm cloud — the storm cloud's palette without the rain or lightning — that
// can sit across the edge of the moon. Slightly see-through, so the moon shows
// at its rim. $s scales it (1 is about 100 px wide).
function ig_moon_cloud($im, $cx, $cy, $s) {
    $body  = imagecolorallocatealpha($im, 0x3B, 0x40, 0x52, 12);
    $under = imagecolorallocatealpha($im, 0x2B, 0x2F, 0x3E, 12);
    $rim   = imagecolorallocatealpha($im, 0x9A, 0xA2, 0xC4, 92);
    $e = fn($dx, $dy, $w, $h, $c) => imagefilledellipse($im, (int) round($cx + $dx * $s), (int) round($cy + $dy * $s), max(2, (int) round($w * $s)), max(2, (int) round($h * $s)), $c);
    $e(6, 12, 100, 26, $under);
    foreach ([[-28, 6, 40], [-6, -6, 52], [22, -2, 44], [40, 8, 32]] as [$dx, $dy, $d]) $e($dx, $dy, $d, $d, $body);
    $e(6, 10, 98, 22, $body);
    foreach ([[-6, -6, 52], [22, -2, 44]] as [$dx, $dy, $d]) {
        imagearc($im, (int) round($cx + $dx * $s), (int) round($cy + $dy * $s), max(2, (int) round($d * $s)), max(2, (int) round($d * $s)), 200, 340, $rim);
    }
}

// One autumn leaf, $len px long, turned $rot, tipped over by $flip (0..1: edge-on to full
// face) as if tumbling in the air.
function ig_autumn_leaf($im, $x, $y, $len, $rot, $flip, $color, $vein) {
    $pts = []; $back = [];
    for ($i = 0; $i <= 8; $i++) {
        $u = -1 + $i / 4;
        $w = $len * 0.27 * pow(max(0.0, 1 - $u * $u), 0.75) * (0.25 + 0.75 * $flip) * (1 + 0.18 * $u);
        $pts[]  = [$u * $len / 2, -$w];
        $back[] = [$u * $len / 2, $w];
    }
    $poly = [];
    foreach (array_merge($pts, array_reverse($back)) as [$lx, $ly]) {
        $poly[] = (int) round($x + $lx * cos($rot) - $ly * sin($rot));
        $poly[] = (int) round($y + $lx * sin($rot) + $ly * cos($rot));
    }
    imagefilledpolygon($im, $poly, $color);
    imageline($im, (int) round($x - 0.62 * $len * cos($rot)), (int) round($y - 0.62 * $len * sin($rot)), (int) round($x + 0.4 * $len * cos($rot)), (int) round($y + 0.4 * $len * sin($rot)), $vein);
}

// How hard the wind is blowing on frame $f of a $T-frame loop, 0 (a faint drift) to 1 (the
// peak of the big gust): one gust a third of the way in that builds, peaks and dies away, and
// a smaller one near the end. Built as a table so it closes on the loop's seam.
function ig_marquee_gust($f, $T) {
    static $cache = [];
    if (!isset($cache[$T])) {
        $tab = [];
        for ($i = 0; $i < $T; $i++) {
            $g = 0.0;
            foreach ([[0.333, 1.0, 0.09], [0.743, 0.55, 0.07]] as [$c, $a, $w]) {   // centre, strength, width (fractions of the loop)
                $d = abs($i / $T - $c); $d = min($d, 1 - $d);
                $g += $a * exp(-pow($d / $w, 2));
            }
            $tab[$i] = min(1.0, $g);
        }
        $cache[$T] = $tab;
    }
    return $cache[$T][((int) $f) % $T];
}

// One leaf's whole flight, worked out frame by frame from its own spawn: it falls on a slant
// under its own weight, is pushed (and lifted) along by the gusts, flutters, and tumbles. It
// starts fully off the card and the flight ends the moment it has left the card again — nothing
// fades — so if it would not get out in time (a drifter that falls too slowly to reach the bottom
// in one loop) it is sped up until it does. Sets $L['path'] (x, y, turn, flip per frame of its
// life) and $L['exit'] (how many frames it is on screen).
function ig_marquee_leaf_path(array &$L, $T, $w) {
    for ($try = 0; $try < 18; $try++) {
        $x = $L['x']; $y = $L['y']; $rot = $L['seed']; $ph = $L['seed']; $dir = $L['seed'] > 3.14 ? 1 : -1;
        $path = []; $entered = false; $exit = null;
        for ($n = 0; $n < $T; $n++) {
            $g = ig_marquee_gust(($L['s'] + $n) % $T, $T);
            $x += $L['vx'] + $L['push'] * pow($g, 1.1);
            // Gravity keeps working while the wind blows — a gust leans a leaf over, it does not lift it
            // out of the fall — and a leaf in the gust is tumbled down faster, so it goes right and down at once.
            $y += $L['vy'] * (1 + 0.8 * $g);
            $rot += $dir * (0.04 + 0.2 * $g);
            $ph  += 0.10 + 0.12 * $g;
            $px = $x + 14 * sin(0.11 * $n + $L['seed'] * 6) * (1 - 0.6 * $g);
            $py = $y + 5 * sin(0.17 * $n + $L['seed'] * 3);
            $path[$n] = [$px, $py, $rot, $ph];
            $inside = $px > -45 && $px < $w + 45 && $py > -45 && $py < 1395;
            if ($inside) $entered = true;
            elseif ($entered) { $exit = $n; break; }
        }
        if ($exit !== null && $exit < $T - 4) { $L['exit'] = $exit; $L['path'] = $path; return; }
        $L['vx'] *= 1.12; $L['vy'] *= 1.12;
    }
    $L['exit'] = 0; $L['path'] = [];
}

// The leaves in the breeze: drifters falling from the top all through the loop, and leaves the
// gusts catch at the left edge and carry across the listings. Every leaf's flight is a function
// of the frame, so the loop closes.
function ig_marquee_leaves($im, $w, $anim, $palette = null) {
    $T = $anim['frames']; $f = $anim['frame'] % $T;
    static $leaves = null;
    if ($leaves === null) {
        $h = fn($k, $n = 100) => crc32($k) % $n;
        $leaves = [];
        for ($i = 0; $i < 4; $i++) {             // drifters, in from above
            $leaves[] = ['s' => (int) round($i * 0.25 * $T) + $h("as$i", 12), 'x' => 50 + $h("ax$i", 900), 'y' => -70,
                'vx' => 0.45 + $h("avx$i", 80) / 100, 'vy' => 2.2 + $h("avy$i", 150) / 100, 'push' => 9 + $h("ap$i", 6), 'lift' => 0,
                'size' => 28 + $h("az$i", 12), 'col' => $i % 4, 'seed' => $h("ad$i", 628) / 100];
        }
        // Carried in on the gusts: the first wave catches the leaves in the air, and a second comes in
        // right behind it as the wind drops, so the card never empties.
        foreach ([[0.28, 6, 13], [0.365, 5, 11], [0.70, 3, 11], [0.80, 3, 9]] as $g => [$at, $n, $push]) {
            for ($i = 0; $i < $n; $i++) {
                $leaves[] = ['s' => (int) round(($at - 0.045) * $T) + $h("bs$g$i", 22), 'x' => -70, 'y' => 250 + (int) round($i * (880 / $n)) + $h("by$g$i", 50),
                    'vx' => 0.9, 'vy' => 1.5 + $h("bvy$g$i", 60) / 100, 'push' => $push + $h("bp$g$i", 6), 'lift' => 0,
                    'size' => 30 + $h("bz$g$i", 10), 'col' => ($i + $g) % 4, 'seed' => $h("bd$g$i", 628) / 100];
            }
        }
        foreach ($leaves as $i => $L) { ig_marquee_leaf_path($L, $T, $w); $leaves[$i] = $L; }
    }
    $palette ??= [[0xB6, 0x48, 0x1A], [0xE0, 0x96, 0x2B], [0xCC, 0x6A, 0x1E], [0x8C, 0x4A, 0x1E]];

    // a faint rush of wind lines across the page while a gust blows
    $gust = ig_marquee_gust($f, $T);
    if ($gust > 0.06) {
        for ($j = 0; $j < 12; $j++) {
            $x = fmod($f * 17 + $j * 211, $w + 420) - 210; $y = 150 + $j * 96 + (crc32("wl$j") % 40); $len = 80 + 170 * $gust;
            $c = imagecolorallocatealpha($im, 0xB5, 0xAF, 0xA0, (int) round(127 - 56 * $gust));
            imagesetthickness($im, 2);
            imageline($im, (int) $x, (int) $y, (int) ($x + $len * 0.5), (int) ($y - 3), $c);
            imageline($im, (int) ($x + $len * 0.5), (int) ($y - 3), (int) ($x + $len), (int) ($y + 2), $c);
            imagesetthickness($im, 1);
        }
    }

    foreach ($leaves as $L) {
        $n = ($f - $L['s'] + $T) % $T;
        if ($n >= $L['exit']) continue;
        [$x, $y, $rot, $ph] = $L['path'][$n];
        [$cr, $cg, $cb] = $palette[$L['col']];
        ig_autumn_leaf($im, $x, $y, $L['size'], $rot, 0.45 + 0.55 * abs(cos($ph)), imagecolorallocate($im, $cr, $cg, $cb), imagecolorallocate($im, 0x3A, 0x1A, 0x08));
    }
}

// A small storm cloud centred on ($cx,$cy), about 100px wide: rain streaks
// under it and a lightning bolt. A still shows the cloud with one bolt
// frozen mid-strike; an animation ($anim = ['frame', 'frames']) strikes
// twice per loop — the cloud and a halo flare for the frames the bolt is
// up — while the rain falls eight cycles per loop so it closes cleanly.
function ig_storm_cloud($im, $cx, $cy, $anim = null) {
    $t = $anim !== null ? $anim['frame'] / $anim['frames'] : 0.0;
    // Rain falls at a 4-second loop's pace however long the loop is (see $k
    // in ig_build_list_page_marquee()); the strikes are timed separately.
    $k = $anim !== null ? ($anim['frames'] / $anim['fps']) / 4 : 1;

    // Which bolt is up, if any: 0 none, 1 first strike, 2 second.
    $bolt = 0;
    if ($anim === null)                   $bolt = 1;
    // Two strikes, each up for exactly 3 frames (a quarter-second): frames
    // 20-22 and 62-64 of the 96-frame loop — slow weather, quick flash.
    elseif ($t >= 20 / 96 && $t < 23 / 96) $bolt = 1;
    elseif ($t >= 62 / 96 && $t < 65 / 96) $bolt = 2;
    $flash = $anim !== null && $bolt > 0;

    if ($flash) {
        foreach ([46, 34, 22] as $rad) {
            imagefilledellipse($im, $cx + ($bolt === 2 ? 30 : 8), $cy + 46, $rad * 2, $rad * 2, imagecolorallocatealpha($im, 0xFF, 0xF0, 0xB0, 122));
        }
    }

    $body  = $flash ? imagecolorallocate($im, 0x8A, 0x91, 0xB0) : imagecolorallocate($im, 0x3B, 0x40, 0x52);
    $under = $flash ? imagecolorallocate($im, 0x6A, 0x71, 0x90) : imagecolorallocate($im, 0x2B, 0x2F, 0x3E);
    $rim   = imagecolorallocatealpha($im, 0x9A, 0xA2, 0xC4, 90);

    // Flat-bottomed cumulus: a shaded base, then overlapping puffs on top.
    imagefilledellipse($im, $cx + 6, $cy + 12, 100, 26, $under);
    foreach ([[-28, 6, 40], [-6, -6, 52], [22, -2, 44], [40, 8, 32]] as [$dx, $dy, $d]) {
        imagefilledellipse($im, $cx + $dx, $cy + $dy, $d, $d, $body);
    }
    imagefilledellipse($im, $cx + 6, $cy + 10, 98, 22, $body);
    foreach ([[-6, -6, 52], [22, -2, 44]] as [$dx, $dy, $d]) {
        imagearc($im, $cx + $dx, $cy + $dy, $d, $d, 200, 340, $rim);
    }

    // Rain: six short streaks that wrap from the cloud's base down to just
    // above the date headline.
    $rain = imagecolorallocatealpha($im, 0x9F, 0xB4, 0xE0, 60);
    $yTop = $cy + 26;
    $span = 44;
    foreach ([-34, -17, 0, 17, 34, 50] as $k => $dx) {
        $phase = fmod($k * 0.23, 1.0);
        $y = $yTop + (fmod($t * 8 * $k + $phase, 1.0)) * $span;
        imageline($im, $cx + $dx, (int) $y, $cx + $dx - 3, (int) $y + 10, $rain);
    }

    if ($bolt > 0) {
        $shape = $bolt === 1
            ? [[10, 26], [-4, 46], [5, 46], [-10, 70], [16, 40], [6, 40], [18, 26]]
            : [[40, 26], [54, 44], [45, 44], [58, 68], [32, 40], [42, 40], [30, 26]];
        $pts = [];
        foreach ($shape as [$dx, $dy]) { $pts[] = $cx + $dx; $pts[] = $cy + $dy; }
        imagefilledpolygon($im, $pts, imagecolorallocate($im, 0xFF, 0xF3, 0xB0));
    }
}

// A spider seen from above, head up: a small thorax, a larger abdomen below it
// and eight two-jointed legs (knees raised, feet planted). $size is roughly the
// width of the abdomen; the legs reach about 1.4x that to either side.
// ($x,$y) is where a hanging spider's thread ends and the body begins — pass
// $thread > 0 for a line from ($x,$y-$thread) down to it, 0 for a spider
// sitting or crawling on something. $mark, when given, paints a black widow's
// hourglass on the abdomen in that colour.
// Animation hooks, both off by default (the still is unchanged): $anchorX
// moves the top of the thread to a different x than the body, so a swinging
// spider hangs from a fixed point on an angled line; $legPhase (radians)
// makes the legs twitch, each at its own offset around that phase.
function ig_spider($im, $x, $y, $thread, $size, $color, $mark = null, $anchorX = null, $legPhase = null) {
    $s  = $size;
    $tx = $x;            $ty = $y + 0.22 * $s;   // thorax centre
    $ax = $x;            $ay = $y + 0.80 * $s;   // abdomen centre

    if ($thread > 0) {
        imageline($im, (int) round($anchorX ?? $x), (int) round($y - $thread), (int) round($x), (int) round($ty), $color);
    }

    // [root, knee, foot] per leg, in units of $s from the thorax centre,
    // mirrored for the other side. Front legs reach up and out, the rear
    // pair sweeps back and down.
    $legs = [
        [[0.12, -0.08], [0.70, -0.64], [1.22, -0.26]],
        [[0.18,  0.00], [0.86, -0.26], [1.42,  0.26]],
        [[0.18,  0.08], [0.86,  0.30], [1.34,  0.86]],
        [[0.14,  0.14], [0.62,  0.72], [0.94,  1.42]],
    ];
    imagesetthickness($im, max(1, (int) round($s / 11)));
    foreach ([1, -1] as $m) {
        foreach ($legs as $li => [$r, $k, $f]) {
            $rx = $tx + $m * $r[0] * $s; $ry = $ty + $r[1] * $s;
            $kx = $tx + $m * $k[0] * $s; $ky = $ty + $k[1] * $s;
            $fx = $tx + $m * $f[0] * $s; $fy = $ty + $f[1] * $s;
            if ($legPhase !== null) {
                // Opposite sides twitch in opposition and each pair a beat
                // apart, so the legs ripple rather than all bobbing together.
                $ph  = $legPhase + $li * 1.1 + ($m < 0 ? M_PI : 0);
                $ky += 0.05 * $s * sin($ph);
                $fy += 0.11 * $s * sin($ph + 0.7);
            }
            imageline($im, (int) round($rx), (int) round($ry), (int) round($kx), (int) round($ky), $color);
            imageline($im, (int) round($kx), (int) round($ky), (int) round($fx), (int) round($fy), $color);
        }
    }
    imagesetthickness($im, 1);

    imagefilledellipse($im, (int) round($ax), (int) round($ay), (int) round(0.95 * $s), (int) round(1.15 * $s), $color);
    imagefilledellipse($im, (int) round($tx), (int) round($ty), (int) round(0.6 * $s), (int) round(0.58 * $s), $color);

    if ($mark !== null) {
        $hw = 0.15 * $s; $hh = 0.24 * $s;
        imagefilledpolygon($im, [
            (int) round($ax - $hw), (int) round($ay - $hh), (int) round($ax + $hw), (int) round($ay - $hh), (int) round($ax), (int) round($ay),
        ], $mark);
        imagefilledpolygon($im, [
            (int) round($ax - $hw), (int) round($ay + $hh), (int) round($ax + $hw), (int) round($ay + $hh), (int) round($ax), (int) round($ay),
        ], $mark);
    }
}

// Smoothstep: 0 -> 1 with zero slope at both ends, for motion that eases in
// and out.
function ig_ease($x) {
    $x = max(0.0, min(1.0, $x));
    return $x * $x * (3 - 2 * $x);
}

// A four-point sparkle at ($x,$y), $size px from centre to tip: two thin
// diamonds crossed. $color should already carry whatever alpha it needs.
function ig_glint($im, $x, $y, $size, $color) {
    $n = 0.2 * $size;
    imagefilledpolygon($im, [(int) round($x), (int) round($y - $size), (int) round($x + $n), (int) round($y),
                             (int) round($x), (int) round($y + $size), (int) round($x - $n), (int) round($y)], $color);
    imagefilledpolygon($im, [(int) round($x - $size), (int) round($y), (int) round($x), (int) round($y - $n),
                             (int) round($x + $size), (int) round($y), (int) round($x), (int) round($y + $n)], $color);
}

// The point where a cobweb's spoke at $deg meets its ring at fraction $f of
// $len — the same geometry ig_cobweb() uses, so a glint placed here sits on
// a real junction of the web it was asked about.
function ig_web_junction($cx, $cy, $len, $sx, $sy, $deg, $f) {
    $rad = deg2rad($deg);
    return [$cx + $sx * $len * $f * cos($rad), $cy + $sy * $len * $f * sin($rad)];
}

// A tiny spider facing $heading (radians; 0 is up, increasing clockwise on
// screen), seen from above like ig_spider() but turned to face where it is
// going. Drawn as rotated polygons rather than ig_spider()'s axis-aligned
// ellipses, which is why it is its own function: ig_spider() has to stay
// byte-for-byte what the stills were drawn with. $legPhase (radians) runs the
// legs and $scuttle (0..1) says how hard — full when walking, a gentle
// paddle when turning on the spot.
function ig_spider_crawl($im, $x, $y, $size, $color, $heading, $legPhase, $scuttle) {
    $co = cos($heading); $si = sin($heading); $s = $size;
    $P = fn($lx, $ly) => [$x + ($lx * $co - $ly * $si) * $s, $y + ($lx * $si + $ly * $co) * $s];
    $ellipse = function ($lx, $ly, $rx, $ry) use ($im, $P, $color) {
        $pts = [];
        for ($i = 0; $i < 20; $i++) { $a = 2 * M_PI * $i / 20; [$px, $py] = $P($lx + $rx * cos($a), $ly + $ry * sin($a)); $pts[] = (int) round($px); $pts[] = (int) round($py); }
        imagefilledpolygon($im, $pts, $color);
    };
    $legs = [
        [[0.12, -0.08], [0.70, -0.64], [1.22, -0.26]],
        [[0.18,  0.00], [0.86, -0.26], [1.42,  0.26]],
        [[0.18,  0.08], [0.86,  0.30], [1.34,  0.86]],
        [[0.14,  0.14], [0.62,  0.72], [0.94,  1.42]],
    ];
    imagesetthickness($im, max(1, (int) round($s / 9)));
    foreach ([1, -1] as $m) {
        foreach ($legs as $li => [$r, $k, $f]) {
            // Alternate legs lift in turn (the tripod gait): each leg's foot
            // swings fore and aft on its own beat.
            $ph = $legPhase + $li * 1.6 + ($m < 0 ? M_PI : 0);
            $swing = $scuttle * 0.28 * sin($ph);
            [$ax, $ay] = $P($m * $r[0], $r[1]);
            [$bx, $by] = $P($m * $k[0], $k[1] + 0.5 * $swing);
            [$cx2, $cy2] = $P($m * $f[0], $f[1] + $swing);
            imageline($im, (int) round($ax), (int) round($ay), (int) round($bx), (int) round($by), $color);
            imageline($im, (int) round($bx), (int) round($by), (int) round($cx2), (int) round($cy2), $color);
        }
    }
    imagesetthickness($im, 1);
    $ellipse(0, 0.58, 0.48, 0.58);
    $ellipse(0, 0.0, 0.30, 0.29);
}

// A plain pumpkin sitting on $baseY, $r px from its centre to either side
// (so 2*$r wide, about 1.75*$r tall): overlapping lobes for the ribs, a
// darker outline on each, and a short stem. Drawn bottom-anchored so two
// different sizes line up on the same ground without hand-tuning each cy.
function ig_pumpkin($im, $cx, $baseY, $r, $face = false, $anim = null) {
    $shade = imagecolorallocate($im, 0xB0, 0x4A, 0x0E);
    $mid   = imagecolorallocate($im, 0xD9, 0x6A, 0x18);
    $base  = imagecolorallocate($im, 0xEC, 0x7E, 0x22);
    $light = imagecolorallocate($im, 0xF5, 0x95, 0x38);
    $stem  = imagecolorallocate($im, 0x5E, 0x6B, 0x2A);

    $hMax = (int) round(1.75 * $r);
    $cy   = (int) round($baseY - $hMax / 2);

    // [dx, width, height, fill] — outermost lobes first so the centre rib
    // lands on top.
    $lobes = [
        [-0.64, 0.96, 1.52, $mid],  [0.64, 0.96, 1.52, $mid],
        [-0.34, 1.20, 1.68, $base], [0.34, 1.20, 1.68, $base],
        [0.0,   1.10, 1.75, $light],
    ];
    foreach ($lobes as [$dx, $wf, $hf, $fill]) {
        $x = (int) round($cx + $dx * $r);
        $h = (int) round($hf * $r);
        imagefilledellipse($im, $x, $cy, (int) round($wf * $r), $h, $fill);
        imageellipse($im, $x, $cy, (int) round($wf * $r), $h, $shade);
    }

    // The face is cut out as solid black shapes: they sit against the
    // orange rind, so they read as holes even on the near-black card. (A
    // glowing face was tried first; every amber shade either washed into
    // the rind or needed a halo.) $glow keeps its name from that version.
    if ($face) {
        $glow = imagecolorallocate($im, 0x0B, 0x0A, 0x08);
        $poly = function (array $rel, $color, $scale = 1.0, $center = null) use ($im, $cx, $cy, $r) {
            // Scaled about the vertex average unless told otherwise; the
            // jagged grin's vertex average sits well off its visual centre,
            // so it passes its own.
            [$mx, $my] = $center ?? [array_sum(array_column($rel, 0)) / count($rel), array_sum(array_column($rel, 1)) / count($rel)];
            $pts = [];
            foreach ($rel as [$px, $py]) {
                $pts[] = (int) round($cx + ($mx + ($px - $mx) * $scale) * $r);
                $pts[] = (int) round($cy + ($my + ($py - $my) * $scale) * $r);
            }
            imagefilledpolygon($im, $pts, $color);
        };
        $features = [
            'eyeL'  => [[-0.66, -0.02], [-0.20, -0.02], [-0.43, -0.46]],
            'eyeR'  => [[ 0.20, -0.02], [ 0.66, -0.02], [ 0.43, -0.46]],
            'nose'  => [[-0.10,  0.20], [ 0.10,  0.20], [ 0.00,  0.03]],
            'grin'  => [
                [-0.66, 0.30], [-0.42, 0.44], [-0.26, 0.30], [-0.10, 0.46], [0.06, 0.30],
                [ 0.22, 0.46], [ 0.40, 0.30], [ 0.66, 0.28], [0.50, 0.60], [0.20, 0.70],
                [-0.20, 0.70], [-0.50, 0.60],
            ],
        ];

        if ($anim === null) {
            foreach ($features as $rel) $poly($rel, $glow);
        } else {
            // Candle-lit: each cutout keeps its black silhouette (so the
            // shape stays readable against the rind — a flat amber fill
            // washes straight into it) with a flame inside that flickers
            // across a narrow band of warm yellows. A slow swell (whole
            // cycles per loop, so it closes) plus a quick per-frame jitter —
            // the jitter is what reads as flame rather than a pulse.
            $t = $anim['frame'] / $anim['frames'];
            // One flame for the whole face — a single brightness shared by
            // every cutout, since it is one candle lighting all of them —
            // kept to a narrow, mostly-bright range so it reads as a gentle
            // flicker rather than a strobe.
            // The swell's cycle counts scale with the loop's length in
            // seconds (0.75 and 1.75 cycles a second), so the flame keeps
            // its speed however long the loop is; the jitter is per frame.
            $secs   = $anim['frames'] / $anim['fps'];
            $swell  = 0.05 * sin(2 * M_PI * (0.75 * $secs * $t)) + 0.03 * sin(2 * M_PI * (1.75 * $secs * $t));
            $jitter = ((crc32('flame:' . $anim['frame']) % 100) / 100 - 0.5) * 0.14;
            $b = max(0.0, min(1.0, 0.80 + $swell + $jitter));
            $lights = [];
            foreach ($features as $rel) $lights[] = [$rel, $b];
            // A faint spill of light onto the rind around each cut, then the
            // black cutouts, then the flames inside them.
            $grinCenter = [0.0, 0.48];
            foreach ($lights as [$rel, $b]) {
                $isGrin = count($rel) > 6;
                $poly($rel, imagecolorallocatealpha($im, 0xFF, 0xC8, 0x50, 125 - (int) round(10 * $b)), 1.3, $isGrin ? $grinCenter : null);
            }
            foreach ($lights as [$rel, $b]) $poly($rel, $glow);
            foreach ($lights as [$rel, $b]) {
                $isGrin = count($rel) > 6;
                $flame = imagecolorallocate(
                    $im,
                    (int) round(0x8A + (0xFF - 0x8A) * $b),
                    (int) round(0x2E + (0xE0 - 0x2E) * $b),
                    (int) round(0x04 + (0x70 - 0x04) * $b)
                );
                $poly($rel, $flame, $isGrin ? 0.82 : 0.68, $isGrin ? $grinCenter : null);
            }
        }
    }

    $stemW = max(4, (int) round(0.30 * $r));
    $stemH = max(6, (int) round(0.40 * $r));
    $top   = $cy - (int) round($hMax / 2);
    imagefilledpolygon($im, [
        $cx - (int) round($stemW / 2) - 1, $top + 2,
        $cx - (int) round($stemW / 2) + 2, $top - $stemH,
        $cx + (int) round($stemW / 2) + 3, $top - $stemH + 2,
        $cx + (int) round($stemW / 2),     $top + 2,
    ], $stem);
}

// A filled bat silhouette, wings spread, ~$size px across half-span. Drawn
// as polygons rather than ig_bat_mark()'s two arcs — those read as distant
// birds, this reads as a bat at close range.
function ig_bat_silhouette($im, $x, $y, $size, $color, $flap = 0.0) {
    $wing = [[0.12, -0.10], [0.55, -0.42], [1.0, -0.30], [0.86, 0.0], [0.76, 0.26], [0.55, 0.06], [0.35, 0.30], [0.15, 0.12]];
    foreach ([1, -1] as $m) {
        $pts = [];
        foreach ($wing as [$wx, $wy]) {
            // $flap (-1..1) swings the wings: raised at 1, lowered at -1,
            // the tips moving most and the root not at all. 0 is the
            // original spread-wing pose.
            $pts[] = (int) round($x + $m * $wx * $size);
            $pts[] = (int) round($y + ($wy - $flap * $wx * 0.7) * $size);
        }
        imagefilledpolygon($im, $pts, $color);
        imagefilledpolygon($im, [
            (int) round($x + $m * 0.10 * $size), (int) round($y - 0.12 * $size),
            (int) round($x + $m * 0.09 * $size), (int) round($y - 0.34 * $size),
            (int) round($x),                     (int) round($y - 0.14 * $size),
        ], $color);
    }
    imagefilledellipse($im, (int) $x, (int) $y, (int) round(0.26 * $size), (int) round(0.46 * $size), $color);
}

// A point a fraction $u (0..1) of the way, by distance, along the smooth
// (Catmull-Rom) curve through the waypoints $pts, with the unit normal there
// (to the right of the direction of travel) — so a flyer can be wobbled
// sideways. Constant speed, which a bat's flight is not far from.
function ig_path_point(array $pts, $u) {
    $n = count($pts);
    $at = fn($i) => $pts[max(0, min($n - 1, $i))];
    $samples = [];
    for ($i = 0; $i < $n - 1; $i++) {
        [$p0, $p1, $p2, $p3] = [$at($i - 1), $at($i), $at($i + 1), $at($i + 2)];
        for ($k = 0; $k < 24; $k++) {
            $t = $k / 24; $t2 = $t * $t; $t3 = $t2 * $t;
            $samples[] = [
                0.5 * (2 * $p1[0] + (-$p0[0] + $p2[0]) * $t + (2 * $p0[0] - 5 * $p1[0] + 4 * $p2[0] - $p3[0]) * $t2 + (-$p0[0] + 3 * $p1[0] - 3 * $p2[0] + $p3[0]) * $t3),
                0.5 * (2 * $p1[1] + (-$p0[1] + $p2[1]) * $t + (2 * $p0[1] - 5 * $p1[1] + 4 * $p2[1] - $p3[1]) * $t2 + (-$p0[1] + 3 * $p1[1] - 3 * $p2[1] + $p3[1]) * $t3),
            ];
        }
    }
    $samples[] = $pts[$n - 1];
    $cum = [0.0];
    for ($i = 1; $i < count($samples); $i++) $cum[] = $cum[$i - 1] + hypot($samples[$i][0] - $samples[$i - 1][0], $samples[$i][1] - $samples[$i - 1][1]);
    $d = $u * $cum[count($cum) - 1];
    $i = 1; while ($i < count($cum) - 1 && $cum[$i] < $d) $i++;
    $f = ($d - $cum[$i - 1]) / max(1e-9, $cum[$i] - $cum[$i - 1]);
    $x = $samples[$i - 1][0] + ($samples[$i][0] - $samples[$i - 1][0]) * $f;
    $y = $samples[$i - 1][1] + ($samples[$i][1] - $samples[$i - 1][1]) * $f;
    $dx = $samples[$i][0] - $samples[$i - 1][0]; $dy = $samples[$i][1] - $samples[$i - 1][1]; $l = max(1e-9, hypot($dx, $dy));
    return [$x, $y, -$dy / $l, $dx / $l];
}

// ── December's paper: late fall in Austin ────────────────────────────────
// Grackles on a wire across the header, and copper bluestem in the bottom corner.

// One great-tailed grackle cut from paper, feet at ($fx, $fy), $s pixels to the unit. $face is
// -1 to look left, 1 to look right. $p poses it: 'tail' (radians, positive droops), 'bill'
// (radians, positive tips the head up), 'open' (0..1, the beak as it calls), 'tilt' (the whole
// bird), and 'flap' (-1..1, wings down..up; absent when perched). Drawn at four times the size
// and scaled down, over a soft shadow.
function ig_paper_grackle($im, $fx, $fy, $s, $face, array $p = []) {
    $p += ['tail' => 0.0, 'bill' => 0.0, 'open' => 0.0, 'tilt' => 0.0, 'flap' => null];
    $k = 4; $half = (int) ceil(112 * $s); $S = $half * 2 * $k;
    $T = imagecreatetruecolor($S, $S); imagesavealpha($T, true); imagealphablending($T, false);
    imagefill($T, 0, 0, imagecolorallocatealpha($T, 0, 0, 0, 127));
    $ix = (int) floor($fx); $iy = (int) floor($fy); $dx = $fx - $ix; $dy = $fy - $iy;

    $turn = function ($pt, $a, $cx, $cy) {
        $x = $pt[0] - $cx; $y = $pt[1] - $cy;
        return [$cx + $x * cos($a) - $y * sin($a), $cy + $x * sin($a) + $y * cos($a)];
    };
    $body = fn($pt) => $turn($pt, $p['tilt'], 0, -26);
    $head = fn($pt) => $body($turn($pt, $p['bill'], -14, -40));
    $tail = fn($pt) => $body($turn($pt, $p['tail'], 14, -24));
    $dev  = fn($pt, $ox, $oy) => [(int) round(($half + $dx + ($face < 0 ? $pt[0] : -$pt[0]) * $s + $ox) * $k), (int) round(($half + $dy + $pt[1] * $s + $oy) * $k)];

    $shapes = [];   // [points, colour key]
    $add = function (array $pts, $c, $map) use (&$shapes) { $shapes[] = [array_map($map, $pts), $c]; };
    $oval = function ($cx, $cy, $rx, $ry) { $o = []; for ($i = 0; $i < 20; $i++) $o[] = [$cx + $rx * cos($i * M_PI / 10), $cy + $ry * sin($i * M_PI / 10)]; return $o; };

    // wings in flight are hinged at the shoulder; the far one is drawn first, behind everything
    $wing = null;
    if ($p['flap'] !== null) {
        $sh = $body([-6, -36]); $f = $p['flap'];
        $g = 1 - min(1.0, abs($f));   // mid-stroke, the wing sweeps back rather than vanishing edge-on
        $wing = fn($ox, $len) => [[$sh[0] - 10 + $ox, $sh[1]], [$sh[0] + $ox, $sh[1] - 38 * $f * $len - 6], [$sh[0] + (22 + 34 * $g) * $len + $ox, $sh[1] - 78 * $f * $len - 3 * $g],
                                  [$sh[0] + (28 + 22 * $g) * $len + $ox, $sh[1] - 52 * $f * $len + 5 * $g], [$sh[0] + 36 + $ox, $sh[1] - 28 * $f * $len + 9 * $g + 3], [$sh[0] + 23 + $ox, $sh[1] + 10]];
        $add($wing(9, 0.86), 'deep', fn($q) => $q);
    }
    // the long keel of a tail
    $add([[8, -33], [30, -25], [52, -17], [76, -7], [90, 3], [87, 10], [76, 11], [56, 2], [34, -9], [8, -17]], 'black', $tail);
    $add([[22, -23], [50, -13], [80, 3], [52, -6], [26, -17]], 'blue', $tail);
    // body, neck and head
    $add([[-25, -48], [-12, -48], [2, -43], [15, -34], [24, -24], [18, -17], [6, -13], [-8, -14], [-19, -21], [-25, -31], [-27, -40]], 'black', $body);
    $add([[-28, -57], [-14, -54], [-4, -43], [-18, -33], [-27, -39]], 'black', fn($q) => $head($q));
    $add($oval(-23, -53, 11.5, 10.5), 'black', $head);
    $gap = 0.34 * $p['open'];
    $up = fn($q) => $head($turn($q, $gap * 0.6, -29, -52));
    $dn = fn($q) => $head($turn($q, -$gap, -29, -52));
    $add([[-30, -60], [-42, -58], [-57, -50], [-43, -53], [-30, -52]], 'beak', $up);
    $add([[-31, -53], [-43, -53], [-55, -50], [-42, -48], [-30, -47]], 'beak', $dn);
    // sheen: purple on the breast and head, blue on the folded wing
    $add([[-27, -41], [-20, -49], [-15, -39], [-17, -26], [-24, -32]], 'purple', $body);
    $add([[-31, -57], [-25, -62], [-17, -60], [-20, -56], [-27, -55]], 'purple', $head);
    if ($p['flap'] === null) {
        $add([[-9, -40], [5, -37], [19, -28], [36, -14], [18, -17], [2, -21], [-9, -30]], 'blue', $body);
        $add([[-3, -30], [14, -22], [33, -15], [14, -19]], 'deep', $body);
    }
    $add($oval(-26.5, -55, 3.4, 3.4), 'eye', $head);
    $add($oval(-27, -55, 1.4, 1.4), 'black', $head);
    if ($wing) $add($wing(0, 1.0), 'blue', fn($q) => $q);

    // legs, perched only
    $legs = [];
    if ($p['flap'] === null) foreach ([-7, 7] as $lx) {
        $knee = $body([$lx + 1, -15]);
        $legs[] = [$knee, [$lx - 1, 0]];
        $legs[] = [[$lx - 1, 0], [$lx - 9, 2]];
        $legs[] = [[$lx - 1, 0], [$lx + 6, 2]];
    }
    $legAt = function ($ox, $oy, $col) use ($T, $legs, $dev, $s, $k) {
        imagesetthickness($T, max(1, (int) round(3.0 * $s * $k)));
        foreach ($legs as [$q1, $q2]) { $d1 = $dev($q1, $ox, $oy); $d2 = $dev($q2, $ox, $oy); imageline($T, $d1[0], $d1[1], $d2[0], $d2[1], $col); }
        imagesetthickness($T, 1);
    };
    $paint = function ($ox, $oy, $only) use ($T, &$shapes, $dev) {
        foreach ($shapes as [$pts, $c]) {
            $flat = []; foreach ($pts as $q) { $d = $dev($q, $ox, $oy); $flat[] = $d[0]; $flat[] = $d[1]; }
            imagefilledpolygon($T, $flat, $only ?? $c);
        }
    };
    $cols = [];
    foreach (['black' => '#17151D', 'deep' => '#0F0E15', 'blue' => '#283260', 'purple' => '#3D2C59', 'beak' => '#121016', 'eye' => '#F2CB3D'] as $name => $hex) $cols[$name] = ig_hex($T, $hex);
    $shadow = imagecolorallocatealpha($T, 0x4A, 0x36, 0x20, 100);
    $legAt(3, 4, $shadow); $paint(3, 4, $shadow);
    $legAt(0, 0, $cols['black']);
    foreach ($shapes as &$sh) $sh[1] = $cols[$sh[1]];
    unset($sh);
    $paint(0, 0, null);
    imagealphablending($im, true);
    imagecopyresampled($im, $T, $ix - $half, $iy - $half, 0, 0, $half * 2, $half * 2, $S, $S);
}

// ── Hanukkah's last day ──────────────────────────────────────────────────
//
// The eighth day (Saturday 12 December 2026): a hanukkiah on the Paper card with all eight candles and
// the shamash lit, the flames flickering, a warm glow about them on the paper. One of the days of
// ig_hanukkah_last_day(); add the next year's when its date is known.
const IG_HANUKKAH_LAST_DAYS = ['2026-12-12'];
const IG_HANUKKAH_LOOP = 30.0;   // the seconds its video runs: the story, then a long rest before it starts again
function ig_hanukkah_last_day($date) {
    return in_array(date('Y-m-d', $date), IG_HANUKKAH_LAST_DAYS, true);
}

// A nine-branched hanukkiah standing on $baseY, its stem at $cx, $s times its natural size (about 190px
// wide and 150 tall). $u (0..1) is the position in the loop, for the flames, or null for the still.
// The flames' flicker runs a whole number of times over the loop, so it closes.
function ig_paper_hanukkiah($im, $cx, $baseY, $s, $u) {
    $k = 3; $K = $s * $k; $W = 230; $H = 175;                                         // design units; the ground is 4 above the foot of the sprite
    $ox = $W / 2 * $K; $gy = ($H - 4) * $K;
    $at = fn($x, $y) => [$ox + $x * $K, $gy + $y * $K];                               // $x from the stem, $y up from the ground (negative)
    $cols = [0x5C3F0F, 0xB8862B, 0xEDCB72];                                           // its edge, the brass, the light on it
    $flick = function ($i) use ($u) {                                                 // [height, lean] for candle $i's flame
        $c = [61, 73, 67, 79, 71, 83, 65, 77, 89][$i + 4]; $p = 1.7 * $i;
        $v = $u ?? 0.37;
        return [1 + 0.11 * sin(2 * M_PI * $c * $v + $p) + 0.05 * sin(2 * M_PI * 2 * $c * $v + 2 * $p), 1.5 * sin(2 * M_PI * ($c - 14) * $v + 1.3 * $p)];
    };
    $slots = [];                                                                      // each candle: [x, top of its cup, height, index]
    foreach (range(-4, 4) as $i) $slots[] = $i === 0 ? [0, -98, 29, 0] : [$i * 22, -82, 25, $i];

    // the glow, on the paper under everything
    foreach ($slots as [$x, $yc, $ch, $i]) {
        [$fh] = $flick($i);
        $fx = $cx + $x * $s; $fy = $baseY + ($yc - $ch - 8) * $s;
        for ($q = 0; $q < 14; $q++) {
            $rad = (50 - $q * 3.3) * $s;
            imagefilledellipse($im, (int) round($fx), (int) round($fy), (int) round(2 * $rad), (int) round(2 * $rad), (int) (125 - 4 * ($fh - 1)) << 24 | 0xF4B64A);
        }
    }

    $C = imagecreatetruecolor((int) ($W * $K), (int) ($H * $K)); imagesavealpha($C, true); imagealphablending($C, false);
    imagefill($C, 0, 0, imagecolorallocatealpha($C, 0, 0, 0, 127)); imagealphablending($C, true);
    $stroke = function ($pts, $t) use ($C, $K, $cols) {                               // a curve of the metal: edge, bronze, a thin light along it
        foreach ([[$t + 1.6, $cols[0], 0], [$t, $cols[1], 0], [$t * 0.3, $cols[2], -0.9]] as [$th, $col, $off]) {
            $th = max(1, (int) round($th * $K));
            imagesetthickness($C, $th);
            for ($j = 1; $j < count($pts); $j++) {
                imageline($C, (int) ($pts[$j - 1][0] + $off * $K), (int) ($pts[$j - 1][1] + $off * $K), (int) ($pts[$j][0] + $off * $K), (int) ($pts[$j][1] + $off * $K), $col);
                imagefilledellipse($C, (int) ($pts[$j][0] + $off * $K), (int) ($pts[$j][1] + $off * $K), $th, $th, $col);
            }
        }
        imagesetthickness($C, 1);
    };
    // the arms: each leaves the stem level, at its own height (the outermost lowest), and curves up
    // to stand at its cup, the way a temple menorah's do
    foreach ([-1, 1] as $side) foreach ([1, 2, 3, 4] as $j) {
        $dx = $j * 22; $a = -66 + ($j - 1) * 12; $v = $a + 75; $pts = [];
        for ($ph = 0; $ph <= 90; $ph += 5) $pts[] = $at($side * $dx * sin(deg2rad($ph)), $a - $v * (1 - cos(deg2rad($ph))));
        $pts[] = $at($side * $dx, -77);
        $stroke($pts, 4.0);
    }
    $stroke([$at(0, -6), $at(0, -92)], 5.2);                                          // the stem
    foreach ([[-66, 11, 7], [-54, 9, 6], [-42, 9, 6], [-30, 9, 6], [-17, 14, 6]] as [$ky, $kw, $kh]) {   // its knobs, one at each arm
        [$kx, $kyy] = $at(0, $ky);
        foreach ([[$kw + 2, $kh + 2, $cols[0]], [$kw, $kh, $cols[1]]] as [$a, $b, $col]) imagefilledellipse($C, (int) $kx, (int) $kyy, (int) ($a * $K), (int) ($b * $K), $col);
        imagefilledellipse($C, (int) ($kx - 2 * $K), (int) ($kyy - 1.4 * $K), (int) (0.4 * $kw * $K), (int) (0.25 * $kh * $K), $cols[2]);
    }
    foreach ([[$cols[0], 2.0], [$cols[1], 0], [$cols[2], 0]] as $n => [$col, $grow]) {  // the foot
        $q = fn($x, $y) => $at($x < 0 ? $x - $grow : $x + $grow, $y < -2 ? $y - $grow : $y + $grow * 0.5);
        $poly = $n === 2 ? [$at(-30, -2.5), $at(-16, -8), $at(-16, -7), $at(-29, -2)] : [$q(-34, 0), $q(34, 0), $q(19, -9), $q(-19, -9)];
        imagefilledpolygon($C, array_merge(...array_map(fn($p) => [(int) $p[0], (int) $p[1]], $poly)), $col);
    }
    // the cups, the candles in them, and the flames
    foreach ($slots as [$x, $yc, $ch, $i]) {
        $cup = [$at($x - 6, $yc), $at($x + 6, $yc), $at($x + 3.6, $yc + 6.5), $at($x - 3.6, $yc + 6.5)];
        imagefilledpolygon($C, array_merge(...array_map(fn($p) => [(int) $p[0], (int) $p[1]], $cup)), $cols[0]);
        $in = [$at($x - 4.8, $yc + 0.8), $at($x + 4.8, $yc + 0.8), $at($x + 3, $yc + 5.2), $at($x - 3, $yc + 5.2)];
        imagefilledpolygon($C, array_merge(...array_map(fn($p) => [(int) $p[0], (int) $p[1]], $in)), $cols[1]);
        [$x1, $y1] = $at($x - 3.8, $yc - $ch); [$x2, $y2] = $at($x + 3.8, $yc + 0.5);
        imagefilledrectangle($C, (int) ($x1 - $K), (int) ($y1 - $K), (int) ($x2 + $K), (int) $y2, 0x4A3A2C);        // the candle: outlined, blue or white
        imagefilledrectangle($C, (int) $x1, (int) $y1, (int) $x2, (int) $y2, $i % 2 === 0 ? 0x3F63B5 : 0xFBF7EC);
        imagefilledrectangle($C, (int) ($x2 - 1.6 * $K), (int) $y1, (int) $x2, (int) $y2, $i % 2 === 0 ? 0x2E4B90 : 0xDDD5C0);
        [$fh, $lean] = $flick($i);
        $fhgt = ($i === 0 ? 17 : 15) * $fh; [$wx, $wy] = $at($x, $yc - $ch - 1);
        imageline($C, (int) $wx, (int) $wy, (int) $wx, (int) ($wy - 2.5 * $K), 0x2A2018);                           // the wick
        foreach ([[1.0, 1.0, 0xF08A24], [0.66, 0.74, 0xFFC83D], [0.34, 0.5, 0xFFF3C4]] as [$wk, $hk, $col]) {        // the flame: red-gold, gold, white-hot
            $pts = []; $n = 16; $bx = $wx; $by = $wy - 1.5 * $K; $wb = 4.4 * $wk * $K; $hh = $fhgt * $hk * $K;
            for ($j = 0; $j <= $n; $j++) { $t = $j / $n; $half = $t < 0.3 ? $wb * sqrt(max(0, 1 - pow(($t - 0.3) / 0.3, 2))) : $wb * pow(1 - ($t - 0.3) / 0.7, 1.35); $pts[] = [$bx - $half + $lean * $K * $t * $t, $by - $hh * $t]; }
            for ($j = $n; $j >= 0; $j--) { $t = $j / $n; $half = $t < 0.3 ? $wb * sqrt(max(0, 1 - pow(($t - 0.3) / 0.3, 2))) : $wb * pow(1 - ($t - 0.3) / 0.7, 1.35); $pts[] = [$bx + $half + $lean * $K * $t * $t, $by - $hh * $t]; }
            imagefilledpolygon($C, array_merge(...array_map(fn($p) => [(int) round($p[0]), (int) round($p[1])], $pts)), $col);
        }
    }
    $w = (int) round($W * $s); $h = (int) round($H * $s);
    $T = imagecreatetruecolor($w, $h); imagesavealpha($T, true); imagealphablending($T, false);
    imagefill($T, 0, 0, imagecolorallocatealpha($T, 0, 0, 0, 127));
    imagecopyresampled($T, $C, 0, 0, 0, 0, $w, $h, imagesx($C), imagesy($C));
    imagedestroy($C);
    imagealphablending($im, true);
    imagecopy($im, $T, (int) round($cx - $W / 2 * $s), (int) round($baseY - ($H - 4) * $s), 0, 0, $w, $h);
    imagedestroy($T);
}

// ── The dreidel, and the grackle that brings it ──────────────────────────
//
// On Hanukkah's last day the foot of the Paper card, where the grass usually is, is a table: the hanukkiah
// stands on it, and a grackle flies in with a dreidel by its stem, sets it on its point, spins it with a wag of
// its head, and lets go. It wobbles, tips over and falls on its side; the grackle comes back for it, stands it up,
// lifts it and carries it off; and round again.
// The dreidel is modelled in three dimensions (a box, a point, a handle), drawn face by face, and followed
// across the table as a rigid body, so what it does when it falls is what a top does.

const IG_DD_EL = 0.2;      // how far above the table the camera looks down, in radians

function ig_m_mul(array $A, array $B): array {
    $R = [];
    for ($i = 0; $i < 3; $i++) for ($j = 0; $j < 3; $j++) $R[$i][$j] = $A[$i][0] * $B[0][$j] + $A[$i][1] * $B[1][$j] + $A[$i][2] * $B[2][$j];
    return $R;
}
function ig_m_vec(array $M, array $v): array {
    return [$M[0][0] * $v[0] + $M[0][1] * $v[1] + $M[0][2] * $v[2], $M[1][0] * $v[0] + $M[1][1] * $v[1] + $M[1][2] * $v[2], $M[2][0] * $v[0] + $M[2][1] * $v[1] + $M[2][2] * $v[2]];
}
function ig_m_roty($a) { $c = cos($a); $s = sin($a); return [[$c, 0, $s], [0, 1, 0], [-$s, 0, $c]]; }
function ig_m_rotz($a) { $c = cos($a); $s = sin($a); return [[$c, -$s, 0], [$s, $c, 0], [0, 0, 1]]; }

// How a dreidel sits: $alpha leans its axis (tip to handle) from the vertical, $psi turns that lean about the
// vertical (0 leans it to the right), $theta spins it about its own axis.
function ig_dd_orient($alpha, $psi, $theta): array {
    return ig_m_mul(ig_m_roty($psi), ig_m_mul(ig_m_rotz(-$alpha), ig_m_roty(-$theta)));   // (the front of the box goes left as $theta grows: the way a flick from the right sends it)
}

// The dreidel's own units, y up from its point: a box 21 across from 15 to 40, a point below it, a handle above.
function ig_dd_verts(): array {
    static $v = null;
    if ($v) return $v;
    $v = [[0, 0, 0]];
    foreach ([15, 40] as $y) foreach ([[1, 1], [-1, 1], [-1, -1], [1, -1]] as [$a, $b]) $v[] = [$a * 10.5, $y, $b * 10.5];
    $v[] = [0, 58.5, 0];
    return $v;
}

// Sets a dreidel down on its point at $o0 at time $t0 and follows it, as $pose($t) = [alpha, psi, theta] has it
// lean, wobble, fall and roll: it pivots on whichever of its corners is lowest, and never sinks into the table.
// Returns [origin, orientation] at $t. The path is remembered, so asking for the frames in order is cheap.
function ig_dd_ground($t0, array $o0, $t, callable $pose): array {
    static $mem = [];
    $dt = 1 / 96; $V = ig_dd_verts();
    $key = md5(json_encode([$t0, $o0, round($pose($t0 + 7.3)[0], 6)]));
    if (!isset($mem[$key])) {
        [$a, $p, $th] = $pose($t0); $M = ig_dd_orient($a, $p, $th);
        $mem[$key] = [[$o0, $M, 0]];
    }
    $need = max(0, (int) round(($t - $t0) / $dt));
    while (count($mem[$key]) <= $need) {
        $i = count($mem[$key]);
        [$o, $M, $piv] = $mem[$key][$i - 1];
        $pw = [$o[0], $o[1], $o[2]]; $pv = ig_m_vec($M, $V[$piv]); foreach ([0, 1, 2] as $k) $pw[$k] += $pv[$k];
        [$a, $p, $th] = $pose($t0 + $i * $dt); $M2 = ig_dd_orient($a, $p, $th);
        $rv = ig_m_vec($M2, $V[$piv]); $o2 = [$pw[0] - $rv[0], $pw[1] - $rv[1], $pw[2] - $rv[2]];
        $low = $piv; $ly = $o2[1] + $rv[1];
        foreach ($V as $k => $v) { $y = $o2[1] + ig_m_vec($M2, $v)[1]; if ($y < $ly - 1e-9) { $ly = $y; $low = $k; } }
        if ($low !== $piv) { $o2[1] -= $ly; $piv = $low; }
        $mem[$key][$i] = [$o2, $M2, $piv];
    }
    return [$mem[$key][$need][0], $mem[$key][$need][1]];
}

function ig_hull(array $pts): array {
    usort($pts, fn($a, $b) => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);
    $cross = fn($o, $a, $b) => ($a[0] - $o[0]) * ($b[1] - $o[1]) - ($a[1] - $o[1]) * ($b[0] - $o[0]);
    $lo = []; foreach ($pts as $p) { while (count($lo) >= 2 && $cross($lo[count($lo) - 2], $lo[count($lo) - 1], $p) <= 0) array_pop($lo); $lo[] = $p; }
    $up = []; foreach (array_reverse($pts) as $p) { while (count($up) >= 2 && $cross($up[count($up) - 2], $up[count($up) - 1], $p) <= 0) array_pop($up); $up[] = $p; }
    array_pop($lo); array_pop($up);
    return array_merge($lo, $up);
}

// Draws a dreidel whose point (the model's origin) is at $o in world units ($o[1] up from the table, the table's
// edge nearest the viewer on screen row $gy), $s pixels to the unit, turned as $M says: a four-sided top in
// blue, a letter (nun, gimel, hey, shin, strokes, no font) on each face, and its shadow on the table.
function ig_dd_draw($im, array $o, array $M, $s, $gy, $shadow = true) {
    $e = IG_DD_EL; $ce = cos($e); $se = sin($e); $K = 3; $h = 10.5;
    $half = (int) ceil(64 * $s); $W = 2 * $half;
    $cxp = $s * $o[0]; $cyp = $gy - $s * ($o[1] * $ce - $o[2] * $se);
    $C = imagecreatetruecolor($W * $K, $W * $K); imagesavealpha($C, true); imagealphablending($C, false);
    imagefill($C, 0, 0, imagecolorallocatealpha($C, 0, 0, 0, 127)); imagealphablending($C, true);
    $pt = fn($v) => [(int) round(($half + $s * $v[0]) * $K), (int) round(($half - $s * ($v[1] * $ce - $v[2] * $se)) * $K)];   // a point relative to the origin
    $flat = fn($ps) => array_merge(...array_map(fn($p) => [$p[0], $p[1]], $ps));
    $mix = fn($c, $f) => (min(255, (int) round((($c >> 16) & 255) * $f)) << 16) | (min(255, (int) round((($c >> 8) & 255) * $f)) << 8) | min(255, (int) round(($c & 255) * $f));
    $view = [0, $se, $ce];
    $dot = fn($a, $b) => $a[0] * $b[0] + $a[1] * $b[1] + $a[2] * $b[2];
    $L = [-0.5, 0.66, 0.56];
    $rot = fn($v) => ig_m_vec($M, $v);

    // its shadow: the table's picture of it, thrown a little to the right and back
    $sh = [];
    foreach (ig_dd_verts() as $v) {
        $w = $rot($v); $Y = $o[1] + $w[1];
        $sh[] = $pt([$w[0] + 0.32 * $Y, -$o[1], $w[2] - 0.1 * $Y]);
    }
    $hull = ig_hull($sh);
    if ($shadow && count($hull) >= 3) imagefilledpolygon($C, $flat($hull), 92 << 24 | 0x3A2A1A);

    $cs = [[1, 1], [-1, 1], [-1, -1], [1, -1]]; $nq = [[0, 0, 1], [-1, 0, 0], [0, 0, -1], [1, 0, 0]];
    $items = [];
    for ($i = 0; $i < 4; $i++) {
        [$a, $b] = [$cs[$i], $cs[($i + 1) % 4]];
        $q = [[$a[0] * $h, 15, $a[1] * $h], [$b[0] * $h, 15, $b[1] * $h], [$b[0] * $h, 40, $b[1] * $h], [$a[0] * $h, 40, $a[1] * $h]];
        $n = $rot($nq[$i]); $c = $rot([($a[0] + $b[0]) * $h / 2, 27.5, ($a[1] + $b[1]) * $h / 2]);
        if ($dot($n, $view) > 0.02) $items[] = [$dot($c, $view), 'quad', $i, $q, $n];
        $t = [[0, 0, 0], $q[0], $q[1]];                                              // the point's face under it
        $va = $q[0]; $vb = $q[1];
        $pn = [$va[1] * $vb[2] - $va[2] * $vb[1], $va[2] * $vb[0] - $va[0] * $vb[2], $va[0] * $vb[1] - $va[1] * $vb[0]]; $pl = sqrt($dot($pn, $pn)); $pn = [$pn[0] / $pl, $pn[1] / $pl, $pn[2] / $pl];
        $pnw = $rot($pn); $pc = $rot([($a[0] + $b[0]) * $h / 3, 10, ($a[1] + $b[1]) * $h / 3]);
        if ($dot($pnw, $view) > 0.02) $items[] = [$dot($pc, $view), 'tri', $i, $t, $pnw];
    }
    $nt = $rot([0, 1, 0]);
    if ($dot($nt, $view) > 0.02) $items[] = [$dot($rot([0, 40, 0]), $view), 'top', 0, [[$h, 40, $h], [-$h, 40, $h], [-$h, 40, -$h], [$h, 40, -$h]], $nt];
    $items[] = [$dot($rot([0, 48, 0]), $view), 'handle', 0, null, null];
    usort($items, fn($x, $y) => $x[0] <=> $y[0]);

    $glyphs = [
        [[[0.28, 0.92], [0.28, 0.22], [0.12, 0.05], [0.85, 0.05]], [[0.1, 0.92], [0.55, 0.92]]],
        [[[0.62, 0.92], [0.3, 0.55], [0.3, 0.05]], [[0.3, 0.05], [0.78, 0.05]], [[0.62, 0.92], [0.85, 0.12]]],
        [[[0.1, 0.92], [0.9, 0.92]], [[0.78, 0.92], [0.78, 0.05]], [[0.22, 0.66], [0.22, 0.05]]],
        [[[0.08, 0.92], [0.2, 0.1], [0.8, 0.1], [0.92, 0.92]], [[0.5, 0.92], [0.5, 0.1]]],
    ];
    foreach ($items as [$d, $kind, $i, $verts, $n]) {
        if ($kind === 'handle') {
            $a = $pt($rot([0, 39, 0])); $b = $pt($rot([0, 54, 0])); $k = $pt($rot([0, 55.2, 0]));
            foreach ([[4.6, 0x6B4A22], [2.6, 0xC08A44], [0.9, 0xE5BC78]] as [$wd, $col]) {
                imagesetthickness($C, max(1, (int) round($wd * $s * $K)));
                imageline($C, $a[0], $a[1], $b[0], $b[1], $col);
            }
            imagesetthickness($C, 1);
            $rk = 3.5 * $s * $K;
            imagefilledellipse($C, $k[0], $k[1], (int) round(2 * $rk), (int) round(2 * $rk), 0x6B4A22);
            imagefilledellipse($C, $k[0], $k[1], (int) round(1.72 * $rk), (int) round(1.72 * $rk), 0xC08A44);
            imagefilledellipse($C, (int) ($k[0] - 0.3 * $rk), (int) ($k[1] - 0.3 * $rk), (int) round(0.7 * $rk), (int) round(0.5 * $rk), 0xE9C58C);
            continue;
        }
        $lit = max(0.0, $dot($n, $L)); $f = 0.52 + 0.62 * $lit;
        $base = $kind === 'quad' ? 0x4468BD : ($kind === 'tri' ? 0x35539A : 0x5A7FD4);
        $ps = array_map(fn($v) => $pt($rot($v)), $verts);
        imagefilledpolygon($C, $flat($ps), $mix($base, $f));
        imagesetthickness($C, max(1, (int) round(0.9 * $s * $K)));
        imagepolygon($C, $flat($ps), $mix(0x1E3265, $f));
        imagesetthickness($C, 1);
        if ($kind === 'quad') {
            $nm = $nq[$i]; $r = [$nm[2], 0, -$nm[0]];                                       // across the face, left to right as seen from outside: ŷ × n
            imagesetthickness($C, max(1, (int) round(1.7 * $s * $K)));
            foreach ($glyphs[$i] as $stroke) for ($j = 1; $j < count($stroke); $j++) {
                $pp = [];
                foreach ([$stroke[$j - 1], $stroke[$j]] as [$gu, $gv]) {
                    $m = [$nm[0] * ($h + 0.1) + $r[0] * ($gu - 0.5) * 13, 20 + $gv * 15, $nm[2] * ($h + 0.1) + $r[2] * ($gu - 0.5) * 13];
                    $pp[] = $pt($rot($m));
                }
                imageline($C, $pp[0][0], $pp[0][1], $pp[1][0], $pp[1][1], $mix(0xFBF7EC, 0.78 + 0.22 * $lit));
            }
            imagesetthickness($C, 1);
        }
    }
    imagealphablending($im, true);
    imagecopyresampled($im, $C, (int) round($cxp - $half), (int) round($cyp - $half), 0, 0, $W, $W, $W * $K, $W * $K);
    imagedestroy($C);
}

// ── The grackle ──────────────────────────────────────────────────────────

// Where a grackle's beak is held, relative to its feet, in the same posing as ig_paper_grackle(): the point between
// the two halves of the bill, a little back from its tip, where it would hold a stem. $face is -1 for left, 1 for right.
function ig_grackle_beak($s, array $p, $face = -1): array {
    $turn = fn($pt, $a, $cx, $cy) => [$cx + ($pt[0] - $cx) * cos($a) - ($pt[1] - $cy) * sin($a), $cy + ($pt[0] - $cx) * sin($a) + ($pt[1] - $cy) * cos($a)];
    $q = $turn($turn([-50, -50], $p['bill'] ?? 0.0, -14, -40), $p['tilt'] ?? 0.0, 0, -26);
    return [($face < 0 ? $q[0] : -$q[0]) * $s, $q[1] * $s];
}

// A grackle part way through turning round: drawn as usual, then squashed across to the fraction $k of its width (0 is
// edge-on); $face is the way it faces on this side of the turn.
function ig_grackle_squashed($im, $fx, $fy, $s, $face, array $pose, $k) {
    $k = max(0.2, $k);                                                                     // edge-on, a bird still has some thickness
    $H = (int) ceil(112 * $s) + 6; $W = 2 * $H;
    $T = imagecreatetruecolor($W, $W); imagesavealpha($T, true); imagealphablending($T, false);
    imagefill($T, 0, 0, imagecolorallocatealpha($T, 0, 0, 0, 127));
    ig_paper_grackle($T, $H, $H, $s, $face, $pose);
    $dw = max(1, (int) round($W * $k));
    imagealphablending($im, true);
    imagecopyresampled($im, $T, (int) round($fx - $dw / 2), (int) round($fy - $H), 0, 0, $dw, $W, $W, $W);
    imagedestroy($T);
}

// A dreidel hanging by its stem from a beak at ($bx, $by), $s pixels to the unit, swung $sway radians from the vertical.
function ig_dd_hung($im, $bx, $by, $s, $sway, $theta = 0.55) {
    $L = ig_dd_script(1.0)['L']; $e = IG_DD_EL;
    $M = ig_dd_orient($sway, 0, $theta); $v = ig_m_vec($M, [0, $L, 0]);
    ig_dd_draw($im, [($bx - $s * $v[0]) / $s, 0, 0], $M, $s, $by + $s * ($v[1] * cos($e) - $v[2] * sin($e)), false);   // its point, then, is where the origin is drawn
}

// ── The scene ────────────────────────────────────────────────────────────
//
// The wire's grackle (see ig_paper_wire()) flies off at 0.6s, and a couple of seconds later a bigger one, nearer the viewer,
// comes in low from the right with a dreidel by its stem. It lands and sets the dreidel on its point; opens its bill; steps back; and flicks
// the dreidel with it, which sets it spinning. Then it dances beside it while it spins, wobbles, tips over and falls
// on its side. When it lies still the grackle walks up, takes the knob in its bill and flies off with it; a couple of seconds on,
// the wire's grackle comes back to its place as the loop ends. 24 seconds; the bottom grackle is out of sight at the seam.
function ig_dd_script($s) {
    return ['xs' => 745 / $s, 'in0' => 3.7, 'in1' => 5.0, 'low0' => 5.05, 'low1' => 72 / 12, 'rls' => 6.45, 'tw0' => 7.35,
            'tc' => 13.9, 'tf' => 0.6, 'ap0' => 15.2, 'pk0' => 192 / 12, 'pk1' => 17.25, 'out1' => 19.5,
            'L' => 48.5, 'th' => 0.55, 'w0' => 1.25 * 2 * M_PI, 'af' => 0.8, 'N' => 5, 'arm' => deg2rad(8), 'far' => 470 / $s, 'bs' => 0.69];
}

// The bill angle that puts a grackle's beak $h pixels above its feet, at body tilt $tilt and size $bs.
function ig_dd_bill_for($bs, $tilt, $h) {
    $lo = -1.5; $hi = 1.3;
    for ($i = 0; $i < 30; $i++) {
        $mid = ($lo + $hi) / 2;
        if (-ig_grackle_beak($bs, ['tilt' => $tilt, 'bill' => $mid])[1] > $h) $hi = $mid; else $lo = $mid;
    }
    return ($lo + $hi) / 2;
}

// Everything at time $t: the dreidel's place and orientation ('o', 'M', 'dreidel' = whether it is there to see) and the
// bottom grackle ('bird': where it is, anchored by 'beak' (world units) or its 'feet' (px, and a hop's height), its
// 'pose' for ig_paper_grackle(), which way it 'face's). $s is the dreidel's size in px to the unit.
function ig_dd_state($t, $s) {
    $S = ig_dd_script($s); extract($S);
    $e = IG_DD_EL; $ce = cos($e); $se = sin($e);
    $eio = fn($q) => $q <= 0 ? 0.0 : ($q >= 1 ? 1.0 : $q * $q * (3 - 2 * $q));
    $eout = fn($q) => $q <= 0 ? 0.0 : ($q >= 1 ? 1.0 : 1 - pow(1 - $q, 3));
    $ein = fn($q) => $q <= 0 ? 0.0 : ($q >= 1 ? 1.0 : $q * $q * $q);
    $lerp = fn($a, $b, $q) => $a + ($b - $a) * $q;
    $dir = [cos($arm), sin($arm), 0];                                                      // the way the bird comes and goes: off to the right, a little up
    $Lh = [0, $L, 0];                                                                      // where the beak holds the handle
    $spin0 = $tw0 + 0.1; $rel = $spin0 + 0.7;
    $dT = $tc - $rel; $th_rel = $th + $w0 * ($rel - $spin0) / 2;
    $wc = 0.22 * $w0; $th_c = $th_rel + $w0 * $dT * (1 - 0.312);
    $thf = ceil(($th_c + $wc * 0.8) / (M_PI / 2) - 1e-9) * (M_PI / 2);
    $dalpha = ($af - 0.03) * 2.4 / $dT;
    $cc = (M_PI / 2 - $af - $dalpha * $tf) / ($tf * $tf);
    $rate0 = 2 * M_PI * $N * 2.2 / $dT;                                                   // how fast the lean is circling as it starts to fall (rad/s)
    $dpsi = 2 * M_PI + deg2rad(35); $Tp = 0.5;                                              // it goes on round, once more, and settles 35° round toward the viewer
    $pa = $rate0 * $Tp / $dpsi; $pb = 3 - 2 * $pa; $pc = $pa - 2;                           // a curve that leaves at the speed it arrived at and comes to rest
    $pose = function ($tt) use ($S, $spin0, $rel, $dT, $th_rel, $th_c, $thf, $dalpha, $cc, $eio, $dpsi, $Tp, $pa, $pb, $pc) {
        extract($S);
        if ($tt < $spin0) return [0, 0, $th];
        if ($tt < $rel) { $q = ($tt - $spin0) / ($rel - $spin0); return [0, 0, $th + $w0 * ($rel - $spin0) * $q * $q / 2]; }
        if ($tt < $tc) {
            $x = ($tt - $rel) / $dT;
            return [0.03 + ($af - 0.03) * pow($x, 2.4), -2 * M_PI * $N * pow($x, 2.2), $th_rel + $w0 * $dT * ($x - 0.312 * pow($x, 2.5))];   // the lean goes round the way the dreidel spins
        }
        $tau = $tt - $tc; $kap = min(1.0, $tau / 1.1);
        $thv = $th_c + ($thf - $th_c) * (1 - (1 - $kap) * (1 - $kap));
        if ($tau < $tf) $al = $af + $dalpha * $tau + $cc * $tau * $tau;
        else { $ss = $tau - $tf; $al = M_PI / 2 - 0.15 * exp(-$ss / 0.22) * abs(sin(2 * M_PI * $ss / 0.5)); }
        if ($tt >= $pk0) $al = (M_PI / 2) * (1 - $eio(($tt - $pk0) / ($pk1 - $pk0)));
        $k = min(1.0, $tau / $Tp);
        return [$al, -2 * M_PI * $N - $dpsi * ($pa * $k + $pb * $k * $k + $pc * $k * $k * $k), $thv];
    };
    $o0 = [$xs, 0, 0];
    $at = fn($v, $p) => [$v[0] + $p[0], $v[1] + $p[1], $v[2] + $p[2]];
    $mul = fn($v, $k) => [$v[0] * $k, $v[1] * $k, $v[2] * $k];
    $px = fn($P) => $s * $P[0]; $ph = fn($P) => $s * ($P[1] * $ce - $P[2] * $se);          // a world point's x on screen, and its height above the table in pixels

    $bsz = $s * $bs;                                                                       // the bottom grackle's size: px to its unit
    $hover = [$xs, $L + 8, 0]; $held = [$xs, $L, 0];
    $bHold = ig_dd_bill_for($bsz, 0.0, $ph($held));                                         // standing, holding the stem upright: how high it has to hold its head
    $f0 = $px($held) - ig_grackle_beak($bsz, ['tilt' => 0.0, 'bill' => $bHold])[0];         // and so where it stands
    $stand = fn($tilt, $bill, $open = 0.0, $tail = 0.0) => ['tilt' => $tilt, 'bill' => $bill, 'open' => $open, 'tail' => $tail, 'flap' => null];

    // the carry in, and the lowering of the dreidel to the table as the bird lands
    $Pcarry = function ($tt) use ($S, $hover, $held, $dir, $eout, $eio, $at, $mul) {
        extract($S);
        if ($tt < $low0) return $at($hover, $mul($dir, $far * (1 - $eout(($tt - $in0) / ($in1 - $in0)))));
        if ($tt < $low1) { $q = $eio(($tt - $low0) / ($low1 - $low0)); return [$hover[0], $hover[1] + ($held[1] - $hover[1]) * $q, 0]; }
        return $held;
    };
    $res = ['bird' => null, 'dreidel' => false];
    if ($t < $low1) {
        $P = $Pcarry($t); $lag = $Pcarry($t - 0.18);
        $win = 1 - $eio(($t - $low0) / ($low1 - $low0));
        $osc = ($t > $in1) ? 0.07 * sin(2 * M_PI * 1.3 * ($t - $in1)) * exp(-2.6 * ($t - $in1)) : 0;
        $M = ig_dd_orient((atan2($P[0] - $lag[0], $L) + $osc) * $win, 0, $th);
        $pv = ig_m_vec($M, $Lh);
        $q = $eio(($t - $low0) / ($low1 - $low0));                                          // levelling out and putting its feet down
        $res['o'] = [$P[0] - $pv[0], $P[1] - $pv[1], $P[2] - $pv[2]]; $res['M'] = $M; $res['dreidel'] = $t >= $in0 - 0.05;
        $res['bird'] = ['beak' => $P, 'face' => -1, 'pose' => ['tilt' => -0.55 * (1 - $q), 'bill' => $lerp(0.12, $bHold, $q), 'tail' => 0.1 * (1 - $q), 'open' => 0.0, 'flap' => cos(2 * M_PI * 3 * $t)]];
        return $res;
    }

    // from here to the grab: the dreidel on the table
    // A bird moves in hops: $q (0..1) of the way from $a to $b in $n of them, $H px high, its feet moving only while it is in the air. [x, height]
    $hopTo = function ($a, $b, $q, $n, $H) use ($eio) {
        if ($q <= 0) return [$a, 0.0];
        if ($q >= 1) return [$b, 0.0];
        $k = $q * $n; $i = (int) floor($k); $f = $k - $i; $air = 0.72;
        $p = $f < $air ? $eio($f / $air) : 1.0;
        return [$a + ($b - $a) * ($i + $p) / $n, $f < $air ? $H * sin(M_PI * $f / $air) : 0.0];
    };
    if ($t < $pk1) {
        [$o, $M] = ig_dd_ground($low1, $o0, $t, $pose);
        $res['o'] = $o; $res['M'] = $M; $res['dreidel'] = true;
        [$oL, $ML] = ig_dd_ground($low1, $o0, $pk0, $pose); $PL = $at($oL, ig_m_vec($ML, $Lh));   // the knob, where it lies

        // the dance, from when it has stepped back from the flick until it goes for the dreidel
        $d0 = $tw0 + 0.5; $dcx = 950; $x0 = $f0 + 42;
        $dance = function ($tt) use ($d0, $dcx, $x0, $eio, $lerp, $stand, $hopTo) {   // a quiet one: small steps, a nod, now and then a flick of the tail and a chirp
            $tau = max(0.0, $tt - $d0); $Te = 1.5; $site = fn($i) => $dcx + [-7, 0, 7, 0][$i % 4];
            if ($tau < $Te) {                                                               // first it hops over to the dance floor
                [$x, $h] = $hopTo($x0, $site(0), $tau / $Te, 5, 5);
                $e = $eio($tau / 0.5);
                return [$x, $h, $stand(0.0, $lerp(0.5, 0.38, $e), 0.0, 0.08 * $e), -1];
            }
            $tau -= $Te; $per = 1.2; $k = (int) floor($tau / $per); $f = $tau / $per - $k;
            $air = $f < 0.45 ? sin(M_PI * $f / 0.45) : 0.0;
            $x = $lerp($site($k), $site($k + 1), $eio($f / 0.45));
            $chirp = ($k % 3 === 1 && $f > 0.3 && $f < 0.8) ? 0.4 * abs(sin(M_PI * ($f - 0.3) / 0.5 * 2)) : 0.0;
            return [$x, 4 * $air, $stand(0.04 * sin(2 * M_PI * $f), 0.5 + 0.12 * sin(2 * M_PI * ($f - 0.25)), $chirp, 0.08 - 0.2 * $air * (($k % 2) ? 1 : 0.3)), -1];
        };
        if ($t < $ap0) {
            if ($t < $rls) { $feet = $f0; $hop = 0.0; $pz = $stand(0.0, $bHold); }
            elseif ($t < $tw0 - 0.25) {                                                     // lets go, steps back
                $q = $eio(($t - $rls) / 0.3); $rl = max(0.0, min(1.0, ($t - $rls - 0.15) / ($tw0 - 0.25 - $rls - 0.15))); $r = $eio($rl);
                [$feet, $hop] = $hopTo($f0, $f0 + 42, $rl, 3, 5);                            // three hops back
                $pz = $stand(0.0, $lerp($bHold, 0.45, $r), $r < 1 ? $q * (1 - $r) : 0.0);
            } elseif ($t < $tw0) { $q = $eio(($t - ($tw0 - 0.25)) / 0.25); $feet = $f0 + 42; $hop = 0.0; $pz = $stand(0.12 * $q, $lerp(0.45, 0.85, $q)); }   // winds up
            elseif ($t < $tw0 + 0.15) { $q = $eio(($t - $tw0) / 0.15); [$feet, $hop] = $hopTo($f0 + 42, $f0 + 26, ($t - $tw0) / 0.15, 1, 5); $pz = $stand($lerp(0.12, -0.10, $q), $lerp(0.85, 0.05, $q), 0.5 * $q); }   // the flick
            elseif ($t < $tw0 + 0.5) { $q = $eio(($t - $tw0 - 0.15) / 0.35); [$feet, $hop] = $hopTo($f0 + 26, $f0 + 42, ($t - $tw0 - 0.15) / 0.35, 2, 4); $pz = $stand($lerp(-0.10, 0.0, $q), $lerp(0.05, 0.5, $q), 0.5 * (1 - $q)); }
            else { [$feet, $hop, $pz, $fc] = $dance($t); }
            $res['bird'] = ['feet' => [$feet, $hop], 'face' => $fc ?? -1, 'pose' => $pz];
            return $res;
        }
        // goes for it: walks up with its head low, bill open, and takes the knob; then flies, pulling it up
        $zrow = -$s * $PL[2] * $se;                                                       // the knob lies nearer the viewer: its row on the table, below the dreidel's own
        $hL = $s * $PL[1] * $ce; $tiltG = -0.45; $billG = ig_dd_bill_for($bsz, $tiltG, $hL);
        if ($t < $pk0) {
            $ql = ($t - $ap0) / ($pk0 - $ap0); $q = $eio($ql); [$dx, $dh, $dp] = $dance($ap0);
            $fT = $px($PL) - ig_grackle_beak($bsz, ['tilt' => $tiltG, 'bill' => $billG])[0];
            [$wx, $wh] = $hopTo($dx, $fT, $ql, max(1, (int) round(abs($dx - $fT) / 24)), 5);
            $res['bird'] = ['feet' => [$wx, $wh + $dh * (1 - $q) + $zrow * $eio($q * 1.4)], 'face' => -1,
                            'pose' => $stand($lerp($dp['tilt'], $tiltG, $q), $lerp($dp['bill'], $billG, $q), $q < 0.8 ? min(1.0, $q * 2) : max(0.0, (1 - $q) * 5), $lerp($dp['tail'], 0.0, $q))];
            return $res;
        }
        $q = $eio(($t - $pk0) / 0.4);
        $res['bird'] = ['beak' => $at($o, ig_m_vec($M, $Lh)), 'face' => -1,
                        'pose' => ['tilt' => $lerp($tiltG, -0.55, $q), 'bill' => $lerp($billG, 0.12, $q), 'tail' => 0.1 * $q, 'open' => 0.0, 'flap' => cos(2 * M_PI * 3 * $t)]];
        return $res;
    }

    // carried away, hanging from the beak: it rises, turns round in the air, and flies off facing the way it goes
    [$o1, $M1] = ig_dd_ground($low1, $o0, $pk1, $pose);
    $Pup = $at($o1, ig_m_vec($M1, $Lh)); $lift = 18; $go = $pk1 + 0.8;
    $Pout = function ($tt) use ($S, $Pup, $dir, $eio, $ein, $at, $mul, $lift, $go) {
        extract($S);
        $P = [$Pup[0], $Pup[1] + $lift * $eio(($tt - $pk1) / 0.6), 0];
        if ($tt > $go) $P = $at($P, $mul($dir, $far * $ein(($tt - $go) / ($out1 - $go))));
        return $P;
    };
    $P = $Pout($t); $lag = $Pout($t - 0.18);
    $psiH = -deg2rad(35) * (1 - $eio(($t - $pk1) / 0.9));                                   // it was grabbed 35° off a face: it carries on from there, and comes round to face front as it is lifted
    $M = ig_dd_orient(atan2($P[0] - $lag[0], $L), $psiH, $thf);
    $pv = ig_m_vec($M, $Lh);
    $res['o'] = [$P[0] - $pv[0], $P[1] - $pv[1], $P[2] - $pv[2]]; $res['M'] = $M; $res['dreidel'] = $t < $out1 + 0.05;
    $turn = M_PI * $eio(($t - ($pk1 + 0.1)) / 0.8);                                         // 0 facing left, π facing right
    $res['bird'] = ['beak' => $P, 'face' => $turn < M_PI / 2 ? -1 : 1, 'turn' => $turn < M_PI ? $turn : null,
                    'pose' => ['tilt' => $lerp(-0.55, -0.12, $eio(($t - $pk1) / 0.9)), 'bill' => 0.12, 'tail' => 0.1, 'open' => 0.0, 'flap' => cos(2 * M_PI * 3 * $t)]];
    return $res;
}

// one frame of it, onto $im: the table's edge at row $gy
function ig_dd_frame($im, $t, $s, $gy) {
    $st = ig_dd_state($t, $s);
    if ($st['dreidel']) ig_dd_draw($im, $st['o'], $st['M'], $s, $gy);
    $b = $st['bird'];
    if ($b === null) return;
    $bsz = $s * ig_dd_script($s)['bs'];
    $turn = $b['turn'] ?? null;
    if (isset($b['beak'])) {
        $e = IG_DD_EL;
        $bx = $s * $b['beak'][0]; $by = $gy - $s * ($b['beak'][1] * cos($e) - $b['beak'][2] * sin($e));
        if ($bx > 1100) return;
        [$ox, $oy] = ig_grackle_beak($bsz, $b['pose'], $turn === null ? $b['face'] : -1);
        if ($turn !== null) $ox *= cos($turn);                                                // the beak swings round the bird as it turns
        $fx = $bx - $ox; $fy = $by - $oy;
    } else {
        $fx = $b['feet'][0]; $fy = $gy - $b['feet'][1];
    }
    if ($turn !== null) ig_grackle_squashed($im, $fx, $fy, $bsz, $b['face'], $b['pose'], abs(cos($turn)));
    else ig_paper_grackle($im, $fx, $fy, $bsz, $b['face'], $b['pose']);
}

// The Hanukkah table at the foot of a Paper card: its edge a rule across the page, the hanukkiah standing on it,
// and the dreidel's scene to the right of it. $u (0..1) is the place in the 24-second loop, or null for the still,
// which catches the dreidel spinning. $hkx and $hk place and size the hanukkiah, $dd is the size of the dreidel's unit.
function ig_paper_hanukkah_table($im, $u, $rule, $hkx = 570, $hk = 0.7, $dd = 1.75) {
    $gy = 1318;
    imagefilledrectangle($im, 80, $gy, 1000, $gy + 1, $rule);
    ig_paper_hanukkiah($im, $hkx, $gy, $hk, $u);
    ig_dd_frame($im, $u === null ? 11.0 : $u * IG_HANUKKAH_LOOP, $dd, $gy);
}

// The wire from under the red rule at the top left, out past the right edge, and its three
// grackles. $u (0..1) is the position in a 24-second loop, or null for the still. Over a loop:
// the one on the right takes off and is gone, and later flies back in; the one on the left
// points its bill at the sky and calls, twice; the middle one hops about to face the other way
// and, later, back; tails flick; and the wire jumps and settles at every departure and landing.
// $story is for Hanukkah's last day: then the right-hand grackle holds the dreidel the other grackle plays with (see ig_dd_state()),
// and its trips are timed around that story; every other day it is the plain grackle that leaves at 5.2s and is back at 14.
function ig_paper_wire($im, $u, $L = 24.0, $story = false) {
    $t = $u === null ? 0.0 : $u * $L;
    if ($story) { $leave = 0.6; $back = 21.0; } else { $leave = 5.2; $back = 14.0; }
    $flight = 1.7; $land = $back + $flight;
    $hops = [11.4, 20.6]; $hopLen = 0.45;

    // damped jolts: [when, size in pixels, which way first]
    $jolt = 0.0;
    foreach ([[$leave, 9, 1], [$land, 11, 1], [$hops[0], 3, -1], [$hops[0] + $hopLen, 4, 1], [$hops[1], 3, -1], [$hops[1] + $hopLen, 4, 1]] as [$at, $amp, $dir]) {
        $d = $t - $at;
        if ($d > 0 && $u !== null) $jolt += $dir * $amp * exp(-$d / 0.75) * sin(2 * M_PI * 2.1 * $d);
    }
    if ($story && $u !== null) $jolt *= 1 - ig_ease(max(0.0, min(1.0, ($t - ($L - 1.4)) / 1.4)));   // the last landing's wobble has died away by the loop's end
    $away = $u !== null && $t >= $leave && $t < $land;
    $breeze = $u === null ? 0.0 : 1.6 * sin(2 * M_PI * 5 * $u) + 0.8 * sin(2 * M_PI * 11 * $u + 1.3);
    $wire = function ($x) use ($jolt, $breeze) {
        $q = ($x + 40) / 1170;
        return 14 + 106 * $q + (34 + $breeze + $jolt) * 4 * $q * (1 - $q) + ($jolt * 0.35) * max(0.0, min(1.0, ($x - 600) / 300));
    };
    $k = 3; $H = 220;
    $T = imagecreatetruecolor(1080 * $k, $H * $k); imagesavealpha($T, true); imagealphablending($T, false);
    imagefill($T, 0, 0, imagecolorallocatealpha($T, 0, 0, 0, 127));
    foreach ([[4, imagecolorallocatealpha($T, 0x4A, 0x36, 0x20, 104)], [0, ig_hex($T, '#3A302A')]] as [$off, $col]) {
        for ($x = 0; $x < 1080; $x += 8) {
            $y1 = ($wire($x) + $off) * $k; $y2 = ($wire($x + 8) + $off) * $k;
            imagefilledpolygon($T, [$x * $k, (int) round($y1 - 4), ($x + 8) * $k, (int) round($y2 - 4), ($x + 8) * $k, (int) round($y2 + 4), $x * $k, (int) round($y1 + 4)], $col);
        }
    }
    imagealphablending($im, true);
    imagecopyresampled($im, $T, 0, 0, 0, 0, 1080, $H, 1080 * $k, $H * $k);
    imagedestroy($T);

    // a short pulse, 0 → 1 → 0, starting at $at and lasting $len seconds
    $pulse = fn($at, $len) => ($u !== null && $t > $at && $t < $at + $len) ? sin(M_PI * ($t - $at) / $len) : 0.0;
    $flicks = function (array $ats) use ($pulse) { $v = 0.0; foreach ($ats as $at) $v += $pulse($at, 0.45) + 0.7 * $pulse($at + 0.5, 0.35); return $v; };
    $s = 0.9;

    // left: the caller
    $call = 0.0; $voice = 0.0;
    foreach ([8.0, 17.4] as $at) {
        $d = $t - $at;
        if ($u !== null && $d > 0 && $d < 2.6) {
            $call = ig_ease(min(1.0, $d / 0.45)) * ig_ease(min(1.0, (2.6 - $d) / 0.45));
            if ($d > 0.6 && $d < 2.1) $voice = abs(sin(M_PI * ($d - 0.6) / 0.5));
        }
    }
    ig_paper_grackle($im, 640, $wire(640) - 1, $s, -1, [
        'bill' => 0.98 * $call + 0.22 * $pulse(2.4, 0.9) - 0.30 * $pulse(22.0, 1.0),
        'open' => $voice, 'tilt' => 0.12 * $call + 0.05 * $voice,
        'tail' => 0.28 * $call - 0.42 * $flicks([3.6, 12.6, 21.2, 26.4]) + 0.05 * $jolt / 9,
    ]);

    // middle: hops round to face the other way, then back
    $face = ($u !== null && $t >= $hops[0] + $hopLen / 2 && $t < $hops[1] + $hopLen / 2) ? -1 : 1;
    $up = 0.0; foreach ($hops as $at) $up += $pulse($at, $hopLen);
    $watch = ($u !== null && $t > $land - 0.6 && $t < $land + 1.6) ? sin(M_PI * ($t - $land + 0.6) / 2.2) : 0.0;
    ig_paper_grackle($im, 815, $wire(815) - 1 - 24 * $up, $s, $face, [
        'bill' => 0.30 * $watch + 0.25 * $pulse(1.0, 0.8) + 0.35 * $pulse(6.0, 1.6) - 0.35 * $pulse(18.9, 1.1),
        'tail' => -0.40 * $flicks([0.3, 7.1, 15.9, 22.6, 27.8]) - 0.35 * $up + 0.06 * $jolt / 9,
    ]);

    // right: it has the dreidel in its bill. It leaves with it, up and out of the top, and comes back with it (the other
    // grackle's trip down to the table is ig_dd_state())
    $x = 985.0; $perch = $wire($x) - 1;
    $dsz = $s / ig_dd_script(1.0)['bs'];                                                  // the dreidel, in proportion to this bird (the one below is nearer, so bigger)
    $leaving = fn($d) => [$x - 40 * $d - 60 * $d * $d, $perch - 200 * $d - 80 * $d * $d, ['tilt' => 0.30, 'tail' => 0.12, 'flap' => cos(2 * M_PI * 3 * $d)]];
    $returning = function ($tt) use ($x, $perch, $back, $flight) {
        $v = ($tt - $back) / $flight; $e = 1 - pow(1 - $v, 2.2); $m = 1 - $e;
        $P = [[1200, 34], [1085, 170], [1018, 62], [$x, $perch]];
        $bx = $m * $m * $m * $P[0][0] + 3 * $m * $m * $e * $P[1][0] + 3 * $m * $e * $e * $P[2][0] + $e * $e * $e * $P[3][0];
        $by = $m * $m * $m * $P[0][1] + 3 * $m * $m * $e * $P[1][1] + 3 * $m * $e * $e * $P[2][1] + $e * $e * $e * $P[3][1];
        $brake = ig_ease(max(0.0, ($v - 0.6) / 0.4));
        return [$bx, $by, ['tilt' => -0.62 + 0.62 * $brake, 'tail' => 0.18 - 0.55 * $brake * (1 - $brake) * 4,
                           'flap' => 0.12 * (1 - $brake) + cos(2 * M_PI * 3 * ($tt - $back)) * (0.88 + 0.12 * $brake)]];
    };
    $bird = null; $lag = null; $sway = 0.0;
    if (!$away) {
        $crouch = $pulse($leave - 0.35, 0.70);
        $settle = ($u !== null && $t >= $land && $t < $land + 0.5) ? 1 - ($t - $land) / 0.5 : 0.0;
        $bird = [$x, $perch + 3 * $crouch, [
            'tilt' => -0.30 * $crouch + 0.22 * $settle * sin(9 * ($t - $land)),
            'bill' => $story ? 0.12 + 0.10 * $pulse(19.3, 0.9) : 0.30 * $pulse(19.3, 0.9),
            'tail' => -0.50 * $settle - 0.40 * $flicks([2.0, 17.0, 23.0]) + 0.04 * $jolt / 9,
        ]];
        $sway = 0.01 * $jolt + 0.16 * $settle * sin(9 * ($t - $land) + 1.0);              // the dreidel swings with the wire, and with the landing
    } elseif ($t < $leave + 1.0) {
        $d = $t - $leave;
        if ($story) { $bird = $leaving($d); $lag = $leaving(max(0.0, $d - 0.18)); }
        else $bird = [$x + 50 * $d + 230 * $d * $d, $perch - 190 * $d - 30 * $d * $d, ['tilt' => -0.42, 'tail' => 0.10, 'flap' => cos(2 * M_PI * 3 * $d)], 1];   // off to the right
    } elseif ($t >= $back) {
        $bird = $returning($t); $lag = $returning(max($back, $t - 0.18));
    }
    if ($bird) {
        [$fx, $fy, $pose] = $bird;
        [$ox, $oy] = ig_grackle_beak($s, $pose); $beakX = $fx + $ox; $beakY = $fy + $oy;
        if ($lag) { [$ox2] = ig_grackle_beak($s, $lag[2]); $sway = max(-0.7, min(0.7, atan2($beakX - ($lag[0] + $ox2), 48.5 * $dsz))); }
        if ($story) ig_dd_hung($im, $beakX, $beakY, $dsz, $sway);
        ig_paper_grackle($im, $fx, $fy, $s, $bird[3] ?? -1, $pose);
    }
}

// The odd leaf blowing in from past the right edge. It shares the bluestem's wind (see
// ig_paper_bluestem()): most come in on the two gusts of a 24-second loop and are carried well
// across the page, a few drift in during the lulls and come down nearer the right. Each falls,
// fluttering and flipping, until it is off the page. $u (0..1) is the position in the loop; the
// still is the loop's first frame, with whatever is in the air then.
function ig_paper_leaves($im, $u) {
    $L = 24.0; $now = $u * $L;
    $gust = fn($x, $at) => pow(0.5 + 0.5 * sin(2 * M_PI * 2 * $at + $x / 300), 6);
    $palette = ['#D9A22B', '#C9822A', '#B35B2C', '#BFA33A', '#E0B545', '#9C4A2B'];
    $outline = [[-0.50, 0], [-0.34, -0.21], [-0.12, -0.31], [0.14, -0.28], [0.34, -0.16], [0.50, 0], [0.34, 0.17], [0.12, 0.29], [-0.14, 0.30], [-0.35, 0.20]];
    // [comes in at (seconds), height there, length, colour, speed it sinks at, sway, beats a
    // second, spin, phase]. The gusts reach the right edge at about 8 and 20 seconds.
    $leaves = [
        [7.0, 300, 29, 1, 128, 24, 0.72,  1.7, 0.4], [7.9, 540, 24, 2, 150, 18, 0.95, -2.2, 2.1], [8.5, 215, 26, 0, 112, 30, 0.62,  1.1, 4.0], [9.4, 420, 31, 5, 142, 22, 0.80, -1.4, 5.2],
        [12.9, 330, 25, 3, 118, 34, 0.58, 0.8, 1.3], [15.8, 610, 28, 4, 126, 28, 0.66, -0.9, 3.3],
        [19.0, 380, 27, 2, 134, 22, 0.84, -1.8, 0.9], [19.9, 235, 31, 4, 116, 28, 0.60,  1.3, 2.8], [20.6, 690, 23, 0, 150, 16, 1.02,  2.4, 4.6], [21.5, 470, 28, 1, 124, 26, 0.74, -1.2, 5.9],
        [0.9, 270, 24, 5, 108, 36, 0.56,  0.7, 3.7], [3.8, 520, 30, 3, 122, 30, 0.68, -1.0, 1.8],
    ];
    foreach ($leaves as [$when, $y0, $len, $c, $sink, $sway, $beat, $spin, $ph]) {
        $age = fmod($now - $when + $L, $L);
        $px = 1108.0; $py = (float) $y0;
        $vx = -90.0 - 190 * $gust($px, $when / $L); $vy = -10.0 - 50 * $gust($px, $when / $L);
        $gone = false; $dt = 1 / 24;
        for ($t = 0.0; $t < $age; $t += $dt) {
            $wind = -56 - 260 * $gust($px, fmod(($when + $t) / $L, 1.0));
            $vx += ($wind - $vx) * $dt / 0.7;
            $vy += ($sink - $vy) * $dt / 0.65;
            $px += $vx * $dt; $py += $vy * (1 + 0.5 * sin(4 * M_PI * $beat * $t + 2 * $ph)) * $dt;
            if ($py > 1385 || $px < -40) { $gone = true; break; }
        }
        if ($gone) continue;
        $ramp = min(1.0, $age / 0.8);
        $x = $px + $ramp * $sway * sin(2 * M_PI * $beat * $age + $ph); $y = $py;
        $rot = $ph + $spin * $age + 0.7 * sin(2 * M_PI * $beat * $age + $ph);
        $squash = max(0.18, 1 - 0.75 * abs(sin(M_PI * $beat * 0.8 * $age + $ph)));

        // each on a little sheet of its own at four times the size, scaled down for a clean edge
        $half = 30; $k = 4; $S = $half * 2 * $k;
        $G = imagecreatetruecolor($S, $S); imagesavealpha($G, true); imagealphablending($G, false);
        imagefill($G, 0, 0, imagecolorallocatealpha($G, 0, 0, 0, 127));
        $ix = (int) floor($x); $iy = (int) floor($y);
        $co = cos($rot); $si = sin($rot);
        $at = fn($qx, $qy, $dx, $dy) => [(int) round(($half + $x - $ix + ($qx * $co - $qy * $squash * $si) * $len + $dx) * $k), (int) round(($half + $y - $iy + ($qx * $si + $qy * $squash * $co) * $len + $dy) * $k)];
        foreach ([[2.5, 3.5, imagecolorallocatealpha($G, 0x4A, 0x36, 0x20, 106)], [0, 0, ig_hex($G, $palette[$c])]] as [$dx, $dy, $col]) {
            $pts = []; foreach ($outline as [$qx, $qy]) { [$a, $b] = $at($qx, $qy, $dx, $dy); $pts[] = $a; $pts[] = $b; }
            imagefilledpolygon($G, $pts, $col);
        }
        imagesetthickness($G, 4);
        [$a, $b] = $at(-0.66, 0, 0, 0); [$e, $f] = $at(0.30, 0, 0, 0); imageline($G, $a, $b, $e, $f, ig_hex($G, '#7A4A22'));
        imagealphablending($im, true);
        imagecopyresampled($im, $G, $ix - $half, $iy - $half, 0, 0, $half * 2, $half * 2, $S, $S);
        imagedestroy($G);
    }
}

// Dry bluestem along the foot of the page: copper, rust and straw blades, thick and tall in the
// bottom right and dwindling leftward to a low fringe under the footer line, some stems carrying
// their pale seed tufts. A breeze stirs it, and twice a loop a harder gust runs across.
function ig_paper_bluestem($im, $u, $tall = 1.0) {
    $k = 3; $top = 1140; $H = 1350 - $top;
    $T = imagecreatetruecolor(1080 * $k, $H * $k); imagesavealpha($T, true); imagealphablending($T, false);
    imagefill($T, 0, 0, imagecolorallocatealpha($T, 0, 0, 0, 127));
    $cols = array_map(fn($h) => ig_hex($T, $h), ['#A9532F', '#8C4428', '#C27B3C', '#CBA45C', '#B58B52', '#7F5738']);
    $shadow = imagecolorallocatealpha($T, 0x4A, 0x36, 0x20, 106);
    $seed = ig_hex($T, '#FFF9EA'); $seedEdge = ig_hex($T, '#B79B6E');
    $q = $u ?? 0.0;
    $wind = function ($x, $ph) use ($u, $q) {
        if ($u === null) return 0.0;
        $gust = pow(0.5 + 0.5 * sin(2 * M_PI * 2 * $q + $x / 300), 6);
        return 4.5 * sin(2 * M_PI * 7 * $q + $x / 120 + $ph) - $gust * (24 + 7 * sin(2 * M_PI * 17 * $q + $ph));
    };
    $blade = function ($bx, $base, $h, $lean, $w0, $col, $bend, $seeds) use ($T, $k, $top, $shadow, $seed, $seedEdge) {
        $at = fn($p) => [$bx + $lean * pow($p, 1.7) + $bend * $p * $p, $base - $h * $p + abs($lean + $bend) * 0.22 * $p * $p * $p];
        foreach ([[3, 4, $shadow], [0, 0, $col]] as [$ox, $oy, $c]) {
            $l = []; $r = [];
            for ($i = 0; $i <= 10; $i++) {
                $p = $i / 10; [$x, $y] = $at($p); $hw = $w0 * (1 - $p) / 2 + 0.45;
                $l[] = [(int) round(($x - $hw + $ox) * $k), (int) round(($y + $oy - $top) * $k)];
                $r[] = [(int) round(($x + $hw + $ox) * $k), (int) round(($y + $oy - $top) * $k)];
            }
            $pts = []; foreach (array_merge($l, array_reverse($r)) as [$x, $y]) { $pts[] = $x; $pts[] = $y; }
            imagefilledpolygon($T, $pts, $c);
        }
        if ($seeds) for ($i = 0; $i < 7; $i++) {
            $p = 0.56 + $i * 0.068; [$x, $y] = $at($p); $side = $i % 2 ? 1 : -1;
            foreach ([[1.0, $seedEdge], [0.0, $seed]] as [$o, $c]) {
                imagefilledellipse($T, (int) round(($x + $side * 3.6 + $o) * $k), (int) round(($y - 3 + $o - $top) * $k), (int) round(5.4 * $k), (int) round(5.4 * $k), $c);
                imagefilledellipse($T, (int) round(($x + $side * 5.8 + $o) * $k), (int) round(($y - 6 + $o - $top) * $k), (int) round(3.4 * $k), (int) round(3.4 * $k), $c);
            }
        }
    };
    mt_srand(1205);
    $R = fn($a, $b) => mt_rand((int) ($a * 100), (int) ($b * 100)) / 100;
    // clumps, back to front: [middle, height, blades, half-width]
    foreach ([[1092, 150, 26, 28], [1022, 172, 36, 34], [942, 118, 30, 34], [858, 94, 24, 32], [772, 70, 18, 28], [690, 52, 14, 24], [606, 40, 10, 20], [1060, 84, 24, 46], [896, 54, 18, 44]] as [$cx, $ch, $n, $spread]) {
        for ($i = 0; $i < $n; $i++) {
            $off = $R(-1, 1); $h = $ch * $tall * $R(0.48, 1.0); $ph = $R(0, 6.28);
            $lean = $off * $ch * $tall * 0.42 + $R(-12, 12);
            $col = $cols[mt_rand(0, 5)];
            $has = $ch > 60 && $h > $ch * $tall * 0.74 && mt_rand(0, 2) === 0;
            $w0 = $R(3.4, 6.4);
            $blade($cx + $off * $spread, 1352, $h, $lean, $has ? 3.0 : $w0, $col, $wind($cx, $ph * 0.25) * $h / 130, $has);
        }
    }
    // the fringe the whole width of the page
    for ($x = -4; $x < 1090; $x += 6) {
        $h = $R(10, 27); $lean = $R(-12, 12); $ph = $R(0, 6.28);
        $blade($x + $R(-3, 3), 1352, $h, $lean, $R(3.0, 5.2), $cols[mt_rand(0, 5)], $wind($x, $ph * 0.3) * $h / 90, false);
    }
    mt_srand();
    imagealphablending($im, true);
    imagecopyresampled($im, $T, 0, $top, 0, 0, 1080, $H, 1080 * $k, $H * $k);
    imagedestroy($T);
}

function ig_build_list_page_paper(array $films, $date, $moreCount = 0, $anim = null) {
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);

    // $anim = ['frame', 'frames', 'fps'] renders one frame of the looping
    // October version (see ig_theme_animates()); null is the still, which is
    // unaffected. Every moving part is a whole number of cycles per loop so
    // the last frame leads straight back into the first.
    $t = $anim !== null ? $anim['frame'] / $anim['frames'] : 0.0;
    // The October loop may run several 8-second cycles (see ig_anim_frames()). The webs, glints, small
    // spider and patrol keep their own 8-second cycle, $tt; $t is the position in the whole loop, which
    // the big widow's long drop is timed against.
    $tt = $anim !== null ? fmod($t * $anim['frames'] / IG_ANIM_FRAMES, 1.0) : 0.0;

    // In October the paper warms to a parchment and the brand red turns a
    // burnt pumpkin orange (the fall half of the seasonal look; the
    // Halloween half is drawn after the top rule below). The variable keeps
    // its $red name — it is "the accent", whichever hue the season makes it.
    // December's paper is a warm oat, for the tail end of fall; the red stays the brand's own.
    $season  = ig_halloween_season($date); $dec = ig_december($date);
    $paper   = ig_hex($im, $season ? '#F6EBD9' : ($dec ? '#F3ECDC' : '#F4F1EB'));
    $red     = ig_hex($im, $season ? '#B8531A' : '#922E32');
    $ink     = ig_hex($im, '#14120F');
    $muted   = ig_hex($im, $season ? '#76654F' : ($dec ? '#6E6252' : '#6B6659'));
    $divider = ig_hex($im, $season ? '#E2D3B8' : ($dec ? '#DDCFB2' : '#DED7C7'));
    $placeholder = ig_hex($im, $season ? '#EBDCC3' : ($dec ? '#E6DAC0' : '#E4DECE'));
    // A few points darker than $paper — extremely subtle by design, same
    // idea as Newsprint/Neon's own zebra fill, just tinted for this palette.
    $stripe  = ig_hex($im, $season ? '#EFE1CA' : ($dec ? '#ECE2CC' : '#ECE7DD'));

    imagefill($im, 0, 0, $paper);

    // Red rule under the header, same visual role as the accent bars in v7.
    imagefilledrectangle($im, 0, 0, $w, 14, $red);

    if ($season) {
        // The Halloween half, and for Paper it is spiders. The header's
        // right-hand band is empty (the kicker and date sit left and lower),
        // so a big web fills the top-right corner with a black widow hanging
        // inside it and a smaller spider off to its left; the bottom-right
        // has a web of its own, drawn later over the list. The widow's
        // hourglass is the accent colour. The top-left stays clear for the
        // wordmark chip, and the left of the footer for its text.
        $web  = imagecolorallocatealpha($im, 0x4A, 0x3B, 0x2E, 78);
        $dark = ig_hex($im, '#1A1511');

        // Animated: both spiders sway on their threads (the top of each
        // thread stays put while the body swings) and lower and raise
        // themselves, legs twitching; the webs shiver. Still: all zeros.
        $wobTop = $wobBot = 0.0;
        $big = ['x' => 925.0, 'len' => 100.0, 'phase' => null];
        $small = ['x' => 800.0, 'len' => 54.0, 'phase' => null];
        if ($anim !== null) {
            $tau = 2 * M_PI;
            $wobTop = 0.30 * sin($tau * 2 * $tt);
            $wobBot = 0.30 * sin($tau * 2 * $tt + 1.7);
            // Once a loop the widow makes a long drop (the loop is three 8-second cycles; this is timed
            // against all of it). She hangs in her usual place for the first third, then falls — faster
            // and faster — most of the way down the card, over the listings, brought up short and bouncing
            // on her thread; she hangs there, swaying, a few seconds; then climbs back hand over hand,
            // slowly, in a rippling, eased climb, and rests again. Zero at both ends, so the loop closes.
            $dropPx = 700;
            if     ($t < 0.30)  $p = 0.0;
            elseif ($t < 0.335) { $u = ($t - 0.30) / 0.035;  $p = $u * $u; }
            elseif ($t < 0.46)  { $u = ($t - 0.335) / 0.125; $p = 1 + 0.05 * exp(-4 * $u) * sin(6 * M_PI * $u); }
            elseif ($t < 0.92)  { $u = ($t - 0.46) / 0.46;   $p = max(0.0, 1 - ig_ease($u) + 0.02 * sin(24 * M_PI * $u) * sin(M_PI * $u)); }
            else                $p = 0.0;
            $drop = $dropPx * $p;
            $moving = ($t >= 0.30 && $t < 0.92);
            $big   = ['x' => 925 + (7 + 9 * min(1.0, $p)) * sin($tau * 2 * $tt), 'len' => 100 + 8 * sin($tau * $tt + 1.0) + $drop,
                      'phase' => $tau * 8 * $tt + ($moving ? 0.55 * $anim['frame'] : 0.0)];
            $small = ['x' => 800 + 4 * sin($tau * 3 * $tt + 0.9), 'len' => 54 + 5 * sin($tau * 2 * $tt + 0.6),     'phase' => $tau * 12 * $tt + 2.0];
        }
        ig_cobweb($im, $w - 40, 30, 210, $web, -1, 1, $wobTop);
        if ($anim !== null) {
            // Glints: the accent colour, twinkling on junctions of the web —
            // each on its own beat, once a loop, so one is catching the light
            // somewhere most of the time. Narrow peaks (sin^8) keep each one
            // brief.
            $accent = imagecolorsforindex($im, $red);
            foreach ([[22.5, 0.46, 0.00], [45, 0.68, 0.43], [67.5, 0.46, 0.71], [45, 0.92, 0.14], [67.5, 0.92, 0.57], [22.5, 0.68, 0.86], [45, 0.26, 0.29]] as [$deg, $f, $ph]) {
                $i = pow(max(0.0, sin(2 * M_PI * ($tt + $ph))), 8);
                if ($i < 0.08) continue;
                [$gx, $gy] = ig_web_junction($w - 40, 30, 210, -1, 1, $deg, $f);
                ig_glint($im, $gx, $gy, 4 + 9 * $i, imagecolorallocatealpha($im, $accent['red'], $accent['green'], $accent['blue'], 127 - (int) round(105 * $i)));
            }
        }
        // Thread tops are fixed at y 20 and y 16; the body hangs $len below.
        // (animated, the widow is drawn at the end of the page so her drop crosses the listings)
        if ($anim === null) ig_spider($im, $big['x'], 20 + $big['len'], $big['len'], 26, $dark, $red, 925, $big['phase']);
        ig_spider($im, $small['x'], 16 + $small['len'], $small['len'], 13, $dark, null, 800, $small['phase']);
    }

    // December: grackles on a wire, across the top where the spiders were.
    $u = $anim !== null ? $t : null;
    if ($dec) { $story = ig_hanukkah_last_day($date); ig_paper_wire($im, $u, $story ? IG_HANUKKAH_LOOP : 24.0, $story); }

    $margin = 80;

    // December: leaves blow across in front of the listings' bands and rules but behind all the
    // lettering, so those go down first. (336 is where the first row starts.)
    if ($dec) {
        $n = min(count($films), 10); $rh = ig_list_row_geometry($n)['rowHeight'];
        imagefilledrectangle($im, $margin, 296, $w - $margin, 297, $divider);   // the rule under the date
        for ($i = 0; $i < $n; $i++) {
            $ry = 336 + $i * $rh;
            if ($i % 2 === 1) imagefilledrectangle($im, $margin, $ry - 15, $w - $margin, $ry + $rh - 15, $stripe);
            if ($i < $n - 1) imagefilledrectangle($im, $margin, $ry + $rh - 15, $w - $margin, $ry + $rh - 14, $divider);
        }
        ig_paper_leaves($im, $u ?? 0.0);
    }

    // "Cinema Texas" wordmark chip — the same lockup the site header uses,
    // rendered here since a posted image needs its own brand mark.
    $chipText = 'CINEMA TEXAS';
    $chipBox  = imagettfbbox(20, 0, IG_FONT_BODY, $chipText);
    $chipW    = $chipBox[2] - $chipBox[0];
    ig_pill($im, $margin, 70, $margin + $chipW + 48, 114, $red);
    imagettftext($im, 20, 0, $margin + 24, 100, $paper, IG_FONT_BODY, $chipText);

    $y = 180;
    imagettftext($im, 28, 0, $margin, $y, $red, IG_FONT_BODY, strtoupper('Today in Austin'));
    $y += 66;
    imagettftext($im, 50, 0, $margin, $y, $ink, IG_FONT_HEADLINE, date('l, F j', $date));
    $y += 50;

    if (!$dec) imagefilledrectangle($im, $margin, $y, $w - $margin, $y + 1, $divider);
    $y += 40;

    // Row size adapts to how many are actually on this page — see
    // ig_list_row_geometry(). Capped at 10 outright (its own smallest
    // tier is sized for exactly that many), so there's no longer a
    // separate available-height division to get out of sync with it.
    $geo   = ig_list_row_geometry(min(count($films), 10));
    $thumbW = $geo['thumbW'];
    $thumbH = $geo['thumbH'];
    $textX  = $margin + $thumbW + 28;
    $textMaxWidth = $w - $margin - $textX;

    $rowHeight = $geo['rowHeight'];
    $footerY   = $h - 60;
    $rows      = array_slice($films, 0, 10);
    $extra     = count($films) - count($rows);

    if (empty($films)) {
        imagettftext($im, 28, 0, $margin, $y, $muted, IG_FONT_BODY, 'Nothing scraped for today — check back later.');
    }

    $lastIndex = count($rows) - 1;
    foreach ($rows as $i => $film) {
        // Extremely subtle zebra banding — every other row gets a barely
        // darker strip behind it, same technique Newsprint/Neon already use.
        if ($i % 2 === 1 && !$dec) {
            imagefilledrectangle($im, $margin, $y - 15, $w - $margin, $y + $rowHeight - 15, $stripe);
        }

        $thumb = ig_fetch_thumb($film['poster'], $thumbW, $thumbH);
        if ($thumb) {
            imagecopy($im, $thumb, $margin, $y, 0, 0, $thumbW, $thumbH);
            imagedestroy($thumb);
        } else {
            imagefilledrectangle($im, $margin, $y, $margin + $thumbW, $y + $thumbH, $placeholder);
            $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
            $initSize = max(20, (int) round($geo['titleSize'] * 1.1));
            $ibox = imagettfbbox($initSize, 0, IG_FONT_HEADLINE, $initial);
            $iw = $ibox[2] - $ibox[0];
            imagettftext($im, $initSize, 0, (int) ($margin + ($thumbW - $iw) / 2), $y + (int) ($thumbH / 2) + (int) round($initSize / 3), $muted, IG_FONT_HEADLINE, $initial);
        }

        $title = ig_fit_text(mb_strtoupper($film['title']), IG_FONT_HEADLINE, $geo['titleSize'], $textMaxWidth - ig_print_tag_reserve($film, $geo['titleSize']));
        imagettftext($im, $geo['titleSize'], 0, $textX, $y + $geo['titleOffsetY'], $ink, IG_FONT_HEADLINE, $title);
        ig_format_tag_title($im, $film, $textX, $y + $geo['titleOffsetY'], $geo['titleSize'], $title, IG_FONT_HEADLINE);

        $row = ig_row_text($film, $geo['metaSize'], $textX, ig_row_title_end($film, $geo['titleSize'], IG_FONT_HEADLINE, $title, $textX), $textMaxWidth);
        ig_row_draw($im, $row, $geo['metaSize'], $y + $geo['titleOffsetY'], $y + $geo['metaOffsetY'], $muted, $red);

        $y += $rowHeight;
        if ($i < $lastIndex && !$dec) {
            imagefilledrectangle($im, $margin, $y - 15, $w - $margin, $y - 14, $divider);
        }
    }

    // The bottom-right web goes down after the rows, not before them, so it
    // lies across the corner of the list itself — over the last row's stripe
    // — rather than being painted over by it. ($web is the October colour
    // allocated with the other Halloween pieces above.)
    if ($season) {
        ig_cobweb($im, $w - 46, $h - 46, 180, $web, -1, -1, $wobBot);

        if ($anim !== null) {
            // Glints on this web too, drawn over the list with it.
            $accent = imagecolorsforindex($im, $red);
            foreach ([[22.5, 0.68, 0.07], [45, 0.46, 0.50], [67.5, 0.68, 0.79], [45, 0.92, 0.21], [22.5, 0.92, 0.64], [67.5, 0.46, 0.36]] as [$deg, $f, $ph]) {
                $i = pow(max(0.0, sin(2 * M_PI * ($tt + $ph))), 8);
                if ($i < 0.08) continue;
                [$gx, $gy] = ig_web_junction($w - 46, $h - 46, 180, -1, -1, $deg, $f);
                ig_glint($im, $gx, $gy, 4 + 9 * $i, imagecolorallocatealpha($im, $accent['red'], $accent['green'], $accent['blue'], 127 - (int) round(105 * $i)));
            }

            // A tiny spider patrols this web and the corner of the list: out
            // along a diagonal from the web's corner, a turn on the spot, back
            // again, another turn — facing the way it is going throughout.
            // The timeline is shifted so frame 0 falls in the middle of the
            // turn at the corner, and every segment is eased, so the loop
            // closes with the spider already standing still.
            $ax = 1012.0; $ay = 1292.0; $bx = 940.0; $by = 1219.0;
            $hAB = atan2($bx - $ax, -($by - $ay));
            $u = fmod($tt + 0.93, 1.0);
            if ($u < 0.38)      { $s = ig_ease($u / 0.38);                 $hd = $hAB;                                   $sc = 0.2 + 0.8 * sin(M_PI * $u / 0.38); }
            elseif ($u < 0.48)  { $s = 1.0;                                $hd = $hAB + M_PI * ig_ease(($u - 0.38) / 0.10); $sc = 0.3; }
            elseif ($u < 0.86)  { $s = 1 - ig_ease(($u - 0.48) / 0.38);    $hd = $hAB + M_PI;                            $sc = 0.2 + 0.8 * sin(M_PI * ($u - 0.48) / 0.38); }
            else                { $s = 0.0;                                $hd = $hAB + M_PI + M_PI * ig_ease(($u - 0.86) / 0.14); $sc = 0.3; }
            ig_spider_crawl($im, $ax + ($bx - $ax) * $s, $ay + ($by - $ay) * $s, 13, $dark, $hd, 2 * M_PI * 20 * $tt, $sc);
        }
    }

    // $extra is this page's own row-capacity overflow (Default mode, or a
    // Manual per-page count set higher than actually fits); $moreCount is
    // screenings waiting on a later carousel page. Either way there's more
    // than what's showing, but only $moreCount means there's somewhere to
    // actually swipe to — that's the only case that earns the arrow.
    $totalMore = $extra + $moreCount;
    if ($totalMore > 0) {
        $label = "+{$totalMore} MORE";
        // Centered in whatever room is actually left below the last row,
        // not hugging it — a page well under its 6-row capacity can leave a
        // lot of that room, and a fixed offset left the line sitting right
        // against the last poster regardless of how much space followed it.
        $midY  = $y + (int) round(($footerY - 30 - $y) / 2);
        $textY = $midY + 8;
        imagettftext($im, 28, 0, $margin, $textY, $red, IG_FONT_BODY, $label);
        if ($moreCount > 0) {
            $box = imagettfbbox(28, 0, IG_FONT_BODY, $label);
            $tw  = $box[2] - $box[0];
            $ax  = $margin + $tw + 22;
            ig_draw_arrow($im, $ax, $textY - 12, $ax + 34, $red);
        }
    }

    if ($dec && ig_hanukkah_last_day($date)) {
        ig_paper_hanukkah_table($im, $u, $divider);   // a table in place of the grass: the hanukkiah, and the dreidel with its grackle
    } elseif ($dec) {
        ig_paper_bluestem($im, $u);
    }

    imagettftext($im, 22, 0, $margin, $footerY, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');

    if ($season && $anim !== null) {
        ig_spider($im, $big['x'], 20 + $big['len'], $big['len'], 26, $dark, $red, 925, $big['phase']);
    }

    return $im;
}

// A classic theatre marquee, at night: black background, a border of gold
// bulbs, showtimes in the same gold rather than paper's red. Row geometry
// comes from the shared ig_list_row_geometry() — only the palette and the
// bulb frame change, so this stays a drop-in for the same pagination math.
function ig_build_list_page_marquee(array $films, $date, $moreCount = 0, $anim = null) {
    if (ig_december($date)) return ig_build_list_page_marquee_chill($films, $date, $moreCount, $anim);
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    // $anim = ['frame' => int, 'frames' => int, 'fps' => int] renders one
    // frame of the looping version of this panel (96 frames at 12 fps, an
    // 8-second loop); null is the ordinary still and is unchanged. Every
    // moving part is a whole number of cycles over the loop so the last
    // frame leads straight back into the first.
    $t = $anim !== null ? $anim['frame'] / $anim['frames'] : 0.0;
    // The moon, its cloud and the cobwebs move at the pace of a 4-second loop; on a
    // longer one they simply repeat more cycles of it. $k stays a whole
    // number while the loop is a multiple of 4 seconds, so they still close.
    $k = $anim !== null ? ($anim['frames'] / $anim['fps']) / 4 : 1;
    // How hard the breeze is blowing (see ig_marquee_gust()).
    $gust = $anim !== null ? ig_marquee_gust($anim['frame'], $anim['frames']) : 0.0;

    // In October the marquee's gold bulbs and accents turn pumpkin orange
    // (the fall half of the seasonal look); the Halloween half is drawn
    // after the bulbs below. The variable keeps its $gold name — it is
    // "the accent", whichever hue the season makes it.
    $season      = ig_halloween_season($date);
    [$ar, $ag, $ab] = $season ? [0xF2, 0x8A, 0x2E] : [0xF2, 0xC1, 0x4E];

    $bg          = ig_hex($im, '#14120F');
    $ink         = ig_hex($im, '#F2EEE5');
    $muted       = ig_hex($im, '#B5AFA0');
    $divider     = ig_hex($im, '#3A362E');
    $placeholder = ig_hex($im, '#2A2620');
    $gold        = imagecolorallocate($im, $ar, $ag, $ab);
    $goldGlow    = imagecolorallocatealpha($im, $ar, $ag, $ab, 100);
    // A touch lighter than $bg, not darker — this palette is already near-
    // black, so "subtle" here means barely lifting off it rather than
    // deepening a shadow.
    $stripe      = ig_hex($im, $season ? '#211810' : '#1C1912');

    imagefill($im, 0, 0, $bg);
    ig_marquee_bulbs($im, 28, 28, $w - 28, $h - 28, 40, $goldGlow, $gold, $season, $anim);

    if ($season) {
        // A pale moon in the empty band right of the kicker (the date
        // headline sits below it), a small cloud across it, and cobwebs in the two
        // right-hand corners — the left ones would sit under the kicker and
        // the footer text.
        $mx = 770; $my = 98; $mr = 46;
        // The moon's halo breathes: its rings brighten and settle once per loop.
        $pulse = $anim === null ? 0 : (int) round(9 * (0.5 + 0.5 * sin(2 * M_PI * $k * $t)));
        foreach ([34, 24, 14] as $grow) {
            imagefilledellipse($im, $mx, $my, ($mr + $grow) * 2, ($mr + $grow) * 2, imagecolorallocatealpha($im, $ar, $ag, $ab, 120 - $pulse));
        }
        imagefilledellipse($im, $mx, $my, $mr * 2, $mr * 2, ig_hex($im, '#EADFC2'));
        // One small, calm cloud across the moon's right edge. It sits still, and eases a little to
        // the right while a gust blows, then back (still: parked a little over it).
        ig_moon_cloud($im, $mx + 42 + 6 * $gust, $my + 14, 0.62);
        $web = imagecolorallocatealpha($im, 0xB5, 0xAF, 0xA0, 78);
        // Small webs in the two top corners — the left one is kept just
        // short of the kicker beneath it — and a big one in the bottom-right
        // with the pumpkins sitting over its left edge.
        // The webs stir in the breeze (animated only).
        $wob = $anim === null ? 0.0 : (0.08 + 0.3 * $gust) * sin(4 * M_PI * $k * $t * 2);
        ig_cobweb($im, 46, 46, 80, $web, 1, 1, $wob);
        ig_cobweb($im, $w - 46, 46, 80, $web, -1, 1, $wob);
        ig_cobweb($im, $w - 46, $h - 46, 180, $web, -1, -1, $wob);
        ig_pumpkin($im, $w - 190, $h - 50, 44, true, $anim);
        ig_pumpkin($im, $w - 268, $h - 50, 28);
    }

    $margin = 80;

    $y = 150;
    imagettftext($im, 26, 0, $margin, $y, $gold, IG_FONT_BODY, strtoupper('Showing Tonight'));
    $y += 66;
    imagettftext($im, 50, 0, $margin, $y, $ink, IG_FONT_HEADLINE, date('l, F j', $date));
    $y += 50;

    imagefilledrectangle($im, $margin, $y, $w - $margin, $y + 1, $divider);
    $y += 40;

    $geo   = ig_list_row_geometry(min(count($films), 10));
    $thumbW = $geo['thumbW'];
    $thumbH = $geo['thumbH'];
    $textX  = $margin + $thumbW + 28;
    $textMaxWidth = $w - $margin - $textX;

    $rowHeight = $geo['rowHeight'];
    $footerY   = $h - 60;
    $rows      = array_slice($films, 0, 10);
    $extra     = count($films) - count($rows);

    if (empty($films)) {
        imagettftext($im, 28, 0, $margin, $y, $muted, IG_FONT_BODY, 'Nothing scraped for today — check back later.');
    }

    $lastIndex = count($rows) - 1;
    foreach ($rows as $i => $film) {
        if ($i % 2 === 1) {
            imagefilledrectangle($im, $margin, $y - 15, $w - $margin, $y + $rowHeight - 15, $stripe);
        }

        $thumb = ig_fetch_thumb($film['poster'], $thumbW, $thumbH);
        if ($thumb) {
            imagecopy($im, $thumb, $margin, $y, 0, 0, $thumbW, $thumbH);
            imagedestroy($thumb);
        } else {
            imagefilledrectangle($im, $margin, $y, $margin + $thumbW, $y + $thumbH, $placeholder);
            $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
            $initSize = max(20, (int) round($geo['titleSize'] * 1.1));
            $ibox = imagettfbbox($initSize, 0, IG_FONT_MARQUEE_TITLE, $initial);
            $iw = $ibox[2] - $ibox[0];
            imagettftext($im, $initSize, 0, (int) ($margin + ($thumbW - $iw) / 2), $y + (int) ($thumbH / 2) + (int) round($initSize / 3), $gold, IG_FONT_MARQUEE_TITLE, $initial);
        }

        $title = ig_fit_text(mb_strtoupper($film['title']), IG_FONT_MARQUEE_TITLE, $geo['titleSize'], $textMaxWidth - ig_print_tag_reserve($film, $geo['titleSize']));
        imagettftext($im, $geo['titleSize'], 0, $textX, $y + $geo['titleOffsetY'], $ink, IG_FONT_MARQUEE_TITLE, $title);
        ig_format_tag_title($im, $film, $textX, $y + $geo['titleOffsetY'], $geo['titleSize'], $title, IG_FONT_MARQUEE_TITLE);

        $row = ig_row_text($film, $geo['metaSize'], $textX, ig_row_title_end($film, $geo['titleSize'], IG_FONT_MARQUEE_TITLE, $title, $textX), $textMaxWidth);
        ig_row_draw($im, $row, $geo['metaSize'], $y + $geo['titleOffsetY'], $y + $geo['metaOffsetY'], $muted, $gold);

        $y += $rowHeight;
        if ($i < $lastIndex) {
            imagefilledrectangle($im, $margin, $y - 15, $w - $margin, $y - 14, $divider);
        }
    }

    $totalMore = $extra + $moreCount;
    if ($totalMore > 0) {
        $label = "+{$totalMore} MORE";
        $midY  = $y + (int) round(($footerY - 30 - $y) / 2);
        $textY = $midY + 8;
        imagettftext($im, 28, 0, $margin, $textY, $gold, IG_FONT_BODY, $label);
        if ($moreCount > 0) {
            $box = imagettfbbox(28, 0, IG_FONT_BODY, $label);
            $tw  = $box[2] - $box[0];
            $ax  = $margin + $tw + 22;
            ig_draw_arrow($im, $ax, $textY - 12, $ax + 34, $gold);
        }
    }

    imagettftext($im, 22, 0, $margin, $footerY, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');

    if ($anim !== null && $season) ig_marquee_leaves($im, $w, $anim);

    return $im;
}

// ── December's marquee: a chilly fall afternoon on the street ─────────────────
// Friday: cold, grey and blowing. The theatre's attraction board fills the card, its milk glass lit
// even in the daytime, the list on it in black letters, the enamel frame round it running its chase of
// bulbs. Above it a strip of overcast sky over the cornice, the clouds going over on the wind, and a
// bare branch reaching in from the tree next door; below it the canopy's lights, the lobby doors glowing
// and the sidewalk. The wind comes in two gusts (ig_marquee_gust()): the branch leans and its last
// leaves shiver, dry leaves blow across the board, and the ones in the gutter skitter along. A 60s loop:
// every cloud makes one crossing and the gutter leaves one trip along the street, so it closes.
const IG_MQD_STILL  = 0.30;
const IG_MQD_X      = [44, 892];                    // the attraction board's outer edges (its top is the page's $top): the
                                                    // list sits to the left, as on the other Decembers, the blade on the right
const IG_MQD_BOTTOM = 1104;
const IG_MQD_BAND   = 30;                           // the enamel frame the bulbs sit in
const IG_MQD_STREET = 1294;                         // where the sidewalk starts
const IG_MQD_BLADE  = [914, 158, 1042, 1080];       // the vertical sign
const IG_MQD_CASES  = [[58, 148], [932, 1022]];     // the poster cases, either side of the entrance
const IG_MQD_INK    = '#1A1714';
// December's leaves: the last of them, dry and brown, the colour gone out of them
const IG_MARQUEE_DRY = [[0x7A, 0x4A, 0x24], [0xA0, 0x5A, 0x26], [0xA8, 0x84, 0x4A], [0x6A, 0x44, 0x2A]];

// Everything that doesn't move, for a sign whose top is at $top: the sky, the cornice and the brick
// wall, the sign's enamel frame and its lit panel, the canopy with its row of bulbs underneath, the
// lobby doors and the sidewalk. Cached.
function ig_mqd_backdrop($top) {
    static $cache = [];
    if (isset($cache[$top])) return $cache[$top];
    $w = 1080; $h = 1350;
    [$sx1, $sx2] = IG_MQD_X; $sy2 = IG_MQD_BOTTOM; $hz = $top - 24; $st = IG_MQD_STREET;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);
    $mix = fn($a, $b, $t) => (int) round($a + ($b - $a) * $t);
    $grad = function ($x1, $y1, $x2, $y2, $c1, $c2) use ($im, $mix) {             // a vertical gradient, top colour to bottom
        for ($y = $y1; $y <= $y2; $y++) {
            $t = ($y - $y1) / max(1, $y2 - $y1);
            imageline($im, $x1, $y, $x2, $y, $mix($c1 >> 16, $c2 >> 16, $t) << 16 | $mix($c1 >> 8 & 255, $c2 >> 8 & 255, $t) << 8 | $mix($c1 & 255, $c2 & 255, $t));
        }
    };
    $grad(0, 0, $w, $hz - 1, 0x76838F, 0xB4BABE);                                     // overcast: cold grey-blue, paler down low
    // the brick: courses of 11px, staggered, each brick a little different
    imagefilledrectangle($im, 0, $hz + 18, $w, $st, 0x46291F);
    $hash = fn($n) => ig_rain_hash($n, 409);
    for ($r = 0, $y = $hz + 18; $y < $st; $r++, $y += 11) {
        for ($x = -($r % 2) * 17, $c = 0; $x < $w; $x += 34, $c++) {
            $v = 0.84 + 0.24 * $hash($r * 97 + $c);
            imagefilledrectangle($im, $x, $y, $x + 31, $y + 8, $mix(0, 0x70, $v) << 16 | $mix(0, 0x3C, $v) << 8 | $mix(0, 0x2E, $v));
        }
    }
    // the limestone cornice, and its shadow on the wall
    imagefilledrectangle($im, 0, $hz, $w, $hz + 17, 0xB5AA97);
    imagefilledrectangle($im, 0, $hz, $w, $hz + 2, 0xD0C6B4);
    for ($x = 4; $x < $w; $x += 16) imagefilledrectangle($im, $x, $hz + 10, $x + 8, $hz + 15, 0x8E8474);
    imagefilledrectangle($im, 0, $hz + 16, $w, $hz + 17, 0x6E6456);
    for ($i = 0; $i < 10; $i++) imageline($im, 0, $hz + 18 + $i, $w, $hz + 18 + $i, (70 + 5 * $i) << 24);
    // the attraction board: its shadow on the wall, the enamel, the panel lit from behind
    imagefilledrectangle($im, $sx1 + 10, $top + 12, $sx2 + 10, $sy2 + 12, 80 << 24);
    imagefilledrectangle($im, $sx1, $top, $sx2, $sy2, 0x4A1519);
    imagefilledrectangle($im, $sx1 + 3, $top + 3, $sx2 - 3, $sy2 - 3, 0x7A2328);
    imagefilledrectangle($im, $sx1 + 3, $top + 3, $sx2 - 3, $top + 5, 0x9C3D3F);
    $b = IG_MQD_BAND; $px1 = $sx1 + $b; $px2 = $sx2 - $b; $py1 = $top + $b; $py2 = $sy2 - $b;
    imagefilledrectangle($im, $px1 - 3, $py1 - 3, $px2 + 3, $py2 + 3, 0x3A1013);
    $cx = ($px1 + $px2) / 2; $cy = ($py1 + $py2) / 2;
    for ($y = $py1; $y <= $py2; $y++) for ($x = $px1; $x <= $px2; $x++) {
        $t = pow(min(1.0, hypot(($x - $cx) / (($px2 - $px1) * 0.62), ($y - $cy) / (($py2 - $py1) * 0.62))), 2.2);
        imagesetpixel($im, $x, $y, $mix(0xF7, 0xE4, $t) << 16 | $mix(0xF3, 0xDB, $t) << 8 | $mix(0xE9, 0xCA, $t));
    }

    // the canopy over the entrance: its enamel fascia between brass trims, a row of bulbs along it,
    // and its shade on the storefront underneath
    $cv = $sy2 + 8;
    imagefilledrectangle($im, 14, $cv, $w - 14, $cv + 34, 0x5A191D);
    imagefilledrectangle($im, 14, $cv, $w - 14, $cv + 2, 0xC29A56);
    imagefilledrectangle($im, 14, $cv + 32, $w - 14, $cv + 34, 0x8A6A3A);
    for ($x = 34; $x < $w - 20; $x += 32) {
        imagefilledellipse($im, $x, $cv + 17, 15, 15, 98 << 24 | 0xF5C870);
        imagefilledellipse($im, $x, $cv + 17, 6, 6, 0xFBE3A8);
    }
    $sf = $cv + 35;                                                                   // the storefront, from under the canopy to the sidewalk
    for ($i = 0; $i < 26; $i++) imageline($im, 0, $sf + $i, $w, $sf + $i, (50 + 3 * $i) << 24);
    // the entrance: a recess, darker, with the box office in the middle and a pair of doors either side
    imagefilledrectangle($im, 200, $sf + 4, 880, $st, 0x2A1D17);
    imagefilledrectangle($im, 200, $sf + 4, 880, $sf + 7, 0x1A110D);
    foreach ([214, 662] as $px) {
        for ($d = 0; $d < 2; $d++) {
            $dx1 = $px + 102 * $d; $dx2 = $dx1 + 96; $dy1 = $sf + 22;
            imagefilledrectangle($im, $dx1 - 3, $sf + 10, $dx2 + 3, $st, 0x1E150E);     // the bronze frame
            $grad($dx1 + 3, $sf + 13, $dx2 - 3, $dy1 - 4, 0xA8763C, 0x8A5C2C);            // the transom
            ig_mqd_door($im, $dx1, $d === 0);                                         // the door, shut
        }
    }
    // the box office: an enamel booth, its window lit, TICKETS over it in brass
    $bx1 = 440; $bx2 = 640;
    imagefilledrectangle($im, $bx1, $sf + 10, $bx2, $st, 0x6A1E22);
    imagefilledrectangle($im, $bx1, $sf + 10, $bx2, $sf + 13, 0xC29A56);
    imagefilledrectangle($im, $bx1 + 8, $sf + 16, $bx2 - 8, $sf + 38, 0x2A0C0F);
    $tb = imagettfbbox(15, 0, IG_FONT_BODY, 'T I C K E T S');
    imagettftext($im, 15, 0, (int) (($bx1 + $bx2 - ($tb[2] - $tb[0])) / 2), $sf + 34, 0xE2BE74, IG_FONT_BODY, 'T I C K E T S');
    $wy1 = $sf + 48; $wy2 = $st - 44; $wx1 = $bx1 + 24; $wx2 = $bx2 - 24;
    imagefilledrectangle($im, $wx1 - 5, $wy1 - 5, $wx2 + 5, $wy2 + 5, 0xC29A56);
    $grad($wx1, $wy1, $wx2, $wy2, 0xF6D896, 0xC88E4C);
    imagefilledpolygon($im, [$wx1 + 18, $wy1, $wx1 + 44, $wy1, $wx1 + 14, $wy2, $wx1, $wy2, $wx1, $wy1 + 30], 104 << 24 | 0xFFF6E0);
    imagefilledrectangle($im, ($wx1 + $wx2) / 2 - 1, $wy1, ($wx1 + $wx2) / 2 + 1, $wy2, 0xC29A56);
    imagefilledrectangle($im, ($wx1 + $wx2) / 2 - 24, $wy2 - 9, ($wx1 + $wx2) / 2 + 24, $wy2, 0x2A1D17);   // the slot for the money
    imagefilledrectangle($im, $bx1 + 4, $wy2 + 6, $bx2 - 4, $wy2 + 12, 0xC29A56);                       // the counter
    imagefilledrectangle($im, $bx1 + 4, $wy2 + 12, $bx2 - 4, $wy2 + 14, 0x3A1013);
    for ($x = $bx1 + 20; $x < $bx2 - 10; $x += 40) imagefilledrectangle($im, $x, $wy2 + 22, $x + 24, $st - 8, 0x5A181C);   // panels below
    // the poster cases either side, brass, lit: the posters go in per page (ig_mqd_cases())
    foreach (IG_MQD_CASES as [$x1, $x2]) {
        imagefilledrectangle($im, $x1 + 6, $sf + 18, $x2 + 6, $st - 6, 80 << 24);
        imagefilledrectangle($im, $x1, $sf + 12, $x2, $st - 12, 0xB08A4A);
        imagefilledrectangle($im, $x1 + 5, $sf + 17, $x2 - 5, $st - 17, 0xF4EEDF);
    }
    // the sidewalk, its joints running away from us, and the curb
    $grad(0, $st, $w, $h - 9, 0xA6A199, 0x928D85);
    imagefilledrectangle($im, 0, $st, $w, $st + 2, 0x6A6560);
    foreach ([60, 330, 600, 870, 1140] as $x) imageline($im, $x, $st + 3, $x - 40, $h - 9, 0x7E7972);
    imagefilledrectangle($im, 0, $h - 9, $w, $h - 8, 0xBDB8AF);
    imagefilledrectangle($im, 0, $h - 7, $w, $h, 0x5C5853);
    $cache[$top] = $im;
    return $im;
}

// The blade: the tall sign standing out from the wall on the right, CINEMA down it in lit letters on a
// dark field inside the enamel, the same chase running round its edge. Static parts here; the bulbs go
// in with the board's.
function ig_mqd_blade($im) {
    [$x1, $y1, $x2, $y2] = IG_MQD_BLADE;
    imagefilledrectangle($im, IG_MQD_X[1] - 2, $y1 + 160, $x1, $y1 + 170, 0x221C1A);   // its brackets to the wall
    imagefilledrectangle($im, IG_MQD_X[1] - 2, $y2 - 80, $x1, $y2 - 70, 0x221C1A);
    imagefilledrectangle($im, $x1 + 8, $y1 + 10, $x2 + 8, $y2 + 10, 80 << 24);
    imagefilledrectangle($im, $x1, $y1, $x2, $y2, 0x4A1519);
    imagefilledrectangle($im, $x1 + 3, $y1 + 3, $x2 - 3, $y2 - 3, 0x7A2328);
    imagefilledrectangle($im, $x1 + 3, $y1 + 3, $x2 - 3, $y1 + 5, 0x9C3D3F);
    $b = IG_MQD_BAND;
    imagefilledrectangle($im, $x1 + $b, $y1 + $b, $x2 - $b, $y2 - $b, 0x2A0C0F);
    $cell = ($y2 - $y1 - 2 * $b - 20) / 6; $cx = ($x1 + $x2) / 2;
    foreach (str_split('CINEMA') as $i => $ch) {
        $bb = imagettfbbox(78, 0, IG_FONT_MARQUEE_TITLE, $ch);
        $lx = (int) round($cx - ($bb[2] + $bb[0]) / 2); $ly = (int) round($y1 + $b + 10 + ($i + 0.5) * $cell - ($bb[5] + $bb[1]) / 2);
        foreach ([[4, 116], [2, 104]] as [$r, $a])                                      // a glow round each letter
            for ($k = 0; $k < 8; $k++) imagettftext($im, 78, 0, $lx + (int) round($r * cos($k * M_PI / 4)), $ly + (int) round($r * sin($k * M_PI / 4)), $a << 24 | 0xF7CF6A, IG_FONT_MARQUEE_TITLE, $ch);
        imagettftext($im, 78, 0, $lx, $ly, 0xFBEBC4, IG_FONT_MARQUEE_TITLE, $ch);
    }
}

// The posters in the two cases by the doors: today's first two films on the list, or the spotlit film
// in both.
function ig_mqd_cases($im, array $posters) {
    $st = IG_MQD_STREET; $sf = IG_MQD_BOTTOM + 43;
    foreach (IG_MQD_CASES as $i => [$x1, $x2]) {
        $url = $posters[$i] ?? $posters[0] ?? null;
        if (!$url) continue;
        $ph = $st - 17 - ($sf + 17) - 12; $pw = min($x2 - $x1 - 22, (int) round($ph * 2 / 3));
        $t = ig_fetch_thumb($url, $pw, $ph);
        if ($t) { imagecopy($im, $t, (int) (($x1 + $x2 - $pw) / 2), $sf + 23, 0, 0, $pw, $ph); imagedestroy($t); }
    }
}

// The clouds: long, low cartoon clouds on a flat base, a few broad, shallow humps along the top rather
// than a heap of round lumps, in two flat tones, a pale body and a grey band of shade along the bottom.
// The far ones smaller and greyer. They drift slowly on the wind, each once across the card in the
// loop, wrapping round the sides (the strip they ride in is the card's width), so the loop closes.
// [base y, width, height, x of its middle at the start, seed, far], back to front
const IG_MQD_CLOUDS = [
    [104, 210, 46, 300, 5, true], [160, 250, 52, 760, 6, true], [196, 190, 42, 40, 7, true],
    [80, 400, 96, 120, 1, false], [142, 460, 108, 640, 2, false], [214, 340, 84, 980, 3, false],
];

// One cloud, $cw by $ch: humps along a flat base, drawn in the shade, then again in the body a little
// higher, and everything below the base cut away, so the shade shows as a band along the bottom and
// up the lower ends. Drawn at three times the size and brought down; cached.
function ig_mqd_cloud($cw, $ch, $seed, $far, $pal = null) {
    static $cache = [];
    $key = "$cw:$ch:$seed" . ($pal ? ':' . implode(',', $pal) : '');
    if (isset($cache[$key])) return $cache[$key];
    $k = 3; $W = $cw * $k; $H = $ch * $k;
    $big = imagecreatetruecolor($W, $H); imagesavealpha($big, true); imagealphablending($big, false);
    $clear = imagecolorallocatealpha($big, 0, 0, 0, 127);
    imagefill($big, 0, 0, $clear); imagealphablending($big, true);
    [$body, $shade] = $pal ?? ($far ? [0xC8CDD1, 0xA9B1B8] : [0xE0E3E3, 0xA4ACB4]);
    $hash = fn($n) => ig_rain_hash($seed * 37 + $n, 433);
    $base = 0.86 * $H;
    // the humps: wide and low, the tallest a little off the middle, the ends tapering down
    $n = 3 + ($seed % 2); $humps = [];
    $peak = 0.35 + 0.3 * $hash(1);
    for ($i = 0; $i < $n; $i++) {
        $x = 0.16 + 0.68 * $i / ($n - 1) + 0.06 * ($hash(10 + $i) - 0.5);
        $tall = max(0.25, 1 - 1.6 * abs($x - $peak)) * (0.8 + 0.3 * $hash(20 + $i));
        $rx = min(0.17 + 0.07 * $hash(30 + $i), $x - 0.02, 0.98 - $x) * $W;             // kept inside, so the ends come round rather than cut off
        $ry = $tall * 0.62 * $H;
        $humps[] = [$x * $W, $base - 0.30 * $ry, $rx, $ry];
    }
    $humps[] = [0.5 * $W, $base - 0.11 * $H, 0.47 * $W, 0.13 * $H];                  // the long base that ties them together, rounding off at the ends
    foreach ($humps as [$x, $y, $rx, $ry]) imagefilledellipse($big, (int) $x, (int) $y, (int) (2 * $rx), (int) (2 * $ry), $body);
    imagealphablending($big, false);
    imagefilledrectangle($big, 0, (int) $base, $W, $H, $clear);                       // the flat base
    // the shade, a band along the bottom of whatever's there
    for ($y = (int) ($base - 0.13 * $H); $y < (int) $base; $y++) for ($x = 0; $x < $W; $x++)
        if ((imagecolorat($big, $x, $y) >> 24) < 64) imagesetpixel($big, $x, $y, $shade);
    $s = imagecreatetruecolor($cw, $ch); imagesavealpha($s, true); imagealphablending($s, false);
    imagefill($s, 0, 0, imagecolorallocatealpha($s, 0, 0, 0, 127));
    imagecopyresampled($s, $big, 0, 0, 0, 0, $cw, $ch, $W, $H);
    imagedestroy($big);
    return $cache[$key] = $s;
}

// The clouds at $u (0..1 through the loop), in the sky above the cornice; $night for Christmas night's.
function ig_mqd_clouds($im, $u, $top, $night = false) {
    if ($night) $u += 0.22;                                                           // so the moon is clear when Santa gets to it
    $hz = $top - 24;
    $S = imagecreatetruecolor(1080, $hz); imagealphablending($S, true);
    imagecopy($S, $im, 0, 0, 0, 0, 1080, $hz);
    foreach (IG_MQD_CLOUDS as [$y, $cw, $ch, $x0, $seed, $far]) {
        $x = fmod($x0 + $u * 1080, 1080.0);
        $spr = ig_mqd_cloud($cw, $ch, $seed, $far, $night ? ($far ? [0x27335A, 0x1E2849] : [0x3A4771, 0x28335A]) : null);
        // around the frame: on its way out at the right as its other self comes in at the left
        foreach ([$x - 1080, $x, $x + 1080] as $cx) imagecopy($S, $spr, (int) round($cx - $cw / 2), $y - (int) round(0.86 * $ch), 0, 0, $cw, $ch);
    }
    imagecopy($im, $S, 0, 0, 0, 0, 1080, $hz);
    imagedestroy($S);
}

// The branch reaching in at the top right from the tree next door: a limb, its boughs and twigs, and
// the last dozen or so dry leaves hanging on. $gust leans it downwind and makes the leaves shiver; $f
// is the frame, for the shiver. Drawn at three times the size and brought down. $snowy is Christmas
// night's: bare, with snow lying along it, and without the twigs that hang down.
function ig_mqd_branch($im, $gust, $f, $u, $shift = [0, 0], $snowy = false) {
    $k = 3; $ox = 700; $oy = 0; $W = 380; $H = 250;
    $L = imagecreatetruecolor($W * $k, $H * $k); imagesavealpha($L, true); imagealphablending($L, false);
    imagefill($L, 0, 0, imagecolorallocatealpha($L, 0, 0, 0, 127)); imagealphablending($L, true);
    $bark = imagecolorallocate($L, 0x2E, 0x26, 0x22);
    $sway = 2.0 * sin(2 * M_PI * 6 * $u) + (12 + 3 * sin(1.3 * $f)) * $gust;      // a little always, a lot in a gust
    $at = function ($x, $y) use ($sway, $ox, $oy, $k) {                               // a point on the branch, bent by the wind
        $d = min(1.0, max(0.0, (1100 - $x) / 320));
        $dx = $sway * pow($d, 1.6);
        return [($x + $dx - $ox) * $k, ($y + 0.35 * abs($dx) - $oy) * $k];
    };
    $limbs = [   // [points, thickness at the start, at the end]
        [[[1100, 18], [1040, 46], [985, 66], [930, 92], [868, 108], [808, 104], [760, 112]], 13, 3],
        [[[1012, 56], [996, 100], [978, 140], [950, 176]], 6, 2],
        [[[930, 92], [912, 60], [890, 34], [872, 14]], 5, 2],
        [[[868, 108], [846, 140], [832, 176], [824, 204]], 4, 1.5],
        [[[985, 66], [960, 34], [948, 8]], 4, 1.5],
        [[[808, 104], [784, 84], [770, 70]], 3, 1.2],
        [[[978, 140], [998, 168], [1006, 196]], 3, 1.2],
        [[[1040, 46], [1052, 92], [1048, 128]], 4, 1.5],
    ];
    if ($snowy) {
        foreach ([1, 3, 6] as $i) unset($limbs[$i]);
        $bark = imagecolorallocate($L, 0x1C, 0x19, 0x22);
    }
    $tips = [];
    foreach ($limbs as [$pts, $t0, $t1]) {
        $n = count($pts) - 1;
        if ($snowy) for ($i = 0; $i < $n; $i++) {                                     // the snow first, showing along the top of the limb
            [$x1, $y1] = $at(...$pts[$i]); [$x2, $y2] = $at(...$pts[$i + 1]);
            if (abs($y2 - $y1) > 1.6 * abs($x2 - $x1)) continue;
            $th = $k * ($t0 + ($t1 - $t0) * $i / $n); $sn = max(5, (int) round(0.75 * $th + 4)); $up = 0.45 * $th + 1.5;
            imagesetthickness($L, $sn); imageline($L, (int) $x1, (int) ($y1 - $up), (int) $x2, (int) ($y2 - $up), 0xDDE6F8); imagesetthickness($L, 1);
            foreach ([[$x1, $y1], [$x2, $y2]] as [$ex, $ey]) imagefilledellipse($L, (int) $ex, (int) ($ey - $up), $sn, $sn, 0xDDE6F8);
        }
        for ($i = 0; $i < $n; $i++) {
            [$x1, $y1] = $at(...$pts[$i]); [$x2, $y2] = $at(...$pts[$i + 1]);
            $th = (int) round($k * ($t0 + ($t1 - $t0) * $i / $n));
            imagesetthickness($L, max(1, $th));
            imageline($L, (int) $x1, (int) $y1, (int) $x2, (int) $y2, $bark);
            imagefilledellipse($L, (int) $x2, (int) $y2, $th, $th, $bark);
        }
        $tips[] = $pts[$n]; $tips[] = $pts[(int) floor($n / 2)];
    }
    imagesetthickness($L, 1);
    $vein = imagecolorallocate($L, 0x2E, 0x1C, 0x0E);
    $cols = array_merge(IG_MARQUEE_DRY, [[0xB8, 0x92, 0x3E]]);
    foreach ($snowy ? [] : $tips as $i => [$x, $y]) {
        if ($i % 3 === 2) continue;
        [$px, $py] = $at($x, $y);
        $shiver = $gust * 0.6 * sin(1.7 * $f + 2.3 * $i) + 0.08 * sin(2 * M_PI * 6 * $u + $i);
        [$cr, $cg, $cb] = $cols[$i % 5];
        ig_autumn_leaf($L, $px, $py + 9 * $k, (18 + 4 * ($i % 3)) * $k, M_PI / 2 + 0.3 * (($i % 4) - 1.5) + $shiver, 0.6 + 0.4 * abs(cos(1.2 * $f * $gust + $i)), imagecolorallocate($L, $cr, $cg, $cb), $vein);
    }
    $S = imagecreatetruecolor($W, $H); imagesavealpha($S, true); imagealphablending($S, false);
    imagefill($S, 0, 0, imagecolorallocatealpha($S, 0, 0, 0, 127));
    imagecopyresampled($S, $L, 0, 0, 0, 0, $W, $H, $W * $k, $H * $k);
    imagedestroy($L);
    imagecopy($im, $S, $ox + $shift[0], $oy + $shift[1], 0, 0, $W, $H);
    imagedestroy($S);
}

// Dry leaves in the gutter, frame $f of $T: still between gusts, skittering along the sidewalk and
// tumbling while one blows. Each makes a whole trip along the street over the loop, so it closes.
function ig_mqd_gutter($im, $f, $T, $car = false) {
    static $cum = [];
    if (!isset($cum[$T])) {
        $c = [0.0];
        for ($i = 0; $i < $T; $i++) $c[] = $c[$i] + pow(ig_marquee_gust($i, $T), 1.5);
        $cum[$T] = $c;
    }
    $c = $cum[$T]; $s = $c[$f % $T] / $c[$T];                                         // how far along the wind has pushed them, 0..1
    $g = ig_marquee_gust($f, $T);
    $vein = imagecolorallocate($im, 0x2E, 0x1C, 0x0E);
    $hash = fn($n) => ig_rain_hash($n, 421);
    $sec = $f / IG_ANIM_FPS; $kick = 90;                                              // how far a car's wake carries a leaf
    $ease = fn($v) => ($v = max(0.0, min(1.0, $v))) * $v * (3 - 2 * $v);
    for ($i = 0; $i < 9; $i++) {
        $span = 1080 + 160;
        $base = fmod($hash(4 * $i) * $span + $s * ($span - $kick * count(IG_MQD_CARS)), $span) - 80;
        // the cars' wake: once a car's tail has gone by, the leaf is tossed up and carried on a way. The
        // wind carries it that much less over the loop, so it still ends where it began.
        $w = 0; $toss = 0;
        foreach (IG_MQD_CARS as [$start, $len]) {
            $past = $sec - ($start + ($base + 40 + $len) / IG_MQD_CAR_SPEED);
            $w += $car ? $ease($past / 0.9) : ($sec > $start + 1 ? 1 : 0);
            if ($car && $past > 0 && $past < 0.8) $toss += 22 * sin(M_PI * $past / 0.8) * (0.6 + 0.4 * $hash(4 * $i + 2));
        }
        $x = fmod($base + 80 + $kick * $w, $span) - 80;
        $hop = 6 * $g * abs(sin(0.9 * $f + 1.7 * $i)) * ($hash(4 * $i + 1) > 0.4 ? 1 : 0.3) + $toss;
        $y = 1335 + 4 * $hash(4 * $i + 2) - $hop;
        [$cr, $cg, $cb] = IG_MARQUEE_DRY[$i % 4];
        ig_autumn_leaf($im, $x, $y, 22 + 6 * $hash(4 * $i + 3), 2 * M_PI * ($hash(4 * $i + 1) + 2 * $s + $w), 0.3 + 0.3 * $g * abs(sin(1.1 * $f + $i)) + ($toss ? 0.4 : 0), imagecolorallocate($im, $cr, $cg, $cb), $vein);
    }
}

// The heading in the sky: the chip, "Today in Austin", the date. On a spotlight ($kickerDate) the date
// rides on the kicker's line, to leave room for the title under it.
function ig_mqd_heading($im, $date, $kickerDate = false) {
    [$kc, $dc, $hc] = ig_christmas($date) ? ['#C9D4EE', '#AEBBDA', '#F6F1E6'] : ['#26323F', '#3E4A57', '#15181D'];   // the kicker, the date beside it, the headline
    $chipBox = imagettfbbox(20, 0, IG_FONT_BODY, 'CINEMA TEXAS'); $chipW = $chipBox[2] - $chipBox[0];
    ig_pill($im, 80, 62, 80 + $chipW + 48, 102, ig_hex($im, '#922E32'));
    imagettftext($im, 20, 0, 104, 89, ig_hex($im, '#F5EFE3'), IG_FONT_BODY, 'CINEMA TEXAS');
    if ($kickerDate) {
        $tx = 80 + $chipW + 72;
        imagettftext($im, 21, 0, $tx, 90, ig_hex($im, $kc), IG_FONT_BODY, 'TODAY IN AUSTIN');
        $b = imagettfbbox(21, 0, IG_FONT_BODY, 'TODAY IN AUSTIN');
        imagettftext($im, 21, 0, $tx + ($b[2] - $b[0]) + 18, 90, ig_hex($im, $dc), IG_FONT_BODY, '·  ' . date('l, F j', $date));
    } else {
        imagettftext($im, 22, 0, 80, 144, ig_hex($im, $kc), IG_FONT_BODY, 'TODAY IN AUSTIN');
        imagettftext($im, 46, 0, 80, 196, ig_hex($im, $hc), IG_FONT_HEADLINE, date('l, F j', $date));
    }
}

// One of the lobby doors at $dx1 (the left edge of its opening), swung $theta out towards us on the
// hinge at its left ($hingeLeft) or right: the lit lobby through the opening, whoever's inside it
// ($inside: [sprite, left, top], clipped to the opening), then the door itself, glass over a bronze
// frame, brass pull and kick plate, narrowing as it swings. The glass is tinted, not opaque, so
// someone behind it shows through faintly.
function ig_mqd_door($im, $dx1, $hingeLeft, $theta = 0.0, $inside = null) {
    $st = IG_MQD_STREET; $dy1 = IG_MQD_BOTTOM + 65; $dw = 96; $dx2 = $dx1 + $dw;
    $mix = fn($a, $b, $t) => (int) round($a + ($b - $a) * $t);
    for ($y = $dy1; $y <= $st; $y++) {                                                // the lobby: warm light, a red carpet
        $t = ($y - $dy1) / ($st - $dy1);
        imageline($im, $dx1, $y, $dx2, $y, $mix(0xFB, 0xD8, $t) << 16 | $mix(0xDC, 0x9A, $t) << 8 | $mix(0xA0, 0x58, $t));
    }
    imagefilledrectangle($im, $dx1, $st - 14, $dx2, $st, 0x6E2226);
    if ($inside) {
        [$spr, $sx, $sy] = $inside;
        $C = imagecreatetruecolor($dw + 1, $st - $dy1 + 1); imagealphablending($C, true);
        imagecopy($C, $im, 0, 0, $dx1, $dy1, $dw + 1, $st - $dy1 + 1);
        imagecopy($C, $spr, $sx - $dx1, $sy - $dy1, 0, 0, imagesx($spr), imagesy($spr));
        imagecopy($im, $C, $dx1, $dy1, 0, 0, $dw + 1, $st - $dy1 + 1);
        imagedestroy($C);
    }
    $c = cos($theta); $pw = (int) round($dw * $c);
    if ($pw < 3) return;
    $px1 = $hingeLeft ? $dx1 : $dx2 - $pw; $px2 = $px1 + $pw;
    $at = fn($x) => (int) round($hingeLeft ? $dx1 + ($x - $dx1) * $c : $dx2 - ($dx2 - $x) * $c);   // a point on the closed door, swung
    imagefilledrectangle($im, $px1, $dy1 - 3, $px2, $dy1 - 1, 0x1E150E);              // the frame: top and sides (the kick plate is the bottom)
    imagefilledrectangle($im, $px1, $dy1, $px1 + 2, $st, 0x1E150E);
    imagefilledrectangle($im, $px2 - 2, $dy1, $px2, $st, 0x1E150E);
    $tint = (int) round(84 - 34 * sin($theta));                                       // the glass, seen more edge-on as it opens
    for ($y = $dy1; $y < $st - 22; $y++) {
        $t = ($y - $dy1) / ($st - $dy1);
        imageline($im, $px1 + 3, $y, $px2 - 3, $y, $tint << 24 | $mix(0xB8, 0x98, $t) << 16 | $mix(0x80, 0x62, $t) << 8 | $mix(0x40, 0x2C, $t));
    }
    if ($pw > 30) imagefilledpolygon($im, [$at($dx1 + 26), $dy1, $at($dx1 + 54), $dy1, $at($dx1 + 18), $st - 22, $at($dx1 + 3), $st - 22, $at($dx1 + 3), $st - 40], 104 << 24 | 0xFFF6E0);   // a sheen
    $hx = $at($hingeLeft ? $dx2 - 14 : $dx1 + 10);                                    // the pull, in brass
    imagefilledrectangle($im, $hx, $dy1 + 30, $hx + max(1, (int) round(4 * $c)), $dy1 + 72, 0xD0A862);
    imagefilledrectangle($im, $px1 + 3, $st - 22, $px2 - 3, $st - 18, 0x1E150E);      // the kick plate
    imagefilledrectangle($im, $px1 + 3, $st - 18, $px2 - 3, $st, 0x9C7A42);
}

// Someone in a camel coat, a red scarf and a knit cap, $h px tall, feet at the bottom middle of the
// sprite returned. $pose 'side' walks to the left, $phase through the stride (a step every pi);
// 'back' faces the building, stepping in place with $phase, the right hand reaching ($reach 0..1)
// towards $hand, a point given relative to the feet. Drawn at three times the size with a dark edge.
function ig_mqd_person($face, $phase, $h, $stride = 1.0, $reach = 0.0, $hand = [0, 0], $look = 0, $lean = 0.0) {
    // $face: 0 side-on, walking left; 1 the back, facing into the building; between, part way round.
    // $stride scales the gait (0 standing); $reach the right arm out to $hand (from the feet, in output
    // px); $lean the shoulders over to the side, as into a pull.
    $k = 3; $U = $h * $k / 100;
    $W = (int) ceil(0.9 * $h) * $k; $H = (int) ceil(1.08 * $h) * $k;
    $L = imagecreatetruecolor($W, $H); imagesavealpha($L, true); imagealphablending($L, false);
    imagefill($L, 0, 0, imagecolorallocatealpha($L, 0, 0, 0, 127)); imagealphablending($L, true);
    $ox = $W / 2; $oy = $H - 2 * $k;
    [$coat, $coatD, $pants, $shoe, $skin, $hair, $cap, $scarf] = [                 // a camel coat, a red scarf and a knit cap; or a navy peacoat, a mustard scarf and her hair up
        [0xA06E3C, 0x80572F, 0x2C2A30, 0x1A1614, 0xC9997A, 0x2E211A, 0x34505E, 0xA12E30],
        [0x2E3B55, 0x222C42, 0x3A3A40, 0x1A1614, 0x8D5A3C, 0x1E1612, 0x1E1612, 0xC8962E],
        [0x3A5A44, 0x2B4433, 0x2C2A30, 0x1A1614, 0xB98563, 0x2A1E18, 0x5A5550, 0xD8CDB4],   // Christmas night's family: a green overcoat and a grey cap,
        [0x3F6FB0, 0x2F5588, 0x3A3A40, 0x5A3A28, 0xB98563, 0x2A1E18, 0xC8262C, 0xF0E9DA],   // a boy in blue with a Santa hat,
        [0x7E2438, 0x611A2A, 0x2A2630, 0x1A1614, 0x9C6B4A, 0x24180F, 0x24180F, 0xE2D6BC],   // a burgundy coat with her hair up,
        [0xE0A52E, 0xB98420, 0x46406A, 0x7A2E3A, 0x9C6B4A, 0x24180F, 0xB23A5C, 0x37805A],   // and a little one in yellow, a bobble on her hat;
        [0xC0242A, 0x93181E, 0xA31D23, 0x16110F, 0xE0A184, 0xF4F0E6, 0xC8262C, 0xF7F3EA],   // Santa,
        [0xA8202C, 0x801620, 0x3A2A2C, 0x1A1614, 0xE3AC8E, 0xECE8E0, 0xECE8E0, 0xF7F3EA],   // Mrs. Claus,
        [0x2F8A4A, 0x216636, 0xB9262C, 0x6A4A26, 0xE3AC8E, 0x7A4A24, 0x2F8A4A, 0xC8262C],   // and an elf
    ][$look];
    $limb = function ($x1, $y1, $x2, $y2, $th, $col) use ($L) {
        imagesetthickness($L, (int) round($th)); imageline($L, (int) $x1, (int) $y1, (int) $x2, (int) $y2, $col); imagesetthickness($L, 1);
        imagefilledellipse($L, (int) $x1, (int) $y1, (int) $th, (int) $th, $col); imagefilledellipse($L, (int) $x2, (int) $y2, (int) $th, (int) $th, $col);
    };
    $poly = fn($pts, $col) => imagefilledpolygon($L, array_map(fn($v) => (int) round($v), $pts), $col);
    $y = max(0.0, min(1.0, $face)); $c = 1 - $y;                                      // how far round, how side-on
    $sw = sin($phase) * $stride;
    $hipY = $oy - 47 * $U + 1.4 * $U * abs($sw); $hipX = $ox + 1.5 * $U * $y * $sw;    // seen from behind, the weight going side to side
    // the legs: swinging forward and back side-on, which seen from behind is a foot lifting
    foreach ([[1, [6 => 0x7C151A, 8 => 0x8E1C22][$look] ?? 0x1E1C22], [-1, $pants]] as [$s, $col]) {                          // the far leg (her right), then the near
        $a = $s * 0.42 * $sw;
        $fx = $ox - $s * 4.5 * $U * $y - 46 * $U * sin($a) * $c; $fy = $hipY + 46 * $U * cos($a) - 5 * $U * $y * max(0.0, $s * $sw);
        $limb($hipX - $s * 4.5 * $U * $y, $hipY, $fx, $fy, 7 * $U, $col);
        imagefilledellipse($L, (int) ($fx - 3 * $U * $c), (int) ($fy + 0.5 * $U), (int) ((12 - 4 * $y) * $U), (int) (5 * $U), $shoe);
    }
    $shY = $hipY - 37 * $U; $sx = $ox + $lean * $U;                                    // the shoulders
    $b = -0.36 * $sw;
    $sh = 1 + 9 * $y;                                                                 // how far apart the shoulders look
    // the right arm: behind the coat side-on, out at her right seen from behind, reaching for the door
    $rs = [$sx + $sh * $U, $shY + 3 * $U];
    $rest = [$rs[0] - 30 * $U * sin($b) * $c + 2 * $U * $y, $rs[1] + 30 * $U * cos($b)];
    $to = [$ox + $hand[0] * $k, $oy + $hand[1] * $k];
    $r = $reach * $reach * (3 - 2 * $reach);
    $right = fn() => $limb($rs[0], $rs[1], $rest[0] + ($to[0] - $rest[0]) * $r, $rest[1] + ($to[1] - $rest[1]) * $r, 6.5 * $U, $y > 0.4 ? $coat : $coatD);
    if ($y <= 0.4) $right();
    $tw = 8 + 2 * $y;
    $poly([$sx - $tw * $U, $shY, $sx + $tw * $U, $shY, $ox + (10 + 2.5 * $y) * $U, $hipY + 12 * $U, $ox - (12 + 0.5 * $y) * $U, $hipY + 12 * $U], $coat);
    if ($look === 6) {                                                                // Santa's round, belted, and trimmed with white
        imagefilledellipse($L, (int) ($ox - 3 * $U * $c), (int) ($hipY - 11 * $U), (int) ((31 + 2 * $y) * $U), (int) (38 * $U), $coat);
        imagefilledrectangle($L, (int) ($ox - (18 - 1.5 * $y) * $U), (int) ($hipY - 10 * $U), (int) ($ox + (12 + 4.5 * $y) * $U), (int) ($hipY - 6 * $U), 0x1A1412);
        if ($c > 0.4) imagefilledrectangle($L, (int) ($ox - 17 * $U), (int) ($hipY - 11 * $U), (int) ($ox - 12 * $U), (int) ($hipY - 5 * $U), 0xF2C84B);
    }
    if ($look === 6 || $look === 7) imagefilledrectangle($L, (int) ($ox - (13 + 0.5 * $y) * $U), (int) ($hipY + 8.5 * $U), (int) ($ox + (11 + 2.5 * $y) * $U), (int) ($hipY + 13 * $U), 0xF7F3EA);
    if ($y > 0.5 && $look < 6) $poly([$ox - 0.6 * $U, $hipY - 4 * $U, $ox + 0.6 * $U, $hipY - 4 * $U, $ox + 0.6 * $U, $hipY + 12 * $U, $ox - 0.6 * $U, $hipY + 12 * $U], $coatD);   // the vent
    $ls = [$sx - $sh * $U, $shY + 3 * $U];                                            // the left arm, the near one side-on
    $limb($ls[0], $ls[1], $ls[0] + 30 * $U * sin($b) * $c - 2 * $U * $y, $ls[1] + 30 * $U * cos($b), 6.5 * $U, $coat);
    if ($y > 0.4) $right();
    imagefilledellipse($L, (int) ($sx - 1 * $U * $c), (int) ($shY - 1 * $U), (int) ((15 + 2 * $y) * $U), (int) (7 * $U), $scarf);
    if ($c > 0.15 && $look !== 6 && $look !== 7) {                                    // its tail, flying back, gone round behind as she turns
        $fl = 2 * sin(2 * $phase) * $stride;
        $poly([$sx + 4 * $U * $c, $shY - 2 * $U, $sx + 15 * $U * $c, $shY + (4 + $fl) * $U, $sx + 13 * $U * $c, $shY + 8 * $U, $sx + 3 * $U * $c, $shY + 3 * $U], $scarf);
    }
    $hx = $sx - 2 * $U * $c; $hy = $shY - 9 * $U;                                     // the head: the face turning away, the back of the head coming round
    imagefilledellipse($L, (int) $hx, (int) $hy, (int) (14 * $U), (int) (15 * $U), $hair);
    if ($c > 0.02) imagefilledarc($L, (int) ($hx - 7 * $U * $y), (int) $hy, (int) (14 * $U * $c), (int) (15 * $U), 90, 270, $skin, IMG_ARC_PIE);
    if ($c > 0.02) imagefilledarc($L, (int) ($hx - 7 * $U * $y), (int) ($hy + 3 * $U), (int) (13 * $U * $c), (int) (10 * $U), 90, 270, $skin, IMG_ARC_PIE);
    if ($c > 0.5) imagefilledellipse($L, (int) ($hx - 7 * $U), (int) ($hy + 1 * $U), (int) (3 * $U), (int) (3 * $U), $skin);   // the nose
    if ($y > 0.55) foreach ([-1, 1] as $s) imagefilledellipse($L, (int) ($hx + $s * 7 * $U), (int) ($hy + 1 * $U), (int) (2.5 * $U), (int) (4 * $U), $skin);   // ears
    imagefilledarc($L, (int) $hx, (int) ($hy - 1 * $U), (int) (15.5 * $U), (int) (16 * $U), 180, 360, $cap, IMG_ARC_PIE);
    if ($look === 0 || $look === 2) imagefilledrectangle($L, (int) ($hx - 7.8 * $U), (int) ($hy - 2 * $U), (int) ($hx + 7.8 * $U), (int) ($hy + 0.5 * $U), $cap);
    elseif (in_array($look, [3, 5, 6, 8], true)) {                                             // a Santa hat, its tip flopping back; or a bobble
        [$bx, $by] = $look !== 5 ? [$hx + (11 * $c + 3 * $y) * $U, $hy - (6 - 1.5 * sin(2 * $phase) * $stride) * $U] : [$hx + $U * $c, $hy - 10.5 * $U];
        if ($look !== 5) $poly([$hx - 6 * $U, $hy - 6 * $U, $hx, $hy - 11 * $U, $hx + 6 * $U, $hy - 10 * $U, $bx + 1.5 * $U, $by - 1 * $U, $bx - 2 * $U, $by + 1 * $U, $hx + 5 * $U, $hy - 3 * $U], $cap);
        imagefilledellipse($L, (int) $bx, (int) $by, (int) (5.5 * $U), (int) (5.5 * $U), $look === 8 ? 0xF2C84B : 0xF7F3EA);
        imagefilledrectangle($L, (int) ($hx - 8 * $U), (int) ($hy - 3 * $U), (int) ($hx + 8 * $U), (int) ($hy + 0.5 * $U), [3 => 0xF7F3EA, 5 => 0x8E2B48, 6 => 0xF7F3EA, 8 => 0xC8262C][$look]);
        if ($look === 6 && $c > 0.05) imagefilledellipse($L, (int) ($hx - 4.5 * $U * $c), (int) ($hy + 7.5 * $U), (int) (13 * $U * $c), (int) (15 * $U), 0xF7F3EA);   // the beard
        if ($look === 8 && $c > 0.3) $poly([$hx + 1 * $U, $hy + 1 * $U, $hx + 9 * $U, $hy - 3 * $U, $hx + 3 * $U, $hy + 5 * $U], $skin);   // an ear
    }
    else imagefilledellipse($L, (int) ($hx + 5 * $U * $c), (int) ($hy - (7 + 1.5 * $y) * $U), (int) ((8 + $y) * $U), (int) (8 * $U), $hair);   // the bun
    $w = intdiv($W, $k); $hh = intdiv($H, $k);
    $S = imagecreatetruecolor($w, $hh); imagesavealpha($S, true); imagealphablending($S, false);
    imagefill($S, 0, 0, imagecolorallocatealpha($S, 0, 0, 0, 127));
    imagecopyresampled($S, $L, 0, 0, 0, 0, $w, $hh, $W, $H);
    imagedestroy($L);
    $E = imagecreatetruecolor($w, $hh); imagesavealpha($E, true); imagealphablending($E, false);   // the dark edge: the shape, darkened, a pixel out all round
    imagefill($E, 0, 0, imagecolorallocatealpha($E, 0, 0, 0, 127));
    $D = imagecreatetruecolor($w, $hh); imagesavealpha($D, true); imagealphablending($D, false);
    imagecopy($D, $S, 0, 0, 0, 0, $w, $hh);
    imagefilter($D, IMG_FILTER_BRIGHTNESS, -255); imagefilter($D, IMG_FILTER_COLORIZE, 0x1A, 0x12, 0x0E);
    imagealphablending($E, true);
    foreach ([[-1, 0], [1, 0], [0, -1], [0, 1]] as [$dx, $dy]) imagecopy($E, $D, $dx, $dy, 0, 0, $w, $hh);
    imagecopy($E, $S, 0, 0, 0, 0, $w, $hh);
    imagedestroy($D); imagedestroy($S);
    return $E;
}

// Someone going to the pictures, at $sec into the loop, all in one unbroken movement: in from the right
// along the sidewalk, slowing over the last steps to the right-hand pair of doors and turning to them
// as they come, a hand out for the pull before they've quite stopped, the door drawn open in one long
// pull and let swing on, a step through it while it's still swinging, and on across the lobby, turning
// as they go, seen through the glass as the door eases shut behind them. Timed in seconds from $start.
// $mirror plays it the other way round, in from the left to the left-hand pair (the card's doors
// mirror about x = 537); $look is who it is (see ig_mqd_person()).
// [start (s), mirrored, look]
const IG_MQD_WALKERS = [[4.0, false, 0], [24.0, true, 1]];
function ig_mqd_walker($im, $sec, $start = 4.0, $mirror = false, $look = 0) {
    $t = $sec - $start;
    if ($t < 0 || $t > 13) return;
    $door = 662; $hy = IG_MQD_BOTTOM + 65 + 67;                                       // the pull, low on its bar
    $stand = 712; $from = 1130; $v = 72; $feet = 1303; $h = 112;                      // keeping to the inside of the sidewalk, clear of the footer;
                                                                                      // stopping a step short of the pull, to reach out for it
    $slow = 60; $Tb = 2 * $slow / $v;                                                 // slowing evenly over the last 60px
    $tA = ($from - $stand - $slow) / $v; $tS = $tA + $Tb;                             // when they start slowing; when they stop
    $ts = $tS + 0.95;                                                                 // when they step off again, through the door
    $ease = fn($q) => ($q = max(0.0, min(1.0, $q))) * $q * (3 - 2 * $q);
    $omega = $v / 40 * M_PI;                                                          // the gait's pace, walking
    // one long pull, the door let go of and swinging on wide; then easing shut behind them
    $open = deg2rad(74) * $ease(($t - $tS - 0.3) / 1.3) * (1 - $ease(($t - $tS - 2.3) / 1.5));
    $mx = fn($x) => $mirror ? 1074 - $x : $x;
    $shadow = function ($x, $y, $sc) use ($im, $mx) { imagefilledellipse($im, (int) $mx($x), (int) $y + 1, (int) (36 * $sc), 7, 92 << 24); };
    $put = function ($spr, $x, $y) use ($mirror, $mx) {
        if ($mirror) imageflip($spr, IMG_FLIP_HORIZONTAL);
        return [$spr, (int) round($mx($x) - imagesx($spr) / 2), (int) round($y - imagesy($spr) + 2)];
    };
    $door_ = fn($dx1, $hingeLeft, $theta, $inside = null) => ig_mqd_door($im, $mirror ? 1074 - ($dx1 + 96) : $dx1, $mirror ? !$hingeLeft : $hingeLeft, $theta, $inside);
    // facing: 0 side-on to the left, 0.5 their back to us, 1 side-on to the right
    $facing = 0.5 * $ease(($t - $tS + 0.55) / 0.8) + 0.5 * $ease(($t - $ts - 0.75) / 0.8);
    if ($t < $ts) {                                                                   // up the sidewalk, slowing, turning, reaching, pulling
        if ($t < $tA) { $x = $from - $v * $t; $speed = $v; }
        else { $u = min($t - $tA, $Tb); $x = $stand + $slow - ($v * $u - $v * $u * $u / (2 * $Tb)); $speed = $v * (1 - $u / $Tb); }
        $phase = ($from - $x) / 40 * M_PI;
        $stride = $t < $tS ? 0.2 + 0.8 * $speed / $v : 0.2 * (1 - $ease(($t - $tS) / 0.3));
        $y = $feet; $sc = 1;
        $reach = $ease(($t - $tS + 0.3) / 0.6);
        $lean = -2.5 * $ease(($t - $tS - 0.3) / 0.5);                                 // into the pull
    } else {                                                                          // through the door and away across the lobby
        $tau = $t - $ts;
        // where they are: through the doorway, a little way in, turning, and off to the right
        $K = [[0.0, $stand, $feet, 1.0], [0.9, $stand - 4, $feet - 11, 0.9], [1.6, $stand + 12, $feet - 15, 0.85], [4.9, 905, $feet - 15, 0.84]];
        $n = count($K) - 1; $i = 0;
        while ($i < $n - 1 && $tau > $K[$i + 1][0]) $i++;
        $q = min(1.0, ($tau - $K[$i][0]) / ($K[$i + 1][0] - $K[$i][0]));
        $tan = function ($j, $d) use ($K, $n) {                                       // Catmull–Rom slopes, starting from standing
            if ($j === 0) return 0.0;
            $a = $K[$j - 1]; $b = $K[min($n, $j + 1)];
            return ($b[$d] - $a[$d]) / ($b[0] - $a[0]);
        };
        $hd = $K[$i + 1][0] - $K[$i][0];
        $herm = fn($d) => (2 * $q ** 3 - 3 * $q ** 2 + 1) * $K[$i][$d] + ($q ** 3 - 2 * $q ** 2 + $q) * $hd * $tan($i, $d)
                        + (-2 * $q ** 3 + 3 * $q ** 2) * $K[$i + 1][$d] + ($q ** 3 - $q ** 2) * $hd * $tan($i + 1, $d);
        if ($tau > $K[$n][0]) return;
        [$x, $y, $sc] = [$herm(1), $herm(2), $herm(3)];
        $stride = 0.9 * $ease($tau / 0.4) * $sc;
        $phase = ($from - $stand) / 40 * M_PI + $omega * ($tau - 0.2 * (1 - $ease($tau / 0.4)));
        $reach = 1 - $ease(($tau + 0.7) / 0.5);                                       // let go as they step off
        $lean = -2.5 * (1 - $ease(($tau + 0.7) / 0.5));
    }
    // the hand stays on the pull while it's held; the door's let go before it's wide
    $handX = $door + (96 - 14 + 2) * cos($open);
    $reach = min($reach, 1 - $ease(($t - $tS - 1.05) / 0.45));
    $fc = $facing <= 0.5 ? 2 * $facing : 2 * (1 - $facing);
    $spr = ig_mqd_person($fc, $phase, $h * $sc, $stride, $reach, [$handX - $x, $hy - $y], $look, $lean);
    if ($facing > 0.5) imageflip($spr, IMG_FLIP_HORIZONTAL);                          // turned on round to the right
    if ($y > IG_MQD_STREET + 3) {                                                     // still outside, in front of the door
        $door_($door, true, $open);
        $shadow($x, $y, $sc);
        [, $px, $py] = $put($spr, $x, $y);
        imagecopy($im, $spr, $px, $py, 0, 0, imagesx($spr), imagesy($spr));
        return;
    }
    $at = $put($spr, $x, $y);                                                         // inside, seen through the glass of both doors
    $door_($door, true, $open, $at);
    $door_($door + 102, false, 0.0, $at);
}

// December's leaves in the wind, at no regular pace: stragglers dropping in from above at odd moments
// through the loop, a scatter carried in from the left by each gust (some ahead of it, some after),
// and a few torn off the branch when the gusts are at their height. Every leaf's flight is worked out
// from its own spawn (see ig_marquee_leaf_path()), so the loop closes.
function ig_mqd_leaves($im, $anim) {
    $T = $anim['frames']; $f = $anim['frame'] % $T;
    static $sets = [];
    if (!isset($sets[$T])) {
        $hh = fn($n) => ig_rain_hash($n, 439);
        $leaves = [];
        for ($i = 0; $i < 9; $i++) {                                                  // stragglers
            $leaves[] = ['s' => (int) floor($T * ($i + 0.05 + 0.9 * $hh($i)) / 9), 'x' => 60 + 880 * $hh(20 + $i), 'y' => -70,   // each somewhere in its own ninth, so no long lull
                'vx' => 0.3 + 0.9 * $hh(40 + $i), 'vy' => 1.8 + 1.6 * $hh(60 + $i), 'push' => 7 + 6 * $hh(80 + $i), 'lift' => 0,
                'size' => 24 + 12 * $hh(100 + $i), 'col' => $i % 4, 'seed' => 6.28 * $hh(120 + $i)];
        }
        foreach ([[0.333, 7], [0.743, 4]] as $g => [$c, $n]) {                         // carried in on a gust
            for ($i = 0; $i < $n; $i++) {
                $j = 200 + 20 * $g + $i;
                $leaves[] = ['s' => (int) round(($c - 0.09 + 0.13 * pow($hh($j), 1.4)) * $T), 'x' => -70, 'y' => 240 + 880 * $hh($j + 300),
                    'vx' => 0.9, 'vy' => 1.3 + 0.8 * $hh($j + 400), 'push' => 10 + 6 * $hh($j + 500), 'lift' => 0,
                    'size' => 26 + 10 * $hh($j + 600), 'col' => ($i + $g) % 4, 'seed' => 6.28 * $hh($j + 700)];
            }
        }
        foreach ([0.30, 0.345, 0.74] as $i => $c) {                                    // torn off the branch
            $leaves[] = ['s' => (int) round(($c + 0.02 * $hh(900 + $i)) * $T), 'x' => 820 + 160 * $hh(910 + $i), 'y' => 80 + 70 * $hh(920 + $i),
                'vx' => 0.5, 'vy' => 1.4, 'push' => 8, 'lift' => 0, 'size' => 22, 'col' => $i % 4, 'seed' => 6.28 * $hh(930 + $i)];
        }
        foreach ($leaves as $i => $L) { ig_marquee_leaf_path($L, $T, 1080); $leaves[$i] = $L; }
        $sets[$T] = $leaves;
    }
    $gust = ig_marquee_gust($f, $T);
    if ($gust > 0.06) {                                                               // a faint rush of wind lines while a gust blows
        for ($j = 0; $j < 12; $j++) {
            $x = fmod($f * 17 + $j * 211, 1080 + 420) - 210; $y = 150 + $j * 96 + (crc32("wl$j") % 40); $len = 80 + 170 * $gust;
            $c = imagecolorallocatealpha($im, 0xB5, 0xAF, 0xA0, (int) round(127 - 56 * $gust));
            imagesetthickness($im, 2);
            imageline($im, (int) $x, (int) $y, (int) ($x + $len * 0.5), (int) ($y - 3), $c);
            imageline($im, (int) ($x + $len * 0.5), (int) ($y - 3), (int) ($x + $len), (int) ($y + 2), $c);
            imagesetthickness($im, 1);
        }
    }
    foreach ($sets[$T] as $L) {
        $n = ($f - $L['s'] + $T) % $T;
        if ($n >= $L['exit']) continue;
        [$x, $y, $rot, $ph] = $L['path'][$n];
        [$cr, $cg, $cb] = IG_MARQUEE_DRY[$L['col']];
        ig_autumn_leaf($im, $x, $y, $L['size'], $rot, 0.45 + 0.55 * abs(cos($ph)), imagecolorallocate($im, $cr, $cg, $cb), imagecolorallocate($im, 0x3A, 0x1A, 0x08));
    }
}

// Cars going by in the street, left to right, just this side of the curb: a rounded old teal sedan
// and a cream station wagon, each while one of the walkers (IG_MQD_WALKERS) is on the sidewalk. Chrome along their
// sides, hubcaps turning, a wisp of exhaust in the cold behind them. Their wake kicks up the leaves
// in the gutter (see ig_mqd_gutter()). [when the nose comes in at the left (s), length, model]
const IG_MQD_CARS      = [[6.0, 370, 'sedan'], [26.5, 390, 'wagon']];
const IG_MQD_CAR_SPEED = 760;                       // px a second
const IG_MQD_ROAD      = 1360;                      // the road they're on, just below the card's foot
const IG_MQD_CAR_H     = 124;

// Where a car's tail is at $sec (its left end), or null when it's not in view.
function ig_mqd_car_x($sec, $car) {
    [$start, $L] = $car;
    $x = -$L + IG_MQD_CAR_SPEED * ($sec - $start);
    return $x > -$L - 10 && $x < 1090 ? $x : null;
}

// A car $L long, its wheels turned through $turn radians, as a sprite with its tail at the left and the
// road at the bottom. Drawn at three times the size and brought down.
function ig_mqd_car_sprite($turn, $L, $model) {
    $k = 3; $Hc = IG_MQD_CAR_H;
    $W = ($L + 8) * $k; $H = ($Hc + 6) * $k;
    $C = imagecreatetruecolor($W, $H); imagesavealpha($C, true); imagealphablending($C, false);
    imagefill($C, 0, 0, imagecolorallocatealpha($C, 0, 0, 0, 127)); imagealphablending($C, true);
    $gy = ($Hc + 2) * $k;                                                             // the road
    $P = fn($fx, $fy) => [(4 + $fx * $L) * $k, $gy - $fy * $Hc * $k];
    $flat = fn($pts) => array_map(fn($v) => (int) round($v), array_merge(...$pts));
    $poly = fn($pts, $col, $steps = 8) => imagefilledpolygon($C, $flat(ig_drivein_spline(array_map(fn($p) => $P(...$p), $pts), $steps)), $col);
    if ($model === 'wagon') {                                                         // the roof carried right back over the load bay
        [$paint, $light, $dark] = [0xD6CAAE, 0xEAE1CB, 0xB0A386];
        $body  = [[0.012, 0.20], [0.0, 0.33], [0.008, 0.55], [0.035, 0.90], [0.10, 0.955], [0.59, 0.955], [0.70, 0.62], [0.86, 0.565], [0.975, 0.50], [1.0, 0.34], [0.988, 0.20], [0.5, 0.185]];
        $band  = [[0.012, 0.50], [0.30, 0.575], [0.70, 0.615], [0.86, 0.56], [0.97, 0.495], [0.86, 0.53], [0.70, 0.585], [0.30, 0.545], [0.012, 0.47]];
        $glass = [[0.05, 0.61], [0.065, 0.87], [0.11, 0.915], [0.585, 0.915], [0.675, 0.625], [0.30, 0.61]];
        $posts = [0.27, 0.47];
    } else {
        [$paint, $light, $dark] = [0x3D6B70, 0x5E8F93, 0x2C5054];
        $body  = [[0.012, 0.20], [0.0, 0.33], [0.016, 0.50], [0.13, 0.56], [0.25, 0.585], [0.345, 0.90], [0.43, 0.965], [0.59, 0.955], [0.70, 0.62], [0.86, 0.565], [0.975, 0.50], [1.0, 0.34], [0.988, 0.20], [0.5, 0.185]];
        $band  = [[0.02, 0.50], [0.13, 0.555], [0.25, 0.58], [0.70, 0.615], [0.86, 0.56], [0.97, 0.495], [0.86, 0.53], [0.70, 0.585], [0.25, 0.55], [0.13, 0.525]];
        $glass = [[0.275, 0.60], [0.355, 0.87], [0.435, 0.925], [0.585, 0.915], [0.675, 0.625], [0.47, 0.61]];
        $posts = [0.47];
    }
    $poly($body, $paint, 10);
    $poly($band, $light);                                                             // light along its shoulders
    imagefilledpolygon($C, $flat([$P(0.01, 0.20), $P(0.99, 0.20), $P(0.995, 0.28), $P(0.005, 0.28)]), $dark);   // shade along its sills
    $poly($glass, 0x26313A);
    [$a] = [$P(0.555, 0.77)]; imagefilledellipse($C, (int) $a[0], (int) $a[1], (int) (0.042 * 370 * $k), (int) (0.20 * $Hc * $k), 0x141A1F);   // the driver
    [$a] = [$P(0.55, 0.64)]; imagefilledellipse($C, (int) $a[0], (int) $a[1], (int) (0.08 * 370 * $k), (int) (0.12 * $Hc * $k), 0x141A1F);
    foreach ($posts as $px) imagefilledpolygon($C, $flat([$P($px, 0.60), $P($px + 0.025, 0.60), $P($px + 0.025, 0.93), $P($px, 0.93)]), $paint);
    imagefilledpolygon($C, $flat([$P(0.52, 0.62), $P(0.56, 0.62), $P(0.60, 0.90), $P(0.575, 0.905)]), 100 << 24 | 0xDDE8EE);   // glare
    imagefilledpolygon($C, $flat([$P(0.30, 0.61), $P(0.33, 0.61), $P(0.375, 0.86), $P(0.355, 0.865)]), 106 << 24 | 0xDDE8EE);
    imagesetthickness($C, 2 * $k);                                                    // chrome along the side, door seams, handles, lamps, bumpers
    [$a, $b] = [$P(0.03, 0.44), $P(0.97, 0.44)]; imageline($C, (int) $a[0], (int) $a[1], (int) $b[0], (int) $b[1], 0xC9CCC8);
    imagesetthickness($C, $k);
    foreach ([0.47, 0.70] as $sx) { [$a, $b] = [$P($sx, 0.60), $P($sx - 0.01, 0.24)]; imageline($C, (int) $a[0], (int) $a[1], (int) $b[0], (int) $b[1], $dark); }
    foreach ([0.42, 0.64] as $hx) { [$a] = [$P($hx, 0.53)]; imagefilledrectangle($C, (int) $a[0], (int) $a[1], (int) ($a[0] + 9 * $k), (int) ($a[1] + 2 * $k), 0xC9CCC8); }
    imagesetthickness($C, 1);
    [$a] = [$P(0.985, 0.43)]; imagefilledellipse($C, (int) $a[0], (int) $a[1], 7 * $k, 10 * $k, 0xF4E6B8);
    [$a] = [$P(0.006, 0.42)]; imagefilledellipse($C, (int) $a[0], (int) $a[1], 5 * $k, 11 * $k, 0xB2282C);
    foreach ([[0.0, 0.25], [0.97, 1.0]] as [$x1, $x2]) imagefilledpolygon($C, $flat([$P($x1, 0.22), $P($x2, 0.22), $P($x2, 0.29), $P($x1, 0.29)]), 0xC9CCC8);
    $r = 0.074 * 370;                                                                 // the wheels: arches, tyres, hubcaps turning
    foreach ([0.19, 0.80] as $wx) {
        [$cx, $cy] = $P($wx, 0); $cy -= $r * $k;
        imagefilledellipse($C, (int) $cx, (int) ($cy + 2 * $k), (int) (2.5 * $r * $k), (int) (2.5 * $r * $k), 0x1B1F22);
        imagefilledellipse($C, (int) $cx, (int) $cy, (int) (2 * $r * $k), (int) (2 * $r * $k), 0x1A1918);
        imagefilledellipse($C, (int) $cx, (int) $cy, (int) (1.1 * $r * $k), (int) (1.1 * $r * $k), 0xB8BAB4);
        imagesetthickness($C, 2 * $k);
        for ($j = 0; $j < 3; $j++) {
            $ang = $turn + $j * 2 * M_PI / 3;
            imageline($C, (int) $cx, (int) $cy, (int) ($cx + 0.5 * $r * $k * cos($ang)), (int) ($cy + 0.5 * $r * $k * sin($ang)), 0x7A7C78);
        }
        imagesetthickness($C, 1);
        imagefilledellipse($C, (int) $cx, (int) $cy, (int) (0.3 * $r * $k), (int) (0.3 * $r * $k), 0xDADCD6);
    }
    $w = $L + 8; $h = $Hc + 6;
    $S = imagecreatetruecolor($w, $h); imagesavealpha($S, true); imagealphablending($S, false);
    imagefill($S, 0, 0, imagecolorallocatealpha($S, 0, 0, 0, 127));
    imagecopyresampled($S, $C, 0, 0, 0, 0, $w, $h, $W, $H);
    imagedestroy($C);
    return $S;
}

// A car at $sec, and the exhaust it's left hanging in the cold behind it.
function ig_mqd_car($im, $sec, $car) {
    [$start, $L, $model] = $car; $v = IG_MQD_CAR_SPEED; $road = IG_MQD_ROAD;
    // a faint wisp from the tailpipe: puffs let out every fifth of a second, each swelling and thinning
    // away within moments where it was left
    for ($e = $start + 0.05; $e < $start + (1080 + $L) / $v; $e += 0.2) {
        $age = $sec - $e;
        if ($age < 0 || $age > 0.7) continue;
        $px = -$L + $v * ($e - $start) + 2 + 14 * $age; $py = $road - 24 - 12 * $age;
        $rad = 6 + 16 * sqrt($age / 0.7);
        imagefilledellipse($im, (int) $px, (int) $py, (int) (2.4 * $rad), (int) (1.5 * $rad), (int) (104 + 23 * $age / 0.7) << 24 | 0xF2F1EE);
    }
    $x = ig_mqd_car_x($sec, $car);
    if ($x === null) return;
    $spr = ig_mqd_car_sprite(($x + $L) / (0.074 * 370), $L, $model);
    $bob = (int) round(1.2 * sin(9 * $sec + $start));
    imagefilledellipse($im, (int) ($x + $L / 2), $road + 2, $L + 20, 16, 80 << 24);    // its shadow on the road
    imagecopy($im, $spr, (int) round($x) - 4, $road - (IG_MQD_CAR_H + 2) + $bob, 0, 0, imagesx($spr), imagesy($spr));
}

// What moves, on top of everything else: the bulbs, the branch, the leaves in the air and in the
// gutter. $u is how far through the loop (0..1); a still passes $anim null.
function ig_mqd_overlay($im, $u, $top, $anim, $branch = [0, 0]) {
    [$sx1, $sx2] = IG_MQD_X; $b = IG_MQD_BAND / 2;
    $T = $anim['frames'] ?? (int) (7.5 * IG_ANIM_FRAMES);
    $f = (int) round($u * $T) % $T;
    $gust = ig_marquee_gust($f, $T);
    $glow = imagecolorallocatealpha($im, 0xF7, 0xCF, 0x6A, 96); $bulb = ig_hex($im, '#FBE2A0');
    ig_marquee_bulbs($im, $sx1 + $b, $top + $b, $sx2 - $b, IG_MQD_BOTTOM - $b, 40, $glow, $bulb, false, $anim);
    [$bx1, $by1, $bx2, $by2] = IG_MQD_BLADE;
    ig_marquee_bulbs($im, $bx1 + $b, $by1 + $b, $bx2 - $b, $by2 - $b, 40, $glow, $bulb, false, $anim);
    ig_mqd_branch($im, $gust, $f, $u, $branch);
    $sec = $u * $T / IG_ANIM_FPS;
    if ($anim !== null) foreach (IG_MQD_WALKERS as [$start, $mirror, $look]) ig_mqd_walker($im, $sec, $start, $mirror, $look);
    ig_mqd_gutter($im, $f, $T, $anim !== null);
    if ($anim !== null) foreach (IG_MQD_CARS as $car) ig_mqd_car($im, $sec, $car);
    if ($anim !== null) ig_mqd_leaves($im, $anim);
}

function ig_build_list_page_marquee_chill(array $films, $date, $moreCount = 0, $anim = null) {
    $w = 1080; $h = 1350;
    $top = 250;
    $u = $anim !== null ? ($anim['frame'] % $anim['frames']) / $anim['frames'] : (ig_christmas($date) ? IG_XMAS_STILL : IG_MQD_STILL);
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);
    $xmas = ig_christmas($date);
    [$back, $over] = $xmas ? ig_xmas_backdrop($top) : [ig_mqd_backdrop($top), null];
    imagecopy($im, $back, 0, 0, 0, 0, $w, $h);
    ig_mqd_clouds($im, $u, $top, $xmas);
    if ($xmas) ig_xmas_santa($im, $u * IG_XMAS_LOOP);
    if ($xmas) imagecopy($im, $over, 0, 0, 0, 0, $w, $h); else ig_mqd_blade($im);
    ig_mqd_cases($im, array_map(fn($f) => ig_hero_url($f['poster'] ?? null), array_slice($films, 0, 2)));
    ig_mqd_heading($im, $date);
    [$sx1, $sx2] = IG_MQD_X; $px1 = $sx1 + IG_MQD_BAND; $px2 = $sx2 - IG_MQD_BAND;
    $py1 = $top + IG_MQD_BAND; $py2 = IG_MQD_BOTTOM - IG_MQD_BAND;
    $ink    = ig_hex($im, IG_MQD_INK);
    $red    = ig_hex($im, '#922E32');
    $muted  = ig_hex($im, '#6E665A');
    $stripe = imagecolorallocatealpha($im, 0xB8, 0xAC, 0x92, 104);

    // the list, in black letters on the lit board
    $margin = $px1 + 30; $right = $px2 - 26;
    $y = $py1 + 34;
    $rows = array_slice($films, 0, 10); $extra = count($films) - count($rows);
    $more = $extra + $moreCount > 0 ? 40 : 0;
    $g = ig_list_row_geometry(min(count($films), 10));
    $sc = min(1.0, ($py2 - 10 - $more - $y + 15) / max(1, count($rows) * $g['rowHeight']));
    foreach (['thumbW', 'thumbH', 'rowHeight', 'titleSize', 'metaSize', 'titleOffsetY', 'metaOffsetY', 'timeOffsetY'] as $key) $g[$key] = (int) round($g[$key] * $sc);
    $textX = $margin + $g['thumbW'] + 24; $tw = $right - $textX;
    if (empty($films)) imagettftext($im, 26, 0, $margin, $y + 30, $muted, IG_FONT_BODY, 'Nothing scraped for today — check back later.');
    foreach ($rows as $i => $film) {
        if ($i % 2 === 1) imagefilledrectangle($im, $px1 + 12, $y - 13, $px2 - 12, $y + $g['rowHeight'] - 15, $stripe);
        $thumb = ig_fetch_thumb($film['poster'], $g['thumbW'], $g['thumbH']);
        if ($thumb) { imagecopy($im, $thumb, $margin, $y, 0, 0, $g['thumbW'], $g['thumbH']); imagedestroy($thumb); }
        else {
            imagefilledrectangle($im, $margin, $y, $margin + $g['thumbW'], $y + $g['thumbH'], $stripe);
            $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
            $is = max(18, (int) round($g['titleSize'] * 1.2));
            $ib = imagettfbbox($is, 0, IG_FONT_MARQUEE_TITLE, $initial);
            imagettftext($im, $is, 0, (int) ($margin + ($g['thumbW'] - ($ib[2] - $ib[0])) / 2), $y + (int) ($g['thumbH'] / 2) + (int) round($is / 3), $muted, IG_FONT_MARQUEE_TITLE, $initial);
        }
        $title = ig_fit_text(mb_strtoupper($film['title']), IG_FONT_MARQUEE_TITLE, $g['titleSize'], $tw - ig_print_tag_reserve($film, $g['titleSize']));
        imagettftext($im, $g['titleSize'], 0, $textX, $y + $g['titleOffsetY'], $ink, IG_FONT_MARQUEE_TITLE, $title);
        ig_format_tag_title($im, $film, $textX, $y + $g['titleOffsetY'], $g['titleSize'], $title, IG_FONT_MARQUEE_TITLE);
        $row = ig_row_text($film, $g['metaSize'], $textX, ig_row_title_end($film, $g['titleSize'], IG_FONT_MARQUEE_TITLE, $title, $textX), $tw);
        ig_row_draw($im, $row, $g['metaSize'], $y + $g['titleOffsetY'], $y + $g['metaOffsetY'], $muted, $red);
        $y += $g['rowHeight'];
    }
    $totalMore = $extra + $moreCount;
    if ($totalMore > 0) {
        $label = "+{$totalMore} MORE";
        $textY = min($py2 - 16, $y + 14);
        imagettftext($im, 22, 0, $margin, $textY, $red, IG_FONT_BODY, $label);
        if ($moreCount > 0) {
            $box = imagettfbbox(22, 0, IG_FONT_BODY, $label);
            $ax = $margin + ($box[2] - $box[0]) + 18;
            ig_draw_arrow($im, $ax, $textY - 9, $ax + 28, $red);
        }
    }
    imagettftext($im, 22, 0, 80, IG_MQD_STREET + 30, ig_hex($im, '#3A3530'), IG_FONT_BODY, 'Full schedule at cinematx.net');
    if ($xmas) ig_xmas_overlay($im, $u, $top, $anim); else ig_mqd_overlay($im, $u, $top, $anim);
    return $im;
}

// December's marquee spotlight, laid out like the other Decembers': the title and its particulars in
// the sky, and on the board the whole poster, the times and the place beside it, the synopsis along
// the foot. The same afternoon, held still, a little different for each film.
function ig_build_feature_page_marquee_chill(array $film, $date) {
    $w = 1080; $h = 1350;
    $top = 302;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);
    $xmas = ig_christmas($date);
    [$back, $over] = $xmas ? ig_xmas_backdrop($top) : [ig_mqd_backdrop($top), null];
    imagecopy($im, $back, 0, 0, 0, 0, $w, $h);
    $u = (crc32((string) $film['title']) % 997) / 997;
    ig_mqd_clouds($im, $u, $top, $xmas);
    if ($xmas) imagecopy($im, $over, 0, 0, 0, 0, $w, $h); else ig_mqd_blade($im);
    ig_mqd_cases($im, [ig_hero_url($film['poster'] ?? null)]);
    ig_mqd_heading($im, $date, true);
    [$sx1, $sx2] = IG_MQD_X; $px1 = $sx1 + IG_MQD_BAND; $px2 = $sx2 - IG_MQD_BAND;
    $py1 = $top + IG_MQD_BAND; $py2 = IG_MQD_BOTTOM - IG_MQD_BAND;
    $ink   = ig_hex($im, IG_MQD_INK);
    $muted = ig_hex($im, '#6E665A');
    $red   = ig_hex($im, '#922E32');
    $rule  = imagecolorallocatealpha($im, 0x6E, 0x66, 0x5A, 90);
    $place = imagecolorallocatealpha($im, 0xB8, 0xAC, 0x92, 90);
    $width = function ($text, $font, $size) { $b = imagettfbbox($size, 0, $font, $text); return $b[2] - $b[0]; };

    // the title and its particulars, in the sky
    $maxW = 800;
    $fit = ig_fit_title_wrapped(mb_strtoupper($film['title']), IG_FONT_MARQUEE_TITLE, 54, $maxW - ig_print_tag_reserve($film, 54), 2, 60, 34);
    $two = count($fit['lines']) > 1;
    if ($two) $fit = ig_fit_title_wrapped(mb_strtoupper($film['title']), IG_FONT_MARQUEE_TITLE, 40, $maxW - ig_print_tag_reserve($film, 40), 2, 48, 30);
    $y = $two ? 152 : 172;
    foreach ($fit['lines'] as $i => $line) {
        if ($i > 0) $y += $fit['lineHeight'];
        imagettftext($im, $fit['size'], 0, 80, $y, ig_hex($im, $xmas ? '#F6F1E6' : '#15181D'), IG_FONT_MARQUEE_TITLE, $line);
        if ($i === count($fit['lines']) - 1) ig_format_tag_title($im, $film, 80, $y, $fit['size'], $line, IG_FONT_MARQUEE_TITLE, 'top');
    }
    $facts = array_values(array_filter([
        !empty($film['director']) ? 'Directed by ' . $film['director'] : '',
        $film['year'] ?? '', !empty($film['runtime']) ? round($film['runtime']) . ' min' : '', $film['genres'] ?? '',
    ], fn($v) => $v !== '' && $v !== null));
    if ($facts) imagettftext($im, 22, 0, 80, min($top - 40, $y + 42), ig_hex($im, $xmas ? '#C9D4EE' : '#2C3742'), IG_FONT_BODY, ig_fit_text(implode('   ·   ', $facts), IG_FONT_BODY, 22, 816));

    // on the board: the synopsis along the foot, the poster and the times above it
    $margin = $px1 + 30; $right = $px2 - 30; $inner = $right - $margin;
    $synSize = 22; $synStep = 33;
    $syn = !empty($film['overview']) ? ig_wrap_lines($film['overview'], IG_FONT_BODY, $synSize, $inner, 4) : [];
    $synFirst = $py2 - 28 - (count($syn) - 1) * $synStep;
    $ptop = $py1 + 32;
    $posterMaxH = ($syn ? $synFirst - 56 : $py2 - 28) - $ptop;
    $url = ig_hero_url($film['poster'] ?? null);
    $fitP = ig_paper_poster_fit($url, 380, max(260, $posterMaxH));
    [$pw, $ph] = $fitP ? [$fitP[1], $fitP[2]] : [(int) round(min(380, $posterMaxH * 2 / 3)), $posterMaxH];
    if ($fitP) { imagecopy($im, $fitP[0], $margin, $ptop, 0, 0, $pw, $ph); imagedestroy($fitP[0]); }
    else {
        imagefilledrectangle($im, $margin, $ptop, $margin + $pw, $ptop + $ph, $place);
        $c = mb_strtoupper(mb_substr($film['title'], 0, 1));
        imagettftext($im, 100, 0, (int) ($margin + ($pw - $width($c, IG_FONT_MARQUEE_TITLE, 100)) / 2), (int) ($ptop + $ph / 2 + 50), $muted, IG_FONT_MARQUEE_TITLE, $c);
    }
    $cx = $margin + $pw + 40; $cw = $right - $cx; $cy = $ptop + 18;
    imagettftext($im, 20, 0, $cx, $cy, $muted, IG_FONT_BODY, strtoupper(date('D · M j', $date)));
    $times = array_values(array_filter($film['timestamps'] ?? [$film['timestamp'] ?? null]));
    $n = count($times); $twoCol = $n > 5; $ts = $twoCol ? 28 : ($n > 3 ? 36 : 46); $step = (int) round($ts * 1.45);
    $cy += 6;
    foreach ($times as $i => $t) {
        if (!$twoCol || $i % 2 === 0) $cy += $step;
        imagettftext($im, $ts, 0, $cx + ($twoCol && $i % 2 ? (int) ($cw / 2) : 0), $cy, $red, IG_FONT_MARQUEE_TITLE, date('g:i A', $t));
    }
    $cy += 12;
    foreach (ig_wrap_lines((string) ($film['venue'] ?? ''), IG_FONT_BODY, 24, $cw, 3) as $ln) { $cy += 38; imagettftext($im, 24, 0, $cx, $cy, $ink, IG_FONT_BODY, $ln); }
    foreach (ig_wrap_lines((string) ($film['location'] ?? ''), IG_FONT_BODY, 20, $cw, 2) as $ln) { $cy += 32; imagettftext($im, 20, 0, $cx, $cy, $muted, IG_FONT_BODY, $ln); }
    if (!empty($film['billing'])) { $cy += 6; foreach (ig_wrap_lines((string) $film['billing'], IG_FONT_BODY, 19, $cw, 3) as $ln) { $cy += 30; imagettftext($im, 19, 0, $cx, $cy, $ink, IG_FONT_BODY, $ln); } }
    if ($syn) {
        imagefilledrectangle($im, $margin, $synFirst - 44, $right, $synFirst - 43, $rule);
        foreach ($syn as $i => $line) imagettftext($im, $synSize, 0, $margin, $synFirst + $i * $synStep, $ink, IG_FONT_BODY, $line);
    }
    imagettftext($im, 22, 0, 80, IG_MQD_STREET + 30, ig_hex($im, '#3A3530'), IG_FONT_BODY, 'Full schedule at cinematx.net');
    if ($xmas) ig_xmas_overlay($im, $u, $top, null);
    else ig_mqd_overlay($im, $u, $top, null, [150, -70]);                                   // the branch further up into the corner, clear of the title
    return $im;
}

// ── Christmas night on the marquee's street ──────────────────────────────────
// December 25 only (see ig_christmas()): the same street after dark, with snow coming down. A hazy moon
// behind the clouds, the board and the lobby lighting the snow in front of the theatre, the frames'
// bulbs in red, green, gold and blue, a lit garland along the canopy, a car going home with a tree on
// its roof, and a grackle on top of the sign that puts up with the snow until it has to shake it off.
// The wind is December's other Fridays'; the loop is its own, 50s: Santa and a couple, then as he goes
// out of sight a family, the car with the tree, and one last party before it comes round again.
const IG_XMAS_LOOP    = 50;                         // seconds (its frames must divide by 60, for the bulbs' chase, and by 20, for the spindrift)
const IG_XMAS_COLOURS = [0xE8402F, 0x37B25C, 0xF7B733, 0x3F7FEA];
const IG_XMAS_STILL   = 0.32;                       // where in the loop the still is: Santa crossing the moon
const IG_XMAS_CARS    = [[6.0, 370, 'sedan'], [30.8, 390, 'wagon']];   // as IG_MQD_CARS
const IG_XMAS_MOON    = [968, 100, 68];             // x, y, radius
const IG_XMAS_BIRD    = [984, 147];                 // the grackle's feet, in the snow on top of the blade
const IG_XMAS_SHAKES  = [21.2, 39.6];               // when it shakes itself (s)
const IG_XMAS_BRANCH  = [110, -58];                 // the branch, moved up out of the grackle's way
function ig_christmas($date) {
    return date('m-d', $date) === '12-25';
}

// A round, soft-edged light: $rgb at full strength out to $core px, then fading away to nothing at $r.
// $a (0..1) is how strong. Cached.
function ig_xmas_glow($rgb, $r, $core, $a, $pow = 2.0) {
    static $cache = [];
    $key = "$rgb:$r:$core:$a:$pow";
    if (isset($cache[$key])) return $cache[$key];
    $n = 2 * (int) ceil($r) + 1; $c = intdiv($n, 2);
    $s = imagecreatetruecolor($n, $n); imagesavealpha($s, true); imagealphablending($s, false);
    for ($y = 0; $y < $n; $y++) for ($x = 0; $x < $n; $x++) {
        $d = hypot($x - $c, $y - $c);
        $v = $d <= $core ? 1.0 : ($d >= $r ? 0.0 : pow(1 - ($d - $core) / max(0.001, $r - $core), $pow));
        imagesetpixel($s, $x, $y, (int) round(127 * (1 - $a * $v)) << 24 | $rgb);
    }
    return $cache[$key] = $s;
}
function ig_xmas_put($im, $spr, $x, $y) {
    $n = imagesx($spr); $m = imagesy($spr);
    imagecopy($im, $spr, (int) round($x - $n / 2), (int) round($y - $m / 2), 0, 0, $n, $m);
}

// Snow lying along a ledge from $x1 to $x2 whose top is at $y, up to $h deep, onto the see-through layer
// $L: an uneven top, rounded off at the ends that show, and a lip that hangs a little over the edge.
function ig_xmas_ledge($L, $x1, $x2, $y, $h, $seed, $roundL = true, $roundR = true) {
    imagealphablending($L, true);
    for ($x = $x1; $x <= $x2; $x++) {
        $n = 0.5 + 0.22 * sin($x / 41 + $seed) + 0.17 * sin($x / 19 + 2.3 * $seed) + 0.11 * sin($x / 8.3 + 4.1 * $seed);
        $hh = $h * (0.62 + 0.38 * $n);
        $r = min(16, ($x2 - $x1) / 2);
        foreach ([[$roundL, $x - $x1], [$roundR, $x2 - $x]] as [$on, $d]) if ($on && $d < $r) $hh *= sqrt(max(0.0, 1 - pow(1 - $d / $r, 2)));
        $lip = max(0.0, 3.2 * (0.5 + 0.5 * sin($x / 13 + 1.7 * $seed)) * (0.5 + 0.5 * sin($x / 31 + $seed)));
        $yt = $y - $hh; $yb = $y + $lip; $y0 = (int) floor($yt);
        for ($yy = $y0; $yy <= (int) ceil($yb); $yy++) {
            $cover = max(0.0, min(1.0, $yy + 1 - $yt)) * max(0.0, min(1.0, $yb - $yy + 0.5));
            if ($cover <= 0.02) continue;
            $t = max(0.0, min(1.0, ($yy - $yt) / max(4.0, $hh + $lip)));
            $c = (int) round(0xF0 - 0x4E * $t) << 16 | (int) round(0xF4 - 0x40 * $t) << 8 | (int) round(0xFD - 0x20 * $t);
            imagesetpixel($L, $x, $yy, (int) round(127 * (1 - $cover)) << 24 | $c);
        }
    }
}

// Everything that doesn't move. Returns [the street at night with its sky and moon, the see-through
// layer that goes over the clouds: the blade and all the snow lying on things]. Cached per $top.
function ig_xmas_backdrop($top) {
    static $cache = [];
    if (isset($cache[$top])) return $cache[$top];
    $w = 1080; $h = 1350; $hz = $top - 24; $st = IG_MQD_STREET;
    [$sx1, $sx2] = IG_MQD_X; $sy2 = IG_MQD_BOTTOM; $b = IG_MQD_BAND; $cv = $sy2 + 8; $sf = $cv + 35;
    [$bx1, $by1, $bx2, $by2] = IG_MQD_BLADE;
    $im = imagecreatetruecolor($w, $h); imagealphablending($im, true);
    imagecopy($im, ig_mqd_backdrop($top), 0, 0, 0, 0, $w, $h);
    ig_mqd_blade($im);

    // night falls on the street: each thing by the light that reaches it
    $away = fn($x, $y, $x1, $y1, $x2, $y2) => hypot(max($x1 - $x, 0, $x - $x2), max($y1 - $y, 0, $y - $y2));
    for ($y = min($hz, $by1); $y < $st; $y++) for ($x = 0; $x < $w; $x++) {
        $inBlade = $x >= $bx1 && $x <= $bx2 && $y >= $by1 && $y <= $by2;
        if ($y < $hz && !$inBlade) continue;
        $c = imagecolorat($im, $x, $y); $r = $c >> 16 & 255; $g = $c >> 8 & 255; $bl = $c & 255;
        if ($inBlade) {
            $in = $x >= $bx1 + $b && $x <= $bx2 - $b && $y >= $by1 + $b && $y <= $by2 - $b;
            [$lr, $lg, $lb] = $in ? [1.0, 0.98, 0.94] : [0.78, 0.70, 0.72];
        } elseif ($x >= $sx1 && $x <= $sx2 && $y >= $top && $y <= $sy2) {
            if ($x >= $sx1 + $b && $x <= $sx2 - $b && $y >= $top + $b && $y <= $sy2 - $b) continue;   // the board, lit from behind
            [$lr, $lg, $lb] = [0.78, 0.70, 0.72];
        } elseif ($y < $hz + 18) [$lr, $lg, $lb] = [0.34, 0.37, 0.52];                    // the cornice
        elseif ($y >= $cv && $y < $sf) [$lr, $lg, $lb] = [0.90, 0.84, 0.80];              // the canopy
        elseif ($y >= $sf && $x >= 200 && $x <= 880) [$lr, $lg, $lb] = [0.97, 0.93, 0.88];   // the entrance
        else {
            $q = 0;
            foreach (IG_MQD_CASES as [$cx1, $cx2]) if ($x >= $cx1 && $x <= $cx2 && $y >= $sf + 12 && $y <= $st - 12) $q = 1;
            if ($q) [$lr, $lg, $lb] = [0.95, 0.92, 0.88];
            else {
                $d = min($away($x, $y, $sx1, $top, $sx2, $sy2), $away($x, $y, $bx1, $by1, $bx2, $by2), $y >= $sf ? $away($x, $y, 200, $sf, 880, $st) * 0.6 : 999);
                $k = 0.62 * exp(-$d / 42);
                [$lr, $lg, $lb] = [0.24 + $k, 0.27 + 0.72 * $k, 0.44 + 0.42 * $k];
            }
        }
        imagesetpixel($im, $x, $y, min(255, (int) ($r * $lr)) << 16 | min(255, (int) ($g * $lg)) << 8 | min(255, (int) ($bl * $lb)));
    }

    for ($x = 34; $x < $w - 20; $x += 32) {                                           // the canopy's own bulbs, on
        ig_xmas_put($im, ig_xmas_glow(0xFFC75A, 17, 4, 0.62), $x, $cv + 17);
        ig_xmas_put($im, ig_xmas_glow(0xFFF0C4, 5, 3.5, 1.0, 1.0), $x, $cv + 17);
    }

    // lift the blade off onto the layer that goes over the clouds
    $L = imagecreatetruecolor($w, $h); imagesavealpha($L, true); imagealphablending($L, false);
    imagefill($L, 0, 0, imagecolorallocatealpha($L, 0, 0, 0, 127));
    imagecopy($L, $im, $bx1, $by1, $bx1, $by1, $bx2 - $bx1 + 1, $by2 - $by1 + 1);

    // the sky: deep blue, a little of the town's light in it low down, and a moon behind the haze
    [$mx, $my, $mr] = IG_XMAS_MOON;
    for ($y = 0; $y < $hz; $y++) {
        $t = $y / $hz;
        imageline($im, 0, $y, $w, $y, (int) round(0x0E + 0x26 * $t) << 16 | (int) round(0x17 + 0x29 * $t) << 8 | (int) round(0x33 + 0x33 * $t));
    }
    ig_xmas_put($im, ig_xmas_glow(0xB9C6EA, 210, $mr - 6, 0.42, 2.4), $mx, $my);
    ig_xmas_put($im, ig_xmas_glow(0xF1EBD6, $mr, $mr - 2, 0.97, 1.0), $mx, $my);
    foreach ([[-24, -20, 15], [16, 12, 19], [-10, 28, 10], [28, -26, 9], [-36, 10, 8]] as [$dx, $dy, $r]) ig_xmas_put($im, ig_xmas_glow(0xD5CFBE, $r, $r - 4, 0.55, 1.0), $mx + $dx, $my + $dy);

    // the sidewalk under snow, blue in the dark and warm where the doors and the ticket window light it
    for ($y = $st; $y < $h; $y++) {
        $v = ($y - $st) / ($h - $st);
        for ($x = 0; $x < $w; $x++) {
            $k = 0.0;
            foreach ([[262, 88, 0.62], [364, 88, 0.62], [540, 92, 0.75], [712, 88, 0.62], [812, 88, 0.62], [103, 62, 0.4], [977, 62, 0.4]] as [$cx, $wd, $a]) $k += $a * exp(-pow(($x - $cx) / ($wd * (1 + 0.5 * $v)), 2));
            $k = min(1.0, 0.12 + $k) * (1 - 0.45 * $v) + 0.035 * sin($x / 23 + 0.4 * $y) * sin($x / 57 - 0.21 * $y);
            $k = max(0.0, min(1.0, $k));
            imagesetpixel($im, $x, $y, (int) (0x62 + (0xFB - 0x62) * $k) << 16 | (int) (0x74 + (0xE6 - 0x74) * $k) << 8 | (int) (0xA6 + (0xC4 - 0xA6) * $k));
        }
    }
    for ($i = 0; $i < 4; $i++) imageline($im, 200, $st + $i, 880, $st + $i, (78 + 12 * $i) << 24 | 0x2A1D2A);   // the building's foot
    imagefilledrectangle($im, 0, $h - 8, $w, $h, 70 << 24 | 0x1C2748);                 // the edge of the curb, and the road
    foreach ([214, 662] as $px) foreach ([0, 1] as $d) ig_mqd_door($im, $px + 102 * $d, $d === 0);   // the doors, exactly as ig_xmas_party() draws them, so nothing shifts when it does

    // and the snow lying on things
    ig_xmas_ledge($L, 0, $bx1 - 2, $hz + 3, 15, 1.0, false, true);
    ig_xmas_ledge($L, $bx2 + 2, $w - 1, $hz + 3, 15, 2.0, true, false);
    ig_xmas_ledge($L, $sx1 - 1, $sx2 + 1, $top + 2, 8, 3.0);
    ig_xmas_ledge($L, $bx1 - 3, $bx2 + 3, $by1 + 3, 18, 4.4);
    ig_xmas_ledge($L, 11, $w - 12, $cv + 2, 9, 5.0);
    ig_xmas_ledge($im, 0, 196, $st + 5, 15, 6.0, false, true);                         // drifted up against the wall
    ig_xmas_ledge($im, 884, $w - 1, $st + 5, 15, 7.2, true, false);
    return $cache[$top] = [$im, $L];
}

// The coloured bulbs round a frame, $n of them (a multiple of 20, so the colours and the chase both
// join up): all of them lit, one in five at full strength, stepping round once a second.
function ig_xmas_bulbs($im, $x1, $y1, $x2, $y2, $n, $f) {
    $tw = $x2 - $x1; $sd = $y2 - $y1; $per = 2 * ($tw + $sd); $step = intdiv($f, 12) % 5;
    foreach ([0, 1] as $pass) for ($i = 0; $i < $n; $i++) {
        $d = $i * $per / $n;
        if ($d < $tw) [$x, $y] = [$x1 + $d, $y1];
        elseif ($d < $tw + $sd) [$x, $y] = [$x2, $y1 + $d - $tw];
        elseif ($d < 2 * $tw + $sd) [$x, $y] = [$x2 - ($d - $tw - $sd), $y2];
        else [$x, $y] = [$x1, $y2 - ($d - 2 * $tw - $sd)];
        $c = IG_XMAS_COLOURS[$i % 4]; $on = $i % 5 === $step;
        if ($pass === 0) ig_xmas_put($im, ig_xmas_glow($c, $on ? 27 : 18, 4, $on ? 0.80 : 0.42), $x, $y);
        else {
            ig_xmas_put($im, ig_xmas_glow($c, $on ? 7.5 : 6.5, $on ? 6 : 5, 1.0, 1.0), $x, $y);
            ig_xmas_put($im, ig_xmas_glow(0xFFF8E8, $on ? 5 : 3, $on ? 1.5 : 0.5, $on ? 0.95 : 0.55, 1.2), $x - ($on ? 0 : 1), $y - ($on ? 0 : 1));
        }
    }
}

// The garland hung in swags from the canopy's edge, over the doors, with little lights in it that come
// and go. $f of $T, each light a whole number of times a loop.
function ig_xmas_garland($im, $f, $T) {
    static $G = null;
    $y0 = IG_MQD_BOTTOM + 44; $n = 9; $x1 = 16; $span = (1064 - $x1) / $n; $sag = 15;
    $at = function ($d) use ($x1, $span, $sag, $y0) { $q = fmod($d, 1.0); return [$x1 + $d * $span, $y0 + $sag * 4 * $q * (1 - $q)]; };
    if ($G === null) {
        $k = 3; $H = 44;
        $B = imagecreatetruecolor(1080 * $k, $H * $k); imagesavealpha($B, true); imagealphablending($B, false);
        imagefill($B, 0, 0, imagecolorallocatealpha($B, 0, 0, 0, 127)); imagealphablending($B, true);
        for ($i = 0; $i < 2600; $i++) {
            [$x, $y] = $at($n * ig_rain_hash($i, 811) * 0.99999);
            $a = 2 * M_PI * ig_rain_hash($i, 812); $l = 4 + 4.5 * ig_rain_hash($i, 813);
            imagesetthickness($B, 4);
            imageline($B, (int) ($x * $k), (int) (($y - $y0 + 12) * $k), (int) (($x + $l * cos($a)) * $k), (int) (($y - $y0 + 12 + 0.8 * $l * sin($a)) * $k), [0x173A24, 0x1F4C2E, 0x2A6039, 0x0F2A1A][$i % 4]);
        }
        $G = imagecreatetruecolor(1080, $H); imagesavealpha($G, true); imagealphablending($G, false);
        imagecopyresampled($G, $B, 0, 0, 0, 0, 1080, $H, 1080 * $k, $H * $k);
        imagedestroy($B);
    }
    imagecopy($im, $G, 0, $y0 - 12, 0, 0, 1080, 44);
    for ($i = 0; $i < $n * 6; $i++) {
        [$x, $y] = $at(($i + 0.5) / 6);
        $tw = 0.5 + 0.5 * sin(2 * M_PI * ((14 + $i % 5) * $f / $T + ig_rain_hash($i, 814)));
        $c = IG_XMAS_COLOURS[(3 * $i + 1) % 4]; $lv = (int) round(3 * $tw);
        $y += 3 * sin(2.1 * $i);
        ig_xmas_put($im, ig_xmas_glow($c, 11, 1, 0.30 + 0.15 * $lv), $x, $y);
        ig_xmas_put($im, ig_xmas_glow($c, 3.4, 2, 1.0, 1.0), $x, $y);
        if ($lv > 1) ig_xmas_put($im, ig_xmas_glow(0xFFF8E8, 2.4, 0.4, 0.9, 1.0), $x, $y);
    }
}

// How far the wind has carried things by frame $f, 0..1 over the loop: a drift always, most of it in the gusts.
function ig_xmas_blown($f, $T) {
    static $cum = [];
    if (!isset($cum[$T])) { $c = [0.0]; for ($i = 0; $i < $T; $i++) $c[] = $c[$i] + 0.10 + ig_marquee_gust($i, $T); $cum[$T] = $c; }
    return $cum[$T][$f % $T] / $cum[$T][$T];
}

// The snow. Every flake falls down the card a whole number of times a loop, and is carried across it a
// whole number of times, so it closes; the nearer it is, the bigger, faster and softer. Against the lit
// board a flake is a grey speck, with the light behind it.
function ig_xmas_snow($im, $f, $T, $top) {
    $s = ig_xmas_blown($f, $T); $b = IG_MQD_BAND; [$sx1, $sx2] = IG_MQD_X;
    $W = 1120; $H = 1380;
    foreach ([[190, 3, 2, 1.9, 0.75, 821], [110, 5, 3, 2.9, 0.88, 831], [34, 8, 5, 6.0, 0.72, 841]] as $l => [$n, $trips, $across, $r, $a, $salt]) {
        for ($i = 0; $i < $n; $i++) {
            $h = fn($j) => ig_rain_hash($i * 5 + $j, $salt);
            $u = $f / $T; $ph = 2 * M_PI * $h(2);
            $x = fmod($h(0) * $W + $across * $W * $s + (6 + 5 * $l) * (1 + sin(2 * M_PI * (9 + $i % 7) * $u + $ph)), $W) - 20;
            $y = fmod($h(1) * $H + ($trips + $i % 2) * $H * $u, $H) - 15;
            $size = $r * (0.75 + 0.5 * $h(3)); $size = round($size * 2) / 2;
            $board = $x > $sx1 + $b && $x < $sx2 - $b && $y > $top + $b && $y < IG_MQD_BOTTOM - $b;
            if ($board) ig_xmas_put($im, ig_xmas_glow(0x9DAAC6, $size, $size * 0.35, 0.62 * $a, 1.0), $x, $y);
            else ig_xmas_put($im, ig_xmas_glow(0xF4F7FF, $size, $size * ($l === 2 ? 0.15 : 0.4), $a, 1.0), $x, $y);
        }
    }
}

// Loose snow blown off the ledges and along the sidewalk while a gust is up.
function ig_xmas_spindrift($im, $f, $T, $top) {
    $g = ig_marquee_gust($f, $T);
    if ($g < 0.08) return;
    $P = 20;                                                                          // each speck's life in frames: a whole number of them in the loop
    foreach ([[0, 900, $top - 34, 60, 1.0], [914, 1042, 144, 16, 1.0], [14, 1066, 1106, 34, 0.7], [-60, 1080, 1322, 80, 0.5]] as $k => [$x1, $x2, $y0, $n, $drop]) {
        for ($i = 0; $i < $n; $i++) {
            $q = $f + (int) floor($P * ig_rain_hash($i, 851 + $k)); $life = $q % $P; $gen = intdiv($q, $P) % intdiv($T, $P);
            $t = $life / $P;
            $x = $x1 + ($x2 - $x1) * ig_rain_hash($gen * 131 + $i, 861 + $k) + (60 + 210 * $g) * $t;
            $y = $y0 - 10 * $g * sin(M_PI * $t) * ig_rain_hash($i, 871) + 26 * $drop * $t * $t;
            $a = round($g * (1 - $t) * 8) / 10;
            if ($a > 0.05) ig_xmas_put($im, ig_xmas_glow(0xEAF0FF, 1.5 + 1.0 * ($i % 3), 0.6, min(1.0, $a), 1.0), $x, $y);
        }
    }
}

// Footprints: where the walkers have been along the sidewalk, each print there from the moment the foot
// comes down and filling in with snow afterwards.
function ig_xmas_prints($im, $sec, $len) {
    $from = 1130; $stand = 712; $v = 72; $slow = 60;                                  // as in ig_mqd_walker()
    $Tb = 2 * $slow / $v; $tA = ($from - $stand - $slow) / $v;
    foreach (IG_XMAS_PARTIES as [$start, $mirror, $people]) foreach ($people as $p => [$look, $h, $gap, $lane]) {
        $w = $h / 112;
        for ($i = 0, $x = $from - 30 - 7 * $p; $x >= $stand - 4; $x -= 20 * $w, $i++) {   // $x is where the first of them would be
            $left = $stand + $slow - $x;                                              // how far into the slowing-down
            $t = $left <= 0 ? ($from - $x) / $v : $tA + $Tb * (1 - sqrt(max(0.0, 1 - $left / $slow)));
            $age = fmod($sec - $start - $t - 0.25 + 2 * $len, $len);                         // (the last party's are still filling in as the loop comes round)
            if ($age > 20) continue;
            $a = 0.55 * min(1.0, 2 * (1 - $age / 20));
            $px = $x + $gap + ($p > 0 && $left > 0 ? 25 * $left / $slow : 0); if ($mirror) $px = 1074 - $px; $y = 1298 + $lane + 3 * ($i % 2);
            imagefilledellipse($im, (int) $px, $y, (int) round(11 * $w), 3, (int) round(127 * (1 - $a)) << 24 | 0x3B4878);
            imageline($im, (int) ($px - 5 * $w), $y + 2, (int) ($px + 5 * $w), $y + 2, (int) round(127 * (1 - 0.5 * $a)) << 24 | 0xFFFFFF);
        }
    }
}

// A Christmas tree lying on a car roof, $len long, its trunk to the right, tied down twice. Cached.
function ig_xmas_roof_tree($len) {
    static $S = null;
    if ($S) return $S;
    $k = 3; $H = 62; $W = $len + 20;
    $B = imagecreatetruecolor($W * $k, $H * $k); imagesavealpha($B, true); imagealphablending($B, false);
    imagefill($B, 0, 0, imagecolorallocatealpha($B, 0, 0, 0, 127)); imagealphablending($B, true);
    $mid = 34;
    imagefilledrectangle($B, ($len - 14) * $k, ($mid - 1) * $k, ($len + 10) * $k, ($mid + 6) * $k, 0x5A3E28);
    imagefilledellipse($B, ($len + 10) * $k, (int) (($mid + 2.5) * $k), 5 * $k, 8 * $k, 0xC79C6A);
    imagesetthickness($B, 2 * $k);
    for ($i = 0; $i < 900; $i++) {                                                    // the boughs, swept back towards the tip
        $q = $i / 900; $x = $len - 8 - ($len - 16) * (1 - $q);                        // from the tip to the butt
        $half = 3 + 21 * pow($q, 0.75);
        $v = 2 * ig_rain_hash($i, 881) - 1; $l = 7 + 9 * $q;
        $y = $mid + $v * $half * ($v > 0 ? 0.72 : 1);
        $col = [0x16381F, 0x1F4A2A, 0x2A5F37, 0x122E1A][$i % 4];
        imageline($B, (int) ($x * $k), (int) ($y * $k), (int) (($x - $l) * $k), (int) (($y + 5 * $v) * $k), $col);
        if ($v < -0.72 && $i % 2 === 0) imageline($B, (int) (($x - 2) * $k), (int) (($y - 1.5) * $k), (int) (($x - 0.7 * $l) * $k), (int) (($y + 3.5 * $v - 1) * $k), 0xC9D6EE);   // snow on top
    }
    imagesetthickness($B, (int) (1.4 * $k));
    foreach ([0.45, 0.8] as $q) {
        $x = $len * $q; $half = 5 + 21 * pow($q, 0.75);
        imagearc($B, (int) ($x * $k), $mid * $k, 9 * $k, (int) (2 * $half * $k), 90, 270, 0xD9CBA6);
    }
    $S = imagecreatetruecolor($W, $H); imagesavealpha($S, true); imagealphablending($S, false);
    imagecopyresampled($S, $B, 0, 0, 0, 0, $W, $H, $W * $k, $H * $k);
    imagedestroy($B);
    return $S;
}

// One of the night's cars (IG_XMAS_CARS): darkened, its lamps lit, the beam ahead of it in the
// snow, powder thrown up behind the wheels, snow on its roof; the wagon has a tree up there instead.
function ig_xmas_car($im, $sec, $car) {
    [$start, $L, $model] = $car; $v = IG_MQD_CAR_SPEED; $road = IG_MQD_ROAD;
    for ($e = $start + 0.05; $e < $start + (1080 + $L) / $v; $e += 0.05) {            // the powder, left where it was thrown
        $age = $sec - $e;
        if ($age < 0 || $age > 0.8) continue;
        $q = $age / 0.8; $j = (int) round($e * 20);
        $px = -$L + $v * ($e - $start) + 40 + 50 * $q * ig_rain_hash($j, 891); $py = $road - 12 - 34 * ig_rain_hash($j, 892) * sin(M_PI * min(1.0, 0.25 + 0.75 * $q));
        ig_xmas_put($im, ig_xmas_glow(0xDCE5FA, 9 + (int) (13 * $q), 1, round(0.5 * (1 - $q), 1), 1.4), $px, $py);
    }
    static $beam = null;
    if (!$beam) {                                                                     // the headlights' beam, widening and fading
        $beam = imagecreatetruecolor(330, 110); imagesavealpha($beam, true); imagealphablending($beam, false);
        for ($y = 0; $y < 110; $y++) for ($x = 0; $x < 330; $x++) {
            $q = $x / 330; $hw = 7 + 44 * $q; $d = abs($y - 48 - 16 * $q) / $hw;
            $a = $d >= 1 ? 0.0 : 0.52 * pow(1 - $q, 1.5) * (1 - $d * $d);
            imagesetpixel($beam, $x, $y, (int) round(127 * (1 - $a)) << 24 | 0xFFEFC0);
        }
    }
    $nose = -$L + $v * ($sec - $start) + $L;                                          // the beam comes in ahead of the car
    $bob = (int) round(1.2 * sin(9 * $sec + $start));
    if ($nose > -340 && $nose < 1080) imagecopy($im, $beam, (int) ($nose - 6), $road - 54 - 48 + $bob, 0, 0, 330, 110);
    $x = ig_mqd_car_x($sec, $car);
    if ($x === null) return;
    $spr = ig_mqd_car_sprite(($x + $L) / (0.074 * 370), $L, $model);
    $sw = imagesx($spr); $sh = imagesy($spr);
    for ($yy = 0; $yy < $sh; $yy++) for ($xx = 0; $xx < $sw; $xx++) {
        $c = imagecolorat($spr, $xx, $yy); $a = $c >> 24 & 127;
        if ($a === 127) continue;
        $t = 0.62 - 0.16 * $yy / $sh;                                                 // the marquee's light on its upper half
        imagesetpixel($spr, $xx, $yy, $a << 24 | (int) (($c >> 16 & 255) * $t) << 16 | (int) (($c >> 8 & 255) * $t * 0.98) << 8 | (int) (($c & 255) * min(1.0, $t * 1.22)));
    }
    $oy = $road - (IG_MQD_CAR_H + 2) + $bob;
    imagefilledellipse($im, (int) ($x + $L / 2), $road + 2, $L + 20, 16, 60 << 24);
    if ($model === 'wagon') { $tr = ig_xmas_roof_tree(250); imagecopy($im, $tr, (int) round($x + 0.02 * $L - 14), $oy + 7 - 53, 0, 0, imagesx($tr), imagesy($tr)); }
    imagecopy($im, $spr, (int) round($x) - 4, $oy, 0, 0, $sw, $sh);
    if ($model !== 'wagon') {
        static $cap = null;
        if (!$cap) { $cap = imagecreatetruecolor(130, 20); imagesavealpha($cap, true); imagealphablending($cap, false); imagefill($cap, 0, 0, imagecolorallocatealpha($cap, 0, 0, 0, 127)); ig_xmas_ledge($cap, 4, 124, 14, 9, 3.3); }
        imagecopy($im, $cap, (int) round($x + 0.345 * $L), $oy - 5, 0, 0, 130, 20);
    }
    ig_xmas_put($im, ig_xmas_glow(0xFFF3CE, 30, 4, 0.95, 2.2), $x + 0.985 * $L, $oy + 75);
    ig_xmas_put($im, ig_xmas_glow(0xFF3B2E, 26, 3, 0.85, 2.0), $x + 0.006 * $L, $oy + 76);
}

// The grackle on top of the sign. Snow gathers on its back until it shakes itself (IG_XMAS_SHAKES) and
// the snow flies off; it hunches when the wind gets up, flicks its tail, looks about, and hops round to
// watch the car with the tree go by.
function ig_xmas_grackle($im, $f, $T) {
    [$bx, $by] = IG_XMAS_BIRD; $s = 0.98; $sec = $f / IG_ANIM_FPS; $len = $T / IG_ANIM_FPS;
    $pulse = fn($at, $d) => $sec > $at && $sec < $at + $d ? sin(M_PI * ($sec - $at) / $d) : 0.0;
    $since = $len; foreach (IG_XMAS_SHAKES as $at) $since = min($since, fmod($sec - $at + $len, $len));
    $shake = $since < 1.0 ? sin(M_PI * $since) : 0.0;
    $wag = $shake * [0, 1, -1][$f % 3];
    $lying = $since < 0.5 ? 1 - $since / 0.5 : min(1.0, max(0.0, $since - 1.5) / 17); // how much snow is on it
    if ($since < 0.5) $lying = max(0.0, $lying);
    $turns = [16.6, 19.5, 31.6, 38.3]; $face = 1;                         // round to watch Santa go, and the car with the tree, and then: was that...?
    foreach ($turns as $at) if ($sec >= $at + 0.2) $face = -$face;
    $face = -$face;
    $hop = 0.0; foreach ($turns as $at) $hop += $pulse($at, 0.4);
    $gust = ig_marquee_gust($f, $T);
    $tilt = -0.05 - 0.10 * $gust + 0.20 * $wag; $y = $by - 16 * $hop;
    $flick = 0.0; foreach ([1.4, 10.4, 13.0, 25.4, 29.6, 43.0, 47.2] as $at) $flick += $pulse($at, 0.45) + 0.7 * $pulse($at + 0.5, 0.35);
    $bill = -0.10 * $gust + 0.26 * $pulse(9.0, 3.0) + 0.38 * $pulse(13.4, 3.2) + 0.36 * $pulse(17.0, 2.4) - 0.40 * $pulse(22.8, 2.4) + 0.42 * $pulse(26.6, 2.6) - 0.50 * $pulse(34.8, 3.3) + 0.34 * $pulse(44.6, 2.4) - 0.15 * $wag;
    ig_paper_grackle($im, $bx, $y, $s, $face, ['tilt' => $tilt, 'bill' => $bill, 'tail' => 0.10 - 0.36 * $flick - 0.30 * $hop + 0.30 * $wag, 'open' => 0.0]);
    // the snow on its head and back
    static $along = null;
    if (!$along) {                                                                    // [x, y, size]: over the crown, then down the back, close enough to run together
        $along = [[-27, -61.6, 2.6], [-24.5, -62.6, 3.2], [-22, -62.6, 3.2], [-19.5, -61.4, 2.6]];
        $K = [[-13, -47.5], [-4, -45.5], [6, -40.5], [15, -34], [24, -27]];
        for ($i = 0; $i <= 24; $i++) {
            $q = $i / 24 * 4; $j = min(3, (int) floor($q)); $v = $q - $j;
            $along[] = [$K[$j][0] + ($K[$j + 1][0] - $K[$j][0]) * $v, $K[$j][1] + ($K[$j + 1][1] - $K[$j][1]) * $v, 1.6 + 2.6 * sin(M_PI * ($i + 1.5) / 27) + 0.5 * sin(1.9 * $i)];
        }
    }
    if ($lying > 0.05) foreach ($along as $i => [$px, $py, $r]) {
        if ($i < 4) { $a = $bill; $dx = $px + 14; $dy = $py + 40; [$px, $py] = [-14 + $dx * cos($a) - $dy * sin($a), -40 + $dx * sin($a) + $dy * cos($a)]; }
        $dx = $px; $dy = $py + 26; [$qx, $qy] = [$dx * cos($tilt) - $dy * sin($tilt), -26 + $dx * sin($tilt) + $dy * cos($tilt)];
        $rr = round(4 * $r * $s * pow($lying, 0.6)) / 4;
        if ($rr >= 1) ig_xmas_put($im, ig_xmas_glow(0xEEF3FD, $rr, $rr * 0.65, 1.0, 1.0), $bx + ($face < 0 ? $qx : -$qx) * $s, $y + $qy * $s);
    }
    // and where it goes
    if ($since > 0.1 && $since < 1.7) for ($i = 0; $i < 34; $i++) {
        $t = $since - 0.1 - 0.5 * ig_rain_hash($i, 901); if ($t < 0) continue;
        $a = -M_PI * ig_rain_hash($i, 902); $v = 60 + 110 * ig_rain_hash($i, 903);
        $px = $bx - 24 + 48 * ig_rain_hash($i, 904) + $v * cos($a) * $t; $py = $by - 48 + $v * sin($a) * $t + 170 * $t * $t;
        $al = round(max(0.0, 1 - $t / 1.1), 1);
        if ($al > 0) ig_xmas_put($im, ig_xmas_glow(0xF4F7FF, 2 + $i % 3, 1, $al, 1.0), $px, $py);
    }
}

// Santa, a long way off, going right across the sky: in at the top left, a slow dip over the rooftops,
// up past the moon and away to the right, eight reindeer in harness ahead of him, waving, a trail of
// sparks behind. He goes behind the heading, the branch and the grackle, in front of the clouds.
const IG_XMAS_SANTA = [4.0, 19.0, 0.42];            // when he comes in and when he's gone (s), and his size
function ig_xmas_santa($im, $sec) {
    [$t0, $t1, $z] = IG_XMAS_SANTA;
    if ($sec < $t0 || $sec > $t1 + 2.4) return;
    $x0 = -290 * $z; $v = (1080 + 60 * $z - $x0) / ($t1 - $t0); $sx = $x0 + $v * ($sec - $t0);   // the sleigh's middle
    $py = fn($x) => 50 + 50 * exp(-pow(($x - 600) / 210, 2)) + 24 * exp(-pow(($x - 990) / 170, 2)) + 2 * sin($x / 45);   // the path: the ground under their feet, if there were any
    for ($i = 0; $i < 420; $i++) {                                                    // the sparks, let go along the way, sinking and going out
        $e = $t0 + ($t1 - $t0) * $i / 420; $age = $sec - $e; $life = 0.9 + 1.5 * ig_rain_hash($i, 911);
        if ($age < 0 || $age > $life) continue;
        $x = $x0 + $v * ($e - $t0) - 46 * $z; $q = $age / $life;
        $y = $py($x) + $z * (3 - 26 * ig_rain_hash($i, 912)) + 4 * $age * $age;
        $tw = 0.6 + 0.4 * sin(9 * $sec + 5 * $i);
        ig_xmas_put($im, ig_xmas_glow($i % 3 ? 0xFFD98A : 0xFFFFFF, 1.8 + 0.8 * ($i % 3), 0.7, round((1 - $q) * $tw, 1), 1.2), $x + 5 * $age, $y);
    }
    if ($sec > $t1) return;
    $k = 3; $W = 420; $H = 126; $ox = 66; $oy = 90;                                    // the sprite, the sleigh's middle at ($ox, $oy)
    $L = imagecreatetruecolor($W * $k, $H * $k); imagesavealpha($L, true); imagealphablending($L, false);
    imagefill($L, 0, 0, imagecolorallocatealpha($L, 0, 0, 0, 127)); imagealphablending($L, true);
    $base = $py($sx); $ix = (int) floor($sx - $ox * $z); $iy = (int) floor($base - $oy * $z);
    $fx = ($sx - $ox * $z - $ix) / $z; $fy = ($base - $oy * $z - $iy) / $z;            // the part of a pixel left over, so he glides
    // a frame of reference riding the path $d px ahead of the sleigh, turned to its slope
    $ride = function ($d, $up = 0.0) use ($py, $sx, $base, $k, $ox, $oy, $z, $fx, $fy) {
        $x = $sx + $d * $z; $a = atan2($py($x + 4) - $py($x - 4), 8); $c = cos($a); $s = sin($a); $dy = ($py($x) - $base) / $z - $up;
        return fn($px, $qy) => [(int) round(($ox + $fx + $d + $px * $c - $qy * $s) * $k), (int) round(($oy + $fy + $dy + $px * $s + $qy * $c) * $k)];
    };
    $poly = function ($at, $pts, $col, $smooth = false) use ($L) {
        if ($smooth) $pts = ig_drivein_spline($pts, 6);
        $o = []; foreach ($pts as [$x, $y]) { [$a, $b] = $at($x, $y); $o[] = $a; $o[] = $b; }
        imagefilledpolygon($L, $o, $col);
    };
    $dot = function ($at, $x, $y, $w, $h, $col) use ($L, $k) { [$a, $b] = $at($x, $y); imagefilledellipse($L, $a, $b, (int) round($w * $k), (int) round($h * $k), $col); };
    $limb = function ($at, $x1, $y1, $x2, $y2, $th, $col) use ($L, $k) {
        [$a, $b] = $at($x1, $y1); [$c, $d] = $at($x2, $y2); $w = max(1, (int) round($th * $k));
        imagesetthickness($L, $w); imageline($L, $a, $b, $c, $d, $col); imagesetthickness($L, 1);
        imagefilledellipse($L, $a, $b, $w, $w, $col); imagefilledellipse($L, $c, $d, $w, $w, $col);
    };
    $deer = function ($d, $up, $ph, $far, $lead) use ($ride, $poly, $dot, $limb) {
        $at = $ride($d, $up + 2 * sin($ph)); [$coat, $dark, $horn] = $far ? [0x6E4B33, 0x543824, 0xA58F6C] : [0x9A6B47, 0x6E4A30, 0xDCC79C];
        foreach ([[-9, 0.0, 1], [8, 2.2, 1], [-12, 0.7, 0], [11, 2.9, 0]] as [$lx, $o, $behind]) {   // a gallop: the hind legs together, then the fore
            $a = 0.85 * sin($ph + $o); $kx = $lx + 7 * sin($a); $ky = -14 + 7 * cos($a); $b = $a - 0.5 + 0.5 * cos($ph + $o);
            $limb($at, $lx, -15, $kx, $ky, 3.0, $behind ? $dark : $coat); $limb($at, $kx, $ky, $kx + 8 * sin($b), $ky + 8 * cos($b), 1.9, $behind ? $dark : $coat);
        }
        $poly($at, [[-17, -20], [-13, -26], [0, -25], [12, -27], [17, -22], [13, -15], [0, -13], [-12, -14]], $coat, true);
        $poly($at, [[9, -26], [17, -39], [23, -37], [18, -24], [13, -18]], $coat);
        $dot($at, -17, -23, 6, 4, 0xF1E6D2);
        foreach ([[17, 13], [21, 18]] as [$hx, $tip]) {                                // antlers
            $limb($at, $hx, -41, $hx - 5, -49, 1.3, $horn); $limb($at, $hx - 5, -49, $hx - 2, -56, 1.2, $horn); $limb($at, $hx - 3, -45, $hx + 2, -51, 1.1, $horn);
        }
        $poly($at, [[15, -39], [19, -43], [25, -41], [32, -35], [31, -32], [24, -32], [18, -34]], $coat, true);
        $poly($at, [[16, -40], [11, -43], [17, -37]], $dark);
        $dot($at, 24, -38, 1.8, 1.8, 0x1A120C);
        $dot($at, 31.6, -34, $lead ? 4 : 2.4, $lead ? 4 : 2.4, $lead ? 0xFF3A2A : 0x2A1A12);
        $limb($at, 7, -26, 5, -14, 2.0, 0xB02A2E); $limb($at, 12, -30, 18, -25, 2.2, 0xB02A2E); $dot($at, 16.5, -23, 3, 3, 0xF2C84B);
        return $at(12, -25);
    };
    $gal = 2 * M_PI * 2 * $sec;                                                       // two bounds a second
    $front = []; $places = [84, 136, 188, 240];
    foreach ($places as $i => $d) $deer($d + 9, 6, $gal - 0.9 * $i + 0.5, true, false);
    foreach ($places as $i => $d) $front[] = $deer($d, 0, $gal - 0.9 * $i, false, $i === 3);
    $at = $ride(0, 1.5 * sin($gal - 1.5)); $wave = 0.45 * sin(2 * M_PI * 1.5 * $sec);
    // the runner
    foreach ([[[-44, 8], [34, 8]], [[34, 8], [45, 4]], [[45, 4], [49, -4]], [[49, -4], [45, -9]], [[-24, 8], [-22, -2]], [[20, 8], [19, -2]]] as [$p, $q]) $limb($at, ...[...$p, ...$q, 2.4, 0xE8BE5A]);
    // his sack, and what's sticking out of it
    $poly($at, [[-26, -44], [-17, -47], [-15, -36], [-24, -33]], 0x3F7FEA); $poly($at, [[-38, -41], [-30, -45], [-26, -36], [-34, -32]], 0x37B25C);
    $limb($at, -22, -46, -19.5, -34, 1.4, 0xF6E9C8);
    $poly($at, [[-41, -14], [-43, -28], [-34, -37], [-18, -37], [-11, -26], [-13, -12]], 0x8A6236, true);
    $limb($at, -35, -35, -18, -36, 2.2, 0xB98B54);
    // himself
    $poly($at, [[-11, -10], [-11, -26], [-4, -34], [6, -34], [13, -25], [13, -10]], 0xC8262C, true);
    $limb($at, -10, -17, 13, -17, 3.0, 0x1E1614); $dot($at, 6, -17, 4, 4, 0xF2C84B);
    $limb($at, -4, -31, -13 + 6 * sin($wave), -44 - 2 * cos($wave), 6.0, 0xC8262C); $dot($at, -14 + 8 * sin($wave), -48, 6, 6, 0xF7F3EA); $dot($at, -15 + 10 * sin($wave), -51.5, 5, 5, 0x2A2320);   // waving
    $dot($at, 3, -40, 12, 13, 0xE7B08C);
    $poly($at, [[-3, -40], [4, -39], [10, -40], [12, -33], [6, -26], [-1, -30]], 0xF7F3EA, true);
    $dot($at, 9.5, -40.5, 3, 2.6, 0xDB8C70); $dot($at, 6, -43, 1.6, 1.6, 0x1A120C);
    $poly($at, [[-4, -44], [10, -45], [5, -54], [-3, -56], [-12, -50], [-10, -48], [-3, -51]], 0xC8262C);
    $limb($at, -4, -44.5, 10, -45.5, 3.4, 0xF7F3EA); $dot($at, -12, -48.5, 5, 5, 0xF7F3EA);
    // the sleigh in front of him, its scrollwork, and the reins
    $poly($at, [[-46, -31], [-39, -33], [-33, -20], [-20, -13], [10, -13], [25, -15], [35, -26], [44, -24], [42, -10], [32, 0], [-28, 0], [-41, -10]], 0xA81E26, true);
    $poly($at, [[-40, -14], [-30, -6], [28, -6], [39, -14], [31, -1], [-28, -1]], 0x7E141C);
    foreach ([[-46, -31, -39, -22], [-39, -22, -28, -14], [-28, -14, 22, -13], [22, -13, 34, -25], [34, -25, 43, -24]] as $p) $limb($at, ...[...$p, 1.7, 0xF2C84B]);
    $limb($at, 9, -30, 19, -25, 5.5, 0xB31F26); $dot($at, 21, -24.5, 5, 5, 0x2A2320);
    $h = $at(22, -25); imagesetthickness($L, $k + 1);
    foreach ($front as $p) { imageline($L, $h[0], $h[1], $p[0], $p[1], 0xE8BE5A); $h = $p; }
    imagesetthickness($L, 1);
    $w = (int) round($W * $z); $h = (int) round($H * $z);
    $Z = imagecreatetruecolor($w, $h); imagesavealpha($Z, true); imagealphablending($Z, false);
    imagecopyresampled($Z, $L, 0, 0, 0, 0, $w, $h, $W * $k, $H * $k);
    for ($y = 0; $y < $h; $y++) for ($x = 0; $x < $w; $x++) {                          // the night air between
        $c = imagecolorat($Z, $x, $y); if (($c >> 24 & 127) === 127) continue;
        $m = fn($sh, $to) => (int) ((($c >> $sh) & 255) * 0.84 + $to * 0.16);
        imagesetpixel($Z, $x, $y, ($c >> 24 & 127) << 24 | $m(16, 0x4A) << 16 | $m(8, 0x58) << 8 | $m(0, 0x86));
    }
    imagecopy($im, $Z, $ix, $iy, 0, 0, $w, $h);
    $n = $ride(240, 2 * sin($gal - 2.7))(31.6, -34);                                  // the nose, lit
    ig_xmas_put($im, ig_xmas_glow(0xFF3A2A, 10, 1.4, 0.9, 1.8), $ix + $n[0] / $k * $z, $iy + $n[1] / $k * $z);
    imagedestroy($L); imagedestroy($Z);
}

// People going to the pictures together: a couple, a family, and a surprise. They come up the sidewalk side by side
// and stop at the doors; the first gets the door, as ig_mqd_walker() does, and it's held while the rest
// go in one after another; then it eases shut behind the last of them.
// [start (s), mirrored, [[look (see ig_mqd_person()), height, how far behind the first (px), lane (px), skips?], ...]]
const IG_XMAS_PARTIES = [
    [4.0, false, [[0, 112, 0, 0, false], [1, 107, 31, -2, false]]],
    [17.2, true, [[2, 114, 0, 0, false], [3, 78, 31, 1, true], [4, 107, 58, -2, false], [5, 66, 86, 1, true]]],
    [33.2, false, [[6, 112, 0, 0, false], [7, 102, 38, -2, false], [8, 64, 68, 1, true]]],   // and, his round done, Santa, Mrs. Claus and an elf
];
function ig_xmas_party($im, $sec, array $party) {
    [$start, $mirror, $people] = $party; $t = $sec - $start;
    if ($t < 0 || $t > 19) return;
    $door = 662; $hy = IG_MQD_BOTTOM + 65 + 67; $stand = 712; $from = 1130; $v = 72; $feet = 1303; $slow = 60;   // all as in ig_mqd_walker()
    $Tb = 2 * $slow / $v; $tA = ($from - $stand - $slow) / $v; $tS = $tA + $Tb; $ts = $tS + 0.95;
    $ease = fn($q) => ($q = max(0.0, min(1.0, $q))) * $q * (3 - 2 * $q);
    $in = fn($i) => $ts + 0.9 + 0.85 * $i;                                            // when each is in the doorway
    $open = deg2rad(74) * $ease(($t - $tS - 0.3) / 1.3) * (1 - $ease(($t - $in(count($people) - 1) - 0.45) / 1.5));
    $mx = fn($x) => $mirror ? 1074 - $x : $x;
    $inside = []; $outside = [];
    foreach ($people as $i => [$look, $h, $gap, $lane, $skips]) {
        $back = $i === 0 ? 0 : 25; $st = $stand + $gap + $back;                       // the rest hang back a step, out of the way of the pull
        $A = $in($i); $off = $i === 0 ? $ts : $A - ($gap + $back) / 62 - 0.35;   // where they stop; when they step off again
        $gait = 40 * $h / 112; $reach = 0.0; $lean = 0.0; $hop = 0.0; $hand = [0, 0];
        $facing = 0.5 * ($i === 0 ? $ease(($t - $tS + 0.55) / 0.8) : $ease(($t - $A + 0.6) / 0.7)) + 0.5 * $ease(($t - $A + 0.15) / 0.8);
        if ($t < $off) {
            if ($t < $tA) { $x = $from + $gap - $v * $t; $speed = $v; }
            else { $u = min($t - $tA, $Tb); $x = $stand + $gap + $back * $ease($u / $Tb) + $slow - ($v * $u - $v * $u * $u / (2 * $Tb)); $speed = $v * (1 - $u / $Tb); }
            $phase = ($from + $gap - $x) / $gait * M_PI + 1.1 * $i;
            $stride = $t < $tS ? 0.2 + 0.8 * $speed / $v : 0.2 * (1 - $ease(($t - $tS) / 0.3));
            $y = $feet + $lane; $sc = 1.0;
            if ($i === 0) { $reach = $ease(($t - $tS + 0.3) / 0.6); $lean = -2.5 * $ease(($t - $tS - 0.3) / 0.5); }
            if ($skips) $hop = $t < $tS ? 3.5 * abs(sin($phase / 2)) * $speed / $v : 6 * abs(sin(2 * M_PI * 1.1 * ($t - $tS))) * $ease(($off - $t) / 0.2);   // can't keep still
        } else {
            $K = [[$off, $st, $feet + $lane, 1.0], [$A, $stand - 4, $feet - 11, 0.9], [$A + 0.7, $stand + 12, $feet - 15, 0.85], [$A + 4.0, 905 + 40, $feet - 15, 0.84]];
            if ($i > 0) array_splice($K, 1, 0, [[$A - 0.4, $stand + 5, $feet - 2, 0.98]]);
            $n = count($K) - 1; $j = 0;
            if ($t > $K[$n][0]) continue;
            while ($j < $n - 1 && $t > $K[$j + 1][0]) $j++;
            $hd = $K[$j + 1][0] - $K[$j][0]; $q = ($t - $K[$j][0]) / $hd;
            $tan = fn($m, $d) => $m === 0 ? 0.0 : ($K[min($n, $m + 1)][$d] - $K[$m - 1][$d]) / ($K[min($n, $m + 1)][0] - $K[$m - 1][0]);
            $herm = fn($d) => (2 * $q ** 3 - 3 * $q ** 2 + 1) * $K[$j][$d] + ($q ** 3 - 2 * $q ** 2 + $q) * $hd * $tan($j, $d)
                            + (-2 * $q ** 3 + 3 * $q ** 2) * $K[$j + 1][$d] + ($q ** 3 - $q ** 2) * $hd * $tan($j + 1, $d);
            [$x, $y, $sc] = [$herm(1), $herm(2), $herm(3)];
            $tau = $t - $off;
            $stride = 0.9 * $ease($tau / 0.4) * $sc;
            $phase = ($from - $stand) / $gait * M_PI + 1.1 * $i + $v / $gait * M_PI * ($tau - 0.2 * (1 - $ease($tau / 0.4)));
            if ($i === 0) { $reach = 1 - $ease(($tau + 0.7) / 0.5); $lean = -2.5 * (1 - $ease(($tau + 0.7) / 0.5)); }
            if ($skips) $hop = 3 * abs(sin($phase / 2)) * $ease($tau / 0.4);
        }
        if ($i === 0) {
            $handX = $door + (96 - 14 + 2) * cos($open);
            $reach = min($reach, 1 - $ease(($t - $tS - 1.05) / 0.45)); $hand = [$handX - $x, $hy - $y];
        }
        $fc = $facing <= 0.5 ? 2 * $facing : 2 * (1 - $facing);
        $spr = ig_mqd_person($fc, $phase, $h * $sc, $stride, $reach, $hand, $look, $lean);
        if (($facing > 0.5) !== $mirror) imageflip($spr, IMG_FLIP_HORIZONTAL);
        $at = [$spr, (int) round($mx($x) - imagesx($spr) / 2), (int) round($y - $hop - imagesy($spr) + 2)];
        if ($y > IG_MQD_STREET + 3) $outside[] = [$lane, $at, $x, $y, $h]; else $inside[] = $at;
    }
    // the lobby, whoever's in it by now, and the doors over them
    $dy1 = IG_MQD_BOTTOM + 65; $x0 = $mirror ? 1074 - ($door + 198) : $door; $C = null;
    if ($inside) {
        $C = imagecreatetruecolor(200, 130); imagesavealpha($C, true); imagealphablending($C, false);
        imagefill($C, 0, 0, imagecolorallocatealpha($C, 0, 0, 0, 127)); imagealphablending($C, true);
        foreach ($inside as [$spr, $px, $py]) imagecopy($C, $spr, $px - $x0, $py - $dy1, 0, 0, imagesx($spr), imagesy($spr));
    }
    foreach ([[$door, true, $open], [$door + 102, false, 0.0]] as [$dx, $hinge, $theta])
        ig_mqd_door($im, $mirror ? 1074 - ($dx + 96) : $dx, $mirror ? !$hinge : $hinge, $theta, $C ? [$C, $x0, $dy1] : null);
    usort($outside, fn($a, $b) => $a[0] <=> $b[0]);                                   // the further lane first
    foreach ($outside as [, [$spr, $px, $py], $x, $y, $h]) {
        imagefilledellipse($im, (int) $mx($x), (int) $y + 1, (int) (36 * $h / 112), 7, 88 << 24 | 0x1C2448);
        imagecopy($im, $spr, $px, $py, 0, 0, imagesx($spr), imagesy($spr));
    }
}

// What moves, on top of the page. $u is how far through the loop; a still passes $anim null.
function ig_xmas_overlay($im, $u, $top, $anim) {
    [$sx1, $sx2] = IG_MQD_X; $b = IG_MQD_BAND / 2;
    $T = $anim['frames'] ?? IG_XMAS_LOOP * IG_ANIM_FPS;
    $f = (int) round($u * $T) % $T; $sec = $f / IG_ANIM_FPS;
    ig_xmas_bulbs($im, $sx1 + $b, $top + $b, $sx2 - $b, IG_MQD_BOTTOM - $b, 80, $f);
    [$bx1, $by1, $bx2, $by2] = IG_MQD_BLADE;
    ig_xmas_bulbs($im, $bx1 + $b, $by1 + $b, $bx2 - $b, $by2 - $b, 40, $f);
    ig_mqd_branch($im, ig_marquee_gust($f, $T), $f, $u, IG_XMAS_BRANCH, true);
    ig_xmas_grackle($im, $f, $T);
    ig_xmas_prints($im, $sec, $T / IG_ANIM_FPS);
    if ($anim !== null) foreach (IG_XMAS_PARTIES as $party) ig_xmas_party($im, $sec, $party);
    ig_xmas_garland($im, $f, $T);
    if ($anim !== null) foreach (IG_XMAS_CARS as $car) ig_xmas_car($im, $sec, $car);
    ig_xmas_spindrift($im, $f, $T, $top);
    ig_xmas_snow($im, $f, $T, $top);
}

// ── December's zine: a cool, cloudy day cut out of paper ─────────────────────
// Wednesday: mostly cloudy, calm, a slight chance of showers. Torn-edged paper clouds, halftone-shaded
// underneath, drift across the page on twos like stop-motion, and one of them lets a light shower of
// blue ink strokes down behind the list as it goes over. The Riso drum is blue for the cool weather.
// Everything is a function of $u, how far through the 48-second loop (0..1): each cloud makes one
// crossing, so the loop closes.
const IG_DRIZZLE_POSES = 288;                       // the loop on twos at 12 fps: 6 poses a second
const IG_DRIZZLE_STILL = 0.15;
const IG_DRIZZLE_SPOT  = '2F66CC';
// [width, height, base y, where in its crossing it starts (0..1), seed, rains], back to front
const IG_DRIZZLE_CLOUDS = [[200, 80, 104, 0.18, 1, false], [270, 112, 132, 0.58, 2, false], [330, 132, 178, 0.86, 3, false], [430, 170, 226, 0.30, 4, true]];

// One cut-paper cloud: a flat bottom and a bumpy top, an ink outline, a pale body with halftone dots
// shading the underside, and a second sprite of the same shape in pale blue, as if the blue drum had
// printed a little off. Drawn once at three times the size and brought down. Returns [sprite, pad, shadow].
function ig_drizzle_cloud($w, $h, $seed) {
    static $cache = [];
    $key = "$w:$h:$seed";
    if (isset($cache[$key])) return $cache[$key];
    $k = 3; $pad = 12; $W = $w + 2 * $pad; $H = $h + 2 * $pad;
    $big = imagecreatetruecolor($W * $k, $H * $k); imagesavealpha($big, true); imagealphablending($big, false);
    $clear = imagecolorallocatealpha($big, 0, 0, 0, 127);
    imagefill($big, 0, 0, $clear); imagealphablending($big, true);
    $ink = imagecolorallocate($big, 0x4A, 0x47, 0x42); $body = imagecolorallocate($big, 0xE2, 0xE0, 0xD7); $dot = imagecolorallocate($big, 0x9A, 0x97, 0x8D);
    $base = ($pad + $h) * $k; $line = 2.2 * $k;
    $n = max(5, (int) floor($w / 44)); $circles = [];
    for ($i = 0; $i < $n; $i++) {
        $t = $i / ($n - 1);
        $r = $h * (0.27 + 0.22 * pow(sin(M_PI * $t), 0.7) + 0.10 * ig_rain_hash($i + 5, $seed) * sin(M_PI * $t)) * $k;
        $cx = ($pad + $w * (0.17 + 0.66 * $t) + 5 * (ig_rain_hash($i + 9, $seed) - 0.5)) * $k;
        $circles[] = [$cx, $base - 0.55 * $r, $r];
    }
    $xl = $circles[0][0] - 0.84 * $circles[0][2]; $xr = $circles[$n - 1][0] + 0.84 * $circles[$n - 1][2]; $rectTop = $base - 0.36 * $h * $k;
    foreach ([[$line, $ink], [0, $body]] as [$grow, $col]) {
        foreach ($circles as [$cx, $cy, $r]) imagefilledellipse($big, (int) $cx, (int) $cy, (int) (2 * ($r + $grow)), (int) (2 * ($r + $grow)), $col);
        imagefilledrectangle($big, (int) ($circles[0][0] - $grow), (int) ($rectTop - $grow), (int) ($circles[$n - 1][0] + $grow), (int) $base, $col);
    }
    for ($y = 0; $y < $H; $y += 8) for ($x = 4 * ($y / 8 % 2); $x < $W; $x += 8) {            // the halftone
        $depth = ($y * $k - ($base - 1.2 * $h * $k)) / (1.2 * $h * $k);
        if ($depth < 0.42) continue;
        $px = $x * $k; $py = $y * $k; $in = false;
        foreach ($circles as [$cx, $cy, $r]) if (hypot($px - $cx, $py - $cy) < $r - 5 * $k) { $in = true; break; }
        if (!$in && $px > $xl + 5 * $k && $px < $xr - 5 * $k && $py > $rectTop + 5 * $k) $in = true;
        if ($in && $py < $base - 4 * $k) { $d = (0.8 + 3.4 * pow(min(1.0, $depth), 1.5)) * $k; imagefilledellipse($big, (int) $px, (int) $py, (int) $d, (int) $d, $dot); }
    }
    imagealphablending($big, false); imagefilledrectangle($big, 0, (int) $base, $W * $k, $H * $k, $clear); imagealphablending($big, true);   // flat bottom
    imagefilledrectangle($big, (int) ($xl - $line), (int) $base, (int) ($xr + $line), (int) ($base + $line), $ink);
    $sp = imagecreatetruecolor($W, $H); imagesavealpha($sp, true); imagealphablending($sp, false);
    imagefill($sp, 0, 0, imagecolorallocatealpha($sp, 0, 0, 0, 127));
    imagecopyresampled($sp, $big, 0, 0, 0, 0, $W, $H, $W * $k, $H * $k);
    imagedestroy($big);
    $sh = imagecreatetruecolor($W * $k, $H * $k); imagesavealpha($sh, true); imagealphablending($sh, false);
    imagefill($sh, 0, 0, $clear = imagecolorallocatealpha($sh, 0, 0, 0, 127));
    $blue = imagecolorallocatealpha($sh, 0x2F, 0x66, 0xCC, 127 - (int) round(127 * 0.30));
    [$ox, $oy] = [7 * $k, 6 * $k];
    foreach ($circles as [$cx, $cy, $r]) imagefilledellipse($sh, (int) ($cx + $ox), (int) ($cy + $oy), (int) (2 * $r), (int) (2 * $r), $blue);
    imagefilledrectangle($sh, (int) ($circles[0][0] + $ox), (int) ($rectTop + $oy), (int) ($circles[$n - 1][0] + $ox), (int) ($base + $oy), $blue);
    imagefilledrectangle($sh, 0, (int) ($base + $oy + 1), $W * $k, $H * $k, $clear);
    $shadow = imagecreatetruecolor($W, $H); imagesavealpha($shadow, true); imagealphablending($shadow, false);
    imagefill($shadow, 0, 0, imagecolorallocatealpha($shadow, 0, 0, 0, 127));
    imagecopyresampled($shadow, $sh, 0, 0, 0, 0, $W, $H, $W * $k, $H * $k);
    imagedestroy($sh);
    return $cache[$key] = [$sp, $pad, $shadow];
}

// Where cloud $spec is at $u: its pose (k), left edge, centre and flat bottom, with the nudge from
// one pose to the next that makes it look moved by hand.
function ig_drizzle_cloud_at(array $spec, $u) {
    [$w, $h, $base, $phase, $seed] = $spec;
    $k = (int) floor(fmod($u + 1.0, 1.0) * IG_DRIZZLE_POSES); $uq = $k / IG_DRIZZLE_POSES;
    $c = fmod($uq + $phase, 1.0);
    $jx = (int) round(2 * (ig_rain_hash($k, $seed * 3 + 1) - 0.5)); $jy = (int) round(2 * (ig_rain_hash($k, $seed * 3 + 2) - 0.5));
    $x = (int) round(-$w + $c * (1080 + $w)) + $jx;
    $y = (int) round($base + 5 * sin(2 * M_PI * (2 * $uq + 0.37 * $seed))) + $jy;
    return ['k' => $k, 'c' => $c, 'x' => $x, 'cx' => $x + $w / 2, 'base' => $y];
}

// Cloud $spec with its left edge at $left and its flat bottom at $base, the blue shadow first.
function ig_drizzle_cloud_put($im, array $spec, $left, $base) {
    [$sp, $pad, $shadow] = ig_drizzle_cloud($spec[0], $spec[1], $spec[4]);
    imagecopy($im, $shadow, $left - $pad, $base - $spec[1] - $pad, 0, 0, imagesx($shadow), imagesy($shadow));
    imagecopy($im, $sp, $left - $pad, $base - $spec[1] - $pad, 0, 0, imagesx($sp), imagesy($sp));
}

function ig_drizzle_clouds($im, $u) {
    foreach (IG_DRIZZLE_CLOUDS as $spec) {
        $at = ig_drizzle_cloud_at($spec, $u);
        ig_drizzle_cloud_put($im, $spec, $at['x'], $at['base']);
    }
}

// Flecks of toner and dust, as on a photocopy: a few dozen specks and hairs over the page, a fraction
// of them dropping out and coming back from one pose to the next so that the paper seems to boil a
// little. They go down first, so the lettering goes over them.
function ig_drizzle_flecks($im, $k, $animated = true) {
    for ($i = 0; $i < 64; $i++) {
        if ($animated && ig_rain_hash($k * 7 + $i, 21) > 0.78) continue;
        $x = 12 + 1056 * ig_rain_hash($i, 11) + ($animated ? 2.4 * (ig_rain_hash($k, $i) - 0.5) : 0);
        $y = 30 + 1300 * ig_rain_hash($i, 12) + ($animated ? 2.4 * (ig_rain_hash($k, $i + 90) - 0.5) : 0);
        $a = 0.28 + 0.38 * ig_rain_hash($i, 13);
        $col = imagecolorallocatealpha($im, 0x2A, 0x28, 0x24, 127 - (int) round(127 * $a));
        if ($i % 8 === 0) {                                                         // a hair
            $len = 9 + 14 * ig_rain_hash($i, 14); $ang = 6.28 * ig_rain_hash($i, 15);
            imageline($im, (int) $x, (int) $y, (int) ($x + $len * cos($ang)), (int) ($y + $len * sin($ang) * 0.5), $col);
        } else {
            $d = 1.6 + 2.2 * pow(ig_rain_hash($i, 16), 2);
            imagefilledellipse($im, (int) round($x), (int) round($y), (int) round($d * (0.8 + 0.5 * ig_rain_hash($i, 17))), (int) round($d), $col);
        }
    }
}

// Where the shower lands, little blue rings that open and fade on the page's lower margin, each
// lasting seven poses, laid down only while it is raining.
function ig_drizzle_rings($im, $u) {
    $K = IG_DRIZZLE_POSES; $k = (int) floor(fmod($u + 1.0, 1.0) * $K);
    for ($j = 0; $j < 96; $j++) {
        $t0 = (int) floor($j * $K / 96 + 3 * ig_rain_hash($j, 31));
        $age = ($k - $t0 + $K) % $K;
        if ($age >= 7) continue;
        $u0 = $t0 / $K;
        if (ig_rain_hash($j, 32) > ig_drizzle_strength($u0)) continue;
        $at = ig_drizzle_cloud_at(IG_DRIZZLE_CLOUDS[3], $u0);
        $y = 1212 + 124 * ig_rain_hash($j, 33);
        $x = $at['cx'] + (ig_rain_hash($j, 34) - 0.5) * (IG_DRIZZLE_CLOUDS[3][0] - 70) - 0.07 * ($y - $at['base']);
        $r = 2.5 + 2.9 * $age;
        $col = imagecolorallocatealpha($im, 0x2F, 0x66, 0xCC, 127 - (int) round(127 * 0.72 * (1 - $age / 7)));
        imageellipse($im, (int) round($x), (int) round($y), (int) round(2 * $r), (int) round(0.7 * $r), $col);
        if ($age < 3) imagefilledellipse($im, (int) round($x), (int) round($y), 3, 3, $col);
    }
}

// The shower: short strokes of blue ink under the raining cloud, a new set drawn every pose, each
// one lower than its last, trailing a little behind the cloud as it moves. $strength (0..1) is how
// much of it there is; $wrap how far down the strokes fall before they start again from the cloud.
function ig_drizzle_rain($im, $u, $strength, $wrap = 1152, $limit = 1346, $at = null) {
    if ($strength <= 0.02) return;
    $spec = IG_DRIZZLE_CLOUDS[3]; $at = $at ?? ig_drizzle_cloud_at($spec, $u);
    $span = $spec[0] - 70; $slant = 0.07;
    imagesetthickness($im, 2);
    for ($i = 0; $i < 84; $i++) {
        if (ig_rain_hash($i, 2) > $strength) continue;
        $fall = fmod($at['k'] * 72 + ig_rain_hash($i, 3) * $wrap, $wrap);
        $y = $at['base'] + 10 + $fall;
        if ($y > $limit) continue;
        $len = 20 + 18 * ig_rain_hash($i, 4);
        $x = $at['cx'] + (ig_rain_hash($i, 8) - 0.5) * $span + 5 * (ig_rain_hash($i, 6) - 0.5) - $slant * ($y - $at['base']) + 2 * (ig_rain_hash($at['k'] + $i, 7) - 0.5);
        $col = imagecolorallocatealpha($im, 0x2F, 0x66, 0xCC, 127 - (int) round(127 * (0.42 + 0.30 * ig_rain_hash($i, 5))));
        imageline($im, (int) round($x), (int) round($y), (int) round($x - $slant * $len), (int) round(min($limit + 3, $y + $len)), $col);
    }
    imagesetthickness($im, 1);
}

// How much it is raining at $u: the raining cloud is over the page in the middle of its crossing.
function ig_drizzle_strength($u) {
    $a = ig_drizzle_cloud_at(IG_DRIZZLE_CLOUDS[3], $u)['c'];
    return ig_rain_smooth(($a - 0.27) / 0.10) * (1 - ig_rain_smooth(($a - 0.66) / 0.10));
}

function ig_build_list_page_zine_drizzle(array $films, $date, $moreCount = 0, $anim = null) {
    $w = 1080; $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);
    $paper   = ig_hex($im, '#EDEBE3');
    $spot    = ig_hex($im, '#' . IG_DRIZZLE_SPOT);
    $ink     = ig_hex($im, '#161513');
    $muted   = ig_hex($im, '#7F7C73');
    $divider = ig_hex($im, '#C3BFB1');
    $stripe  = ig_hex($im, '#E4E2D8');
    $placeholder = ig_hex($im, '#DFDDD2');
    imagefill($im, 0, 0, $paper);

    $u  = $anim !== null ? ($anim['frame'] % $anim['frames']) / $anim['frames'] : IG_DRIZZLE_STILL;
    $zf = $anim !== null ? $anim['frame'] % IG_ANIM_FRAMES : null;
    $margin = 80;

    // the rows' geometry first, so that their stripes can go down before the weather
    $geo = ig_list_row_geometry(min(count($films), 10));
    $rows = array_slice($films, 0, 10); $extra = count($films) - count($rows);
    $rowY0 = 180 + 66 + 50 + 40; $rowHeight = $geo['rowHeight'];
    foreach ($rows as $i => $film) if ($i % 2 === 1) imagefilledrectangle($im, $margin, $rowY0 + $i * $rowHeight - 15, $w - $margin, $rowY0 + ($i + 1) * $rowHeight - 15, $stripe);

    ig_drizzle_flecks($im, (int) floor($u * IG_DRIZZLE_POSES));
    ig_drizzle_clouds($im, $u);
    ig_drizzle_rain($im, $u, ig_drizzle_strength($u));
    ig_drizzle_rings($im, $u);
    imagefilledrectangle($im, 0, 0, $w, 20, $ink);

    $chipBox = imagettfbbox(20, 0, IG_FONT_BODY, 'CINEMA TEXAS'); $chipW = $chipBox[2] - $chipBox[0];
    imagefilledrectangle($im, $margin, 70, $margin + $chipW + 48, 114, $spot);
    imagettftext($im, 20, 0, $margin + 24, 100, $paper, IG_FONT_BODY, 'CINEMA TEXAS');
    ig_zine_ransom($im, $margin, 174, 'TODAY IN AUSTIN', 30, 21, $zf, 1.0, IG_DRIZZLE_SPOT);
    ig_cold_halo($im, 50, $margin, 246, IG_FONT_ZINE_TITLE, date('l, F j', $date), $paper, 5);      // cut out of the paper, so a cloud's edge does not run through it
    imagettftext($im, 50, 0, $margin, 246, $ink, IG_FONT_ZINE_TITLE, date('l, F j', $date));
    ig_torn_line($im, $margin, $w - $margin, 296, $divider);

    $thumbW = $geo['thumbW']; $thumbH = $geo['thumbH'];
    $textX = $margin + $thumbW + 28; $textMaxWidth = $w - $margin - $textX;
    $say = function ($size, $x, $y, $col, $font, $text, $bg) use ($im) {          // lettering with a margin of paper round it, so the rain stops short of it
        ig_cold_halo($im, $size, $x, $y, $font, $text, $bg, 3);
        imagettftext($im, $size, 0, $x, $y, $col, $font, $text);
    };
    $y = $rowY0; $lastIndex = count($rows) - 1;
    foreach ($rows as $i => $film) {
        $rowBg = $i % 2 === 1 ? $stripe : $paper;
        $thumb = ig_fetch_thumb($film['poster'], $thumbW, $thumbH);
        if ($thumb) { imagecopy($im, $thumb, $margin, $y, 0, 0, $thumbW, $thumbH); imagedestroy($thumb); }
        else {
            imagefilledrectangle($im, $margin, $y, $margin + $thumbW, $y + $thumbH, $placeholder);
            $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
            $initSize = max(20, (int) round($geo['titleSize'] * 1.1));
            $ibox = imagettfbbox($initSize, 0, IG_FONT_ZINE_TITLE, $initial);
            imagettftext($im, $initSize, 0, (int) ($margin + ($thumbW - ($ibox[2] - $ibox[0])) / 2), $y + (int) ($thumbH / 2) + (int) round($initSize / 3), $muted, IG_FONT_ZINE_TITLE, $initial);
        }
        $title = ig_fit_text(mb_strtoupper($film['title']), IG_FONT_ZINE_TITLE, $geo['titleSize'], $textMaxWidth - ig_print_tag_reserve($film, $geo['titleSize']));
        $say($geo['titleSize'], $textX, $y + $geo['titleOffsetY'], $ink, IG_FONT_ZINE_TITLE, $title, $rowBg);
        ig_format_tag_title($im, $film, $textX, $y + $geo['titleOffsetY'], $geo['titleSize'], $title, IG_FONT_ZINE_TITLE);
        $row = ig_row_text($film, $geo['metaSize'], $textX, ig_row_title_end($film, $geo['titleSize'], IG_FONT_ZINE_TITLE, $title, $textX), $textMaxWidth);
        ig_row_draw($im, $row, $geo['metaSize'], $y + $geo['titleOffsetY'], $y + $geo['metaOffsetY'], $muted, $spot,
            fn($sz, $x, $yy, $c, $f, $t) => $say($sz, $x, $yy, $c, $f, $t, $rowBg));
        $y += $rowHeight;
        if ($i < $lastIndex) ig_torn_line($im, $margin, $w - $margin, $y - 15, $divider);
    }

    $footerY = $h - 60;
    $totalMore = $extra + $moreCount;
    if ($totalMore > 0) {
        $label = "+{$totalMore} MORE";
        $textY = $y + (int) round(($footerY - 30 - $y) / 2) + 8;
        $say(28, $margin, $textY, $spot, IG_FONT_BODY, $label, $paper);
        if ($moreCount > 0) {
            $box = imagettfbbox(28, 0, IG_FONT_BODY, $label);
            $ax = $margin + ($box[2] - $box[0]) + 22;
            ig_draw_arrow($im, $ax, $textY - 12, $ax + 34, $spot);
        }
    }
    $say(22, $margin, $footerY, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net', $paper);
    return $im;
}

// December's zine spotlight, laid out like Paper's: the title leading, the whole poster taped down
// with a blue ink misregistration behind it, the times and place beside it, the synopsis at the foot.
// Behind it a couple of the same paper clouds in the top corner, with a few strokes of drizzle
// under the bigger.
function ig_build_feature_page_zine_drizzle(array $film, $date) {
    $w = 1080; $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);
    $paper   = ig_hex($im, '#EDEBE3');
    $spot    = ig_hex($im, '#' . IG_DRIZZLE_SPOT);
    $ink     = ig_hex($im, '#161513');
    $muted   = ig_hex($im, '#7F7C73');
    $divider = ig_hex($im, '#C3BFB1');
    $placeholder = ig_hex($im, '#DFDDD2');
    imagefill($im, 0, 0, $paper);

    // two clouds in the clear corner at the top right, set a little differently for each film, and a
    // few strokes of drizzle just under the bigger one
    $seed = crc32((string) $film['title']);
    $shift = (int) round(40 * (($seed % 997) / 997));
    ig_drizzle_flecks($im, $seed % IG_DRIZZLE_POSES, false);
    foreach ([[IG_DRIZZLE_CLOUDS[1], 400 + $shift, 84], [IG_DRIZZLE_CLOUDS[3], 640 + $shift, 192]] as [$spec, $left, $base]) ig_drizzle_cloud_put($im, $spec, $left, $base);
    ig_drizzle_rain($im, 0, 0.5, 40, 236, ['k' => $seed % IG_DRIZZLE_POSES, 'cx' => 640 + $shift + 215, 'base' => 192]);
    imagefilledrectangle($im, 0, 0, $w, 20, $ink);

    $margin = 80;
    $maxW = $w - $margin * 2;
    $width = function ($text, $font, $size) { $b = imagettfbbox($size, 0, $font, $text); return $b[2] - $b[0]; };

    $chipW = $width('CINEMA TEXAS', IG_FONT_BODY, 20);
    imagefilledrectangle($im, $margin, 60, $margin + $chipW + 48, 104, $spot);
    imagettftext($im, 20, 0, $margin + 24, 90, $paper, IG_FONT_BODY, 'CINEMA TEXAS');
    ig_zine_ransom($im, $margin, 150, 'TODAY IN AUSTIN', 26, 21, null, 1.0, IG_DRIZZLE_SPOT);
    imagettftext($im, 22, 0, $margin, 190, $muted, IG_FONT_BODY, date('l, F j', $date));

    $titleFit = ig_fit_title_wrapped(mb_strtoupper($film['title']), IG_FONT_ZINE_TITLE, 54, $maxW - ig_print_tag_reserve($film, 54), 2, 76, 36);
    $y = 232 + (int) round($titleFit['size'] * 1.05);
    foreach ($titleFit['lines'] as $i => $line) {
        if ($i > 0) $y += $titleFit['lineHeight'];
        imagettftext($im, $titleFit['size'], 0, $margin, $y, $ink, IG_FONT_ZINE_TITLE, $line);
        if ($i === count($titleFit['lines']) - 1) ig_format_tag_title($im, $film, $margin, $y, $titleFit['size'], $line, IG_FONT_ZINE_TITLE, 'top');
    }

    $director = !empty($film['director']) ? 'Directed by ' . $film['director'] : '';
    $facts = [];
    if (!empty($film['year']))    $facts[] = $film['year'];
    if (!empty($film['runtime'])) $facts[] = round($film['runtime']) . ' min';
    if (!empty($film['genres']))  $facts[] = $film['genres'];
    $factLine = implode('   ·   ', $facts);
    $one = implode('   ·   ', array_filter([$director, $factLine]));
    $metaLines = [];
    if ($one !== '') $metaLines = $width($one, IG_FONT_BODY, 24) <= $maxW ? [$one] : array_values(array_filter([$director, $factLine]));
    $y += 18;
    foreach ($metaLines as $line) {
        $y += 38;
        imagettftext($im, 24, 0, $margin, $y, $muted, IG_FONT_BODY, ig_fit_text($line, IG_FONT_BODY, 24, $maxW));
    }
    $y += 26;
    ig_torn_line($im, $margin, $w - $margin, $y, $divider);
    $top = $y + 40;

    $synSize = 24; $synStep = 38; $synLast = 1168;
    $syn = !empty($film['overview']) ? ig_wrap_lines($film['overview'], IG_FONT_BODY, $synSize, $maxW, 5) : [];
    $synFirst = $syn ? $synLast - (count($syn) - 1) * $synStep : $synLast + 50;
    $synRule = $synFirst - 54;
    $room = $synRule - 32 - $top;

    $url     = ig_hero_url($film['poster'] ?? null);
    $wide    = ig_paper_poster_aspect($url) > 1.15;
    $times   = array_values(array_filter($film['timestamps'] ?? [$film['timestamp'] ?? null]));
    $label   = strtoupper(date('D · M j', $date));
    $venue   = (string) ($film['venue'] ?? '');
    $where   = (string) ($film['location'] ?? '');
    $billing = (string) ($film['billing'] ?? '');

    $column = function ($x, $cw, $cy, $dry = false) use ($im, $times, $label, $venue, $where, $billing, $spot, $ink, $muted) {
        $put = function ($size, $px, $py, $col, $font, $text) use ($im, $dry) { if (!$dry) imagettftext($im, $size, 0, $px, $py, $col, $font, $text); };
        $cy += 24;
        $put(21, $x, $cy, $muted, IG_FONT_BODY, $label);
        $n = count($times);
        $two = $n > 5;
        $size = $two ? 28 : ($n > 3 ? 36 : 46);
        $step = (int) round($size * 1.5);
        $cy += 8;
        foreach ($times as $i => $ts) {
            if (!$two || $i % 2 === 0) $cy += $step;
            $put($size, $x + ($two && $i % 2 ? (int) ($cw / 2) : 0), $cy, $spot, IG_FONT_ZINE_TITLE, date('g:i A', $ts));
        }
        $cy += 14;
        if ($venue !== '') foreach (ig_wrap_lines($venue, IG_FONT_BODY, 26, $cw, 3) as $ln) { $cy += 40; $put(26, $x, $cy, $spot, IG_FONT_BODY, $ln); }
        if ($where !== '') foreach (ig_wrap_lines($where, IG_FONT_BODY, 21, $cw, 2) as $ln) { $cy += 34; $put(21, $x, $cy, $muted, IG_FONT_BODY, $ln); }
        if ($billing !== '') { $cy += 6; foreach (ig_wrap_lines($billing, IG_FONT_BODY, 20, $cw, 3) as $ln) { $cy += 32; $put(20, $x, $cy, $ink, IG_FONT_BODY, $ln); } }
        return $cy;
    };

    // The picture: taped down, with the blue drum printed a little off behind it.
    $picture = function ($px, $py, $pw, $ph, $fit) use ($im, $film, $placeholder, $muted, $spot, $ink, $width) {
        $solid = !$fit || ig_paper_opaque($fit[0]);
        if ($solid) imagefilledrectangle($im, $px + 10, $py + 10, $px + $pw + 10, $py + $ph + 10, $spot);
        if ($fit) { imagecopy($im, $fit[0], $px, $py, 0, 0, $pw, $ph); imagedestroy($fit[0]); }
        else {
            imagefilledrectangle($im, $px, $py, $px + $pw, $py + $ph, $placeholder);
            $c = mb_strtoupper(mb_substr($film['title'], 0, 1));
            imagettftext($im, 110, 0, (int) ($px + ($pw - $width($c, IG_FONT_ZINE_TITLE, 110)) / 2), (int) ($py + $ph / 2 + 40), $muted, IG_FONT_ZINE_TITLE, $c);
        }
        if ($solid) { imagesetthickness($im, 2); imagerectangle($im, $px - 1, $py - 1, $px + $pw + 1, $py + $ph + 1, $ink); imagesetthickness($im, 1); }
        ig_zine_tape($im, $px + 8, $py + 6, 76, 26, -32);
        ig_zine_tape($im, $px + $pw - 6, $py + $ph - 4, 76, 26, -28);
    };

    $bottom = $top;
    if (!$wide) {
        $maxH = max(300, min(640, $room));
        $fit = ig_paper_poster_fit($url, 430, $maxH);
        [$pw, $ph] = $fit ? [$fit[1], $fit[2]] : [(int) round($maxH * 2 / 3), $maxH];
        $picture($margin + 6, $top, $pw, $ph, $fit);
        $cx = $margin + $pw + 56;
        $bottom = max($top + $ph, $column($cx, $w - $margin - $cx, $top - 6));
    } else {
        $tall = $column(0, 400, 0, true);
        $fit = ig_paper_poster_fit($url, $maxW - 16, max(240, min(500, $room - $tall - 20)));
        [$pw, $ph] = $fit ? [$fit[1], $fit[2]] : [$maxW - 16, 320];
        $picture($margin + (int) (($maxW - $pw) / 2) - 4, $top, $pw, $ph, $fit);
        $bottom = $column($margin, 520, $top + $ph + 24);
    }

    if ($syn) {
        $r = min($synRule, $bottom + 34);
        ig_torn_line($im, $margin, $w - $margin, $r, $divider);
        $sy = $r + 54;
        foreach ($syn as $line) {
            imagettftext($im, $synSize, 0, $margin, $sy, $ink, IG_FONT_BODY, $line);
            $sy += $synStep;
        }
    }

    imagettftext($im, 22, 0, $margin, $h - 60, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');
    return $im;
}

// A photocopied zine flyer: cream stock, near-black ink, one loud spot
// color standing in for a Risograph's single ink drum, torn-paper dividers
// instead of ruled lines, and a typewriter face for titles. Posters stay
// full color rather than duotoned (an earlier pass tinted them the way a
// real Riso print physically has to — it can't lay down full-color
// photography — but posters are meant to read at a glance, and the wash
// worked against that). Row geometry matches paper/marquee.
function ig_build_list_page_zine(array $films, $date, $moreCount = 0, $anim = null) {
    if (ig_december($date)) return ig_build_list_page_zine_drizzle($films, $date, $moreCount, $anim);
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    // November swaps the Risograph's ink drum from pink to a burnt orange and warms the
    // stock; the variable keeps its $pink name, as the page's one loud colour.
    $nov         = ig_november($date);
    $paper       = ig_hex($im, $nov ? '#F3E9D6' : '#F0EEE4');
    $pink        = ig_hex($im, $nov ? '#E5591B' : '#FF3D8A');
    $ink         = ig_hex($im, '#161513');
    $muted       = ig_hex($im, $nov ? '#8A7F68' : '#8A8578');
    $divider     = ig_hex($im, $nov ? '#CDBF9F' : '#C9C2AF');
    $placeholder = ig_hex($im, $nov ? '#E8DCC4' : '#E3DDD0');
    $stripe      = ig_hex($im, $nov ? '#EBE0CB' : '#E8E4D6');

    imagefill($im, 0, 0, $paper);

    // A thick masthead bar rather than a thin brand rule, and the wordmark
    // as a flat rectangular stamp rather than a rounded pill — the DIY,
    // cut-and-taped feel a smooth pill wouldn't carry.
    imagefilledrectangle($im, 0, 0, $w, 20, $ink);

    $margin = 80;

    $chipText = 'CINEMA TEXAS';
    $chipBox  = imagettfbbox(20, 0, IG_FONT_BODY, $chipText);
    $chipW    = $chipBox[2] - $chipBox[0];
    imagefilledrectangle($im, $margin, 70, $margin + $chipW + 48, 114, $pink);
    imagettftext($im, 20, 0, $margin + 24, 100, $ink, IG_FONT_BODY, $chipText);

    // October: "Today in Austin" as a ransom note, and blood running down
    // from the masthead bar (short runs over the chip and the headline, long
    // ones to the right of them).
    //
    // Animated (one 8s loop, on twos like stop-motion): the ransom tiles are
    // re-posed every other frame, each blood run swells and lets a bead go that
    // falls down the right of the page, and a poster wobbles on its tape —
    // until, two-thirds through each 8s cycle, a gust: the tape peels, the card
    // tears free and sails off to the right with its tape, the next of three
    // posters is slapped on, and the blood leans and the ransom tiles flutter
    // while the wind blows. Three cycles make the video, one gust and one new
    // poster each, and the last hands back the poster the first began with.
    // November keeps the ransom note, the stop-motion and the gusts, but swaps the blood for a
    // string of paper leaves hung from the bar, and the flier for leaves the gust blows across.
    $oct = ig_halloween_season($date); $season = $oct || $nov;
    $zf = null; $zph = null; $zwind = 0.0; $bloodRuns = [];
    $zc = 0;
    if ($anim !== null && $season) { $zf = $anim['frame'] % IG_ANIM_FRAMES; $zph = $zf / IG_ANIM_FRAMES; $zwind = ig_zine_wind($zf); $zc = intdiv($anim['frame'], IG_ANIM_FRAMES) % 3; }
    $y = 180;
    if ($season) {
        ig_zine_ransom($im, $margin, $y - 6, 'TODAY IN AUSTIN', 30, 21, $zf, 1.0 + 1.4 * $zwind, $nov ? 'E5591B' : 'FF3D8A');
        if ($oct) $bloodRuns = ig_zine_blood($im, 0, $w, 20, 5, 700, 38, 78, $zph, $zwind);
        else ig_zine_garland($im, $anim['frame'] ?? null, $anim['frames'] ?? 3 * IG_ANIM_FRAMES, $zwind);
    } else {
        imagettftext($im, 28, 0, $margin, $y, $pink, IG_FONT_BODY, strtoupper('Today in Austin'));
    }
    $y += 66;
    imagettftext($im, 50, 0, $margin, $y, $ink, IG_FONT_ZINE_TITLE, date('l, F j', $date));
    $y += 50;

    ig_torn_line($im, $margin, $w - $margin, $y, $divider);
    $y += 40;

    $geo   = ig_list_row_geometry(min(count($films), 10));
    $thumbW = $geo['thumbW'];
    $thumbH = $geo['thumbH'];
    $textX  = $margin + $thumbW + 28;
    $textMaxWidth = $w - $margin - $textX;

    $rowHeight = $geo['rowHeight'];
    $footerY   = $h - 60;
    $rows      = array_slice($films, 0, 10);
    $extra     = count($films) - count($rows);

    if (empty($films)) {
        imagettftext($im, 28, 0, $margin, $y, $muted, IG_FONT_BODY, 'Nothing scraped for today — check back later.');
    }

    $lastIndex = count($rows) - 1;
    foreach ($rows as $i => $film) {
        if ($i % 2 === 1) {
            imagefilledrectangle($im, $margin, $y - 15, $w - $margin, $y + $rowHeight - 15, $stripe);
        }

        $thumb = ig_fetch_thumb($film['poster'], $thumbW, $thumbH);
        if ($thumb) {
            imagecopy($im, $thumb, $margin, $y, 0, 0, $thumbW, $thumbH);
            imagedestroy($thumb);
        } else {
            imagefilledrectangle($im, $margin, $y, $margin + $thumbW, $y + $thumbH, $placeholder);
            $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
            $initSize = max(20, (int) round($geo['titleSize'] * 1.1));
            $ibox = imagettfbbox($initSize, 0, IG_FONT_ZINE_TITLE, $initial);
            $iw = $ibox[2] - $ibox[0];
            imagettftext($im, $initSize, 0, (int) ($margin + ($thumbW - $iw) / 2), $y + (int) ($thumbH / 2) + (int) round($initSize / 3), $muted, IG_FONT_ZINE_TITLE, $initial);
        }

        $title = ig_fit_text(mb_strtoupper($film['title']), IG_FONT_ZINE_TITLE, $geo['titleSize'], $textMaxWidth - ig_print_tag_reserve($film, $geo['titleSize']));
        imagettftext($im, $geo['titleSize'], 0, $textX, $y + $geo['titleOffsetY'], $ink, IG_FONT_ZINE_TITLE, $title);
        ig_format_tag_title($im, $film, $textX, $y + $geo['titleOffsetY'], $geo['titleSize'], $title, IG_FONT_ZINE_TITLE);

        $row = ig_row_text($film, $geo['metaSize'], $textX, ig_row_title_end($film, $geo['titleSize'], IG_FONT_ZINE_TITLE, $title, $textX), $textMaxWidth);
        ig_row_draw($im, $row, $geo['metaSize'], $y + $geo['titleOffsetY'], $y + $geo['metaOffsetY'], $muted, $pink);

        $y += $rowHeight;
        if ($i < $lastIndex) {
            ig_torn_line($im, $margin, $w - $margin, $y - 15, $divider);
        }
    }

    $totalMore = $extra + $moreCount;
    if ($totalMore > 0) {
        $label = "+{$totalMore} MORE";
        $midY  = $y + (int) round(($footerY - 30 - $y) / 2);
        $textY = $midY + 8;
        imagettftext($im, 28, 0, $margin, $textY, $pink, IG_FONT_BODY, $label);
        if ($moreCount > 0) {
            $box = imagettfbbox(28, 0, IG_FONT_BODY, $label);
            $tw  = $box[2] - $box[0];
            $ax  = $margin + $tw + 22;
            ig_draw_arrow($im, $ax, $textY - 12, $ax + 34, $pink);
        }
    }

    imagettftext($im, 22, 0, $margin, $footerY, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');

    // October: the xerox skull, taped down in the bottom-right corner (small
    // enough to clear the last row of a ten-film page).
    if ($oct) {
        if ($zf === null) ig_zine_skull_card($im, 910, 1252, 0.66, 5.0);
        else {
            ig_zine_flier_anim($im, 910, 1252, 0.66, $zf, $zc);
            ig_zine_whoosh($im, $zf);
            ig_zine_blood_drops($im, $bloodRuns, 20, $zph, 820, $zwind);
        }
    } elseif ($nov && $zf !== null) {
        ig_zine_gust_leaves($im, $zf);
    }

    return $im;
}

// ── Newsprint, Monday: the bats ──────────────────────────────────────────

// The bats of a Monday: a steady, spaced-out flow of small groups — now one, now a pair, now three —
// crossing the page behind the list, each on its own line, heading left or right, bobbing and
// beating their wings. Everything is a function of the frame, so the loop closes, and each group
// starts and ends fully off the card.
function ig_news_bat_flow($im, $w, $anim, $color) {
    // [spawn frame, frames to cross, heading (+1 = left to right), height, sway, tilt, [[behind, down, size, phase], ...]]
    static $groups = [
        [  0,  92, +1,  330, 26, -110, [[0,  0, 20, 0.0]]],
        [ 64,  88, -1,  900, 34,   90, [[0,  0, 18, 0.0], [42,  16, 14, 1.9]]],
        [128,  96, +1,  170, 24,   60, [[0,  0, 20, 0.0]]],
        [192,  90, -1,  620, 36,  -80, [[0,  0, 20, 0.0], [38, -12, 15, 2.4], [74, 10, 13, 4.1]]],
        [272,  88, +1, 1080, 28,  -60, [[0,  0, 19, 0.0], [44,  18, 14, 1.3]]],
        [338,  84, -1,  460, 30,  100, [[0,  0, 18, 0.0]]],
    ];
    $T = $anim['frames']; $f = $anim['frame'] % $T;
    $ft = $f * 12 / $anim['fps'];                              // the frame, in 12-fps frames
    foreach ($groups as $gi => [$s, $life, $dir, $y0, $amp, $tilt, $bats]) {
        $n = ($f - (int) round($s * $T / 384) + $T) % $T;
        $life = (int) round($life * $T / 384);
        if ($n >= $life) continue;
        $u = $n / $life;
        $behind = max(array_column($bats, 0));
        $lead = -70 + ($w + 140 + $behind) * $u;               // the leader's progress across, in px
        $gy = $y0 + $tilt * ($u - 0.5) + $amp * sin(2 * M_PI * (1.3 * $u + 0.37 * $gi));
        foreach ($bats as [$bx, $by, $size, $ph]) {
            $x = $dir > 0 ? $lead - $bx : ($w - $lead) + $bx;
            $y = $gy + $by + 7 * sin(2 * M_PI * (5 * $u + $ph / 6.28));
            ig_bat_silhouette($im, $x, $y, $size, $color, 0.7 * sin($ft * 1.7 + $ph + $gi));
        }
    }
}

// ── December's newsprint: the clear, cool day behind the front ───────────────
// A woodcut sun in the header, the bats pouring across behind the list in one long vein, as they come
// out from under the Congress Avenue bridge, and a few leaves on the wind, all travelling left to
// right. Everything is a function of $u, how far through the 48-second loop (0..1), and closes on
// itself: four gusts, unevenly spaced.

const IG_COLD_LOOP = 48.0;
const IG_COLD_STILL = 0.20;
const IG_COLD_GUSTS = [6.0, 16.0, 29.5, 40.5];

function ig_cold_gust($u) {
    $t = $u * IG_COLD_LOOP; $v = 0.0;
    foreach (IG_COLD_GUSTS as $at) {
        $a = fmod($t - $at + IG_COLD_LOOP, IG_COLD_LOOP);
        $v = max($v, ig_rain_smooth($a / 0.9) * (1 - ig_rain_smooth(($a - 2.0) / 2.4)));
    }
    return $v;
}

// A drawing made at four times the size on its own clear sheet and scaled down onto the page, for
// the clean edge of a cut block. $draw gets ($poly, $disc), both working in page pixels about
// ($cx, $cy).
function ig_cold_block($im, $cx, $cy, $half, callable $draw) {
    $k = 4; $S = $half * 2 * $k; $ix = (int) floor($cx); $iy = (int) floor($cy);
    $T = imagecreatetruecolor($S, $S); imagesavealpha($T, true); imagealphablending($T, false);
    imagefill($T, 0, 0, imagecolorallocatealpha($T, 0, 0, 0, 127));
    $X = fn($x) => (int) round(($half + $cx - $ix + $x) * $k);
    $Y = fn($y) => (int) round(($half + $cy - $iy + $y) * $k);
    $poly = function (array $pts, $hex) use ($T, $X, $Y) {
        $o = []; foreach ($pts as [$x, $y]) { $o[] = $X($x); $o[] = $Y($y); }
        imagefilledpolygon($T, $o, ig_hex($T, $hex));
    };
    $disc = function ($x, $y, $rx, $ry, $hex) use ($T, $X, $Y, $k) {
        imagefilledellipse($T, $X($x), $Y($y), (int) round(2 * $rx * $k), (int) round(2 * $ry * $k), ig_hex($T, $hex));
    };
    $draw($poly, $disc);
    imagealphablending($im, true);
    imagecopyresampled($im, $T, $ix - $half, $iy - $half, 0, 0, $half * 2, $half * 2, $S, $S);
    imagedestroy($T);
}

// A stroke from one point to another, $w0 wide at the start and $w1 at the end.
function ig_cold_stroke(callable $poly, $x1, $y1, $x2, $y2, $w0, $w1, $hex) {
    $l = max(1e-6, hypot($x2 - $x1, $y2 - $y1)); $nx = -($y2 - $y1) / $l / 2; $ny = ($x2 - $x1) / $l / 2;
    $poly([[$x1 + $nx * $w0, $y1 + $ny * $w0], [$x2 + $nx * $w1, $y2 + $ny * $w1], [$x2 - $nx * $w1, $y2 - $ny * $w1], [$x1 - $nx * $w0, $y1 - $ny * $w0]], $hex);
}

// The sun, as a spot-colour block under an ink engraving, a shade out of register: a disc shaded
// by curved lines toward its lower right, and rays, long in ink and short in colour, turning slowly.
function ig_cold_sun($im, $cx, $cy, $r, $u) {
    $k = $r / 34; $half = (int) ceil(70 * $k);
    ig_cold_block($im, $cx, $cy, $half, function ($poly, $disc) use ($r, $k, $u) {
        $turn = 2 * M_PI * 6 * $u / 8; $breath = sin(2 * M_PI * 12 * $u);
        for ($i = 0; $i < 16; $i++) {
            $a = $turn + $i * M_PI / 8; $long = $i % 2 === 0;
            $r0 = $r + 7 * $k; $r1 = $r + ($long ? 28 + 3 * $breath : 21 - 3 * $breath) * $k;
            ig_cold_stroke($poly, $r0 * cos($a), $r0 * sin($a), $r1 * cos($a), $r1 * sin($a), ($long ? 7 : 9) * $k, 0.6 * $k, $long ? '#1C1B19' : '#DC9A26');
        }
        $disc(3.5 * $k, 3 * $k, $r, $r, '#E8AE3A');
        // the keyline
        for ($i = 0; $i < 60; $i++) {
            $a = $i * M_PI / 30; $b = ($i + 1) * M_PI / 30;
            ig_cold_stroke($poly, $r * cos($a), $r * sin($a), $r * cos($b), $r * sin($b), 2.4 * $k, 2.4 * $k, '#1C1B19');
        }
        // the shading: arcs hugging the lower right, heaviest at the rim
        foreach ([[0.82, -14, 106, 2.8], [0.63, -2, 94, 2.1], [0.44, 14, 78, 1.5]] as [$f, $from, $to, $wt]) {
            for ($d = $from; $d < $to; $d += 6) {
                $a = deg2rad($d); $b = deg2rad($d + 6); $fat = sin(M_PI * ($d - $from + 3) / ($to - $from));
                ig_cold_stroke($poly, $f * $r * cos($a), $f * $r * sin($a), $f * $r * cos($b), $f * $r * sin($b), $wt * $k * $fat, $wt * $k * $fat, '#1C1B19');
            }
        }
    });
}

// One bat of the vein, October's silhouette (see ig_bat_silhouette()) cut clean on a clear sheet of
// its own: $size px from the middle to a wing tip, $flap from 1 (wings raised) to -1 (lowered),
// $tilt its bank. Kept once drawn, for a frame holds hundreds of them.
function ig_cold_bat_sprite($size, $flap, $tilt, $hex, $hx = 0, $hy = 0) {
    static $made = [];
    $key = "$size/$flap/$tilt/$hex/$hx$hy";
    if (isset($made[$key])) return $made[$key];
    $k = 4; $half = (int) ceil(1.35 * $size) + 2; $S = $half * 2 * $k;
    [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
    $big = imagecreatetruecolor($S, $S); imagesavealpha($big, true); imagealphablending($big, false);
    imagefill($big, 0, 0, imagecolorallocatealpha($big, $r, $g, $b, 127));
    $ink = imagecolorallocate($big, $r, $g, $b);
    $poly = function (array $pts) use ($big, $ink, $size, $tilt, $half, $k, $hx, $hy) {
        $o = [];
        foreach ($pts as [$px, $py]) {
            $o[] = (int) round(($half + $hx / 2 + ($px * cos($tilt) - $py * sin($tilt)) * $size) * $k);
            $o[] = (int) round(($half + $hy / 2 + ($px * sin($tilt) + $py * cos($tilt)) * $size) * $k);
        }
        imagefilledpolygon($big, $o, $ink);
    };
    $wing = [[0.10, -0.12], [0.55, -0.44], [1.04, -0.30], [0.86, 0.02], [0.76, 0.28], [0.55, 0.08], [0.35, 0.34], [0.12, 0.18]];
    foreach ([1, -1] as $m) {
        $poly(array_map(fn($q) => [$m * $q[0], $q[1] - $flap * $q[0] * 0.75], $wing));
        $poly([[$m * 0.12, -0.12], [$m * 0.11, -0.38], [0, -0.16]]);                        // the ear
    }
    $body = [];
    for ($i = 0; $i < 12; $i++) $body[] = [0.17 * cos($i * M_PI / 6), 0.27 * sin($i * M_PI / 6)];
    $poly($body);
    $small = imagecreatetruecolor($half * 2, $half * 2); imagesavealpha($small, true); imagealphablending($small, false);
    imagecopyresampled($small, $big, 0, 0, 0, 0, $half * 2, $half * 2, $S, $S);
    imagedestroy($big);
    return $made[$key] = [$small, $half];
}

// The vein, seen from a long way off: a thousand and more small bats strung along a winding course
// from ($o['x0'], $o['y0']) to ($o['x1'], $o['y1']), which they take half the loop to travel, in
// three depths of size and tone. The course meanders in waves of unlike lengths that drift
// downstream more slowly than the bats do, so the bends slowly change shape; the vein swells and
// pinches the same way, and gentle waves of crowding pass along it. Over the whole loop the ribbon
// also rises and sags and its bends deepen and ease, so no two passes are quite alike. 'wind'
// scales the meander, 'girth' the thickness, 'size' the bats, 'count' their number; 'thin' (0..1)
// is how much of the upstream end tails away to nothing, for a vein that starts on the page. 'near'
// is the few bats a little closer than the rest, just large enough to be read as bats, which take the same
// course alongside the vein and so give the specks their name. Every term in $u turns a whole number
// of times in the loop.
const IG_COLD_NEAR = [
    // [where along the course it starts, how far off the vein's heart (px, + is below), half-span, phase]
    [0.03, -50, 15.0, 0.4], [0.17, 44, 12.5, 2.9], [0.24, 70, 10.5, 5.1], [0.44, -48, 15.5, 1.7],
    [0.58, -72, 11.5, 4.2], [0.65, 52, 14.0, 0.9], [0.85, -44, 13.0, 3.5],
];

function ig_cold_bats($im, $u, array $o) {
    $o += ['wind' => 1.0, 'girth' => 1.0, 'size' => 1.0, 'count' => 1.0, 'thin' => 0.0, 'near' => IG_COLD_NEAR];
    $T = 2 * M_PI;
    $gust = ig_cold_gust($u);
    $course = function ($s) use ($o, $u, $T, $gust) {
        $x = $o['x0'] + ($o['x1'] - $o['x0']) * $s;
        $y = $o['y0'] + ($o['y1'] - $o['y0']) * pow(max(0.0, $s), 1.2);
        $m = 66 * (1 + 0.22 * sin($T * $u + 1.3)) * sin($T * (1.15 * $s - 2 * $u) + 0.6)
           + 31 * (1 + 0.30 * sin($T * 3 * $u + 0.4)) * sin($T * (2.45 * $s - 2 * $u) + 2.3)
           + 9 * sin($T * (5.2 * $s - 4 * $u) + 4.4)
           + 24 * sin($T * (0.7 * $s - $u) + 5.1)                                         // one long slow bend
           + 28 * sin($T * $u + 2.0) * sin(M_PI * min(1.0, max(0.0, $s)));                // the ribbon rising and sagging
        return [$x, $y + $m * $o['wind'] * (1 + 0.06 * $gust)];
    };
    $girth = function ($s) use ($o, $u, $T) {
        $g = 1 + 0.50 * sin($T * (1.9 * $s - 2 * $u) + 1.1) + 0.32 * sin($T * (4.3 * $s - 4 * $u) + 3.0) + 0.12 * sin($T * (9.1 * $s - 8 * $u));
        return 29 * $o['girth'] * max(0.2, $g) * (1 + 0.17 * sin($T * (1.1 * $s - 3 * $u) + 2.2));
    };
    // [how many, wing, colour, times down the course in a loop]
    $ranks = [[860, 3.5, '#A29D8D', 2], [740, 4.5, '#79746A', 2], [230, 5.8, '#57534B', 2]];
    imagealphablending($im, true);
    foreach ($ranks as $r => [$count, $wing, $hex, $laps]) {
        $count = (int) round($count * $o['count']);
        for ($i = 0; $i < $count; $i++) {
            $h = fn($salt) => ig_rain_hash($i + 1000 * $r, $salt);
            $s = fmod(($i + 0.9 * $h(1)) / $count + $laps * $u, 1.0);
            // crowding: waves that bunch the bats up and spread them out as they pass. Their three
            // strengths must add to well under 1: near 1 the bats at a wave's front all land on one
            // spot of the course, and past it they fold over each other, either way a hard bar across
            // the vein. Each bat also feels the waves a little early or late, which softens the fronts.
            $w = $s + 0.05 * ($h(14) - 0.5);
            $s += 0.32 * sin($T * (3 * $w - 4 * $u)) / ($T * 3) + 0.15 * sin($T * (7 * $w - 10 * $u) + 2.0) / ($T * 7)
                + 0.13 * sin($T * (2 * $w - 3 * $u) + 4.0) / ($T * 2);
            if ($o['thin'] > 0 && $s < $o['thin'] && $h(9) > $s / $o['thin']) continue;
            [$x, $y] = $course($s);
            [$x2, $y2] = $course($s + 0.004);
            $l = max(1e-6, hypot($x2 - $x, $y2 - $y)); $nx = -($y2 - $y) / $l; $ny = ($x2 - $x) / $l;
            // where across the vein: thick at the heart, with a few strays well outside it
            $q = ($h(2) + $h(3) + $h(4) - 1.5) / 1.1;
            if ($h(5) < 0.04) $q *= 2.0;
            $across = $girth($s) * ($q + 0.10 * sin($T * ((int) (4 + 6 * $h(6))) * $u + $T * $h(7)));
            $along = 2.5 * sin($T * ((int) (2 + 6 * $h(8))) * $u + $T * $h(10));
            $x += $nx * $across + ($x2 - $x) / $l * $along;
            $y += $ny * $across + ($y2 - $y) / $l * $along;
            if ($x < -30 || $x > 1110 || $y < -30 || $y > 1380) continue;
            // nearer at the mouth of the vein, dwindling as it goes off
            $size = max(2.5, round(2 * $wing * $o['size'] * (1.18 - 0.38 * min(1.0, max(0.0, $s))) * (0.86 + 0.28 * $h(11))) / 2);
            $flap = round(2 * sin($T * 72 * $u + $T * $h(12))) / 2 * 0.55 + 0.08;
            $tilt = round((0.55 * atan2($y2 - $course($s)[1], $x2 - $course($s)[0]) + 0.10 * ($h(13) - 0.5)) / 0.14) * 0.14;
            $px = (int) round(2 * $x); $py = (int) round(2 * $y);
            [$sprite, $half] = ig_cold_bat_sprite($size, round($flap, 2), round($tilt, 2), $hex, $px & 1, $py & 1);
            imagecopy($im, $sprite, ($px >> 1) - $half, ($py >> 1) - $half, 0, 0, $half * 2, $half * 2);
        }
    }
    // The near ones, in front of the vein: a shade darker, a wingbeat that can be watched, and, being
    // closer, a quarter faster across the page than the rest. They go round a course a quarter
    // longer than the vein's, the extra off the card, which gives that speed and still closes the loop.
    foreach ($o['near'] as $i => [$s0, $off, $span, $ph]) {
        $s = fmod(1.25 * ($s0 + 2 * $u), 1.25) + 0.009 * sin($T * (5 + 2 * ($i % 3)) * $u + $ph);
        [$x, $y] = $course($s);
        [$x2, $y2] = $course($s + 0.004);
        $l = max(1e-6, hypot($x2 - $x, $y2 - $y)); $nx = -($y2 - $y) / $l; $ny = ($x2 - $x) / $l;
        $across = $off + 10 * sin($T * (7 + $i % 4) * $u + 1.7 * $ph) * $o['girth'];
        $x += $nx * $across; $y += $ny * $across;
        if ($x < -45 || $x > 1125 || $y < -45 || $y > 1395) continue;
        $size = round(2 * $span * (1.14 - 0.30 * min(1.0, max(0.0, $s)))) / 2;
        $beat = sin($T * (88 + 4 * ($i % 4)) * $u + $ph);
        $flap = round(6 * $beat) / 10 + 0.06;
        $y -= 0.10 * $size * $beat;                                                     // the body lifts on the downstroke
        $tilt = round((0.45 * atan2($y2 - $course($s)[1], $x2 - $course($s)[0]) + 0.10 * sin($T * 9 * $u + $ph)) / 0.07) * 0.07;
        $px = (int) round(2 * $x); $py = (int) round(2 * $y);
        [$sprite, $half] = ig_cold_bat_sprite($size, round($flap, 2), round($tilt, 2), '#534F46', $px & 1, $py & 1);
        imagecopy($im, $sprite, ($px >> 1) - $half, ($py >> 1) - $half, 0, 0, $half * 2, $half * 2);
    }
}

// One leaf, a block of colour with an ink keyline and midrib, $len px long, turned $rot, tipped
// over by $flip (0..1: edge-on to full face).
function ig_cold_leaf($im, $x, $y, $len, $rot, $flip, $c) {
    static $palette = ['#D69A2C', '#B8652A', '#922E32', '#B49A3A', '#8F6A34'];
    ig_cold_block($im, $x, $y, (int) ceil($len * 0.8) + 3, function ($poly) use ($len, $rot, $flip, $c, $palette) {
        $at = fn($px, $py) => [$px * cos($rot) - $py * sin($rot), $px * sin($rot) + $py * cos($rot)];
        $outline = function ($grow) use ($len, $flip, $at) {
            $a = []; $b = [];
            for ($i = 0; $i <= 14; $i++) {
                $q = -1 + $i / 7;
                $w = $len * 0.30 * pow(max(0.0, 1 - $q * $q), 0.72) * (0.22 + 0.78 * $flip) * (1 - 0.2 * $q);
                $w += ($i % 2 && $i < 13 ? 0.025 * $len : 0);                       // the toothed edge
                $px = $q * ($len / 2 + $grow);
                $a[] = $at($px, -$w - $grow); $b[] = $at($px, $w + $grow);
            }
            return array_merge($a, array_reverse($b));
        };
        $stem = function ($x1, $x2, $t) use ($at, $poly) { [$a, $b] = $at($x1, 0); [$c2, $d] = $at($x2, 0); ig_cold_stroke($poly, $a, $b, $c2, $d, $t, $t * 0.6, '#3A342A'); };
        $stem(-0.70 * $len, -0.4 * $len, 1.8);
        $poly($outline(1.5), '#3A342A');
        $poly($outline(0), $palette[$c % count($palette)]);
        $stem(-0.48 * $len, 0.34 * $len, 1.3);
    });
}

// Leaves off the north wind: they come in from the left with each gust, sinking all the way, and
// leave by the right edge or the foot of the page.
function ig_cold_leaves($im, $u) {
    $now = $u * IG_COLD_LOOP; $dt = 1 / 24;
    // [comes in at, height there, length, colour, speed it sinks at, sway, beats a second, spin, phase]
    $leaves = [
        [6.1, 300, 30, 0, 118, 24, 0.70,  1.8, 0.4], [6.6, 610, 25, 1, 146, 18, 0.92, -2.1, 2.1], [7.0, 190, 27, 3, 104, 30, 0.62,  1.2, 4.0], [7.6, 840, 32, 2, 130, 22, 0.80, -1.5, 5.2], [8.3, 430, 23, 4, 122, 32, 0.58, 0.9, 1.3],
        [16.1, 520, 29, 1, 126, 28, 0.66, -1.0, 3.3], [16.5, 240, 26, 0, 112, 22, 0.84,  1.9, 0.9], [17.2, 720, 31, 3, 138, 28, 0.60, -1.3, 2.8], [17.7, 360, 24, 2, 150, 16, 1.00,  2.3, 4.6], [18.6, 930, 28, 0, 120, 26, 0.74, -1.2, 5.9],
        [0.4, 260, 24, 4, 100, 36, 0.56,  0.8, 3.7], [12.2, 470, 26, 1, 108, 30, 0.68, -0.9, 1.8],
        [29.6, 440, 27, 1, 122, 26, 0.74,  1.4, 2.5], [30.1, 220, 31, 0, 108, 30, 0.60, -1.7, 0.7], [30.8, 780, 24, 4, 142, 20, 0.90,  2.0, 3.9], [31.5, 350, 29, 2, 116, 28, 0.66, -1.1, 5.5],
        [40.6, 660, 30, 3, 132, 24, 0.70, -1.5, 1.1], [41.0, 200, 25, 2, 104, 34, 0.58,  1.0, 4.4], [41.7, 500, 32, 0, 124, 22, 0.82,  1.7, 0.2], [42.3, 890, 26, 1, 138, 18, 0.94, -2.0, 2.9], [43.1, 320, 23, 3, 112, 30, 0.64,  0.9, 5.8],
        [23.7, 560, 25, 2, 110, 32, 0.62,  1.1, 4.9], [36.2, 280, 28, 4, 102, 36, 0.54, -0.8, 1.6],
    ];
    foreach ($leaves as [$when, $y0, $len, $c, $sink, $sway, $beat, $spin, $ph]) {
        $age = fmod($now - $when + IG_COLD_LOOP, IG_COLD_LOOP);
        $px = -34.0; $py = (float) $y0; $vx = 90.0 + 220 * ig_cold_gust($when / IG_COLD_LOOP); $vy = -30.0; $gone = false;
        for ($t = 0.0; $t < $age; $t += $dt) {
            $wind = 62 + 290 * ig_cold_gust(fmod(($when + $t) / IG_COLD_LOOP, 1.0));
            $vx += ($wind - $vx) * $dt / 0.7;
            $vy += ($sink - $vy) * $dt / 0.65;
            $px += $vx * $dt; $py += $vy * (1 + 0.5 * sin(4 * M_PI * $beat * $t + 2 * $ph)) * $dt;
            if ($py > 1385 || $px > 1120) { $gone = true; break; }
        }
        if ($gone) continue;
        $ramp = min(1.0, $age / 0.8);
        $x = $px + $ramp * $sway * sin(2 * M_PI * $beat * $age + $ph);
        $rot = $ph + $spin * $age + 0.7 * sin(2 * M_PI * $beat * $age + $ph);
        ig_cold_leaf($im, $x, $py, $len, $rot, max(0.18, 1 - 0.75 * abs(sin(M_PI * $beat * 0.8 * $age + $ph))), $c);
    }
}

// Type with a margin of the page's own colour about it, so that what passes behind stops short of
// the letters.
function ig_cold_halo($im, $size, $x, $y, $font, $text, $color, $r = 3) {
    for ($i = 0; $i < 16; $i++) imagettftext($im, $size, 0, $x + (int) round($r * cos($i * M_PI / 8)), $y + (int) round($r * sin($i * M_PI / 8)), $color, $font, $text);
}

// A real newspaper listings page: gray newsprint stock, black ink, red used
// once and sparingly (showtimes only) rather than as a running accent.
// Posters run grayscale, no color wash — actual newsprint photo
// reproduction, not a Riso tint. The wordmark is a masthead nameplate with
// a thick/thin double rule beneath it, the way a real paper's name sits
// over its own folio rule, rather than a chip or a stamp. Labels are flat
// rectangles, not rounded pills — newsprint has no rounded corners anywhere.
function ig_build_list_page_newsprint(array $films, $date, $moreCount = 0, $anim = null) {
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    $paper       = ig_hex($im, '#E8E4D5');
    $stripe      = ig_hex($im, '#DFDBCC');
    $red         = ig_hex($im, '#922E32');
    $ink         = ig_hex($im, '#1C1B19');
    $muted       = ig_hex($im, '#6B675C');
    $rule        = ig_hex($im, '#B8B2A0');
    $placeholder = ig_hex($im, '#D9D4C3');

    imagefill($im, 0, 0, $paper);

    $margin = 80;

    // The wordmark is a small masthead line sitting on the double rule; the
    // day's headline below it, "Today in Austin", is the loud thing on the page.
    $dec = ig_december($date);
    $u   = $anim !== null ? ($anim['frame'] % $anim['frames']) / $anim['frames'] : IG_COLD_STILL;

    imagettftext($im, 24, 0, $margin, 112, $ink, IG_FONT_NEWSPRINT_TITLE, 'CINEMA TEXAS');
    imagefilledrectangle($im, $margin, 126, $w - $margin, 130, $ink);
    imagefilledrectangle($im, $margin, 136, $w - $margin, 137, $ink);

    // October: a halftone moon in the header's empty right side with two
    // engraved clouds by it (one across its lower right, a small one at its
    // upper left), and bats. Animated, the clouds drift slowly to and fro and
    // small groups of bats cross behind the list, in front of the zebra stripes.
    $season = ig_halloween_season($date);
    $moonCx = 905; $moonCy = 201; $moonR = 56;
    if ($season) {
        ig_halftone_moon($im, $moonCx, $moonCy, $moonR, $ink);
        $ph = $anim !== null ? 2 * M_PI * 2 * $anim['frame'] / $anim['frames'] : 0.0;
        ig_news_cloud($im, 948 + 14 * sin($ph), 224 + 2 * sin(2 * $ph), 1.0, $ink, $paper);
        ig_news_cloud($im, 818 - 8 * sin($ph + 1.2), 158 + 2 * sin(2 * $ph + 0.7), 0.6, $ink, $paper);
    }

    $y = 188;
    imagettftext($im, 36, 0, $margin, $y, $red, IG_FONT_BODY, strtoupper('Today in Austin'));
    $y += 40;
    imagettftext($im, 30, 0, $margin, $y, $ink, IG_FONT_BODY, date('l, F j', $date));
    $y += 34;
    imagefilledrectangle($im, $margin, $y, $w - $margin, $y + 2, $ink);
    $y += 38;

    $geo   = ig_list_row_geometry(min(count($films), 10));
    $thumbW = $geo['thumbW'];
    $thumbH = $geo['thumbH'];
    $textX  = $margin + $thumbW + 28;
    $textMaxWidth = $w - $margin - $textX;

    $rowHeight = $geo['rowHeight'];
    $footerY   = $h - 60;
    $rows      = array_slice($films, 0, 10);
    $extra     = count($films) - count($rows);

    if (empty($films)) {
        imagettftext($im, 28, 0, $margin, $y, $muted, IG_FONT_BODY, 'Nothing scraped for today — check back later.');
    }

    // Z-order, back to front: the paper, the zebra stripes, the bats (October), then the posters,
    // text and rules. So a bat crossing the page is in front of the dark rows and behind everything
    // written on them.
    // Zebra banding, same quiet trick as Neon's list page — every other row gets a faintly darker
    // strip behind it.
    // (Out of season the stripes are laid inside the row loop below, exactly as they always were.)
    $layered = $season || $dec;
    if ($layered) {
        foreach ($rows as $i => $_) {
            if ($i % 2 === 1) {
                $sy = $y + $i * $rowHeight;
                imagefilledrectangle($im, $margin, $sy - 15, $w - $margin, $sy + $rowHeight - 15, $stripe);
            }
        }
    }

    // October's bats: in front of the stripes, behind the list's posters, text and rules. A soft
    // ink, so one passing behind a title does not fight it. Still: three small ones by the moon.
    if ($season) {
        $batInk = ig_hex($im, '#4A4740');
        if ($anim !== null) {
            ig_news_bat_flow($im, $w, $anim, $batInk);
        } else {
            foreach ([[$moonCx - 33, $moonCy - 20, 21], [$moonCx + 60, $moonCy - 38, 14], [$moonCx - 72, $moonCy + 24, 15]] as [$bx, $by, $bs]) {
                ig_bat_silhouette($im, $bx, $by, $bs, $batInk);
            }
        }
    }

    // December: the bats' vein behind the list, up from the lower left and away to the right, and
    // the sun in the header.
    if ($dec) {
        ig_cold_bats($im, $u, ['x0' => -90, 'x1' => 1170, 'y0' => 1196, 'y1' => 430]);
        ig_cold_sun($im, 928, 199, 31, $u);
    }

    $lastIndex = count($rows) - 1;
    foreach ($rows as $i => $film) {
        if (!$layered && $i % 2 === 1) {
            imagefilledrectangle($im, $margin, $y - 15, $w - $margin, $y + $rowHeight - 15, $stripe);
        }

        $thumb = ig_fetch_thumb($film['poster'], $thumbW, $thumbH);
        if ($thumb) {
            imagecopy($im, $thumb, $margin, $y, 0, 0, $thumbW, $thumbH);
            imagedestroy($thumb);
        } else {
            imagefilledrectangle($im, $margin, $y, $margin + $thumbW, $y + $thumbH, $placeholder);
            $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
            $initSize = max(20, (int) round($geo['titleSize'] * 1.1));
            $ibox = imagettfbbox($initSize, 0, IG_FONT_NEWSPRINT_TITLE, $initial);
            $iw = $ibox[2] - $ibox[0];
            imagettftext($im, $initSize, 0, (int) ($margin + ($thumbW - $iw) / 2), $y + (int) ($thumbH / 2) + (int) round($initSize / 3), $muted, IG_FONT_NEWSPRINT_TITLE, $initial);
        }

        $title = ig_fit_text(mb_strtoupper($film['title']), IG_FONT_NEWSPRINT_TITLE, $geo['titleSize'], $textMaxWidth - ig_print_tag_reserve($film, $geo['titleSize']));

        $row = ig_row_text($film, $geo['metaSize'], $textX, ig_row_title_end($film, $geo['titleSize'], IG_FONT_NEWSPRINT_TITLE, $title, $textX), $textMaxWidth);

        if ($dec) {   // every line's margin first, so none of them bites into the line above
            $ground = $i % 2 === 1 ? $stripe : $paper;
            ig_cold_halo($im, $geo['titleSize'], $textX, $y + $geo['titleOffsetY'], IG_FONT_NEWSPRINT_TITLE, $title, $ground);
            ig_row_draw($im, $row, $geo['metaSize'], $y + $geo['titleOffsetY'], $y + $geo['metaOffsetY'], null, null, null, $ground);
        }
        imagettftext($im, $geo['titleSize'], 0, $textX, $y + $geo['titleOffsetY'], $ink, IG_FONT_NEWSPRINT_TITLE, $title);
        ig_format_tag_title($im, $film, $textX, $y + $geo['titleOffsetY'], $geo['titleSize'], $title, IG_FONT_NEWSPRINT_TITLE);
        ig_row_draw($im, $row, $geo['metaSize'], $y + $geo['titleOffsetY'], $y + $geo['metaOffsetY'], $muted, $red);

        $y += $rowHeight;
        // The rule under a row. (In October the stripes are laid first, so a rule that the next row's
        // stripe would have painted over is simply not drawn.)
        if ($i < $lastIndex && (!$layered || ($i + 1) % 2 !== 1)) {
            imagefilledrectangle($im, $margin, $y - 15, $w - $margin, $y - 14, $rule);
        }
    }

    $totalMore = $extra + $moreCount;
    if ($totalMore > 0) {
        $label = "+{$totalMore} MORE";
        $midY  = $y + (int) round(($footerY - 30 - $y) / 2);
        $textY = $midY + 8;
        if ($dec) ig_cold_halo($im, 28, $margin, $textY, IG_FONT_BODY, $label, $paper, 4);
        imagettftext($im, 28, 0, $margin, $textY, $red, IG_FONT_BODY, $label);
        if ($moreCount > 0) {
            $box = imagettfbbox(28, 0, IG_FONT_BODY, $label);
            $tw  = $box[2] - $box[0];
            $ax  = $margin + $tw + 22;
            ig_draw_arrow($im, $ax, $textY - 12, $ax + 34, $red);
        }
    }

    if ($dec) ig_cold_halo($im, 22, $margin, $footerY, IG_FONT_BODY, 'Full schedule at cinematx.net', $paper);
    imagettftext($im, 22, 0, $margin, $footerY, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');

    // The leaves go by in front of everything.
    if ($dec) ig_cold_leaves($im, $u);

    return $im;
}

// ── December's neon: a rainy night as a small cool front comes through ───────
// Everything here is a function of $u, how far through the 24-second loop (0..1), and closes on
// itself. Steady rain; a flash of lightning at about 8s; then the front arrives, the rain leans
// over, leaves tear past and the umbrella is blown inside out until the gust lets go.
const IG_RAIN_GROUND = 1214;   // where the wet pavement begins

function ig_rain_smooth($x) { $x = max(0.0, min(1.0, $x)); return $x * $x * (3 - 2 * $x); }
function ig_rain_hash($i, $salt) { $v = sin($i * 12.9898 + $salt * 78.233) * 43758.5453; return $v - floor($v); }

// How hard the front is blowing, 0 to 1.
function ig_rain_gust($u) {
    $t = $u * 24;
    $g = ig_rain_smooth(($t - 9.0) / 1.5) * (1 - ig_rain_smooth(($t - 14.8) / 2.2));
    return max(0.0, min(1.0, $g * (0.9 + 0.1 * sin(2 * M_PI * 1.25 * $t))));
}

// How far the rain leans: pixels sideways (toward the left) for each pixel it falls.
function ig_rain_slant($u) { return 0.13 + 0.47 * ig_rain_gust($u) + 0.015 * sin(2 * M_PI * 3 * $u); }

function ig_rain_flash($u) { return [100 => 1.0, 101 => 0.35, 103 => 0.7, 104 => 0.25][(int) round($u * 288) % 288] ?? 0.0; }

// The umbrella's attitude: [lean in radians, how far inside out (0..1)].
function ig_rain_umbrella_pose($u) {
    $t = $u * 24; $g = ig_rain_gust($u);
    $lean = -0.30 * $g - 0.035 * sin(2 * M_PI * 5 * $u) - 0.07 * $g * sin(2 * M_PI * 2.2 * $t);
    // over it goes at 11.2s, with a bounce; back at 15.3s
    $flip = ig_rain_smooth(($t - 11.2) / 0.25) * (1 - ig_rain_smooth(($t - 15.3) / 0.3));
    if ($t > 11.45 && $t < 12.6) $flip -= 0.22 * exp(-($t - 11.45) * 4) * abs(sin(($t - 11.45) * 14));
    if ($flip > 0.9 && $t > 12.4) $flip -= 0.06 * (0.5 + 0.5 * sin(2 * M_PI * 3.1 * $t));
    return [$lean, max(0.0, min(1.0, $flip))];
}

// A neon umbrella, $R px from the shaft to the edge of the canopy, whose rim is at ($cx, $cy).
function ig_neon_umbrella($im, $cx, $cy, $R, $lean = 0.0, $flip = 0.0) {
    $hy = 0.72 * $R;
    $at = function ($x, $y) use ($cx, $cy, $hy, $lean) {   // turned about the hand
        $dy = $y - $hy;
        return [$cx + $x * cos($lean) - $dy * sin($lean), $cy + $hy + $x * sin($lean) + $dy * cos($lean)];
    };
    $edge = function ($v, $which) use ($R, $flip) {
        $s = abs(sin(2 * M_PI * ($v + 1)));
        $up = $which === 'top' ? -0.62 * $R * sqrt(max(0.0, 1 - $v * $v)) : -0.11 * $R * $s;
        $dn = $which === 'top' ? -0.62 * $R - 0.60 * $R * pow(abs($v), 1.25) : -1.02 * $R - 0.20 * $R * pow(abs($v), 1.25) + 0.09 * $R * $s * (1 - abs($v) ** 4);
        return [$v * $R * (1 - 0.12 * $flip), $up + ($dn - $up) * $flip];
    };
    $top = []; $rim = [];
    for ($i = 0; $i <= 40; $i++) {
        $v = -1 + $i / 20;
        [$x, $y] = $edge($v, 'top'); $top[] = $at($x, $y);
        [$x, $y] = $edge($v, 'rim'); $rim[] = $at($x, $y);
    }
    $poly = [];
    foreach (array_merge($top, array_reverse($rim)) as [$x, $y]) { $poly[] = (int) round($x); $poly[] = (int) round($y); }
    imagefilledpolygon($im, $poly, imagecolorallocatealpha($im, 0x7A, 0x14, 0x5A, 58));
    $apex = $at(0, -0.62 * $R);
    foreach ([-0.5, 0.0, 0.5] as $v) { [$x, $y] = $edge($v, 'rim'); ig_neon_tube($im, [$apex, $at($x, $y)], [150, 96, 235], false, 2); }
    ig_neon_tube($im, $top, [255, 46, 154], false, 3);
    ig_neon_tube($im, $rim, [255, 46, 154], false, 2);
    if ($flip > 0.6) foreach ([-1, 1] as $m) {                      // rib ends poking out of it
        [$x, $y] = $edge($m, 'top');
        ig_neon_tube($im, [$at($x, $y), $at($x + $m * 0.17 * $R * $flip, $y - 0.02 * $R)], [150, 96, 235], false, 2);
    }
    ig_neon_tube($im, [$at(0, -0.80 * $R), $apex], [45, 226, 230], false, 3);
    ig_neon_tube($im, [$apex, $at(0, $hy)], [45, 226, 230], false, 3);
    $crook = [];
    foreach (ig_neon_arc(-0.13 * $R, $hy, 0.13 * $R, 0.13 * $R, 0, 180, 12) as [$x, $y]) $crook[] = $at($x, $y);
    ig_neon_tube($im, $crook, [255, 184, 74], false, 3);
}

// Rain splashing off the top of the canopy.
function ig_rain_canopy_splashes($im, $u, $cx, $cy, $R) {
    [$lean, $flip] = ig_rain_umbrella_pose($u);
    if ($flip > 0.3) return;
    $col = imagecolorallocatealpha($im, 0xC8, 0xF4, 0xFF, 38);
    $hy = 0.72 * $R;
    for ($i = 0; $i < 11; $i++) {
        $p = fmod(ig_rain_hash($i, 31) + (30 + $i % 7) * $u, 1.0);
        if ($p > 0.45) continue;
        $q = $p / 0.45;
        $v = -0.85 + 1.7 * ig_rain_hash($i, 32);
        $x = $v * $R; $y = -0.62 * $R * sqrt(1 - $v * $v) - 5;
        $dy = $y - $hy;
        $sx = $cx + $x * cos($lean) - $dy * sin($lean); $sy = $cy + $hy + $x * sin($lean) + $dy * cos($lean);
        foreach ([-1, 1] as $m) {
            $px = $sx + $m * (3 + 15 * $q); $py = $sy - 12 * sin(M_PI * $q * 0.8);
            imagesetthickness($im, 2);
            imageline($im, (int) round($px), (int) round($py), (int) round($px + $m * 5), (int) round($py - 4 + 9 * $q), $col);
            imagesetthickness($im, 1);
        }
    }
}

// The wet pavement along the foot: broken neon in it, and the umbrella upside down.
function ig_rain_pavement($im, $u, $umb) {
    $g = IG_RAIN_GROUND;
    $base = [0x0A, 0x0E, 0x22];
    imagefilledrectangle($im, 26, $g, 1054, 1324, imagecolorallocate($im, ...$base));
    imageline($im, 26, $g, 1054, $g, imagecolorallocatealpha($im, 0x96, 0x60, 0xEB, 76));
    for ($i = 0; $i < 26; $i++) {
        $x = 60 + 960 * ig_rain_hash($i, 11); $y = $g + 8 + 100 * ig_rain_hash($i, 12);
        $rgb = [[255, 46, 154], [45, 226, 230], [150, 96, 235]][$i % 3];
        $len = (18 + 60 * ig_rain_hash($i, 13)) * (0.65 + 0.35 * sin(2 * M_PI * ((9 + $i % 8) * $u + ig_rain_hash($i, 14))));
        $x += 5 * sin(2 * M_PI * ((14 + $i % 5) * $u + ig_rain_hash($i, 15)));
        imagefilledrectangle($im, (int) ($x - $len / 2), (int) $y, (int) ($x + $len / 2), (int) $y + 2, imagecolorallocatealpha($im, $rgb[0], $rgb[1], $rgb[2], 90));
    }
    if (!$umb) return;
    [$ux, $uy, $R] = $umb;
    [$lean, $flip] = ig_rain_umbrella_pose($u);
    $W = (int) (3.0 * $R); $H = (int) (2.4 * $R);
    $T = imagecreatetruecolor($W, $H); imagealphablending($T, true);
    imagefill($T, 0, 0, imagecolorallocate($T, ...$base));
    ig_neon_umbrella($T, $W / 2, (int) (1.35 * $R), $R, $lean, $flip);
    $foot = (int) (1.35 * $R + 0.9 * $R);
    for ($d = 0; $d < 104; $d++) {
        $sy = (int) ($foot - $d * 1.9 * $R / 104);
        if ($sy < 0 || $d % 6 === 5) continue;
        $dx = (int) round((1.5 + $d * 0.07) * sin($d * 0.43 + 2 * M_PI * 30 * $u) + $d * 0.03 * sin($d * 0.11 - 2 * M_PI * 17 * $u));
        imagecopymerge($im, $T, (int) ($ux - $W / 2) + $dx, $g + 3 + $d, 0, $sy, $W, 1, (int) round(82 - 48 * $d / 104));
    }
    imagedestroy($T);
}

// Rings where drops land in the standing water.
function ig_rain_ripples($im, $u) {
    for ($i = 0; $i < 22; $i++) {
        $k = 22 + $i % 11;
        $p = fmod(ig_rain_hash($i, 21) + $k * $u, 1.0);
        $x = 55 + 970 * ig_rain_hash($i, 22); $y = IG_RAIN_GROUND + 14 + 90 * ig_rain_hash($i, 23);
        $rx = 5 + 40 * $p;
        $col = imagecolorallocatealpha($im, 0x9C, 0xDC, 0xFF, min(125, (int) round(58 + 66 * $p) + ($x < 520 && $y > 1245 ? 32 : 0)));
        imageellipse($im, (int) $x, (int) $y, (int) round($rx), max(2, (int) round($rx * 0.27)), $col);
    }
}

// The rain itself, two depths of it. Draw it before anything that has to be read.
function ig_rain_fall($im, $u, $umb = null) {
    $g = ig_rain_gust($u); $s = ig_rain_slant($u);
    [, $flip] = ig_rain_umbrella_pose($u);
    //        [drops, falls per loop, length, thickness, colour, alpha, lands from, spread]
    $layers = [[250, 19, 24, 1, [120, 165, 245], 82, 1214, 50], [112, 29, 52, 2, [165, 228, 255], 78, 1248, 74]];
    foreach ($layers as $L => [$n, $k, $len, $thick, $rgb, $alpha, $land, $spread]) {
        $col = imagecolorallocatealpha($im, $rgb[0], $rgb[1], $rgb[2], $alpha);
        $hit = imagecolorallocatealpha($im, $rgb[0], $rgb[1], $rgb[2], 58);
        imagesetthickness($im, $thick);
        for ($i = $L * 500; $i < $L * 500 + $n; $i++) {
            if (ig_rain_hash($i, 5) > 0.66 + 0.34 * $g) continue;     // it comes down harder in the gust
            $y = -150 + 1500 * fmod(ig_rain_hash($i, 1) + $k * $u, 1.0);
            $x0 = 1950 * ig_rain_hash($i, 2);
            $ground = $land + $spread * ig_rain_hash($i, 3);
            if ($y > $ground) {
                $past = ($y - $ground) / 120;
                $gx = $x0 - $s * $ground;
                if ($past < 1 && $gx > 30 && $gx < 1050) {
                    $r = 3 + 8 * $past;
                    imageline($im, (int) ($gx - $r), (int) ($ground - 2 - 5 * (1 - $past)), (int) ($gx - $r / 3), (int) $ground, $hit);
                    imageline($im, (int) ($gx + $r), (int) ($ground - 2 - 5 * (1 - $past)), (int) ($gx + $r / 3), (int) $ground, $hit);
                }
                continue;
            }
            $x = $x0 - $s * $y;
            if ($x < 20 || $x > 1075) continue;
            if ($umb && $flip < 0.5) {                                    // dry under the umbrella
                [$ux, $uy, $R] = $umb;
                $roof = $uy - 0.3 * $R;
                if ($y > $roof - 0.2 * $R && $y < $uy + 1.15 * $R && abs($x + $s * ($y - $roof) - $ux) < $R) continue;
            }
            imageline($im, (int) round($x), (int) round($y), (int) round($x + $s * $len), (int) round($y - $len), $col);
        }
    }
    imagesetthickness($im, 1);
}

// Leaves torn through by the front.
function ig_rain_leaves($im, $u) {
    $t = $u * 24;
    $palette = [[0xD9, 0x9A, 0x2B], [0xC0, 0x6A, 0x2C], [0x9C, 0x47, 0x2E], [0xBC, 0x9E, 0x38]];
    // [comes in at, height there, length, colour, speed across, sink, spin]
    foreach ([[9.5, 300, 27, 0, 430, 105, 5.1], [9.9, 690, 22, 2, 520, 70, -6.4], [10.5, 150, 24, 1, 470, 135, 4.2],
              [11.1, 470, 30, 3, 560, 60, -4.8], [11.9, 880, 25, 1, 450, 95, 5.8], [12.6, 250, 21, 2, 500, 150, -5.3],
              [13.5, 590, 28, 0, 380, 120, 4.4], [14.6, 390, 23, 3, 300, 140, -3.9]] as $i => [$when, $y0, $len, $c, $vx, $sink, $spin]) {
        $a = $t - $when;
        if ($a < 0) continue;
        $x = 1110 - $vx * $a; $y = $y0 + $sink * $a + 30 * sin(5.5 * $a + $i) - 14 * $a * (3 - $a);
        if ($x < -40 || $y > 1330) continue;
        [$r, $gn, $b] = $palette[$c];
        ig_autumn_leaf($im, $x, $y, $len * 1.3, $spin * $a + $i, abs(cos(3.7 * $a + $i)), imagecolorallocate($im, $r, $gn, $b), imagecolorallocatealpha($im, 255, 225, 160, 70));
    }
}

// A fork of lightning behind the header, only for the frames of the flash.
function ig_rain_bolt($im, $level) {
    if ($level < 0.6) return;
    $main = [[742, 26], [712, 84], [734, 92], [690, 168], [712, 172], [668, 258]];
    ig_neon_tube($im, $main, [190, 205, 255], false, 3, $level);
    ig_neon_tube($im, [[690, 168], [656, 196], [662, 214], [634, 240]], [190, 205, 255], false, 2, $level * 0.8);
}

// The night behind a December neon card: sky (lit by the flash), pavement, rain, rings, leaves
// and the umbrella, whose rim is at $umb = [x, y, size]. Everything that has to be read goes on top.
function ig_rain_scene($im, $u, array $umb, $leaves = true) {
    $flash = ig_rain_flash($u);
    ig_rain_pavement($im, $u, $umb);
    ig_rain_fall($im, $u, $umb);
    ig_rain_ripples($im, $u);
    if ($leaves) ig_rain_leaves($im, $u);
    [$lean, $flip] = ig_rain_umbrella_pose($u);
    ig_neon_umbrella($im, $umb[0], $umb[1], $umb[2], $lean, $flip);
    ig_rain_canopy_splashes($im, $u, $umb[0], $umb[1], $umb[2]);
}

// December's night sky: deeper and bluer than the rest of the year's, paling for the lightning.
function ig_rain_sky($im, $flash = 0.0) {
    $mix = fn($a, $b) => (int) round($a + ($b - $a) * 0.75 * $flash);
    return imagecolorallocate($im, $mix(0x0F, 0x46), $mix(0x13, 0x58), $mix(0x30, 0x9A));
}

// A video-store rental card at closing time: deep purple-navy, dual neon
// accents (cyan for identity/titles, pink for the wordmark and call-outs),
// posters left in full color rather than tinted — unlike Zine/Newsprint,
// this is the "watching it on a CRT" theme, not a print-reproduction one.
// The wordmark is glowing letters with no box around them (a real neon
// sign has no chip), every page sits inside a glowing border frame like
// Marquee's bulb border, and scanlines are the final pass over everything.
function ig_build_list_page_neon(array $films, $date, $moreCount = 0, $anim = null) {
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    $bg          = ig_hex($im, '#150829');
    $stripe      = ig_hex($im, '#1A0E2E');
    $cyan        = ig_hex($im, '#2DE2E6');
    $pink        = ig_hex($im, '#FF2E9A');
    $ink         = ig_hex($im, '#F5F0FF');
    $muted       = ig_hex($im, '#8B7FA8');
    $placeholder = ig_hex($im, '#241243');

    $dec = ig_december($date);
    $u = $anim !== null ? $anim['frame'] / $anim['frames'] : 0.0;
    if ($dec) {
        $bg = ig_rain_sky($im, ig_rain_flash($u));
        $stripe = imagecolorallocatealpha($im, 0x7C, 0x96, 0xFF, 119);
        $muted = ig_hex($im, '#9097BC');
        $placeholder = ig_hex($im, '#1C2350');
    }

    imagefill($im, 0, 0, $bg);

    if ($dec) {
        // The rows' bands go down first, so that the rain falls in front of them and behind
        // every word.
        $rowH = ig_list_row_geometry(min(count($films), 10))['rowHeight'];
        for ($i = 1; $i < min(count($films), 10); $i += 2) imagefilledrectangle($im, 80, 301 + $i * $rowH - 15, $w - 80, 301 + ($i + 1) * $rowH - 16, $stripe);
        ig_rain_bolt($im, ig_rain_flash($u));
        ig_rain_scene($im, $u, [866, 183, 86]);
    }

    $cyanGlow = imagecolorallocatealpha($im, 0x2D, 0xE2, 0xE6, 105);
    ig_neon_border($im, 24, 24, $w - 24, $h - 24, $cyanGlow, $cyan);

    $margin = 80;

    $pinkGlow = imagecolorallocatealpha($im, 0xFF, 0x2E, 0x9A, 100);
    $season = ig_halloween_season($date);

    // Animated (October only): the E sputters back to life in three bursts —
    // each burst a few frames of it flaring up, the M beside it brightening and
    // sparks jumping — while the skull's eyes black out in sympathy, as if the
    // sign were drawing the power. Frames are 12 fps, so each flicker is a
    // twelfth of a second. Outside the bursts the E is dead, as in the still.
    $titleSt = null; $skullSt = null; $recOn = true;
    if ($anim !== null && $season) {
        // Everything but the ghost repeats every IG_ANIM_FRAMES-frame cycle;
        // the video may be several cycles long (see ig_anim_frames()).
        $f = $anim['frame'] % IG_ANIM_FRAMES; $t = $f / IG_ANIM_FRAMES;
        $flash = [14 => 1.0, 16 => 1.0, 19 => 0.8, 52 => 1.0, 53 => 1.0, 55 => 0.8, 58 => 1.0, 80 => 1.0, 82 => 0.7];
        $lit   = $flash[$f] ?? null;
        $after = isset($flash[$f - 1]) && $lit === null;
        $titleSt = [
            'e'     => $lit ?? ($after ? 0.3 : 0.0),
            'm'     => $lit !== null ? 0.95 : 0.54 + 0.10 * sin(2 * M_PI * 3 * $t),
            'spark' => $lit !== null ? $lit : ($after ? 0.5 : 0.0),
            'seed'  => $f,
        ];
        $dark = $lit !== null || $after || in_array($f, [33, 34, 71], true);
        $skullSt = [
            'outline' => $lit !== null ? 0.6 : 0.93 + 0.07 * sin(2 * M_PI * 5 * $t),
            'eyes'    => $dark ? 0.1 : 0.7 + 0.3 * (0.5 + 0.5 * sin(2 * M_PI * 2 * $t - M_PI / 2)),
        ];
        // The REC light blinks: on for just over half of each two seconds.
        $recOn = fmod($t * 4, 1.0) < 0.55;
    }
    if ($season) ig_neon_dying_title($im, 34, $margin, 108, IG_FONT_NEON_TITLE, $pink, $pinkGlow, $titleSt);
    else         ig_neon_text($im, 34, $margin, 108, IG_FONT_NEON_TITLE, 'CINEMA TEXAS', $pink, $pinkGlow);
    // December: the sign stutters after the lightning.
    if ($dec && $anim !== null) {
        if (in_array($anim['frame'], [106, 107, 110], true)) imagefilledrectangle($im, $margin - 8, 60, $margin + 250, 122, imagecolorallocatealpha($im, 0x0F, 0x13, 0x30, 38));
        $recOn = fmod($u * 12, 1.0) < 0.55;
    }

    // A recording-light dot — the one place this theme borrows red, since
    // nothing else reads "REC" like it does.
    if ($recOn) imagefilledellipse($im, $w - $margin - 58, 60, 12, 12, ig_hex($im, '#FF3355'));
    imagettftext($im, 20, 0, $w - $margin - 42, 66, $ink, IG_FONT_BODY, 'REC');

    // October: a neon skull in the header's empty right-hand side.
    if ($season) ig_neon_skull($im, $w - $margin - 95, 178, 68, $skullSt);

    $y = 175;
    imagettftext($im, 24, 0, $margin, $y, $cyan, IG_FONT_BODY, strtoupper('Today in Austin'));
    $y += 50;
    imagettftext($im, 40, 0, $margin, $y, $ink, IG_FONT_BODY, date('l, F j', $date));
    $y += 36;

    imagesetthickness($im, 3);
    imageline($im, $margin, $y, $w - $margin, $y, $cyanGlow);
    imagesetthickness($im, 1);
    imagefilledrectangle($im, $margin, $y, $w - $margin, $y + 1, $cyan);
    $y += 40;

    $geo   = ig_list_row_geometry(min(count($films), 10));
    $thumbW = $geo['thumbW'];
    $thumbH = $geo['thumbH'];
    $textX  = $margin + $thumbW + 28;
    $textMaxWidth = $w - $margin - $textX;

    $rowHeight = $geo['rowHeight'];
    $footerY   = $h - 60;
    $rows      = array_slice($films, 0, 10);
    $extra     = count($films) - count($rows);

    if (empty($films)) {
        imagettftext($im, 28, 0, $margin, $y, $muted, IG_FONT_BODY, 'Nothing scraped for today — check back later.');
    }

    foreach ($rows as $i => $film) {
        // Zebra banding — every other row gets a faintly lighter strip
        // behind it, the same trick a spreadsheet uses to keep a dense list
        // readable. No separate rule line between rows any more; the bands
        // themselves are the divider.
        if ($i % 2 === 1 && !$dec) {
            imagefilledrectangle($im, $margin, $y - 15, $w - $margin, $y + $rowHeight - 15, $stripe);
        }

        $thumb = ig_fetch_thumb($film['poster'], $thumbW, $thumbH);
        if ($thumb) {
            imagecopy($im, $thumb, $margin, $y, 0, 0, $thumbW, $thumbH);
            imagedestroy($thumb);
            imagerectangle($im, $margin, $y, $margin + $thumbW, $y + $thumbH, $cyan);
        } else {
            imagefilledrectangle($im, $margin, $y, $margin + $thumbW, $y + $thumbH, $placeholder);
            $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
            $initSize = max(18, (int) round($geo['titleSize'] * 0.9));
            $ibox = imagettfbbox($initSize, 0, IG_FONT_NEON_TITLE, $initial);
            $iw = $ibox[2] - $ibox[0];
            imagettftext($im, $initSize, 0, (int) ($margin + ($thumbW - $iw) / 2), $y + (int) ($thumbH / 2) + (int) round($initSize / 3), $muted, IG_FONT_NEON_TITLE, $initial);
        }

        // Space for the "w/ Org" tag is reserved before the title is fit,
        // not squeezed in after — otherwise a long title would always fill
        // the row and the tag would silently never have room to appear.
        $presentedWith = ig_presented_with($film['billing'] ?? null);
        $tagText = null;
        $tagW = 0;
        $tagSize = max(14, (int) round($geo['metaSize'] * 0.85));
        if ($presentedWith) {
            $tagText = ig_fit_text($presentedWith, IG_FONT_BODY, $tagSize, 200);
            $tagBox  = imagettfbbox($tagSize, 0, IG_FONT_BODY, $tagText);
            $tagW    = $tagBox[2] - $tagBox[0];
        }

        $printReserve = ig_print_tag_reserve($film, $geo['titleSize']);
        $title = ig_fit_text(mb_strtoupper($film['title']), IG_FONT_NEON_TITLE, $geo['titleSize'], $textMaxWidth - ($tagText ? $tagW + 14 : 0) - $printReserve);
        ig_neon_text($im, $geo['titleSize'], $textX, $y + $geo['titleOffsetY'], IG_FONT_NEON_TITLE, $title, $cyan, $cyanGlow);

        $titleBox = imagettfbbox($geo['titleSize'], 0, IG_FONT_NEON_TITLE, $title);
        $afterTitle = $textX + ($titleBox[2] - $titleBox[0]);
        if ($tagText) {
            imagettftext($im, $tagSize, 0, $afterTitle + 14, $y + $geo['titleOffsetY'], $muted, IG_FONT_BODY, $tagText);
            $afterTitle += 14 + $tagW;
        }
        // The print tag follows the title (and its "presented with" note, if it has one).
        if ($fmtTag = ig_print_format($film)) {
            $tagH = ig_print_tag_h($geo['titleSize']);
            ig_format_tag($im, $afterTitle + 16, $y + $geo['titleOffsetY'] - $geo['titleSize'] * 0.36 - $tagH / 2, $tagH, $fmtTag);
        }

        $row = ig_row_text($film, $geo['metaSize'], $textX, $afterTitle + ig_print_tag_reserve($film, $geo['titleSize']), $textMaxWidth);
        ig_row_draw($im, $row, $geo['metaSize'], $y + $geo['titleOffsetY'], $y + $geo['metaOffsetY'], $muted, $pink);

        $y += $rowHeight;
    }

    $totalMore = $extra + $moreCount;
    if ($totalMore > 0) {
        $label = "+{$totalMore} MORE";
        $midY  = $y + (int) round(($footerY - 30 - $y) / 2);
        $textY = $midY + 8;
        imagettftext($im, 28, 0, $margin, $textY, $pink, IG_FONT_BODY, $label);
        if ($moreCount > 0) {
            $box = imagettfbbox(28, 0, IG_FONT_BODY, $label);
            $tw  = $box[2] - $box[0];
            $ax  = $margin + $tw + 22;
            ig_draw_arrow($im, $ax, $textY - 12, $ax + 34, $pink);
        }
    }

    imagettftext($im, 22, 0, $margin, $footerY, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');

    // October: a graveyard along the ground, right of the footer line.
    if ($season) ig_neon_tombstones($im, $w - $margin - 340, $w - $margin, $h - 40, $anim);

    ig_scanlines($im, $w, $h, imagecolorallocatealpha($im, 0, 0, 0, 112));

    return $im;
}

// A split-flap departure board: monospaced font, four literal columns —
// TIME / TITLE / VENUE / STATUS — a dim LED-dot bezel instead of a themed
// border, and (unlike a real board) a poster thumbnail riding along in the
// TITLE column, the same thumbnail size every other theme uses, for some
// visual consistency across the picker. STATUS is decorative flavor text
// rather than real operational data (nothing here tracks delays), the same
// license the other themes take with a REC dot or a torn-paper edge —
// every row just reads "ON TIME" in green.
function ig_build_list_page_terminal(array $films, $date, $moreCount = 0) {
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    $bg          = ig_hex($im, '#0B0C0E');
    $ink         = ig_hex($im, '#EDEBE2');
    $muted       = ig_hex($im, '#6B6E73');
    $dim         = ig_hex($im, '#3A3D42');
    $divider     = ig_hex($im, '#26282C');
    $placeholder = ig_hex($im, '#1B1D20');
    $green       = ig_hex($im, '#5FD68C');
    $stripe      = ig_hex($im, '#111316');

    imagefill($im, 0, 0, $bg);
    ig_led_border($im, 24, 24, $w - 24, $h - 24, 26, $dim);

    $margin = 80;

    ig_tracked_text($im, 20, $margin, 110, IG_FONT_TERMINAL, 'CINEMA TEXAS', $muted, 8);
    ig_tracked_text($im, 40, $margin, 168, IG_FONT_TERMINAL, 'SHOWTIMES', $ink, 6);

    $y = 216;
    imagettftext($im, 24, 0, $margin, $y, $muted, IG_FONT_TERMINAL, strtoupper(date('l, F j', $date)));
    $y += 34;

    imagefilledrectangle($im, $margin, $y, $w - $margin, $y + 1, $divider);
    $y += 44;

    // Column x-positions — the header row and every data row share these,
    // so the whole page reads as one aligned table. TITLE's column carries
    // the poster thumbnail too; TIME/VENUE/STATUS stay text-only.
    $geo    = ig_list_row_geometry(min(count($films), 10));
    $thumbW = $geo['thumbW'];
    $thumbH = $geo['thumbH'];

    $colTime   = $margin;
    $colPoster = $margin + 120;
    $colTitle  = $colPoster + $thumbW + 20;
    $colVenue  = $colTitle + 270 + 20;
    $colStatus = $colVenue + 230 + 20;

    ig_tracked_text($im, 16, $colTime,   $y, IG_FONT_TERMINAL, 'TIME',   $dim, 4);
    ig_tracked_text($im, 16, $colTitle,  $y, IG_FONT_TERMINAL, 'TITLE',  $dim, 4);
    ig_tracked_text($im, 16, $colVenue,  $y, IG_FONT_TERMINAL, 'VENUE',  $dim, 4);
    ig_tracked_text($im, 16, $colStatus, $y, IG_FONT_TERMINAL, 'STATUS', $dim, 4);
    $y += 20;

    imagesetthickness($im, 2);
    imageline($im, $margin, $y, $w - $margin, $y, $divider);
    imagesetthickness($im, 1);
    $y += 30;

    $rowHeight = $geo['rowHeight'];
    $footerY   = $h - 60;
    $rows      = array_slice($films, 0, 10);
    $extra     = count($films) - count($rows);

    if (empty($films)) {
        imagettftext($im, 24, 0, $margin, $y + 40, $muted, IG_FONT_TERMINAL, 'NOTHING SCRAPED FOR TODAY — CHECK BACK LATER.');
    }

    // Terminal's columns are fixed-width (a table, not a thumbnail+text
    // block), much narrower than the text column every other theme gets —
    // so it can't just borrow the shared tier's title/meta sizes, which are
    // tuned for a nearly-full-width text block and would overrun these
    // columns and truncate. Its own font scale, indexed off the same tier,
    // stays modest enough to fit TIME (100px)/TITLE (270px)/VENUE (230px).
    static $terminalFonts = [
        1 => ['title' => 26, 'meta' => 18, 'venue' => 15],
        2 => ['title' => 22, 'meta' => 16, 'venue' => 13],
        3 => ['title' => 19, 'meta' => 15, 'venue' => 12],
        4 => ['title' => 17, 'meta' => 13, 'venue' => 11],
    ];
    $tf = $terminalFonts[$geo['tier']];
    $titleSize  = $tf['title'];
    $timeSize   = $tf['meta'];
    $venueSize  = $tf['venue'];
    $statusSize = $tf['meta'];

    $timeMaxWidth   = $colPoster - $colTime - 20;
    $titleMaxWidth  = $colVenue - $colTitle - 20;
    $venueMaxWidth  = $colStatus - $colVenue - 20;
    $statusMaxWidth = ($w - $margin) - $colStatus;

    $lastIndex = count($rows) - 1;
    foreach ($rows as $i => $film) {
        // Zebra banding, same technique as every other theme — a strip a
        // couple RGB points off the background, behind every other row.
        if ($i % 2 === 1) {
            imagefilledrectangle($im, $margin, $y - 15, $w - $margin, $y + $rowHeight - 15, $stripe);
        }

        $textY = $y + (int) round($thumbH / 2) + 8;

        $time = ig_fit_text(implode('/', array_map(fn($t) => date('g:iA', $t), $film['timestamps'] ?? [$film['timestamp']])), IG_FONT_TERMINAL, $timeSize, $timeMaxWidth);
        imagettftext($im, $timeSize, 0, $colTime, $textY, $ink, IG_FONT_TERMINAL, $time);

        $thumb = ig_fetch_thumb($film['poster'], $thumbW, $thumbH);
        if ($thumb) {
            imagecopy($im, $thumb, $colPoster, $y, 0, 0, $thumbW, $thumbH);
            imagedestroy($thumb);
            imagerectangle($im, $colPoster, $y, $colPoster + $thumbW, $y + $thumbH, $dim);
        } else {
            imagefilledrectangle($im, $colPoster, $y, $colPoster + $thumbW, $y + $thumbH, $placeholder);
            $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
            $initSize = max(18, (int) round($titleSize * 0.85));
            $ibox = imagettfbbox($initSize, 0, IG_FONT_TERMINAL, $initial);
            $iw = $ibox[2] - $ibox[0];
            imagettftext($im, $initSize, 0, (int) ($colPoster + ($thumbW - $iw) / 2), $y + (int) ($thumbH / 2) + (int) round($initSize / 3), $muted, IG_FONT_TERMINAL, $initial);
        }
        $title = ig_fit_text(mb_strtoupper($film['title']), IG_FONT_TERMINAL, $titleSize, $titleMaxWidth - ig_print_tag_reserve($film, $titleSize));
        imagettftext($im, $titleSize, 0, $colTitle, $textY, $ink, IG_FONT_TERMINAL, $title);
        ig_format_tag_title($im, $film, $colTitle, $textY, $titleSize, $title, IG_FONT_TERMINAL);

        $venue = ig_fit_text(mb_strtoupper($film['venue']), IG_FONT_TERMINAL, $venueSize, $venueMaxWidth);
        imagettftext($im, $venueSize, 0, $colVenue, $textY, $muted, IG_FONT_TERMINAL, $venue);

        imagettftext($im, $statusSize, 0, $colStatus, $textY, $green, IG_FONT_TERMINAL, ig_fit_text('ON TIME', IG_FONT_TERMINAL, $statusSize, $statusMaxWidth));

        $y += $rowHeight;
        if ($i < $lastIndex) {
            imagefilledrectangle($im, $margin, $y - 15, $w - $margin, $y - 14, $divider);
        }
    }

    $totalMore = $extra + $moreCount;
    if ($totalMore > 0) {
        $label = "+{$totalMore} MORE";
        $midY  = $y + (int) round(($footerY - 30 - $y) / 2);
        $textY = $midY + 8;
        imagettftext($im, 26, 0, $margin, $textY, $ink, IG_FONT_TERMINAL, $label);
        if ($moreCount > 0) {
            $box = imagettfbbox(26, 0, IG_FONT_TERMINAL, $label);
            $tw  = $box[2] - $box[0];
            $ax  = $margin + $tw + 22;
            ig_draw_arrow($im, $ax, $textY - 12, $ax + 34, $ink);
        }
    }

    ig_tracked_text($im, 18, $margin, $footerY, IG_FONT_TERMINAL, 'FULL SCHEDULE AT CINEMATX.NET', $muted, 3);

    return $im;
}

// ── December's darkroom: a night of the Geminids ────────────────────────────
// A quiet sky of twinkling stars, barely turning about the pole star in the header, with the
// Geminids going by now and then, over a ridge of Hill Country cedar. The meteors are the event and
// the stars stay out of their way. Everything is a function of $u, how far through the 48-second
// loop (0..1), so the loop closes.

const IG_NIGHT_LOOP  = 48.0;
const IG_NIGHT_STILL = 0.528;                      // a meteor in flight, off to the right of the listings
const IG_NIGHT_DRIFT = 7.0;                        // degrees a star turns about the pole in one loop
const IG_NIGHT_TAIL  = 2.4;                        // and the trace of that it leaves behind

// One dab of light, spread over the four pixels around ($x, $y) so that a thin trail stays smooth.
function ig_night_dab($im, $x, $y, $rgb, $a) {
    if ($a <= 0.004) return;
    $ix = (int) floor($x); $iy = (int) floor($y); $fx = $x - $ix; $fy = $y - $iy;
    if ($ix < 55 || $ix > 1024 || $iy < 0 || $iy > 1348) return;
    foreach ([[0, 0, (1 - $fx) * (1 - $fy)], [1, 0, $fx * (1 - $fy)], [0, 1, (1 - $fx) * $fy], [1, 1, $fx * $fy]] as [$dx, $dy, $w]) {
        $al = 127 - (int) round(127 * min(1.0, $a * $w * 1.45));
        if ($al < 127) imagesetpixel($im, $ix + $dx, $iy + $dy, ($al << 24) | $rgb);
    }
}

// A star: a soft round point, placed to the fraction of a pixel so that a slow one does not step.
function ig_night_point($im, $x, $y, $rad, $rgb, $a) {
    $reach = $rad + 2.8;
    for ($iy = (int) floor($y - $reach); $iy <= (int) ceil($y + $reach); $iy++) {
        if ($iy < 0 || $iy > 1348) continue;
        for ($ix = (int) floor($x - $reach); $ix <= (int) ceil($x + $reach); $ix++) {
            if ($ix < 55 || $ix > 1024) continue;
            $d = hypot($ix - $x, $iy - $y);
            $al = 127 - (int) round(127 * min(1.0, $a * max(min(1.0, max(0.0, $rad + 0.5 - $d)), 0.22 * max(0.0, 1 - $d / $reach))));
            if ($al < 127) imagesetpixel($im, $ix, $iy, ($al << 24) | $rgb);
        }
    }
}

// The stars. 'pole' is where they turn about and 'count' how many there are to go round it (most
// of them off the card). Each has its own place in the loop: it fades up, turns a few degrees and
// fades out again, never all together.
function ig_night_stars($im, $u, array $o) {
    [$px, $py] = $o['pole'];
    $drift = deg2rad(IG_NIGHT_DRIFT); $tail = deg2rad(IG_NIGHT_TAIL);
    // cream most often, then amber, now and then rust
    $tones = [0xF0E6D8, 0xF0E6D8, 0xF0E6D8, 0xF2C58A, 0xE08A3E, 0xC4532E];
    for ($i = 0; $i < $o['count']; $i++) {
        $h = fn($salt) => ig_rain_hash($i + 31, $salt);
        $r = 26 + 1440 * sqrt($h(1));
        $life = fmod($u + $h(7), 1.0);
        $a = 2 * M_PI * $h(2) + $drift * ($life - 0.5);
        $x = $px + $r * cos($a); $y = $py + $r * sin($a);
        if ($x < -60 || $x > 1140 || $y < -60 || $y > 1410) continue;
        $there = ig_rain_smooth($life / 0.10) * ig_rain_smooth((1 - $life) / 0.10);
        if ($there <= 0.01) continue;
        $mag = pow($h(3), 2.6);
        $rgb = $tones[(int) ($h(4) * 5.999)];
        $twinkle = 1 + 0.28 * sin(2 * M_PI * ((int) (14 + 30 * $h(5))) * $u + 7 * $h(6));
        $n = (int) ceil($r * $tail / 0.9);
        for ($k = 1; $k <= $n; $k++) {
            $q = $k / $n; $b = $a - $tail * $q;
            ig_night_dab($im, $px + $r * cos($b), $py + $r * sin($b), $rgb, 0.17 * (0.35 + 0.65 * $mag) * pow(1 - $q, 1.3) * $there);
        }
        ig_night_point($im, $x, $y, 0.7 + 1.4 * $mag, $rgb, (0.38 + 0.52 * $mag) * $there * $twinkle);
    }
    // the pole star, which stays where it is
    imagefilledellipse($im, $px, $py, 15, 15, (108 << 24) | 0xF2C58A);
    imagefilledellipse($im, $px, $py, 6, 6, 0xF0E6D8);
    $g = 15 + (int) round(3 * sin(2 * M_PI * 11 * $u));
    imageline($im, $px - $g, $py, $px + $g, $py, (82 << 24) | 0xF0E6D8);
    imageline($im, $px, $py - $g, $px, $py + $g, (82 << 24) | 0xF0E6D8);
}

// A meteor from ($x, $y), heading $deg, $len long: $q is how far through its flight (0..1), $fade
// how much is left of the train a bright one leaves behind.
function ig_night_meteor($im, $x, $y, $deg, $len, $q, $bright, $fade = 0.0) {
    $c = cos(deg2rad($deg)); $s = sin(deg2rad($deg));
    $stroke = function ($from, $to, $alpha, $wide) use ($im, $x, $y, $c, $s, $len) {
        $n = max(1, (int) ceil(abs($to - $from) * $len / 0.9));     // either direction: bright at $to
        for ($k = 0; $k <= $n; $k++) {
            $p = $k / $n; $d = ($from + ($to - $from) * $p) * $len;
            $w = $wide * (0.25 + 0.75 * $p);
            for ($j = -floor($w); $j <= floor($w); $j++) ig_night_dab($im, $x + $c * $d - $s * $j * 0.8, $y + $s * $d + $c * $j * 0.8, 0xFFF3E0, $alpha * $p * (1 - abs($j) / ($w + 1)));
        }
    };
    if ($fade > 0) { $stroke(0.18, 0.55, 0.24 * $fade, 1.0); $stroke(0.88, 0.55, 0.24 * $fade, 1.0); return; }   // the train thins at both ends
    if ($q <= 0 || $q >= 1) return;
    $head = min(1.0, $q * 1.25); $tail = max(0.0, $q * 1.5 - 0.5);
    if ($head <= $tail) return;
    $out = min(1.0, (1 - $q) * 4);
    $stroke($tail, $head, 0.95 * $bright * $out, 1.0 + 1.4 * $bright);
    $hx = (int) round($x + $c * $head * $len); $hy = (int) round($y + $s * $head * $len);
    if ($hx > 60 && $hx < 1020) {
        imagefilledellipse($im, $hx, $hy, (int) (15 * $bright), (int) (15 * $bright), ((127 - (int) (34 * $out)) << 24) | 0xF2C58A);
        imagefilledellipse($im, $hx, $hy, (int) (3 + 3 * $bright), (int) (3 + 3 * $bright), ((127 - (int) (127 * $out)) << 24) | 0xFFF8EE);
    }
}

// The Geminids: all of them come away from one point, high on the left.
function ig_night_geminids($im, $u) {
    $t = $u * IG_NIGHT_LOOP;
    // [at (s), from x, y, length, flight (s), brightness]
    foreach ([[3.8, 520, 430, 250, 0.8, 0.70], [11.2, 300, 760, 210, 0.7, 0.55], [17.6, 330, 250, 620, 1.5, 1.00], [24.9, 690, 620, 230, 0.8, 0.65],
              [30.4, 180, 560, 300, 0.9, 0.60], [37.7, 560, 880, 260, 0.8, 0.75], [43.1, 430, 330, 200, 0.7, 0.50]] as [$at, $x, $y, $len, $dur, $br]) {
        $age = fmod($t - $at + IG_NIGHT_LOOP, IG_NIGHT_LOOP);
        $deg = rad2deg(atan2($y - 40, $x - 40));
        if ($br >= 1.0 && $age > $dur * 0.7 && $age < $dur + 2.6) ig_night_meteor($im, $x, $y, $deg, $len, 0, $br, 1 - ig_rain_smooth(($age - $dur) / 2.6));
        if ($age < $dur) ig_night_meteor($im, $x, $y, $deg, $len, $age / $dur, $br);
    }
}

// Austin, a long way off: the UT Tower lit orange, the Capitol dome under its floodlights, and a
// few towers downtown (the Frost's glass crown, the stacked blocks of the Independent). Drawn on
// the ridge sheet at $k times size, $top down the card, with their feet left for the ridge to hide.
function ig_night_austin($big, $k, $top) {
    $col = fn($rgb, $a = 1.0) => imagecolorallocatealpha($big, ($rgb >> 16) & 255, ($rgb >> 8) & 255, $rgb & 255, 127 - (int) round(127 * $a));
    $X = fn($x) => (int) round($x * $k); $Y = fn($y) => (int) round(($y - $top) * $k);
    $box0 = $box = function ($x1, $y1, $x2, $y2, $c) use ($big, $X, $Y) { imagefilledrectangle($big, $X($x1), $Y($y1), $X($x2) - 1, $Y($y2) - 1, $c); };
    $poly0 = $poly = function (array $pts, $c) use ($big, $X, $Y) { $p = []; foreach ($pts as [$x, $y]) { $p[] = $X($x); $p[] = $Y($y); } imagefilledpolygon($big, $p, $c); };
    $oval0 = $oval = function ($x, $y, $w, $h, $c) use ($big, $X, $Y, $k) { imagefilledellipse($big, $X($x), $Y($y), (int) round($w * $k), (int) round($h * $k), $c); };
    $b = 1322;
    for ($i = 12; $i >= 1; $i--) $oval(652, $b - 4, 27 * $i, 13 * $i, $col(0xC4662A, 0.017));     // the city's own light

    // the UT Tower: the broad Main Building first, then the tower stepping up out of it, a clock
    // stage, an open belfry and a hipped roof, so that it reads as a building and not a column
    // It stands off to the left of the Capitol and farther back, so it is drawn smaller and a little
    // dimmer, with the Capitol's wing just overlapping its right foot.
    $x = 558; $sc = 0.68; $dim = fn($rgb) => $col((((int) (($rgb >> 16 & 255) * 0.84)) << 16) | (((int) (($rgb >> 8 & 255) * 0.84)) << 8) | (int) (($rgb & 255) * 0.84));
    $box = fn($x1, $y1, $x2, $y2, $c) => $box0($x + ($x1 - $x) * $sc, $b - ($b - $y1) * $sc, $x + ($x2 - $x) * $sc, $b - ($b - $y2) * $sc, $c);
    $poly = fn(array $pts, $c) => $poly0(array_map(fn($q) => [$x + ($q[0] - $x) * $sc, $b - ($b - $q[1]) * $sc], $pts), $c);
    $oval = fn($cx, $cy, $w, $h, $c) => $oval0($x + ($cx - $x) * $sc, $b - ($b - $cy) * $sc, $w * $sc, $h * $sc, $c);
    $stone = $dim(0x8E4410); $lit = $dim(0xC8620F); $dark = $dim(0x3A1D0C); $wall = $dim(0x6A3A1C); $band = $dim(0xA85212);
    $box($x - 37, $b - 24, $x + 37, $b, $wall); $box($x - 37, $b - 25.4, $x + 37, $b - 24, $stone);
    for ($dx = -33; $dx <= 33; $dx += 5.5) if (abs($dx) > 17) $box($x + $dx - 0.8, $b - 20, $x + $dx + 0.8, $b - 9, $dark);
    $box($x - 21, $b - 36, $x + 21, $b - 24, $wall); $box($x - 21, $b - 37.4, $x + 21, $b - 36, $stone);
    for ($dx = -15; $dx <= 15; $dx += 5) $box($x + $dx - 0.8, $b - 33, $x + $dx + 0.8, $b - 24, $dark);
    $box($x - 15, $b - 46, $x + 15, $b - 37, $wall); $box($x - 15, $b - 47.4, $x + 15, $b - 46, $stone);
    $box($x - 11, $b - 82, $x + 11, $b - 47, $stone);                                        // the shaft
    foreach ([-5.5, 5.5] as $dx) $box($x + $dx - 0.9, $b - 78, $x + $dx + 0.9, $b - 52, $dark);
    $box($x - 13, $b - 85, $x + 13, $b - 82, $band);
    $box($x - 11.5, $b - 98, $x + 11.5, $b - 85, $lit);                                      // the clock stage
    $oval($x, $b - 91.5, 6.4, 6.4, $dim(0xFFE2B8));
    $box($x - 13, $b - 100, $x + 13, $b - 98, $band);
    $box($x - 10, $b - 111, $x + 10, $b - 100, $lit);                                        // the belfry
    foreach ([-6, 0, 6] as $dx) $box($x + $dx - 1.3, $b - 109, $x + $dx + 1.3, $b - 102, $dark);
    $poly([[$x - 12, $b - 111], [$x - 4, $b - 121], [$x + 4, $b - 121], [$x + 12, $b - 111]], $band);
    $box($x - 2.6, $b - 126, $x + 2.6, $b - 121, $lit); $box($x - 0.6, $b - 131, $x + 0.6, $b - 126, $lit);

    $box = $box0; $poly = $poly0; $oval = $oval0;

    // the Capitol
    $x = 636; $rose = $col(0x7E594B); $pale = $col(0x9C7466); $shade = $col(0x3A261F);
    $box($x - 56, $b - 31, $x + 56, $b, $rose); $box($x - 56, $b - 33, $x + 56, $b - 31, $pale);
    for ($dx = -50; $dx <= 50; $dx += 7) if (abs($dx) > 20) $box($x + $dx - 1, $b - 28, $x + $dx + 1.4, $b - 18, $shade);
    $box($x - 19, $b - 40, $x + 19, $b, $pale);
    $poly([[$x - 20, $b - 40], [$x, $b - 49], [$x + 20, $b - 40]], $pale);
    for ($dx = -14; $dx <= 14; $dx += 5.6) $box($x + $dx - 0.9, $b - 38, $x + $dx + 1.1, $b - 20, $shade);
    $box($x - 15, $b - 62, $x + 15, $b - 45, $rose); $box($x - 17, $b - 63, $x + 17, $b - 60, $pale);
    for ($dx = -11; $dx <= 11; $dx += 4.4) $box($x + $dx - 0.8, $b - 59, $x + $dx + 0.8, $b - 48, $shade);
    $box($x - 12, $b - 70, $x + 12, $b - 63, $rose);
    imagefilledarc($big, $X($x), $Y($b - 70), $X(25), $X(40), 180, 360, $pale, IMG_ARC_PIE);
    foreach ([-6, 0, 6] as $dx) imageline($big, $X($x + $dx), $Y($b - 71), $X($x + $dx * 0.25), $Y($b - 89), $rose);
    $box($x - 4, $b - 99, $x + 4, $b - 89, $pale); $box($x - 1.2, $b - 97, $x + 1.2, $b - 91, $shade);
    $oval($x, $b - 99, 8, 6, $pale);
    $box($x - 0.8, $b - 110, $x + 0.8, $b - 101, $pale); $oval($x, $b - 111, 3.4, 3.4, $col(0xFFE9C8));

    // downtown
    $glass = $col(0x34272A); $edge = $col(0x5A4546);
    $windows = function ($x1, $x2, $y1, $y2, $seed) use ($box, $col) {
        $n = 0;
        for ($y = $y1; $y < $y2; $y += 5) for ($x = $x1 + 2; $x < $x2 - 2; $x += 4.5) {
            $r = ig_rain_hash(++$n, $seed);
            if ($r > 0.66) $box($x, $y, $x + 1.7, $y + 1.9, $col($r > 0.93 ? 0xBFD3E6 : 0xE8A862, 0.45 + 1.4 * ($r - 0.66)));
        }
    };
    foreach ([[698, 714, 46, 3], [767, 782, 62, 11]] as [$x1, $x2, $ht, $seed]) { $box($x1, $b - $ht, $x2, $b, $glass); $box($x1, $b - $ht, $x2, $b - $ht + 1.2, $edge); $windows($x1, $x2, $b - $ht + 4, $b - 14, $seed); }
    // the Frost: a shaft with its folded crown
    $box(716, $b - 84, 740, $b, $glass); $windows(716, 740, $b - 78, $b - 14, 5);
    $poly([[716, $b - 84], [718.5, $b - 102], [728, $b - 92], [737.5, $b - 102], [740, $b - 84]], $col(0x8FA6B8, 0.92));
    $poly([[722, $b - 84], [728, $b - 110], [734, $b - 84]], $col(0xC4D6E4, 0.95));
    imageline($big, $X(728), $Y($b - 109), $X(728), $Y($b - 84), $col(0x6D8496));
    // the Independent: slabs set this way and that
    foreach ([[746, 765, 0, 46, 7], [742, 761, 46, 70, 8], [748, 767, 70, 96, 9], [744, 760, 96, 114, 10]] as [$x1, $x2, $lo, $hi, $seed]) {
        $box($x1, $b - $hi, $x2, $b - $lo, $glass); $box($x1, $b - $hi, $x2, $b - $hi + 1.4, $edge); $windows($x1, $x2, $b - $hi + 4, $b - max(14, $lo), $seed);
    }
}

// One of Austin's moonlight towers: a thin guyed lattice with its ring of lamps, standing at $x
// with its foot at $base and $ht tall.
function ig_night_moontower($big, $k, $top, $x, $base, $ht) {
    $col = fn($rgb, $a = 1.0) => imagecolorallocatealpha($big, ($rgb >> 16) & 255, ($rgb >> 8) & 255, $rgb & 255, 127 - (int) round(127 * $a));
    $line = function ($x1, $y1, $x2, $y2, $w, $c) use ($big, $k, $top) {
        imagesetthickness($big, max(1, (int) round($w * $k)));
        imageline($big, (int) round($x1 * $k), (int) round(($y1 - $top) * $k), (int) round($x2 * $k), (int) round(($y2 - $top) * $k), $c);
        imagesetthickness($big, 1);
    };
    $oval = function ($cx, $cy, $w, $h, $c) use ($big, $k, $top) { imagefilledellipse($big, (int) round($cx * $k), (int) round(($cy - $top) * $k), (int) round($w * $k), (int) round($h * $k), $c); };
    $head = $base - $ht; $S = $ht / 114;                                        // drawn for 114, scaled to $ht
    for ($i = 10; $i >= 1; $i--) $oval($x, $head, 8 * $S * $i, 5.4 * $S * $i, $col(0xB9D2F2, 0.022));       // the "moonlight"
    $steel = $col(0x8C8A8C); $wire = $col(0x8C8A8C, 0.34);
    foreach ([-38 * $S, 38 * $S] as $dx) $line($x, $head + 30 * $S, $x + $dx, $base, 0.8, $wire);
    $half = fn($t) => $S * (2.6 + 5.0 * $t);                                          // half-width, $t from the head down
    $line($x - $half(0), $head + 4 * $S, $x - $half(1), $base, 1.3, $steel);
    $line($x + $half(0), $head + 4 * $S, $x + $half(1), $base, 1.3, $steel);
    $n = max(4, (int) ($ht / 8));
    for ($i = 0; $i < $n; $i++) {
        $t0 = $i / $n; $t1 = ($i + 1) / $n; $y0 = $head + 4 * $S + ($base - $head - 4 * $S) * $t0; $y1 = $head + 4 * $S + ($base - $head - 4 * $S) * $t1; $s = $i % 2 ? 1 : -1;
        $line($x - $s * $half($t0), $y0, $x + $s * $half($t1), $y1, 0.8, $steel);
        $line($x - $half($t1), $y1, $x + $half($t1), $y1, 0.7, $steel);
    }
    $line($x - 15 * $S, $head + 3 * $S, $x + 15 * $S, $head + 3 * $S, 1.3, $steel);
    $line($x - 15 * $S, $head + 3 * $S, $x, $head - 7 * $S, 0.8, $steel); $line($x + 15 * $S, $head + 3 * $S, $x, $head - 7 * $S, 0.8, $steel);
    foreach ([[-15, 4.5], [-9, 6.2], [-3.2, 7.2], [3.2, 7.2], [9, 6.2], [15, 4.5]] as [$dx, $dy]) {
        $oval($x + $dx * $S, $head + $dy * $S, 8.5 * $S, 8.5 * $S, $col(0xCFE2FF, 0.28));
        $oval($x + $dx * $S, $head + $dy * $S, max(2.6, 4.0 * $S), max(2.6, 4.0 * $S), $col(0xF4F9FF));
    }
}

// The ridge the camera looks over: the town's low glow with Austin standing in it, a moonlight
// tower, then cedar and live oak against it all. It does not move, so it is painted once.
function ig_night_ridge($im) {
    static $sheet = null;
    $top = 1100; $H = 1350 - $top;
    if ($sheet === null) {
        $k = 3; $W = 1080;
        $big = imagecreatetruecolor($W * $k, $H * $k); imagesavealpha($big, true); imagealphablending($big, false);
        imagefill($big, 0, 0, imagecolorallocatealpha($big, 0x07, 0x05, 0x04, 127));
        imagealphablending($big, true);
        for ($y = 1150; $y < 1350; $y += 1) {                            // the glow, warmest at the skyline
            $a = 0.30 * pow(min(1.0, ($y - 1150) / 170), 2.2);
            imagefilledrectangle($big, 0, ($y - $top) * $k, $W * $k, ($y - $top + 1) * $k - 1, imagecolorallocatealpha($big, 0xB3, 0x4E, 0x1E, 127 - (int) round(127 * $a)));
        }
        ig_night_austin($big, $k, $top);
        $black = imagecolorallocate($big, 0x08, 0x06, 0x05);
        $line = fn($x) => 1322 - 30 * ig_rain_smooth(($x - 500) / 420) + 4 * sin($x / 61) + 2.5 * sin($x / 19 + 2);
        ig_night_moontower($big, $k, $top, 874, $line(874) + 6, 76);
        $pts = [0, $H * $k];
        for ($x = 0; $x <= $W; $x += 6) { $pts[] = $x * $k; $pts[] = (int) (($line($x) - $top) * $k); }
        $pts[] = $W * $k; $pts[] = $H * $k;
        imagefilledpolygon($big, $pts, $black);
        $tuft = function ($cx, $cy, $rx, $ry, $seed) use ($big, $black, $k, $top) {       // a ragged mass of foliage
            $p = [];
            for ($i = 0; $i < 46; $i++) {
                $a = 2 * M_PI * $i / 46; $j = 0.72 + 0.44 * ig_rain_hash($i, $seed) + ($i % 2 ? 0.10 : -0.08);
                $p[] = (int) (($cx + $rx * $j * cos($a)) * $k); $p[] = (int) (($cy - $top + $ry * $j * sin($a)) * $k);
            }
            imagefilledpolygon($big, $p, $black);
        };
        // cedars: narrow, pointed, heaped up in tiers
        foreach ([[96, 24, 10], [142, 15, 8], [590, 11, 9], [682, 9, 8], [842, 38, 16], [868, 44, 18], [915, 112, 30], [962, 80, 24], [1004, 58, 20], [752, 20, 9]] as $n => [$x, $ht, $wd]) {
            $base = $line($x) + 5;
            for ($t = 0; $t < 5; $t++) $tuft($x + 4 * (ig_rain_hash($t, $n + 3) - 0.5), $base - $ht * (0.12 + 0.19 * $t), $wd * (1.05 - 0.19 * $t), $ht * 0.16, $n * 7 + $t);
        }
        // a live oak: wide and low
        $tuft(792, $line(792) - 28, 42, 19, 91); $tuft(764, $line(764) - 18, 28, 14, 92); $tuft(825, $line(825) - 17, 30, 14, 93);
        imagefilledrectangle($big, 790 * $k, (int) (($line(792) - 20 - $top) * $k), 797 * $k, (int) (($line(792) + 6 - $top) * $k), $black);
        $sheet = imagecreatetruecolor($W, $H); imagesavealpha($sheet, true); imagealphablending($sheet, false);
        imagecopyresampled($sheet, $big, 0, 0, 0, 0, $W, $H, $W * $k, $H * $k);
        imagedestroy($big);
    }
    imagecopy($im, $sheet, 0, $top, 0, 0, 1080, $H);
}

// The whole night, over whatever is on the page already.
function ig_night_scene($im, $u, array $o = []) {
    $o += ['pole' => [806, 192], 'count' => 920, 'meteors' => true];
    ig_night_stars($im, $u, $o);
    if ($o['meteors']) ig_night_geminids($im, $u);
    ig_night_ridge($im);
}

// A darkroom at safelight — near-black and warm rather than neon's cool
// purple-black, sprocket-hole filmstrip edges instead of a bordering frame,
// a stencilled title face like a film can's own lettering, and everything
// in one warm red/amber/cream family rather than a multi-hue palette: a
// real safelight only ever shows one color — but posters stay untinted, full
// color, like Neon's (unlike Zine's pink duotone or Newsprint's grayscale),
// since a printed still isn't what's under the safelight, the film is.
function ig_build_list_page_darkroom(array $films, $date, $moreCount = 0, $anim = null) {
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    $bg          = ig_hex($im, '#120D0A');
    $strip       = ig_hex($im, '#1D1611');
    $ink         = ig_hex($im, '#F0E6D8');
    $amber       = ig_hex($im, '#E08A3E');
    $rust        = ig_hex($im, '#B33B1E');
    $muted       = ig_hex($im, '#8A7D6E');
    $placeholder = ig_hex($im, '#241C15');
    $stripe      = ig_hex($im, '#191209');

    imagefill($im, 0, 0, $bg);

    $margin = 100;
    $dec = ig_december($date);

    // December: the zebra stripes go down first, then the night sky over them, and all that is
    // written goes on top of both.
    if ($dec) {
        $g = ig_list_row_geometry(min(count($films), 10));
        foreach (array_slice($films, 0, 10) as $i => $_) {
            if ($i % 2 === 1) { $sy = 301 + $i * $g['rowHeight']; imagefilledrectangle($im, $margin, $sy - 15, $w - $margin, $sy + $g['rowHeight'] - 15, $stripe); }
        }
        ig_night_scene($im, $anim !== null ? ($anim['frame'] % $anim['frames']) / $anim['frames'] : IG_NIGHT_STILL);
    }

    ig_sprocket_edge($im, 0, $h, 56, $strip, $bg);
    ig_sprocket_edge($im, $w - 56, $h, 56, $strip, $bg);

    if ($dec) {
        ig_cold_halo($im, 28, $margin, 110, IG_FONT_DARKROOM_TITLE, 'CINEMA TEXAS', $bg);
        ig_cold_halo($im, 24, $margin, 175, IG_FONT_BODY, strtoupper("Today's Reel"), $bg);
        ig_cold_halo($im, 44, $margin, 225, IG_FONT_DARKROOM_TITLE, date('l, F j', $date), $bg, 5);
    }

    imagettftext($im, 28, 0, $margin, 110, $ink, IG_FONT_DARKROOM_TITLE, 'CINEMA TEXAS');
    $stampBox = imagettfbbox(28, 0, IG_FONT_DARKROOM_TITLE, 'CINEMA TEXAS');
    imagefilledrectangle($im, $margin, 122, $margin + ($stampBox[2] - $stampBox[0]), 124, $amber);

    if (!$dec) ig_leader_mark($im, $w - $margin - 30, 70, 28, $amber);   // December: the pole star has the corner

    // October: spirit photography. Prints pile up in the header's empty right
    // side, each landing on the last at its own angle, and slit-eyed pairs watch
    // from a few of the film edges' sprocket holes. Animated (four 8s cycles,
    // one print each): a white flash, the new print dropping onto the pile and
    // coming up in the developer; each pair of eyes opens out of the dark for a
    // stretch, blinks and looks about; and the loop of film in the footer —
    // 4-3-2-1, then a ghost coming down a hall — goes once around every two
    // prints, its speed building and easing off, with no relation to the flashes.
    // (The leader mark stays still.) The video ends on the finished pile of
    // four, which the first flash clears.
    // November keeps the film edges and the footer film but not the prints: leaves
    // drift down the edges instead of eyes watching from them, and a leaf falls through
    // the lamplight where the ghost came down the hall. (The reel's timing below is shared.)
    $oct = ig_halloween_season($date); $nov = ig_november($date); $season = $oct || $nov;
    $eyeSt = []; $reelP = 6.0; $flash = 0.0;
    $eyeSpots = [[28, 224, 6, 40, 22], [28, 608, 28, 70, 50], [28, 992, 52, 90, 74], [1052, 416, 14, 56, 38], [1052, 864, 40, 84, 62]];
    foreach ($eyeSpots as $k => $_) $eyeSt[$k] = ['level' => 1.0, 'open' => 1.0, 'look' => 0];
    // The four pictures, in the order they are printed — each a famous picture
    // with an October character in the lead — and where each one lands on the
    // pile: [dx, dy, degrees].
    $pics = [['scream', 'booooo'], ['sonofman', 'son of pumpkin'], ['psycho', 'vacancy'], ['gothic', 'american ghoulish']];
    $pile = [[-5, 7, -9], [6, -3, 5], [-3, -7, -4], [5, 4, 7]];
    // What is on the pile, bottom to top: [picture, develop, milk, lift, tilt].
    // The still shows all four, finished.
    $stack = [[0, 1.0, 0.0, 0, 0], [1, 1.0, 0.0, 0, 0], [2, 1.0, 0.0, 0, 0], [3, 1.0, 0.0, 0, 0]];
    if ($anim !== null && $season) {
        $f = $anim['frame'] % IG_ANIM_FRAMES; $t = $f / IG_ANIM_FRAMES;
        $cyc = intdiv($anim['frame'], IG_ANIM_FRAMES) % 4;
        $flash = $f === 5 ? 1.0 : ($f === 4 ? 0.4 : ($f === 6 ? 0.5 : 0.0));
        // Until the flash at frame 5 the pile is what the last cycle left —
        // and at the start of the video that is all four finished prints, so
        // the wrap does not pop. At the flash the new print drops onto the pile
        // (the first one of the video replaces the whole pile, behind the
        // glare), a little above and askew and settling over four frames.
        $stack = [];
        if ($f < 5 && $cyc === 0) $stack = [[0, 1.0, 0.0, 0, 0], [1, 1.0, 0.0, 0, 0], [2, 1.0, 0.0, 0, 0], [3, 1.0, 0.0, 0, 0]];
        else for ($i = 0; $i < $cyc; $i++) $stack[] = [$i, 1.0, 0.0, 0, 0];
        // The flash glares across the whole pile as it goes off, fading.
        $glare = $f === 4 ? 0.55 : ($f === 5 ? 0.35 : ($f === 6 ? 0.15 : 0.0));
        foreach ($stack as &$pr) $pr[2] = $glare;
        unset($pr);
        if ($f >= 5) {
            // The print itself, as an instant photo develops: a milky cloud
            // for a second, then the cloud clears and the picture comes up
            // through it, outlines first.
            $milk = $f === 5 ? 1.0 : ($f < 20 ? 0.92 : ($f <= 60 ? 0.92 * (1 - ig_ease(($f - 20) / 40)) : 0.0));
            $dv   = $f < 26 ? 0.0 : ($f <= 60 ? ig_ease(($f - 26) / 34) : 1.0);
            $e    = ig_ease(min(1.0, ($f - 5) / 4));
            $stack[] = [$cyc, $dv, $milk, -24 * (1 - $e), 6 * (1 - $e)];
        }
        foreach ($eyeSpots as $k => [$ex, $ey, $a0, $a1, $blink]) {
            $lv = $f < $a0 || $f > $a1 ? 0.0 : min(1.0, ($f - $a0) / 4, ($a1 - $f) / 4);
            $eyeSt[$k] = ['level' => $lv, 'open' => in_array($f, [$blink, $blink + 1], true) ? 0.1 : 1.0, 'look' => (int) round(2 * sin(2 * M_PI * 2 * $t + $k * 1.3))];
        }
        // The film goes once around its eight frames every two cycles (16s),
        // slowest at the turn of the loop and quickest in the middle of the
        // go-round: speed 0.35 + 0.65 * (1 - cos 2 pi u) / 2, so there is no
        // jerk where one go-round meets the next, and since the film is a loop
        // eight frames on looks like none.
        $ur = fmod($anim['frame'], 2 * IG_ANIM_FRAMES) / (2 * IG_ANIM_FRAMES);
        $reelP = IG_REEL_FRAMES * (0.35 * $ur + 0.65 * ($ur - sin(2 * M_PI * $ur) / (2 * M_PI)));
    }
    if ($oct) {
        foreach ($stack as $si => [$pi, $pdv, $pmilk, $plift, $ptilt]) {
            [$jx, $jy, $ja] = $pile[$pi];
            ig_darkroom_print($im, 840 + $jx, 165 + $jy + $plift, $ja + $ptilt, $pdv, $pmilk, $si === count($stack) - 1 ? $flash : 0.0, $pics[$pi][0], $pics[$pi][1]);
        }
        foreach ($eyeSpots as $k => [$ex, $ey]) ig_sprocket_eyes($im, $ex, $ey, $eyeSt[$k]['level'], $eyeSt[$k]['open'], $eyeSt[$k]['look']);
    } elseif ($nov) {
        ig_darkroom_leaves($im, $h, $anim);
    }

    $y = 175;
    imagettftext($im, 24, 0, $margin, $y, $amber, IG_FONT_BODY, strtoupper("Today's Reel"));
    $y += 50;
    $amberGlow = imagecolorallocatealpha($im, 0xE0, 0x8A, 0x3E, 105);
    ig_neon_text($im, 44, $margin, $y, IG_FONT_DARKROOM_TITLE, date('l, F j', $date), $ink, $amberGlow);
    $y += 36;
    ig_dashed_line($im, $margin, $w - $margin, $y, $rust, 12, 8);
    $y += 40;

    $geo   = ig_list_row_geometry(min(count($films), 10));
    $thumbW = $geo['thumbW'];
    $thumbH = $geo['thumbH'];
    $textX  = $margin + $thumbW + 28;
    $textMaxWidth = $w - $margin - $textX;

    $rowHeight = $geo['rowHeight'];
    $footerY   = $h - 60;
    $rows      = array_slice($films, 0, 10);
    $extra     = count($films) - count($rows);

    if (empty($films)) {
        imagettftext($im, 28, 0, $margin, $y, $muted, IG_FONT_BODY, 'Nothing scraped for today — check back later.');
    }

    $lastIndex = count($rows) - 1;
    foreach ($rows as $i => $film) {
        // Zebra banding, same technique as every other theme — a strip a
        // couple RGB points off the background, behind every other row.
        if (!$dec && $i % 2 === 1) {
            imagefilledrectangle($im, $margin, $y - 15, $w - $margin, $y + $rowHeight - 15, $stripe);
        }

        $thumb = ig_fetch_thumb($film['poster'], $thumbW, $thumbH);
        if ($thumb) {
            imagecopy($im, $thumb, $margin, $y, 0, 0, $thumbW, $thumbH);
            imagedestroy($thumb);
        } else {
            imagefilledrectangle($im, $margin, $y, $margin + $thumbW, $y + $thumbH, $placeholder);
            $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
            $initSize = max(20, (int) round($geo['titleSize'] * 1.2));
            $ibox = imagettfbbox($initSize, 0, IG_FONT_DARKROOM_TITLE, $initial);
            $iw = $ibox[2] - $ibox[0];
            imagettftext($im, $initSize, 0, (int) ($margin + ($thumbW - $iw) / 2), $y + (int) ($thumbH / 2) + (int) round($initSize / 3), $muted, IG_FONT_DARKROOM_TITLE, $initial);
        }

        $title = ig_fit_text(mb_strtoupper($film['title']), IG_FONT_DARKROOM_TITLE, $geo['titleSize'], $textMaxWidth - ig_print_tag_reserve($film, $geo['titleSize']));

        $row = ig_row_text($film, $geo['metaSize'], $textX, ig_row_title_end($film, $geo['titleSize'], IG_FONT_DARKROOM_TITLE, $title, $textX), $textMaxWidth);

        if ($dec) {   // a margin of the row's own dark about the type, every line's before any of it
            $ground = $i % 2 === 1 ? $stripe : $bg;
            ig_cold_halo($im, $geo['titleSize'], $textX, $y + $geo['titleOffsetY'], IG_FONT_DARKROOM_TITLE, $title, $ground);
            ig_row_draw($im, $row, $geo['metaSize'], $y + $geo['titleOffsetY'], $y + $geo['metaOffsetY'], null, null, null, $ground);
        }
        imagettftext($im, $geo['titleSize'], 0, $textX, $y + $geo['titleOffsetY'], $amber, IG_FONT_DARKROOM_TITLE, $title);
        ig_format_tag_title($im, $film, $textX, $y + $geo['titleOffsetY'], $geo['titleSize'], $title, IG_FONT_DARKROOM_TITLE);
        ig_row_draw($im, $row, $geo['metaSize'], $y + $geo['titleOffsetY'], $y + $geo['metaOffsetY'], $dec ? ig_hex($im, '#A89A89') : $muted, $dec ? ig_hex($im, '#D4552F') : $rust);

        $y += $rowHeight;
        if ($i < $lastIndex) {
            ig_dashed_line($im, $margin, $w - $margin, $y - 15, $strip, 12, 8);
        }
    }

    $totalMore = $extra + $moreCount;
    if ($totalMore > 0) {
        $label = "+{$totalMore} MORE";
        $midY  = $y + (int) round(($footerY - 30 - $y) / 2);
        $textY = $midY + 8;
        if ($dec) ig_cold_halo($im, 28, $margin, $textY, IG_FONT_BODY, $label, $bg, 4);
        imagettftext($im, 28, 0, $margin, $textY, $amber, IG_FONT_BODY, $label);
        if ($moreCount > 0) {
            $box = imagettfbbox(28, 0, IG_FONT_BODY, $label);
            $tw  = $box[2] - $box[0];
            $ax  = $margin + $tw + 22;
            ig_draw_arrow($im, $ax, $textY - 12, $ax + 34, $amber);
        }
    }

    imagettftext($im, 22, 0, $margin, $footerY, $dec ? ig_hex($im, '#A89A89') : $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');

    if ($season) {
        ig_darkroom_reel($im, 600, 1226, 980, 1304, $reelP, $nov);
    }

    return $im;
}

// ── Evening in Austin, October ───────────────────────────────────────────
//
// The golden-hour sky becomes an October dusk: a blood moon rising behind the
// hills, a live oak and one of Austin's Moonlight Towers in silhouette, the
// stars coming out, and bats leaving the bridge. The one shared scene is used
// by the list page (tall, animated) and the spotlight pages (a thin band).
//
// Animated, it is a 24s loop (288 frames, 12 fps on twos): the stars twinkle, the
// moon's glow slowly breathes, a stream of bats crosses the sky, the tower's
// lamps buzz and flicker out for a moment — the Moonlight Towers are the most
// haunted-looking thing in town — and a tumbleweed rolls and hops across the
// bottom of the page, twice. Every motion is a function of the frame number
// alone, so the loop joins up, and a still is the same scene at frame 48.
const IG_AUSTIN_LOOP = 288;
const IG_AUSTIN_STILL_FRAME = 48;

// Top of the hills at column $x — the rolling skyline everything stands on.
function ig_austin_ground_y($x, $y0, $sh) {
    $s = $sh / 170;
    return $y0 + $sh - (int) round((12 + 5 * sin($x / 150) + 3 * sin($x / 47 + 1)) * $s);
}

// Stars that come and go, each on its own period (all divide the 288-frame loop).
function ig_austin_stars($im, $w, $y0, $maxH, $count, $f) {
    $periods = [24, 36, 48, 72];
    for ($i = 0; $i < $count; $i++) {
        $x  = crc32("asx$i") % $w;
        $y  = $y0 + 6 + crc32("asy$i") % max(1, $maxH);
        $p  = $periods[$i % 4];
        $ph = crc32("asp$i") % $p;
        $lv = 0.5 + 0.5 * cos(2 * M_PI * (intdiv($f, 2) * 2 + $ph) / $p);
        $lv = round($lv * 4) / 4;
        $c  = imagecolorallocatealpha($im, 0xFF, 0xF1, 0xD6, 127 - (int) round(105 * $lv));
        imagefilledrectangle($im, $x, $y, $x + 1, $y + 1, $c);
        if ($i % 5 === 0 && $lv >= 0.75) {
            imageline($im, $x - 3, $y, $x + 4, $y, $c);
            imageline($im, $x, $y - 3, $x, $y + 4, $c);
        }
    }
}

// The zodiac constellation for the post's date (Oct 1-22 Libra, 23-31 Scorpio),
// as stars in a 0..1 box and the lines joining them. [x, y, size, red?]
function ig_austin_sign($date) {
    return (int) date('j', $date) >= 23 ? 'scorpio' : 'libra';
}

function ig_austin_constellation($im, $sign, $x0, $y0, $w, $h, $s, $f) {
    if ($sign === 'scorpio') {
        $stars = [[0.04, 0.00, 2], [0.14, 0.14, 2], [0.06, 0.32, 1], [0.26, 0.30, 1], [0.34, 0.40, 3], [0.42, 0.58, 1], [0.52, 0.74, 2], [0.64, 0.88, 2],
                  [0.80, 0.96, 2], [0.94, 0.88, 2], [1.00, 0.72, 2], [0.95, 0.58, 1], [0.86, 0.54, 2]];
        $lines = [[0, 1], [1, 2], [1, 3], [3, 4], [4, 5], [5, 6], [6, 7], [7, 8], [8, 9], [9, 10], [10, 11], [11, 12]];
        $red = 4;
    } else {
        $stars = [[0.00, 0.30, 1], [0.18, 0.62, 3], [0.60, 0.08, 3], [0.92, 0.50, 2], [0.34, 0.98, 1], [0.80, 0.98, 1]];
        $lines = [[0, 1], [1, 2], [2, 3], [1, 3], [1, 4], [3, 5]];
        $red = -1;
    }
    $px = fn($st) => [(int) round($x0 + $st[0] * $w), (int) round($y0 + $st[1] * $h)];
    $line = imagecolorallocatealpha($im, 0xFF, 0xF1, 0xD6, 96);
    foreach ($lines as [$a, $b]) {
        [$ax, $ay] = $px($stars[$a]); [$bx, $by] = $px($stars[$b]);
        imageline($im, $ax, $ay, $bx, $by, $line);
    }
    foreach ($stars as $i => $st) {
        [$cx, $cy] = $px($st);
        $period = [48, 144, 36][$i % 3];
        $lv = round((0.8 + 0.2 * cos(2 * M_PI * (intdiv($f, 2) * 2 + $i * 11) / $period)) * 8) / 8;
        $rgb = $i === $red ? [0xFF, 0x8A, 0x6A] : [0xFF, 0xF1, 0xD6];
        $r = max(2, (int) round((1 + $st[2]) * 1.6 * $s));
        imagefilledellipse($im, $cx, $cy, $r * 4, $r * 4, imagecolorallocatealpha($im, $rgb[0], $rgb[1], $rgb[2], 124 - (int) round(10 * $lv)));
        imagefilledellipse($im, $cx, $cy, $r * 2 + 2, $r * 2 + 2, imagecolorallocatealpha($im, $rgb[0], $rgb[1], $rgb[2], 110 - (int) round(30 * $lv)));
        imagefilledellipse($im, $cx, $cy, $r, $r, imagecolorallocatealpha($im, $rgb[0], $rgb[1], $rgb[2], (int) round(24 * (1 - $lv))));
    }
}

// The blood moon: a deep red disc with a lighter limb, a few maria, and a halo.
function ig_austin_moon($im, $cx, $cy, $r, $f, $room = null) {
    $breath = 1 + 0.04 * sin(2 * M_PI * $f / 144);
    // $room is how far the sky extends above the moon's centre: the glow is
    // squeezed to fade out within it, so it never meets the edge of the strip
    // and gets cut off in a flat line.
    $spread = $room === null ? 0.075 : min(0.075, max(0.0, ($room / ($r * 1.04 * $breath) - 1) / 18));
    for ($i = 18; $i >= 1; $i--) {
        $rr = (int) round($r * (1 + $i * $spread) * $breath);
        $c  = imagecolorallocatealpha($im, 0xD6, 0x3C, 0x2A, 126 - (int) round((19 - $i) * 1.9));
        imagefilledellipse($im, $cx, $cy, $rr * 2, $rr * 2, $c);
    }
    imagefilledellipse($im, $cx, $cy, $r * 2, $r * 2, imagecolorallocate($im, 0xB0, 0x2E, 0x22));
    imagefilledellipse($im, $cx - (int) round($r * 0.14), $cy - (int) round($r * 0.14), (int) round($r * 1.55), (int) round($r * 1.55),
        imagecolorallocatealpha($im, 0xE0, 0x5A, 0x34, 62));
    $maria = imagecolorallocatealpha($im, 0x7A, 0x1B, 0x1A, 92);
    foreach ([[-0.28, -0.20, 0.34], [0.26, 0.10, 0.26], [-0.06, 0.38, 0.16], [0.30, -0.40, 0.14]] as [$dx, $dy, $dr]) {
        imagefilledellipse($im, $cx + (int) round($dx * $r), $cy + (int) round($dy * $r), (int) round($dr * $r * 2), (int) round($dr * $r * 2), $maria);
    }
}

// A bat in flight with real wings. $pose (-1 down … 1 up) is the flap.
function ig_austin_bat($im, $x, $y, $size, $pose, $col) {
    $s = $size;
    $tipY = -0.5 * $s * $pose;
    $midY = -0.22 * $s * $pose;
    foreach ([1, -1] as $m) {
        $pts = [
            0, 0,
            0.30 * $s, $midY - 0.16 * $s,
            0.70 * $s, $tipY - 0.12 * $s,
            1.05 * $s, $tipY,
            0.90 * $s, $tipY + 0.26 * $s,
            0.72 * $s, $midY + 0.30 * $s,
            0.52 * $s, $midY + 0.40 * $s,
            0.34 * $s, $midY + 0.46 * $s,
            0.14 * $s, 0.30 * $s,
        ];
        $poly = [];
        foreach ($pts as $k => $v) $poly[] = (int) round($k % 2 === 0 ? $x + $m * $v : $y + $v);
        imagefilledpolygon($im, $poly, $col);
    }
    imagefilledellipse($im, (int) $x, (int) round($y + 0.12 * $s), (int) round(0.34 * $s), (int) round(0.56 * $s), $col);
    imagefilledpolygon($im, [
        (int) round($x - 0.14 * $s), (int) round($y - 0.10 * $s), (int) round($x - 0.10 * $s), (int) round($y - 0.34 * $s), (int) round($x - 0.02 * $s), (int) round($y - 0.14 * $s),
    ], $col);
    imagefilledpolygon($im, [
        (int) round($x + 0.14 * $s), (int) round($y - 0.10 * $s), (int) round($x + 0.10 * $s), (int) round($y - 0.34 * $s), (int) round($x + 0.02 * $s), (int) round($y - 0.14 * $s),
    ], $col);
}

// A live oak, drawn the plain way: one sturdy trunk, a few limbs reaching up
// into a single broad, rounded crown with a bumpy outline.
function ig_austin_oak($im, $x, $gy, $s, $col) {
    $P = fn(array $v) => array_map(fn($k) => (int) round(($k % 2 === 0 ? $x : $gy) + $v[$k] * $s), array_keys($v));
    // Trunk, flared at the root.
    imagefilledpolygon($im, $P([-17, 5, -8, -12, -7, -48, 7, -48, 8, -12, 17, 5]), $col);
    // A tapering limb from ($x1,$y1) to ($x2,$y2), $t wide at the start, half that at the end.
    $limb = function ($x1, $y1, $x2, $y2, $t) use ($im, $col, $P) {
        $len = max(1.0, hypot($x2 - $x1, $y2 - $y1));
        $nx = -($y2 - $y1) / $len * $t / 2; $ny = ($x2 - $x1) / $len * $t / 2;
        imagefilledpolygon($im, $P([$x1 + $nx, $y1 + $ny, $x2 + $nx * 0.5, $y2 + $ny * 0.5, $x2 - $nx * 0.5, $y2 - $ny * 0.5, $x1 - $nx, $y1 - $ny]), $col);
    };
    // Limbs forking off the trunk below the crown and sweeping out and up into
    // it, each with a smaller branch off it.
    foreach ([
        [-5, -30, -42, -42, 11], [-42, -42, -80, -54, 8], [-42, -42, -64, -70, 6],
        [5, -30, 42, -42, 11],   [42, -42, 80, -54, 8],   [42, -42, 64, -70, 6],
        [0, -40, 0, -76, 9],
    ] as [$x1, $y1, $x2, $y2, $t]) {
        $limb($x1, $y1, $x2, $y2, $t);
    }
    // Crown: a solid core and a ring of overlapping leaf-masses for the edge.
    $cy = -92; $rx = 104; $ry = 36;
    imagefilledellipse($im, $x, (int) round($gy + $cy * $s), (int) round($rx * 1.7 * $s), (int) round($ry * 1.6 * $s), $col);
    $n = 24;
    for ($k = 0; $k < $n; $k++) {
        $a  = 2 * M_PI * $k / $n;
        $jr = 0.9 + (crc32("oakj$k") % 100) / 100 * 0.2;
        $r  = (12 + crc32("oakr$k") % 9) * $s;
        $ex = $x + cos($a) * $rx * 0.9 * $jr * $s;
        $ey = $gy + ($cy + sin($a) * $ry * 0.88 * $jr) * $s;
        if (sin($a) > 0.55) $ey -= 4 * $s;   // a flatter underside
        imagefilledellipse($im, (int) round($ex), (int) round($ey), (int) round($r * 2), (int) round($r * 1.8), $col);
    }
}

// A Moonlight Tower: a tapering steel lattice with a crown of lamps on top.
// $lamps is a 0..1 brightness for each of the five.
function ig_austin_tower($im, $x, $baseY, $ht, $col, array $lamps, $s) {
    $topY = $baseY - $ht;
    $bw = 20 * $s;
    $tw = 3 * $s;
    $at = fn($t) => $bw + ($tw - $bw) * $t;
    imagesetthickness($im, max(2, (int) round(3 * $s)));
    imageline($im, (int) round($x - $bw), $baseY, (int) round($x - $tw), $topY, $col);
    imageline($im, (int) round($x + $bw), $baseY, (int) round($x + $tw), $topY, $col);
    imagesetthickness($im, 1);
    $n = 7;
    for ($i = 0; $i < $n; $i++) {
        $t1 = $i / $n; $t2 = ($i + 1) / $n;
        $y1 = (int) round($baseY - $ht * $t1); $y2 = (int) round($baseY - $ht * $t2);
        imageline($im, (int) round($x - $at($t1)), $y1, (int) round($x + $at($t2)), $y2, $col);
        imageline($im, (int) round($x + $at($t1)), $y1, (int) round($x - $at($t2)), $y2, $col);
        imageline($im, (int) round($x - $at($t2)), $y2, (int) round($x + $at($t2)), $y2, $col);
    }
    imagefilledrectangle($im, (int) round($x - $tw - 7 * $s), $topY - 2, (int) round($x + $tw + 7 * $s), $topY + 3, $col);
    foreach ($lamps as $k => $lv) {
        $ang = M_PI * (0.12 + 0.76 * $k / 4);
        $lx = (int) round($x - cos($ang) * 15 * $s);
        $ly = (int) round($topY - sin($ang) * 14 * $s - 3);
        imageline($im, $x, $topY, $lx, $ly, $col);
        if ($lv > 0.05) {
            foreach ([[15, 118], [9, 100], [5, 70]] as [$gr, $ga]) {
                $c = imagecolorallocatealpha($im, 0xFF, 0xE0, 0x96, 127 - (int) round((127 - $ga) * $lv));
                imagefilledellipse($im, $lx, $ly, (int) round($gr * $s * 2 * (0.6 + 0.4 * $lv)), (int) round($gr * $s * 2 * (0.6 + 0.4 * $lv)), $c);
            }
        }
        $bulb = $lv > 0.5 ? imagecolorallocate($im, 0xFF, 0xF4, 0xD0) : imagecolorallocate($im, 0x6B, 0x4A, 0x35);
        imagefilledellipse($im, $lx, $ly, max(4, (int) round(7 * $s)), max(4, (int) round(7 * $s)), $bulb);
    }
}

// How bright each tower lamp is on frame $f: a faint buzz, and once a loop
// they stutter, go dark for a beat, stutter again and come back.
function ig_austin_lamps($f) {
    $t = intdiv($f, 2);
    $out = [];
    for ($k = 0; $k < 5; $k++) {
        $lv = 0.9 + 0.1 * ((crc32("lj$k:$t") % 100) / 100);
        // Twice a loop they stutter and go dark: once in the middle of the ghost
        // capture, and again as the twins appear.
        // Once a loop they stutter and go dark for a beat.
        foreach ([88] as $w) {
            if ($f >= $w && $f < $w + 32) {
                if ($f >= $w + 12 && $f < $w + 20) $lv = (crc32("ld$k:$t") % 100) < 10 ? 0.5 : 0.0;
                else $lv = (crc32("lf$k:$t") % 100) < 50 ? 1.0 : 0.12;
            }
        }
        $out[] = $lv;
    }
    return $out;
}

// A tumbleweed: a tangle of rotated loops, spinning as it rolls.
function ig_austin_tumbleweed($im, $cx, $cy, $r, $rot, $col) {
    imagesetthickness($im, max(1, (int) round($r / 11)));
    for ($k = 0; $k < 7; $k++) {
        $a = $rot + $k * M_PI / 7;
        $b = $r * (0.30 + 0.45 * abs(cos($rot * 0.6 + $k * 1.3)));
        $px = $py = null;
        for ($j = 0; $j <= 20; $j++) {
            $t = $j / 20 * 2 * M_PI;
            $ex = $r * cos($t); $ey = $b * sin($t);
            $x = (int) round($cx + $ex * cos($a) - $ey * sin($a));
            $y = (int) round($cy + $ex * sin($a) + $ey * cos($a));
            if ($px !== null) imageline($im, $px, $py, $x, $y, $col);
            $px = $x; $py = $y;
        }
    }
    imagesetthickness($im, 1);
}

// A prickly pear: a few stacked paddles, with a little red fruit on top.
function ig_austin_pear($im, $x, $gy, $sc, $col) {
    foreach ([[0, -16, 26, 32], [-15, -38, 22, 28], [15, -34, 20, 26], [-12, -58, 17, 22], [20, -54, 15, 19]] as [$dx, $dy, $ew, $eh]) {
        imagefilledellipse($im, (int) round($x + $dx * $sc), (int) round($gy + $dy * $sc), (int) round($ew * $sc), (int) round($eh * $sc), $col);
    }
    $fruit = imagecolorallocate($im, 0x9A, 0x2A, 0x3A);
    foreach ([[-12, -70], [20, -64], [-2, -42]] as [$dx, $dy]) {
        imagefilledellipse($im, (int) round($x + $dx * $sc), (int) round($gy + $dy * $sc), max(3, (int) round(7 * $sc)), max(3, (int) round(8 * $sc)), $fruit);
    }
}

// The ground along the bottom of the card, to match the hills in the sky strip: prickly pears on
// it and, on request, a tumbleweed that rolls across the whole width of the page in front of the
// footer line and the listings, the last thing drawn so it crosses everything. It crosses twice a
// loop, hopping as it goes, and starts and ends each crossing fully off the card.
function ig_austin_foreground($im, $w, $h, $f, $weed) {
    $ink = ig_hex($im, '#1E0F24');
    $pear = ig_hex($im, '#5E3C55');
    $gy  = fn($x) => (int) round($h - 26 - 5 * sin($x / 130) - 3 * sin($x / 41 + 2));
    $pts = [];
    for ($x = 0; $x <= $w + 20; $x += 20) { $pts[] = $x; $pts[] = $gy($x); }
    array_push($pts, $w + 20, $h, 0, $h);
    imagefilledpolygon($im, $pts, $ink);
    foreach ([[945, 1.15], [1000, 0.8], [1045, 0.95]] as [$px, $sc]) {
        // Lighter than the ground, so what crosses in front of it reads.
        ig_austin_pear($im, $px, $gy($px) + 3, $sc, $pear);
    }
    if ($weed) {
        $half = IG_AUSTIN_LOOP / 2;                      // two crossings a loop, 12s each
        $u  = ($f % $half) / $half;
        $r  = 34;
        $cx = -80 + ($w + 160) * $u;
        $cy = $gy($cx) - $r + 6 - 30 * abs(sin($cx / 110));
        ig_austin_tumbleweed($im, (int) round($cx), (int) round($cy), $r, $cx / $r, ig_hex($im, '#3A1D2C'));
    }
}

/**
 * The whole October dusk strip, from $y0 down $sh pixels: sky, stars, moon,
 * hills, oak, tower and bats. $f is the frame in
 * the 288-frame loop, the still's frame when not animating. The caller owns
 * everything below $y0 + $sh.
 */
function ig_austin_dusk($im, $w, $y0, $sh, $f, array $o) {
    $s = $sh / 170;
    $sky = $o['sky'];
    $top = ig_hex($im, $sky[0]); $mid = ig_hex($im, $sky[1]); $low = ig_hex($im, $sky[2]);
    $m = (int) round($sh * 0.55);
    ig_gradient_fill($im, 0, $y0, $w - 1, $y0 + $m, $top, $mid);
    ig_gradient_fill($im, 0, $y0 + $m, $w - 1, $y0 + $sh, $mid, $low);

    ig_austin_stars($im, $w, $y0, (int) round($sh * 0.5), $o['stars'], $f);
    ig_austin_constellation($im, $o['sign'], $o['signX'], $y0 + (int) round(20 * $s), (int) round(190 * $s), (int) round(84 * $s), $s, $f);

    // The moon hangs clear of the hills: its lowest point sits a little above
    // the highest skyline under it, and its glow is clipped to the sky strip so
    // it cannot spill onto the page above (the spotlight's poster) or below.
    $moonR = (int) round(62 * $s);
    $skyline = $y0 + $sh;
    for ($mx = $o['moonX'] - $moonR; $mx <= $o['moonX'] + $moonR; $mx += 10) $skyline = min($skyline, ig_austin_ground_y($mx, $y0, $sh));
    $moonY = max($y0 + $moonR + (int) round(8 * $s), $skyline - $moonR - (int) round(8 * $s));
    imagesetclip($im, 0, $y0, $w - 1, $y0 + $sh);
    ig_austin_moon($im, $o['moonX'], $moonY, $moonR, $f, $moonY - $y0);
    imagesetclip($im, 0, 0, imagesx($im) - 1, imagesy($im) - 1);

    $ink = ig_hex($im, '#1E0F24');
    $pts = [];
    for ($x = 0; $x <= $w + 20; $x += 20) { $pts[] = $x; $pts[] = ig_austin_ground_y($x, $y0, $sh); }
    $pts[] = $w + 20; $pts[] = $y0 + $sh;
    $pts[] = 0;       $pts[] = $y0 + $sh;
    imagefilledpolygon($im, $pts, $ink);

    ig_austin_oak($im, $o['oakX'], ig_austin_ground_y($o['oakX'], $y0, $sh) + 2, $s, $ink);
    $tx = $o['towerX'];
    ig_austin_tower($im, $tx, ig_austin_ground_y($tx, $y0, $sh) + 3, (int) round(122 * $s), $ink, ig_austin_lamps($f), $s);

    // The bat stream: each bat crosses the whole sky twice per loop (every
    // 144 frames), right to left, staggered so the line never bunches or empties.
    $lanes = [0.30, 0.50, 0.38, 0.62, 0.26, 0.45];
    $n = $o['bats'];
    for ($k = 0; $k < $n; $k++) {
        $u = fmod(2 * $f / IG_AUSTIN_LOOP + $k / $n, 1.0);
        $bx = ($w + 80) - ($w + 160) * $u;
        $by = $y0 + $sh * $lanes[$k % 6] + 9 * $s * sin(2 * M_PI * (1.5 * $u + $k * 0.37));
        $pose = [1, 0, -1, 0][(intdiv($f, 2) + $k) % 4];
        ig_austin_bat($im, $bx, $by, (14 + ($k % 3) * 4) * $s * 1.15, $pose, $ink);
    }

    if (!empty($o['tumble'])) {
        $u  = fmod($f / IG_AUSTIN_LOOP + 0.1, 1.0);
        $r  = 24 * $s;
        $cx = -70 + ($w + 140) * $u;
        $cy = ig_austin_ground_y($cx, $y0, $sh) - $r + 3 * $s - 20 * $s * abs(sin($cx / 90));
        ig_austin_tumbleweed($im, (int) round($cx), (int) round($cy), $r, $cx / $r, ig_hex($im, '#3A1D2C'));
    }
}

// ── December's Austin: dusk at the drive-in ─────────────────────────────────
// Thursday: clear and cold, 38 by morning. The card is a drive-in at dusk, the show just started. The
// heading sits out in the evening sky, deep blue overhead going down through violet and rose to the
// last of the sunset behind the trees, a thin new moon setting in the top-right with the first few
// stars, and the evening star low in the glow; a plane crosses, its contrail still catching the sun.
// The list goes up on the screen below, which stands on its legs at the edge of the lot, a little in
// from the right so there's sky beside it. Down in the bottom-right, nearest us, the projector throws
// its beam back across the lot and up onto the screen, with dust drifting in the light, and five cars
// sit parked facing the screen with the people in them in silhouette, two of them up to something.
// The projection flickers, very slightly, the way film does.
// Everything is a function of $u, how far through the 48-second loop (0..1).
const IG_DRIVEIN_STILL   = 0.30;
const IG_DRIVEIN_LOOP    = 60;                      // seconds: the leader, the rows going up, the show, the runout
const IG_DRIVEIN_SHOW    = 2.5;                     // when the show starts, after the leader and the rows; what goes on in the
                                                    // lot runs on a clock from here (in 48ths of a loop it was first timed to)
const IG_DRIVEIN_X       = [50, 884];               // the screen's face, left and right
const IG_DRIVEIN_BOTTOM  = 1146;                    // and its foot; its top is the page's to say
const IG_DRIVEIN_HORIZON = 1204;
const IG_DRIVEIN_LENS    = [934, 1240];
const IG_DRIVEIN_INK     = '#2B2130';

// The cars facing the screen, the row nearest it first: [x, ground, size, kind, people, (a
// convertible's) hair, what's going on in it]. A car with something going on is drawn fresh each
// frame; the rest are part of the backdrop.
const IG_DRIVEIN_CARS = [
    [560, 1300, 0.48, 'sedan', 2], [680, 1303, 0.50, 'suv', 2], [802, 1300, 0.48, 'vintage', 1],
    [598, 1400, 0.80, 'convertible', 2, ['long', 'short'], 'chat'], [772, 1402, 0.80, 'pickup', 2, null, 'dog'],
];

// A soft point of light, $a 0..1.
function ig_drivein_point($im, $x, $y, $rad, $rgb, $a) {
    $reach = $rad + 2.4;
    for ($iy = (int) floor($y - $reach); $iy <= (int) ceil($y + $reach); $iy++) {
        for ($ix = (int) floor($x - $reach); $ix <= (int) ceil($x + $reach); $ix++) {
            $d = hypot($ix - $x, $iy - $y);
            $v = $a * max(min(1.0, max(0.0, $rad + 0.5 - $d)), 0.25 * max(0.0, 1 - $d / $reach));
            if ($v > 0.004) imagesetpixel($im, $ix, $iy, ((127 - (int) round(127 * min(1.0, $v))) << 24) | $rgb);
        }
    }
}

// A car from behind, at three times the size on layer $L (whose top is at $oy): body, cabin, the rear
// window full of the screen's light with the people in it, and the tail-lights.
function ig_drivein_car($L, $oy, $car, $u = 0.0) {
    [$cx, $base, $s, $kind, $people] = $car;
    if ($kind === 'convertible') { ig_drivein_convertible($L, $oy, $car, $u); return; }
    if ($kind === 'pickup') { ig_drivein_pickup($L, $oy, $car, $u); return; }
    $K = 3;
    $P = fn($x, $y) => [(int) round(($cx + $x * $s) * $K), (int) round(($base + $y * $s - $oy) * $K)];
    $poly = function ($pts, $col) use ($L, $P) { $q = []; foreach ($pts as [$x, $y]) { [$a, $b] = $P($x, $y); $q[] = $a; $q[] = $b; } imagefilledpolygon($L, $q, $col); };
    $oval = function ($x, $y, $w, $h, $col) use ($L, $P, $s, $K) { [$a, $b] = $P($x, $y); imagefilledellipse($L, $a, $b, max(1, (int) round($w * $s * $K)), max(1, (int) round($h * $s * $K)), $col); };
    $dark  = imagecolorallocate($L, 0x08, 0x08, 0x10);
    $rim   = imagecolorallocatealpha($L, 0x9A, 0x95, 0x8C, 70);
    $glass = imagecolorallocate($L, 0x62, 0x5E, 0x58);                          // the screen's light through the glass, flat so its corners don't double up
    $tail  = imagecolorallocate($L, 0x3E, 0x10, 0x14);
    $hw = ['sedan' => 86, 'suv' => 90, 'vintage' => 98][$kind];
    $bh = ['sedan' => 44, 'suv' => 52, 'vintage' => 40][$kind];
    $tb = ['sedan' => 62, 'suv' => 74, 'vintage' => 66][$kind];                   // the cabin's half-width at its foot
    $tt = ['sedan' => 46, 'suv' => 66, 'vintage' => 50][$kind];                   // and at its roof
    $ch = ['sedan' => 40, 'suv' => 52, 'vintage' => 34][$kind];
    $top = -$bh - 70;                                                                // the wheels are below the frame
    $cabin = function ($dy, $inset, $col) use ($poly, $oval, $tb, $tt, $ch, $top) {
        $r = 9;
        $poly([[-$tb + $inset, $top + $dy], [-$tt + $inset, $top - $ch + $r + $dy], [-$tt + $r, $top - $ch + $dy + $inset * 0.6], [$tt - $r, $top - $ch + $dy + $inset * 0.6], [$tt - $inset, $top - $ch + $r + $dy], [$tb - $inset, $top + $dy]], $col);
        $oval(-$tt + $r, $top - $ch + $r + $dy + $inset * 0.3, 2 * $r - 2 * $inset * 0.3, 2 * $r, $col);
        $oval($tt - $r, $top - $ch + $r + $dy + $inset * 0.3, 2 * $r - 2 * $inset * 0.3, 2 * $r, $col);
    };
    $cabin(-1.5, -1, $rim);
    $poly([[-$hw - 1, -40], [-$hw - 1, $top + 6], [-$hw + 8, $top - 2], [$hw - 8, $top - 2], [$hw + 1, $top + 6], [$hw + 1, -40]], $rim);
    $cabin(1, 0, $dark);
    // the rear window, lit through by the screen, and whoever's inside
    $cabin(1, 8, $glass);
    $hy = $top - 0.40 * $ch;
    foreach ($people === 2 ? [-0.42 * $tt, 0.40 * $tt] : [0.36 * $tt] as $hx) {
        $oval($hx, $hy, 17, 19, $dark);
        $oval($hx, $top - 2, 34, 18, $dark);                                      // shoulders
    }
    // the body over it all from the window's foot down
    $poly([[-$hw, 0], [-$hw, $top + 7], [-$hw + 8, $top], [$hw - 8, $top], [$hw, $top + 7], [$hw, 0]], $dark);
    if ($kind === 'vintage') { $poly([[-$hw, $top + 8], [-$hw + 2, $top - 14], [-$hw + 14, $top + 2]], $dark); $poly([[$hw, $top + 8], [$hw - 2, $top - 14], [$hw - 14, $top + 2]], $dark); }
    $poly([[-$hw + 2, $top + 36], [-$hw + 2, $top + 40], [$hw - 2, $top + 40], [$hw - 2, $top + 36]], imagecolorallocatealpha($L, 0x60, 0x5C, 0x66, 96));   // the bumper's edge catching light
    foreach ([-1, 1] as $sd) $poly([[$sd * ($hw - 4), $top + 12], [$sd * ($hw - 4), $top + 26], [$sd * ($hw - 20), $top + 26], [$sd * ($hw - 20), $top + 12]], $tail);
}

// A convertible from behind with its top folded down, at three times the size on layer $L: no roof and
// no rear window, so the people sit right out against the windshield, the screen's light rimming their
// heads; side mirrors on stalks, round twin tail-lights, a lit plate. $car's sixth field gives each
// seat's hair, left to right: 'short' or 'long'.
function ig_drivein_convertible($L, $oy, $car, $u = 0.0) {
    [$cx, $base, $s, , $people] = $car;
    $hair = $car[5] ?? [];
    $K = 3;
    $P = fn($x, $y) => [(int) round(($cx + $x * $s) * $K), (int) round(($base + $y * $s - $oy) * $K)];
    $poly = function ($pts, $col) use ($L, $P) { $q = []; foreach ($pts as [$x, $y]) { [$a, $b] = $P($x, $y); $q[] = $a; $q[] = $b; } imagefilledpolygon($L, $q, $col); };
    $oval = function ($x, $y, $w, $h, $col) use ($L, $P, $s, $K) { [$a, $b] = $P($x, $y); imagefilledellipse($L, $a, $b, max(1, (int) round($w * $s * $K)), max(1, (int) round($h * $s * $K)), $col); };
    $line = function ($x1, $y1, $x2, $y2, $t, $col) use ($L, $P, $s, $K) { imagesetthickness($L, max(1, (int) round($t * $s * $K))); [$a, $b] = $P($x1, $y1); [$c, $d] = $P($x2, $y2); imageline($L, $a, $b, $c, $d, $col); imagesetthickness($L, 1); };
    $dark  = imagecolorallocate($L, 0x08, 0x08, 0x10);
    $rim   = imagecolorallocatealpha($L, 0x9A, 0x95, 0x8C, 70);
    $halo  = imagecolorallocatealpha($L, 0xC8, 0xBF, 0xAA, 58);
    $glass = imagecolorallocate($L, 0x62, 0x5E, 0x58);
    $hw = 92; $top = -40 - 70;                                                       // the rear deck; the wheels are below the frame
    // the windshield, up at the far end of the car, lit by the screen, in its frame
    $ws = [[-66, $top - 4], [-56, $top - 33], [56, $top - 33], [66, $top - 4]];
    $poly([[-69, $top - 2], [-58, $top - 36], [58, $top - 36], [69, $top - 2]], $dark);
    $poly($ws, $glass);
    // side mirrors on their stalks
    foreach ([-1, 1] as $sd) {
        $line($sd * 64, $top - 8, $sd * 76, $top - 12, 2.2, $dark);
        $oval($sd * 80, $top - 13, 13, 9, $rim);
        $oval($sd * 80, $top - 12, 12, 8, $dark);
    }
    // the people, rimmed by the light in front of them. In a 'chat' he shares his popcorn with her:
    // see ig_drivein_chat() for who does what when.
    $seats = $people === 2 ? [-22, 22] : [18];
    $pose = ($car[6] ?? null) === 'chat' ? ig_drivein_chat($u) : null;
    foreach ($seats as $n => $sx) {
        $long = ($hair[$n] ?? 'short') === 'long';
        $turn = $pose ? $pose['turn'][$n] : 0.0;                                     // -1 looking left .. 1 looking right
        $hx = $sx + 1.5 * $turn + ($pose ? $pose['dx'][$n] : 0);
        $hy = $top - 25 + ($pose ? $pose['dy'][$n] : 0);
        foreach ([[$halo, 1.0], [$dark, 0.0]] as [$col, $grow]) {
            $off = $grow ? -1 : 0;
            if ($long) {                                                             // hair down past the shoulders
                $poly([[$sx - 9.5 - $grow + 0.5, $hy - 3 + 1 - $grow], [$sx + 9.5 + $grow - 0.5, $hy - 3 + 1 - $grow], [$sx + 15 - 1 + $grow, $top - 3 + 1 - $grow], [$sx - 15 + 1 - $grow, $top - 3 + 1 - $grow]], $col);
                foreach ([-1, 1] as $sd) $oval($sx + $sd * 13, $top - 5 + 1 - $grow, 10 - 1 + $grow, 8 - 1 + $grow, $col);
            }
            $oval($sx, $top - 7 + 1 - $grow, 36 - 2 + 2 * $grow, 19 - 1 + $grow, $col);   // shoulders
            if (abs($turn) > 0.05) {                                                 // the nose and chin, turned into profile
                $oval($hx + $turn * (8.6 + $grow), $hy + 1 + $off, 5 + $grow, 4 + $grow, $col);
                $oval($hx + $turn * (6.5 + $grow), $hy + 6 + $off, 5 + $grow, 4 + $grow, $col);
            }
            $oval($hx, $hy + $off, ($long ? 19 : 17) + 2 * $grow, ($long ? 20 : 19) + 2 * $grow, $col);
        }
    }
    if ($pose) {
        // his popcorn: a tub in his hand, at his side or held out between them
        $tx = $pose['tub'][0]; $ty = $top - 7 + $pose['tub'][1];
        $line($seats[1] - 11, $top - 9, $tx + 6, $ty - 4, 4.4, $dark);                // his arm
        $poly([[$tx - 5.5, $ty + 8], [$tx - 7.5, $ty - 12], [$tx + 7.5, $ty - 12], [$tx + 5.5, $ty + 8]], $dark);
        foreach ([-5, 0, 5] as $px) $oval($tx + $px, $ty - 13, 7, 6, $dark);
        // a hand going to it, and on up to a mouth
        foreach ($pose['hands'] as [$n, $hxp, $dy]) {
            $line($seats[$n] + ($n ? -11 : 11), $top - 6, $hxp, $top + $dy, 4.2, $dark);
            $oval($hxp, $top + $dy, 6.5, 6.5, $dark);
        }
    }
    // the folded top, a soft roll across the back of the seats
    $oval(0, $top + 1, 128, 16, $rim);
    $oval(0, $top + 2, 126, 15, imagecolorallocate($L, 0x14, 0x13, 0x1C));
    // the body: lower and longer than the others, its deck running out flat
    $poly([[-$hw - 1, -40], [-$hw - 1, $top + 5], [-$hw + 10, $top - 1], [$hw - 10, $top - 1], [$hw + 1, $top + 5], [$hw + 1, -40]], $rim);
    $poly([[-$hw, 0], [-$hw, $top + 6], [-$hw + 10, $top], [$hw - 10, $top], [$hw, $top + 6], [$hw, 0]], $dark);
    $poly([[-$hw + 2, $top + 38], [-$hw + 2, $top + 42], [$hw - 2, $top + 42], [$hw - 2, $top + 38]], imagecolorallocatealpha($L, 0x8A, 0x86, 0x8E, 80));   // chrome along the bumper
    foreach ([-1, 1] as $sd) foreach ([14, 28] as $in) $oval($sd * ($hw - $in), $top + 19, 11, 11, imagecolorallocate($L, 0x44, 0x12, 0x16));   // round twin tail-lights
    $poly([[-13, $top + 24], [-13, $top + 34], [13, $top + 34], [13, $top + 24]], imagecolorallocate($L, 0x3A, 0x39, 0x3C));   // the plate, lit
    $poly([[-13, $top + 24], [-13, $top + 25], [13, $top + 25], [13, $top + 24]], imagecolorallocatealpha($L, 0xE8, 0xE4, 0xD8, 60));
}

// What goes on in the convertible across the 48-second loop, at $u: who's looking where, his popcorn
// tub and the hands that go to it. Seat 0 is hers (left), 1 his (right). Turns are -1 (looking
// left) to 1 (looking right).
function ig_drivein_chat($u) {
    $a = $u;                                                                          // the show clock: see ig_drivein_overlay()
    $win = fn($from, $to, $ramp = 0.02) => ig_rain_smooth(($a - $from) / $ramp) * (1 - ig_rain_smooth(($a - $to) / $ramp));
    // they watch the film; a moment in, he glances over and holds his popcorn out to her, and she
    // turns a little toward it while she helps herself, twice. Later he offers it again and she takes
    // a handful more
    $herTurn = 0.45 * $win(0.07, 0.25) + 0.4 * $win(0.635, 0.75);
    $hisTurn = -0.5 * $win(0.03, 0.11) - 0.5 * $win(0.595, 0.665);
    $dy = [0, 0];
    $dx = [0, 0];
    // the tub: at his side; held out between them while she helps herself; back at his side
    $out = $win(0.04, 0.26, 0.03) + $win(0.605, 0.76, 0.03);
    $tub = [11 - 13 * $out, 5 - 8 * $out];                                           // low in his lap until he holds it out
    // hands, as [seat, x, y above the deck]: from out of sight below the folded top, into the tub, up
    // to the mouth and back down
    $path = function ($q, $seat, $reachX) use ($tub, $herTurn, $hisTurn) {
        $rest  = [$seat ? 12 : -12, -2];
        $reach = [$reachX, -21 + $tub[1]];
        $mouth = $seat ? [22 - 7 + 1.5 * $hisTurn, -19] : [-22 + 7 + 1.5 * $herTurn, -19];
        $lerp = fn($p0, $p1, $t) => [$p0[0] + ($p1[0] - $p0[0]) * $t, $p0[1] + ($p1[1] - $p0[1]) * $t];
        if ($q < 0.30) return $lerp($rest, $reach, ig_rain_smooth($q / 0.30));
        if ($q < 0.45) return [$reach[0], $reach[1] + 2.5 * sin(M_PI * ($q - 0.30) / 0.15)];   // a dip into it
        if ($q < 0.72) return $lerp($reach, $mouth, ig_rain_smooth(($q - 0.45) / 0.27));
        return $lerp($mouth, $rest, ig_rain_smooth(($q - 0.72) / 0.28));
    };
    $hands = [];
    foreach ([0.08, 0.165, 0.65] as $at) {                                            // she takes some, twice; then once more
        $q = ($a - $at) / 0.07;
        if ($q > 0 && $q < 1) $hands[] = [0, ...$path($q, 0, $tub[0] - 2)];
    }
    return ['turn' => [$herTurn, $hisTurn], 'dy' => $dy, 'dx' => $dx, 'tub' => $tub, 'hands' => $hands];
}

// A pickup from behind, at three times the size on layer $L: tall tail-lights up the corners of the
// tailgate, the bed open above it (we look down into it a little), and the cab beyond, the people in it
// against the screen's light through the back window. With a 'dog', a dog lies curled up asleep in the
// bed against the cab: see ig_drivein_dog().
function ig_drivein_pickup($L, $oy, $car, $u = 0.0) {
    [$cx, $base, $s, , $people] = $car;
    $K = 3;
    $P = fn($x, $y) => [(int) round(($cx + $x * $s) * $K), (int) round(($base + $y * $s - $oy) * $K)];
    $poly = function ($pts, $col) use ($L, $P) { $q = []; foreach ($pts as [$x, $y]) { [$a, $b] = $P($x, $y); $q[] = $a; $q[] = $b; } imagefilledpolygon($L, $q, $col); };
    $oval = function ($x, $y, $w, $h, $col) use ($L, $P, $s, $K) { [$a, $b] = $P($x, $y); imagefilledellipse($L, $a, $b, max(1, (int) round($w * $s * $K)), max(1, (int) round($h * $s * $K)), $col); };
    $rect = fn($x1, $y1, $x2, $y2, $col) => $poly([[$x1, $y1], [$x2, $y1], [$x2, $y2], [$x1, $y2]], $col);
    $line = function ($x1, $y1, $x2, $y2, $t, $col) use ($L, $P, $s, $K) { imagesetthickness($L, max(1, (int) round($t * $s * $K))); [$a, $b] = $P($x1, $y1); [$c, $d] = $P($x2, $y2); imageline($L, $a, $b, $c, $d, $col); imagesetthickness($L, 1); };
    $dark   = imagecolorallocate($L, 0x08, 0x08, 0x10);
    $rim    = imagecolorallocatealpha($L, 0x9A, 0x95, 0x8C, 70);
    $glass  = imagecolorallocate($L, 0x62, 0x5E, 0x58);
    $chrome = imagecolorallocatealpha($L, 0x8A, 0x86, 0x8E, 80);
    $hw = 94; $top = -100;                                                           // the top of the tailgate
    $cb = $top - 33; $roof = $cb - 56;                                               // the cab, beyond the bed (deep enough to see the dog lying in it)
    // the cab and the people in it
    $poly([[-65, $cb + 1], [-56, $roof - 1], [56, $roof - 1], [65, $cb + 1]], $rim);
    $poly([[-64, $cb], [-55, $roof], [55, $roof], [64, $cb]], $dark);
    $poly([[-52, $cb - 8], [-46, $roof + 7], [46, $roof + 7], [52, $cb - 8]], $glass);
    $hy = $cb - 26;
    // him on the left in a cowboy hat, her on the right with her hair down past her shoulders
    $hx = -21;
    $oval($hx, $cb - 8, 34, 18, $dark);
    // now and then a pull on his beer: the bottle comes up from below the window, tips up, his head
    // goes back a touch with it, and it goes down again (see ig_drivein_sip())
    $sip = ig_drivein_sip($u);
    if ($sip['up']) {
        $ang = deg2rad($sip['angle']); $ax = cos($ang); $ay = -sin($ang);            // along the bottle, neck to base
        [$px, $py] = [-$ay, $ax];                                                     // across it
        $nx = $hx + $sip['neck'][0]; $ny = $hy + $sip['neck'][1];                     // the neck's end
        $b = [];
        foreach ([[0, 1.2], [6.5, 1.3], [9.5, 3.1], [19, 3.2], [19.6, 2.6]] as [$t, $w]) $b[] = [$nx + $ax * $t + $px * $w, $ny + $ay * $t + $py * $w];
        foreach ([[19.6, 2.6], [19, 3.2], [9.5, 3.1], [6.5, 1.3], [0, 1.2]] as [$t, $w]) $b[] = [$nx + $ax * $t - $px * $w, $ny + $ay * $t - $py * $w];
        $poly($b, imagecolorallocate($L, 0x5E, 0x38, 0x12));                          // brown glass, the screen glowing through it
        $hl = [];                                                                     // and a brighter streak down one side
        foreach ([[10, 1.0], [18.5, 1.0], [18.5, 2.2], [10, 2.2]] as [$t, $w]) $hl[] = [$nx + $ax * $t + $px * $w, $ny + $ay * $t + $py * $w];
        $poly($hl, imagecolorallocate($L, 0x9C, 0x6A, 0x2C));
        $hd = [$nx + $ax * 13.5, $ny + $ay * 13.5];                                    // his hand, round the body of it
        $lf = $sip['lift'];
        $el = [$hx + 13 + 9 * $lf, $cb + 2 - ($cb + 2 - ($hy + 11)) * $lf];            // the elbow, out to the side as it comes up
        $line($hx + 9, $hy + 15, $el[0], $el[1], 5.2, $dark);                          // upper arm
        $line($el[0], $el[1], $hd[0], $hd[1] + 1, 4.6, $dark);                         // forearm
        $oval($el[0], $el[1], 5.2, 5.2, $dark);
        $oval($hd[0], $hd[1], 6.0, 7.0, $dark);
    }
    $tilt = deg2rad(-5 * $sip['head']); $hy0 = $hy; $hy += 1.2 * $sip['head'];       // his head going back
    $oval($hx, $hy, 17, 19 - 0.8 * $sip['head'], $dark);
    $hat = [                                                                          // a cowboy hat from behind
        [-19.5, -9.3], [-16, -6.2], [-10, -3.6], [0, -2.6], [10, -3.6], [16, -6.2], [19.5, -9.3],   // the brim's underside: a crescent, deepest under the crown
        [20.2, -10.6],                                                                              // its tip, turned up
        [17.5, -9.8], [13, -8.6], [8.6, -8.2],                                                      // the brim's top
        [7.8, -11.0], [7.2, -15.2], [6.0, -17.8], [3.0, -18.6], [0, -17.4], [-3.0, -18.6], [-6.0, -17.8], [-7.2, -15.2], [-7.8, -11.0],   // the crown, tapered, creased
        [-8.6, -8.2], [-13, -8.6], [-17.5, -9.8], [-20.2, -10.6],
    ];
    $poly(array_map(fn($p) => [$hx + $p[0] * cos($tilt) - ($p[1] + 4) * sin($tilt), $hy - 4 + $p[0] * sin($tilt) + ($p[1] + 4) * cos($tilt) - 0.6 * $sip['head']], ig_drivein_spline($hat)), $dark);
    $hy = $hy0;
    if ($people === 2) {
        $hx = 20;
        $oval($hx, $cb - 8, 34, 18, $dark);
        $poly([[$hx - 9, $hy - 2], [$hx + 9, $hy - 2], [$hx + 14, $cb - 7], [$hx - 14, $cb - 7]], $dark);
        foreach ([-1, 1] as $sd) $oval($hx + $sd * 12.5, $cb - 8, 8, 6, $dark);     // the ends, turned out a little
        $oval($hx, $hy, 19, 20, $dark);
    }
    $rect(-64, $cb - 8, 64, $cb, $dark);
    // the bed, open, its floor catching a little of the light over the cab, the rails either side
    $poly([[-$hw, $top], [-$hw + 6, $cb - 2], [$hw - 6, $cb - 2], [$hw, $top]], $rim);
    $poly([[-$hw + 1, $top], [-$hw + 7, $cb - 1], [$hw - 7, $cb - 1], [$hw - 1, $top]], $dark);
    $poly([[-$hw + 9, $top], [-$hw + 13, $cb + 1], [$hw - 13, $cb + 1], [$hw - 9, $top]], imagecolorallocate($L, 0x2A, 0x29, 0x34));
    foreach ([-48, -24, 0, 24, 48] as $rx) $poly([[$rx * 1.0 - 0.8, $top], [$rx * 0.9 - 0.6, $cb + 1], [$rx * 0.9 + 0.6, $cb + 1], [$rx * 1.0 + 0.8, $top]], imagecolorallocate($L, 0x18, 0x17, 0x20));   // ribs
    $rect(-$hw + 9, $cb + 1, $hw - 9, $cb + 4, imagecolorallocate($L, 0x12, 0x11, 0x19));   // the cab's shadow along the front of the bed
    // the dog, asleep against the cab
    if (($car[6] ?? null) === 'dog') {
        $d = ig_drivein_dog($u);
        $q = [];
        foreach (ig_drivein_dog_outline($d['breath'], $d['ear']) as [$x, $y]) $q[] = [5 + 0.86 * $x, $top - 1.2 + 0.86 * $y];
        $poly(array_map(fn($p) => [$p[0] + 0.6, $p[1] - 1.7], $q), imagecolorallocatealpha($L, 0xA8, 0xA2, 0x96, 66));   // a little light along its back
        $poly($q, $dark);
    }
    // the tailgate
    $poly([[-$hw - 1, 0], [-$hw - 1, $top - 1], [$hw + 1, $top - 1], [$hw + 1, 0]], $rim);
    $rect(-$hw, 0, $hw, $top, $dark);
    $rect(-$hw + 1, $top, $hw - 1, $top + 2.5, imagecolorallocatealpha($L, 0x8A, 0x86, 0x8E, 96));   // its top edge
    $tail = imagecolorallocate($L, 0x3E, 0x10, 0x14);
    foreach ([-1, 1] as $sd) $rect($sd * ($hw - 2), $top + 5, $sd * ($hw - 11), $top + 34, $tail);   // tall tail-lights up the corners
    $rect(-9, $top + 9, 9, $top + 13, $chrome);                                       // the handle
    $rect(-$hw + 1, $top + 42, $hw - 1, $top + 48, $chrome);                          // the bumper
}

// The man in the pickup's sips of beer across the 48-second loop, at $u: two, in quiet moments. Each
// one: the bottle comes up from below the window, upright, tips up to his mouth (behind his head, so
// what we see is the glass of it, glowing, out under his hat brim, and his elbow out to the side), holds
// while he drinks, his head going back a little, then tips down and goes back below the window. Returns
// whether it's up at all, where the bottle's neck is (from his head's centre, in the car's units), its
// angle (degrees above level, neck to base), how far his head is back and how far his arm is up (0 .. 1).
function ig_drivein_sip($u) {
    $a = $u;                                                                          // the show clock: see ig_drivein_overlay()
    $lerp = fn($p, $q, $t) => $p + ($q - $p) * $t;
    foreach ([[0.32, 0.075], [0.875, 0.08]] as [$at, $len]) {
        $q = ($a - $at) / $len;
        if ($q <= 0 || $q >= 1) continue;
        $low = [10, 30]; $mouth = [3.5, 5.0];                                         // where the bottle's neck is: down below the window, or at his mouth
        if ($q < 0.28)      { $t = ig_rain_smooth($q / 0.28); $neck = [$lerp($low[0], $mouth[0] + 3, $t), $lerp($low[1], $mouth[1], $t)]; $ang = $lerp(-80, 14, $t); $head = 0; $lift = $t; }
        elseif ($q < 0.40)  { $t = ig_rain_smooth(($q - 0.28) / 0.12); $neck = [$lerp($mouth[0] + 3, $mouth[0], $t), $mouth[1]]; $ang = $lerp(14, 30, $t); $head = $t; $lift = 1; }
        elseif ($q < 0.68)  { $neck = $mouth; $ang = 30 + 4 * sin(M_PI * ($q - 0.40) / 0.28); $head = 1; $lift = 1; }
        elseif ($q < 0.80)  { $t = ig_rain_smooth(($q - 0.68) / 0.12); $neck = [$lerp($mouth[0], $mouth[0] + 3, $t), $mouth[1]]; $ang = $lerp(30, 12, $t); $head = 1 - $t; $lift = 1; }
        else                { $t = ig_rain_smooth(($q - 0.80) / 0.20); $neck = [$lerp($mouth[0] + 3, $low[0], $t), $lerp($mouth[1], $low[1], $t)]; $ang = $lerp(12, -80, $t); $head = 0; $lift = 1 - $t; }
        return ['up' => true, 'neck' => $neck, 'angle' => $ang, 'head' => $head, 'lift' => $lift];
    }
    return ['up' => false, 'neck' => [0, 0], 'angle' => 0, 'head' => 0, 'lift' => 0];
}

// The dog in the pickup bed across the 48-second loop, at $u: asleep, breathing slowly (twelve breaths
// round the loop, so it meets itself), and every so often an ear flicks at something. Returns
// the breath (-1 .. 1) and how far the ear is up (0 .. 1).
function ig_drivein_dog($u) {
    $a = $u;                                                                          // the show clock: see ig_drivein_overlay()
    $breath = sin(2 * M_PI * 12 * $a);
    $twitch = fn($at) => max(0, sin(M_PI * min(1, max(0, ($a - $at) / 0.006))));
    $ear = 0;                                                                         // now and then, at uneven gaps: once, or twice quickly
    foreach ([0.09, 0.27, 0.285, 0.46, 0.64, 0.655, 0.83] as $at) $ear = max($ear, $twitch($at));
    return ['breath' => $breath, 'ear' => $ear];
}

// The sleeping dog's outline, facing left, lying with its chin on its front paws: a smooth closed curve
// through these points, in units with the floor at 0 and up negative. $breath
// (-1 .. 1) lifts its back and haunch; $ear (0 .. 1) flicks the near ear up.
function ig_drivein_dog_outline($breath, $ear) {
    $b = 1 + 0.035 * $breath;
    $pts = [
        // front paws out along the floor, a notch where the chin rests on them
        [-67, -0.3], [-68, -3.0], [-63.5, -4.2], [-58.5, -3.9],
        // the jaw and a blunt nose, the muzzle, the step up to the forehead, the round skull
        [-57.5, -6.0], [-59.8, -7.8], [-61, -10.4], [-59.5, -13.2], [-51, -14.6], [-45, -16.4],
        [-42, -20.4], [-36.5, -23.2],
        // the near ear: broad, up, tipped back (it flicks up straighter with $ear), then the far one behind it
        [-34.5, -23.8], [-32.6 + 0.4 * $ear, -27.8 - 1.0 * $ear], [-30.4 + 0.6 * $ear, -31.6 - 2.2 * $ear], [-29.2 + 0.6 * $ear, -31.8 - 2.2 * $ear], [-27.8 + 0.2 * $ear, -27.4 - 1.0 * $ear], [-26.6, -23.6],
        [-25.6, -25.6], [-23.8, -28.6], [-22.8, -28.4], [-22.4, -24.2],
        // the back of the skull, and the dip of the neck below the shoulders
        [-22.0, -19.8], [-18.5, -20.0],
        // up over the shoulders, the back, and the high round haunch
        [-12, -24.5 * $b], [-4, -27.8 * $b], [7, -26.4 * $b], [18, -26.0 * $b], [30, -29.0 * $b], [40, -25.5 * $b],
        // the back of the thigh, and the tail lying out behind, its tip curled up
        [46, -17], [47.5, -9.5], [52, -7.4], [60, -7.2], [66, -10.2], [68.5, -8.8], [66, -5.2], [58, -3.6], [49, -3.2],
        // the hind foot, and the floor line under the belly back to the paws
        [46, -0.4], [20, 0.3], [-20, 0.3], [-45, 0.3],
    ];
    foreach ($pts as &$p) if ($p[0] > -18) $p[0] = -18 + ($p[0] + 18) * 0.86;
    unset($p);
    return ig_drivein_spline($pts);
}

// A smooth closed curve through $pts ([x, y] pairs): Catmull-Rom, $steps points a span.
function ig_drivein_spline($pts, $steps = 8) {
    $n = count($pts); $out = [];
    for ($i = 0; $i < $n; $i++) {
        [$p0, $p1, $p2, $p3] = [$pts[($i - 1 + $n) % $n], $pts[$i], $pts[($i + 1) % $n], $pts[($i + 2) % $n]];
        for ($k = 0; $k < $steps; $k++) {
            $t = $k / $steps; $t2 = $t * $t; $t3 = $t2 * $t;
            $c = fn($j) => 0.5 * (2 * $p1[$j] + ($p2[$j] - $p0[$j]) * $t + (2 * $p0[$j] - 5 * $p1[$j] + 4 * $p2[$j] - $p3[$j]) * $t2 + (3 * $p1[$j] - $p0[$j] - 3 * $p2[$j] + $p3[$j]) * $t3);
            $out[] = [$c(0), $c(1)];
        }
    }
    return $out;
}

// The parts that hold still: sky, moon, tree line, the screen on its legs, the lot, the cars. $y1 is
// the top of the screen's face.
function ig_drivein_backdrop($y1) {
    static $cache = [];
    if (isset($cache[$y1])) return $cache[$y1];
    [$x1, $x2] = IG_DRIVEIN_X; $y2 = IG_DRIVEIN_BOTTOM; $hz = IG_DRIVEIN_HORIZON;
    $im = imagecreatetruecolor(1080, 1350);
    imagealphablending($im, true);
    // dusk: deep blue overhead, through violet and rose, to the last of the sunset glowing behind the trees
    $stops = [[0, 0x1B2050], [300, 0x2B2B60], [650, 0x4A3C72], [950, 0x845074], [1120, 0xCC765E], [$hz, 0xF0A45C]];
    for ($i = 0; $i < count($stops) - 1; $i++) {
        [$ya, $ca] = $stops[$i]; [$yb, $cb] = $stops[$i + 1];
        for ($y = $ya; $y < $yb; $y++) {
            $t = ($y - $ya) / ($yb - $ya);
            $ch = fn($sh) => (int) round((($ca >> $sh) & 255) + ((($cb >> $sh) & 255) - (($ca >> $sh) & 255)) * $t);
            imageline($im, 0, $y, 1079, $y, $ch(16) << 16 | $ch(8) << 8 | $ch(0));
        }
    }
    // a thin moon two days old, going down in the top-right
    $mx = 970; $my = 70; $mr = 17;
    for ($g = 6; $g >= 1; $g--) imagefilledellipse($im, $mx, $my, 2 * $mr + 18 * $g, 2 * $mr + 18 * $g, imagecolorallocatealpha($im, 0xC8, 0xD0, 0xF0, 124));
    $K = 4; $c = ($mr + 4) * $K;
    $M = imagecreatetruecolor(2 * $c, 2 * $c); imagesavealpha($M, true); imagealphablending($M, false);
    imagefill($M, 0, 0, imagecolorallocatealpha($M, 0, 0, 0, 127));
    imagefilledellipse($M, $c, $c, 2 * $mr * $K, 2 * $mr * $K, imagecolorallocate($M, 0xF4, 0xEE, 0xD8));
    $sx = $c - (int) round(0.32 * $mr * $K); $sy = $c - (int) round(0.42 * $mr * $K); $sd = (int) round(2.02 * $mr * $K);
    imagefilledellipse($M, $sx, $sy, $sd, $sd, imagecolorallocatealpha($M, 0, 0, 0, 127));
    imagefilledellipse($M, $sx, $sy, $sd, $sd, imagecolorallocatealpha($M, 0x2A, 0x30, 0x52, 96));   // earthshine
    $m2 = imagecreatetruecolor(2 * ($mr + 4), 2 * ($mr + 4)); imagesavealpha($m2, true); imagealphablending($m2, false);
    imagefill($m2, 0, 0, imagecolorallocatealpha($m2, 0, 0, 0, 127));
    imagecopyresampled($m2, $M, 0, 0, 0, 0, 2 * ($mr + 4), 2 * ($mr + 4), 2 * $c, 2 * $c);
    imagecopy($im, $m2, $mx - $mr - 4, $my - $mr - 4, 0, 0, 2 * ($mr + 4), 2 * ($mr + 4));
    imagedestroy($M); imagedestroy($m2);
    // the bottom at three times the size: tree line, legs, lot and cars
    $oy = $y2 - 10; $K = 3; $sh = 1350 - $oy;
    $L = imagecreatetruecolor(1080 * $K, $sh * $K); imagesavealpha($L, true); imagealphablending($L, false);
    imagefill($L, 0, 0, imagecolorallocatealpha($L, 0, 0, 0, 127)); imagealphablending($L, true);
    $Y = fn($y) => (int) round(($y - $oy) * $K);
    $tree = imagecolorallocate($L, 0x0A, 0x0B, 0x18);
    for ($x = 0; $x < 1080 * $K; $x++) {
        $xx = $x / $K;
        $h = $hz - 6 - 4 * sin($xx / 23 + 1) - 3 * sin($xx / 9.3) - 2 * abs(sin($xx / 4.1)) - 5 * max(0, sin($xx / 71 + 2));
        imageline($L, $x, $Y($h), $x, $sh * $K, $tree);
    }
    $steel = imagecolorallocate($L, 0x10, 0x10, 0x1A);
    foreach ([$x1 + 110, ($x1 + $x2) / 2, $x2 - 110] as $lx) {
        imagefilledrectangle($L, (int) (($lx - 6) * $K), $Y($y2), (int) (($lx + 6) * $K), $Y($hz + 8), $steel);
        imagesetthickness($L, 2 * $K);
        imageline($L, (int) (($lx - 6) * $K), $Y($y2 + 6), (int) (($lx + 40) * $K), $Y($hz + 4), $steel);
        imageline($L, (int) (($lx + 6) * $K), $Y($y2 + 6), (int) (($lx - 40) * $K), $Y($hz + 4), $steel);
        imagesetthickness($L, 1);
    }
    for ($y = $hz; $y < 1350; $y++) {
        $t = ($y - $hz) / (1350 - $hz);
        imagefilledrectangle($L, 0, $Y($y), 1080 * $K, $Y($y + 1), imagecolorallocate($L, (int) (0x26 - 20 * $t), (int) (0x20 - 16 * $t), (int) (0x2E - 20 * $t)));   // the lot, a little of the dusk still on it
    }
    foreach (IG_DRIVEIN_CARS as $car) if (empty($car[6])) ig_drivein_car($L, $oy, $car);
    $strip = imagecreatetruecolor(1080, $sh); imagesavealpha($strip, true); imagealphablending($strip, false);
    imagefill($strip, 0, 0, imagecolorallocatealpha($strip, 0, 0, 0, 127));
    imagecopyresampled($strip, $L, 0, 0, 0, 0, 1080, $sh, 1080 * $K, $sh * $K);
    imagedestroy($L);
    imagecopy($im, $strip, 0, $oy, 0, 0, 1080, $sh);
    imagedestroy($strip);
    // the screen's face: projected light, brightest in the middle, falling off to the edges
    $cxs = ($x1 + $x2) / 2; $cys = ($y1 + $y2) / 2 - 30;
    for ($y = $y1; $y <= $y2; $y++) {
        for ($x = $x1; $x <= $x2; $x++) {
            $t = pow(min(1.0, hypot(($x - $cxs) / (($x2 - $x1) * 0.62), ($y - $cys) / (($y2 - $y1) * 0.66))), 2.2);
            imagesetpixel($im, $x, $y, (int) (0xF5 - 0x2A * $t) << 16 | (int) (0xEF - 0x2E * $t) << 8 | (int) (0xE3 - 0x32 * $t));
        }
    }
    for ($i = 1; $i <= 6; $i++) imagerectangle($im, $x1 - $i, $y1 - $i, $x2 + $i, $y2 + $i, $i < 3 ? ig_hex($im, '#3A3846') : ig_hex($im, '#14131D'));
    return $cache[$y1] = $im;
}

// What the screen shows at $sec seconds into the loop, on top of the list ($bands are its rows, top and
// bottom): the tail of a countdown leader, then the rows going up one at a time, and at the very end the
// reel running out, back round to the leader. $f is the frame number, for the grain.
//   0.00 - 0.75   the leader: "3", then "2", the hand sweeping round twice a second
//   0.75          the pop: one frame of white
//   0.83 - 1.00   black
//   1.00 -        the rows, one every 0.15s, each with a flash as it lands
//  58.60 - 59.25  the picture starts to jump and flicker
//  59.25 - 60.00  out: clear film, white and scratched
function ig_drivein_reel($im, $sec, $y1, $bands, $f) {
    [$x1, $x2] = IG_DRIVEIN_X; $y2 = IG_DRIVEIN_BOTTOM;
    $W = $x2 - $x1 + 1; $H = $y2 - $y1 + 1;
    $hash = fn($n) => ig_rain_hash($f * 37 + $n, 311);
    $blank = ig_drivein_backdrop($y1);
    if ($sec < 0.75) {
        ig_drivein_leader($im, 2 * $sec, $y1, $f);                                    // the leader at double time
    } elseif ($sec < 0.83) {
        imagefilledrectangle($im, $x1, $y1, $x2, $y2, 0xF8F6F0);
    } elseif ($sec < 1.0) {
        imagefilledrectangle($im, $x1, $y1, $x2, $y2, 0x26232A);
        ig_drivein_grain($im, $f, $y1, 0x0E0C12, 0xBDB7AC);
    } elseif ($sec < 1.0 + 0.15 * count($bands) + 0.1) {
        foreach ($bands as $i => [$ba, $bb]) {
            $at = 1.0 + 0.15 * $i;
            if ($sec < $at) imagecopy($im, $blank, $x1, $ba, $x1, $ba, $W, $bb - $ba + 1);   // not up yet: just the lit screen
            elseif ($sec < $at + 0.09) imagefilledrectangle($im, $x1, $ba, $x2, $bb, 0x58 << 24 | 0xFFFCF4);   // landing, a flash
        }
    } elseif ($sec >= 59.25) {
        // out: the clear film at the end of the reel, white and scratched, flickering
        imagefilledrectangle($im, $x1, $y1, $x2, $y2, (int) (0xE8 + 0x14 * $hash(1)) * 0x010101 & 0xFFFFFF);
        ig_drivein_grain($im, $f, $y1, 0x8C8780, 0xFFFFFF, 3);
    } elseif ($sec >= 58.6) {
        // the picture jumping in the gate and the light stuttering
        $t = ($sec - 58.6) / 0.65;
        $dy = (int) round((($hash(2) - 0.5) * 2) * (3 + 16 * $t));
        if ($dy) {
            $c = imagecreatetruecolor($W, $H); imagecopy($c, $im, 0, 0, $x1, $y1, $W, $H);
            imagecopy($im, $c, $x1, $y1 + $dy, 0, 0, $W, $H);
            imagefilledrectangle($im, $x1, $dy > 0 ? $y1 : $y2 + $dy, $x2, $dy > 0 ? $y1 + $dy : $y2, 0x1A171E);   // the frame line showing
            imagedestroy($c);
        }
        $dip = $hash(3) < 0.25 + 0.4 * $t ? 70 + (int) (40 * $hash(4)) : 0;
        if ($dip) imagefilledrectangle($im, $x1, $y1, $x2, $y2, (127 - $dip) << 24 | 0x14121A);
        ig_drivein_grain($im, $f, $y1, 0x2A2730, 0xFFFFFF, 1 + (int) (2 * $t));
    }
}

// Dust and scratches on the film for frame $f, on the screen: dark specks, a few pale ones, and $scr
// fine scratches running down the frame.
function ig_drivein_grain($im, $f, $y1, $dark, $light, $scr = 1) {
    [$x1, $x2] = IG_DRIVEIN_X; $y2 = IG_DRIVEIN_BOTTOM;
    $h = fn($n) => ig_rain_hash($f * 53 + $n, 317);
    for ($i = 0; $i < 9; $i++) {
        $x = $x1 + 20 + ($x2 - $x1 - 40) * $h(3 * $i); $y = $y1 + 20 + ($y2 - $y1 - 40) * $h(3 * $i + 1);
        $r = 1 + 3 * $h(3 * $i + 2) * $h(3 * $i + 2);
        imagefilledellipse($im, (int) $x, (int) $y, (int) round(2 * $r), (int) round(2 * $r * (0.6 + $h(100 + $i))), (int) (40 + 50 * $h(200 + $i)) << 24 | ($i % 3 ? $dark : $light));
    }
    for ($i = 0; $i < $scr; $i++) {
        if ($h(300 + $i) > 0.75) continue;
        $x = (int) ($x1 + 30 + ($x2 - $x1 - 60) * $h(310 + $i));
        imageline($im, $x, $y1, $x + (int) (4 * ($h(320 + $i) - 0.5)), $y2, (int) (60 + 40 * $h(330 + $i)) << 24 | $light);
    }
}

// The countdown leader on the screen at $sec (0 .. 1.5, in its own seconds): the grey field, the two rings and the cross,
// the hand sweeping round once a second darkening what it's passed, the number big in the middle; the
// picture weaving a little in the gate, the light flickering, dust and a scratch. Drawn at twice the
// size and brought down.
function ig_drivein_leader($im, $sec, $y1, $f) {
    static $field = [];
    [$x1, $x2] = IG_DRIVEIN_X; $y2 = IG_DRIVEIN_BOTTOM;
    $W = $x2 - $x1 + 1; $H = $y2 - $y1 + 1;
    if (!isset($field[$y1])) {                                                        // the projected grey, falling off to the edges
        $F = imagecreatetruecolor($W, $H);
        $cx = $W / 2; $cy = $H / 2;
        for ($y = 0; $y < $H; $y++) for ($x = 0; $x < $W; $x++) {
            $t = pow(min(1.0, hypot(($x - $cx) / ($W * 0.62), ($y - $cy) / ($H * 0.66))), 2.0);
            $v = (int) (0xCF - 0x3A * $t);
            imagesetpixel($F, $x, $y, $v << 16 | ($v - 3) << 8 | ($v - 9));
        }
        $field[$y1] = $F;
    }
    $n = $sec < 1.0 ? 3 : 2;
    $p = $sec - floor($sec);                                                          // how far round the hand is
    $h = fn($i) => ig_rain_hash($f * 29 + $i, 313);
    $K = 2; $L = imagecreatetruecolor($W * $K, $H * $K); imagesavealpha($L, true); imagealphablending($L, false);
    imagefill($L, 0, 0, imagecolorallocatealpha($L, 0, 0, 0, 127)); imagealphablending($L, true);
    $cx = (int) ($W / 2 * $K); $cy = (int) ($H / 2 * $K);
    $R = (int) (min($W, $H) * 0.40 * $K);
    $white = imagecolorallocatealpha($L, 0xF4, 0xF1, 0xEA, 8);
    if ($p > 0.004) imagefilledarc($L, $cx, $cy, 2 * $R, 2 * $R, 270, (int) (270 + 360 * $p), imagecolorallocatealpha($L, 0x4A, 0x46, 0x40, 70), IMG_ARC_PIE);   // swept
    foreach ([$R, (int) ($R * 0.84)] as $r) for ($d = -2 * $K; $d <= 2 * $K; $d++) imageellipse($L, $cx, $cy, 2 * ($r + $d), 2 * ($r + $d), $white);   // the rings (GD won't thicken an ellipse)
    imagesetthickness($L, 3 * $K);
    imageline($L, 0, $cy, $W * $K, $cy, $white);
    imageline($L, $cx, 0, $cx, $H * $K, $white);
    $a = deg2rad(270 + 360 * $p);                                                     // the hand
    imageline($L, $cx, $cy, (int) ($cx + cos($a) * $R), (int) ($cy + sin($a) * $R), imagecolorallocatealpha($L, 0x2A, 0x27, 0x24, 20));
    imagesetthickness($L, 1);
    $size = 250 * $K; $bb = imagettfbbox($size, 0, IG_FONT_MARQUEE_TITLE, (string) $n);
    imagettftext($L, $size, 0, (int) ($cx - ($bb[2] + $bb[0]) / 2), (int) ($cy - ($bb[5] + $bb[1]) / 2), imagecolorallocatealpha($L, 0x1E, 0x1C, 0x22, 0), IG_FONT_MARQUEE_TITLE, (string) $n);
    $S = imagecreatetruecolor($W, $H); imagecopy($S, $field[$y1], 0, 0, 0, 0, $W, $H); imagealphablending($S, true);
    imagecopyresampled($S, $L, 0, 0, 0, 0, $W, $H, $W * $K, $H * $K);
    imagedestroy($L);
    $dy = (int) round(4 * ($h(1) - 0.5)); $dx = (int) round(2 * ($h(2) - 0.5));       // weaving in the gate
    imagefilledrectangle($im, $x1, $y1, $x2, $y2, 0x1A171E);
    imagecopy($im, $S, $x1 + $dx, $y1 + $dy, 0, 0, $W, $H);
    imagedestroy($S);
    $fl = (int) (18 * $h(3));                                                         // the light flickering
    if ($fl > 4) imagefilledrectangle($im, $x1, $y1, $x2, $y2, (127 - $fl) << 24 | 0x14121A);
    ig_drivein_grain($im, $f, $y1, 0x2A2730, 0xF4F1EA);
}

// The projector, nearest us: a modern digital one, a plain box on a post, seen from behind and to the
// right with its lens pointed up across the lot at the screen, so it narrows away from us. Drawn at
// three times the size and brought down.
function ig_drivein_projector($im) {
    $K = 3; $ox = 900; $oy = 1200; $W = 170; $H = 150;
    $L = imagecreatetruecolor($W * $K, $H * $K); imagesavealpha($L, true); imagealphablending($L, false);
    imagefill($L, 0, 0, imagecolorallocatealpha($L, 0, 0, 0, 127)); imagealphablending($L, true);
    $P = fn($x, $y) => [(int) round(($x - $ox) * $K), (int) round(($y - $oy) * $K)];
    $poly = function ($pts, $col) use ($L, $P) { $q = []; foreach ($pts as [$x, $y]) { [$a, $b] = $P($x, $y); $q[] = $a; $q[] = $b; } imagefilledpolygon($L, $q, $col); };
    $line = function ($x1, $y1, $x2, $y2, $t, $col) use ($L, $P, $K) { imagesetthickness($L, max(1, (int) round($t * $K))); [$a, $b] = $P($x1, $y1); [$c, $d] = $P($x2, $y2); imageline($L, $a, $b, $c, $d, $col); imagesetthickness($L, 1); };
    $back = imagecolorallocate($L, 0x1C, 0x1B, 0x27);
    $side = imagecolorallocate($L, 0x10, 0x10, 0x19);
    $top  = imagecolorallocate($L, 0x3A, 0x37, 0x46);
    $post = imagecolorallocate($L, 0x0B, 0x0B, 0x13);
    // the post and its foot
    $line(1006, 1288, 1006, 1352, 7, $post);
    $poly([[984, 1350], [1028, 1350], [1022, 1344], [990, 1344]], $post);
    // the box: the near end toward us, the far end smaller, up and to the left
    $n = [[968, 1246], [1046, 1246], [1046, 1290], [968, 1290]];
    $f = [[936, 1230], [996, 1230], [996, 1264], [936, 1264]];
    $poly([$f[0], $f[1], $n[1], $n[0]], $top);                                      // the top, catching the screen's light
    $poly([$f[0], $n[0], $n[3], $f[3]], $side);                                     // the side toward the screen
    $poly([[970, 1246], [1044, 1246], [1046, 1248], [1046, 1288], [1044, 1290], [970, 1290], [968, 1288], [968, 1248]], $back);
    $line($f[0][0] + 1, $f[0][1] + 0.5, $n[0][0], $n[0][1], 1.0, imagecolorallocatealpha($L, 0xE8, 0xDC, 0xC0, 70));   // its edge, lit
    foreach ([1260, 1266, 1272] as $vy) $line(1000, $vy, 1036, $vy, 1.4, imagecolorallocate($L, 0x12, 0x12, 0x1B));   // a vent
    [$a, $b] = $P(980, 1282); imagefilledellipse($L, $a, $b, 2 * $K, 2 * $K, imagecolorallocate($L, 0x7F, 0xC8, 0xFF));  // the power light
    $sp = imagecreatetruecolor($W, $H); imagesavealpha($sp, true); imagealphablending($sp, false);
    imagefill($sp, 0, 0, imagecolorallocatealpha($sp, 0, 0, 0, 127));
    imagecopyresampled($sp, $L, 0, 0, 0, 0, $W, $H, $W * $K, $H * $K);
    imagedestroy($L);
    imagecopy($im, $sp, $ox, $oy, 0, 0, $W, $H);
    imagedestroy($sp);
}

// A plane crossing the sky: in from the right edge below the moon, climbing on a straight diagonal out
// through the top edge near the middle, clear of the moon and above the heading. A small airliner seen
// from below, dark against the dusk; steady red and green on the wingtips, a white strobe on each
// that double-flashes, a red beacon blinking on its belly, and a contrail off each engine, pink and
// gold with the sun that's already gone down here. One crossing a loop, from off the frame to off it again (contrail and all), so the loop joins;
// on a still it's partway across.
function ig_drivein_plane($im, $u, $animated) {
    $a = $animated ? $u : 0.25;                                          // a still catches it early, out in the open sky on the right
    $t = ($a - 0.14) / 0.70;
    if ($t <= 0 || $t >= 1) return;
    [$sx, $sy, $ex, $ey] = [1122, 214, 520, -28];                                     // a little off the frame at each end
    $len = hypot($ex - $sx, $ey - $sy); $dx = ($ex - $sx) / $len; $dy = ($ey - $sy) / $len;
    $go = $t * ($len + 190);                                                          // on past the edge until the contrail's gone too
    $cx = $sx + $dx * $go; $cy = $sy + $dy * $go;
    $k = 1.25 - 0.15 * $t;                                                            // a little smaller as it climbs away
    $rot = fn($x, $y) => [$cx + ($x * $dx - $y * $dy) * $k, $cy + ($x * $dy + $y * $dx) * $k];   // plane units (nose +x) to the page
    // contrails, one off each engine, merging as they spread and thin
    foreach ([-6.5, 6.5] as $ey0) {
        [$px, $py] = $rot(-4, $ey0);
        for ($d = 0; $d < 170; $d += 1.1) {
            $f = $d / 170;
            $w = $ey0 * (1 - min(1, $f * 3)) * $k;                                    // drawing in to one line behind it
            ig_drivein_point($im, $px - $dx * $d + ($w - $ey0 * $k) * -$dy, $py - $dy * $d + ($w - $ey0 * $k) * $dx, 0.3 + 1.3 * $f, 0xF2B48E, 0.24 * pow(1 - $f, 1.4));   // up there it still has the sun
        }
    }
    // its shape, at three times the size, brought down soft
    $K = 3; $S = 64; $o = $S / 2;
    $sp = imagecreatetruecolor($S * $K, $S * $K); imagesavealpha($sp, true); imagealphablending($sp, false);
    imagefill($sp, 0, 0, imagecolorallocatealpha($sp, 0, 0, 0, 127)); imagealphablending($sp, true);
    $fx = floor($cx); $fy = floor($cy);
    $poly = function ($pts, $col) use ($sp, $rot, $K, $o, $fx, $fy) {
        $q = []; foreach ($pts as [$x, $y]) { [$a, $b] = $rot($x, $y); $q[] = (int) round(($a - $fx + $o) * $K); $q[] = (int) round(($b - $fy + $o) * $K); }
        imagefilledpolygon($sp, $q, $col);
    };
    $body = imagecolorallocate($sp, 0x10, 0x0F, 0x1E);                             // dark against the dusk
    $wing = imagecolorallocate($sp, 0x0D, 0x0C, 0x1A);
    foreach ([-1, 1] as $sd) {
        $poly([[4, 1.2 * $sd], [-6, 16.5 * $sd], [-9, 16.8 * $sd], [-5, 1.2 * $sd]], $wing);              // swept wings
        $poly([[-12.5, 1.0 * $sd], [-16.5, 6.6 * $sd], [-18.2, 6.6 * $sd], [-16.2, 0.8 * $sd]], $wing);   // tailplane
        $poly([[2.2, 5.4 * $sd], [-2.8, 5.4 * $sd], [-2.8, 7.6 * $sd], [2.2, 7.6 * $sd]], $body);          // engines
    }
    $poly([[17.8, 0], [16.6, -1.8], [13, -2.4], [-12, -2.0], [-17, -0.8], [-17.8, 0], [-17, 0.8], [-12, 2.0], [13, 2.4], [16.6, 1.8]], $body);
    $dn = imagecreatetruecolor($S, $S); imagesavealpha($dn, true); imagealphablending($dn, false);
    imagefill($dn, 0, 0, imagecolorallocatealpha($dn, 0, 0, 0, 127));
    imagecopyresampled($dn, $sp, 0, 0, 0, 0, $S, $S, $S * $K, $S * $K);
    imagealphablending($im, true);
    imagecopy($im, $dn, (int) ($fx - $o), (int) ($fy - $o), 0, 0, $S, $S);
    imagedestroy($sp); imagedestroy($dn);
    // its lights
    $sec = $a * 48;
    $strobe = $animated ? (fmod($sec, 1.2) < 0.08 || (fmod($sec, 1.2) > 0.2 && fmod($sec, 1.2) < 0.28)) : true;
    $beacon = $animated ? fmod($sec + 0.5, 1.0) < 0.2 : false;
    $wl = $rot(-8.2, -16.8); $wr = $rot(-8.2, 16.8);
    ig_drivein_point($im, $wl[0], $wl[1], 0.6, 0xE0484A, 0.9);                         // red, port
    ig_drivein_point($im, $wr[0], $wr[1], 0.6, 0x52D08A, 0.9);                         // green, starboard
    [$tx, $ty] = $rot(-17.6, 0); ig_drivein_point($im, $tx, $ty, 0.4, 0xF4F1E8, 0.6);  // the tail
    if ($beacon) { [$bx, $by] = $rot(1, 0); ig_drivein_point($im, $bx, $by, 0.7, 0xF0504A, 1.0); }
    if ($strobe) foreach ([$wl, $wr] as [$px, $py]) ig_drivein_point($im, $px, $py, 1.1, 0xFFFFFF, 1.0);
}

function ig_drivein_overlay($im, $u, $y1, $animated = true) {
    [$x1, $x2] = IG_DRIVEIN_X; $y2 = IG_DRIVEIN_BOTTOM;
    [$lx, $ly] = IG_DRIVEIN_LENS;
    $fr = fn($v) => $v - floor($v);
    $k = (int) floor($fr($u) * 7.5 * IG_ANIM_FRAMES);
    $show = ($fr($u) * IG_DRIVEIN_LOOP - IG_DRIVEIN_SHOW) / 48;                       // the lot's own clock: below 0 during the leader, past 1 near the end
    // stars: only the first few out, up high, thickest toward the moon
    for ($i = 0; $i < 90; $i++) {
        if (ig_rain_hash($i, 208) > 0.4) continue;                                    // dusk: only the first few are out
        $side = ig_rain_hash($i, 201);
        if ($side >= 0.72) continue;                                                  // and none yet low in the bright sky
        if ($side < 0.72) { $sx = 1080 * pow(ig_rain_hash($i, 202), 0.55); $sy = 6 + 230 * pow(ig_rain_hash($i, 203), 1.4); }
        else { $sx = $x2 + 16 + (1074 - $x2 - 16) * ig_rain_hash($i, 202); $sy = $y1 + 640 * ig_rain_hash($i, 203); }
        if (hypot($sx - 970, $sy - 70) < 30) continue;
        if ($sx < 760 && $sy > 50 && $sy < $y1 + 4) continue;                      // not behind the heading
        $tw = 0.55 + 0.45 * sin(2 * M_PI * ((2 + (int) (6 * ig_rain_hash($i, 204))) * $u + ig_rain_hash($i, 205)));
        ig_drivein_point($im, $sx, $sy, $i % 9 === 0 ? 0.9 : 0.4, 0xF1ECE0, 0.8 * (0.35 + 0.55 * ig_rain_hash($i, 206)) * ($animated ? $tw : 0.8));
    }
    ig_drivein_point($im, 1004, 742, 1.3, 0xFFF8EC, 0.95);                            // the evening star, low in the glow, steady
    ig_drivein_point($im, 1004, 742, 3.2, 0xFFF0D8, 0.18);
    ig_drivein_plane($im, $show, $animated);
    if ($animated) imagefilledrectangle($im, $x1, $y1, $x2, $y2, (125 - (int) round(4 * ig_rain_hash($k, 207))) << 24 | 0x1A1420);
    // the cars with something going on in them, drawn fresh (still, a moment from the middle of it)
    $live = array_filter(IG_DRIVEIN_CARS, fn($c) => !empty($c[6]));
    if ($live) {
        $K = 3; $oy = IG_DRIVEIN_HORIZON; $sh = 1350 - $oy;
        $C = imagecreatetruecolor(1080 * $K, $sh * $K); imagesavealpha($C, true); imagealphablending($C, false);
        imagefill($C, 0, 0, imagecolorallocatealpha($C, 0, 0, 0, 127)); imagealphablending($C, true);
        foreach ($live as $car) ig_drivein_car($C, $oy, $car, $animated ? $show : (['dog' => 0.36][$car[6]] ?? 0.10));
        $strip = imagecreatetruecolor(1080, $sh); imagesavealpha($strip, true); imagealphablending($strip, false);
        imagefill($strip, 0, 0, imagecolorallocatealpha($strip, 0, 0, 0, 127));
        imagecopyresampled($strip, $C, 0, 0, 0, 0, 1080, $sh, 1080 * $K, $sh * $K);
        imagedestroy($C);
        imagecopy($im, $strip, 0, $oy, 0, 0, 1080, $sh);
        imagedestroy($strip);
    }
    // the beam: from the lens, spreading back across the lot to the screen; drawn on its own layer
    // so the screen itself can be cut out of it (the light only shows in the air)
    $B = imagecreatetruecolor(1080, 1350); imagesavealpha($B, true); imagealphablending($B, false);
    $none = imagecolorallocatealpha($B, 0, 0, 0, 127);
    imagefill($B, 0, 0, $none); imagealphablending($B, true);
    $hull = [$lx, $ly, $x2, $y1, $x2, $y2, $x1, $y2];
    imagefilledpolygon($B, $hull, imagecolorallocatealpha($B, 0xF6, 0xEA, 0xCE, 116));
    $targets = [];
    for ($r = 0; $r < 16; $r++) {
        $t = ($r + 0.5) / 16 * (($y2 - $y1) + ($x2 - $x1));
        $targets[] = $t < $y2 - $y1 ? [$x2, $y1 + $t] : [$x2 - ($t - ($y2 - $y1)), $y2];
    }
    foreach ($targets as $r => [$tx, $ty]) {
        $a = 0.05 + 0.04 * ($animated ? sin(2 * M_PI * ((3 + (int) (5 * ig_rain_hash($r, 210))) * $u + ig_rain_hash($r, 211))) : 0.3);
        $wd = 16 + 26 * ig_rain_hash($r, 209);
        $nx = -($ty - $ly); $ny = $tx - $lx; $nl = hypot($nx, $ny); $nx /= $nl; $ny /= $nl;
        imagefilledpolygon($B, [$lx, $ly, (int) round($tx + $nx * $wd / 2), (int) round($ty + $ny * $wd / 2), (int) round($tx - $nx * $wd / 2), (int) round($ty - $ny * $wd / 2)],
            imagecolorallocatealpha($B, 0xFF, 0xEE, 0xCC, 127 - (int) round(127 * max(0.0, $a))));
    }
    for ($g = 18; $g >= 1; $g--) imagefilledellipse($B, $lx, $ly, 8 + 6 * $g, (int) round(6 + 4.6 * $g), imagecolorallocatealpha($B, 0xFF, 0xE6, 0xB8, 123));
    for ($i = 0; $i < 60; $i++) {                                                   // dust turning in it
        $t = $fr(ig_rain_hash($i, 212) + ($animated ? (1 + (int) (2 * ig_rain_hash($i, 213))) * $u : 0));
        [$tx, $ty] = $targets[(int) floor(16 * ig_rain_hash($i, 214))];
        $f = 0.06 + 0.9 * $t;
        $px = $lx + ($tx - $lx) * $f + 9 * sin(2 * M_PI * (2 * $u + ig_rain_hash($i, 215)));
        $py = $ly + ($ty - $ly) * $f + 6 * cos(2 * M_PI * (1 * $u + ig_rain_hash($i, 218)));
        $glint = 0.5 + 0.5 * sin(2 * M_PI * ((4 + (int) (5 * ig_rain_hash($i, 216))) * $u + ig_rain_hash($i, 217)));
        ig_drivein_point($B, $px, $py, 0.7, 0xFFF4DC, 0.75 * $glint * pow(1 - $t, 0.8) * min(1.0, 6 * $t));
    }
    imagealphablending($B, false);
    imagefilledrectangle($B, $x1 - 6, $y1 - 6, $x2 + 6, $y2 + 6, $none);
    imagecopy($im, $B, 0, 0, 0, 0, 1080, 1350);
    imagedestroy($B);
    ig_drivein_projector($im);
    imagefilledellipse($im, $lx, $ly, 6, 5, ig_hex($im, '#FFF7E6'));
}

// The heading, out in the sky: the chip, the kicker and (given) the date, in the Austin card's places.
function ig_drivein_heading($im, $date, $kickerDate = false) {
    $red = ig_hex($im, '#C4494E'); $paper = ig_hex($im, '#F5EFE3');
    $chipBox = imagettfbbox(20, 0, IG_FONT_BODY, 'CINEMA TEXAS'); $chipW = $chipBox[2] - $chipBox[0];
    ig_pill($im, 80, 70, 80 + $chipW + 48, 110, $red);
    imagettftext($im, 20, 0, 104, 97, $paper, IG_FONT_BODY, 'CINEMA TEXAS');
    if ($kickerDate) {
        $tx = 80 + $chipW + 72;
        imagettftext($im, 21, 0, $tx, 98, ig_hex($im, '#E58A6A'), IG_FONT_BODY, 'TODAY IN AUSTIN');
        $b = imagettfbbox(21, 0, IG_FONT_BODY, 'TODAY IN AUSTIN');
        imagettftext($im, 21, 0, $tx + ($b[2] - $b[0]) + 18, 98, ig_hex($im, '#A49CB4'), IG_FONT_BODY, '·  ' . date('l, F j', $date));
    } else {
        imagettftext($im, 22, 0, 80, 152, ig_hex($im, '#E58A6A'), IG_FONT_BODY, 'TODAY IN AUSTIN');
        imagettftext($im, 46, 0, 80, 202, ig_hex($im, '#F2EEE5'), IG_FONT_HEADLINE, date('l, F j', $date));
    }
}

function ig_build_list_page_austin_drivein(array $films, $date, $moreCount = 0, $anim = null) {
    $w = 1080; $h = 1350;
    $y1 = 248;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);
    imagecopy($im, ig_drivein_backdrop($y1), 0, 0, 0, 0, $w, $h);
    [$x1, $x2] = IG_DRIVEIN_X; $y2 = IG_DRIVEIN_BOTTOM;
    $ink    = ig_hex($im, IG_DRIVEIN_INK);
    $red    = ig_hex($im, '#922E32');
    $muted  = ig_hex($im, '#76665C');
    $time   = ig_hex($im, '#A9461F');
    $stripe = imagecolorallocatealpha($im, 0x8A, 0x70, 0x52, 116);
    ig_drivein_heading($im, $date);

    // the list, on the screen
    $margin = 80; $right = $x2 - 30;
    $y = $y1 + 38;
    $rows = array_slice($films, 0, 10); $extra = count($films) - count($rows);
    $more = $extra + $moreCount > 0 ? 40 : 0;
    $g = ig_list_row_geometry(min(count($films), 10));
    $sc = min(1.0, ($y2 - 12 - $more - $y + 15) / max(1, count($rows) * $g['rowHeight']));
    foreach (['thumbW', 'thumbH', 'rowHeight', 'titleSize', 'metaSize', 'titleOffsetY', 'metaOffsetY', 'timeOffsetY'] as $key) $g[$key] = (int) round($g[$key] * $sc);
    $textX = $margin + $g['thumbW'] + 24; $tw = $right - $textX;
    $bands = [];
    if (empty($films)) imagettftext($im, 26, 0, $margin, $y + 30, $muted, IG_FONT_BODY, 'Nothing scraped for today — check back later.');
    foreach ($rows as $i => $film) {
        $bands[] = [$y - 13, $y + $g['rowHeight'] - 15];
        if ($i % 2 === 1) imagefilledrectangle($im, $x1 + 14, $y - 13, $x2 - 14, $y + $g['rowHeight'] - 15, $stripe);
        $thumb = ig_fetch_thumb($film['poster'], $g['thumbW'], $g['thumbH']);
        if ($thumb) { imagecopy($im, $thumb, $margin, $y, 0, 0, $g['thumbW'], $g['thumbH']); imagedestroy($thumb); }
        else {
            imagefilledrectangle($im, $margin, $y, $margin + $g['thumbW'], $y + $g['thumbH'], $stripe);
            $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
            $is = max(18, (int) round($g['titleSize'] * 1.2));
            $ib = imagettfbbox($is, 0, IG_FONT_HEADLINE, $initial);
            imagettftext($im, $is, 0, (int) ($margin + ($g['thumbW'] - ($ib[2] - $ib[0])) / 2), $y + (int) ($g['thumbH'] / 2) + (int) round($is / 3), $muted, IG_FONT_HEADLINE, $initial);
        }
        $title = ig_fit_text(mb_strtoupper($film['title']), IG_FONT_HEADLINE, $g['titleSize'], $tw - ig_print_tag_reserve($film, $g['titleSize']));
        imagettftext($im, $g['titleSize'], 0, $textX, $y + $g['titleOffsetY'], $ink, IG_FONT_HEADLINE, $title);
        ig_format_tag_title($im, $film, $textX, $y + $g['titleOffsetY'], $g['titleSize'], $title, IG_FONT_HEADLINE);
        $row = ig_row_text($film, $g['metaSize'], $textX, ig_row_title_end($film, $g['titleSize'], IG_FONT_HEADLINE, $title, $textX), $tw);
        ig_row_draw($im, $row, $g['metaSize'], $y + $g['titleOffsetY'], $y + $g['metaOffsetY'], $muted, $time);
        $y += $g['rowHeight'];
    }
    $totalMore = $extra + $moreCount;
    if ($totalMore > 0) {
        $label = "+{$totalMore} MORE";
        $textY = min($y2 - 18, $y + 14);
        imagettftext($im, 22, 0, $margin, $textY, $red, IG_FONT_BODY, $label);
        if ($moreCount > 0) {
            $box = imagettfbbox(22, 0, IG_FONT_BODY, $label);
            $ax = $margin + ($box[2] - $box[0]) + 18;
            ig_draw_arrow($im, $ax, $textY - 9, $ax + 28, $red);
        }
    }
    imagettftext($im, 22, 0, 80, $h - 50, ig_hex($im, '#A49CB4'), IG_FONT_BODY, 'Full schedule at cinematx.net');
    if ($bands) $bands[count($bands) - 1][1] = $y2 - 8;                               // the last row brings the "+ more" up with it
    if ($anim !== null) ig_drivein_reel($im, $anim['frame'] % $anim['frames'] / $anim['frames'] * IG_DRIVEIN_LOOP, $y1, $bands, $anim['frame']);
    ig_drivein_overlay($im, $anim !== null ? ($anim['frame'] % $anim['frames']) / $anim['frames'] : IG_DRIVEIN_STILL, $y1, $anim !== null);
    return $im;
}

// Evening in Austin, golden-hour half — the only theme where the list page
// and the spotlight page intentionally use different palettes rather than
// one shared one: this is the light end of a sunset that the spotlight
// pages carry into full dark. A thin sky accent across the top (gradient
// and a setting sun, no buildings — drawn architecture reads as generic
// rather than specifically Austin, so it's just the sky) with no text on
// it; everything below sits on solid warm card stock for guaranteed
// legibility, the same reason Darkroom's spotlight page stopped putting
// its wordmark over the hero.
function ig_build_list_page_austin(array $films, $date, $moreCount = 0, $anim = null) {
    if (ig_december($date)) return ig_build_list_page_austin_drivein($films, $date, $moreCount, $anim);
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    $cream       = ig_hex($im, '#FAF1DE');
    $skyTop      = ig_hex($im, '#F7E1B5');
    $skyBottom   = ig_hex($im, '#E8834E');
    $plum        = ig_hex($im, '#4A2338');
    $red         = ig_hex($im, '#922E32');
    $muted       = ig_hex($im, '#8C7562');
    $terracotta  = ig_hex($im, '#C0562B');
    $divider     = ig_hex($im, '#E4D5BC');
    $placeholder = ig_hex($im, '#EDE1C8');
    $stripe      = ig_hex($im, '#F3E9D4');

    imagefill($im, 0, 0, $cream);

    $margin = 80;
    $season = ig_halloween_season($date);
    $skyH   = $season ? 170 : 110;

    if ($season) {
        // October: the sunset has gone on to dusk — see ig_austin_dusk().
        $af = $anim !== null ? $anim['frame'] % IG_AUSTIN_LOOP : IG_AUSTIN_STILL_FRAME;
        ig_austin_dusk($im, $w, 0, $skyH, $af, [
            'sky' => ['#1B1030', '#6E2A55', '#E8834E'], 'stars' => 34, 'bats' => 6, 'tumble' => false,
            'moonX' => 690, 'towerX' => 940, 'oakX' => 150, 'sign' => ig_austin_sign($date), 'signX' => 340,
        ]);
    } else {
        ig_gradient_fill($im, 0, 0, $w - 1, $skyH, $skyTop, $skyBottom);
        ig_glow_sun($im, $w - $margin - 110, $skyH - 20, 20, ig_hex($im, '#FFF3D6'), $skyBottom);
        ig_bat_mark($im, $margin + 60, 34, 18, $plum);
        ig_bat_mark($im, $margin + 130, 22, 15, $plum);
        ig_bat_mark($im, $margin + 100, 56, 13, $plum);
    }

    // The horizon has to occlude the sun, not sit in front of it — the sun
    // is drawn into the sky first, then the ground redrawn on top so
    // anything the glow bled past $skyH gets clipped at a hard edge, the
    // way a real setting sun disappears behind the horizon rather than
    // glowing through it.
    imagefilledrectangle($im, 0, $skyH, $w, $h, $cream);

    $chipText = 'CINEMA TEXAS';
    $chipBox  = imagettfbbox(20, 0, IG_FONT_BODY, $chipText);
    $chipW    = $chipBox[2] - $chipBox[0];
    ig_pill($im, $margin, $skyH + 18, $margin + $chipW + 48, $skyH + 58, $red);
    imagettftext($im, 20, 0, $margin + 24, $skyH + 45, $cream, IG_FONT_BODY, $chipText);

    $y = $skyH + 100;
    imagettftext($im, 22, 0, $margin, $y, $red, IG_FONT_BODY, strtoupper('Today in Austin'));
    $y += 50;
    imagettftext($im, 46, 0, $margin, $y, $plum, IG_FONT_HEADLINE, date('l, F j', $date));
    $y += 42;

    imagefilledrectangle($im, $margin, $y, $w - $margin, $y + 1, $divider);
    $y += 36;

    $geo    = ig_list_row_geometry(min(count($films), 10));
    $thumbW = $geo['thumbW'];
    $thumbH = $geo['thumbH'];
    $textX  = $margin + $thumbW + 28;
    $textMaxWidth = $w - $margin - $textX;

    $rowHeight = $geo['rowHeight'];
    $footerY   = $h - 60;
    $rows      = array_slice($films, 0, 10);
    $extra     = count($films) - count($rows);

    if (empty($films)) {
        imagettftext($im, 28, 0, $margin, $y, $muted, IG_FONT_BODY, 'Nothing scraped for today — check back later.');
    }

    $lastIndex = count($rows) - 1;
    foreach ($rows as $i => $film) {
        // Zebra banding, same technique as every other theme — a strip a
        // couple RGB points off the cream background, behind every other row.
        if ($i % 2 === 1) {
            imagefilledrectangle($im, $margin, $y - 15, $w - $margin, $y + $rowHeight - 15, $stripe);
        }

        $thumb = ig_fetch_thumb($film['poster'], $thumbW, $thumbH);
        if ($thumb) {
            imagecopy($im, $thumb, $margin, $y, 0, 0, $thumbW, $thumbH);
            imagedestroy($thumb);
        } else {
            imagefilledrectangle($im, $margin, $y, $margin + $thumbW, $y + $thumbH, $placeholder);
            $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
            $initSize = max(20, (int) round($geo['titleSize'] * 1.2));
            $ibox = imagettfbbox($initSize, 0, IG_FONT_HEADLINE, $initial);
            $iw = $ibox[2] - $ibox[0];
            imagettftext($im, $initSize, 0, (int) ($margin + ($thumbW - $iw) / 2), $y + (int) ($thumbH / 2) + (int) round($initSize / 3), $muted, IG_FONT_HEADLINE, $initial);
        }

        $title = ig_fit_text(mb_strtoupper($film['title']), IG_FONT_HEADLINE, $geo['titleSize'], $textMaxWidth - ig_print_tag_reserve($film, $geo['titleSize']));
        imagettftext($im, $geo['titleSize'], 0, $textX, $y + $geo['titleOffsetY'], $plum, IG_FONT_HEADLINE, $title);
        ig_format_tag_title($im, $film, $textX, $y + $geo['titleOffsetY'], $geo['titleSize'], $title, IG_FONT_HEADLINE);

        $row = ig_row_text($film, $geo['metaSize'], $textX, ig_row_title_end($film, $geo['titleSize'], IG_FONT_HEADLINE, $title, $textX), $textMaxWidth);
        ig_row_draw($im, $row, $geo['metaSize'], $y + $geo['titleOffsetY'], $y + $geo['metaOffsetY'], $muted, $terracotta);

        $y += $rowHeight;
        if ($i < $lastIndex) {
            imagefilledrectangle($im, $margin, $y - 15, $w - $margin, $y - 14, $divider);
        }
    }

    $totalMore = $extra + $moreCount;
    if ($totalMore > 0) {
        $label = "+{$totalMore} MORE";
        $midY  = $y + (int) round(($footerY - 30 - $y) / 2);
        $textY = $midY + 8;
        imagettftext($im, 28, 0, $margin, $textY, $red, IG_FONT_BODY, $label);
        if ($moreCount > 0) {
            $box = imagettfbbox(28, 0, IG_FONT_BODY, $label);
            $tw  = $box[2] - $box[0];
            $ax  = $margin + $tw + 22;
            ig_draw_arrow($im, $ax, $textY - 12, $ax + 34, $red);
        }
    }

    imagettftext($im, 22, 0, $margin, $footerY, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');

    if ($season) ig_austin_foreground($im, $w, $h, $af, $anim !== null);

    return $im;
}

// The list-thumbnail URL fetch_tmdb() gives every film is sized w300; a
// full-bleed feature-page hero wants more detail. Same image, size segment
// swapped — no change to the TMDB cache fetch_tmdb() already keeps.
function ig_hero_url($poster_url) {
    if (!$poster_url) return null;
    return preg_replace('#/t/p/w\d+#', '/t/p/w780', $poster_url);
}

/**
 * Wraps $text across at most $maxLines lines that each fit $maxWidth,
 * ellipsizing the last line if there's more text than fits. Generalises
 * ig_fit_text()'s single-line truncation to a paragraph.
 */
function ig_wrap_lines($text, $font, $size, $maxWidth, $maxLines) {
    // Some venues' synopses carry invisible characters (zero-width spaces and the like), which
    // the fonts draw as a row of empty boxes.
    $text = (string) preg_replace('/[\x{00AD}\x{200B}-\x{200F}\x{2060}\x{FEFF}]/u', '', (string) $text);
    $text = trim($text);
    if ($text === '' || $maxLines < 1) return [];

    $words   = preg_split('/\s+/', $text);
    $lines   = [];
    $current = '';

    foreach ($words as $word) {
        $test = $current === '' ? $word : "$current $word";
        $bbox = imagettfbbox($size, 0, $font, $test);
        if ($current !== '' && $bbox[2] - $bbox[0] > $maxWidth) {
            $lines[] = $current;
            if (count($lines) === $maxLines) { $current = ''; break; }
            $current = $word;
        } else {
            $current = $test;
        }
    }
    if (count($lines) < $maxLines && $current !== '') $lines[] = $current;

    $consumed = 0;
    foreach ($lines as $l) $consumed += count(preg_split('/\s+/', $l));
    if ($consumed < count($words) && $lines) {
        $last     = count($lines) - 1;
        $withDots = $lines[$last] . '…';
        $bbox     = imagettfbbox($size, 0, $font, $withDots);
        while ($bbox[2] - $bbox[0] > $maxWidth && preg_match('/^(.*\S)\s+\S+…$/u', $withDots, $m)) {
            $withDots = rtrim($m[1], ' ,;:.') . '…';
            $bbox     = imagettfbbox($size, 0, $font, $withDots);
        }
        $lines[$last] = ($bbox[2] - $bbox[0] <= $maxWidth) ? $withDots : ig_fit_text($withDots, $font, $size, $maxWidth);
    }

    return $lines;
}

// Same wrapping pass as ig_wrap_lines(), but returns null the moment a
// word would overflow $maxLines instead of dropping it — the caller uses
// that to test whether $size is small enough for the whole title to
// survive intact before ever accepting a truncated result.
function ig_wrap_lines_exact($text, $font, $size, $maxWidth, $maxLines) {
    $text = trim((string) $text);
    if ($text === '') return [];

    $words   = preg_split('/\s+/', $text);
    $lines   = [];
    $current = '';

    foreach ($words as $word) {
        $test = $current === '' ? $word : "$current $word";
        $bbox = imagettfbbox($size, 0, $font, $test);
        if ($current !== '' && $bbox[2] - $bbox[0] > $maxWidth) {
            $lines[] = $current;
            if (count($lines) >= $maxLines) return null;
            $current = $word;
        } else {
            $current = $test;
        }
    }
    if ($current !== '') $lines[] = $current;

    return $lines;
}

/**
 * The spotlight page's title used to wrap at a fixed size and lose
 * whatever didn't fit on the second line to an ellipsis — the same
 * problem the list rows had before shrinking replaced their own
 * ig_fit_text() truncation. This shrinks the size first so the full
 * title survives more often; ig_wrap_lines()'s truncation only kicks in
 * once even $minSize doesn't fit within $maxLines. $lineHeight is the
 * caller's leading at its default $size — scaled down with the font so a
 * shrunk two-line title doesn't sit with its original, now-oversized gap.
 */
function ig_fit_title_wrapped($text, $font, $size, $maxWidth, $maxLines, $lineHeight, $minSize = null) {
    $minSize = $minSize ?? max(30, (int) round($size * 0.65));
    for ($try = $size; $try >= $minSize; $try--) {
        $lines = ig_wrap_lines_exact($text, $font, $try, $maxWidth, $maxLines);
        if ($lines !== null) {
            return ['lines' => $lines, 'size' => $try, 'lineHeight' => (int) round($lineHeight * $try / $size)];
        }
    }
    return [
        'lines'      => ig_wrap_lines($text, $font, $minSize, $maxWidth, $maxLines),
        'size'       => $minSize,
        'lineHeight' => (int) round($lineHeight * $minSize / $size),
    ];
}

// The film's poster for Paper's spotlight, as [image, width, height], shown whole: sized to its
// own shape inside $maxW x $maxH rather than cropped to fill a banner. Anything close to a poster's
// 2:3 is trimmed the last sliver to exactly that. Null if there is no image to be had.
function ig_paper_poster_fit($url, $maxW, $maxH) {
    if (!$url) return null;
    $probe = ig_fetch_thumb($url, 4, 6);
    if (!$probe) return null;
    imagedestroy($probe);
    $size = @getimagesize(dirname(__DIR__) . '/list/poster_cache/' . md5($url) . '.jpg');
    $aspect = $size && $size[1] ? $size[0] / $size[1] : 2 / 3;
    if ($aspect > 0.62 && $aspect < 0.73) $aspect = 2 / 3;
    $w = min($maxW, (int) round($maxH * $aspect));
    $h = min($maxH, (int) round($w / $aspect));
    $img = ig_fetch_thumb($url, $w, $h, ig_poster_crop_bias($url));
    return $img ? [$img, $w, $h] : null;
}

// Whether a picture fills its rectangle. A venue's logo on a clear ground does not, and gets no
// shadow behind it.
function ig_paper_opaque($img) { return ((imagecolorat($img, 1, 1) >> 24) & 0x7F) < 64; }

// How wide a picture is for its height (see ig_paper_poster_fit()); 2:3 if unknown.
function ig_paper_poster_aspect($url) {
    if (!$url) return 2 / 3;
    $probe = ig_fetch_thumb($url, 4, 6);
    if (!$probe) return 2 / 3;
    imagedestroy($probe);
    $size = @getimagesize(dirname(__DIR__) . '/list/poster_cache/' . md5($url) . '.jpg');
    return $size && $size[1] ? $size[0] / $size[1] : 2 / 3;
}

// December's spotlight grackle on a wire that comes out from behind the poster at $x0 and runs off
// the right edge, through ($bx, $by). $pose picks what the bird is doing, so that the spotlights in
// one carousel are not all the same drawing. Draw it before the poster.
function ig_paper_perch($im, $x0, $bx, $by, $pose) {
    $y = fn($x) => $by + ($x <= $bx ? 14 * ($bx - $x) / max(1, $bx - $x0) * -0.35 : -30 * pow(($x - $bx) / max(1, 1090 - $bx), 1.3));
    $k = 3; $W = 1090 - $x0; $top = (int) $by - 60; $H = 90;
    $T = imagecreatetruecolor($W * $k, $H * $k); imagesavealpha($T, true); imagealphablending($T, false);
    imagefill($T, 0, 0, imagecolorallocatealpha($T, 0, 0, 0, 127));
    foreach ([[4, imagecolorallocatealpha($T, 0x4A, 0x36, 0x20, 104)], [0, ig_hex($T, '#3A302A')]] as [$off, $col]) {
        for ($x = $x0; $x < 1090; $x += 8) {
            $y1 = ($y($x) + $off - $top) * $k; $y2 = ($y($x + 8) + $off - $top) * $k; $xa = ($x - $x0) * $k; $xb = ($x + 8 - $x0) * $k;
            imagefilledpolygon($T, [$xa, (int) round($y1 - 4), $xb, (int) round($y2 - 4), $xb, (int) round($y2 + 4), $xa, (int) round($y1 + 4)], $col);
        }
    }
    imagealphablending($im, true);
    imagecopyresampled($im, $T, $x0, $top, 0, 0, $W, $H, $W * $k, $H * $k);
    imagedestroy($T);
    $poses = [
        ['bill' => 0.10, 'tail' => -0.05],
        ['bill' => 0.95, 'open' => 0.8, 'tilt' => 0.12, 'tail' => 0.24],   // calling
        ['bill' => 0.30, 'tail' => -0.48],                                  // a flick of the tail
    ];
    ig_paper_grackle($im, $bx, $by - 1, 1.08, -1, $poses[$pose % 3]);
}

/**
 * A single-film spotlight page, laid out like the Film Forecast's film cards: the title leading
 * the page, who made it under that, then the whole poster with the day's showtimes and where
 * beside it, and the synopsis in its own block at the foot. A wide picture (a still rather than a
 * poster) runs the width of the page instead, with the times under it.
 *
 * Used to fill remaining carousel slots after the list page(s), one film at
 * a time. A film missing overview/genres (a real TMDB miss) just omits that
 * line, the same graceful-degradation the list rows already use for a
 * missing poster.
 */
function ig_build_feature_page_paper(array $film, $date) {
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    // Same seasonal palette as the list page.
    $season = ig_halloween_season($date); $dec = ig_december($date);
    $paper       = ig_hex($im, $season ? '#F6EBD9' : ($dec ? '#F3ECDC' : '#F4F1EB'));
    $red         = ig_hex($im, $season ? '#B8531A' : '#922E32');
    $ink         = ig_hex($im, '#14120F');
    $muted       = ig_hex($im, $season ? '#76654F' : ($dec ? '#6E6252' : '#6B6659'));
    $divider     = ig_hex($im, $season ? '#E2D3B8' : ($dec ? '#DDCFB2' : '#DED7C7'));
    $placeholder = ig_hex($im, $season ? '#EBDCC3' : ($dec ? '#E6DAC0' : '#E4DECE'));

    imagefill($im, 0, 0, $paper);
    imagefilledrectangle($im, 0, 0, $w, 14, $red);

    $margin = 80;
    $maxW = $w - $margin * 2;
    $width = function ($text, $font, $size) { $b = imagettfbbox($size, 0, $font, $text); return $b[2] - $b[0]; };

    imagettftext($im, 26, 0, $margin, 84, $red, IG_FONT_BODY, 'TODAY IN AUSTIN');
    imagettftext($im, 22, 0, $margin, 122, $muted, IG_FONT_BODY, date('l, F j', $date));

    // the title, as large as will go on two lines
    $titleFit = ig_fit_title_wrapped(mb_strtoupper($film['title']), IG_FONT_HEADLINE, 66, $maxW - ig_print_tag_reserve($film, 66), 2, 92, 40);
    $y = 156 + (int) round($titleFit['size'] * 1.0);
    foreach ($titleFit['lines'] as $i => $line) {
        if ($i > 0) $y += $titleFit['lineHeight'];
        imagettftext($im, $titleFit['size'], 0, $margin, $y, $ink, IG_FONT_HEADLINE, $line);
        if ($i === count($titleFit['lines']) - 1) ig_format_tag_title($im, $film, $margin, $y, $titleFit['size'], $line, IG_FONT_HEADLINE, 'top');
    }

    // director, year, running time and genre: one line if it fits, else two
    $director = !empty($film['director']) ? 'Directed by ' . $film['director'] : '';
    $facts = [];
    if (!empty($film['year']))    $facts[] = $film['year'];
    if (!empty($film['runtime'])) $facts[] = round($film['runtime']) . ' min';
    if (!empty($film['genres']))  $facts[] = $film['genres'];
    $factLine = implode('   ·   ', $facts);
    $one = implode('   ·   ', array_filter([$director, $factLine]));
    $metaLines = [];
    if ($one !== '') {
        if ($width($one, IG_FONT_BODY, 24) <= $maxW) $metaLines = [$one];
        else $metaLines = array_values(array_filter([$director, $factLine]));
    }
    $y += 20;
    foreach ($metaLines as $line) {
        $y += 38;
        imagettftext($im, 24, 0, $margin, $y, $muted, IG_FONT_BODY, ig_fit_text($line, IG_FONT_BODY, 24, $maxW));
    }
    $y += 28;
    imagefilledrectangle($im, $margin, $y, $w - $margin, $y + 1, $divider);
    $top = $y + 36;

    // The synopsis is measured first, since it is set from the bottom up and the poster takes
    // whatever height is left.
    $synSize = 24; $synStep = 38; $synLast = 1196;
    $syn = !empty($film['overview']) ? ig_wrap_lines($film['overview'], IG_FONT_BODY, $synSize, $maxW, 5) : [];
    $synFirst = $syn ? $synLast - (count($syn) - 1) * $synStep : $synLast + 50;
    $synRule = $synFirst - 54;
    $room = $synRule - 32 - $top;

    $url    = ig_hero_url($film['poster'] ?? null);
    $wide   = ig_paper_poster_aspect($url) > 1.15;
    $times  = array_values(array_filter($film['timestamps'] ?? [$film['timestamp'] ?? null]));
    $label  = strtoupper(date('D · M j', $date));
    $venue  = (string) ($film['venue'] ?? '');
    $where  = (string) ($film['location'] ?? '');
    $billing = (string) ($film['billing'] ?? '');
    $shadow = imagecolorallocatealpha($im, 0x4A, 0x36, 0x20, 104);

    // Draws the day, the times and the place down a column at $x, $cw wide, from $cy. $dry measures
    // without drawing. Returns the y it finished at.
    $column = function ($x, $cw, $cy, $dry = false) use ($im, $times, $label, $venue, $where, $billing, $red, $ink, $muted) {
        $put = function ($size, $px, $py, $col, $font, $text) use ($im, $dry) { if (!$dry) imagettftext($im, $size, 0, $px, $py, $col, $font, $text); };
        $cy += 24;
        $put(21, $x, $cy, $red, IG_FONT_BODY, $label);
        $n = count($times);
        $two = $n > 5;                                  // a long run of showtimes goes two abreast
        $size = $two ? 28 : ($n > 3 ? 36 : 48);
        $step = (int) round($size * 1.5);
        $cy += 8;
        foreach ($times as $i => $ts) {
            if (!$two || $i % 2 === 0) $cy += $step;
            $put($size, $x + ($two && $i % 2 ? (int) ($cw / 2) : 0), $cy, $ink, IG_FONT_HEADLINE, date('g:i A', $ts));
        }
        $cy += 14;
        if ($venue !== '') foreach (ig_wrap_lines($venue, IG_FONT_BODY, 26, $cw, 3) as $ln) { $cy += 40; $put(26, $x, $cy, $red, IG_FONT_BODY, $ln); }
        if ($where !== '') foreach (ig_wrap_lines($where, IG_FONT_BODY, 21, $cw, 2) as $ln) { $cy += 34; $put(21, $x, $cy, $muted, IG_FONT_BODY, $ln); }
        if ($billing !== '') { $cy += 6; foreach (ig_wrap_lines($billing, IG_FONT_BODY, 20, $cw, 3) as $ln) { $cy += 32; $put(20, $x, $cy, $red, IG_FONT_BODY, $ln); } }
        return $cy;
    };

    $initial = function ($x, $y1, $pw, $ph) use ($im, $film, $placeholder, $muted, $width) {
        imagefilledrectangle($im, $x, $y1, $x + $pw, $y1 + $ph, $placeholder);
        $c = mb_strtoupper(mb_substr($film['title'], 0, 1));
        imagettftext($im, 110, 0, (int) ($x + ($pw - $width($c, IG_FONT_HEADLINE, 110)) / 2), (int) ($y1 + $ph / 2 + 40), $muted, IG_FONT_HEADLINE, $c);
    };

    $perched = false;
    $bottom = $top;
    if (!$wide) {
        // poster on the left, the column beside it
        $maxH = max(300, min(660, $room));
        $fit = ig_paper_poster_fit($url, 440, $maxH);
        [$pw, $ph] = $fit ? [$fit[1], $fit[2]] : [(int) round($maxH * 2 / 3), $maxH];
        $cx = $margin + $pw + 48;
        $cw = $w - $margin - $cx;
        $end = $column($cx, $cw, $top - 6, true);
        // December: the grackle, if the column leaves it somewhere to sit
        if ($dec) {
            $by = (int) max($end + 124, $top + $ph * 0.74);
            if ($by <= $top + $ph - 6) {
                ig_paper_perch($im, $margin + $pw - 30, $cx + (int) min(190, $cw * 0.42), $by, crc32((string) $film['title']) % 3);
                $perched = true;
            }
        }
        if (!$fit || ig_paper_opaque($fit[0])) imagefilledrectangle($im, $margin + 7, $top + 9, $margin + $pw + 7, $top + $ph + 9, $shadow);
        if ($fit) { imagecopy($im, $fit[0], $margin, $top, 0, 0, $pw, $ph); imagedestroy($fit[0]); }
        else $initial($margin, $top, $pw, $ph);
        $column($cx, $cw, $top - 6);
        $bottom = max($top + $ph, $end);
    } else {
        // a wide picture across the page, the column's contents under it in two halves
        $tall = $column(0, 400, 0, true);
        $fit = ig_paper_poster_fit($url, $maxW, max(240, min(520, $room - $tall - 20)));
        if ($fit) {
            [$img, $pw, $ph] = $fit;
            $px = $margin + (int) (($maxW - $pw) / 2);
            if (ig_paper_opaque($img)) imagefilledrectangle($im, $px + 7, $top + 9, $px + $pw + 7, $top + $ph + 9, $shadow);
            imagecopy($im, $img, $px, $top, 0, 0, $pw, $ph); imagedestroy($img);
        } else { $ph = 320; $initial($margin, $top, $maxW, $ph); }
        $bottom = $column($margin, 520, $top + $ph + 24);
    }

    if ($syn) {
        $rule = min($synRule, $bottom + 34);            // the synopsis follows on when there is room to spare
        imagefilledrectangle($im, $margin, $rule, $w - $margin, $rule + 1, $divider);
        $sy = $rule + 54;
        foreach ($syn as $line) {
            imagettftext($im, $synSize, 0, $margin, $sy, $ink, IG_FONT_BODY, $line);
            $sy += $synStep;
        }
    }

    // A spotlight page's Halloween piece — Paper's spider theme, scaled down:
    // a web in the bottom-right corner, clear of the footer line.
    if ($season) {
        ig_cobweb($im, $w - 46, $h - 46, 118, imagecolorallocatealpha($im, 0x4A, 0x3B, 0x2E, 78), -1, -1);
    }
    // December: the bluestem along the foot, a little lower than the list page's, with the grackle
    // standing in it on any page where it found no wire.
    if ($dec && ig_hanukkah_last_day($date)) {   // the same table as the list page's, caught mid-dance
        ig_paper_hanukkah_table($im, null, $divider);
    } elseif ($dec) {
        ig_paper_bluestem($im, null, 0.78);
        if (!$perched) ig_paper_grackle($im, 842, 1322, 1.05, -1, ['bill' => 0.12, 'tail' => -0.22]);
    }

    imagettftext($im, 22, 0, $margin, $h - 60, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');

    return $im;
}

// Marquee's spotlight page: same skeleton as the paper version — hero,
// showtime pills, kicker, title, deck, faded overview — but the hero fades
// to black instead of paper, and the whole card sits inside the same gold
// bulb frame the list page uses, so a single swiped-to page still reads as
// part of the same marquee carousel.
function ig_build_feature_page_marquee(array $film, $date) {
    if (ig_december($date)) return ig_build_feature_page_marquee_chill($film, $date);
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    $bg          = ig_hex($im, '#14120F');
    $ink         = ig_hex($im, '#F2EEE5');
    $muted       = ig_hex($im, '#B5AFA0');
    $divider     = ig_hex($im, '#3A362E');
    $placeholder = ig_hex($im, '#2A2620');
    // Same October swap as the list page (see ig_halloween_season()): the
    // gold accent turns pumpkin orange.
    $season      = ig_halloween_season($date);
    [$ar, $ag, $ab] = $season ? [0xF2, 0x8A, 0x2E] : [0xF2, 0xC1, 0x4E];
    $gold        = imagecolorallocate($im, $ar, $ag, $ab);
    $goldGlow    = imagecolorallocatealpha($im, $ar, $ag, $ab, 100);

    imagefill($im, 0, 0, $bg);

    $margin = 80;
    $heroH  = 700;

    $heroUrl = ig_hero_url($film['poster']);
    $hero = ig_fetch_thumb($heroUrl, $w, $heroH, ig_poster_crop_bias($heroUrl));
    if ($hero) {
        imagecopy($im, $hero, 0, 0, 0, 0, $w, $heroH);
        imagedestroy($hero);
    } else {
        imagefilledrectangle($im, 0, 0, $w, $heroH, $placeholder);
        $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
        $ibox = imagettfbbox(120, 0, IG_FONT_MARQUEE_TITLE, $initial);
        $iw = $ibox[2] - $ibox[0];
        imagettftext($im, 120, 0, (int) (($w - $iw) / 2), (int) ($heroH / 2) + 40, $gold, IG_FONT_MARQUEE_TITLE, $initial);
    }

    // Fades to black, matching this theme's background, instead of paper's
    // cream — same alpha-band technique, different destination color.
    $fadeH = 120;
    for ($i = 0; $i < $fadeH; $i++) {
        $alpha = (int) round(127 * (1 - $i / $fadeH));
        $band  = imagecolorallocatealpha($im, 0x14, 0x12, 0x0F, $alpha);
        imagefilledrectangle($im, 0, $heroH - $fadeH + $i, $w, $heroH - $fadeH + $i + 1, $band);
    }

    ig_marquee_bulbs($im, 28, 28, $w - 28, $h - 28, 40, $goldGlow, $gold);

    // A spotlight page's Halloween pieces: a cobweb in the bottom-right
    // corner with two pumpkins (a big one and a smaller one) sitting on the
    // same ground just left of it, all clear of the left-aligned footer and
    // director lines. The top corners belong to the hero image and its pills.
    if ($season) {
        ig_cobweb($im, $w - 46, $h - 46, 118, imagecolorallocatealpha($im, 0xB5, 0xAF, 0xA0, 78), -1, -1);
        ig_pumpkin($im, $w - 218, $h - 50, 44, true);
        ig_pumpkin($im, $w - 296, $h - 50, 28);
    }

    $pillFont = 30;
    $pillPadX = 30;
    $pillH    = 60;
    $py       = 70;

    foreach (($film['timestamps'] ?? [$film['timestamp'] ?? null]) as $ts) {
        if (!$ts) continue;
        $label = date('g:i A', $ts);
        $box   = imagettfbbox($pillFont, 0, IG_FONT_BODY, $label);
        $tw    = $box[2] - $box[0];
        ig_pill($im, $margin, $py, $margin + $tw + $pillPadX * 2, $py + $pillH, $gold);
        imagettftext($im, $pillFont, 0, $margin + $pillPadX, $py + $pillH - 18, $bg, IG_FONT_BODY, $label);
        $py += $pillH + 14;
    }

    $textMaxWidth = $w - $margin * 2;
    $y = $heroH + 50;

    // A spotlight page has the room the compact list rows don't — full venue
    // and location both, unlike ig_build_list_page()'s own Flick Clique
    // carve-out above, which drops the venue name for lack of space.
    $kicker = strtoupper($film['venue'] ?? '');
    if (!empty($film['location'])) $kicker .= ' - ' . strtoupper($film['location']);
    if ($kicker !== '') {
        imagettftext($im, 24, 0, $margin, $y, $gold, IG_FONT_BODY, $kicker);
        // Anton reaches noticeably higher above its own baseline than
        // Fraunces at the same size (69px of ascent at 56px vs Fraunces'
        // 52px, measured) — the paper theme's gap would drive the title's
        // top edge back into the kicker here.
        $y += 84;
    }

    $titleFit = ig_fit_title_wrapped(mb_strtoupper($film['title']), IG_FONT_MARQUEE_TITLE, 56, $textMaxWidth - ig_print_tag_reserve($film, 56), 2, 86);
    foreach ($titleFit['lines'] as $i => $line) {
        imagettftext($im, $titleFit['size'], 0, $margin, $y, $ink, IG_FONT_MARQUEE_TITLE, $line);
        if ($i === count($titleFit['lines']) - 1) ig_format_tag_title($im, $film, $margin, $y, $titleFit['size'], $line, IG_FONT_MARQUEE_TITLE, 'top');
        $y += $titleFit['lineHeight'];
    }

    $deckParts = [];
    if (!empty($film['year']))    $deckParts[] = $film['year'];
    if (!empty($film['genres']))  $deckParts[] = $film['genres'];
    if (!empty($film['runtime'])) $deckParts[] = round($film['runtime']) . ' min';
    if ($deckParts) {
        imagettftext($im, 24, 0, $margin, $y, $muted, IG_FONT_BODY, implode('  ·  ', $deckParts));
        $y += 44;
    }

    $y += 20;
    imagefilledrectangle($im, $margin, $y, $w - $margin, $y + 1, $divider);
    $y += 36;

    if (!empty($film['overview'])) {
        foreach (ig_wrap_lines($film['overview'], IG_FONT_BODY, 26, $textMaxWidth, 4) as $line) {
            imagettftext($im, 26, 0, $margin, $y, $ink, IG_FONT_BODY, $line);
            $y += 38;
        }
    }

    $footerY = $h - 60;
    if (!empty($film['director'])) {
        imagettftext($im, 22, 0, $margin, $footerY - 34, $muted, IG_FONT_BODY, 'dir. ' . $film['director']);
    }
    imagettftext($im, 22, 0, $margin, $footerY, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');

    return $im;
}

// Zine's spotlight page: the poster runs duotoned instead of full color —
// the single biggest cue that this is a Riso print, not a photograph — with
// the same skeleton (hero, showtime pills, kicker, title, deck, overview)
// paper/marquee use. Special Elite's ascent/descent at these sizes measure
// close enough to Fraunces' that this reuses paper's exact gap constants.
function ig_build_feature_page_zine(array $film, $date) {
    if (ig_december($date)) return ig_build_feature_page_zine_drizzle($film, $date);
    $oct = ig_halloween_season($date); $nov = ig_november($date); $season = $oct || $nov;
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    $paper       = ig_hex($im, $nov ? '#F3E9D6' : '#F0EEE4');
    $pink        = ig_hex($im, $nov ? '#E5591B' : '#FF3D8A');
    $ink         = ig_hex($im, '#161513');
    $muted       = ig_hex($im, $nov ? '#8A7F68' : '#8A8578');
    $divider     = ig_hex($im, $nov ? '#CDBF9F' : '#C9C2AF');
    $placeholder = ig_hex($im, $nov ? '#E8DCC4' : '#E3DDD0');

    imagefill($im, 0, 0, $paper);

    $margin = 80;
    $heroH  = 700;

    $heroUrl = ig_hero_url($film['poster']);
    $hero = ig_fetch_thumb($heroUrl, $w, $heroH, ig_poster_crop_bias($heroUrl));
    if ($hero) {
        imagecopy($im, $hero, 0, 0, 0, 0, $w, $heroH);
        imagedestroy($hero);
    } else {
        imagefilledrectangle($im, 0, 0, $w, $heroH, $placeholder);
        $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
        $ibox = imagettfbbox(120, 0, IG_FONT_ZINE_TITLE, $initial);
        $iw = $ibox[2] - $ibox[0];
        imagettftext($im, 120, 0, (int) (($w - $iw) / 2), (int) ($heroH / 2) + 40, $muted, IG_FONT_ZINE_TITLE, $initial);
    }

    $fadeH = 120;
    for ($i = 0; $i < $fadeH; $i++) {
        $alpha = (int) round(127 * (1 - $i / $fadeH));
        $band  = imagecolorallocatealpha($im, 0xF0, 0xEE, 0xE4, $alpha);
        imagefilledrectangle($im, 0, $heroH - $fadeH + $i, $w, $heroH - $fadeH + $i + 1, $band);
    }

    imagefilledrectangle($im, 0, 0, $w, 20, $ink);
    // October: blood running down from the bar over the poster image (short
    // where the showtime pills are, a different pattern for each film).
    if ($oct) ig_zine_blood($im, 0, $w, 20, crc32((string) ($film['title'] ?? '')) % 1000, 330, 38, 0);
    elseif ($nov) ig_zine_garland($im, null, 3 * IG_ANIM_FRAMES, 0.0);

    $pillFont = 30;
    $pillPadX = 30;
    $pillH    = 60;
    $py       = 70;

    foreach (($film['timestamps'] ?? [$film['timestamp'] ?? null]) as $ts) {
        if (!$ts) continue;
        $label = date('g:i A', $ts);
        $box   = imagettfbbox($pillFont, 0, IG_FONT_BODY, $label);
        $tw    = $box[2] - $box[0];
        ig_pill($im, $margin, $py, $margin + $tw + $pillPadX * 2, $py + $pillH, $pink);
        imagettftext($im, $pillFont, 0, $margin + $pillPadX, $py + $pillH - 18, $ink, IG_FONT_BODY, $label);
        $py += $pillH + 14;
    }

    $textMaxWidth = $w - $margin * 2;
    $y = $heroH + 50;

    // A spotlight page has the room the compact list rows don't — full venue
    // and location both, unlike ig_build_list_page()'s own Flick Clique
    // carve-out above, which drops the venue name for lack of space.
    $kicker = strtoupper($film['venue'] ?? '');
    if (!empty($film['location'])) $kicker .= ' - ' . strtoupper($film['location']);
    if ($kicker !== '') {
        if ($season) {
            // October: the venue as a ransom note, sized down to fit a long one
            $ksz = (int) max(16, min(26, floor(880 / (mb_strlen($kicker) * 1.15))));
            ig_zine_ransom($im, $margin, $y - 4, $kicker, $ksz, 21, null, 1.0, $nov ? 'E5591B' : 'FF3D8A');
        } else {
            imagettftext($im, 24, 0, $margin, $y, $pink, IG_FONT_BODY, $kicker);
        }
        $y += 68;
    }

    $titleFit = ig_fit_title_wrapped(mb_strtoupper($film['title']), IG_FONT_ZINE_TITLE, 56, $textMaxWidth - ig_print_tag_reserve($film, 56), 2, 72);
    foreach ($titleFit['lines'] as $i => $line) {
        imagettftext($im, $titleFit['size'], 0, $margin, $y, $ink, IG_FONT_ZINE_TITLE, $line);
        if ($i === count($titleFit['lines']) - 1) ig_format_tag_title($im, $film, $margin, $y, $titleFit['size'], $line, IG_FONT_ZINE_TITLE, 'top');
        $y += $titleFit['lineHeight'];
    }

    $deckParts = [];
    if (!empty($film['year']))    $deckParts[] = $film['year'];
    if (!empty($film['genres']))  $deckParts[] = $film['genres'];
    if (!empty($film['runtime'])) $deckParts[] = round($film['runtime']) . ' min';
    if ($deckParts) {
        imagettftext($im, 24, 0, $margin, $y, $muted, IG_FONT_BODY, implode('  ·  ', $deckParts));
        $y += 44;
    }

    $y += 20;
    ig_torn_line($im, $margin, $w - $margin, $y, $divider);
    $y += 36;

    if (!empty($film['overview'])) {
        foreach (ig_wrap_lines($film['overview'], IG_FONT_BODY, 26, $textMaxWidth, 4) as $line) {
            imagettftext($im, 26, 0, $margin, $y, $ink, IG_FONT_BODY, $line);
            $y += 38;
        }
    }

    $footerY = $h - 60;
    if (!empty($film['director'])) {
        imagettftext($im, 22, 0, $margin, $footerY - 34, $muted, IG_FONT_BODY, 'dir. ' . $film['director']);
    }
    imagettftext($im, 22, 0, $margin, $footerY, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');

    // October: one of the three posters, taped down in the bottom-right corner,
    // a different one for each film (smaller than on the list page, and tucked
    // low, to clear the overview's last line when the title takes two lines).
    if ($oct) {
        $pi = crc32((string) ($film['title'] ?? '')) % 3;
        ig_zine_poster_card($im, 915, 1264, 0.58, [5.0, 3.5, 6.5][$pi], $pi);
    }

    return $im;
}

// December's newsprint spotlight, laid out like Paper's: the masthead and the day, the title, who
// made it, the whole poster with the times and place beside it, the synopsis at the foot. The sun
// is in the corner, a short reach of the bats' vein goes by it, and fallen leaves lie at the foot.
function ig_build_feature_page_newsprint_cold(array $film, $date) {
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    $paper       = ig_hex($im, '#E8E4D5');
    $red         = ig_hex($im, '#922E32');
    $ink         = ig_hex($im, '#1C1B19');
    $muted       = ig_hex($im, '#6B675C');
    $rule        = ig_hex($im, '#B8B2A0');
    $placeholder = ig_hex($im, '#D9D4C3');

    imagefill($im, 0, 0, $paper);

    $margin = 80;
    $maxW = $w - $margin * 2;
    $seed = crc32((string) $film['title']);
    $width = function ($text, $font, $size) { $b = imagettfbbox($size, 0, $font, $text); return $b[2] - $b[0]; };

    imagettftext($im, 24, 0, $margin, 84, $ink, IG_FONT_NEWSPRINT_TITLE, 'CINEMA TEXAS');
    imagefilledrectangle($im, $margin, 98, $w - $margin, 102, $ink);
    imagefilledrectangle($im, $margin, 108, $w - $margin, 109, $ink);
    imagettftext($im, 26, 0, $margin, 158, $red, IG_FONT_BODY, 'TODAY IN AUSTIN');
    imagettftext($im, 22, 0, $margin, 194, $ink, IG_FONT_BODY, date('l, F j', $date));

    // the vein, thinning out of nowhere beside the date and leaving by the right edge, each page
    // catching it at a different moment
    ig_cold_bats($im, ($seed % 288) / 288, ['x0' => 452, 'x1' => 1130, 'y0' => 196, 'y1' => 142, 'wind' => 0.19, 'girth' => 0.45, 'size' => 0.95, 'count' => 0.30, 'thin' => 0.42,
        'near' => [[0.20, -22, 9.0, 0.8], [0.53, 22, 8.0, 3.1], [0.86, -20, 9.5, 5.0]]]);
    ig_cold_sun($im, 950, 176, 29, ($seed % 83) / 83);

    $titleFit = ig_fit_title_wrapped(mb_strtoupper($film['title']), IG_FONT_NEWSPRINT_TITLE, 54, $maxW - ig_print_tag_reserve($film, 54), 2, 76, 36);
    $y = 232 + (int) round($titleFit['size'] * 1.05);
    foreach ($titleFit['lines'] as $i => $line) {
        if ($i > 0) $y += $titleFit['lineHeight'];
        imagettftext($im, $titleFit['size'], 0, $margin, $y, $ink, IG_FONT_NEWSPRINT_TITLE, $line);
        if ($i === count($titleFit['lines']) - 1) ig_format_tag_title($im, $film, $margin, $y, $titleFit['size'], $line, IG_FONT_NEWSPRINT_TITLE, 'top');
    }

    $director = !empty($film['director']) ? 'Directed by ' . $film['director'] : '';
    $facts = [];
    if (!empty($film['year']))    $facts[] = $film['year'];
    if (!empty($film['runtime'])) $facts[] = round($film['runtime']) . ' min';
    if (!empty($film['genres']))  $facts[] = $film['genres'];
    $factLine = implode('   ·   ', $facts);
    $one = implode('   ·   ', array_filter([$director, $factLine]));
    $metaLines = [];
    if ($one !== '') $metaLines = $width($one, IG_FONT_BODY, 24) <= $maxW ? [$one] : array_values(array_filter([$director, $factLine]));
    $y += 18;
    foreach ($metaLines as $line) {
        $y += 38;
        imagettftext($im, 24, 0, $margin, $y, $muted, IG_FONT_BODY, ig_fit_text($line, IG_FONT_BODY, 24, $maxW));
    }
    $y += 26;
    imagefilledrectangle($im, $margin, $y, $w - $margin, $y + 2, $ink);
    $top = $y + 34;

    $synSize = 24; $synStep = 38; $synLast = 1184;
    $syn = !empty($film['overview']) ? ig_wrap_lines($film['overview'], IG_FONT_BODY, $synSize, $maxW, 5) : [];
    $synFirst = $syn ? $synLast - (count($syn) - 1) * $synStep : $synLast + 50;
    $synRule = $synFirst - 54;
    $room = $synRule - 32 - $top;

    $url     = ig_hero_url($film['poster'] ?? null);
    $wide    = ig_paper_poster_aspect($url) > 1.15;
    $times   = array_values(array_filter($film['timestamps'] ?? [$film['timestamp'] ?? null]));
    $label   = strtoupper(date('D · M j', $date));
    $venue   = (string) ($film['venue'] ?? '');
    $where   = (string) ($film['location'] ?? '');
    $billing = (string) ($film['billing'] ?? '');

    $column = function ($x, $cw, $cy, $dry = false) use ($im, $times, $label, $venue, $where, $billing, $red, $ink, $muted) {
        $put = function ($size, $px, $py, $col, $font, $text) use ($im, $dry) { if (!$dry) imagettftext($im, $size, 0, $px, $py, $col, $font, $text); };
        $cy += 24;
        $put(21, $x, $cy, $muted, IG_FONT_BODY, $label);
        $n = count($times);
        $two = $n > 5;
        $size = $two ? 26 : ($n > 3 ? 34 : 44);
        $step = (int) round($size * 1.5);
        $cy += 8;
        foreach ($times as $i => $ts) {
            if (!$two || $i % 2 === 0) $cy += $step;
            $put($size, $x + ($two && $i % 2 ? (int) ($cw / 2) : 0), $cy, $red, IG_FONT_NEWSPRINT_TITLE, date('g:i A', $ts));
        }
        $cy += 14;
        if ($venue !== '') foreach (ig_wrap_lines($venue, IG_FONT_BODY, 26, $cw, 3) as $ln) { $cy += 40; $put(26, $x, $cy, $red, IG_FONT_BODY, $ln); }
        if ($where !== '') foreach (ig_wrap_lines($where, IG_FONT_BODY, 21, $cw, 2) as $ln) { $cy += 34; $put(21, $x, $cy, $muted, IG_FONT_BODY, $ln); }
        if ($billing !== '') { $cy += 6; foreach (ig_wrap_lines($billing, IG_FONT_BODY, 20, $cw, 3) as $ln) { $cy += 32; $put(20, $x, $cy, $red, IG_FONT_BODY, $ln); } }
        return $cy;
    };

    // The picture, printed with an ink keyline.
    $picture = function ($px, $py, $pw, $ph, $fit) use ($im, $film, $placeholder, $muted, $ink, $rule, $width) {
        $solid = !$fit || ig_paper_opaque($fit[0]);
        if ($solid) imagefilledrectangle($im, $px + 7, $py + 9, $px + $pw + 8, $py + $ph + 10, $rule);
        if ($fit) { imagecopy($im, $fit[0], $px, $py, 0, 0, $pw, $ph); imagedestroy($fit[0]); }
        else {
            imagefilledrectangle($im, $px, $py, $px + $pw, $py + $ph, $placeholder);
            $c = mb_strtoupper(mb_substr($film['title'], 0, 1));
            imagettftext($im, 110, 0, (int) ($px + ($pw - $width($c, IG_FONT_NEWSPRINT_TITLE, 110)) / 2), (int) ($py + $ph / 2 + 40), $muted, IG_FONT_NEWSPRINT_TITLE, $c);
        }
        if ($solid) { imagesetthickness($im, 2); imagerectangle($im, $px - 1, $py - 1, $px + $pw, $py + $ph, $ink); imagesetthickness($im, 1); }
    };

    $bottom = $top;
    if (!$wide) {
        $maxH = max(300, min(660, $room));
        $fit = ig_paper_poster_fit($url, 440, $maxH);
        [$pw, $ph] = $fit ? [$fit[1], $fit[2]] : [(int) round($maxH * 2 / 3), $maxH];
        $picture($margin, $top, $pw, $ph, $fit);
        $cx = $margin + $pw + 48;
        $cw = $w - $margin - $cx;
        $end = $column($cx, $cw, $top - 6);
        $bottom = max($top + $ph, $end);
    } else {
        $tall = $column(0, 400, 0, true);
        $fit = ig_paper_poster_fit($url, $maxW, max(240, min(520, $room - $tall - 20)));
        [$pw, $ph] = $fit ? [$fit[1], $fit[2]] : [$maxW, 320];
        $picture($margin + (int) (($maxW - $pw) / 2), $top, $pw, $ph, $fit);
        $bottom = $column($margin, 520, $top + $ph + 24);
    }

    if ($syn) {
        $r = min($synRule, $bottom + 34);
        imagefilledrectangle($im, $margin, $r, $w - $margin, $r + 1, $rule);
        $sy = $r + 54;
        foreach ($syn as $line) {
            imagettftext($im, $synSize, 0, $margin, $sy, $ink, IG_FONT_BODY, $line);
            $sy += $synStep;
        }
    }

    imagettftext($im, 22, 0, $margin, $h - 60, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');

    // a few leaves come to rest along the foot, in the corner
    foreach ([[826, 1301, 34, 0.18, 0.8, 1], [871, 1314, 30, -2.9, 0.55, 4], [914, 1296, 42, -0.32, 0.85, 0], [958, 1312, 32, 2.8, 0.6, 3], [996, 1298, 38, 0.42, 0.8, 2]] as [$lx, $ly, $ll, $lr, $lf, $lc]) {
        ig_cold_leaf($im, $lx + $seed % 17 - 8, $ly, $ll, $lr, $lf, $lc);
    }

    return $im;
}

// Newsprint's spotlight page: showtimes draw as flat rectangles instead of
// ig_pill()'s rounded, shadowed shape — a newspaper doesn't have soft UI
// chrome. Title-line gap is a touch wider than paper/zine use (measured:
// Roboto Slab's ascent at 56px runs to the same 56px, versus Fraunces' 52px).
function ig_build_feature_page_newsprint(array $film, $date) {
    if (ig_december($date)) return ig_build_feature_page_newsprint_cold($film, $date);
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    $paper       = ig_hex($im, '#E8E4D5');
    $red         = ig_hex($im, '#922E32');
    $ink         = ig_hex($im, '#1C1B19');
    $muted       = ig_hex($im, '#6B675C');
    $rule        = ig_hex($im, '#B8B2A0');
    $placeholder = ig_hex($im, '#D9D4C3');

    imagefill($im, 0, 0, $paper);

    $margin = 80;
    $heroH  = 700;

    $heroUrl = ig_hero_url($film['poster']);
    $hero = ig_fetch_thumb($heroUrl, $w, $heroH, ig_poster_crop_bias($heroUrl));
    if ($hero) {
        imagecopy($im, $hero, 0, 0, 0, 0, $w, $heroH);
        imagedestroy($hero);
    } else {
        imagefilledrectangle($im, 0, 0, $w, $heroH, $placeholder);
        $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
        $ibox = imagettfbbox(120, 0, IG_FONT_NEWSPRINT_TITLE, $initial);
        $iw = $ibox[2] - $ibox[0];
        imagettftext($im, 120, 0, (int) (($w - $iw) / 2), (int) ($heroH / 2) + 40, $muted, IG_FONT_NEWSPRINT_TITLE, $initial);
    }

    $fadeH = 120;
    for ($i = 0; $i < $fadeH; $i++) {
        $alpha = (int) round(127 * (1 - $i / $fadeH));
        $band  = imagecolorallocatealpha($im, 0xE8, 0xE4, 0xD5, $alpha);
        imagefilledrectangle($im, 0, $heroH - $fadeH + $i, $w, $heroH - $fadeH + $i + 1, $band);
    }

    imagefilledrectangle($im, 0, 0, $w, 8, $ink);

    $labelFont = 30;
    $labelPadX = 26;
    $labelH    = 56;
    $py        = 70;

    foreach (($film['timestamps'] ?? [$film['timestamp'] ?? null]) as $ts) {
        if (!$ts) continue;
        $label = date('g:i A', $ts);
        $box   = imagettfbbox($labelFont, 0, IG_FONT_BODY, $label);
        $tw    = $box[2] - $box[0];
        imagefilledrectangle($im, $margin, $py, $margin + $tw + $labelPadX * 2, $py + $labelH, $red);
        imagettftext($im, $labelFont, 0, $margin + $labelPadX, $py + $labelH - 16, $paper, IG_FONT_BODY, $label);
        $py += $labelH + 12;
    }

    $textMaxWidth = $w - $margin * 2;
    $y = $heroH + 50;

    // A spotlight page has the room the compact list rows don't — full venue
    // and location both, unlike ig_build_list_page()'s own Flick Clique
    // carve-out above, which drops the venue name for lack of space.
    $kicker = strtoupper($film['venue'] ?? '');
    if (!empty($film['location'])) $kicker .= ' - ' . strtoupper($film['location']);
    if ($kicker !== '') {
        imagettftext($im, 24, 0, $margin, $y, $red, IG_FONT_BODY, $kicker);
        $y += 68;
    }

    $titleFit = ig_fit_title_wrapped(mb_strtoupper($film['title']), IG_FONT_NEWSPRINT_TITLE, 56, $textMaxWidth - ig_print_tag_reserve($film, 56), 2, 76);
    foreach ($titleFit['lines'] as $i => $line) {
        imagettftext($im, $titleFit['size'], 0, $margin, $y, $ink, IG_FONT_NEWSPRINT_TITLE, $line);
        if ($i === count($titleFit['lines']) - 1) ig_format_tag_title($im, $film, $margin, $y, $titleFit['size'], $line, IG_FONT_NEWSPRINT_TITLE, 'top');
        $y += $titleFit['lineHeight'];
    }

    $deckParts = [];
    if (!empty($film['year']))    $deckParts[] = $film['year'];
    if (!empty($film['genres']))  $deckParts[] = $film['genres'];
    if (!empty($film['runtime'])) $deckParts[] = round($film['runtime']) . ' min';
    if ($deckParts) {
        imagettftext($im, 24, 0, $margin, $y, $muted, IG_FONT_BODY, implode('  ·  ', $deckParts));
        $y += 44;
    }

    $y += 20;
    imagefilledrectangle($im, $margin, $y, $w - $margin, $y + 2, $ink);
    $y += 36;

    if (!empty($film['overview'])) {
        foreach (ig_wrap_lines($film['overview'], IG_FONT_BODY, 26, $textMaxWidth, 4) as $line) {
            imagettftext($im, 26, 0, $margin, $y, $ink, IG_FONT_BODY, $line);
            $y += 38;
        }
    }

    $footerY = $h - 60;
    if (!empty($film['director'])) {
        imagettftext($im, 22, 0, $margin, $footerY - 34, $muted, IG_FONT_BODY, 'dir. ' . $film['director']);
    }
    imagettftext($im, 22, 0, $margin, $footerY, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');

    // October: the list page's moon and clouds, smaller, in the footer's empty
    // right side. (Small enough to clear the overview's last line, which can
    // run down to about y 1190 when the title takes two lines.)
    if (ig_halloween_season($date)) {
        ig_halftone_moon($im, 900, 1252, 44, $ink);
        ig_news_cloud($im, 940, 1272, 0.8, $ink, $paper);
        ig_news_cloud($im, 846, 1226, 0.5, $ink, $paper);
    }

    return $im;
}

// December's neon spotlight, laid out like Paper's: the title leading the page, who made it, the
// whole poster with the day's times and place beside it, the synopsis at the foot; behind it all
// the same rainy night as the list page, caught at a different moment for each film.
//
// Where the umbrella stands depends on how far down the page the column beside the poster comes,
// which is only known once it has been set: the page is laid out once to find out ($umb null),
// then drawn again with the night painted in to suit.
function ig_build_feature_page_neon_rain(array $film, $date, $umb = null) {
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    $bg          = ig_rain_sky($im);
    $cyan        = ig_hex($im, '#2DE2E6');
    $pink        = ig_hex($im, '#FF2E9A');
    $ink         = ig_hex($im, '#F5F0FF');
    $muted       = ig_hex($im, '#9097BC');
    $divider     = ig_hex($im, '#33407A');
    $placeholder = ig_hex($im, '#1C2350');
    $cyanGlow    = imagecolorallocatealpha($im, 0x2D, 0xE2, 0xE6, 105);
    $pinkGlow    = imagecolorallocatealpha($im, 0xFF, 0x2E, 0x9A, 100);

    imagefill($im, 0, 0, $bg);
    $u = (crc32((string) $film['title']) % 90) / 288;     // somewhere in the steady rain before the front
    ig_rain_scene($im, $u, $umb ?? [940, 112, 60], false);
    ig_neon_border($im, 24, 24, $w - 24, $h - 24, $cyanGlow, $cyan);
    $spot = [940, 112, 60];                               // top right, unless the column leaves room

    $margin = 80;
    $maxW = $w - $margin * 2;
    $width = function ($text, $font, $size) { $b = imagettfbbox($size, 0, $font, $text); return $b[2] - $b[0]; };

    imagettftext($im, 26, 0, $margin, 84, $cyan, IG_FONT_BODY, 'TODAY IN AUSTIN');
    imagettftext($im, 22, 0, $margin, 122, $muted, IG_FONT_BODY, date('l, F j', $date));

    $titleFit = ig_fit_title_wrapped(mb_strtoupper($film['title']), IG_FONT_NEON_TITLE, 56, $maxW - ig_print_tag_reserve($film, 56), 2, 84, 36);
    $y = 164 + (int) round($titleFit['size'] * 1.05);
    foreach ($titleFit['lines'] as $i => $line) {
        if ($i > 0) $y += $titleFit['lineHeight'];
        ig_neon_text($im, $titleFit['size'], $margin, $y, IG_FONT_NEON_TITLE, $line, $cyan, $cyanGlow);
        if ($i === count($titleFit['lines']) - 1) ig_format_tag_title($im, $film, $margin, $y, $titleFit['size'], $line, IG_FONT_NEON_TITLE, 'top');
    }

    $director = !empty($film['director']) ? 'Directed by ' . $film['director'] : '';
    $facts = [];
    if (!empty($film['year']))    $facts[] = $film['year'];
    if (!empty($film['runtime'])) $facts[] = round($film['runtime']) . ' min';
    if (!empty($film['genres']))  $facts[] = $film['genres'];
    $factLine = implode('   ·   ', $facts);
    $one = implode('   ·   ', array_filter([$director, $factLine]));
    $metaLines = [];
    if ($one !== '') $metaLines = $width($one, IG_FONT_BODY, 24) <= $maxW ? [$one] : array_values(array_filter([$director, $factLine]));
    $y += 22;
    foreach ($metaLines as $line) {
        $y += 38;
        imagettftext($im, 24, 0, $margin, $y, $muted, IG_FONT_BODY, ig_fit_text($line, IG_FONT_BODY, 24, $maxW));
    }
    $y += 28;
    imagefilledrectangle($im, $margin, $y, $w - $margin, $y + 1, $divider);
    $top = $y + 36;

    $synSize = 24; $synStep = 38; $synLast = 1184;
    $syn = !empty($film['overview']) ? ig_wrap_lines($film['overview'], IG_FONT_BODY, $synSize, $maxW, 5) : [];
    $synFirst = $syn ? $synLast - (count($syn) - 1) * $synStep : $synLast + 50;
    $synRule = $synFirst - 54;
    $room = $synRule - 32 - $top;

    $url     = ig_hero_url($film['poster'] ?? null);
    $wide    = ig_paper_poster_aspect($url) > 1.15;
    $times   = array_values(array_filter($film['timestamps'] ?? [$film['timestamp'] ?? null]));
    $label   = strtoupper(date('D · M j', $date));
    $venue   = (string) ($film['venue'] ?? '');
    $where   = (string) ($film['location'] ?? '');
    $billing = (string) ($film['billing'] ?? '');

    $column = function ($x, $cw, $cy, $dry = false) use ($im, $times, $label, $venue, $where, $billing, $cyan, $pink, $pinkGlow, $ink, $muted) {
        $put = function ($size, $px, $py, $col, $font, $text) use ($im, $dry) { if (!$dry) imagettftext($im, $size, 0, $px, $py, $col, $font, $text); };
        $cy += 24;
        $put(21, $x, $cy, $cyan, IG_FONT_BODY, $label);
        $n = count($times);
        $two = $n > 5;
        $size = $two ? 28 : ($n > 3 ? 36 : 48);
        $step = (int) round($size * 1.5);
        $cy += 8;
        foreach ($times as $i => $ts) {
            if (!$two || $i % 2 === 0) $cy += $step;
            $put($size, $x + ($two && $i % 2 ? (int) ($cw / 2) : 0), $cy, $ink, IG_FONT_NEON_TITLE, date('g:i A', $ts));
        }
        $cy += 14;
        if ($venue !== '') foreach (ig_wrap_lines($venue, IG_FONT_BODY, 26, $cw, 3) as $ln) { $cy += 40; if (!$dry) ig_neon_text($im, 26, $x, $cy, IG_FONT_BODY, $ln, $pink, imagecolorallocatealpha($im, 0xFF, 0x2E, 0x9A, 114)); }
        if ($where !== '') foreach (ig_wrap_lines($where, IG_FONT_BODY, 21, $cw, 2) as $ln) { $cy += 34; $put(21, $x, $cy, $muted, IG_FONT_BODY, $ln); }
        if ($billing !== '') { $cy += 6; foreach (ig_wrap_lines($billing, IG_FONT_BODY, 20, $cw, 3) as $ln) { $cy += 32; $put(20, $x, $cy, $pink, IG_FONT_BODY, $ln); } }
        return $cy;
    };

    // The picture, in a tube of its own.
    $picture = function ($px, $py, $pw, $ph, $fit) use ($im, $film, $placeholder, $muted, $cyan, $cyanGlow, $width) {
        $solid = !$fit || ig_paper_opaque($fit[0]);
        if ($fit) { imagecopy($im, $fit[0], $px, $py, 0, 0, $pw, $ph); imagedestroy($fit[0]); }
        else {
            imagefilledrectangle($im, $px, $py, $px + $pw, $py + $ph, $placeholder);
            $c = mb_strtoupper(mb_substr($film['title'], 0, 1));
            ig_neon_text($im, 110, (int) ($px + ($pw - $width($c, IG_FONT_NEON_TITLE, 110)) / 2), (int) ($py + $ph / 2 + 40), IG_FONT_NEON_TITLE, $c, $muted, $cyanGlow);
        }
        if ($solid) ig_neon_border($im, $px - 3, $py - 3, $px + $pw + 2, $py + $ph + 2, $cyanGlow, $cyan);
    };

    $bottom = $top;
    if (!$wide) {
        $maxH = max(300, min(660, $room));
        $fit = ig_paper_poster_fit($url, 440, $maxH);
        [$pw, $ph] = $fit ? [$fit[1], $fit[2]] : [(int) round($maxH * 2 / 3), $maxH];
        $picture($margin, $top, $pw, $ph, $fit);
        $cx = $margin + $pw + 48;
        $end = $column($cx, $w - $margin - $cx, $top - 6);
        $bottom = max($top + $ph, $end);
        // from the canopy's tip to the crook of the handle is about 1.6 times its half-width
        $free = $top + $ph - $end - 50;
        $R = (int) min(112, $free / 1.62, ($w - $margin - $cx) / 2.4);
        if ($R >= 58) $spot = [$cx + (int) (($w - $margin - $cx) * 0.55), $top + $ph - (int) (0.86 * $R) - 6, $R];
    } else {
        $tall = $column(0, 400, 0, true);
        $fit = ig_paper_poster_fit($url, $maxW, max(240, min(520, $room - $tall - 20)));
        [$pw, $ph] = $fit ? [$fit[1], $fit[2]] : [$maxW, 320];
        $picture($margin + (int) (($maxW - $pw) / 2), $top, $pw, $ph, $fit);
        $bottom = $column($margin, 520, $top + $ph + 24);
    }

    if ($syn) {
        $rule = min($synRule, $bottom + 34);
        imagefilledrectangle($im, $margin, $rule, $w - $margin, $rule + 1, $divider);
        $sy = $rule + 54;
        foreach ($syn as $line) {
            imagettftext($im, $synSize, 0, $margin, $sy, $ink, IG_FONT_BODY, $line);
            $sy += $synStep;
        }
    }

    imagettftext($im, 22, 0, $margin, $h - 60, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');
    ig_scanlines($im, $w, $h, imagecolorallocatealpha($im, 0, 0, 0, 116));

    if ($umb === null && $spot !== [940, 112, 60]) {
        imagedestroy($im);
        return ig_build_feature_page_neon_rain($film, $date, $spot);
    }
    return $im;
}

// Neon's spotlight page: hero stays full color (this theme is about
// watching it on a CRT, not a print-reproduction tint); showtimes use
// ig_pill()'s usual rounded, shadowed shape — a lit rounded-corner sign
// is exactly what a neon pill already looks like.
function ig_build_feature_page_neon(array $film, $date) {
    if (ig_december($date)) return ig_build_feature_page_neon_rain($film, $date);
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    $bg          = ig_hex($im, '#150829');
    $cyan        = ig_hex($im, '#2DE2E6');
    $pink        = ig_hex($im, '#FF2E9A');
    $ink         = ig_hex($im, '#F5F0FF');
    $muted       = ig_hex($im, '#8B7FA8');
    $divider     = ig_hex($im, '#3A2B5C');
    $placeholder = ig_hex($im, '#241243');
    $dark        = $bg;
    $cyanGlow    = imagecolorallocatealpha($im, 0x2D, 0xE2, 0xE6, 105);

    imagefill($im, 0, 0, $bg);

    $margin = 80;
    $heroH  = 700;

    $heroUrl = ig_hero_url($film['poster']);
    $hero = ig_fetch_thumb($heroUrl, $w, $heroH, ig_poster_crop_bias($heroUrl));
    if ($hero) {
        imagecopy($im, $hero, 0, 0, 0, 0, $w, $heroH);
        imagedestroy($hero);
    } else {
        imagefilledrectangle($im, 0, 0, $w, $heroH, $placeholder);
        $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
        $ibox = imagettfbbox(84, 0, IG_FONT_NEON_TITLE, $initial);
        $iw = $ibox[2] - $ibox[0];
        ig_neon_text($im, 84, (int) (($w - $iw) / 2), (int) ($heroH / 2) + 32, IG_FONT_NEON_TITLE, $initial, $muted, $cyanGlow);
    }

    $fadeH = 120;
    for ($i = 0; $i < $fadeH; $i++) {
        $alpha = (int) round(127 * (1 - $i / $fadeH));
        $band  = imagecolorallocatealpha($im, 0x15, 0x08, 0x29, $alpha);
        imagefilledrectangle($im, 0, $heroH - $fadeH + $i, $w, $heroH - $fadeH + $i + 1, $band);
    }

    ig_neon_border($im, 24, 24, $w - 24, $h - 24, $cyanGlow, $cyan);

    // October: the graveyard from the list page, in the footer's empty right
    // side. (The skull and dying-E sign were tried in the hero's top-right and
    // dropped — the pills own that corner and the photo is the star.)
    $season = ig_halloween_season($date);

    $pillFont = 30;
    $pillPadX = 30;
    $pillH    = 60;
    $py       = 70;

    foreach (($film['timestamps'] ?? [$film['timestamp'] ?? null]) as $ts) {
        if (!$ts) continue;
        $label = date('g:i A', $ts);
        $box   = imagettfbbox($pillFont, 0, IG_FONT_BODY, $label);
        $tw    = $box[2] - $box[0];
        ig_pill($im, $margin, $py, $margin + $tw + $pillPadX * 2, $py + $pillH, $cyan);
        imagettftext($im, $pillFont, 0, $margin + $pillPadX, $py + $pillH - 18, $dark, IG_FONT_BODY, $label);
        $py += $pillH + 14;
    }

    $textMaxWidth = $w - $margin * 2;
    $y = $heroH + 50;

    // A spotlight page has the room the compact list rows don't — full venue
    // and location both, unlike ig_build_list_page()'s own Flick Clique
    // carve-out above, which drops the venue name for lack of space.
    $kicker = strtoupper($film['venue'] ?? '');
    if (!empty($film['location'])) $kicker .= ' - ' . strtoupper($film['location']);
    if ($kicker !== '') {
        imagettftext($im, 24, 0, $margin, $y, $pink, IG_FONT_BODY, $kicker);
        // Baloo 2's ascent at 46px (measured: 42px) runs shorter than
        // Monoton's did at 56px, so this gap shrank along with the title
        // size rather than keeping the old, now-oversized clearance.
        $y += 60;
    }

    $titleFit = ig_fit_title_wrapped(mb_strtoupper($film['title']), IG_FONT_NEON_TITLE, 46, $textMaxWidth - ig_print_tag_reserve($film, 46), 2, 60);
    foreach ($titleFit['lines'] as $i => $line) {
        ig_neon_text($im, $titleFit['size'], $margin, $y, IG_FONT_NEON_TITLE, $line, $cyan, $cyanGlow);
        if ($i === count($titleFit['lines']) - 1) ig_format_tag_title($im, $film, $margin, $y, $titleFit['size'], $line, IG_FONT_NEON_TITLE, 'top');
        $y += $titleFit['lineHeight'];
    }

    // Live-score/presented-with-or-by billing (ctx_billing() in
    // v7/screenings.php) — plain text, no glow, deliberately quiet under the
    // loud glowing title rather than fighting it for attention.
    if (!empty($film['billing'])) {
        imagettftext($im, 20, 0, $margin, $y, $muted, IG_FONT_BODY, ig_fit_text($film['billing'], IG_FONT_BODY, 20, $textMaxWidth));
        $y += 34;
    }

    $deckParts = [];
    if (!empty($film['year']))    $deckParts[] = $film['year'];
    if (!empty($film['genres']))  $deckParts[] = $film['genres'];
    if (!empty($film['runtime'])) $deckParts[] = round($film['runtime']) . ' min';
    if ($deckParts) {
        imagettftext($im, 24, 0, $margin, $y, $muted, IG_FONT_BODY, implode('  ·  ', $deckParts));
        $y += 44;
    }

    $y += 20;
    imagesetthickness($im, 3);
    imageline($im, $margin, $y, $w - $margin, $y, $cyanGlow);
    imagesetthickness($im, 1);
    imagefilledrectangle($im, $margin, $y, $w - $margin, $y + 1, $divider);
    $y += 36;

    if (!empty($film['overview'])) {
        foreach (ig_wrap_lines($film['overview'], IG_FONT_BODY, 26, $textMaxWidth, 4) as $line) {
            imagettftext($im, 26, 0, $margin, $y, $ink, IG_FONT_BODY, $line);
            $y += 38;
        }
    }

    $footerY = $h - 60;
    if (!empty($film['director'])) {
        imagettftext($im, 22, 0, $margin, $footerY - 34, $muted, IG_FONT_BODY, 'dir. ' . $film['director']);
    }
    imagettftext($im, 22, 0, $margin, $footerY, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');

    if ($season) ig_neon_tombstones($im, $w - $margin - 340, $w - $margin, $h - 40);

    ig_scanlines($im, $w, $h, imagecolorallocatealpha($im, 0, 0, 0, 112));

    return $im;
}

// A "gate card" for one film — no hero photo, same as the list page's no-
// poster rule, so the whole page has to be carried by type: a big title,
// then a row of bordered boarding-stub blocks (one per showtime, plus a
// status block) standing in for the list page's TIME/STATUS columns now
// that there's only one film to describe.
function ig_build_feature_page_terminal(array $film, $date) {
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    $bg          = ig_hex($im, '#0B0C0E');
    $ink         = ig_hex($im, '#EDEBE2');
    $muted       = ig_hex($im, '#6B6E73');
    $dim         = ig_hex($im, '#3A3D42');
    $divider     = ig_hex($im, '#26282C');
    $placeholder = ig_hex($im, '#1B1D20');
    $green       = ig_hex($im, '#5FD68C');

    imagefill($im, 0, 0, $bg);

    // The poster rides along the bottom edge instead of the full-bleed top
    // hero every other theme uses — the rest of this page is a printed
    // stub, so the photo reads as something tucked under it rather than
    // the marquee attraction sitting above the type.
    $posterH   = 450;
    $posterTop = $h - $posterH;

    $heroUrl = ig_hero_url($film['poster']);
    $hero = ig_fetch_thumb($heroUrl, $w, $posterH, ig_poster_crop_bias($heroUrl));
    if ($hero) {
        imagecopy($im, $hero, 0, $posterTop, 0, 0, $w, $posterH);
        imagedestroy($hero);
    } else {
        imagefilledrectangle($im, 0, $posterTop, $w, $h, $placeholder);
        $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
        $ibox = imagettfbbox(84, 0, IG_FONT_TERMINAL, $initial);
        $iw = $ibox[2] - $ibox[0];
        imagettftext($im, 84, 0, (int) (($w - $iw) / 2), $posterTop + (int) ($posterH / 2) + 30, $muted, IG_FONT_TERMINAL, $initial);
    }

    // Fade where the poster meets the text above it — opaque background at
    // the seam, fully transparent fadeH px in, so the photo emerges rather
    // than cutting in on a hard edge.
    $fadeH = 110;
    for ($i = 0; $i < $fadeH; $i++) {
        $alpha = (int) round(127 * ($i / $fadeH));
        $band  = imagecolorallocatealpha($im, 0x0B, 0x0C, 0x0E, $alpha);
        imagefilledrectangle($im, 0, $posterTop + $i, $w, $posterTop + $i + 1, $band);
    }

    // A gradual scrim over the bottom of the photo so the footer stays
    // legible sitting on top of it, regardless of what the poster looks
    // like there — the same problem every theme's hero-image footer solves,
    // just inverted since the image is at the bottom here instead of the top.
    $scrimH   = 140;
    $scrimTop = $h - $scrimH;
    for ($i = 0; $i < $scrimH; $i++) {
        $alpha = 127 - (int) round(64 * ($i / $scrimH));
        $band  = imagecolorallocatealpha($im, 0, 0, 0, $alpha);
        imagefilledrectangle($im, 0, $scrimTop + $i, $w, $scrimTop + $i + 1, $band);
    }

    ig_led_border($im, 24, 24, $w - 24, $h - 24, 26, $dim);

    $margin = 80;

    ig_tracked_text($im, 20, $margin, 110, IG_FONT_TERMINAL, 'CINEMA TEXAS', $muted, 8);
    ig_tracked_text($im, 40, $margin, 168, IG_FONT_TERMINAL, 'SHOWTIMES', $ink, 6);

    $y = 216;
    imagettftext($im, 24, 0, $margin, $y, $muted, IG_FONT_TERMINAL, strtoupper(date('l, F j', $date)));
    $y += 34;
    imagefilledrectangle($im, $margin, $y, $w - $margin, $y + 1, $divider);
    $y += 60;

    $textMaxWidth = $w - $margin * 2;

    $venue = $film['location'] ? "{$film['venue']} — {$film['location']}" : ($film['venue'] ?? '');
    if ($venue !== '') {
        ig_tracked_text($im, 20, $margin, $y, IG_FONT_TERMINAL, mb_strtoupper($venue), $muted, 4);
        $y += 56;
    }

    $titleFit = ig_fit_title_wrapped(mb_strtoupper($film['title']), IG_FONT_TERMINAL, 54, $textMaxWidth - ig_print_tag_reserve($film, 54), 2, 66);
    foreach ($titleFit['lines'] as $i => $line) {
        imagettftext($im, $titleFit['size'], 0, $margin, $y, $ink, IG_FONT_TERMINAL, $line);
        if ($i === count($titleFit['lines']) - 1) ig_format_tag_title($im, $film, $margin, $y, $titleFit['size'], $line, IG_FONT_TERMINAL, 'top');
        $y += $titleFit['lineHeight'];
    }

    $deckParts = [];
    if (!empty($film['year']))    $deckParts[] = $film['year'];
    if (!empty($film['genres']))  $deckParts[] = mb_strtoupper($film['genres']);
    if (!empty($film['runtime'])) $deckParts[] = round($film['runtime']) . ' MIN';
    if ($deckParts) {
        imagettftext($im, 22, 0, $margin, $y, $muted, IG_FONT_TERMINAL, implode('   ·   ', $deckParts));
        $y += 40;
    }

    $y += 24;

    // Boarding-stub blocks — bordered rectangles rather than the shared
    // ig_pill() helper, since a rounded pill reads as software chrome and a
    // square-cornered box reads as a printed stub. One per showtime, plus a
    // status block carrying the same decorative "ON TIME" flavor text the
    // list page's STATUS column uses.
    $drawBlock = function ($im, $x, $y, $bw, $bh, $label, $value, $valueColor) use ($dim) {
        imagesetthickness($im, 2);
        imagerectangle($im, $x, $y, $x + $bw, $y + $bh, $dim);
        imagesetthickness($im, 1);
        ig_tracked_text($im, 13, $x + 16, $y + 28, IG_FONT_TERMINAL, $label, $dim, 3);
        imagettftext($im, 26, 0, $x + 16, $y + $bh - 18, $valueColor, IG_FONT_TERMINAL, $value);
    };

    $blockH = 90;
    $bx = $margin;
    foreach (($film['timestamps'] ?? [$film['timestamp'] ?? null]) as $ts) {
        if (!$ts) continue;
        $value = date('g:i A', $ts);
        $box   = imagettfbbox(26, 0, IG_FONT_TERMINAL, $value);
        $bw    = max(140, ($box[2] - $box[0]) + 32);
        $drawBlock($im, $bx, $y, $bw, $blockH, 'TIME', $value, $ink);
        $bx += $bw + 18;
    }

    $statusValue = 'ON TIME';
    $box = imagettfbbox(26, 0, IG_FONT_TERMINAL, $statusValue);
    $bw  = ($box[2] - $box[0]) + 40;
    $drawBlock($im, $bx, $y, $bw, $blockH, 'STATUS', $statusValue, $green);
    $y += $blockH + 44;

    imagefilledrectangle($im, $margin, $y, $w - $margin, $y + 1, $divider);
    $y += 40;

    if (!empty($film['overview'])) {
        // 3 lines, not the 5 other themes' feature pages use — this page's
        // bottom third is the poster now, not more room for body copy.
        foreach (ig_wrap_lines($film['overview'], IG_FONT_TERMINAL, 22, $textMaxWidth, 3) as $line) {
            imagettftext($im, 22, 0, $margin, $y, $ink, IG_FONT_TERMINAL, $line);
            $y += 34;
        }
    }

    $footerY = $h - 60;
    if (!empty($film['director'])) {
        imagettftext($im, 18, 0, $margin, $footerY - 30, $muted, IG_FONT_TERMINAL, 'DIR. ' . mb_strtoupper($film['director']));
    }
    ig_tracked_text($im, 18, $margin, $footerY, IG_FONT_TERMINAL, 'FULL SCHEDULE AT CINEMATX.NET', $muted, 3);

    return $im;
}

// December's darkroom spotlight, laid out like Paper's: the day, the title, who made it, the whole
// poster with the times and place beside it, the synopsis at the foot; behind it all the same night,
// held still with one meteor in it, over the same ridge.
function ig_build_feature_page_darkroom_night(array $film, $date) {
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    $bg          = ig_hex($im, '#120D0A');
    $strip       = ig_hex($im, '#1D1611');
    $ink         = ig_hex($im, '#F0E6D8');
    $amber       = ig_hex($im, '#E08A3E');
    $rust        = ig_hex($im, '#D4552F');
    $muted       = ig_hex($im, '#A89A89');
    $divider     = ig_hex($im, '#6E2A18');
    $placeholder = ig_hex($im, '#241C15');
    $amberGlow   = imagecolorallocatealpha($im, 0xE0, 0x8A, 0x3E, 105);

    imagefill($im, 0, 0, $bg);
    $seed = crc32((string) $film['title']);
    // each film's page catches the stars at its own moment
    $u = ($seed % 997) / 997;
    ig_night_scene($im, $u, ['pole' => [906, 132], 'meteors' => false]);
    ig_night_meteor($im, 560 + $seed % 90, 96, 17, 230, 0.58, 0.75);
    ig_sprocket_edge($im, 0, $h, 56, $strip, $bg);
    ig_sprocket_edge($im, $w - 56, $h, 56, $strip, $bg);

    $margin = 100;
    $maxW = $w - $margin * 2;
    $width = function ($text, $font, $size) { $b = imagettfbbox($size, 0, $font, $text); return $b[2] - $b[0]; };
    $say = function ($size, $x, $y, $col, $font, $text, $r = 3) use ($im, $bg) {
        ig_cold_halo($im, $size, $x, $y, $font, $text, $bg, $r);
        imagettftext($im, $size, 0, $x, $y, $col, $font, $text);
    };

    $say(26, $margin, 90, $ink, IG_FONT_DARKROOM_TITLE, 'CINEMA TEXAS');
    imagefilledrectangle($im, $margin, 101, $margin + $width('CINEMA TEXAS', IG_FONT_DARKROOM_TITLE, 26), 103, $amber);
    $say(24, $margin, 150, $amber, IG_FONT_BODY, "TODAY'S REEL");
    $say(22, $margin, 188, $muted, IG_FONT_BODY, date('l, F j', $date));

    $titleFit = ig_fit_title_wrapped(mb_strtoupper($film['title']), IG_FONT_DARKROOM_TITLE, 54, $maxW - ig_print_tag_reserve($film, 54), 2, 76, 36);
    $y = 232 + (int) round($titleFit['size'] * 1.05);
    foreach ($titleFit['lines'] as $i => $line) {
        if ($i > 0) $y += $titleFit['lineHeight'];
        ig_cold_halo($im, $titleFit['size'], $margin, $y, IG_FONT_DARKROOM_TITLE, $line, $bg, 5);
        ig_neon_text($im, $titleFit['size'], $margin, $y, IG_FONT_DARKROOM_TITLE, $line, $ink, $amberGlow);
        if ($i === count($titleFit['lines']) - 1) ig_format_tag_title($im, $film, $margin, $y, $titleFit['size'], $line, IG_FONT_DARKROOM_TITLE, 'top');
    }

    $director = !empty($film['director']) ? 'Directed by ' . $film['director'] : '';
    $facts = [];
    if (!empty($film['year']))    $facts[] = $film['year'];
    if (!empty($film['runtime'])) $facts[] = round($film['runtime']) . ' min';
    if (!empty($film['genres']))  $facts[] = $film['genres'];
    $factLine = implode('   ·   ', $facts);
    $one = implode('   ·   ', array_filter([$director, $factLine]));
    $metaLines = [];
    if ($one !== '') $metaLines = $width($one, IG_FONT_BODY, 24) <= $maxW ? [$one] : array_values(array_filter([$director, $factLine]));
    $y += 18;
    foreach ($metaLines as $line) {
        $y += 38;
        $say(24, $margin, $y, $muted, IG_FONT_BODY, ig_fit_text($line, IG_FONT_BODY, 24, $maxW));
    }
    $y += 26;
    ig_dashed_line($im, $margin, $w - $margin, $y, $divider, 12, 8);
    $top = $y + 36;

    $synSize = 24; $synStep = 38; $synLast = 1168;
    $syn = !empty($film['overview']) ? ig_wrap_lines($film['overview'], IG_FONT_BODY, $synSize, $maxW, 5) : [];
    $synFirst = $syn ? $synLast - (count($syn) - 1) * $synStep : $synLast + 50;
    $synRule = $synFirst - 54;
    $room = $synRule - 32 - $top;

    $url     = ig_hero_url($film['poster'] ?? null);
    $wide    = ig_paper_poster_aspect($url) > 1.15;
    $times   = array_values(array_filter($film['timestamps'] ?? [$film['timestamp'] ?? null]));
    $label   = strtoupper(date('D · M j', $date));
    $venue   = (string) ($film['venue'] ?? '');
    $where   = (string) ($film['location'] ?? '');
    $billing = (string) ($film['billing'] ?? '');

    $column = function ($x, $cw, $cy, $dry = false) use ($times, $label, $venue, $where, $billing, $say, $rust, $amber, $muted) {
        $put = function ($size, $px, $py, $col, $font, $text) use ($say, $dry) { if (!$dry) $say($size, $px, $py, $col, $font, $text); };
        $cy += 24;
        $put(21, $x, $cy, $muted, IG_FONT_BODY, $label);
        $n = count($times);
        $two = $n > 5;
        $size = $two ? 28 : ($n > 3 ? 36 : 46);
        $step = (int) round($size * 1.5);
        $cy += 8;
        foreach ($times as $i => $ts) {
            if (!$two || $i % 2 === 0) $cy += $step;
            $put($size, $x + ($two && $i % 2 ? (int) ($cw / 2) : 0), $cy, $rust, IG_FONT_DARKROOM_TITLE, date('g:i A', $ts));
        }
        $cy += 14;
        if ($venue !== '') foreach (ig_wrap_lines($venue, IG_FONT_BODY, 26, $cw, 3) as $ln) { $cy += 40; $put(26, $x, $cy, $rust, IG_FONT_BODY, $ln); }
        if ($where !== '') foreach (ig_wrap_lines($where, IG_FONT_BODY, 21, $cw, 2) as $ln) { $cy += 34; $put(21, $x, $cy, $muted, IG_FONT_BODY, $ln); }
        if ($billing !== '') { $cy += 6; foreach (ig_wrap_lines($billing, IG_FONT_BODY, 20, $cw, 3) as $ln) { $cy += 32; $put(20, $x, $cy, $amber, IG_FONT_BODY, $ln); } }
        return $cy;
    };

    // The picture, as a print: a thin amber edge.
    $picture = function ($px, $py, $pw, $ph, $fit) use ($im, $film, $placeholder, $muted, $amber, $width) {
        $solid = !$fit || ig_paper_opaque($fit[0]);
        if ($fit) { imagecopy($im, $fit[0], $px, $py, 0, 0, $pw, $ph); imagedestroy($fit[0]); }
        else {
            imagefilledrectangle($im, $px, $py, $px + $pw, $py + $ph, $placeholder);
            $c = mb_strtoupper(mb_substr($film['title'], 0, 1));
            imagettftext($im, 110, 0, (int) ($px + ($pw - $width($c, IG_FONT_DARKROOM_TITLE, 110)) / 2), (int) ($py + $ph / 2 + 40), $muted, IG_FONT_DARKROOM_TITLE, $c);
        }
        if ($solid) { imagesetthickness($im, 2); imagerectangle($im, $px - 4, $py - 4, $px + $pw + 3, $py + $ph + 3, $amber); imagesetthickness($im, 1); }
    };

    $bottom = $top;
    if (!$wide) {
        $maxH = max(300, min(640, $room));
        $fit = ig_paper_poster_fit($url, 430, $maxH);
        [$pw, $ph] = $fit ? [$fit[1], $fit[2]] : [(int) round($maxH * 2 / 3), $maxH];
        $picture($margin + 4, $top, $pw, $ph, $fit);
        $cx = $margin + $pw + 52;
        $bottom = max($top + $ph, $column($cx, $w - $margin - $cx, $top - 6));
    } else {
        $tall = $column(0, 400, 0, true);
        $fit = ig_paper_poster_fit($url, $maxW, max(240, min(500, $room - $tall - 20)));
        [$pw, $ph] = $fit ? [$fit[1], $fit[2]] : [$maxW, 320];
        $picture($margin + (int) (($maxW - $pw) / 2), $top, $pw, $ph, $fit);
        $bottom = $column($margin, 520, $top + $ph + 24);
    }

    if ($syn) {
        $r = min($synRule, $bottom + 34);
        ig_dashed_line($im, $margin, $w - $margin, $r, $divider, 12, 8);
        $sy = $r + 54;
        foreach ($syn as $line) {
            $say($synSize, $margin, $sy, $ink, IG_FONT_BODY, $line);
            $sy += $synStep;
        }
    }

    imagettftext($im, 22, 0, $margin, $h - 60, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');

    return $im;
}

// One film's frame under the safelight — full-bleed hero (same as Paper/
// Zine/Newsprint/Neon, unlike Terminal's bottom-anchored band), sprocket
// edges running the full height on top of everything including the hero,
// and rubber-stamped rectangles for showtimes rather than a pill — a pill
// reads as software chrome, a bordered stamp reads as something pressed
// onto a workprint can.
function ig_build_feature_page_darkroom(array $film, $date) {
    if (ig_december($date)) return ig_build_feature_page_darkroom_night($film, $date);
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    $bg          = ig_hex($im, '#120D0A');
    $strip       = ig_hex($im, '#1D1611');
    $ink         = ig_hex($im, '#F0E6D8');
    $amber       = ig_hex($im, '#E08A3E');
    $rust        = ig_hex($im, '#B33B1E');
    $muted       = ig_hex($im, '#8A7D6E');
    $placeholder = ig_hex($im, '#241C15');
    $amberGlow   = imagecolorallocatealpha($im, 0xE0, 0x8A, 0x3E, 105);

    imagefill($im, 0, 0, $bg);

    $margin = 100;
    $heroH  = 650;

    $heroUrl = ig_hero_url($film['poster']);
    $hero = ig_fetch_thumb($heroUrl, $w, $heroH, ig_poster_crop_bias($heroUrl));
    if ($hero) {
        imagecopy($im, $hero, 0, 0, 0, 0, $w, $heroH);
        imagedestroy($hero);
    } else {
        imagefilledrectangle($im, 0, 0, $w, $heroH, $placeholder);
        $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
        $ibox = imagettfbbox(90, 0, IG_FONT_DARKROOM_TITLE, $initial);
        $iw = $ibox[2] - $ibox[0];
        ig_neon_text($im, 90, (int) (($w - $iw) / 2), (int) ($heroH / 2) + 32, IG_FONT_DARKROOM_TITLE, $initial, $muted, $amberGlow);
    }

    $fadeH = 130;
    for ($i = 0; $i < $fadeH; $i++) {
        $alpha = (int) round(127 * (1 - $i / $fadeH));
        $band  = imagecolorallocatealpha($im, 0x12, 0x0D, 0x0A, $alpha);
        imagefilledrectangle($im, 0, $heroH - $fadeH + $i, $w, $heroH - $fadeH + $i + 1, $band);
    }

    ig_sprocket_edge($im, 0, $h, 56, $strip, $bg);
    ig_sprocket_edge($im, $w - 56, $h, 56, $strip, $bg);
    // October: a couple of pairs of eyes watching from the sprocket holes.
    $season = ig_halloween_season($date) || ig_november($date);
    if (ig_halloween_season($date)) foreach ([[28, 32 + 64 * 11], [28, 32 + 64 * 17], [1052, 32 + 64 * 14]] as [$ex, $ey]) ig_sprocket_eyes($im, $ex, $ey);

    // No "CINEMA TEXAS" wordmark or leader mark here — full-color hero art
    // underneath means no guaranteed contrast for plain text the way the
    // list page's solid background gives it. The list page (always page 1)
    // already establishes the brand mark once per carousel; this page's
    // real estate goes to the stamps, same reasoning Paper's feature page
    // already uses for the same tradeoff.
    $drawStamp = function ($im, $x, $y, $bw, $bh, $label, $color) {
        imagesetthickness($im, 2);
        imagerectangle($im, $x, $y, $x + $bw, $y + $bh, $color);
        imagesetthickness($im, 1);
        imagettftext($im, 24, 0, $x + 18, $y + $bh - 17, $color, IG_FONT_BODY, $label);
    };

    $sx = $margin;
    $sy = $heroH + 30;
    $stampH = 50;

    foreach (($film['timestamps'] ?? [$film['timestamp'] ?? null]) as $ts) {
        if (!$ts) continue;
        $label = date('g:i A', $ts);
        $box   = imagettfbbox(24, 0, IG_FONT_BODY, $label);
        $bw    = ($box[2] - $box[0]) + 36;
        $drawStamp($im, $sx, $sy, $bw, $stampH, $label, $amber);
        $sx += $bw + 16;
    }

    $textMaxWidth = $w - $margin * 2;
    $y = $sy + $stampH + 46;

    // A spotlight page has the room the compact list rows don't — full venue
    // and location both, unlike ig_build_list_page()'s own Flick Clique
    // carve-out above, which drops the venue name for lack of space.
    $kicker = strtoupper($film['venue'] ?? '');
    if (!empty($film['location'])) $kicker .= ' - ' . strtoupper($film['location']);
    if ($kicker !== '') {
        imagettftext($im, 24, 0, $margin, $y, $amber, IG_FONT_BODY, $kicker);
        $y += 66;
    }

    $titleFit = ig_fit_title_wrapped(mb_strtoupper($film['title']), IG_FONT_DARKROOM_TITLE, 50, $textMaxWidth - ig_print_tag_reserve($film, 50), 2, 62);
    foreach ($titleFit['lines'] as $i => $line) {
        ig_neon_text($im, $titleFit['size'], $margin, $y, IG_FONT_DARKROOM_TITLE, $line, $ink, $amberGlow);
        if ($i === count($titleFit['lines']) - 1) ig_format_tag_title($im, $film, $margin, $y, $titleFit['size'], $line, IG_FONT_DARKROOM_TITLE, 'top');
        $y += $titleFit['lineHeight'];
    }

    $deckParts = [];
    if (!empty($film['year']))    $deckParts[] = $film['year'];
    if (!empty($film['genres']))  $deckParts[] = $film['genres'];
    if (!empty($film['runtime'])) $deckParts[] = round($film['runtime']) . ' min';
    if ($deckParts) {
        imagettftext($im, 24, 0, $margin, $y, $muted, IG_FONT_BODY, implode('  ·  ', $deckParts));
        $y += 44;
    }

    $y += 16;
    ig_dashed_line($im, $margin, $w - $margin, $y, $rust, 12, 8);
    $y += 36;

    if (!empty($film['overview'])) {
        foreach (ig_wrap_lines($film['overview'], IG_FONT_BODY, 26, $textMaxWidth, 4) as $line) {
            imagettftext($im, 26, 0, $margin, $y, $ink, IG_FONT_BODY, $line);
            $y += 38;
        }
    }

    $footerY = $h - 60;
    if (!empty($film['director'])) {
        imagettftext($im, 22, 0, $margin, $footerY - 34, $muted, IG_FONT_BODY, 'dir. ' . $film['director']);
    }
    imagettftext($im, 22, 0, $margin, $footerY, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');

    // October: the little film in the footer's empty right side, caught on a
    // different frame for each film (the countdown, the ghost far off or close)
    // — so swiping through a carousel is, a little, running the reel.
    if ($season) {
        $frames = [1, 2, 3, 4, 5, 6, 7];
        ig_darkroom_reel($im, 600, 1226, 980, 1304, (float) $frames[crc32((string) ($film['title'] ?? '')) % count($frames)], ig_november($date));
    }

    return $im;
}

// December's Austin spotlight: the same drive-in. The heading, the film's title and its particulars
// sit out in the sky; the screen carries the poster, with the times and place beside it and the
// synopsis under them.
function ig_build_feature_page_austin_drivein(array $film, $date) {
    $w = 1080; $h = 1350;
    $y1 = 262;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);
    imagecopy($im, ig_drivein_backdrop($y1), 0, 0, 0, 0, $w, $h);
    [$x1, $x2] = IG_DRIVEIN_X; $y2 = IG_DRIVEIN_BOTTOM;
    $ink        = ig_hex($im, IG_DRIVEIN_INK);
    $muted      = ig_hex($im, '#76665C');
    $terracotta = ig_hex($im, '#A9461F');
    $rule       = imagecolorallocatealpha($im, 0x5A, 0x48, 0x40, 100);
    $place      = imagecolorallocatealpha($im, 0x8A, 0x70, 0x52, 100);
    $width = function ($text, $font, $size) { $b = imagettfbbox($size, 0, $font, $text); return $b[2] - $b[0]; };
    ig_drivein_heading($im, $date, true);

    // the title and its particulars, in the sky
    $maxW = 920;
    $fit = ig_fit_title_wrapped(mb_strtoupper($film['title']), IG_FONT_HEADLINE, 50, $maxW - ig_print_tag_reserve($film, 50), 2, 56, 32);
    $two = count($fit['lines']) > 1;
    $size = $two ? min($fit['size'], 38) : $fit['size'];
    if ($two && $size < $fit['size']) $fit = ig_fit_title_wrapped(mb_strtoupper($film['title']), IG_FONT_HEADLINE, 38, $maxW - ig_print_tag_reserve($film, 38), 2, 46, 30);
    $y = $two ? 172 : 184;
    foreach ($fit['lines'] as $i => $line) {
        if ($i > 0) $y += $fit['lineHeight'];
        imagettftext($im, $fit['size'], 0, 80, $y, ig_hex($im, '#F2EEE5'), IG_FONT_HEADLINE, $line);
        if ($i === count($fit['lines']) - 1) ig_format_tag_title($im, $film, 80, $y, $fit['size'], $line, IG_FONT_HEADLINE, 'top');
    }
    $facts = array_values(array_filter([
        !empty($film['director']) ? 'Directed by ' . $film['director'] : '',
        $film['year'] ?? '', !empty($film['runtime']) ? round($film['runtime']) . ' min' : '', $film['genres'] ?? '',
    ], fn($v) => $v !== '' && $v !== null));
    if ($facts) imagettftext($im, 22, 0, 80, min($y1 - 22, $y + 42), ig_hex($im, '#A49CB4'), IG_FONT_BODY, ig_fit_text(implode('   ·   ', $facts), IG_FONT_BODY, 22, $maxW));

    // on the screen: the synopsis along the foot, the poster and the times above it
    $margin = 80; $right = $x2 - 34; $inner = $right - $margin;
    $synSize = 22; $synStep = 33;
    $syn = !empty($film['overview']) ? ig_wrap_lines($film['overview'], IG_FONT_BODY, $synSize, $inner, 4) : [];
    $synFirst = $y2 - 30 - (count($syn) - 1) * $synStep;
    $top = $y1 + 34;
    $posterMaxH = ($syn ? $synFirst - 56 : $y2 - 30) - $top;
    $url = ig_hero_url($film['poster'] ?? null);
    $fitP = ig_paper_poster_fit($url, 440, max(260, $posterMaxH));
    [$pw, $ph] = $fitP ? [$fitP[1], $fitP[2]] : [(int) round(min(440, $posterMaxH * 2 / 3)), $posterMaxH];
    if ($fitP) { imagecopy($im, $fitP[0], $margin, $top, 0, 0, $pw, $ph); imagedestroy($fitP[0]); }
    else {
        imagefilledrectangle($im, $margin, $top, $margin + $pw, $top + $ph, $place);
        $c = mb_strtoupper(mb_substr($film['title'], 0, 1));
        imagettftext($im, 100, 0, (int) ($margin + ($pw - $width($c, IG_FONT_HEADLINE, 100)) / 2), (int) ($top + $ph / 2 + 36), $muted, IG_FONT_HEADLINE, $c);
    }
    $cx = $margin + $pw + 40; $cw = $right - $cx; $cy = $top + 18;
    imagettftext($im, 20, 0, $cx, $cy, $muted, IG_FONT_BODY, strtoupper(date('D · M j', $date)));
    $times = array_values(array_filter($film['timestamps'] ?? [$film['timestamp'] ?? null]));
    $n = count($times); $twoCol = $n > 5; $ts = $twoCol ? 26 : ($n > 3 ? 32 : 40); $step = (int) round($ts * 1.5);
    $cy += 6;
    foreach ($times as $i => $t) {
        if (!$twoCol || $i % 2 === 0) $cy += $step;
        imagettftext($im, $ts, 0, $cx + ($twoCol && $i % 2 ? (int) ($cw / 2) : 0), $cy, $terracotta, IG_FONT_HEADLINE, date('g:i A', $t));
    }
    $cy += 12;
    foreach (ig_wrap_lines((string) ($film['venue'] ?? ''), IG_FONT_BODY, 24, $cw, 3) as $ln) { $cy += 38; imagettftext($im, 24, 0, $cx, $cy, $terracotta, IG_FONT_BODY, $ln); }
    foreach (ig_wrap_lines((string) ($film['location'] ?? ''), IG_FONT_BODY, 20, $cw, 2) as $ln) { $cy += 32; imagettftext($im, 20, 0, $cx, $cy, $muted, IG_FONT_BODY, $ln); }
    if (!empty($film['billing'])) { $cy += 6; foreach (ig_wrap_lines((string) $film['billing'], IG_FONT_BODY, 19, $cw, 3) as $ln) { $cy += 30; imagettftext($im, 19, 0, $cx, $cy, $ink, IG_FONT_BODY, $ln); } }
    if ($syn) {
        imagefilledrectangle($im, $margin, $synFirst - 44, $right, $synFirst - 43, $rule);
        foreach ($syn as $i => $line) imagettftext($im, $synSize, 0, $margin, $synFirst + $i * $synStep, $ink, IG_FONT_BODY, $line);
    }
    imagettftext($im, 22, 0, 80, $h - 50, ig_hex($im, '#A49CB4'), IG_FONT_BODY, 'Full schedule at cinematx.net');
    ig_drivein_overlay($im, (crc32((string) $film['title']) % 997) / 997, $y1, false);
    return $im;
}

// Evening in Austin, after-dark half — the same setting sun the list page
// uses, further along the sunset: a full-color poster hero (no tint, same
// call every theme makes now) fades into a two-stage dusk gradient — deep
// indigo down to a thin warm afterglow at the bottom, the last of the
// sunset the list page already showed in full. A few bats fly past the
// sun; they only ever appear here, never on the golden-hour list page —
// dusk is when they fly.
function ig_build_feature_page_austin(array $film, $date) {
    if (ig_december($date)) return ig_build_feature_page_austin_drivein($film, $date);
    $w = 1080;
    $h = 1350;
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);

    $nightTop    = ig_hex($im, '#160F24');
    $nightMid    = ig_hex($im, '#341A2E');
    $horizonGlow = ig_hex($im, '#E0803F');
    $nightGround = ig_hex($im, '#1B0F1F');
    $ink         = ig_hex($im, '#F5EFE3');
    $muted       = ig_hex($im, '#B29E8C');
    $terracotta  = ig_hex($im, '#E8935A');
    $divider     = ig_hex($im, '#3E2A38');
    $placeholder = ig_hex($im, '#241826');
    $dark        = $nightGround;

    imagefill($im, 0, 0, $nightGround);

    $margin = 80;
    $heroH  = 650;

    $heroUrl = ig_hero_url($film['poster']);
    $hero = ig_fetch_thumb($heroUrl, $w, $heroH, ig_poster_crop_bias($heroUrl));
    if ($hero) {
        imagecopy($im, $hero, 0, 0, 0, 0, $w, $heroH);
        imagedestroy($hero);
    } else {
        imagefilledrectangle($im, 0, 0, $w, $heroH, $placeholder);
        $initial = mb_strtoupper(mb_substr($film['title'], 0, 1));
        $ibox = imagettfbbox(120, 0, IG_FONT_HEADLINE, $initial);
        $iw = $ibox[2] - $ibox[0];
        imagettftext($im, 120, 0, (int) (($w - $iw) / 2), (int) ($heroH / 2) + 40, $muted, IG_FONT_HEADLINE, $initial);
    }

    $fadeH = 130;
    for ($i = 0; $i < $fadeH; $i++) {
        $alpha = (int) round(127 * (1 - $i / $fadeH));
        $band  = imagecolorallocatealpha($im, 0x16, 0x0F, 0x24, $alpha);
        imagefilledrectangle($im, 0, $heroH - $fadeH + $i, $w, $heroH - $fadeH + $i + 1, $band);
    }

    $pillFont = 28;
    $pillPadX = 28;
    $pillH    = 56;
    $py       = 60;
    foreach (($film['timestamps'] ?? [$film['timestamp'] ?? null]) as $ts) {
        if (!$ts) continue;
        $label = date('g:i A', $ts);
        $box   = imagettfbbox($pillFont, 0, IG_FONT_BODY, $label);
        $tw    = $box[2] - $box[0];
        ig_pill($im, $margin, $py, $margin + $tw + $pillPadX * 2, $py + $pillH, $terracotta);
        imagettftext($im, $pillFont, 0, $margin + $pillPadX, $py + $pillH - 16, $dark, IG_FONT_BODY, $label);
        $py += $pillH + 12;
    }

    // The dusk band — an accent strip, not a full section: the same
    // setting sun the list page uses, further along the sunset, indigo at
    // the top warming to a thin amber afterglow at the bottom. Bats only
    // ever appear here, never on the golden-hour list page — dusk is when
    // they fly.
    $bandY1 = $heroH;
    $bandY2 = $heroH + 110;
    $midY   = $bandY1 + 75;
    if (ig_halloween_season($date)) {
        // October: the same dusk as the list page, as a thin band under the poster.
        ig_austin_dusk($im, $w, $bandY1, 110, IG_AUSTIN_STILL_FRAME, [
            'sky' => ['#160F24', '#5A2350', '#E0803F'], 'stars' => 16, 'bats' => 3, 'tumble' => false,
            'moonX' => 330, 'towerX' => 880, 'oakX' => 120, 'sign' => ig_austin_sign($date), 'signX' => 560,
        ]);
    } else {
    ig_gradient_fill($im, 0, $bandY1, $w - 1, $midY, $nightTop, $nightMid);
    ig_gradient_fill($im, 0, $midY, $w - 1, $bandY2, $nightMid, $horizonGlow);

    $silhouette = ig_hex($im, '#140A12');
    ig_glow_sun($im, (int) ($w / 2), $bandY2 - 25, 20, ig_hex($im, '#FFF3D6'), $horizonGlow);
    ig_bat_mark($im, (int) ($w / 2) - 120, $bandY1 + 40, 22, $silhouette);
    ig_bat_mark($im, (int) ($w / 2) + 95, $bandY1 + 55, 18, $silhouette);
    ig_bat_mark($im, (int) ($w / 2) - 35, $bandY1 + 24, 15, $silhouette);
    }

    imagefilledrectangle($im, 0, $bandY2, $w, $h, $nightGround);

    $textMaxWidth = $w - $margin * 2;
    $y = $bandY2 + 50;

    // A spotlight page has the room the compact list rows don't — full venue
    // and location both, unlike ig_build_list_page()'s own Flick Clique
    // carve-out above, which drops the venue name for lack of space.
    $kicker = strtoupper($film['venue'] ?? '');
    if (!empty($film['location'])) $kicker .= ' - ' . strtoupper($film['location']);
    if ($kicker !== '') {
        imagettftext($im, 24, 0, $margin, $y, $terracotta, IG_FONT_BODY, $kicker);
        $y += 66;
    }

    $titleFit = ig_fit_title_wrapped(mb_strtoupper($film['title']), IG_FONT_HEADLINE, 52, $textMaxWidth - ig_print_tag_reserve($film, 52), 2, 58);
    foreach ($titleFit['lines'] as $i => $line) {
        imagettftext($im, $titleFit['size'], 0, $margin, $y, $ink, IG_FONT_HEADLINE, $line);
        if ($i === count($titleFit['lines']) - 1) ig_format_tag_title($im, $film, $margin, $y, $titleFit['size'], $line, IG_FONT_HEADLINE, 'top');
        $y += $titleFit['lineHeight'];
    }

    // Live-score/presented-with-or-by billing, same quiet treatment Neon's
    // spotlight page established — plain text, no glow, right under the
    // title.
    if (!empty($film['billing'])) {
        imagettftext($im, 20, 0, $margin, $y, $muted, IG_FONT_BODY, ig_fit_text($film['billing'], IG_FONT_BODY, 20, $textMaxWidth));
        $y += 32;
    }

    $deckParts = [];
    if (!empty($film['year']))    $deckParts[] = $film['year'];
    if (!empty($film['genres']))  $deckParts[] = $film['genres'];
    if (!empty($film['runtime'])) $deckParts[] = round($film['runtime']) . ' min';
    if ($deckParts) {
        imagettftext($im, 24, 0, $margin, $y, $muted, IG_FONT_BODY, implode('  ·  ', $deckParts));
        $y += 40;
    }

    $y += 20;
    imagefilledrectangle($im, $margin, $y, $w - $margin, $y + 1, $divider);
    $y += 36;

    if (!empty($film['overview'])) {
        foreach (ig_wrap_lines($film['overview'], IG_FONT_BODY, 26, $textMaxWidth, 4) as $line) {
            imagettftext($im, 26, 0, $margin, $y, $ink, IG_FONT_BODY, $line);
            $y += 38;
        }
    }

    $footerY = $h - 60;
    if (!empty($film['director'])) {
        imagettftext($im, 22, 0, $margin, $footerY - 34, $muted, IG_FONT_BODY, 'dir. ' . $film['director']);
    }
    imagettftext($im, 22, 0, $margin, $footerY, $muted, IG_FONT_BODY, 'Full schedule at cinematx.net');

    if (ig_halloween_season($date)) ig_austin_foreground($im, $w, $h, IG_AUSTIN_STILL_FRAME, false);

    return $im;
}

/**
 * Writes one PNG per page as ig-YYYY-MM-DD-1.png, -2.png, … and returns
 * [[filesystem path, root-relative URL], …] in page order — a single-image
 * Default-mode day is just an array of one.
 *
 * Root-relative, deliberately. This used to return an absolute URL built from
 * CTX_SITE_URL, which is https://cinematx.net in every environment because
 * that is what the Graph API has to fetch. The admin preview then rendered
 * production's copy of the card rather than the one the local machine had
 * just written — so development showed a stale design and looked like the
 * generator had drifted. Display and publication want different URLs; only
 * publication wants the absolute one, and it asks for it explicitly (see
 * ig_public_url()).
 */
function ig_save_images(array $gdImages, $date) {
    $dir = dirname(__DIR__) . '/uploads/social';
    if (!is_dir($dir)) mkdir($dir, 0775, true);

    $out = [];
    foreach ($gdImages as $i => $im) {
        $name = 'ig-' . date('Y-m-d', $date) . '-' . ($i + 1) . '.png';
        $path = $dir . '/' . $name;
        imagepng($im, $path);
        imagedestroy($im);
        $out[] = [$path, '/uploads/social/' . $name];
    }

    // Stills and the animation files that sit beside them (ig-<date>-<n>.mp4
    // plus its .key, .lock and any leftover .part.mp4) age out together.
    foreach (glob($dir . '/ig-*.{png,mp4,mp4.key,mp4.lock}', GLOB_BRACE) as $old) {
        if (filemtime($old) < time() - 7 * 86400) unlink($old);
    }

    return $out;
}

/**
 * The absolute, publicly reachable form of a root-relative upload URL.
 *
 * Only the Graph API needs this: Meta fetches the image over the internet, so
 * "/uploads/social/x.png" is meaningless to it. Returns '' when CTX_SITE_URL
 * is unset, and callers treat that as "not configured to post".
 *
 * Carries the same mtime cache-buster the admin mockup already uses (pass
 * the file's local path as $path), for the same reason: every day reuses
 * the exact same filename, so with a bare URL, anything that caches by URL —
 * and Meta's fetcher is exactly that kind of thing — can serve back whatever
 * it fetched the *first* time that path was ever posted, not what's on disk
 * now. Discovered when a repeat-tested carousel's last image published with
 * stale (pre-Marquee) content despite the current file being correct.
 */
function ig_public_url($relative, $path = null) {
    if (!defined('CTX_SITE_URL') || !CTX_SITE_URL) return '';
    $url = rtrim(CTX_SITE_URL, '/') . $relative;
    if ($path && file_exists($path)) $url .= '?v=' . filemtime($path);
    return $url;
}

// ── Caption ──────────────────────────────────────────────────────────────

function ig_build_caption(array $films, $date) {
    $lines = ['Today in Austin — ' . date('l, F j', $date), ''];

    foreach ($films as $film) {
        $venue = $film['location'] ? "{$film['venue']} ({$film['location']})" : $film['venue'];
        $lines[] = '• ' . mb_strtoupper($film['title']) . ' — ' . $venue . ' @ ' . ig_format_times($film['timestamps'] ?? [$film['timestamp']]);
    }

    $lines[] = '';
    $lines[] = 'Full schedule & tickets: cinematx.net';

    return implode("\n", $lines);
}

// Instagram rejects anything past this at publish time.
const IG_CAPTION_MAX = 2200;

/**
 * The caption that will actually post today: a saved override if the admin
 * page has one, otherwise the generated default. Every reader — admin
 * preview, dashboard peek, and the cron job — goes through this, so an edit
 * made in the morning is what posts that evening rather than being read only
 * by whichever page happens to regenerate it.
 */
function ig_caption(array $films, $date) {
    $override = dirname(__DIR__) . '/uploads/social/caption-' . date('Y-m-d', $date) . '.txt';
    if (file_exists($override)) {
        $saved = trim(file_get_contents($override));
        if ($saved !== '') return $saved;
    }
    return ig_build_caption($films, $date);
}

// ── Composition ──────────────────────────────────────────────────────────

// Absent compose-<date>.json means this: Auto mode with spotlight panels on,
// that day's scheduled theme (ig_theme_for_date()). New days behave this way
// until someone opens the admin page and changes something — the literal
// 'default'/false/'paper' here only ever matter as ig_compose_write()'s
// last-resort fallback for a POST that somehow omitted a field, which the
// admin form never does.
const IG_COMPOSE_DEFAULT = ['mode' => 'auto', 'per_page' => null, 'features' => true, 'theme' => 'paper'];

// Screenings-per-page when Auto mode (or Manual with no count set) is
// active — today's exact row height, so a single-page Auto day looks
// identical to a Default one.
const IG_AUTO_MAX_PER_PAGE = 10;

function ig_compose_path($date) {
    return dirname(__DIR__) . '/uploads/social/compose-' . date('Y-m-d', $date) . '.json';
}

// Same shape as IG_COMPOSE_DEFAULT, but with that day's scheduled theme
// instead of a fixed one — the actual default a fresh, never-saved date
// reads as.
function ig_compose_default($date) {
    return ['theme' => ig_theme_for_date($date)] + IG_COMPOSE_DEFAULT;
}

function ig_compose_read($date) {
    $file    = ig_compose_path($date);
    $default = ig_compose_default($date);
    if (!file_exists($file)) return $default;
    $data = json_decode(file_get_contents($file), true);
    return is_array($data) ? $data + $default : $default;
}

function ig_compose_write($date, array $compose) {
    $dir = dirname(__DIR__) . '/uploads/social';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    file_put_contents(ig_compose_path($date), json_encode($compose + IG_COMPOSE_DEFAULT));
}

// Which films are on today's carousel — which ones get their own spotlight
// page, out of Instagram's shared 10-image-per-post budget (list pages +
// spotlight pages together). Keyed by ig_film_key() rather than array
// position, so it survives the scrape re-running with a different film
// order. Unlike every other per-day override file, absent here does NOT
// mean "empty" — it means "no override yet," which ig_carousel_selection()
// tells apart from an explicit empty save (nobody wants a single spotlight
// page today) by returning null instead of [].
function ig_carousel_path($date) {
    return dirname(__DIR__) . '/uploads/social/carousel-' . date('Y-m-d', $date) . '.json';
}

function ig_carousel_read($date) {
    $file = ig_carousel_path($date);
    if (!file_exists($file)) return null;
    $data = json_decode(file_get_contents($file), true);
    return is_array($data) ? $data : null;
}

function ig_carousel_write($date, array $keys) {
    $dir = dirname(__DIR__) . '/uploads/social';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    file_put_contents(ig_carousel_path($date), json_encode(array_values($keys)));
}

// How many of the carousel's 10 images are actually available for spotlight
// pages once the list pages this composition needs are accounted for.
// Default mode never has spotlight pages at all (ig_build_images() returns
// before ever looking at $compose['features']), so it's always 0 slots
// there regardless of film count.
function ig_carousel_slots(array $films, array $compose) {
    if ($compose['mode'] === 'default' || empty($films)) return 0;
    $maxPerPage = ($compose['mode'] === 'manual' && !empty($compose['per_page']))
        ? max(1, (int) $compose['per_page'])
        : IG_AUTO_MAX_PER_PAGE;
    return max(0, 10 - count(ig_paginate($films, $maxPerPage)));
}

/**
 * The film keys actually on today's carousel: an explicit saved list if the
 * admin has touched the checklist (however many or few that is — even an
 * empty save is honored, meaning "no spotlight pages today"), otherwise the
 * first however-many-slots-fit films in chronological order — exactly what
 * an untouched day has always rendered, now made adjustable instead of
 * automatic-only. $films is expected already chronological (ig_today_films()
 * always returns it that way), so slicing it keeps that order.
 */
function ig_carousel_selection(array $films, array $compose, $date) {
    $saved = ig_carousel_read($date);
    if ($saved !== null) return $saved;
    $slots = ig_carousel_slots($films, $compose);
    return array_map('ig_film_key', array_slice($films, 0, $slots));
}

// Which Alamo films today's admin opted into the card — same read/write
// shape as the carousel list, but keyed by ig_alamo_key() (title only)
// rather than ig_film_key(), since the checklist itself is one row per
// title. Returns null when nobody's ever saved this date's checklist
// (distinct from an empty array, an explicit save of zero) — same
// null-means-untouched contract as ig_carousel_read(), so
// ig_alamo_selected_keys() below can tell "never touched" from "chose
// none" the same way ig_carousel_selection() already does for the
// carousel.
function ig_alamo_path($date) {
    return dirname(__DIR__) . '/uploads/social/alamo-' . date('Y-m-d', $date) . '.json';
}

function ig_alamo_read($date) {
    $file = ig_alamo_path($date);
    if (!file_exists($file)) return null;
    $data = json_decode(file_get_contents($file), true);
    return is_array($data) ? $data : null;
}

// The two Alamo screenings playing latest tonight, ranked by each film's
// own last showtime — one row per film (ig_alamo_films() already folds a
// title's repeat showings into one row), not per individual showtime, so a
// single film with two late showtimes only ever fills one of the two slots.
// Alamo's own programming goes first: a new release showing on film (see
// ALAMO_PRINTS in scraper_alamo.php) only takes a slot that leaves over.
const IG_ALAMO_DEFAULT_COUNT = 2;

function ig_alamo_default_keys(array $films) {
    usort($films, fn($a, $b) => [!empty($a['first_run']), max($b['timestamps'])] <=> [!empty($b['first_run']), max($a['timestamps'])]);
    $pick = [];
    foreach ($films as $f) $pick[mb_strtolower(trim($f['title']))] ??= ig_alamo_key($f);   // and a title only once
    return array_slice(array_values($pick), 0, IG_ALAMO_DEFAULT_COUNT);
}

// Whichever Alamo keys are actually in play for $date: the admin's own
// saved checklist once one exists (even an explicit save of zero honors
// that), otherwise ig_alamo_default_keys()'s pick. The one thing both
// ig_today_films() and the admin checklist page (whose checkboxes read
// straight off this) go through, so what shows checked always matches
// what would actually post — no separate "defaulted" state to track or
// display, it just reads as already checked.
function ig_alamo_selected_keys($date, array $films) {
    $saved = ig_alamo_read($date);
    return $saved !== null ? $saved : ig_alamo_default_keys($films);
}

function ig_alamo_write($date, array $keys) {
    $dir = dirname(__DIR__) . '/uploads/social';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    file_put_contents(ig_alamo_path($date), json_encode(array_values($keys)));
}

// Which arthouse films today's admin opted *out* of the card — the mirror
// of Alamo's opt-in list above, keyed by ig_film_key() same as the carousel
// list, since this checklist is the same one-row-per-venue-screening
// granularity. Empty/absent means nothing excluded, i.e. today's default:
// every arthouse screening included.
function ig_excluded_path($date) {
    return dirname(__DIR__) . '/uploads/social/excluded-' . date('Y-m-d', $date) . '.json';
}

function ig_excluded_read($date) {
    $file = ig_excluded_path($date);
    if (!file_exists($file)) return [];
    $data = json_decode(file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function ig_excluded_write($date, array $keys) {
    $dir = dirname(__DIR__) . '/uploads/social';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    file_put_contents(ig_excluded_path($date), json_encode(array_values($keys)));
}

/**
 * Renders today's screenings into one or more GD images per the saved (or
 * default) composition choice — the single place all three callers (admin
 * preview, the post handler, and the cron job) go through, so what gets
 * approved is what gets posted.
 *
 * Default mode: always one image, ig_build_list_page()'s own "+N more"
 * truncation, unchanged from before composition modes existed.
 *
 * Auto/Manual: ig_paginate() splits every screening across list pages (never
 * dropped, never a stranded last page), then — if the features toggle is on
 * — spends whatever carousel room is left (up to Instagram's 10-image cap)
 * on one feature page per film in ig_carousel_selection()'s order, stopping
 * when that selection or the cap runs out.
 */
function ig_build_images(array $films, $date, array $compose) {
    $images = [];
    foreach (ig_plan_pages($films, $date, $compose) as $p) {
        $images[] = $p['type'] === 'list'
            ? ig_build_list_page($p['films'], $date, $p['theme'], $p['moreCount'])
            : ig_build_feature_page($p['film'], $date, $p['theme']);
    }
    return $images;
}

/**
 * Which pages a composition produces, as descriptors rather than images —
 * [['type' => 'list', 'films' => [...], 'moreCount' => n, 'theme' => t] or
 * ['type' => 'feature', 'film' => [...], 'theme' => t], …] in carousel
 * order. ig_build_images() renders exactly this, and the animation code
 * reads it too, so the two can never disagree about how a day is paginated
 * or which slides are list pages.
 */
function ig_plan_pages(array $films, $date, array $compose) {
    $theme = in_array($compose['theme'] ?? 'paper', array_keys(IG_THEMES), true) ? $compose['theme'] : 'paper';

    if ($compose['mode'] === 'default' || empty($films)) {
        return [['type' => 'list', 'films' => $films, 'moreCount' => 0, 'theme' => $theme]];
    }

    $maxPerPage = ($compose['mode'] === 'manual' && !empty($compose['per_page']))
        ? max(1, (int) $compose['per_page'])
        : IG_AUTO_MAX_PER_PAGE;

    $plan     = [];
    $consumed = 0;
    // Paper, and December's Neon, Newsprint, Darkroom, Zine, Austin and Marquee, pack the first list page full; the other themes share the films out evenly.
    foreach (ig_paginate($films, $maxPerPage, $theme === 'paper' || (in_array($theme, ['neon', 'newsprint', 'darkroom', 'zine', 'austin', 'marquee'], true) && ig_december($date))) as $page) {
        $consumed += count($page);
        $moreCount = count($films) - $consumed; // 0 on the last list page
        $plan[]    = ['type' => 'list', 'films' => $page, 'moreCount' => $moreCount, 'theme' => $theme];
    }

    if (!empty($compose['features'])) {
        // $films is already chronological, so filtering it down to the
        // carousel selection keeps that order — a checked-but-late film
        // still yields its slot to an earlier one if there isn't room for
        // both, same as an untouched day's default already would.
        $selected = ig_carousel_selection($films, $compose, $date);
        $chosen   = array_values(array_filter($films, fn($f) => in_array(ig_film_key($f), $selected, true)));

        $slotsLeft = 10 - count($plan);
        foreach ($chosen as $film) {
            if ($slotsLeft <= 0) break;
            $plan[] = ['type' => 'feature', 'film' => $film, 'theme' => $theme];
            $slotsLeft--;
        }
    }

    return $plan;
}

// ── Graph API ────────────────────────────────────────────────────────────

function ig_graph_call($url, array $fields, $method = 'GET') {
    // A test seam, never set in production: a callable in
    // $GLOBALS['IG_GRAPH_STUB'] stands in for Meta so the publish logic —
    // and above all its video fallbacks, which can't be rehearsed against
    // the live API without risking a real post — can be exercised locally.
    if (!empty($GLOBALS['IG_GRAPH_STUB'])) {
        return ($GLOBALS['IG_GRAPH_STUB'])($url, $fields, $method);
    }
    $ch = curl_init();
    if ($method === 'GET') {
        curl_setopt($ch, CURLOPT_URL, $url . '?' . http_build_query($fields));
    } else {
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_USERAGENT      => 'CinemaTX/1.0 (+https://cinematx.net)',
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    return $response ? json_decode($response, true) : null;
}

/**
 * Creates a media container and polls until Meta finishes processing it.
 * Shared by the single-image path, every child of a carousel, and Reels
 * (ig_publish_reel() in list/forecast.php). Returns the container id, or
 * throws with whatever error payload Meta returned.
 *
 * $maxAttempts/$sleepSecs default to 10×2s (20s), plenty for an image.
 * Video processing can run well past that for a several-minute Reel, so
 * the Reels path passes a much longer budget explicitly rather than
 * changing the default every other caller relies on.
 */
function ig_create_container($base, $ig, array $fields, $maxAttempts = 10, $sleepSecs = 2) {
    $create = ig_graph_call("$base/$ig/media", $fields + ['access_token' => IG_ACCESS_TOKEN], 'POST');
    if (empty($create['id'])) {
        throw new RuntimeException('IG container creation failed: ' . json_encode($create));
    }
    $container_id = $create['id'];

    for ($i = 0; $i < $maxAttempts; $i++) {
        $status = ig_graph_call("$base/$container_id", [
            'fields'       => 'status_code',
            'access_token' => IG_ACCESS_TOKEN,
        ]);
        $code = $status['status_code'] ?? null;
        if ($code === 'FINISHED') return $container_id;
        if ($code === 'ERROR') {
            throw new RuntimeException('IG container failed to process: ' . json_encode($status));
        }
        sleep($sleepSecs);
    }

    throw new RuntimeException("IG container $container_id never finished processing after "
        . ($maxAttempts * $sleepSecs) . 's — it may still complete on Meta\'s side; check the container status manually before retrying.');
}

/**
 * The CAROUSEL parent container for $pages, children first. With $useVideo, a
 * page carrying a 'video' gets a video child — and if that one child fails it
 * is replaced by the page's still, so one bad video costs an animation, not a
 * slide. Without it (or on a page with no video) every child is an image,
 * exactly the requests the carousel has always made.
 */
function ig_carousel_container($base, $ig, array $pages, $caption, $useVideo) {
    $children   = [];
    $anyVideo   = false;
    foreach ($pages as $i => $page) {
        $video = $useVideo ? ($page['video'] ?? null) : null;
        if ($video) {
            try {
                [$videoPath, $videoUrl] = $video;
                $video_url = ig_public_url($videoUrl, $videoPath);
                if ($video_url === '') {
                    throw new RuntimeException('CTX_SITE_URL is not set, so Meta has no address to fetch the video from.');
                }
                $children[] = ig_create_container($base, $ig, [
                    'media_type'       => 'VIDEO',
                    'video_url'        => $video_url,
                    'is_carousel_item' => 'true',
                ], IG_VIDEO_POLL_ATTEMPTS, IG_VIDEO_POLL_SLEEP);
                $anyVideo = true;
                continue;
            } catch (Throwable $e) {
                error_log('ig: video for slide ' . ($i + 1) . ' failed (' . $e->getMessage() . '), using the still');
            }
        }

        [$path, $url] = $page;
        $image_url = ig_public_url($url, $path);
        if ($image_url === '') {
            throw new RuntimeException('CTX_SITE_URL is not set, so Meta has no address to fetch the card from.');
        }
        try {
            $children[] = ig_create_container($base, $ig, [
                'image_url'        => $image_url,
                'is_carousel_item' => 'true',
            ]);
        } catch (RuntimeException $e) {
            throw new RuntimeException('Carousel image ' . ($i + 1) . ' of ' . count($pages) . ' failed: ' . $e->getMessage());
        }
    }

    // With a video among the children the parent can take longer to settle.
    return $anyVideo
        ? ig_create_container($base, $ig, [
            'media_type' => 'CAROUSEL',
            'children'   => implode(',', $children),
            'caption'    => $caption,
        ], IG_VIDEO_POLL_ATTEMPTS, IG_VIDEO_POLL_SLEEP)
        : ig_create_container($base, $ig, [
            'media_type' => 'CAROUSEL',
            'children'   => implode(',', $children),
            'caption'    => $caption,
        ]);
}

/**
 * Container(s) → poll → publish. Returns the published media id, or throws
 * with whatever Meta's error payload said.
 *
 * Takes the [path, url] pairs ig_save_images() returns — the local path is
 * needed here, not just the URL, so each image can carry ig_public_url()'s
 * mtime cache-buster. Without it, every day reposts the exact same URL
 * (ig-<date>-<n>.png), and a fetcher that caches by URL — Meta's included —
 * can serve back whatever it fetched on an earlier test rather than today's
 * actual content. A single pair publishes as one image, same as always; an
 * array of 2+ publishes as a carousel — each becomes a child container
 * (polled individually, so a failure names which image it was) before the
 * CAROUSEL parent is created and published. Either way this is one post
 * against the rate limit.
 */
function ig_publish(array $pages, $caption) {
    $base  = 'https://graph.facebook.com/' . IG_GRAPH_VERSION;
    $ig    = IG_BUSINESS_ACCOUNT_ID;
    $pages = array_values($pages);

    if (count($pages) === 1) {
        [$path, $url] = $pages[0];
        $image_url = ig_public_url($url, $path);
        if ($image_url === '') {
            throw new RuntimeException('CTX_SITE_URL is not set, so Meta has no address to fetch the card from.');
        }
        $container_id = ig_create_container($base, $ig, [
            'image_url' => $image_url,
            'caption'   => $caption,
        ]);
    } else {
        // A page may carry a 'video' => [path, url] beside its still (see
        // ig_attach_animations()). The animation is an upgrade, never a
        // requirement: if building the carousel with videos fails for any
        // reason, it is rebuilt from the stills alone. This retry covers
        // only container *creation*, which publishes nothing; the one
        // media_publish call below is never repeated, so a fallback can't
        // double-post.
        $hasVideo = false;
        foreach ($pages as $page) {
            if (!empty($page['video'])) $hasVideo = true;
        }
        try {
            $container_id = ig_carousel_container($base, $ig, $pages, $caption, true);
        } catch (Throwable $e) {
            if (!$hasVideo) throw $e;
            error_log('ig: carousel with video failed (' . $e->getMessage() . '), retrying with stills only');
            $container_id = ig_carousel_container($base, $ig, $pages, $caption, false);
        }
    }

    $publish = ig_graph_call("$base/$ig/media_publish", [
        'creation_id'  => $container_id,
        'access_token' => IG_ACCESS_TOKEN,
    ], 'POST');

    if (empty($publish['id'])) {
        throw new RuntimeException('IG publish failed: ' . json_encode($publish));
    }

    return $publish['id'];
}
