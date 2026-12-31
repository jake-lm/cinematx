<?php
// How far ahead The List (and the Calendar view) looks. Read by the pages
// themselves, the cache warmer and Hyperreal's month-spill check — places
// that each used to carry their own hardcoded 8 and would quietly disagree
// the moment one changed.
const CTX_LOOKAHEAD_DAYS = 28;

require_once __DIR__ . '/scraper_paramount.php';
require_once __DIR__ . '/scraper_afs.php';
require_once __DIR__ . '/scraper_hyperreal.php';
require_once __DIR__ . '/scraper_alamo.php';
require_once __DIR__ . '/scraper_fathom.php';
require_once __DIR__ . '/scraper_flickclique.php';
require_once __DIR__ . '/scraper_weluvvideo.php';
require_once __DIR__ . '/tmdb.php';
require_once __DIR__ . '/rt.php';
require_once __DIR__ . '/imdb.php';

// Hand-written descriptions, keyed by lowercased listing title, for screenings
// where no source's own text fits: a scraped page describes one film out of a
// program, or nothing exists at all. Applied last in fetch_all_screenings(),
// so it beats whatever TMDB or a venue's own page supplied. Add to this list
// as they turn up.
const CTX_KNOWN_OVERVIEWS = [
    // Hyperreal's page for this only describes the first film in the
    // program (a documentary about a Florida college), not the screening
    // as a whole.
    'texas tribune festival' => 'A collection of documentary features and featurettes focused on the politics of the US and Texas.',
];

function ctx_known_overview($title) {
    $key = trim(mb_strtolower((string) $title));
    return CTX_KNOWN_OVERVIEWS[$key] ?? null;
}

function filter_screenings($films, $now, $end) {
    $out = array_values(array_filter($films, function($f) use ($now, $end) {
        return isset($f['timestamp']) && $f['timestamp'] >= $now && $f['timestamp'] <= $end;
    }));
    usort($out, fn($a, $b) => $a['timestamp'] <=> $b['timestamp']);
    return $out;
}

