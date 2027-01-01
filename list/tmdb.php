<?php
// ═══════════════════════════════════════════════════════════════════════════
//  TMDB lookup — poster, year, runtime, and the hover-card copy
//
//  Two calls per film, both cached forever under the title|year key:
//
//    /search/movie                       poster_path, release_date, id
//    /movie/{id}?append_to_response=…    runtime, overview, genres, director,
//                                        and the film's Wikidata id
//    wikidata wbgetentities              that id's English Wikipedia article
//
//  Runtime is the only field that needs the second call; everything after it
//  rides along on that same request for free, credits and external ids
//  included. The year and the plot were both fetched and thrown away before.
//
//  The Wikipedia link is resolved by id rather than by searching Wikipedia for
//  the title. Title search would be a second independent chance to land on the
//  wrong film — the failure that put a 45-minute documentary behind "Titanic
//  in 3D". Going through Wikidata makes the link exactly as right as the TMDB
//  match and never independently wrong.
//
//  Entries carry a version. Bump TMDB_CACHE_V whenever a field is added and
//  the next read refetches rather than serving a row that predates it.
// ═══════════════════════════════════════════════════════════════════════════

const TMDB_CACHE_V = 10;

const TMDB_EMPTY = [
    'v'        => TMDB_CACHE_V,
    'id'       => null,
    'poster'   => null,
    'year'     => null,
    'runtime'  => null,
    'overview' => null,
    'genres'   => null,
    'director' => null,
    'cast'     => null,
    'wiki'     => null,
    // Kept alongside the article link so list/rt.php can find the film's
    // Rotten Tomatoes page without a second, independent title search.
    // Movies only — a TV fallback match stays null, so it never gets a score.
    'wikidata' => null,
    // The film's IMDb id ("tt0103064"), for list/imdb.php. Movies only,
    // same as wikidata above.
    'imdb'     => null,
    // MPA rating: G, PG, PG-13, R or NC-17. Null for anything unrated.
    // Movies only. See tmdb_mpa().
    'mpa'      => null,
];

// Exhibition format is how a venue is showing a film, never part of its title,
// but TMDB will happily match it against one — "Titanic in 3D" returns
// "Titanic: 100 Years in 3D", a 45-minute documentary, instead of the film.
// Stripped from the search query only; listings still show what the venue
// called it. Anchored to the end so a real title is never cut short.
const TMDB_FORMATS = '/\s+(?:in|on)?\s*(?:3-?D|IMAX|4K(?:\s+restorations?)?|70\s?mm|35\s?mm|16\s?mm|DCP)\s*$/i';

// A subtitled/dubbed annotation, same idea as TMDB_FORMATS above but a shape
// its end-anchor can't reach: it sits *before* the trailing format text, not
// after — "Akira (Subtitled) in 4K" only had "in 4K" stripped by TMDB_FORMATS,
// leaving "Akira (Subtitled)" as the actual search query, which TMDB matched
// to nothing and cached as a permanent miss. Not anchored, so it comes off
// wherever it sits, before TMDB_FORMATS runs on whatever's left.
const TMDB_LANGUAGE = '/\s*\((?:subtitled|dubbed|subs?|english\s+dub(?:bed)?)\)/i';

// Titles a venue prints differently enough from TMDB that the search itself
// goes wrong, so neither a year nor a director hint can rescue it: what the
// venue calls it (lower case) => what to search for.
const TMDB_KNOWN_TITLES = [
    // AFS's Christmas 2026 screening of "Holiday Affair" (1949, Don Hartman).
    // With the "A", TMDB returns only a 1988 Marcus Welby TV movie.
    'a holiday affair' => 'Holiday Affair',
];

function tmdb_query($title) {
    $q = trim((string)$title);
    $q = trim(preg_replace(TMDB_LANGUAGE, '', $q));
    $q = trim(preg_replace(TMDB_FORMATS, '', $q));
    $q = TMDB_KNOWN_TITLES[mb_strtolower($q)] ?? $q;
    return $q !== '' ? $q : trim((string)$title);
}

