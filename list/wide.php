<?php
// ═══════════════════════════════════════════════════════════════════════════
//  New releases, for the front page's Now Playing. The List leaves them out
//  (scraper_alamo.php says why), so they're kept apart, in a file of their own.
//
//  Alamo only: it's the one Austin chain with a schedule we can read.
// ═══════════════════════════════════════════════════════════════════════════
require_once __DIR__ . '/scraper_alamo.php';
require_once __DIR__ . '/tmdb.php';

const WIDE_FIELDS = ['poster', 'year', 'runtime', 'overview', 'genres', 'director', 'cast', 'wiki', 'wikidata', 'imdb', 'mpa'];

/** Every new release on sale, each with its showings: [{t, loc}, …] in order. */
function fetch_wide_releases($force = false) {
    return ctx_cached_scrape('cache_alamo_wide.json', 6 * 3600, 'fetch_wide_releases_scrape', $force);
}

function fetch_wide_releases_scrape() {
    $data = alamo_feed();
    if (!$data) return [];
    $cinemas = array_column($data['market'][0]['cinemas'] ?? [], 'name', 'id');

    $shows = [];
    foreach ($data['sessions'] as $s) {
        if (($s['status'] ?? '') !== 'ONSALE' || !empty($s['isHidden']) || empty($s['showTimeClt'])) continue;
        $t = strtotime($s['showTimeClt'] . ' America/Chicago');
        if ($t) $shows[$s['presentationSlug'] ?? ''][] = ['t' => $t, 'loc' => $cinemas[$s['cinemaId'] ?? ''] ?? ''];
    }

    $films = [];
    foreach ($data['presentations'] as $p) {
        $slug  = $p['slug'] ?? '';
        $title = trim((string)($p['show']['title'] ?? ''));
        if ($title === '' || empty($shows[$slug]) || !in_array('first-run', (array)($p['presentationAttributeSlugs'] ?? []), true)) continue;
        usort($shows[$slug], fn($a, $b) => $a['t'] <=> $b['t']);
        $known = wide_lookup($title);
        $films[] = [
            'title'    => $title,
            'url'      => 'https://drafthouse.com/austin/show/' . rawurlencode($slug),
            'venue'    => 'Alamo Drafthouse',
            'source'   => 'official',
            'poster'   => $known['poster'] ?? alamo_poster_url($p['show']['posterImages'][0]['uri'] ?? null),
            'mpa'      => $known['mpa'] ?? ($p['show']['certification'] ?? null),
            'overview' => $known['overview'] ?? (alamo_plain_text($p['show']['headline'] ?? '') ?: null),
            'showings' => $shows[$slug],
        ] + array_intersect_key($known, array_flip(WIDE_FIELDS));
    }
    return $films;
}

/**
 * A new release is this year's film of that name, or next to it, never an older one
 * that shares the title. An anniversary run is the old film, and says so by its year.
 */
function wide_lookup($title) {
    if (preg_match('/^(.+?):?\s+\d+(st|nd|rd|th)\s+anniversary\b/i', $title, $m)) {
        return array_filter(fetch_tmdb($m[1]));
    }
    $y = (int)date('Y');
    foreach ([$y, $y - 1, $y + 1] as $year) {
        $hit = fetch_tmdb($title, $year);
        if (!empty($hit['poster']) && abs((int)$hit['year'] - $y) <= 1) return array_filter($hit);
    }
    return [];
}

/**
 * [the $n playing most over the next week, everything else], both looked up and
 * holding only showings still to come. `timestamp` and `location` are the next one's.
 */
function ctx_wide_releases($now, $n = 8) {
    $films = [];
    foreach (fetch_wide_releases() as $f) {
        $f['showings'] = array_values(array_filter($f['showings'], fn($s) => $s['t'] > $now && $s['t'] < $now + CTX_LOOKAHEAD_DAYS * 86400));
        if (!$f['showings']) continue;
        $f['timestamp'] = $f['showings'][0]['t'];
        $f['location']  = $f['showings'][0]['loc'];
        $f['week']      = count(array_filter($f['showings'], fn($s) => $s['t'] < $now + 7 * 86400));
        $films[] = $f;
    }
    $films = ctx_enrich($films);
    usort($films, fn($a, $b) => $b['week'] <=> $a['week']);
    $new = fn($f) => !$f['year'] || $f['year'] >= date('Y', $now) - 1;
    $top = array_slice(array_values(array_filter($films, fn($f) => $new($f) && $f['week'] > 0 && $f['poster'])), 0, $n);
    $had = array_column($top, 'url');
    return [$top, array_values(array_filter($films, fn($f) => !in_array($f['url'], $had, true)))];
}
