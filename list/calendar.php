<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Add to calendar: one showing as a calendar file (Apple, Outlook, most
//  others), or with ?to=google, on to Google Calendar with the details filled in.
//
//  ?id= is a ctx_show_id(), looked up in the listings, so nothing in the event
//  is ever taken from the address itself.
// ═══════════════════════════════════════════════════════════════════════════
require dirname(__DIR__) . '/v7/_lib.php';

$id   = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$show = null;
if (preg_match('/^[a-z0-9-]*\.[a-z0-9-]*\.[a-z0-9-]*\.(\d{9,10})$/', $id, $m)) {
    foreach (ctx_enrich(fetch_all_screenings($conn, (int)$m[1], (int)$m[1])) as $f) {
        if (ctx_show_id($f['display_title'], $f['venue'], $f['location'] ?? '', $f['timestamp']) === $id) { $show = $f; break; }
    }
}
if (!$show) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('That showing isn’t on The List any more. Check with the theatre.');
}

$start = $show['timestamp'];
$end   = $start + ((int)$show['runtime'] ?: CTX_USUAL_RUNTIME) * 60;
$place = implode(', ', array_filter([$show['venue'], $show['location'] ?? null]));
$where = $place;
foreach (require dirname(__DIR__) . '/v7/_places.php' as $p) {
    foreach ($p['shows'] as [$venue, $loc]) {
        if ($show['venue'] === $venue && ($loc === null || ($show['location'] ?? '') === $loc)) $where = $place . ', ' . $p['address'];
    }
}
$url  = (string)($show['url'] ?? '');
if ($url !== '' && $url[0] === '/') $url = ctx_url($url);
$note = trim(($url !== '' ? "$url\n\n" : '') . 'Times can change, so check with the theatre before you go.');
$utc  = fn($t) => gmdate('Ymd\THis\Z', $t);

if (($_GET['to'] ?? '') === 'google') {
    header('Location: https://calendar.google.com/calendar/render?' . http_build_query([
        'action' => 'TEMPLATE', 'text' => $show['display_title'], 'dates' => $utc($start) . '/' . $utc($end),
        'details' => $note, 'location' => $where, 'ctz' => 'America/Chicago',
    ], '', '&', PHP_QUERY_RFC3986));
    exit;
}

// The format's own rules: these characters escaped, lines of 75 bytes at most.
$text = fn($s) => str_replace(["\\", ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n', '\n'], $s);
$fold = function ($line) {
    $out = '';
    while (strlen($line) > 73) {
        $cut  = mb_strcut($line, 0, 73, 'UTF-8');
        $out .= $cut . "\r\n ";
        $line = substr($line, strlen($cut));
    }
    return $out . $line . "\r\n";
};
$lines = [
    'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Cinema Texas//The List//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
    'BEGIN:VEVENT',
    'UID:' . sha1($id) . '@cinematx.net',
    'DTSTAMP:' . $utc(time()),
    'DTSTART:' . $utc($start),
    'DTEND:' . $utc($end),
    'SUMMARY:' . $text($show['display_title']),
    'LOCATION:' . $text($where),
    'DESCRIPTION:' . $text($note),
];
if ($url !== '' && filter_var($url, FILTER_VALIDATE_URL)) $lines[] = 'URL:' . $url;
$lines[] = 'END:VEVENT';
$lines[] = 'END:VCALENDAR';

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="' . (ctx_slug($show['display_title']) ?: 'screening') . '.ics"');
echo implode('', array_map($fold, $lines));
