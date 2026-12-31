<?php
// ═══════════════════════════════════════════════════════════════════════════
//  v7 — screening enrichment
//
//  Venue listings arrive with the series name and assorted annotations baked
//  into the title, which is why four of thirty-seven screenings had no poster:
//
//     Discovery Zone: MIRACLE MILE
//     PHAT GIRLZ (20th Anniversary)
//     I AM BECAUSE WE ARE (Short Film Program)
//     TENDER MERCIES ft. "Welcome to Dollar Country" presented with…
//
//  Pulling those apart fixes the poster lookup AND recovers the series as
//  real metadata, which is a browsing axis worth having.
//
//  Cleaning is only ever used as a FALLBACK — the raw title is tried first,
//  so a film genuinely called "Something: Something" is never mangled.
// ═══════════════════════════════════════════════════════════════════════════

// Phrases venues use to bolt extra billing onto a title. "THE CABINET OF DR.
// CALIGARI with live score by David DiDonato" found TMDB nothing until this
// one was added — a real, easily findable film with no poster because the
// billing (not a re-release or a presenter credit) was still attached.
// "+" joins the same way at We Luv Video — "Scary Movie (1991) + Live
// Q&A" — a bare delimiter rather than a word, so it's its own alternative
// rather than tucked into the others.
const CTX_CONNECTIVES = '/\s+(?:ft\.|feat\.|featuring|presented\s+with|presented\s+by|in\s+person|with\s+director|with\s+live\s+score|w\/|\+)\s+.*$/i';

// Re-release billing: "… 55th Anniversary", "… 20th Anniversary - Studio
// Ghibli Fest 2026". Distributors put the occasion in the title and TMDB then
// finds nothing, so Willy Wonka, Point Break and both Ghibli titles arrived
// with no poster, year or plot. The leading ordinal is required, so a film
// actually called "The Anniversary" is untouched.
const CTX_ANNIVERSARY = '/\s+\d{1,3}(?:st|nd|rd|th)\s+anniversary\b.*$/i';

// A print/restoration name after a colon — "Manhunter: The Final Cut",
// "Apocalypse Now: Redux". Shaped exactly like "Series: Title" but isn't:
// the real film is on the *left*. Cleaning "Michael Mann's Manhunter: The
// Final Cut" down to "The Final Cut" found TMDB's *other* film by that name
// (Omar Naim, 2004) — a real film, just the wrong one, since it never got
// the chance to fail and fall back to the raw title the way a genuine miss
// would have.
const CTX_EDITION_SUFFIX = '/^(?:the\s+)?(?:final|extended|theatrical|unrated|ultimate|complete|director\'?s?)\s+(?:cut|edition|version)$|^redux$/i';

// A documentary/limited series shown episode by episode — "The Yogurt
// Shop Murders: Episodes 1 and 2", a second screening the same week
// titled "…: Episodes 3 and 4". Shaped exactly like "Title: Cut" (real
// title on the left), not "Series: Title" (real title on the right) —
// grouped with CTX_EDITION_SUFFIX below rather than treated as a series
// prefix to strip, which would search "Episodes 1 and 2" and find
// nothing. Unlike an edition cut, which episode range is actually running
// stays worth keeping in what's shown — see ctx_enrich()'s own check
// against this same pattern.
const CTX_EPISODE_SUFFIX = '/^episodes?\s+\d+(?:\s*(?:&|,|and)\s*\d+)*$/i';

// A director's own attribution baked into the title — "Michael Mann's
// Manhunter", "Tim Burton's Corpse Bride". TMDB's title search does not do
// this fuzzy a match (searching the full "Michael Mann's Manhunter" finds
// nothing at all), so this has to come off before the search, same as the
// billing/anniversary text above.
const CTX_DIRECTOR_PREFIX = '/^([A-Z][\w.]*(?:\s+[A-Z][\w.]*){0,2})\'s\s+/u';

// A subtitled/dubbed aside, wherever it sits — "Akira (Subtitled) in 4K"
// isn't anchored to the end of the title the way the generic trailing-
// paren strip below already expects (it's followed by the exhibition
// format, "in 4K"), so it needs its own pass first. Needed here, not just
// list/tmdb.php's own TMDB_LANGUAGE: that one only ever touches the TMDB
// search query, never the title ctx_clean_title() hands back — and
// forecast_match_transcript_films() (list/forecast.php) matches a host's
// actual words against exactly that returned title. A host says "Akira,"
// never "Akira (Subtitled) in 4K".
const CTX_LANGUAGE_TAG = '/\s*\((?:subtitled|dubbed|subs?|english\s+dub(?:bed)?)\)/i';

// The exhibition format left dangling once CTX_LANGUAGE_TAG runs — same
// idea as TMDB_FORMATS, needed here for the same reason as above.
const CTX_FORMAT_TAG = '/\s+(?:in|on)?\s*(?:3-?D|IMAX|4K(?:\s+restorations?)?|70\s?mm|35\s?mm|16\s?mm|DCP)\s*$/i';

// A marathon/round-the-clock screening — Hyperreal's own event name for
// these bolts the format onto the film title ("IT ENDS Endless Screening
// presented by NEON"), so TMDB naturally found nothing for "IT ENDS
// Endless Screening". The marathon format is real information worth
// keeping, not just discarding — see ctx_billing() below, which captures
// the same phrase verbatim rather than this constant just deleting it.
const CTX_MARATHON_SCREENING = '/\s+(?:\d{1,3}[\s-]?hours?|endless)\s+(?:screening|marathon)\b.*$/i';

/** The series/programme a screening belongs to, if the title carries one. */
function ctx_series($raw) {
    $raw = trim((string)$raw);
    // "Black Is Not a Genre presents SIGN O' THE TIMES", "Blood Shed Theater
    // Presents: Blood Feast (1963)" — a presenting series/collective's own
    // naming convention, with or without the colon We Luv Video's own titles
    // always use. Checked before the generic colon-split below, which would
    // otherwise match the colon form first and leave "Presents" stuck to the
    // end of the series name instead of stripping it.
    if (preg_match('/^(.{3,40}?)\s+presents:?\s+(\S.*)$/iu', $raw, $m)) {
        $series = trim($m[1]);
        if ($series !== '') return $series;
    }
    // "Discovery Zone: MIRACLE MILE" — but not "Manhunter: The Final Cut"
    // style suffixes, so require the left side to be short and the right non-empty.
    if (preg_match('/^(.{3,34}?):\s*(\S.*)$/u', $raw, $m)) {
        if (preg_match(CTX_EDITION_SUFFIX, trim($m[2]))) return null;
        $series = trim($m[1]);
        // A number-only or single-word-of-digits prefix is not a series.
        if ($series !== '' && !preg_match('/^\d+$/', $series)) return $series;
    }
    return null;
}

/**
 * A director name pulled from the title's own "X's Y" attribution, for
 * exactly the tie-break tmdb_best() already does with an AFS-supplied
 * director_hint — three different films are all just called "Manhunter",
 * and this is a free, reliable way to say which one. A false read here
 * (e.g. "America's Sweethearts" reading "America" as a director) is
 * harmless: tmdb_best() only ever uses the hint to break a tie between
 * exact-title matches, and simply finds no candidate to match against.
 */
function ctx_title_director_hint($raw) {
    if (preg_match(CTX_DIRECTOR_PREFIX, trim((string)$raw), $m)) return trim($m[1]);
    return null;
}

/** Title with series prefix and trailing annotations removed. */
function ctx_clean_title($raw) {
    $t = trim((string)$raw);
    $t = preg_replace(CTX_CONNECTIVES, '', $t);              // "… ft. X"
    $t = preg_replace(CTX_MARATHON_SCREENING, '', $t);       // "… Endless Screening presented by X"
    $t = preg_replace(CTX_ANNIVERSARY, '', $t);              // "… 35th Anniversary…"
    $t = trim(preg_replace(CTX_LANGUAGE_TAG, '', $t));       // "Akira (Subtitled) in 4K" → "Akira in 4K"
    $t = trim(preg_replace(CTX_FORMAT_TAG, '', $t));         // "Akira in 4K" → "Akira"
    $t = preg_replace('/\s*\([^)]*\)\s*$/u', '', $t);        // "… (20th Anniversary)"
    if (preg_match('/^(.{3,40}?)\s+presents:?\s+(\S.*)$/iu', $t, $m)) {
        $t = trim($m[2]);                                    // "Black Is Not a Genre presents SIGN O' THE TIMES" → right
    }
    if (preg_match('/^(.{3,34}?):\s*(\S.*)$/u', $t, $m)) {   // "Series: Title" / "Title: Cut"
        $left = trim($m[1]);
        if (preg_match(CTX_EDITION_SUFFIX, trim($m[2])) || preg_match(CTX_EPISODE_SUFFIX, trim($m[2]))) {
            $t = $left;                                       // "Manhunter: The Final Cut" → left
                                                                // "The Yogurt Shop Murders: Episodes 1 and 2" → left
        } elseif (!preg_match('/^\d+$/', $left)) {
            $t = $m[2];                                       // "Discovery Zone: MIRACLE MILE" → right
        }
    }
    $t = preg_replace(CTX_DIRECTOR_PREFIX, '', $t);           // "Michael Mann's Manhunter" → "Manhunter"
    return trim($t) !== '' ? trim($t) : trim((string)$raw);
}

/** A year mentioned parenthetically, e.g. "HIERARCHY (2025) presented by …". */
function ctx_year($raw) {
    if (preg_match('/\((19|20)\d{2}\)/', (string)$raw, $m)) return (int)substr($m[0], 1, 4);
    return null;
}

// AFS's own recurring program name — "Artist Spotlight: Ari Aster in
// Conversation with Richard Linklater" is a real, recurring AFS series, not
// a film with a colon in its title, and (unlike a real film) will never
// turn up on TMDB for ctx_series()'s own colon-prefix detection to catch —
// that one only accepts a colon prefix once the cleaned title behind it
// has already matched something real. A prefix, unlike every other billing
// pattern below (which are suffixes).
const CTX_ARTIST_SPOTLIGHT = '/^artist\s+spotlight\s*:\s*(?=\S)/i';

