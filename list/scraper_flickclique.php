<?php
require_once __DIR__ . '/cache.php';

// ═══════════════════════════════════════════════════════════════════════════
//  Flick Clique — Austin
//
//  A monthly classic-film series, usually outdoors at The Sekrit Theater but
//  not always (Metropolis went to Hyperreal), roughly a screening a month
//  rather than the near-daily volume every other source here has. A
//  server-rendered Squarespace "Simple List" block: one <li class="list-item">
//  per screening, a title, and a description of one-line paragraphs.
//
//  The wording of those lines changes. Until late 2026 it was "9/7/26" and
//  "Doors at 7:30, Movie at sunset"; since then "Monday, January 4, 2027",
//  "Where: ..." and "Time: 7:00 p.m.". Both are read. An upcoming item that
//  matches neither is logged, because the failure is otherwise silent: the
//  series just disappears from The List.
// ═══════════════════════════════════════════════════════════════════════════

const FLICKCLIQUE_URL      = 'https://www.flickclique.org/austin-flick-clique';
const FLICKCLIQUE_VENUE    = 'Flick Clique';
const FLICKCLIQUE_LOCATION = 'Sekrit Theater';

function fetch_flickclique_films($force = false) {
    return ctx_cached_scrape('cache_flickclique.json', 6 * 3600, 'fetch_flickclique_films_scrape', $force);
}

function fetch_flickclique_films_scrape() {
    $ch = curl_init(FLICKCLIQUE_URL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; CinemaTX/1.0)',
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);
    if (!$html) return [];

    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML($html);
    libxml_clear_errors();

    $xpath = new DOMXPath($dom);
    $items = $xpath->query(
        '//li[contains(concat(" ",normalize-space(@class)," ")," list-item ")]'
        . '[.//h2[contains(@class,"list-item-content__title")]]'
    );

    $films = [];
    $tz    = new DateTimeZone('America/Chicago');
    $now   = time();

    foreach ($items as $item) {
        $title_node = $xpath->query('.//h2[contains(@class,"list-item-content__title")]', $item)->item(0);
        if (!$title_node) continue;
        $title = trim($title_node->textContent);
        if ($title === '') continue;

        $paras = $xpath->query('.//div[contains(@class,"list-item-content__description")]//p', $item);
        $day   = null;    // Y-m-d
        $time  = null;    // [hour, minute], 24-hour
        $where = null;
        $lines = [];
        foreach ($paras as $p) {
            // "Where", "Time" and the rest share one paragraph, split by <br>,
            // which textContent alone would run together.
            foreach (iterator_to_array($xpath->query('.//br', $p)) as $br) {
                $br->parentNode->replaceChild($dom->createTextNode("\n"), $br);
            }
            array_push($lines, ...explode("\n", $p->textContent));
        }
        foreach ($lines as $line) {
            $text = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $line));
            if ($day === null && preg_match('#^(\d{1,2})/(\d{1,2})/(\d{2,4})$#', $text, $m)) {
                $year = strlen($m[3]) === 2 ? '20' . $m[3] : $m[3];
                $day  = sprintf('%04d-%02d-%02d', $year, $m[1], $m[2]);
            } elseif ($day === null && preg_match('/^(?:[a-z]+day,?\s+)?([a-z]+ \d{1,2}, \d{4})$/i', $text, $m)
                      && ($d = DateTime::createFromFormat('!F j, Y', $m[1], $tz))) {
                $day = $d->format('Y-m-d');
            }
            // An hour with no am/pm is an evening one: these are movie nights.
            if ($time === null && preg_match('/(?:Doors at|Time:)\s*(\d{1,2})(?::(\d{2}))?\s*([ap])?/i', $text, $m)) {
                $hour = (int) $m[1] % 12;
                if (strtolower($m[3] ?? '') !== 'a') $hour += 12;
                $time = [$hour, (int) ($m[2] ?? 0)];
            }
            if ($where === null && preg_match('/^Where:\s*(.+)$/i', $text, $m)) {
                $where = trim(preg_replace('/^The\s+/i', '', $m[1]));
            }
        }
        if (!$day || !$time) {
            if ($day && $day >= date('Y-m-d', $now)) error_log("flickclique: no time found for upcoming \"$title\" ($day)");
            continue;
        }

        $dt        = new DateTime($day, $tz);
        $dt->setTime($time[0], $time[1]);
        $timestamp = $dt->getTimestamp();

        // The page keeps the whole year's schedule up at once, past
        // screenings included — filter_screenings() downstream would drop
        // them anyway, but skip early rather than resolving a Facebook link
        // and TMDB match for something that can never show.
        if ($timestamp < $now - 86400) continue;

        $films[] = [
            'title'        => $title,
            'venue'        => FLICKCLIQUE_VENUE,
            // ctx_bits()/ctx_screening_hover() join venue+location for every
            // source, so "Flick Clique, Sekrit Theater" comes for free in the
            // row/in-depth/hover views. The List's own poster card shows just
            // the location instead — see list/index.php.
            'location'     => $where ?: FLICKCLIQUE_LOCATION,
            // No dedicated per-screening page, cash-at-the-door with no
            // booking system — every screening just links to Flick Clique's
            // one page, easy enough to find the current listing from there.
            'url'          => FLICKCLIQUE_URL,
            'timestamp'    => $timestamp,
            'display_date' => $dt->format('D, M j · g:ia'),
        ];
    }

    return $films;
}
