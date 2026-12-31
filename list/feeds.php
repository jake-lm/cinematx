<?php
// ═══════════════════════════════════════════════════════════════════════════
//  In the News: headlines for the front page (v7/_news.php), from the feeds
//  film sites publish for the purpose. A headline, who ran it and when, linking
//  to them; never their words or pictures.
//
//  Separate from scraper_news.php, which gathers stories for the admin panel to
//  make Instagram posts from.
//
//  only / not  keep or drop a story by the site's own categories
// ═══════════════════════════════════════════════════════════════════════════
require_once __DIR__ . '/cache.php';

const NEWS_FEEDS = [
    'austin' => [
        ['Austin Chronicle',     'https://www.austinchronicle.com/category/screens/feed/'],
        ['Hyperreal Film Club',  'https://hyperrealfilm.club/reviews?format=rss'],
        ['CultureMap Austin',    'https://austin.culturemap.com/feeds/feed.rss', 'only' => '/^(film|movies|alamo drafthouse)$/i'],
        ['KUT',                  'https://www.kut.org/tags/film.rss'],
        ['Austin Film Festival', 'https://austinfilmfestival.com/feed/'],
    ],
    'beyond' => [
        ['IndieWire',              'https://www.indiewire.com/feed/',          'only' => '/^film$/i'],
        ['Filmmaker Magazine',     'https://filmmakermagazine.com/feed/'],
        ['Film Comment',           'https://www.filmcomment.com/feed/'],
        ['MUBI Notebook',          'https://mubi.com/notebook/posts.atom'],
        ['RogerEbert.com',         'https://www.rogerebert.com/feed',          'not'  => '/^(tv|video games)/i'],
        ['The Film Stage',         'https://thefilmstage.com/feed/'],
        ['Bright Wall/Dark Room',  'https://www.brightwalldarkroom.com/feed/'],
    ],
];
const NEWS_DAYS = ['austin' => 60, 'beyond' => 30];      // how far back a story still counts as news

/** Everything gathered, as ['austin' => [...], 'beyond' => [...]], newest first. Each: title, url, at, by. */
function ctx_news_all($force = false) {
    return ctx_cached_scrape('cache_feeds.json', 3 * 3600, 'ctx_news_fetch', $force);
}

/** What the front page shows: the newest $n on each side, at most $each from any one site. */
function ctx_news($now, $n = 5, $each = 2) {
    $out = [];
    foreach (ctx_news_all() as $side => $stories) {
        $by = [];
        foreach ($stories as $s) {
            if ($s['at'] > $now || $s['at'] < $now - (NEWS_DAYS[$side] ?? 30) * 86400) continue;
            if (($by[$s['by']] = ($by[$s['by']] ?? 0) + 1) > $each) continue;
            $out[$side][] = $s;
            if (count($out[$side]) === $n) break;
        }
    }
    return $out;
}

/** Asks every site at once, so the slowest is the only wait. One that doesn't answer keeps what it had. */
function ctx_news_fetch() {
    $file  = __DIR__ . '/cache_feeds.json';
    $had   = is_file($file) ? (json_decode(file_get_contents($file), true) ?: []) : [];
    $multi = curl_multi_init();
    $calls = [];
    foreach (NEWS_FEEDS as $side => $feeds) {
        foreach ($feeds as $i => $feed) {
            $ch = curl_init($feed[1]);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; CinemaTX/1.0)',
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_ENCODING       => '',
                CURLOPT_TIMEOUT        => 8,
            ]);
            curl_multi_add_handle($multi, $ch);
            $calls["$side $i"] = $ch;
        }
    }
    do {
        curl_multi_exec($multi, $busy);
        if ($busy) curl_multi_select($multi, 1);
    } while ($busy);

    $out = [];
    $any = false;
    foreach (NEWS_FEEDS as $side => $feeds) {
        $all = [];
        foreach ($feeds as $i => $feed) {
            $ch  = $calls["$side $i"];
            $got = curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200 ? ctx_news_parse((string)curl_multi_getcontent($ch), $feed) : [];
            curl_multi_remove_handle($multi, $ch);
            if ($got) $any = true;
            else $got = array_values(array_filter($had[$side] ?? [], fn($s) => $s['by'] === $feed[0]));
            $all = array_merge($all, array_slice($got, 0, 12));
        }
        usort($all, fn($a, $b) => $b['at'] <=> $a['at']);
        $out[$side] = $all;
    }
    curl_multi_close($multi);
    return $any ? $out : [];
}

/** One feed's stories, RSS or Atom. */
function ctx_news_parse($xml, array $feed) {
    $was = libxml_use_internal_errors(true);
    $doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($was);
    if (!$doc) return [];

    $out = [];
    foreach ($doc->channel->item ?? $doc->entry ?? [] as $x) {
        $url = trim((string)$x->link);
        foreach ($x->link as $l) if ((string)$l['href'] !== '' && in_array((string)$l['rel'], ['', 'alternate'], true)) $url = (string)$l['href'];   // Atom's
        $at    = strtotime((string)($x->pubDate ?: $x->published ?: $x->updated));
        $title = html_entity_decode(html_entity_decode((string)$x->title, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8');   // some escape twice
        $title = trim(preg_replace('/\s+/u', ' ', strip_tags($title)));
        if ($title === '' || !$at || !preg_match('#^https?://[^\s"<>]+$#i', $url)) continue;

        $tags = [];
        foreach ($x->category as $c) $tags[] = trim((string)($c['term'] ?? '') ?: (string)$c);
        if (isset($feed['only']) && !preg_grep($feed['only'], $tags)) continue;
        if (isset($feed['not'])  && preg_grep($feed['not'], $tags))   continue;

        // A headline all in capitals is a shout in a list of ones that aren't.
        if (preg_match('/\p{L}/u', $title) && mb_strtoupper($title) === $title && str_word_count($title) > 3) {
            $title = preg_replace_callback('/\b(\d+)(St|Nd|Rd|Th)\b/', fn($m) => $m[1] . strtolower($m[2]), mb_convert_case($title, MB_CASE_TITLE));
            $title = preg_replace_callback('/(?<!^)\b(A|An|And|At|By|For|In|Of|On|The|To|With)\b/', fn($m) => strtolower($m[1]), $title);
        }
        $out[] = ['title' => mb_strimwidth($title, 0, 200, '…'), 'url' => $url, 'at' => $at, 'by' => $feed[0]];
    }
    usort($out, fn($a, $b) => $b['at'] <=> $a['at']);
    return $out;
}