// The org a screening is presented with/by — its own constant so
// ctx_enrich() can strip exactly this from what it shows as the title,
// not just extract it as billing. Kept separate from CTX_CONNECTIVES
// (used only for the TMDB search string) since that one also silently
// discards ft./featuring/in-person billing this deliberately leaves alone.
const CTX_PRESENTED_SUFFIX = '/\s+presented\s+(with|by)\s+(.+)$/i';

/**
 * The kinds of bolted-on billing worth surfacing rather than just
 * discarding: AFS's own "Artist Spotlight" program, a marathon/round-the-
 * clock format, a live-score accompanist, or the org a screening is
 * presented with/by. Each pattern is checked independently — not tied to
 * whichever connective ctx_clean_title() actually cut on — so "TENDER
 * MERCIES ft. "Welcome to Dollar Country" presented with End of an Ear"
 * still surfaces "Presented with End of an Ear" even though "ft." is the
 * earlier, unrelated match that strips the title down to "TENDER MERCIES".
 *
 * Marathon format is checked before a presenter credit and wins if a title
 * has both ("IT ENDS Endless Screening presented by NEON") — the format is
 * the thing someone actually needs to know before showing up, the
 * distributor credit is much less essential. Captured verbatim from
 * whatever the venue actually printed (not hardcoded to "24-Hour") so a
 * differently-worded marathon elsewhere is represented accurately too.
 *
 * Two of these (Artist Spotlight, presented with/by) are also stripped
 * from the on-screen title by ctx_enrich(), using the same patterns —
 * they're identifying the whole event, not extra billing alongside a
 * real film title, so leaving them baked into the title too would just
 * repeat what this line already says. The other connectives (ft./
 * featuring, in person, with director, w/) stay silent strips — they're
 * either a co-billed short (already folded into the title text before
 * this point) or a Q&A appearance too minor to warrant its own line.
 */
function ctx_billing($raw) {
    $raw = trim((string)$raw);
    if (preg_match(CTX_ARTIST_SPOTLIGHT, $raw)) {
        return 'Artist Spotlight';
    }
    if (preg_match('/\b((?:\d{1,3}[\s-]?hours?|endless)\s+(?:screening|marathon))\b/i', $raw, $m)) {
        return ucwords(strtolower(trim($m[1])));
    }
    if (preg_match('/\bwith\s+live\s+score\s+by\s+(.+)$/i', $raw, $m)) {
        return 'Live score by ' . trim($m[1]);
    }
    if (preg_match('/\bwith\s+live\s+score\s*$/i', $raw)) {
        return 'Live score';
    }
    if (preg_match(CTX_PRESENTED_SUFFIX, $raw, $m)) {
        return 'Presented ' . strtolower($m[1]) . ' ' . trim($m[2]);
    }
    return null;
}

/**
 * Adds `series`, `display_title`, and — for entries the raw lookup missed —
 * a second-chance poster from the cleaned title.
 *
 * TMDB arbitrates the ambiguity. Colon-splitting alone is unsafe: "BLACK IS
 * BEAUTIFUL: THE KWAME BRATHWAITE STORY" is one film title, not a series and
 * a film. So a prefix is only accepted as a series when the raw title failed
 * to match and the cleaned one succeeded — meaning the prefix really was the
 * thing in the way. Titles TMDB already recognises are left untouched.
 */
function ctx_enrich(array $films) {
    foreach ($films as &$f) {
        $raw = (string)($f['title'] ?? '');
        $f['series']        = null;
        // A title's own billing wins; a scraper-supplied one (the Paramount's
        // "Double feature" / "35mm" tags, which never appear in the title
        // at all) is only the fallback.
        $f['billing'] = ctx_billing($raw) ?? ($f['tag_billing'] ?? null);

        // These two identify the whole event rather than describe a real
        // film alongside it, so leaving them baked into the title as well
        // would just repeat the billing line above. Checked against what
        // ctx_billing() actually decided, not re-matched independently —
        // "IT ENDS Endless Screening presented by NEON" bills as the
        // marathon format (ctx_billing() checks that one first), and
        // stripping "presented by NEON" here too, unconditionally, would
        // delete NEON's credit from the title with nothing to replace it.
        $displayTitle = $raw;
        if ($f['billing'] === 'Artist Spotlight') {
            $displayTitle = trim(preg_replace(CTX_ARTIST_SPOTLIGHT, '', $displayTitle));
        } elseif (strpos((string)$f['billing'], 'Presented ') === 0) {
            $displayTitle = trim(preg_replace(CTX_PRESENTED_SUFFIX, '', $displayTitle));
        }
        $f['display_title'] = $displayTitle;
        $f['year']          = $f['year']     ?? null;
        $f['runtime']       = $f['runtime']  ?? null;
        $f['mpa']           = $f['mpa']      ?? null;
        $f['overview']      = $f['overview'] ?? null;
        $f['genres']        = $f['genres']   ?? null;
        $f['director']      = $f['director'] ?? null;
        $f['cast']          = $f['cast']     ?? null;
        $f['wiki']          = $f['wiki']     ?? null;
        $f['location']      = $f['location'] ?? null;

        // A year printed in the listing itself is the fallback, not the
        // preference — TMDB knows the film, the venue is describing it.
        if (!$f['year']) $f['year'] = ctx_year($raw);

        if (!empty($f['poster'])) continue;              // raw matched — leave it alone
        // A curated shorts anthology never gets this fallback lookup either
        // — the exact failure it exists to fix: "I AM BECAUSE WE ARE" cleaned
        // right down to a title TMDB confidently, wrongly matched to an
        // unrelated one-minute short. A miss on its own AFS poster fetch
        // should show no poster, not a wrong one from here instead.
        if (!empty($f['no_tmdb'])) continue;
        if (!function_exists('fetch_tmdb')) continue;

        $clean = ctx_clean_title($raw);
        if ($clean === '' || strcasecmp($clean, $raw) === 0) continue;

        // AFS's own screening page (scraper_afs.php) is the preferred
        // source when it's there; the title's own "X's Y" attribution,
        // stripped out by ctx_clean_title() above, is the next fallback;
        // a handful of titles with no scraped or title-borne signal at
        // all are curated by hand — see tmdb_known_director_hint().
        $hint = $f['director_hint'] ?? ctx_title_director_hint($raw) ?? tmdb_known_director_hint($clean);
        $tmdb = fetch_tmdb($clean, ctx_year($raw), $hint);
        if (!empty($tmdb['poster'])) {
            $f['poster'] = $tmdb['poster'];
            // An edition cut drops from what's shown ("Manhunter: The
            // Final Cut" → "Manhunter") — which episodes are actually
            // running doesn't; "The Yogurt Shop Murders: Episodes 1 and
            // 2" stays exactly as scraped even once the show-level poster
            // and overview it fetched with the cleaned title land on it.
            if (preg_match('/^(.{3,34}?):\s*(\S.*)$/u', $raw, $sm) && preg_match(CTX_EPISODE_SUFFIX, trim($sm[2]))) {
                $f['display_title'] = $raw;
            } else {
                $f['display_title'] = $clean;
                $f['series']        = ctx_series($raw);      // now safe to trust
            }
            // The cleaned lookup is the one that matched, so its metadata is
            // the metadata for this film.
            foreach (['year', 'runtime', 'overview', 'genres', 'director', 'cast', 'wiki', 'wikidata', 'imdb', 'mpa'] as $k) {
                if (!empty($tmdb[$k])) $f[$k] = $tmdb[$k];
            }
        }

        // We Luv Video's own flyer and synopsis (see scraper_weluvvideo.php)
        // — checked last, after this cleaned-title attempt above, rather
        // than eagerly in fetch_screenings.php: applying it there before
        // this second chance ever ran would already have set $f['poster']
        // and made the "raw matched — leave it alone" check near the top of
        // this loop skip past a real TMDB match this cleanup step would
        // otherwise have found.
        if (empty($f['poster']) && !empty($f['weluvvideo_poster'])) {
            $f['poster']   = $f['weluvvideo_poster'];
            $f['overview'] = $f['overview'] ?: $f['weluvvideo_overview'];
        }
    }
    unset($f);

    // Last, and its own pass: both TMDB attempts above have to be settled
    // first, and the loop's early `continue`s would skip a score attached
    // inside it. See list/rt.php — null for most indie screenings, by design.
    foreach ($films as &$f) {
        [$f['rt'], $f['rt_votes']] = fetch_rt($f['wikidata'] ?? null);
        $f['imdb_score'] = !empty($f['imdb'])     ? fetch_imdb($f['imdb'])   : null;
        $f['imdb_votes'] = !empty($f['imdb'])     ? fetch_imdb_votes($f['imdb']) : 0;
    }
    unset($f);
    return $films;
}

/**
 * The quiet metadata cluster under a title: year, rating, runtime, venue.
 * Poster cards pass $mpa false: at their width it pushes the line onto two.
 * Anything TMDB had no answer for is simply absent — a listing should never
 * show a dash standing in for a fact nobody has.
 */
function ctx_bits($s, $venue = true, $mpa = true) {
    $bits = [];
    if (!empty($s['year']))    $bits[] = (string)$s['year'];
    if ($mpa && !empty($s['mpa'])) $bits[] = $s['mpa'];
    if (!empty($s['runtime'])) $bits[] = (int)$s['runtime'] . 'm';
    if (!empty($s['billing'])) $bits[] = $s['billing'];
    if ($venue && !empty($s['venue'])) {
        // Alamo runs the same film at the same minute in five cinemas, so
        // without the location two rows are indistinguishable. Only the row
        // view gets it — a poster card has no width to spare.
        $bits[] = $s['venue'] . (empty($s['location']) ? '' : ', ' . $s['location']);
    }
    return $bits;
}

