<?php
// ═══════════════════════════════════════════════════════════════════════════
//  The landing search's index — every film on The List, as JSON
//
//  One row per film with its showings folded in, small enough to send whole,
//  so the page filters as you type without a request per keystroke. Fetched
//  the first time the search box is touched, never on page load.
// ═══════════════════════════════════════════════════════════════════════════
require dirname(__DIR__) . '/v7/_lib.php';

$now   = $CTX_NOW;
$films = ctx_enrich(fetch_all_screenings($conn, $now, $now + CTX_LOOKAHEAD_DAYS * 86400));

$today    = date('Ymd', $now);
$tomorrow = date('Ymd', strtotime('tomorrow', $now));

$index = [];
foreach ($films as $f) {
    $key = ctx_slug($f['display_title']) . '|' . ($f['year'] ?? '');
    if (!isset($index[$key])) {
        $index[$key] = [
            'title'    => $f['display_title'],
            'year'     => $f['year'],
            'director' => $f['director'],
            'cast'     => $f['cast'],
            'series'   => $f['series'],
            'poster'   => $f['poster'],
            'shows'    => [],
        ];
    }
    $day = date('Ymd', $f['timestamp']);
    $index[$key]['shows'][] = [
        'day'    => $day === $today ? 'Today' : ($day === $tomorrow ? 'Tomorrow' : date('D j M', $f['timestamp'])),
        'time'   => date('g:ia', $f['timestamp']),
        'venue'  => ctx_venue_short($f['venue']),
        'place'  => $f['location'],
        'format' => $f['format'] ?? null,
        'url'    => $f['url'] ?? null,
    ];
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, max-age=300');
echo json_encode(array_values($index), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
