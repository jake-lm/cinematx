<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Film and photography classes around Austin, for the front page's Classes &
//  Workshops (v7/_classes.php).
//
//  Two places publish dates we can read: the Austin School of Film's class list
//  and Precision Camera's public Google Calendar. Each is read once a day. Then
//  there are the ones people send in (the `classes` table; bin/setup-classes.php).
//  Austin Public posts courses but no dates, so the section just points to it.
//
//  A class: t (when it starts), day ("Jan 9–10"), title, kind ("Weekend workshop"),
//  time, where, by, url, left ('full', 'few' or ''), video (false for photography).
// ═══════════════════════════════════════════════════════════════════════════
require_once __DIR__ . '/cache.php';

const CLASSES_TTL       = 86400;
const CLASSES_AHEAD     = 75;        // days
const CLASSES_ASOF      = 'https://www.motionmediaarts.org/whats-coming-up';
const CLASSES_PRECISION = 'https://www.precision-camera.com/class-calendar/';
const CLASSES_PRECISION_ICS = 'https://calendar.google.com/calendar/ical/precision.camera.video%40gmail.com/public/basic.ics';

/** What the two places have, as last read: [place => classes]. */
function ctx_classes_read() {
    return [
        'Austin School of Film' => ctx_cached_scrape('cache_classes_asof.json', CLASSES_TTL, fn() => classes_asof(classes_get(CLASSES_ASOF))),
        'Precision Camera'      => ctx_cached_scrape('cache_classes_precision.json', CLASSES_TTL, fn() => classes_precision(classes_get(CLASSES_PRECISION_ICS), time())),
    ];
}

/** Everything still to come, soonest first. */
function ctx_classes($conn, $now) {
    $all = array_merge(...array_values(ctx_classes_read()));
    try {
        $q = $conn->prepare("SELECT title, teacher, location, starts, url FROM `classes` WHERE active = 1 AND starts > ? ORDER BY starts LIMIT 100");
        $q->execute([$now]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $c) $all[] = [
            't' => (int)$c['starts'], 'day' => date('M j', $c['starts']), 'title' => $c['title'], 'kind' => '', 'time' => str_replace(':00', '', date('g:ia', $c['starts'])),
            'where' => $c['location'], 'by' => $c['teacher'], 'url' => $c['url'], 'left' => '', 'video' => true, 'sent' => true,
        ];
    } catch (PDOException $e) { /* the table isn't there until bin/setup-classes.php has run */ }
    $all = array_filter($all, fn($c) => $c['t'] > $now && $c['t'] < $now + CLASSES_AHEAD * 86400);
    usort($all, fn($a, $b) => $a['t'] <=> $b['t']);
    return $all;
}

/** How many are waiting for an admin. */
function ctx_classes_waiting($conn, $now) {
    try {
        $q = $conn->prepare("SELECT COUNT(*) FROM `classes` WHERE active = 2 AND starts > ?");
        $q->execute([$now]);
        return (int)$q->fetchColumn();
    } catch (PDOException $e) { return 0; }
}

function classes_get($url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 25, CURLOPT_ENCODING => '',
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; CinemaTX/1.0; +https://cinematx.net)',
        CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
    ]);
    $body = curl_exec($ch);
    $ok   = curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200;
    curl_close($ch);
    return $ok ? (string)$body : '';
}

/** "6:30–8:30pm" → 18:30 on that day. The first time takes the second's am or pm if it hasn't its own. */
function classes_at($day, $time) {
    if (!preg_match('/(\d{1,2})(?::(\d\d))?\s*(am|pm)?\s*(?:[–—-]\s*\d{1,2}(?::\d\d)?\s*(am|pm))?/i', $time, $m)) return strtotime($day . ' 12:00 America/Chicago');
    return strtotime("$day $m[1]:" . (($m[2] ?? '') ?: '00') . (($m[3] ?? '') ?: ($m[4] ?? 'pm')) . ' America/Chicago');
}