// Whether a chain's screenings (see ctx_fold_venue() below) should collapse
// into one card at all — off by default. Folding earned its keep when
// Paramount's summer classics were also filling the list; with that series
// over and the schedule quieter, a plain Alamo/Fathom row usually has room
// to just show as one, and stacking becomes an opt-in for whenever the list
// gets busy again. A real cookie, not localStorage like every other
// remembered preference here (theme, rail-collapsed) — this one has to be
// known before ctx_fold_venue() ever runs, at the top of the page, not
// toggled after the fact against already-rendered markup.
function ctx_stack_pref() {
    return ($_COOKIE['ctx_stack'] ?? '') === '1';
}

/**
 * Fold one venue's screenings for a day into a single entry.
 *
 * Alamo is a five-location chain: it books the same film at the same minute in
 * several cinemas, so one Tuesday produced thirteen rows against six films
 * while Hyperreal produced one row per screening. Forcing both into the same
 * shape was the mistake — a chain's day is a schedule, not a listing.
 *
 * The rule is behavioural, not a name: any venue passed here that has $min or
 * more screenings in a day is folded. Below that a card would be a box drawn
 * around a single item, so those days stay ordinary rows — which is what
 * Friday, Saturday and Sunday look like.
 *
 * Returns the same flat list with the folded screenings replaced by one entry
 * carrying is_group, sorted back into chronological order by its earliest
 * showing so it sits where it belongs rather than pinned to the top.
 */
function ctx_fold_venue(array $films, $venue, $min = 3) {
    $tz = new DateTimeZone('America/Chicago');
    $out = [];
    $days = [];

    foreach ($films as $f) {
        if (($f['venue'] ?? '') !== $venue) { $out[] = $f; continue; }
        $days[(new DateTime('@' . $f['timestamp']))->setTimezone($tz)->format('Ymd')][] = $f;
    }

    foreach ($days as $day => $group) {
        if (count($group) < $min) { foreach ($group as $f) $out[] = $f; continue; }
        usort($group, fn($a, $b) => $a['timestamp'] <=> $b['timestamp']);

        // Within the day, one line per film, its showings gathered under it.
        $byFilm = [];
        foreach ($group as $f) {
            $k = ($f['display_title'] ?? $f['title']) . (!empty($f['first_run']) ? '|' . $f['format'] : '');
            if (!isset($byFilm[$k])) { $byFilm[$k] = $f; $byFilm[$k]['showings'] = []; }
            $byFilm[$k]['showings'][] = ['t' => $f['timestamp'], 'loc' => $f['location'] ?? ''];
        }

        // Faces for the tile, skipping films with no artwork so the stack never
        // shows a blank card. Depth follows the number of showings, not the
        // number of films — Fathom books one title into six cinemas at once, so
        // its card has a single poster and would otherwise render flat, looking
        // like an ordinary screening rather than seven of them. Where there are
        // fewer posters than showings the artwork repeats, which is what the
        // front page already does for a film running two nights.
        $art = [];
        foreach ($byFilm as $f) if (!empty($f['poster'])) $art[] = $f['poster'];

        $depth   = min(3, max(count($art), count($group)));
        $posters = [];
        for ($i = 0; $i < $depth && $art; $i++) $posters[] = $art[$i % count($art)];

        $out[] = [
            'is_group'      => true,
            'group_id'      => ctx_slug($venue) . '-' . $day,
            'venue'         => $venue,
            'location'      => null,
            'source'        => 'official',
            'timestamp'     => $group[0]['timestamp'],
            'title'         => $venue,
            'display_title' => $venue,
            'series'        => null,
            'url'           => '#',
            'films'         => array_values($byFilm),
            'n_films'       => count($byFilm),
            'n_showings'    => count($group),
            'posters'       => $posters,
            'day_label'     => (new DateTime('@' . $group[0]['timestamp']))->setTimezone($tz)->format('l j F'),
        ];
    }

    usort($out, fn($a, $b) => $a['timestamp'] <=> $b['timestamp']);
    return $out;
}

/**
 * Fold one AFS festival's screenings for a day into a single entry — the
 * exact same shape ctx_fold_venue() produces above (group_id, films,
 * n_films, n_showings, posters, day_label, and 'venue' as the headline
 * string), so every renderer that already understands a folded card
 * (ctx_fold_card(), ctx_fold_children(), ctx_group_sheet()) works
 * unmodified: none of them know or care whether "venue" names a cinema
 * chain or a festival. Only entries carrying a detected 'festival' (see
 * afs_is_festival() in scraper_afs.php) are eligible, and — unlike
 * ctx_fold_venue() above — every detected festival folds in one pass
 * rather than needing to be named, since there's no fixed list of them.
 *
 * The threshold counts distinct FILMS, not raw showings. ctx_fold_venue()
 * can use showing-count as a stand-in for film-count because a chain
 * booking the same title into five cinemas is still "five things
 * happening" in the sense that matters there. Here it would be wrong: a
 * single popular festival film shown twice in a day must not read as
 * "3 films" when it's genuinely one.
 */
function ctx_fold_festival(array $films, $min = 3) {
    $tz   = new DateTimeZone('America/Chicago');
    $out  = [];
    $days = [];

    foreach ($films as $f) {
        $festival = $f['festival'] ?? null;
        if ($festival === null) { $out[] = $f; continue; }
        $day = (new DateTime('@' . $f['timestamp']))->setTimezone($tz)->format('Ymd');
        $days[$festival . '|' . $day][] = $f;
    }

    foreach ($days as $key => $group) {
        [$festival, $day] = explode('|', $key, 2);
        usort($group, fn($a, $b) => $a['timestamp'] <=> $b['timestamp']);

        // One line per film, its showings gathered under it — built before
        // the threshold check, since the threshold is about films, not rows.
        $byFilm = [];
        foreach ($group as $f) {
            $k = $f['display_title'] ?? $f['title'];
            if (!isset($byFilm[$k])) { $byFilm[$k] = $f; $byFilm[$k]['showings'] = []; }
            $byFilm[$k]['showings'][] = ['t' => $f['timestamp'], 'loc' => $f['location'] ?? ''];
        }

        if (count($byFilm) < $min) { foreach ($group as $f) $out[] = $f; continue; }

        $art = [];
        foreach ($byFilm as $f) if (!empty($f['poster'])) $art[] = $f['poster'];

        $depth   = min(3, max(count($art), count($group)));
        $posters = [];
        for ($i = 0; $i < $depth && $art; $i++) $posters[] = $art[$i % count($art)];

        $out[] = [
            'is_group'      => true,
            'group_id'      => ctx_slug($festival) . '-' . $day,
            'venue'         => $festival,
            'location'      => null,
            'source'        => 'official',
            'timestamp'     => $group[0]['timestamp'],
            'title'         => $festival,
            'display_title' => $festival,
            'series'        => null,
            // Carried through so ctx_fold_card() can tell this apart from an
            // ordinary Alamo/Fathom venue fold and give it the same banner
            // an unfolded festival card gets — otherwise a stack of festival
            // films looks exactly like a stack of a chain's schedule.
            'festival'      => $festival,
            'url'           => '#',
            'films'         => array_values($byFilm),
            'n_films'       => count($byFilm),
            'n_showings'    => count($group),
            'posters'       => $posters,
            'day_label'     => (new DateTime('@' . $group[0]['timestamp']))->setTimezone($tz)->format('l j F'),
        ];
    }

    usort($out, fn($a, $b) => $a['timestamp'] <=> $b['timestamp']);
    return $out;
}

/**
 * A few of the titles inside a folded card: "Rashomon, Arco, Casualties of War
 * + 3 more". Naming them beats counting them — "6 films" tells you the size of
 * the thing, not whether you want it.
 */
function ctx_fold_titles(array $films, $show = 3) {
    $names = [];
    foreach ($films as $f) $names[] = $f['display_title'] ?? $f['title'];
    $head = array_slice($names, 0, $show);
    $rest = count($names) - count($head);
    return implode(', ', $head) . ($rest > 0 ? ' + ' . $rest . ' more' : '');
}

/** The showings of one film inside a folded card: "10:45am Lakeline · 4:10pm Mueller". */
function ctx_showings_label(array $showings) {
    $parts = [];
    foreach ($showings as $s) {
        $parts[] = date('g:ia', $s['t']) . ($s['loc'] !== '' ? ' ' . $s['loc'] : '');
    }
    return implode(' · ', $parts);
}

/**
 * The panel a folded card opens. Markup only — the sheet, scrim, Escape and
 * click-outside behaviour already exist for the account popup, and
 * initOverlays() resolves data-open="x" to #sheet-x, so this needs no
 * JavaScript of its own.
 */
function ctx_group_sheet(array $e) {
    $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    ob_start(); ?>
<aside class="sheet sheet--side" id="sheet-<?php echo $h($e['group_id']); ?>">
  <div class="sheet__head">
    <span class="sheet__title"><?php echo $h($e['venue']); ?></span>
    <button class="ibtn sheet__x" data-close title="Close"><i class="fa-solid fa-xmark"></i></button>
  </div>
  <div class="sheet__body">
    <div class="fold__when"><?php echo $h($e['day_label']); ?></div>
    <div class="fold__count"><?php echo (int)$e['n_films']; ?> film<?php echo $e['n_films'] === 1 ? '' : 's'; ?>
      &middot; <?php echo (int)$e['n_showings']; ?> showing<?php echo $e['n_showings'] === 1 ? '' : 's'; ?></div>

    <?php foreach ($e['films'] as $f): ?>
    <div class="cell cell--fold">
    <a class="fold__film" href="<?php echo $h($f['url'] ?: '#'); ?>" target="_blank" rel="noopener">
      <span class="fold__art">
        <?php if (!empty($f['poster'])): ?><img src="<?php echo $h($f['poster']); ?>" alt="" loading="lazy" /><?php endif; ?>
      </span>
      <span class="fold__meta">
        <span class="fold__title"><?php echo $h($f['display_title'] ?? $f['title']); ?></span>
        <?php $bits = ctx_bits($f, false); if ($bits): ?>
        <span class="fold__bits"><?php echo $h(implode(' · ', $bits)); ?></span>
        <?php endif; ?>
        <span class="fold__times"><?php echo $h(ctx_showings_label($f['showings'])); ?></span>
      </span>
    </a><?php echo ctx_keep($f); ?>
    </div>
    <?php endforeach; ?>
  </div>
</aside>
<?php return ob_get_clean();
}

