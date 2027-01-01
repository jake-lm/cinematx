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

/**
 * The tags texts, Instagram, Discord and the rest read to draw a link's preview. A page
 * that writes some of its own in $ctx_meta (a screening with a poster, say) keeps those,
 * and gets the site's for whatever it left out. $share: 'title', 'text', 'url'.
 *
 * The <title> is never used, so nothing private can slip out through it: a profile
 * previews as Cinema Texas. The picture is the front page, retaken each morning by
 * bin/share-picture.php; until it has run, the one in img/share/.
 */
function ctx_share_tags(array $share, $meta = '') {
    $tags = [
        'og:site_name'   => 'Cinema Texas',
        'og:type'        => 'website',
        'og:url'         => isset($share['url']) ? ctx_url($share['url']) : null,
        'og:title'       => $share['title'] ?? 'Cinema Texas',
        'og:description' => $share['text'] ?? 'What’s playing in Austin, who’s showing it, and where to go to make your own.',
    ];
    if (strpos($meta, '"og:image"') === false) {
        $pic = '/uploads/share/front-page.jpg';
        if (!is_file(dirname(__DIR__) . $pic)) $pic = '/img/share/front-page.jpg';
        // The date on the end makes each morning's a new address, so apps don't reuse the last one.
        $tags += ['og:image' => ctx_url($pic) . '?v=' . @filemtime(dirname(__DIR__) . $pic), 'og:image:width' => 1200, 'og:image:height' => 630,
                  'og:image:alt' => 'The front page of Cinema Texas'];
    }
    $out = strpos($meta, 'name="description"') === false ? '<meta name="description" content="' . ctx_e($tags['og:description']) . "\" />\n" : '';
    foreach ($tags as $k => $v) {
        if ($v !== null && strpos($meta, '"' . $k . '"') === false) $out .= '<meta property="' . $k . '" content="' . ctx_e($v) . "\" />\n";
    }
    return $out . '<meta name="twitter:card" content="summary_large_image" />';
}

/** Canonical post URL. Mirrors the rewrite rule in router.php / .htaccess. */
function ctx_post_url($id, $title) {
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', mb_strtolower((string)$title)), '-');
    return '/posts/' . $slug . '-' . (int)$id;
}

/**
 * A member's profile: /users/jakemartinez-22. Only the number finds them (.htaccess, router.php),
 * so a link still works after they change their name; profile.php then puts the address right.
 */