// A handful of titles are shared by several unrelated films, at a venue
// whose listing carries no year or director to break the tie the way
// AFS's own screening page can (see scraper_afs.php's director_hint) —
// tmdb_best() then falls back to whichever same-titled film has the
// highest generic TMDB "popularity", which has nothing to do with which
// one is actually screening, and isn't even stable over time (production
// and local scraped this file's own first entry weeks apart and landed on
// two different wrong-vs-right films as popularity drifted). Curated by
// hand as they're found — the same role a scraped director_hint plays
// automatically, just supplied here instead.
const TMDB_KNOWN_DIRECTOR_HINTS = [
    // "Memento Mori" (1999, Kim Tae-yong & Min Kyu-dong) — the Korean
    // Whispering Corridors sequel. TMDB has a dozen unrelated films with
    // this exact title across many countries and years; popularity
    // ordering picked a 2022 Spanish short instead.
    'memento mori' => 'Kim Tae-yong',
    // "Night of the Living Dead" (1968, George A. Romero) — Flick Clique's
    // Sept. 7 screening. Six exact-title matches on TMDB; an obscure 2026
    // film edged out the real classic by popularity (9.59 vs 8.78).
    'night of the living dead' => 'George A. Romero',
];

function tmdb_known_director_hint($title) {
    $key = trim(mb_strtolower((string) $title));
    return TMDB_KNOWN_DIRECTOR_HINTS[$key] ?? null;
}

// The same problem as above, but a year — not a director — is what actually
// disambiguates these, since it narrows the TMDB search itself rather than
// just re-ranking whatever comes back. Most are Paramount classic
// re-releases: their own ticket page states each film's real year (see
// scraper_paramount.php's year_hint), but that page has sat behind an
// Incapsula bot wall this server can't get past since ~2026-09. The rest
// are listings (Alamo's, so far) that never state a year at all. Either
// way these are hand-curated the same way a missing signal already is
// above. Add to this list as they're found; check fetch_tmdb($title, null, ...)
// first against what the venue actually says is playing, the same way the
// director hints were found.
const TMDB_KNOWN_YEAR_HINTS = [
    // Jeremy Saulnier's debut at Alamo; TMDB ranks a 2022 French comedy first.
    'murder party' => 2007,
    // Walter Hill's thriller at Alamo, not the 2001 documentary.
    'southern comfort' => 1981,
    // Stewart Thorndike's horror film at Alamo, not a 2017 short.
    'bad things' => 2023,
    // "Friday the 13th" (1980, Sean S. Cunningham) — the original slasher,
    // Paramount's Oct. 2 Panic double feature. Popularity picks the 2009
    // remake instead.
    'friday the 13th' => 1980,
    // "Dracula" (1931, Tod Browning) — the Bela Lugosi classic, Paramount's
    // Oct. 14 double feature. Popularity picks the 2025 Luc Besson film.
    'dracula' => 1931,
    // "Frankenstein" (1931, James Whale) — the Boris Karloff classic, same
    // Oct. 14 bill. Popularity picks the 2025 Guillermo del Toro film.
    'frankenstein' => 1931,
    // "9 to 5" (1980, Colin Higgins) — the Fonda/Tomlin/Parton comedy at
    // Alamo (the listing carries no year). Popularity picks a 2023
    // documentary short about a night-shift garbage truck instead.
    '9 to 5' => 1980,
];

function tmdb_known_year_hint($title) {
    $key = trim(mb_strtolower((string) $title));
    return TMDB_KNOWN_YEAR_HINTS[$key] ?? null;
}

/**
 * Pick the right film from a search response.
 *
 * TMDB orders by its own relevance, which is usually right and occasionally
 * badly wrong: "Willy Wonka and the Chocolate Factory" returned the 2017 Tom
 * and Jerry crossover ahead of the 1971 film, because the distributor writes
 * "and" where TMDB has "&". "MIRROR" returned Mirror Mirror (2012) ahead of
 * Tarkovsky.
 *
 * So: if any result's title matches the query exactly once punctuation and
 * ampersands are normalised away, prefer those, most popular first. Otherwise
 * keep TMDB's own ordering — a query with no exact match is one where its
 * relevance ranking is the best signal available, and sorting everything by
 * popularity would hand obscure searches to whatever blockbuster shares a word.
 *
 * Popularity itself can pick wrong between two exact matches, though:
 * "MEANTIME" matched a 2022 short over the real 1983 Mike Leigh film playing
 * that night, because the short's TMDB popularity edged out the real one's
 * (2.2 vs 1.7 — both are "Meantime", nothing else in the search response
 * tells them apart). When the caller knows who actually directed the film
 * (AFS's own screening page says so — see scraper_afs.php), a genuine
 * ambiguity like that is checked against each exact match's real director
 * before falling back to popularity.
 */