/**
 * The card a folded venue-day renders as, in either view. Shared by /list/ and
 * the front page so the two cannot drift — the tile and the row are only
 * different triggers for the same panel.
 */
function ctx_fold_card($s, $view) {
    $e     = 'ctx_e';
    $label = $s['n_films'] . ' film' . ($s['n_films'] === 1 ? '' : 's');
    $sub   = $s['n_showings'] . ' showing' . ($s['n_showings'] === 1 ? '' : 's');
    // data-fold marks the collapsed card; its children carry data-unfold with
    // the same value. Narrowing to this venue swaps which of the two is shown —
    // once you have asked for Alamo, a card whose headline is "Alamo" tells you
    // nothing you did not just say.
    $attrs = 'data-venue="' . $e(ctx_slug($s['venue'])) . '" data-source="venue"'
           . ' data-count="' . (int)$s['n_showings'] . '"'
           . ' data-fold="' . $e(ctx_slug($s['venue'])) . '"'
           . ' data-open="' . $e($s['group_id']) . '"';

    if ($view === 'grid') { ?>
      <a class="shot shot--fold" <?php echo $attrs; ?> href="#">
        <span class="shot__art fold__stack">
          <?php // Same banner an unfolded festival card gets — without it,
                // a stack of festival films looks exactly like a stack of a
                // chain's schedule until you read the small text below. ?>
          <?php if (!empty($s['festival'])): ?><span class="shot__festival"><?php echo $e($s['festival']); ?></span><?php endif; ?>
          <?php // Two or three faces, back to front, so the offset reads as a
                // pile of films rather than one card with a heavy border. ?>
          <?php foreach (array_reverse($s['posters']) as $i => $p): ?>
          <img class="fold__face fold__face--<?php echo count($s['posters']) - $i; ?>" src="<?php echo $e($p); ?>" alt="" />
          <?php endforeach; ?>
          <span class="shot__time"><span class="shot__t"><?php echo $e($label); ?></span></span>
        </span>
        <span class="shot__title"><?php echo $e(ctx_venue_short($s['venue'])); ?><span class="shot__series"><?php echo $e($sub); ?></span></span>
        <span class="shot__venue"><?php echo date('D j M', $s['timestamp']); ?> &middot; tap for times</span>
      </a>
    <?php } else { ?>
      <a class="line line--fold" <?php echo $attrs; ?> href="#">
        <span class="line__time"><?php echo date('g:ia', $s['timestamp']); ?></span>
        <span>
          <span class="line__title">
            <?php if (!empty($s['festival'])): ?><i class="fa-solid fa-clapperboard line__festival-icon" title="Film festival"></i><?php endif; ?>
            <?php echo $e($s['venue']); ?><span class="line__series"><?php echo $e($label); ?></span>
          </span>
          <span class="line__sub"><?php echo $e(ctx_fold_titles($s['films'])); ?></span>
        </span>
        <span class="line__venue"><?php echo date('D', $s['timestamp']); ?></span>
      </a>
    <?php }
}

/**
 * What a folded card becomes when its venue is the one being filtered to: one
 * entry per film for that day, carrying all of its times and cinemas. Rendered
 * alongside the collapsed card and hidden until needed, so the swap is a class
 * toggle rather than a fetch.
 *
 * Per film rather than per showing — unfolding Alamo to all 39 of its
 * screenings would put back the flood this was built to remove.
 */
function ctx_fold_children($s, $view) {
    $e   = 'ctx_e';
    $key = ctx_slug($s['venue']);

    foreach ($s['films'] as $f) {
        $attrs = 'data-venue="' . $e($key) . '" data-source="venue"'
               . ' data-count="' . count($f['showings']) . '"'
               . ' data-unfold="' . $e($key) . '"'
               . (ctx_print($f) ? ' data-print' : '')
               . ctx_screening_hover($f);
        $times = ctx_showings_label($f['showings']);
        $href  = !empty($f['url']) ? $f['url'] : '#';

        if ($view === 'grid') { ?>
      <div class="cell"><a class="shot is-hidden" <?php echo $attrs; ?> href="<?php echo $e($href); ?>" target="_blank" rel="noopener">
        <span class="shot__art">
          <?php if (!empty($f['poster'])): ?>
          <img src="<?php echo $e($f['poster']); ?>" alt="<?php echo $e($f['display_title']); ?>" loading="lazy" />
          <?php else: ?><span class="shot__blank"><?php echo $e($f['display_title']); ?></span><?php endif; ?>
          <?php // A count only tells you something when there's more than
                // one — "1 ×" is just noise on a poster that's already,
                // visibly, one card. ?>
          <?php if (count($f['showings']) > 1): ?>
          <span class="shot__time"><span class="shot__t"><?php echo count($f['showings']); ?> &times;</span></span>
          <?php endif; ?>
        </span>
        <span class="shot__title"><?php echo $e($f['display_title']); ?></span>
        <span class="shot__venue"><?php echo $e($times); ?></span>
      </a><?php echo ctx_keep($f); ?></div>
        <?php } else { ?>
      <div class="cell cell--line"><a class="line is-hidden" <?php echo $attrs; ?> href="<?php echo $e($href); ?>" target="_blank" rel="noopener">
        <span class="line__time"><?php echo date('g:ia', $f['showings'][0]['t']); ?></span>
        <span>
          <span class="line__title"><?php echo $e($f['display_title']); ?></span>
          <span class="line__sub"><?php echo $e(implode(' · ', ctx_bits($f, false))); ?> &middot; <?php echo $e($times); ?></span>
        </span>
        <span class="line__venue"><?php echo date('D', $f['showings'][0]['t']); ?></span>
      </a><?php echo ctx_keep($f); ?></div>
        <?php }
    }
}

/**
 * Collapse repeat showings of the same film at the same venue into one entry,
 * so it renders as an alamo stack rather than as two near-identical cards.
 *
 * The front page covers tonight and tomorrow, so a film running both nights
 * appeared twice with only the time to tell the cards apart. Entries already
 * folded by ctx_fold_venue() pass through untouched — a venue card is not a
 * film and must not be merged with one.
 *
 * $per_day scopes the merge to a single calendar day rather than the whole
 * range — for The List's day-by-day view, merging a film's whole week into
 * one entry would pull it out of every day's section but the first it plays,
 * which the front page's flat "tonight & tomorrow" list never has to worry
 * about. With it on, a film playing five nights still gets its own card each
 * night; only that night's same-venue duplicates (Alamo's five locations)
 * collapse together.
 */
function ctx_fold_repeats(array $entries, $per_day = false) {
    $tz  = new DateTimeZone('America/Chicago');
    $out = [];
    $at  = [];

    foreach ($entries as $f) {
        if (!empty($f['is_group'])) { $out[] = $f; continue; }

        $key = ($f['display_title'] ?? $f['title']) . '|' . ($f['venue'] ?? '');
        // A new release's showings on film (see ALAMO_PRINTS) stay apart from
        // a special screening of the same title, which has its own page.
        if (!empty($f['first_run'])) $key .= '|' . $f['format'];
        if ($per_day) {
            $key .= '|' . (new DateTime('@' . $f['timestamp']))->setTimezone($tz)->format('Ymd');
        }
        if (!isset($at[$key])) {
            $f['showings'] = $f['every'] = [];      // `every` is never thinned out below; ctx_keep() offers them all
            $at[$key] = count($out);
            $out[] = $f;
        }
        $out[$at[$key]]['showings'][] = ['t' => $f['timestamp'], 'loc' => $f['location'] ?? ''];
        $out[$at[$key]]['every'][]    = ['t' => $f['timestamp'], 'loc' => $f['location'] ?? '', 'url' => $f['url'] ?? null];
    }

    // A card announces itself by its earliest showing, and merging moved
    // entries out of order, so both need settling again.
    foreach ($out as &$f) {
        if (empty($f['showings'])) continue;
        usort($f['showings'], fn($a, $b) => $a['t'] <=> $b['t']);
        $f['timestamp'] = $f['showings'][0]['t'];

        // Alamo books the same film across five locations several times a
        // day, so an uncapped card can end up with twenty-plus lines — that
        // reads as noise, not "playing a lot," and the ticket link already
        // lands on Alamo's own page with every time and location for the
        // day. Capped to the latest showing of each calendar day: enough to
        // signal it's playing most days without drowning the card. Only
        // Alamo — every other venue's showing count is small enough that
        // the full list is exactly the useful information it looks like.
        if (($f['venue'] ?? '') === 'Alamo Drafthouse') {
            $latest = [];
            foreach ($f['showings'] as $s) {
                $day = date('Ymd', $s['t']);
                if (!isset($latest[$day]) || $s['t'] > $latest[$day]['t']) $latest[$day] = $s;
            }
            usort($latest, fn($a, $b) => $a['t'] <=> $b['t']);
            $f['showings'] = array_values($latest);
        }

        // $per_day cards render as a single poster with one time shown — The
        // List has no per-line time display, unlike a card whose showings
        // get their own line each via ctx_time_lines() — so the displayed
        // time needs to be the one that's actually shown: the latest
        // survivor above, matching what was asked for ("probably the
        // latest in the day"). Left as the earliest showing when not
        // per-day: every showing there gets its own line regardless of
        // which one $timestamp happens to be, so it only has to sort
        // correctly, not represent anything on its own.
        if ($per_day) $f['timestamp'] = end($f['showings'])['t'];
    }
    unset($f);

    usort($out, fn($a, $b) => $a['timestamp'] <=> $b['timestamp']);
    return $out;
}

/**
 * The lines on a poster overlay: one "4:30pm" per showing.
 *
 * Used to also append the weekday ("4:30pm, Tue") whenever a card had more
 * than one showing, or one that fell on a different day than $now — from
 * when the front page merged today and tomorrow into a single flat list, so
 * a stack's own showings could span two different days with nothing else on
 * screen saying which was which. Both callers are day-scoped now (see
 * ctx_day_films(), always folded per_day — every remaining ctx_fold_repeats()
 * call is), so every showing a card ever has is already on the one day its
 * own section header names; the weekday was left saying so a second time,
 * always, on every showing of a film playing twice in one day.
 */
