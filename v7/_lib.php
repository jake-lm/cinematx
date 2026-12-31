<?php
// ═══════════════════════════════════════════════════════════════════════════
//  v7 — shared bootstrap and data access
//
//  Every v7 page requires this first. It owns the database connection, the
//  escaping helper, and one function per content pillar, so the queries stop
//  being copy-pasted into each page the way they were across the five
//  reference builds.
// ═══════════════════════════════════════════════════════════════════════════

if (!defined('CTX_LIB')) {
define('CTX_LIB', 1);

require_once dirname(__DIR__) . '/session_boot.php';
ctx_session_start();

require_once dirname(__DIR__) . '/database.php';
require_once dirname(__DIR__) . '/roles.php';
require_once dirname(__DIR__) . '/list/fetch_screenings.php';
require_once dirname(__DIR__) . '/list/scraper_letterboxd.php';
require_once __DIR__ . '/screenings.php';
require_once __DIR__ . '/visits.php';

$CTX_NOW    = time();
$CTX_SIGNED = isset($_SESSION['username']);

// Where "home" points. Flipped from /v7/ to / at the Phase 1 cutover — the
// root now serves the v7 front page. Kept as a constant because the partials
// are still under /v7/ until the conversion finishes and that directory is
// flattened into the project root.
define('CTX_HOME', '/');

// Counted here so it happens once per page, never for an asset — CSS, JS and
// images do not run PHP. /_admin is skipped because that is only ever us.
if (strpos($_SERVER['REQUEST_URI'] ?? '', '/_admin') !== 0) ctx_visit();

/** Escape for HTML. Every page uses this rather than rolling its own. */
function ctx_e($s) { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }

// Anything that leaves the page needs an absolute URL, and until now nothing
// knew one: the share buttons carried a hardcoded https://cinematx.com — a
// domain that is not ours — and every og:image was a root-relative path, which
// no link-preview scraper will resolve. Overridable from config.php so a
// domain change is one line rather than a hunt.
if (!defined('CTX_SITE_URL')) define('CTX_SITE_URL', 'https://cinematx.net');

/** Absolute URL for a site-root-relative path. */
function ctx_url($path = '/') {
    return rtrim(CTX_SITE_URL, '/') . '/' . ltrim((string)$path, '/');
}

/** Canonical post URL. Mirrors the rewrite rule in router.php / .htaccess. */
function ctx_post_url($id, $title) {
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', mb_strtolower((string)$title)), '-');
    return '/posts/' . $slug . '-' . (int)$id;
}

/**
 * A post's images, in slot order, each with whatever credit belongs to it.
 * Slots are independent — an author can fill 1 and 3 and leave 2 empty — so
 * this compacts them rather than leaving gaps a caller would have to check
 * `!empty()` around a second time.
 */
function ctx_post_images(array $post) {
    $out = [];
    foreach ([['image', 'photo_cred'], ['image2', 'photo_cred2'], ['image3', 'photo_cred3']] as [$ik, $ck]) {
        if (!empty($post[$ik])) $out[] = ['file' => $post[$ik], 'cred' => $post[$ck] ?? null];
    }
    return $out;
}

/** Blank-line-separated blocks — the paragraph unit inline images are spaced against. */
function ctx_post_paragraphs($content) {
    $content = trim((string)$content);
    if ($content === '') return [];
    return array_values(array_filter(array_map('trim', preg_split('/\n\s*\n+/', $content))));
}

/**
 * Which paragraph each image follows, evenly spread rather than piled at the
 * top or bottom. Six paragraphs and three images means one every two; nine
 * and three means one every three — the interval is paragraphs divided by
 * images, and an image lands after every interval-th paragraph.
 *
 * Returns one 1-based paragraph number per image, in image order. A shorter
 * article than it has images clamps every position to the last paragraph
 * rather than pointing past the end.
 */
function ctx_post_image_positions($paragraph_count, $image_count) {
    if ($image_count <= 0 || $paragraph_count <= 0) return [];
    $interval = max(1, (int)floor($paragraph_count / $image_count));
    $positions = [];
    for ($i = 1; $i <= $image_count; $i++) $positions[] = min($i * $interval, $paragraph_count);
    return $positions;
}

// ── The signed-in member ───────────────────────────────────────────────────

function ctx_me($conn) {
    static $me = false;                       // false = not yet looked up
    if ($me !== false) return $me;
    if (!isset($_SESSION['username'])) return $me = null;
    $q = $conn->prepare("SELECT * FROM `users` WHERE `email` = :e LIMIT 1");
    $q->execute([':e' => $_SESSION['username']]);
    return $me = ($q->fetch(PDO::FETCH_ASSOC) ?: null);
}

/**
 * What a member has saved, newest first, in the short keys initSaved() uses: k and n
 * from ctx_film_key(), f title, i poster, a added, e last showing known of, b when it
 * was last seen playing again. Null if the table isn't there (bin/setup-saved.php).
 */
function ctx_saved_films($conn, $uid) {
    try {
        $q = $conn->prepare("SELECT k, n, title AS f, poster AS i, added AS a, ends AS e, back AS b FROM `saved_films` WHERE uid = ? ORDER BY added DESC, k");
        $q->execute([(int)$uid]);
    } catch (PDOException $x) {
        error_log('Saved films: ' . $x->getMessage());
        return null;
    }
    return array_map(fn($r) => ['a' => (int)$r['a'], 'e' => (int)$r['e'], 'b' => (int)$r['b']] + $r, $q->fetchAll(PDO::FETCH_ASSOC));
}

/**
 * The front page's member of the day. Random, but fair: everyone is shuffled
 * into an order, each gets a day, and then it's shuffled again. Only members
 * who've linked Letterboxd are in it, since that's what the card shows.
 */
function ctx_featured_member($conn, $now) {
    $all = $conn->query("SELECT id, name, photo, lb, website, sign_date FROM `users`
                         WHERE active = 1 AND TRIM(name) <> '' AND lb <> '' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    if (!$all) return null;
    $day   = intdiv(strtotime(date('Y-m-d', $now) . ' UTC'), 86400);
    $round = intdiv($day, count($all));
    if (count($all) < 3) return $all[$day % count($all)];
    $deal = function ($round) use ($all) {
        usort($all, fn($a, $b) => strcmp(md5($round . '-' . $a['id']), md5($round . '-' . $b['id'])));
        return $all;
    };
    $order = $deal($round);
    if ($order[0] === $deal($round - 1)[count($all) - 1]) [$order[0], $order[1]] = [$order[1], $order[0]];   // never two days running
    return $order[$day % count($all)];
}

/** Their favourites and latest films, as HTML. Empty if there's neither. */
function ctx_star_films(array $lb) {
    $e = 'ctx_e'; $out = '';
    if ($fav = array_slice($lb['favorites'] ?? [], 0, 4)) {
        $out .= '<p class="star__k">Favorites</p><div class="lb__faves">';
        foreach ($fav as $f) {
            $out .= '<a class="lb__fave" href="' . $e($f['link']) . '" target="_blank" rel="noopener" title="' . $e($f['title']) . '">'
                  . (!empty($f['poster']) ? '<img src="' . $e($f['poster']) . '" alt="' . $e($f['title']) . '" loading="lazy" />' : '<span class="lb__blank">' . $e($f['title']) . '</span>') . '</a>';
        }
        $out .= '</div>';
    }
    if ($seen = array_slice($lb['recent'] ?? [], 0, 3)) {
        $out .= '<p class="star__k">Lately</p>';
        foreach ($seen as $f) {
            $out .= '<a class="lb__row" href="' . $e($f['link']) . '" target="_blank" rel="noopener"><span class="lb__title">' . $e($f['title'])
                  . (!empty($f['year']) ? ' <span class="lb__year">' . $e($f['year']) . '</span>' : '') . '</span>'
                  . (!empty($f['watched_date']) ? '<span class="star__day">' . date('M j', strtotime($f['watched_date'])) . '</span>' : '') . '</a>';
        }
    }
    return $out;
}

/**
 * Where a submitted screening stands: events.active, as [words, badge class].
 * Members' and visitors' go to 2, then 1 (or 3); an admin's go straight to 1. Only 1 is public.
 * dashboard.js has the same words, for rows it redraws.
 */
function ctx_event_status($active) {
    return [
        0 => ['draft', 'status-draft'],
        1 => ['live', 'status-live'],
        2 => ['waiting for approval', 'status-prep'],
        3 => ['not approved', 'status-draft'],
    ][(int)$active] ?? ['draft', 'status-draft'];
}

/**
 * Which state a visitor is in. The front page has to branch four ways, not
 * two — a fact the earlier reference builds missed entirely.
 *   guest     — not signed in
 *   onboard   — signed in, but no name or role yet
 *   gated     — signed in and named, but active = 0 (needs an access code)
 *   member    — full access
 */
function ctx_state($conn) {
    if (!isset($_SESSION['username'])) return 'guest';
    $me = ctx_me($conn);
    if (!$me) return 'guest';
    $noName = trim((string)($me['name'] ?? '')) === '';
    $noRole = empty(ctx_user_roles($conn, $me['id']));
    if ($noName || $noRole)      return 'onboard';
    if ((int)($me['active']) === 0) return 'gated';
    return 'member';
}

// ctx_user_roles(), ctx_roles_grouped() and ctx_save_user_roles() live in
// roles.php, not here — dashboard/signup.php writes roles without loading
// the rest of this bootstrap (fetch_screenings.php, visits.php and its
// counting), so the taxonomy and its helpers need to be reachable on their
// own. roles.php is already required above, so they're in scope regardless.

// ── 01 · The List ──────────────────────────────────────────────────────────
// ctx_day_films() and ctx_day_section() (v7/screenings.php) are what the
// front page's own List module runs on now — one calendar day at a time,
// starting with today and loaded further by list/day.php's "Load another day".
// This used to be ctx_tonight(): a fixed 48-hour window merging today and
// tomorrow into one flat list, before that. Retired along with it.

/** Screening counts keyed by venue slug, for the filter chips. */
function ctx_venue_counts(array $films) {
    $c = [];
    foreach ($films as $f) {
        $k = ctx_slug($f['venue'] ?? '');
        $c[$k] = ($c[$k] ?? 0) + 1;
    }
    return $c;
}

// ── 03 · The Theatre ───────────────────────────────────────────────────────

/**
 * What is on screen now, or next. `notes` joins films.id — the internal
 * library, not the scraped listings — so the programmer's note belongs here.
 */
function ctx_theatre($conn, $now, $theatre = 1) {
    $t = (int)$theatre;
    $q = $conn->prepare("SELECT * FROM `showtimes`
        WHERE `showtime` < :n1 AND `endtime` > :n2 AND `theatre` = $t LIMIT 1");
    $q->execute([':n1' => $now, ':n2' => $now]);
    $playing = $q->fetch(PDO::FETCH_ASSOC);

    $slot = $playing;
    if (!$slot) {
        $q = $conn->prepare("SELECT * FROM `showtimes`
            WHERE `showtime` > :n AND `theatre` = $t ORDER BY `showtime` ASC LIMIT 1");
        $q->execute([':n' => $now]);
        $slot = $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $film = null;
    if ($slot) {
        $q = $conn->prepare("SELECT * FROM `films` WHERE `id` = :i LIMIT 1");
        $q->execute([':i' => (int)$slot['f_id']]);
        $film = $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $note = null;
    if ($film) {
        $q = $conn->prepare("SELECT * FROM `notes` WHERE `f_id` = :i ORDER BY `stamp` DESC LIMIT 1");
        $q->execute([':i' => (int)$film['id']]);
        $note = $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    return [
        'slot'    => $slot,
        'film'    => $film,
        'note'    => $note,
        'is_live' => (bool)$playing,
        'show_ts' => $slot ? (int)$slot['showtime'] : 0,
    ];
}

// ── 02 · The Journal ───────────────────────────────────────────────────────

function ctx_journal($conn, $more = 4) {
    $q = $conn->prepare("SELECT p.*, u.name AS author_name
        FROM posts p LEFT JOIN users u ON p.uid = u.id
        WHERE p.active = 1 AND p.featured = 1 AND p.type IN ('review','essay')
        ORDER BY p.stamp DESC LIMIT 1");
    $q->execute();
    $lead = $q->fetch(PDO::FETCH_ASSOC) ?: null;

    $sql = "SELECT p.id, p.uid, p.title, p.type, p.stamp, p.edited, u.name AS author_name
            FROM posts p LEFT JOIN users u ON p.uid = u.id
            WHERE p.active = 1 AND p.type IN ('review','essay')"
         . ($lead ? " AND p.id != " . (int)$lead['id'] : "")
         . " ORDER BY COALESCE(p.edited, p.stamp) DESC LIMIT " . (int)$more;
    $q = $conn->prepare($sql);
    $q->execute();

    return ['lead' => $lead, 'items' => $q->fetchAll(PDO::FETCH_ASSOC)];
}

// ── 04 · The Directory ─────────────────────────────────────────────────────

function ctx_members($conn, $limit = 7) {
    $q = $conn->prepare("SELECT id, name, photo FROM `users`
        WHERE `active` = 1 AND `name` != '' ORDER BY `id` DESC LIMIT " . (int)$limit);
    $q->execute();
    $members = $q->fetchAll(PDO::FETCH_ASSOC);
    // A handful of rows — a query per member here is simpler than a JOIN this
    // preview would otherwise have to de-duplicate, and correct either way.
    foreach ($members as &$m) $m['roles'] = ctx_user_roles($conn, $m['id']);
    unset($m);
    return [
        'members' => $members,
        'count'   => (int)$conn->query("SELECT count(*) FROM `users` WHERE `active` = 1 AND `name` != ''")->fetchColumn(),
    ];
}

} // CTX_LIB