function tmdb_best(array $results, $query, $director_hint = null) {
    if (!$results) return null;

    $norm = function ($s) {
        $s = strtolower(str_replace('&', ' and ', (string)$s));
        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9]+/', ' ', $s)));
    };
    $q = $norm($query);

    $exact = [];
    foreach ($results as $r) {
        if ($norm($r['title'] ?? '') === $q) $exact[] = $r;
    }
    if (!$exact) return $results[0];

    usort($exact, fn($a, $b) => ($b['popularity'] ?? 0) <=> ($a['popularity'] ?? 0));

    if (count($exact) > 1 && $director_hint) {
        $want = trim(mb_strtolower($director_hint));
        foreach ($exact as $candidate) {
            if (empty($candidate['id'])) continue;
            $have = tmdb_movie_director((int)$candidate['id']);
            if ($have && trim(mb_strtolower($have)) === $want) return $candidate;
        }
    }

    return $exact[0];
}

/** Just the director, for disambiguating between same-titled search results
 *  — a much smaller request than the full detail fetch fetch_tmdb() makes
 *  once a match is actually chosen. */
function tmdb_movie_director($id) {
    $credits = tmdb_get('https://api.themoviedb.org/3/movie/' . $id . '/credits?api_key=' . TMDB_API_KEY);
    foreach ($credits['crew'] ?? [] as $c) {
        if (($c['job'] ?? '') === 'Director' && !empty($c['name'])) return $c['name'];
    }
    return null;
}

function tmdb_get($url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        // Wikidata rejects requests without one, and it is good manners anyway.
        CURLOPT_USERAGENT      => 'CinemaTX/1.0 (+https://cinematx.net)',
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    return $response ? json_decode($response, true) : null;
}

/**
 * The US rating out of a TMDB release_dates block. A film can hold several: THE
 * DEVILS was an R in 1971 and its director's cut an NC-17 in 2026, and Midnight
 * Cowboy went the other way. The newest cinema release wins, being the likeliest
 * version on a screen now; home video only counts when no cinema release has one.
 */
function tmdb_mpa($release_dates) {
    $best = null; $at = '';
    foreach ($release_dates['results'] ?? [] as $country) {
        if (($country['iso_3166_1'] ?? '') !== 'US') continue;
        foreach ($country['release_dates'] ?? [] as $d) {
            if (!in_array($d['certification'] ?? '', ['G', 'PG', 'PG-13', 'R', 'NC-17'], true)) continue;
            $rank = (in_array($d['type'] ?? 0, [1, 2, 3], true) ? '1' : '0') . ($d['release_date'] ?? '');
            if ($rank > $at) { $at = $rank; $best = $d['certification']; }
        }
    }
    return $best;
}

/**
 * Every film looked up so far, out of cache_tmdb.json. Read from disk once per page and
 * kept: the front page asks about 300-odd screenings, and reading the file for each of
 * them was most of the time it took to build. With a key and a row, saves that one film.
 *
 * Saving adds to what's on disk at that moment, under a lock, not to the copy in memory:
 * the cron warmer runs for minutes, and would otherwise drop whatever a visitor's page
 * saved meanwhile. Written in place, never renamed over, so the file keeps its owner.
 */
function tmdb_cache($key = null, $row = null) {
    static $all = null;
    $file = __DIR__ . '/cache_tmdb.json';
    if ($key === null && $all !== null) return $all;

    $f = @fopen($file, $key === null ? 'r' : 'c+');
    if ($f) {
        flock($f, $key === null ? LOCK_SH : LOCK_EX);
        $disk = json_decode(stream_get_contents($f), true);
        if (is_array($disk)) $all = $disk;      // unreadable: keep what we had
    }
    $all = $all ?? [];
    if ($key !== null) {
        $all[$key] = $row;
        $json = json_encode($all);
        if ($f && $json !== false) { rewind($f); ftruncate($f, 0); fwrite($f, $json); fflush($f); }
    }
    if ($f) { flock($f, LOCK_UN); fclose($f); }
    return $all;
}