function ctx_time_lines(array $showings) {
    return array_map(fn($s) => date('g:ia', $s['t']), $showings);
}

/**
 * One calendar day's screenings, enriched and folded exactly like a single
 * day of /list/ — $offset 0 is today, 1 is tomorrow, and so on. Built for
 * the front page's own List module, which used to fetch a fixed 48-hour
 * window and merge today and tomorrow into one flat list; it now shows one
 * day at a time, loaded on request (see list/day.php), so each call here
 * needs to stand on its own the way /list/'s per-day sections already do.
 *
 * Folding is $per_day-true (ctx_fold_repeats' own term for it) — a film
 * showing three times today is one card with its latest time, not three,
 * the same rule /list/ already applies per day. Capped at CTX_LOOKAHEAD_DAYS:
 * past that, nothing has been scraped for this day yet, and the caller
 * (list/day.php) uses the returned 'has_more' to know when to stop offering
 * to load another one.
 */
function ctx_day_films($conn, $now, $offset) {
    $tz    = new DateTimeZone('America/Chicago');
    $start = strtotime($offset . ' day', strtotime('today', $now));
    $end   = strtotime('+1 day', $start) - 1;

    $raw = ctx_enrich(fetch_all_screenings($conn, $start, $end));

    $films = $raw;
    if (ctx_stack_pref()) {
        $films = ctx_fold_venue($films, 'Alamo Drafthouse', 2);
        $films = ctx_fold_venue($films, 'Fathom Events', 2);
    }
    $films = ctx_fold_festival($films);
    $films = ctx_fold_repeats($films, true);

    return [
        'offset'    => $offset,
        'key'       => date('Ymd', $start),
        'label'     => $offset === 0 ? 'Today' : ($offset === 1 ? 'Tomorrow' : (new DateTime('@' . $start))->setTimezone($tz)->format('l, j F')),
        // Raw is what the venue chips and the header count are built from —
        // a folded card stands for several screenings, and counting cards
        // instead of screenings is how a chip and the total beside it stop
        // agreeing (see index.php).
        'raw'       => $raw,
        'films'     => $films,
        'is_today'  => $offset === 0,
        'has_more'  => $offset < CTX_LOOKAHEAD_DAYS - 1,
    ];
}

/**
 * One day's worth of the front page's List module — the label, both
 * view renderings (grid/rows), and, for a folded venue-day card, the
 * sheet it opens. Shared by index.php's own initial "today" render and
 * list/day.php's "see more" fragment so the two can never drift: a film
 * that folds one way on first paint folds exactly the same way once loaded
 * later by the button.
 *
 * A day with nothing on it still renders its label — "No more screenings
 * today" reads as the deliberate end of the list, not a blank spot that
 * looks like something failed to load; a later, empty day gets a quieter
 * version of the same idea, since "no more" would be wrong once there's a
 * button underneath offering to check the day after it.
 */
function ctx_day_section($day) {
    $e = 'ctx_e';
    ob_start(); ?>
<section class="day" data-day="<?php echo $e($day['key']); ?>">
  <div class="day__label">
    <span class="day__name"><?php echo $e($day['label']); ?></span>
    <span class="day__rule"></span>
    <span class="day__count"><?php echo count($day['films']); ?></span>
  </div>

  <?php if (!$day['films']): ?>
  <p class="empty"><?php echo $day['is_today'] ? 'No more screenings today.' : 'Nothing listed yet.'; ?></p>
  <?php else: ?>

  <div class="grid-view">
    <?php foreach ($day['films'] as $s):
      if (!empty($s['is_group'])) { ctx_fold_card($s, 'grid'); ctx_fold_children($s, 'grid'); continue; }
    ?>
    <?php $times = ctx_time_lines($s['showings'] ?? [['t' => $s['timestamp'], 'loc' => $s['location'] ?? '']]); $stack = count($times) > 1; ?>
    <div class="cell"><a class="shot<?php echo ($s['source'] ?? '') === 'user' ? ' shot--member' : ''; ?><?php echo $stack ? ' shot--fold' : ''; ?>"
       data-venue="<?php echo $e(ctx_slug($s['venue'])); ?>" data-source="<?php echo ($s['source'] ?? '') === 'user' ? 'user' : 'venue'; ?>"
       data-count="<?php echo count($times); ?>"<?php echo ctx_screening_hover($s); ?>
       href="<?php echo $e($s['url'] ?: '/list'); ?>"<?php echo ($s['source'] ?? '') === 'user' ? '' : ' target="_blank" rel="noopener"'; ?>>
      <span class="shot__art<?php echo $stack ? ' fold__stack' : ''; ?>">
        <?php if (!empty($s['festival'])): ?><span class="shot__festival"><?php echo $e($s['festival']); ?></span><?php endif; ?>
        <?php if (!empty($s['format'])): ?><span class="shot__format"><?php echo $e($s['format']); ?></span><?php endif; ?>
        <?php if (!empty($s['poster'])): ?>
          <?php for ($i = min(count($times), 3); $i >= 1; $i--): ?>
          <img<?php echo $stack ? ' class="fold__face fold__face--' . $i . '"' : ''; ?> src="<?php echo $e($s['poster']); ?>" alt="<?php echo $e($s['display_title']); ?>" loading="lazy" />
          <?php if (!$stack) break; ?>
          <?php endfor; ?>
        <?php else: ?>
        <span class="shot__blank"><?php echo $e($s['display_title']); ?></span>
        <?php endif; ?>
        <?php echo ctx_shot_logo($s); ?>
        <span class="shot__time"><?php foreach ($times as $l): ?><span class="shot__t"><?php echo $e($l); ?></span><?php endforeach; ?></span>
      </span>
      <span class="shot__title"><?php echo $e($s['display_title']); ?><?php if (!empty($s['series'])): ?><span class="shot__series"><?php echo $e($s['series']); ?></span><?php endif; ?></span>
      <span class="shot__venue">
        <?php if (($s['source'] ?? '') === 'user'): ?><span class="shot__by">&#9679; Sent in</span>
        <?php else: ?><?php echo $e(implode(' · ', array_merge([ctx_venue_short($s['venue'])], ctx_bits($s, false, false)))); ?><?php endif; ?>
      </span>
    </a><?php echo ctx_keep($s); ?></div>
    <?php endforeach; ?>
  </div>

  <div class="rows-view">
    <?php foreach ($day['films'] as $s):
      if (!empty($s['is_group'])) { ctx_fold_card($s, 'rows'); ctx_fold_children($s, 'rows'); continue; }
    ?>
    <div class="cell cell--line"><a class="line<?php echo ($s['source'] ?? '') === 'user' ? ' line--member' : ''; ?>"
       data-venue="<?php echo $e(ctx_slug($s['venue'])); ?>" data-source="<?php echo ($s['source'] ?? '') === 'user' ? 'user' : 'venue'; ?>"
       data-count="<?php echo count($s['showings'] ?? [1]); ?>"<?php echo ctx_screening_hover($s); ?>
       href="<?php echo $e($s['url'] ?: '/list'); ?>"<?php echo ($s['source'] ?? '') === 'user' ? '' : ' target="_blank" rel="noopener"'; ?>>
      <span class="line__time"><?php echo date('g:ia', $s['timestamp']); ?></span>
      <span>
        <span class="line__title"><?php echo $e($s['display_title']); ?>
          <?php if (!empty($s['festival'])): ?><span class="line__festival"><?php echo $e($s['festival']); ?></span>
          <?php elseif (!empty($s['series'])): ?><span class="line__series"><?php echo $e($s['series']); ?></span><?php endif; ?>
        </span>
        <span class="line__sub">
          <?php if (($s['source'] ?? '') === 'user'): ?><span class="shot__by">&#9679; Sent in</span> &middot; <?php endif; ?>
          <?php echo $e(implode(' · ', ctx_bits($s))); ?>
          <?php if (!empty($s['showings']) && count($s['showings']) > 1): ?>&middot; <?php echo $e(implode(' · ', ctx_time_lines($s['showings']))); ?><?php endif; ?>
        </span>
      </span>
      <span class="line__venue"><?php echo $day['is_today'] ? 'Today' : date('D', $s['timestamp']); ?></span>
    </a><?php echo ctx_keep($s); ?></div>
    <?php endforeach; ?>
  </div>

  <?php endif; ?>
</section>
<?php return ob_get_clean();
}

/**
 * The sheets a day's folded venue cards open, kept apart from
 * ctx_day_section() itself rather than embedded in it — .sheet is
 * position:fixed and every existing use of it (the account panel,
 * ctx_group_sheet() on /list/) is hoisted to just inside <body>, outside
 * anything that could ever gain its own transform/filter and quietly
 * become the containing block instead of the viewport. A day loaded later
 * by list/day.php keeps that guarantee by being inserted at the same place
 * (see initListMore() in v7.js), rather than wherever in .card__body its
 * triggering button happens to sit.
 */
function ctx_day_sheets($day) {
    $html = '';
    foreach ($day['films'] as $s) if (!empty($s['is_group'])) $html .= ctx_group_sheet($s);
    return $html;
}

/**
 * The List by film: each film once, in the order they next play, with every
 * showing under it. `lines` is one per day and place (and per format, since
 * that can differ within a day), each holding its times. `only_venue` and
 * `only_format` are set when every showing shares them, so a box says it once.
 * $films is enriched and in time order, and not folded.
 */