function ctx_member_url($id, $name, $query = '') {
    $plain = preg_replace('/&([a-z]{1,2})(?:acute|breve|caron|cedil|circ|dot|grave|lig|macr|ogon|ring|slash|strok|tilde|uml);/i', '$1', htmlentities((string)$name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $slug  = preg_replace(['/&[^;]+;/', '/[^a-z0-9]+/'], '', strtolower($plain));
    return '/users/' . ($slug === '' ? 'member' : $slug) . '-' . (int)$id . ($query === '' ? '' : '?' . $query);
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
 * Every film on The List with its showings, in ctx_keep()'s short keys:
 * k, n, f title, i poster, v venue, u link, s showings of [time, location, and then
 * only where they differ from the film's, venue, link, title]. Kept for five minutes.
 */
function ctx_listed($conn, $now) {
    $file = dirname(__DIR__) . '/list/cache_showings.json';
    if (is_file($file) && filemtime($file) > $now - 300 && ($had = json_decode((string)file_get_contents($file), true))) return $had;
    $films = [];
    foreach (ctx_enrich(fetch_all_screenings($conn, $now, $now + CTX_LOOKAHEAD_DAYS * 86400)) as $f) {
        [$k, $n] = ctx_film_key($f);
        $films[$k] = $films[$k] ?? ['k' => $k, 'n' => $n, 'f' => $f['display_title'], 'i' => $f['poster'] ?? null, 'v' => $f['venue'], 'u' => $f['url'] ?? null, 's' => []];
        $at  = $films[$k];
        $row = [(int)$f['timestamp'], (string)($f['location'] ?? ''),
                $f['venue'] === $at['v'] ? null : $f['venue'], ($f['url'] ?? null) === $at['u'] ? null : $f['url'],
                $f['display_title'] === $at['f'] ? null : $f['display_title']];
        while (end($row) === null) array_pop($row);
        $films[$k]['s'][] = $row;
    }
    $films = array_values($films);
    $tmp   = $file . '.' . getmypid();
    if (@file_put_contents($tmp, json_encode($films, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) !== false) @rename($tmp, $file);
    return $films;
}

/**
 * Saved films split into [playing, the rest]. One that's playing is [saved film, its
 * ctx_listed() row, showings of [t, day, time, place, url]], soonest first. A film is
 * the same film by the rule in ctx_film_key(), as initSaved() has it.
 */
function ctx_saved_now(array $saved, array $listed, $now) {
    $soon = $rest = [];
    foreach ($saved as $x) {
        $row = null; $shows = [];
        foreach ($listed as $d) {
            if ($d['k'] !== $x['k'] && !($d['n'] === $x['n'] && ($d['k'][0] === 't' && $d['k'][1] === ':' || strpos($x['k'], 't:') === 0))) continue;
            $row = $row ?? $d;
            foreach ($d['s'] as $s) {
                if ($s[0] <= $now) continue;
                $day     = date('Y-m-d', $s[0]);
                $venue   = $s[2] ?? $d['v'];
                $shows[] = ['t' => $s[0], 'time' => str_replace(':00', '', date('g:ia', $s[0])), 'url' => $s[3] ?? $d['u'],
                            'day' => $day === date('Y-m-d', $now) ? 'Today' : ($day === date('Y-m-d', strtotime('tomorrow', $now)) ? 'Tomorrow' : date('D, M j', $s[0])),
                            'place' => $s[1] !== '' && $venue === 'Alamo Drafthouse' ? 'Alamo ' . $s[1] : ctx_venue_short($venue)];
            }
        }
        if (!$shows) { $rest[] = $x; continue; }
        usort($shows, fn($a, $b) => $a['t'] <=> $b['t']);
        $soon[] = [$x, $row, $shows];
    }
    usort($soon, fn($a, $b) => $a[2][0]['t'] <=> $b[2][0]['t']);
    return [$soon, $rest];
}

/**
 * Pictures people send. Redrawn rather than stored, so what's saved is a picture and
 * nothing else (a photo's location goes with the rest), under a name nobody could
 * guess. Both return [filename in uploads/$dir, null] or [null, what went wrong].
 */
function ctx_take_picture(array $up, $dir, $w, $h, $word) {
    if (in_array($up['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $up['size'] > 8 * 1024 * 1024) return [null, "That $word is too big. Try a smaller one."];
    if ($up['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($up['tmp_name'])) return [null, "That $word didn’t work. Try a JPG or PNG."];
    return ctx_keep_picture(file_get_contents($up['tmp_name']), $dir, $w, $h, $word);
}
function ctx_keep_picture($raw, $dir, $w, $h, $word = 'picture') {
    $size = @getimagesizefromstring($raw);
    if (!$size || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) return [null, "That $word didn’t work. Try a JPG or PNG."];
    if ($size[0] * $size[1] > 25e6) return [null, "That $word is too big. Try a smaller one."];      // before it's unpacked into memory
    ini_set('memory_limit', '256M');
    if (!$in = @imagecreatefromstring($raw)) return [null, "That $word didn’t work. Try a JPG or PNG."];
    $k   = min(1, $w / $size[0], $h / $size[1]);
    $out = imagecreatetruecolor(max(1, (int)round($size[0] * $k)), max(1, (int)round($size[1] * $k)));
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $in, 0, 0, 0, 0, imagesx($out), imagesy($out), $size[0], $size[1]);
    $to = dirname(__DIR__) . "/uploads/$dir";
    if (!is_dir($to)) @mkdir($to, 0775, true);
    $file = bin2hex(random_bytes(12)) . '.jpg';
    return @imagejpeg($out, "$to/$file", 86) ? [$file, null] : [null, "That $word didn’t save. Try again, or send it without."];
}

/** A member's website if it's safe to link to: http or https, never javascript: and such. */
function ctx_site($url) { return preg_match('#^https?://#i', (string)$url) ? $url : null; }

/**
 * The front page's member of the day. Random, but fair: everyone is shuffled
 * into an order, each gets a day, and then it's shuffled again. Only members
 * who've linked Letterboxd are in it, since that's what the card shows, and not in
 * their first week: anyone can sign up, and this is public.
 */
function ctx_featured_member($conn, $now) {
    $all = $conn->query("SELECT id, name, photo, lb, faves, website, sign_date FROM `users`
                         WHERE active = 1 AND TRIM(name) <> '' AND lb <> '' AND COALESCE(sign_date, 0) < " . ((int)$now - 7 * 86400) . " ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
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
function ctx_star_films(array $lb, $latest = 3, $say = true) {
    $e = 'ctx_e'; $out = '';
    if ($fav = array_slice($lb['favorites'] ?? [], 0, 4)) {
        $out .= ($say ? '<p class="star__k">Favorites</p>' : '') . '<div class="lb__faves">';
        foreach ($fav as $f) {
            $out .= '<a class="lb__fave" href="' . $e($f['link']) . '" target="_blank" rel="noopener" title="' . $e($f['title']) . '">'
                  . (!empty($f['poster']) ? '<img src="' . $e($f['poster']) . '" alt="' . $e($f['title']) . '" loading="lazy" />' : '<span class="lb__blank">' . $e($f['title']) . '</span>') . '</a>';
        }
        $out .= '</div>';
    }
    if ($seen = array_slice($lb['recent'] ?? [], 0, $latest)) {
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
 *   gated     — signed in and named, but active = 0: they haven't followed the link
 *               we emailed yet, or an admin has turned them off (confirmed is set)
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

/** The checkboxes for everything someone is, at sign-up and on their profile. At least one, held to by initRoles(). */
function ctx_role_boxes(array $picked) {
    global $roles;
    $all = [];
    foreach ($roles as $top => $subs) $all = array_merge($all, [$top], (array)$subs);
    $out = '<fieldset class="roles" data-roles><legend class="field__label">You are&hellip; <span class="roles__hint">Tick all that apply</span></legend><div class="roles__in">';
    foreach ($all as $x) $out .= '<label class="roles__one"><input type="checkbox" name="roles[]" value="' . ctx_e($x) . '"' . (in_array($x, $picked, true) ? ' checked' : '') . ' /><span>' . ctx_e($x) . '</span></label>';
    return $out . '</div></fieldset>';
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