// Merges official venue listings (scraped) with user-submitted screenings
// (events table) into one chronological array, filtered to [$now, $end].
// $force re-scrapes regardless of TTL. Only the warm script passes it — page
// requests must never trigger a forced scrape.
function fetch_all_screenings($conn, $now, $end, $force = false) {
    $sources = [
        ['films' => filter_screenings(fetch_paramount_films($force), $now, $end), 'venue' => 'Paramount Theatre'],
        ['films' => filter_screenings(fetch_afs_films($force),       $now, $end), 'venue' => 'Austin Film Society'],
        ['films' => filter_screenings(fetch_hyperreal_films($force), $now, $end), 'venue' => 'Hyperreal Film Club'],
        // Five Austin locations under one venue name, so the filter bar gets
        // one chip rather than five. Which location is carried per screening.
        ['films' => filter_screenings(fetch_alamo_films($force),     $now, $end), 'venue' => 'Alamo Drafthouse'],
        // Fathom Events — parked, not removed. Uncomment to bring it back;
        // everything downstream (ctx_fold_venue('Fathom Events', …) in
        // v7/index.php and list/index.php, scraper_fathom.php itself) is
        // untouched and ready — this array entry was always the single
        // point deciding whether Fathom's screenings exist at all.
        // ['films' => filter_screenings(fetch_fathom_films($force), $now, $end), 'venue' => 'Fathom Events'],
        ['films' => filter_screenings(fetch_flickclique_films($force), $now, $end), 'venue' => 'Flick Clique'],
        ['films' => filter_screenings(fetch_weluvvideo_films($force), $now, $end), 'venue' => 'We Luv Video'],
    ];
    $all_films = [];
    foreach ($sources as $src) {
        foreach ($src['films'] as $film) {
            $film['venue']    = $src['venue'];
            $film['source']   = 'official';
            $film['location'] = $film['location'] ?? null;

            if (empty($film['no_tmdb'])) {
                // A year the venue itself supplied (the Paramount's ticket
                // page states one for every film) or printed at the end of
                // the title — "It (2017)", "The Omen (1976)" — is exactly
                // what tells apart the many films sharing a name. It goes to
                // TMDB as a year filter and comes off the search text, since
                // a bare "Friday the 13th" picks the 2009 remake on
                // popularity alone.
                $lookup = $film['title'];
                $year   = $film['year_hint'] ?? null;
                if (preg_match('/^(.*\S)\s*\(((?:19|20)\d{2})\)\s*$/u', $lookup, $ym)) {
                    $lookup = $ym[1];
                    $year   = $year ?: (int)$ym[2];
                }
                // A hand-curated fallback for when neither of the above
                // caught it — currently only the Paramount classics whose
                // real year would otherwise come from a ticket page this
                // server can't reach (see tmdb_known_year_hint()).
                $year = $year ?: tmdb_known_year_hint($lookup);
                // director_hint is AFS-only for now (see scraper_afs.php) —
                // absent for every other venue, so this is a no-op there.
                $tmdb = fetch_tmdb($lookup, $year, $film['director_hint'] ?? tmdb_known_director_hint($film['title']));
                $film['poster']   = $tmdb['poster'];
                $film['year']     = $tmdb['year'];
                $film['runtime']  = $tmdb['runtime'];
                $film['overview'] = $tmdb['overview'];
                $film['genres']   = $tmdb['genres'];
                $film['director'] = $tmdb['director'];
                $film['cast']     = $tmdb['cast'];
                $film['wiki']     = $tmdb['wiki'];
                // Only trusted when TMDB also had a poster for the match —
                // a poster-less hit is the shape a stray title match takes
                // (see the Alamo block below), and a wrong film's score is
                // worse than none.
                $film['wikidata'] = !empty($tmdb['poster']) ? $tmdb['wikidata'] : null;
                $film['imdb']     = !empty($tmdb['poster']) ? $tmdb['imdb']     : null;
                $film['mpa']      = !empty($tmdb['poster']) ? $tmdb['mpa']      : null;

                // TMDB found genuinely nothing — not a wrong match to
                // correct (that's TMDB_KNOWN_DIRECTOR_HINTS's job), a real
                // miss, e.g. a local premiere or filmmaker Q&A no TMDB entry
                // could ever match. Falls back to AFS's own screening page
                // (see scraper_afs.php's afs_ fields, already fetched for
                // every AFS film regardless) rather than showing a blank
                // card. year/genres/cast/wiki have no AFS equivalent and
                // stay absent, same as a curated shorts program below.
                if (empty($film['poster']) && !empty($film['afs_poster'])) {
                    $film['poster']   = $film['afs_poster'];
                    $film['director'] = $film['director'] ?: $film['afs_director'];
                    $film['runtime']  = $film['runtime']  ?: $film['afs_runtime'];
                    $film['overview'] = $film['overview'] ?: $film['afs_overview'];
                }

                // The Paramount's feed always carries a real poster of its
                // own, and its ticket page a year, runtime, director and
                // synopsis (see scraper_paramount.php) — better than a blank
                // card for a TMDB miss, e.g. a live conversation or a
                // movie-riffing show billed under a film's name. Only when
                // TMDB found none: what TMDB did find is what every other
                // venue's listing uses.
                if (empty($film['poster']) && !empty($film['paramount_poster'])) {
                    $film['poster']   = $film['paramount_poster'];
                    $film['year']     = $film['year']     ?: ($film['paramount_year']     ?? null);
                    $film['runtime']  = $film['runtime']  ?: ($film['paramount_runtime']  ?? null);
                    $film['director'] = $film['director'] ?: ($film['paramount_director'] ?? null);
                    $film['overview'] = $film['overview'] ?: ($film['paramount_overview'] ?? null);
                }

                // Same idea for Hyperreal, but there's nothing to borrow a
                // poster from — they never supply one at all, unlike AFS —
                // so this falls back to the club's own logo instead (see
                // HYPERREAL_LOGO) rather than leaving a blank card. The
                // description usually IS on their own event page though,
                // fetched lazily here since most Hyperreal screenings are
                // real films that resolve on TMDB and never need it.
                if (empty($film['poster']) && $film['venue'] === 'Hyperreal Film Club') {
                    $detail = fetch_hyperreal_detail($film['url']);
                    if (!empty($detail['overview'])) $film['overview'] = $detail['overview'];
                    $film['poster'] = HYPERREAL_LOGO;
                }

                // Alamo's schedule feed already carries a synopsis, runtime
                // and poster for every presentation (see scraper_alamo.php),
                // and for its own series — Video Vortex's "Mystery
                // Transmission", a themed marathon, an interactive game show
                // — it is the only description that exists; TMDB has no
                // entry to find. Two separate checks: a whole-record miss
                // (no poster) takes the poster and runtime, and a synopsis
                // is borrowed whenever TMDB left it empty — including for a
                // TMDB match that has a poster but no synopsis.
                if ($film['venue'] === 'Alamo Drafthouse') {
                    if (empty($film['poster']) && !empty($film['alamo_poster'])) {
                        $film['poster']  = $film['alamo_poster'];
                        $film['runtime'] = $film['runtime'] ?: ($film['alamo_runtime'] ?? null);
                        // A TMDB record with a year but no poster is a stray
                        // title match, not this screening ("Mystery Voyage"
                        // came back as a 2006 film beside Alamo's own
                        // "1960s children's film" description). A year
                        // printed in the title itself is still picked up
                        // later, by ctx_enrich().
                        $film['year'] = null;
                    }
                    if (empty($film['overview']) && !empty($film['alamo_overview'])) {
                        $film['overview'] = $film['alamo_overview'];
                    }
                }

                // We Luv Video's own flyer/synopsis is deliberately NOT
                // merged in here, unlike every other venue's fallback above.
                // Applying it this early, before a title's ever had a chance
                // at ctx_enrich()'s cleaned-title second try, would set
                // $film['poster'] and make that step's own "already matched"
                // check skip right past it — costing a real TMDB poster for
                // something like "We Luv Video Clerks Presents: Magic
                // (1978)", whose raw title fails here only because of the
                // still-attached "Clerks Presents:" prefix. See ctx_enrich()
                // in v7/screenings.php, where this fallback is applied last
                // instead, once that second chance has had its shot.
            } else {
                // A curated shorts anthology (see afs_is_short_program()) —
                // TMDB has no correct entry to borrow from, so only what the
                // scraper already found off AFS's own page (poster,
                // "Various" as director, runtime, synopsis) survives;
                // everything else stays absent rather than showing a guess.
                $film['year']   = null;
                $film['genres'] = null;
                $film['cast']   = null;
                $film['wiki']   = null;
            }

            if ($known = ctx_known_overview($film['title'])) $film['overview'] = $known;

            $all_films[] = $film;
        }
    }

    // Joined against users.admin so an admin-added screening (see
    // _admin/events.php) reads as 'source' => 'admin' rather than 'user' —
    // the one thing that lets it into Instagram's arthouse pipeline
    // (list/instagram.php's ig_arthouse_films()) and keeps a real member
    // submission out of it, without a schema change either way.
    $events_q = $conn->prepare(
        "SELECT e.id, e.title, e.director, e.year, e.runtime, e.genres, e.poster, e.screentime, e.location, e.ticket_url, e.synopsis, u.admin
         FROM events e
         LEFT JOIN users u ON u.id = e.uid
         WHERE e.active = 1 AND e.screentime >= :now AND e.screentime <= :end
         ORDER BY e.screentime ASC"
    );
    $events_q->execute([':now' => $now, ':end' => $end]);
    foreach ($events_q->fetchAll(PDO::FETCH_ASSOC) as $event) {
        $all_films[] = [
            'title'     => $event['title'],
            'timestamp' => (int)$event['screentime'],
            'venue'     => $event['location'],
            'poster'    => $event['poster'] ? '/uploads/events/' . $event['poster'] : null,
            // A ticket link (see _admin/events.php) behaves exactly like a
            // scraped screening's own url — clicking through from anywhere
            // on the site goes straight to it. Without one, the fallback is
            // this listing's own page, same as always.
            'url'       => $event['ticket_url'] ?: ('/events/?id=' . $event['id']),
            'source'    => !empty($event['admin']) ? 'admin' : 'user',
            // Members submit a title and a time, not a filmography — none
            // of these extra fields exist on that flow, only
            // _admin/events.php's. The renderer omits whatever is null
            // rather than showing a gap.
            'year'      => $event['year'] ?: null,
            'runtime'   => $event['runtime'] ?: null,
            'location'  => null,
            'overview'  => $event['synopsis'] ?: null,
            'genres'    => $event['genres'] ?: null,
            'director'  => $event['director'] ?: null,
            'cast'      => null,
            'wiki'      => null,
        ];
    }

    usort($all_films, fn($a, $b) => $a['timestamp'] <=> $b['timestamp']);
    return $all_films;
}