function ctx_by_film(array $films, $now) {
    $today = date('Ymd', $now);
    $tmrw  = date('Ymd', strtotime('tomorrow', $now));
    $out   = [];

    foreach ($films as $f) {
        $k = ctx_slug($f['display_title']) . '|' . ($f['year'] ?? '');
        if (!isset($out[$k])) $out[$k] = $f + ['lines' => []];

        $day    = date('Ymd', $f['timestamp']);
        $loc    = (string)($f['location'] ?? '');
        $format = $f['format'] ?? null;
        $user   = ($f['source'] ?? '') === 'user';
        $line   = "$day|{$f['venue']}|$loc|$format|" . (int)$user;
        $out[$k]['lines'][$line] = $out[$k]['lines'][$line] ?? [
            'day'    => $day,
            'label'  => $day === $today ? 'Today' : ($day === $tmrw ? 'Tomorrow' : date('D j M', $f['timestamp'])),
            't'      => $f['timestamp'],
            'venue'  => $f['venue'],
            'loc'    => $loc,
            'format' => $format,
            'member' => $user,
            'print'  => ctx_print($f),
            'times'  => [],
        ];
        $out[$k]['lines'][$line]['times'][$f['timestamp']] = $f['url'] ?? null;
    }
    foreach ($out as &$f) {
        foreach (['venue', 'format', 'loc'] as $k) {
            $all = array_unique(array_column($f['lines'], $k));
            $f["only_$k"] = count($all) === 1 ? reset($all) : null;
        }
    }
    unset($f);
    return array_values($out);
}

/** A film's audience scores in a line, or nothing. The popcorn is POPCORN_SVG in v7.js. */
function ctx_scores(array $f) {
    $out = '';
    if (isset($f['rt']) && $f['rt'] >= 0 && $f['rt'] <= 100) $out .= '<span title="Rotten Tomatoes audience score"><svg viewBox="0 0 16 16" aria-hidden="true"><g fill="#FBE29A"><circle cx="4.6" cy="4.8" r="2.3"/><circle cx="8" cy="3.5" r="2.7"/><circle cx="11.4" cy="4.8" r="2.3"/></g><path fill="#E5412E" d="M3 6.5h10l-1.3 8.5H4.3z"/><path fill="none" stroke="#fff" stroke-width="1.2" d="M6.33 6.7 6.77 14.8M9.67 6.7 9.23 14.8"/></svg>' . (int)$f['rt'] . '%</span>';
    if (!empty($f['imdb_score'])) $out .= '<span title="IMDb rating"><b class="hovercard__mark">IMDb</b>' . number_format((float)$f['imdb_score'], 1) . '</span>';
    return $out === '' ? '' : '<p class="scores">' . $out . '</p>';
}

/**
 * One film's box in the by-film view: its poster, run to the box's edges and
 * lit from behind by its own colours, everything the hover card says, then a
 * strip of the dates it plays. Only the chosen date's times show (initList()),
 * so a week of showings takes no more room than one. A place is said once, by
 * the theatre's name, unless the film moves around. Used by /list/ and
 * list/films.php, so the two pages can't drift. $h is the title's heading
 * level, to suit the page.
 */
function ctx_film_box(array $f, $h = 'h3') {
    $e    = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $link = fn($u) => preg_match('#^(https?://|/(?!/))#i', (string)$u)
        ? ' href="' . $e($u) . '"' . ($u[0] === '/' ? '' : ' target="_blank" rel="noopener"') : '';
    $bits = ctx_bits($f, false);
    if ($f['only_format']) $bits[] = $f['only_format'];
    if (!empty($f['genres'])) $bits[] = $f['genres'];
    $poster = $f['poster'] ?? '';
    $size   = fn($w) => preg_replace('#/t/p/w\d+/#', "/t/p/$w/", $poster);   // TMDB's; others come one size
    $logo   = in_array($poster, [HYPERREAL_LOGO, WELUVVIDEO_LOGO], true);
    $days   = [];
    $every  = [];
    foreach ($f['lines'] as $l) {
        $days[$l['day']][] = $l;
        foreach ($l['times'] as $t => $u) $every[] = ['t' => $t, 'loc' => $l['loc'], 'venue' => $l['venue'], 'url' => $u];
    }
    $venues = array_unique(array_column($f['lines'], 'venue'));
    $where  = $f['only_venue'] ? implode(', ', array_filter([$f['only_venue'], $f['only_loc']])) : count($venues) . ' theatres';
    ob_start(); ?>
<article class="film<?php echo $logo ? ' film--logo' : '', mb_strlen($f['display_title']) > 26 ? ' film--long' : ''; ?>">
  <?php if ($poster): ?><img class="film__glow" src="<?php echo $e($size('w92')); ?>" alt="" loading="lazy" /><?php endif; ?>
  <a class="film__art"<?php echo $link($f['url'] ?? ''); ?> tabindex="-1" aria-hidden="true">
    <?php if ($poster): ?><img src="<?php echo $e($size('w500')); ?>" alt="" loading="lazy" /><?php endif; ?>
  </a>
  <?php echo ctx_shot_logo($f, true, $venues); ?>

  <div class="film__body">
    <div class="film__head">
      <<?php echo $h; ?> class="film__title"><a<?php echo $link($f['url'] ?? ''); ?>><?php echo $e($f['display_title']); ?></a><?php if (!empty($f['series'])): ?><span class="shot__series"><?php echo $e($f['series']); ?></span><?php endif; ?></<?php echo $h; ?>>
      <?php if (!empty($f['director'])): ?><p class="film__by"><?php echo $e($f['director']); ?></p><?php endif; ?>
      <?php if ($bits): ?><p class="film__bits"><?php echo $e(implode(' · ', $bits)); ?></p><?php endif; ?>
      <?php echo ctx_scores($f); ?>
    </div>

    <?php if (!empty($f['overview']) || !empty($f['cast'])): ?>
    <div class="film__about">
      <div class="film__text">
        <?php if (!empty($f['overview'])): ?><p><?php echo $e($f['overview']); ?></p><?php endif; ?>
        <?php if (!empty($f['cast'])): ?><p class="film__cast">With <?php echo $e($f['cast']); ?></p><?php endif; ?>
      </div>
      <button class="film__read" type="button" aria-expanded="false" hidden>more</button>
    </div>
    <?php endif; ?>

    <div class="film__when">
      <p class="film__at"><span><?php echo $e($where); ?></span><?php if (!empty($f['wiki'])): ?><a class="film__wiki"<?php echo $link($f['wiki']); ?>>Wikipedia</a><?php endif; ?></p>
      <div class="film__dates">
        <?php foreach ($days as $key => $lines): $t = $lines[0]['t'];
          $near = in_array($lines[0]['label'], ['Today', 'Tomorrow'], true); ?>
        <button class="film__date<?php echo $lines[0]['label'] === 'Today' ? ' is-today' : ''; ?>" type="button" data-day="<?php echo $key; ?>" aria-label="<?php echo ($near ? $lines[0]['label'] . ', ' : '') . date('l j F', $t); ?>"><small><?php echo $lines[0]['label'] === 'Today' ? 'Today' : date('D', $t); ?></small><?php echo date('j', $t); ?></button>
        <?php endforeach; ?>
      </div>
      <div class="film__shows">
        <?php foreach ($days as $key => $lines): ?>
        <div class="film__day" data-day="<?php echo $key; ?>">
          <?php foreach ($lines as $l):
            $place = implode(' · ', array_filter([
                $f['only_format'] ? null : $l['format'],
                $f['only_venue'] ? ($f['only_loc'] === null ? $l['loc'] : null) : trim(ctx_venue_short($l['venue']) . ' ' . $l['loc']),
                $l['member'] ? 'Sent in' : null,
            ])); ?>
          <span class="film__line" data-t="<?php echo $l['t']; ?>" data-venue="<?php echo $e(ctx_slug($l['venue'])); ?>" data-source="<?php echo $l['member'] ? 'user' : 'venue'; ?>"<?php echo $l['print'] ? ' data-print' : ''; ?>><?php foreach ($l['times'] as $t => $u): ?><a class="film__time"<?php echo $link($u); ?>><?php echo str_replace(':00', '', date('g:ia', $t)); if ($place !== ''): ?> <small><?php echo $e($place); ?></small><?php endif; ?></a><?php endforeach; ?></span>
          <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
      </div>
      <?php echo ctx_keep(['every' => $every] + $f, true); ?>
    </div>
  </div>
</article>
<?php return ob_get_clean();
}

/** Distinct venues present, for the filter chips. */
function ctx_venues(array $films) {
    $v = [];
    foreach ($films as $f) if (!empty($f['venue'])) $v[$f['venue']] = true;
    $out = array_keys($v);
    sort($out);
    return $out;
}

/**
 * Short venue label for filter chips.
 * Naively stripping the trailing words turns "Austin Film Society" into
 * "Austin", which names a city rather than a cinema — so societies become
 * initials and only genuinely redundant suffixes are dropped.
 */
function ctx_venue_short($v) {
    $v = trim((string)$v);
    if (preg_match('/film society$/i', $v)) {
        $initials = '';
        foreach (preg_split('/\s+/', $v) as $w) $initials .= mb_strtoupper(mb_substr($w, 0, 1));
        return $initials;                                  // Austin Film Society → AFS
    }
    $short = trim(preg_replace('/\s*(Theatre|Theater|Cinema|Film Club|Drafthouse|Events)$/i', '', $v));
    return $short !== '' ? $short : $v;                    // Hyperreal Film Club → Hyperreal
}

/**
 * A theatre's own logo, '' if we haven't got one. $class says where it sits: house__logo
 * on its panel, shot__logo in the corner of a poster. "ink" marks the ones drawn in white
 * alone, which the light theme turns dark where there's no picture behind them.
 *
 * The files are the theatres' own, from their sites on 2026-12-30 (Alamo's by way of
 * Wikimedia Commons), only resized, or trimmed of an empty background.
 */
function ctx_venue_logo($venue, $class) {
    static $logos = [
        'Austin Film Society' => ['afs-mark.png', true, 155, 147],
        'Alamo Drafthouse'    => ['alamo.svg', false, 180, 72],
        'Hyperreal Film Club' => ['hyperreal.png', false, 200, 200],
        'We Luv Video'        => ['weluvvideo.png', false, 240, 200],
        'Flick Clique'        => ['flickclique.png', false, 286, 200],
        'Paramount Theatre'   => ['paramount.png', true, 687, 200],
    ];
    if (!isset($logos[$venue])) return '';
    [$file, $white, $w, $h] = $logos[$venue];
    return '<img class="' . $class . ($white ? ' ' . $class . '--ink' : '') . '" src="/img/theatres/' . $file . '" width="' . $w . '" height="' . $h . '" alt="" />';
}