/**
 * Everything we know about a title. Returns the TMDB_EMPTY shape on a miss, so
 * callers can read ['year'] without checking for null first.
 *
 * $director_hint isn't part of the cache key — it only breaks a tie between
 * two exact-title matches (see tmdb_best()), so a correctly-resolved entry
 * is exactly as correct for a caller who doesn't have a hint to offer, and
 * stays cached for them too.
 */
function fetch_tmdb($title, $year = null, $director_hint = null) {
    if (!defined('TMDB_API_KEY') || !TMDB_API_KEY) return TMDB_EMPTY;

    $title      = tmdb_query($title);
    $cache_key  = $title . '|' . ($year ?: '');   // normalised, so formats share an entry

    // Anything older than the current shape — including the bare poster URLs
    // the very first build stored — reads as a miss.
    $have = tmdb_cache()[$cache_key] ?? null;
    if (is_array($have) && ($have['v'] ?? 0) === TMDB_CACHE_V) return $have + TMDB_EMPTY;

    // Version 10 only added the rating, so an older row is topped up with that
    // one field instead of being looked up from scratch. Only from the command
    // line (the cron warmer): a visitor gets the row without its rating rather
    // than waiting on hundreds of requests. No IMDb or Wikidata id can mean a
    // TV show, whose id would fetch some unrelated movie's rating.
    if (is_array($have) && ($have['v'] ?? 0) === 9) {
        if (PHP_SAPI !== 'cli') return $have + TMDB_EMPTY;
        if (!empty($have['id']) && (!empty($have['imdb']) || !empty($have['wikidata']))) {
            $dates = tmdb_get('https://api.themoviedb.org/3/movie/' . $have['id'] . '/release_dates?api_key=' . TMDB_API_KEY);
            if (!isset($dates['results'])) return $have + TMDB_EMPTY;   // try again next run
            $have['mpa'] = tmdb_mpa($dates);
        }
        $have['v'] = TMDB_CACHE_V;
        tmdb_cache($cache_key, $have + TMDB_EMPTY);
        return $have + TMDB_EMPTY;
    }

    $search = tmdb_get(
        'https://api.themoviedb.org/3/search/movie?api_key=' . TMDB_API_KEY
        . '&query=' . urlencode($title)
        . ($year ? '&year=' . urlencode($year) : '')
    );
    if ($search === null) return TMDB_EMPTY;   // transient failure — don't cache, retry next time

    $hit = tmdb_best($search['results'] ?? [], $title, $director_hint);

    // No movie by this name at all — a real, if less common, shape for a
    // repertory screening: a documentary/limited series shown episode by
    // episode ("The Yogurt Shop Murders: Episodes 1 and 2" — no movie
    // called that, but a real 2025 TMDB series). Only tried when the
    // movie search found nothing whatsoever, so this can only turn an
    // empty result into a correct one, never override an already-found
    // movie — a title that's genuinely both a movie and a show keeps
    // matching the movie exactly as before.
    if (!$hit) {
        $tv = fetch_tmdb_tv($title, $year);
        if ($tv) {
            tmdb_cache($cache_key, $tv);
            return $tv;
        }
    }

    $out = TMDB_EMPTY;

    if ($hit) {
        $out['id']     = isset($hit['id']) ? (int)$hit['id'] : null;
        $out['poster'] = !empty($hit['poster_path'])
                       ? 'https://image.tmdb.org/t/p/w300' . $hit['poster_path'] : null;
        // release_date is "YYYY-MM-DD", and is sometimes an empty string.
        if (!empty($hit['release_date'])) $out['year'] = (int)substr($hit['release_date'], 0, 4);

        if ($out['id']) {
            $detail = tmdb_get('https://api.themoviedb.org/3/movie/' . $out['id']
                             . '?api_key=' . TMDB_API_KEY . '&append_to_response=credits,external_ids,release_dates');

            // A runtime of 0 means TMDB has no figure, not a zero-length film.
            if (!empty($detail['runtime']))  $out['runtime']  = (int)$detail['runtime'];
            if (!empty($detail['overview'])) $out['overview'] = trim($detail['overview']);

            if (!empty($detail['genres'])) {
                $names = array_column($detail['genres'], 'name');
                // Two is enough to place a film; the full list reads as a tag dump.
                $out['genres'] = implode(', ', array_slice($names, 0, 2)) ?: null;
            }

            // Co-directors are common enough to be worth keeping both.
            $dirs = [];
            foreach ($detail['credits']['crew'] ?? [] as $c) {
                if (($c['job'] ?? '') === 'Director' && !empty($c['name'])) $dirs[] = $c['name'];
            }
            if ($dirs) $out['director'] = implode(' & ', array_slice($dirs, 0, 2));

            // TMDB already returns cast in billing order, so the first three
            // are the top-billed rather than an arbitrary three.
            if (!empty($detail['credits']['cast'])) {
                $names = array_column($detail['credits']['cast'], 'name');
                $out['cast'] = implode(', ', array_slice($names, 0, 3)) ?: null;
            }

            $out['wikidata'] = $detail['external_ids']['wikidata_id'] ?? null;
            $out['imdb']     = $detail['external_ids']['imdb_id'] ?? null;
            $out['mpa']      = tmdb_mpa($detail['release_dates'] ?? []);
            $out['wiki']     = wikidata_article($out['wikidata']);
        }
    }

    tmdb_cache($cache_key, $out);

    return $out;
}