function classes_asof($html) {
    if ($html === '') return [];
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
    $x    = new DOMXPath($dom);
    $has  = fn($c) => "contains(concat(' ', normalize-space(@class), ' '), ' $c ')";
    $text = fn($c, $row) => trim(preg_replace('/\s+/u', ' ', $x->evaluate("string(.//*[" . $has($c) . "][1])", $row)));
    $out  = [];
    foreach ($x->query('//*[' . $has('tcc-month') . ']') as $month) {
        $year = preg_match('/\b(20\d\d)\b/', $text('tcc-month-title', $month), $m) ? $m[1] : null;
        foreach ($x->query('.//*[' . $has('tcc-row') . ' and @data-rtype="class"]', $month) as $row) {
            $title = $text('tcc-row-title', $row);
            if ($title === '' || !preg_match('/^([A-Z][a-z]{2})[a-z]*\.? (\d{1,2}(?:\s*–\s*(?:[A-Z][a-z]{2} )?\d{1,2})?)/u', $text('tcc-date', $row), $d)) continue;
            $first = (int)$d[2];
            $y     = $year ?? (strtotime("$d[1] $first " . date('Y')) < time() - 60 * 86400 ? date('Y') + 1 : date('Y'));
            // "Wednesdays, Jan 6 to Feb 24 · 6:30–8:30pm · The Clayton · Full"
            $bits  = array_map('trim', explode('·', $text('tcc-row-meta', $row)));
            $clock = array_values(array_filter($bits, fn($b) => preg_match('/^\d[\d:]*\s*(am|pm)?\s*–.*(am|pm)/iu', $b)))[0] ?? '';
            $after = $clock === '' ? '' : ($bits[array_search($clock, $bits, true) + 1] ?? '');
            $weeks = preg_match('/^([A-Z][a-z]+days?),/', $bits[0], $w) ? $w[1] : '';
            $said  = mb_strtolower(implode(' ', $bits) . ' ' . $text('tcc-row-action', $row));
            $href  = $row->getAttribute('href');
            $out[] = [
                't'     => classes_at("$d[1] $first $y", $clock),
                'day'   => "$d[1] " . preg_replace('/\s*–\s*/u', '–', $d[2]),
                'title' => $title,
                'kind'  => trim(explode('·', ltrim($text('tcc-row-type', $row), "★ \u{a0}"))[0]),
                'time'  => trim($weeks . ' ' . $clock),
                'where' => preg_match('/spots?\b|^full$/i', $after) ? '' : trim(explode(',', $after)[0]),
                'by'    => 'Austin School of Film',
                'url'   => $href !== '' && $href[0] === '/' ? 'https://www.motionmediaarts.org' . $href : CLASSES_ASOF,
                'left'  => preg_match('/\bfull\b|waitlist|sold out/', $said) ? 'full' : (preg_match('/limited spots|\bspots? left|last spot/', $said) ? 'few' : ''),
                'video' => true,
            ];
        }
    }
    return $out;
}

/** One-off dates only. Its lone repeating entry is years of software lessons, not worth the rules for repeats. */
function classes_precision($ics, $now) {
    $ics = preg_replace('/\r?\n[ \t]/', '', $ics);          // long lines are folded
    $out = [];
    foreach (explode('BEGIN:VEVENT', $ics) as $i => $ev) {
        if (!$i || !preg_match('/^DTSTART[^:\n]*:(\d{8})(?:T(\d{6})(Z?))?/m', $ev, $s) || $s[1] < date('Ymd', $now) || empty($s[2])) continue;
        $get   = fn($k) => preg_match("/^$k(?:;[^:\n]*)?:(.*)$/m", $ev, $m) ? trim(preg_replace('/\\\\([,;\\\\])/', '$1', str_replace('\n', ' ', $m[1]))) : '';
        $name  = $get('SUMMARY');
        $place = $get('LOCATION');
        if ($name === '' || $get('STATUS') === 'CANCELLED' || preg_match('/cancel|woodlands|private|\bhold\b|\bweek ([2-9]|\d\d)\b/i', $name)) continue;
        if ($place !== '' && stripos($place, 'Anderson') === false) continue;          // the other shop, and trips out of town
        $zone = ($s[3] ?? '') === 'Z' ? 'UTC' : 'America/Chicago';
        $t    = strtotime("$s[1]T$s[2] $zone");
        $end  = preg_match('/^DTEND[^:\n]*:(\d{8}T\d{6})(Z?)/m', $ev, $m) ? strtotime($m[1] . ' ' . ($m[2] ? 'UTC' : 'America/Chicago')) : 0;
        $title = preg_replace(['/[\s–—(-]*\bCLASS\s*\d+\)?/u', '/Class\d+/', '/\s*\(?\bAustin\)?(\s+Class)?(?=\s+with\b|\s*$)/iu', '/\s+WEEK 1$/i', '/\s{2,}/u'], ['', 'Class', '', '', ' '], $name);
        $title = preg_replace('/^[\s–—:-]+|[\s–—:-]+$/u', '', $title);
        if (mb_strtoupper($title) === $title) $title = mb_convert_case($title, MB_CASE_TITLE);
        $clock = fn($t) => str_replace(':00', '', date('g:ia', $t));
        $from  = $clock($t);
        if ($end && date('a', $t) === date('a', $end)) $from = substr($from, 0, -2);
        $out[$t . mb_strtolower($title)] = [                 // some are on there twice
            't'     => $t,
            'day'   => date('M j', $t),
            'title' => $title,
            'kind'  => '',
            'time'  => $end > $t ? $from . '–' . $clock($end) : $from,
            'where' => 'Anderson Lane',
            'by'    => 'Precision Camera',
            'url'   => CLASSES_PRECISION,
            'left'  => '',
            'video' => (bool)preg_match('/\bfilm(?!\s+photo)|\bcinema|\bvideo|screenwrit|documentar/i', $title),
        ];
    }
    return array_values($out);
}