/**
 * The logo for a poster's corner, or one for each of $venues where a film is at several.
 * $big for the large posters: the hero, the spotlight, By film. None if a festival's banner is there, or the poster
 * already carries one, being a logo itself or We Luv Video's own flyer.
 */
function ctx_shot_logo(array $s, $big = false, array $venues = []) {
    if (!empty($s['festival']) || strpos($s['poster'] ?? '', '/uploads/flyers/') === 0 || in_array($s['poster'] ?? '', [HYPERREAL_LOGO, WELUVVIDEO_LOGO], true)) return '';
    $logos = implode('', array_map(fn($v) => ctx_venue_logo($v, 'shot__logo'), array_unique($venues ?: [$s['venue']])));
    return $logos === '' ? '' : '<span class="shot__logos' . ($big ? ' shot__logos--big' : '') . '">' . $logos . '</span>';
}

/**
 * The `data-hover` attribute the hovercard reads, as a ready-to-echo string.
 *
 * Deliberately generic — a handful of named slots, no notion of what a film is — so the
 * same primitive can preview a member, a job posting or an essay later without
 * the JS learning anything new. Empty slots are dropped and the card lays out
 * around whatever survives.
 *
 *   img  small artwork          title  the heading
 *   meta one quiet line         sub    a second quiet line
 *   body the paragraph          foot   the bottom rule line
 *   link {href, label} — sits opposite foot on that same rule
 *   rt   a 0–100 Rotten Tomatoes audience score, under the artwork; omitted when there isn't one
 *   imdb a 0–10 rating, beside it on the same rule
 */