/**
 * fetch_tmdb()'s TV-show fallback — same TMDB_EMPTY shape as the movie
 * path (poster/year/runtime/overview/genres/director/cast/wiki) so
 * callers never need to know which kind of match they got. Two fields
 * are TV's closest analogue rather than a literal match: 'director'
 * becomes the show's own credited creator(s) (there's no per-show
 * "director" the way a film has one), and 'runtime' its typical episode
 * length rather than a single film's runtime — both still land in the
 * same slot every other caller already reads.
 *
 * Not cached under its own key — the caller (fetch_tmdb()) folds the
 * result into its own movie-shaped cache entry, so a title that's a show
 * and not a movie only ever needs the one cache lookup either way.
 */
function fetch_tmdb_tv($title, $year = null) {
    $search = tmdb_get(
        'https://api.themoviedb.org/3/search/tv?api_key=' . TMDB_API_KEY
        . '&query=' . urlencode($title)
        . ($year ? '&first_air_date_year=' . urlencode($year) : '')
    );
    if (!$search || empty($search['results'])) return null;

    // tmdb_best() reads ['title'] — TV search results carry the name in
    // ['name'] instead.
    $results = array_map(function ($r) {
        $r['title'] = $r['name'] ?? '';
        return $r;
    }, $search['results']);

    $hit = tmdb_best($results, $title);
    if (!$hit) return null;

    $out = TMDB_EMPTY;
    $out['id']     = isset($hit['id']) ? (int) $hit['id'] : null;
    $out['poster'] = !empty($hit['poster_path'])
                   ? 'https://image.tmdb.org/t/p/w300' . $hit['poster_path'] : null;
    if (!empty($hit['first_air_date'])) $out['year'] = (int) substr($hit['first_air_date'], 0, 4);

    if ($out['id']) {
        $detail = tmdb_get('https://api.themoviedb.org/3/tv/' . $out['id']
                         . '?api_key=' . TMDB_API_KEY . '&append_to_response=credits,external_ids');

        if (!empty($detail['episode_run_time'][0])) $out['runtime'] = (int) $detail['episode_run_time'][0];
        if (!empty($detail['overview'])) $out['overview'] = trim($detail['overview']);

        if (!empty($detail['genres'])) {
            $names = array_column($detail['genres'], 'name');
            $out['genres'] = implode(', ', array_slice($names, 0, 2)) ?: null;
        }

        if (!empty($detail['created_by'])) {
            $names = array_column($detail['created_by'], 'name');
            $out['director'] = implode(' & ', array_slice($names, 0, 2)) ?: null;
        }

        if (!empty($detail['credits']['cast'])) {
            $names = array_column($detail['credits']['cast'], 'name');
            $out['cast'] = implode(', ', array_slice($names, 0, 3)) ?: null;
        }

        $out['wiki'] = wikidata_article($detail['external_ids']['wikidata_id'] ?? null);
    }

    return $out;
}

/**
 * The English Wikipedia article for a Wikidata entity, or null.
 * Films without an English article — plenty of the repertory programme — simply
 * get no link rather than one pointing somewhere approximate.
 */