function ctx_hover(array $slots) {
    $slots = array_filter($slots, fn($v) => $v !== null && $v !== '' && $v !== []);

    // A card that only repeats what is already on screen is worse than none,
    // so the paragraph is what earns it. No plot, no preview.
    if (empty($slots['body'])) return '';

    // htmlspecialchars rather than ctx_e(): every other function in this file
    // stands on its own, and one convenience call would tie it to _lib.php.
    $json = json_encode($slots, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return ' data-hover="' . htmlspecialchars($json, ENT_QUOTES, 'UTF-8') . '"';
}

/** The screening flavour of the above. */
function ctx_screening_hover($s) {
    $sub = array_filter([$s['director'] ?? null, $s['genres'] ?? null]);

    return ctx_hover([
        'img'   => $s['poster'] ?? null,
        'title' => $s['display_title'] ?? ($s['title'] ?? null),
        'meta'  => implode(' · ', ctx_bits($s, false)),
        'sub'   => implode(' · ', $sub),
        'body'  => $s['overview'] ?? null,
        'rt'    => $s['rt'] ?? null,
        'imdb'  => $s['imdb_score'] ?? null,
        'foot'  => trim(($s['venue'] ?? '')
                      . (empty($s['location']) ? '' : ', ' . $s['location'])
                      . (empty($s['timestamp']) ? '' : ' · ' . date('D j M, g:ia', $s['timestamp'])), ' ·'),
        'link'  => empty($s['wiki']) ? null : ['href' => $s['wiki'], 'label' => 'Wikipedia'],
    ]);
}

/** How long to allow for a film nobody gives a length for, in minutes. */
const CTX_USUAL_RUNTIME = 120;

/** One showing's name, the same wherever it's worked out. initSaved() in v7.js builds it too, so change both. */
function ctx_show_id($title, $venue, $loc, $t) {
    return ctx_slug($title) . '.' . ctx_slug($venue) . '.' . ctx_slug($loc) . '.' . (int)$t;
}

/**
 * What a saved film is known by, so it's recognised when it plays again: its IMDb id,
 * or its title where we don't have one. Returns [key, title key]; two films are the
 * same if the keys match, or if either has no IMDb id and the titles do.
 */
function ctx_film_key(array $f) {
    $n = mb_substr(ctx_spot_key($f), 0, 180);
    return [!empty($f['imdb']) ? $f['imdb'] : 't:' . $n, $n];
}

const CTX_KEEP_MARK = '<svg viewBox="0 0 12 16" aria-hidden="true"><path d="M1.5 1.5h9v12.4L6 10.6l-4.5 3.3z"/></svg>';

/** Just the bookmark, for a film already in the short keys (ctx_listed(), ctx_saved_films()). */
function ctx_keep_icon(array $row) {
    $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    return '<button class="keep" type="button" data-act="save" data-keep="' . $h(json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
         . '" aria-pressed="false" aria-label="Save ' . $h($row['f']) . '" title="Save">' . CTX_KEEP_MARK . '</button>';
}

/**
 * The buttons that save a film or put a showing on a calendar, carrying what
 * initSaved() needs: which film, and every showing of $f still to come. An icon
 * for a poster or a row, or with $words, "Save" and "Add to calendar" spelled
 * out, the second only while there's a showing left.
 */
function ctx_keep(array $f, $words = false) {
    $now   = $GLOBALS['CTX_NOW'] ?? time();
    $shows = [];
    foreach ($f['every'] ?? $f['showings'] ?? [['t' => $f['timestamp'], 'loc' => $f['location'] ?? '']] as $s) {
        if ($s['t'] <= $now) continue;
        $row = [(int)$s['t'], (string)($s['loc'] ?? ''), $s['venue'] ?? null, $s['url'] ?? null];   // the last two only where they differ from the film's
        if ($row[2] === ($f['venue'] ?? null)) $row[2] = null;
        if ($row[3] === ($f['url'] ?? null))   $row[3] = null;
        while (end($row) === null) array_pop($row);
        $shows["$row[0]|$row[1]|" . ($row[2] ?? '')] = $row;
    }
    ksort($shows);
    $h    = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $name = $f['display_title'] ?? $f['title'];
    [$k, $n] = ctx_film_key($f);
    $row = array_filter([
        'k' => $k, 'n' => $n, 'f' => $name, 'i' => $f['poster'] ?? null, 'v' => $f['venue'] ?? '', 'u' => $f['url'] ?? null,
        's' => array_values($shows),
    ]);
    if (!$words) return ctx_keep_icon($row);
    $data = $h(json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $mark = CTX_KEEP_MARK;
    return '<p class="keeps" data-keep="' . $data . '"><button class="keepw" type="button" data-act="save" aria-pressed="false">' . $mark . ' <span>Save</span></button>'
         . ($shows ? '<button class="keepw" type="button" data-act="cal">Add to calendar</button>' : '') . '</p>';
}

/** "35mm" if this showing is a real print, by the venue's own label for it, else null. A description that mentions 35mm isn't enough. */
function ctx_print(array $f) {
    return preg_match('/\b(16|35|70)\s?mm\b/i', ($f['format'] ?? '') . ' ' . ($f['tag_billing'] ?? ''), $m) ? $m[1] . 'mm' : null;
}

/**
 * Everything coming up on a film print, for the front page's On Film: once per film,
 * place and gauge, with its `showings`, soonest first. $upcoming is as in ctx_theatre_next().
 */
function ctx_on_film(array $upcoming, $now) {
    $films = [];
    foreach ($upcoming as $f) {
        if ($f['timestamp'] <= $now || !($mm = ctx_print($f))) continue;
        $k = mb_strtolower(ctx_clean_title($f['title'])) . "|$mm|{$f['venue']}";
        $films[$k] ??= $f + ['print' => $mm, 'showings' => []];
        $films[$k]['showings'][] = ['t' => $f['timestamp'], 'loc' => (string)($f['location'] ?? ''), 'url' => $f['url'] ?? null];
    }
    return ctx_enrich(array_values($films));
}

/** Stable slug used for filter matching in the client. */
function ctx_slug($s) {
    return trim(preg_replace('/[^a-z0-9]+/', '-', mb_strtolower((string)$s)), '-');
}

/**
 * When any venue's listings last refreshed, for the landing's "Last updated".
 * A failed scrape sets its file's mtime into the past (see list/cache.php), so
 * the newest one is always a real update. Null if nothing's been fetched yet.
 */
function ctx_last_updated() {
    clearstatcache();
    $times = [];
    foreach (['alamo', 'afs', 'hyperreal', 'paramount', 'flickclique', 'weluvvideo'] as $v) {
        $f = dirname(__DIR__) . "/list/cache_$v.json";
        if (is_file($f)) $times[] = filemtime($f);
    }
    return $times ? max($times) : null;
}

/**
 * The landing's posters: the next film still to start today, or tomorrow's
 * first once tonight is over, then the next one at each other theatre showing
 * something that day. Too few theatres, and the soonest films left fill in.
 * One card per film, and only real posters — a venue's logo standing in for
 * one says nothing here.
 */
function ctx_next_up($conn, $now, array $today, $n = 3) {
    foreach (['Next up' => $today, 'Tomorrow' => null] as $label => $day) {
        $day   = $day ?? ctx_day_films($conn, $now, 1);
        $films = [];
        foreach ($day['raw'] as $f) {
            if ($f['timestamp'] <= $now || empty($f['poster'])) continue;
            if (in_array($f['poster'], [HYPERREAL_LOGO, WELUVVIDEO_LOGO], true)) continue;
            $films[$f['display_title']] = $films[$f['display_title']] ?? $f;
        }
        if ($films) {
            usort($films, fn($a, $b) => $a['timestamp'] <=> $b['timestamp']);
            $first = [];
            foreach ($films as $i => $f) $first[$f['venue']] = $first[$f['venue']] ?? $i;   // each theatre's soonest
            $order = array_values($first);
            $order = array_merge($order, array_diff(array_keys($films), $order));
            return ['label' => $label, 'films' => array_map(fn($i) => $films[$i], array_slice($order, 0, $n))];
        }
    }
    return ['label' => '', 'films' => []];
}

/**
 * Groups screenings into one entry per film, each carrying every showing still
 * ahead of $now — uncapped, unlike ctx_fold_repeats(), since these are read as
 * a short line of times rather than stacked on a poster.
 */
function ctx_still_to_come(array $raw, $now) {
    $films = [];
    foreach ($raw as $f) {
        if ($f['timestamp'] <= $now) continue;
        $k = mb_strtolower($f['display_title']) . '|' . $f['venue'];
        if (!isset($films[$k])) $films[$k] = ['showings' => []] + $f;
        $films[$k]['showings'][$f['timestamp'] . ($f['location'] ?? '')] = ['t' => $f['timestamp'], 'loc' => $f['location'] ?? ''];
    }
    foreach ($films as &$f) {
        usort($f['showings'], fn($a, $b) => $a['t'] <=> $b['t']);
        $f['timestamp'] = $f['showings'][0]['t'];
    }
    unset($f);
    usort($films, fn($a, $b) => $a['timestamp'] <=> $b['timestamp']);
    return $films;
}

/** "7pm Lakeline, 7:30pm Mueller, and 2 more" */
function ctx_showing_line(array $showings, $max = 2) {
    $bits = array_map(
        fn($s) => str_replace(':00', '', date('g:ia', $s['t'])) . ($s['loc'] !== '' ? ' ' . $s['loc'] : ''),
        array_slice($showings, 0, $max)
    );
    $more = count($showings) - $max;
    return implode(', ', $bits) . ($more > 0 ? (count($bits) > 1 ? ',' : '') . " and $more more" : '');
}

/**
 * What one theatre has coming up: its next $n films, each once, from the rest
 * of today on through the days after until there are enough. Each film carries
 * `day` and that day's showings. `more` says whether The List has others.
 * Null if the calendar is empty.
 * $upcoming is fetch_all_screenings() from now on, not yet enriched — only the
 * days that get used are looked up.
 */
function ctx_theatre_next($venue, array $today_raw, array $upcoming, $now, $n = 5) {
    $here  = fn($f) => $f['venue'] === $venue && ($f['source'] ?? '') !== 'user' && $f['timestamp'] > $now;
    $today = date('Ymd', $now);
    $tmrw  = date('Ymd', strtotime('tomorrow', $now));

    $days = []; $all = [];
    foreach (array_filter($upcoming, $here) as $f) {
        $days[date('Ymd', $f['timestamp'])][] = $f;
        $all[mb_strtolower(ctx_clean_title($f['title']))] = true;
    }
    $days[$today] = array_filter($today_raw, $here);   // already looked up for the list
    ksort($days);

    $films = [];
    foreach ($days as $key => $raw) {
        $key = (string)$key;
        if ($key !== $today) $raw = ctx_enrich($raw);
        foreach (ctx_still_to_come($raw, $now) as $f) {
            $k = mb_strtolower($f['display_title']);
            if (isset($films[$k])) continue;
            $f['day'] = $key === $today ? 'Today' : ($key === $tmrw ? 'Tomorrow' : date('D, M j', $f['timestamp']));
            $films[$k] = $f;
            if (count($films) === $n) break 2;
        }
    }
    return $films ? ['films' => array_values($films), 'more' => count($all) > count($films)] : null;
}

/**
 * How well a film is liked, for ranking: its IMDb rating and Rotten Tomatoes
 * audience score, counting equally. Two corrections first.
 *
 * Each is pulled toward an ordinary film's score (6.8, 68%) as if that many
 * people more had voted ordinary: 3,000 on IMDb, 500 on RT. So a 9.0 from two
 * hundred friends of the director doesn't beat an 8.4 from a million, and a
 * missing score counts as ordinary, neither prize nor penalty.
 *
 * Then each is measured in how far scores usually spread (0.95 points, 17
 * points), because an 8.4 on IMDb is rarer than an 84% on RT.
 *
 * 0 is ordinary, 1.5 is a classic. Null with no score at all.
 */
function ctx_acclaim(array $f) {
    if (!isset($f['rt']) && empty($f['imdb_score'])) return null;
    $lean = fn($score, $votes, $usual, $weight) => ($score * $votes + $usual * $weight) / ($votes + $weight);
    $imdb = empty($f['imdb_score']) ? 6.8 : $lean($f['imdb_score'], $f['imdb_votes'] ?? 0, 6.8, 3000);
    $rt   = !isset($f['rt'])        ? 68  : $lean($f['rt'], $f['rt_votes'] ?: 50, 68, 500);      // no band given: under 50, or not read yet
    return (($imdb - 6.8) / 0.95 + ($rt - 68) / 17) / 2;
}

/** The hour a film has to be showing at or after to be the Film Spotlight, and how many days one rests. */
const CTX_SPOT_FROM = 17;
const CTX_SPOT_REST = 7;

/**
 * The best-liked film showing tonight, by ctx_acclaim(), leaving out any whose
 * ctx_spot_key() is in $resting. Its showings are tonight's only; an afternoon
 * one isn't mentioned. Null if nothing fits.
 */
function ctx_spot_choose(array $today_raw, $now, array $resting = []) {
    $from = strtotime('today ' . CTX_SPOT_FROM . ':00', $now);
    $best = null; $top = -INF; $rested = -INF;
    foreach (ctx_still_to_come($today_raw, $from - 1) as $f) {
        if (($f['source'] ?? '') === 'user' || empty($f['poster']) || empty($f['director'])) continue;
        if (in_array($f['poster'], [HYPERREAL_LOGO, WELUVVIDEO_LOGO], true)) continue;
        // Comedians talking over a film isn't the film, and Alamo only says so in the link.
        if (stripos((string)($f['url'] ?? ''), 'master-pancake') !== false) continue;
        if (mb_strlen((string)$f['overview']) < 60 || (int)$f['runtime'] < 40) continue;

        $rank  = ctx_acclaim($f);
        $score = $rank ?? -99;                              // unrated only wins if nothing is rated
        if (in_array(ctx_spot_key($f), $resting, true)) { $rested = max($rested, $score); continue; }
        if ($score <= $top) continue;
        $top  = $score;
        $best = $f + ['rank' => $rank];
    }
    if (!$best) return null;
    $print = preg_match('/\b(16|35|70)\s?mm\b/i', (string)($best['format'] ?? ''), $m) ? "showing on $m[1]mm" : null;
    $best['why'] = $best['rank'] === null ? ($print ? ucfirst($print) . '.' : null)
                 : ($rested > $top ? 'One of the highest rated films' : 'The highest rated film') . ' tonight' . ($print ? ", $print" : '') . '.';
    return $best;
}

/** A film by its title, whatever a listing adds in brackets: a year, "Dubbed", "35mm". */
function ctx_spot_key(array $f) {
    $t = mb_strtolower($f['display_title']);
    $t = trim(preg_replace('/\s*[(\[][^)\]]*[)\]]/u', '', $t)) ?: $t;
    return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $t));
}

/**
 * What the Film Spotlight's banner says once there's nothing left to catch:
 * every showing started, then every showing over (its runtime, and a quarter
 * of an hour for the trailers). Null while one is still ahead.
 */
function ctx_spot_status(array $pick, $now) {
    $starts = array_column($pick['showings'], 't');
    if (!$starts || max($starts) > $now) return null;
    $n    = count($starts);
    $over = max($starts) + ((int)$pick['runtime'] + 15) * 60 <= $now;
    if ($n === 1) return "Tonight\u{2019}s screening " . ($over ? 'is over' : 'has started');
    return ($n === 2 ? 'Both' : 'All') . " of tonight\u{2019}s screenings " . ($over ? 'are over' : 'have started');
}

/**
 * The front page's Film Spotlight. Chosen once, the first time the page is
 * opened that day, and kept until midnight whether or not it has played yet;
 * then it rests for CTX_SPOT_REST days.
 *
 * That takes remembering, in data/spotlight.json: each recent day's key, and the
 * whole film for today, because theatres take a showing off their calendars once
 * it has started. The one thing that changes a day's pick is its film being
 * called off, i.e. gone from the listings with its showing still ahead.
 */
function ctx_film_spotlight(array $today_raw, $now, $file = null) {
    $file = $file ?? dirname(__DIR__) . '/data/spotlight.json';
    $day  = date('Y-m-d', $now);
    $read = fn() => is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];

    // Today's, brought up to date: tonight's times as now listed, plus any already gone by.
    $keep = function ($pick) use ($today_raw, $now) {
        if (!$pick) return null;
        $from = strtotime('today ' . CTX_SPOT_FROM . ':00', $now);
        $gone = array_filter($pick['showings'], fn($s) => $s['t'] <= $now);
        foreach (ctx_still_to_come($today_raw, max($now, $from - 1)) as $f) {
            if (ctx_spot_key($f) === ctx_spot_key($pick) && $f['venue'] === $pick['venue']) {
                return ['showings' => array_merge(array_values($gone), $f['showings'])] + $pick;
            }
        }
        return $gone ? ['showings' => array_values($gone)] + $pick : null;
    };

    $log = $read();
    if ($pick = $keep(($log['day'] ?? '') === $day ? $log['film'] : null)) return $pick;

    // One visitor chooses; anyone arriving in the same instant waits for that.
    $lock = @fopen($file . '.lock', 'c');
    if ($lock) flock($lock, LOCK_EX);
    $log = $read();
    if ($pick = $keep(($log['day'] ?? '') === $day ? $log['film'] : null)) return $pick;

    $since = date('Y-m-d', strtotime('-' . CTX_SPOT_REST . ' days', $now));
    $past  = array_filter($log['past'] ?? [], fn($d) => $d >= $since && $d < $day, ARRAY_FILTER_USE_KEY);
    $pick  = ctx_spot_choose($today_raw, $now, array_values($past));
    if ($pick) {
        $past[$day] = ctx_spot_key($pick);
        $new = $file . '.' . getmypid();
        if (@file_put_contents($new, json_encode(['day' => $day, 'film' => $pick, 'past' => $past])) === false || !@rename($new, $file)) {
            error_log('Film Spotlight: could not write ' . $file . ', so it may change during the day');
        }
    }
    return $pick;
}