function wikidata_article($qid) {
    if (!$qid) return null;
    $d = tmdb_get('https://www.wikidata.org/w/api.php?action=wbgetentities&format=json'
                . '&props=sitelinks/urls&sitefilter=enwiki&ids=' . urlencode($qid));
    return $d['entities'][$qid]['sitelinks']['enwiki']['url'] ?? null;
}

/** Kept for callers that only want the artwork. */
function fetch_tmdb_poster($title, $year = null) {
    return fetch_tmdb($title, $year)['poster'];
}

// ── Manual film lookup (Film Forecast "add a film" search) ──────────────
//
// A film mentioned on the episode that isn't actually screening anywhere
// this week — nothing to scrape a title from, so this is a human picking
// an exact match by hand instead of tmdb_best() picking one from a title
// string. Small, deliberately separate from the fetch_tmdb() family
// above: no cache (this only ever runs from an admin typing/clicking,
// never a page render), and no title-matching ambiguity to resolve since
// the id is already exact.

/** Up to 8 candidates for a search box's dropdown — id, title, year, a
 *  small poster thumb. Nothing else: full detail is only worth fetching
 *  for whichever one is actually picked (tmdb_movie_by_id() below). */
function tmdb_search_movies($query) {
    if (!defined('TMDB_API_KEY') || !TMDB_API_KEY) return [];
    $query = trim((string) $query);
    if ($query === '') return [];

    $search = tmdb_get(
        'https://api.themoviedb.org/3/search/movie?api_key=' . TMDB_API_KEY
        . '&query=' . urlencode($query)
    );

    $results = [];
    foreach (array_slice($search['results'] ?? [], 0, 8) as $r) {
        if (empty($r['id']) || empty($r['title'])) continue;
        $results[] = [
            'id'     => (int) $r['id'],
            'title'  => $r['title'],
            'year'   => !empty($r['release_date']) ? (int) substr($r['release_date'], 0, 4) : null,
            'poster' => !empty($r['poster_path']) ? 'https://image.tmdb.org/t/p/w92' . $r['poster_path'] : null,
        ];
    }
    return $results;
}

/**
 * Everything forecast_build_chapter_card() needs for one exact film, by
 * TMDB id — the admin already resolved which film this is by picking it
 * out of tmdb_search_movies()'s results, so there's no title/year/
 * director ambiguity left the way fetch_tmdb()'s tmdb_best() has to
 * resolve for a scraped listing. One request covers it: /movie/{id} with
 * credits+external_ids appended is everything fetch_tmdb() otherwise
 * needs a separate search *and* detail call for.
 */
function tmdb_movie_by_id($id) {
    if (!defined('TMDB_API_KEY') || !TMDB_API_KEY) return null;
    $id = (int) $id;
    if (!$id) return null;

    $detail = tmdb_get(
        'https://api.themoviedb.org/3/movie/' . $id
        . '?api_key=' . TMDB_API_KEY . '&append_to_response=credits,external_ids'
    );
    if (empty($detail['id'])) return null;

    $out = [
        'id'       => (int) $detail['id'],
        'title'    => $detail['title'] ?? '',
        'poster'   => !empty($detail['poster_path']) ? 'https://image.tmdb.org/t/p/w300' . $detail['poster_path'] : null,
        'year'     => !empty($detail['release_date']) ? (int) substr($detail['release_date'], 0, 4) : null,
        'runtime'  => !empty($detail['runtime']) ? (int) $detail['runtime'] : null,
        'overview' => !empty($detail['overview']) ? trim($detail['overview']) : null,
        'genres'   => null,
        'director' => null,
        'cast'     => null,
        'wiki'     => null,
    ];

    if (!empty($detail['genres'])) {
        $names = array_column($detail['genres'], 'name');
        $out['genres'] = implode(', ', array_slice($names, 0, 2)) ?: null;
    }

    $dirs = [];
    foreach ($detail['credits']['crew'] ?? [] as $c) {
        if (($c['job'] ?? '') === 'Director' && !empty($c['name'])) $dirs[] = $c['name'];
    }
    if ($dirs) $out['director'] = implode(' & ', array_slice($dirs, 0, 2));

    if (!empty($detail['credits']['cast'])) {
        $names = array_column($detail['credits']['cast'], 'name');
        $out['cast'] = implode(', ', array_slice($names, 0, 3)) ?: null;
    }

    $out['wiki'] = wikidata_article($detail['external_ids']['wikidata_id'] ?? null);

    return $out;
}
