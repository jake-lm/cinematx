<?php
// ═══════════════════════════════════════════════════════════════════════════
//  In the News: headlines for the front page (v7/_news.php), from the feeds
//  film sites publish for the purpose, with what each article gives out for link
//  previews: its picture (og:image, shown from their own server), a line or two of
//  summary, and who wrote it. Never the article itself, and always linking to it.
//
//  Austin and Texas only: what's written here, or about here. A story whose picture
//  we can't get isn't shown. We Luv Video would be in the list if it ran articles.
//
//  Separate from scraper_news.php, which gathers stories for the admin panel to
//  make Instagram posts from.
//
//  only / not  keep or drop a story by the site's own categories
//  skip        drop a story by its title: a day's whole radio show, say
//  texas       it has to mention somewhere or something here (NEWS_TEXAS)
//  film        it has to be about film (NEWS_FILM), for sites that cover everything
//  first       gets one of its side's places whenever it has something recent
//  feed        read its feed only: its pages turn automated visits away
// ═══════════════════════════════════════════════════════════════════════════
require_once __DIR__ . '/cache.php';

const NEWS_FEEDS = [
    'austin' => [
        ['Austin Chronicle',     'https://www.austinchronicle.com/category/screens/feed/', 'not' => '/^(film|movie) reviews?$/i'],
        ['Hyperreal Film Club',  'https://hyperrealfilm.club/reviews?format=rss', 'first' => true],
        ['CultureMap Austin',    'https://austin.culturemap.com/feeds/feed.rss', 'only' => '/^(film|movies|alamo drafthouse)$/i', 'not' => '/^event-?planner$/i', 'texas' => true],
        ['KUT',                  'https://www.kut.org/tags/film.rss', 'film' => true],
        ['KXAN',                 'https://www.kxan.com/entertainment-news/feed/', 'only' => '/^(austin|texas)$/i', 'film' => true, 'feed' => true],
        ['Austin Film Festival', 'https://austinfilmfestival.com/feed/'],
    ],
    'texas' => [
        ['Texas Monthly',        'https://www.texasmonthly.com/category/film-tv/feed/', 'texas' => true],
        ['San Antonio Current',  'https://www.sacurrent.com/category/arts/movies/feed/', 'texas' => true],
        ['Houston Public Media', 'https://www.houstonpublicmedia.org/tag/film/feed/', 'not' => '/^full show$/i', 'texas' => true],
        ['Texas Public Radio',   'https://www.tpr.org/tags/film.rss', 'texas' => true],
        ['Texas Standard',       'https://www.texasstandard.org/?s=film&feed=rss2', 'film' => true, 'skip' => '/^texas standard for /i'],     // its stories are all Texas; this is its own search, since it has no film section
        ['Dallas Observer',      'https://www.dallasobserver.com/feed/', 'film' => true],
        ['CultureMap Dallas',    'https://dallas.culturemap.com/feeds/feed.rss',     'only' => '/^(film|movies)$/i', 'not' => '/^event-?planner$/i', 'texas' => true],
        ['CultureMap Houston',   'https://houston.culturemap.com/feeds/feed.rss',    'only' => '/^(film|movies)$/i', 'not' => '/^event-?planner$/i', 'texas' => true],
        ['CultureMap San Antonio', 'https://sanantonio.culturemap.com/feeds/feed.rss', 'only' => '/^(film|movies)$/i', 'not' => '/^event-?planner$/i', 'texas' => true],
    ],
];
const NEWS_TEXAS = '/\b(texas|texans?|tejanos?|austin(ites?)?|houston|dallas|san antonio|fort worth|el paso|marfa|galveston|lubbock|corpus christi|alamo drafthouse|sxsw|linklater)\b/i';
const NEWS_FILM  = '/\b(films?|filmmak\w+|movies?|cinemas?|theaters?|theatres?|documentar(y|ies)|director\'?s?|screenings?|studios?|hollywood|vhs|festival)\b/i';
const NEWS_DAYS  = ['austin' => 45, 'texas' => 75];      // how far back a story still counts as news

// Their own logos, in img/news/: file, width, height, and whether it's lettering to be shown in white.
// One that isn't here has its name written instead.
const NEWS_LOGOS = [
    'Austin Chronicle'       => ['news/chronicle.png', 373, 140, true],
    'Hyperreal Film Club'    => ['theatres/hyperreal.png', 200, 200, false],
    'CultureMap Austin'      => ['news/culturemap-austin.svg', 734, 161, true],
    'KUT'                    => ['news/kut.png', 322, 140, false],
    'KXAN'                   => ['news/kxan.svg', 1000, 311, false],         // Wikimedia Commons, public domain; its letters turned white
    'Austin Film Festival'   => ['news/aff.png', 180, 82, false],
    'Texas Monthly'          => ['news/texasmonthly.svg', 416, 78, true],
    'San Antonio Current'    => ['news/sacurrent.png', 348, 72, true],
    'Houston Public Media'   => ['news/hpm.png', 140, 140, false],
    'Texas Public Radio'     => ['news/tpr.png', 667, 140, true],
    'Texas Standard'         => ['news/texasstandard.png', 740, 112, false],  // without its tagline, and the name in white
    'Dallas Observer'        => ['news/dallasobserver.svg', 635, 163, true],
    'CultureMap Dallas'      => ['news/culturemap-dal.svg', 734, 161, true],
    'CultureMap Houston'     => ['news/culturemap-hou.svg', 734, 161, true],
    'CultureMap San Antonio' => ['news/culturemap-sa.svg', 734, 161, true],
];

/** A site's logo for its cards, sized so a wide one and a square one weigh about the same. */
function ctx_news_logo($by) {
    if (!isset(NEWS_LOGOS[$by])) return '<b class="clip__site">' . htmlspecialchars($by) . '</b>';
    [$file, $w, $h, $white] = NEWS_LOGOS[$by];
    $high = min(38, (int)round(sqrt(2500 * $h / $w)));
    return '<img class="clip__logo' . ($white ? ' clip__logo--white' : '') . '" src="/img/' . $file . '" width="' . round($high * $w / $h) . '" height="' . $high . '" alt="' . htmlspecialchars($by) . '" />';
}

/** Everything gathered, as ['austin' => [...], 'texas' => [...]], newest first. Each: title, url, at, by, img, text, who. */
function ctx_news_all($force = false) {
    // Gathering takes a while, so bin/warm-cache.php does it and a visitor never waits
    // on one. A development machine has no cron, so there a page does it.
    if ($force || PHP_SAPI === 'cli' || (defined('CTX_DEBUG') && CTX_DEBUG)) {
        return ctx_cached_scrape('cache_feeds.json', 3 * 3600, 'ctx_news_fetch', $force);
    }
    $file = __DIR__ . '/cache_feeds.json';
    return is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
}

/** Who publishes it: CultureMap's city editions are one publication. */
function ctx_news_paper($by) { return strpos($by, 'CultureMap') === 0 ? 'CultureMap' : $by; }

/**
 * What the front page shows: $n a side, newest first, and never two from the same
 * publication, on either side. The side with fewer publications to choose from picks
 * first, so one that covers both goes where it's needed. Shows fewer before it repeats one.
 */
function ctx_news($now, $n = 3) {
    $sides = [];
    foreach (ctx_news_all() as $side => $stories) {
        $lead = array_column(array_filter(NEWS_FEEDS[$side] ?? [], fn($f) => !empty($f['first'])), 0);
        $first = [];
        foreach ($stories as $s) {
            if (empty($s['img']) || $s['at'] > $now || $s['at'] < $now - (NEWS_DAYS[$side] ?? 30) * 86400) continue;
            $first += [ctx_news_paper($s['by']) => $s];
        }
        uasort($first, fn($a, $b) => in_array($b['by'], $lead, true) <=> in_array($a['by'], $lead, true));     // otherwise left as they were
        $sides[$side] = $first;
    }
    $picks = $used = [];
    $turns = $sides;
    uasort($turns, fn($a, $b) => count($a) <=> count($b));
    foreach ($turns as $side => $first) {
        $picks[$side] = array_slice(array_diff_key($first, $used), 0, $n);
        $used += $picks[$side];
    }
    $out = [];
    foreach ($sides as $side => $_) {
        $pick = array_values($picks[$side]);
        usort($pick, fn($a, $b) => $b['at'] <=> $a['at']);
        if ($pick) $out[$side] = $pick;
    }
    return $out;
}

/** Asks every site at once, so the slowest is the only wait. One that doesn't answer keeps what it had. */
function ctx_news_fetch() {
    $file  = __DIR__ . '/cache_feeds.json';
    $had   = is_file($file) ? (json_decode(file_get_contents($file), true) ?: []) : [];
    $urls  = [];
    foreach (NEWS_FEEDS as $side => $feeds) foreach ($feeds as $i => $feed) $urls["$side $i"] = $feed[1];
    $pages = ctx_news_get($urls);

    $out = [];
    $any = false;
    foreach (NEWS_FEEDS as $side => $feeds) {
        $all = [];
        foreach ($feeds as $i => $feed) {
            $got = ctx_news_parse($pages["$side $i"] ?? '', $feed);
            if ($got) $any = true;
            else $got = array_values(array_filter($had[$side] ?? [], fn($s) => $s['by'] === $feed[0]));
            $all = array_merge($all, array_slice($got, 0, 12));
        }
        usort($all, fn($a, $b) => $b['at'] <=> $a['at']);
        $out[$side] = $all;
    }
    return $any ? ctx_news_details($out, $had) : [];
}

/**
 * Fills in the picture, summary and writer for each site's newest few stories, from the
 * article's own page, and checks the picture really loads. What was worked out
 * last time is kept, so a run only looks at new stories.
 */
function ctx_news_details(array $out, array $had) {
    $known = [];
    foreach ($had as $stories) foreach ($stories as $s) if (($s['seen'] ?? 0) === 3) $known[$s['url']] = array_intersect_key($s, ['img' => 1, 'text' => 1, 'who' => 1, 'seen' => 1]);

    $look = [];
    foreach ($out as $side => $stories) {
        $by = [];
        foreach ($stories as $i => $s) {
            $nth = $by[$s['by']] = ($by[$s['by']] ?? 0) + 1;
            if (isset($known[$s['url']])) $out[$side][$i] = $known[$s['url']] + $s;
            elseif ($nth <= 3) $look["$side $i"] = $s['url'];
            else $out[$side][$i]['img'] = '';                          // too far down to be shown
        }
    }
    $feeds = array_column(array_filter(array_merge(...array_values(NEWS_FEEDS)), fn($f) => !empty($f['feed'])), 0);
    $pages = ctx_news_get(array_filter($look, function ($key) use ($out, $feeds) {
        [$side, $i] = explode(' ', $key);
        return !in_array($out[$side][$i]['by'], $feeds, true);
    }, ARRAY_FILTER_USE_KEY));
    $imgs  = [];
    foreach ($look as $key => $url) {
        [$side, $i] = explode(' ', $key);
        $s    = &$out[$side][$i];
        $s   += ['img' => '', 'text' => '', 'who' => ''];
        $meta = ctx_news_meta($pages[$key] ?? '');
        $imgs[$key] = ctx_news_img($meta['og:image'] ?? '') ?: ctx_news_img($s['img']);
        $s['text']  = ctx_news_text($meta['og:description'] ?? $meta['description'] ?? '', $s) ?: $s['text'];
        $s['who']   = $s['who'] ?: ctx_news_who($meta['author'] ?? '', $s['by'])
                   ?: (preg_match('/written by/i', $meta['twitter:label1'] ?? '') ? ctx_news_who($meta['twitter:data1'] ?? '', $s['by']) : '')
                   ?: (preg_match('/"author"\s*:\s*\[?\s*\{[^{}]*?"name"\s*:\s*("[^"]+")/', $pages[$key] ?? '', $m) ? ctx_news_who((string)json_decode($m[1]), $s['by']) : '');
        unset($s);
    }
    $loads = ctx_news_get(array_filter($imgs), true);
    foreach ($imgs as $key => $img) {
        [$side, $i] = explode(' ', $key);
        $out[$side][$i]['img'] = isset($loads[$key]) ? $img : '';
        if (isset($loads[$key])) $out[$side][$i]['seen'] = 3;       // otherwise it's looked for again next time
    }
    return $out;
}

/** The <meta> tags of a page, by name. The first of each wins. */
function ctx_news_meta($html) {
    $out = [];
    preg_match_all('/<meta\s[^>]*>/i', $html, $tags);
    foreach ($tags[0] as $tag) {
        if (preg_match('/\b(?:property|name)=(["\'])(.+?)\1/i', $tag, $k) && preg_match('/\bcontent=(["\'])(.*?)\1/is', $tag, $v)) $out += [strtolower($k[2]) => ctx_news_plain($v[2])];
    }
    return $out;
}

/** Text out of a feed or a tag: no markup, no entities, single spaces. */
function ctx_news_plain($v) {
    for ($i = 0; $i < 2; $i++) $v = html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');       // some escape twice
    $v = strip_tags(preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $v));
    return mb_check_encoding($v, 'UTF-8') ? trim(preg_replace('/[\s\p{C}]+/u', ' ', $v)) : '';
}

/** A story's summary, cut to a line or two at a word. '' if there's too little to say anything the headline doesn't. */
function ctx_news_text($v, array $s) {
    $v = trim(preg_replace('/\s*(The post .+ (appeared )?first (appeared )?on .+|\[(…|\.\.\.)\]|(Continue|Read) (reading|more).*)$/iu', '', ctx_news_plain($v)));
    if (mb_strlen($v) < 40 || stripos($s['title'], mb_substr($v, 0, 40)) === 0) return '';
    if (mb_strlen($v) <= 170) return $v;
    return rtrim(preg_replace('/\s+\S*$/u', '', mb_substr($v, 0, 165)), " ,;:.–—-") . '…';
}

/** A writer's name, or '' for the things that turn up in its place: logins, addresses, the site itself. */
function ctx_news_who($v, $site) {
    $v = trim(preg_replace('/^by\s+/i', '', ctx_news_plain($v)));
    if (mb_strlen($v) > 60 || !preg_match('/^\p{Lu}[\p{L}\p{M}.’\'\-]*(\s+[\p{L}\p{M}.,&’\'\-]+)+$/u', $v)) return '';
    return stripos($v, strtok($site, ' ')) !== false || preg_match('/\b(staff|admin|editor(s|ial)?|magazine)\b/i', $v) ? '' : $v;
}

/** A picture's address made safe to print, and asked for at a sensible size where a site offers sizes. '' if it's no good. */
function ctx_news_img($u) {
    $u = preg_replace('#^http://#i', 'https://', trim((string)$u));
    if (!preg_match('#^https://[^\s"\'<>()\\\\]+$#', $u)) return '';
    $u = preg_replace('#^(https://i\d\.wp\.com/[^?]+)\?.*$#', '$1?w=800&ssl=1', $u);
    if (preg_match('#^https://(img\.texasmonthly|www\.dallasobserver)\.com/#', $u) && !preg_match('#[?&]w=#', $u)) $u .= (strpos($u, '?') ? '&' : '?') . 'w=800';
    return preg_replace('#([?&]format)=\d+w#', '$1=750w', $u);
}

/**
 * Asks for many addresses at once. Returns key => body, for the ones that answered.
 * $picture asks only whether a picture's there, and returns true rather than the body.
 */
function ctx_news_get(array $urls, $picture = false) {
    $multi = curl_multi_init();
    $calls = $body = [];
    foreach ($urls as $k => $url) {
        $body[$k] = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_USERAGENT       => 'Mozilla/5.0 (compatible; CinemaTX/1.0)',
            CURLOPT_FOLLOWLOCATION  => true,
            CURLOPT_MAXREDIRS       => 4,
            CURLOPT_PROTOCOLS       => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_ENCODING        => '',
            CURLOPT_TIMEOUT         => 6,
            CURLOPT_NOBODY          => $picture,
            CURLOPT_WRITEFUNCTION   => function ($ch, $bit) use (&$body, $k) {
                $body[$k] .= $bit;
                return strlen($body[$k]) > 4e6 ? 0 : strlen($bit);         // 0 hangs up
            },
        ]);
        curl_multi_add_handle($multi, $ch);
        $calls[$k] = $ch;
    }
    do {
        curl_multi_exec($multi, $busy);
        if ($busy) curl_multi_select($multi, 1);
    } while ($busy);

    $out = [];
    foreach ($calls as $k => $ch) {
        $ok = curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200;
        if ($ok && $picture) $ok = stripos((string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE), 'image/') === 0;
        if ($ok) $out[$k] = $picture ? true : $body[$k];
        curl_multi_remove_handle($multi, $ch);
    }
    curl_multi_close($multi);
    return $out;
}

/** The picture a feed gives with a story, if any. */
function ctx_news_feed_img($x) {
    $media = $x->children('http://search.yahoo.com/mrss/');
    foreach ([$media->content, $media->group->content ?? [], $media->thumbnail] as $set) {
        foreach ($set as $m) {
            $a = $m->attributes();
            if (preg_match('#^(image|$)#', (string)($a['medium'] ?: $a['type']))) return (string)$a['url'];
        }
    }
    foreach ($x->enclosure as $m) if (strpos((string)$m['type'], 'image/') === 0) return (string)$m['url'];
    $html = $x->children('http://purl.org/rss/1.0/modules/content/')->encoded . $x->description;
    return preg_match('/<img[^>]+\bsrc=["\']([^"\']+)/i', $html, $m) ? html_entity_decode($m[1]) : '';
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
        $title = ctx_news_plain((string)$x->title);
        if ($title === '' || !$at || !preg_match('#^https?://[^\s"<>]+$#i', $url)) continue;

        if (isset($feed['skip']) && preg_match($feed['skip'], $title)) continue;

        $tags = [];
        foreach ($x->category as $c) $tags[] = trim((string)($c['term'] ?? '') ?: (string)$c);
        if (isset($feed['only']) && !preg_grep($feed['only'], $tags)) continue;

        if (isset($feed['not']) && preg_grep($feed['not'], $tags))    continue;
        $words = $title . ' ' . mb_substr(ctx_news_plain((string)($x->description ?: $x->summary)), 0, 350) . ' ' . implode(' ', $tags);   // some feeds carry the whole article, and a passing mention isn't what it's about
        if (!empty($feed['texas']) && !preg_match(NEWS_TEXAS, str_ireplace($feed[0], '', $words))) continue;
        if (!empty($feed['film'])  && !preg_match(NEWS_FILM, $words)) continue;

        // A headline all in capitals is a shout in a list of ones that aren't.
        if (preg_match('/\p{L}/u', $title) && mb_strtoupper($title) === $title && str_word_count($title) > 3) {
            $title = preg_replace_callback('/\b(\d+)(St|Nd|Rd|Th)\b/', fn($m) => $m[1] . strtolower($m[2]), mb_convert_case($title, MB_CASE_TITLE));
            $title = preg_replace_callback('/(?<!^)\b(A|An|And|At|By|For|In|Of|On|The|To|With)\b/', fn($m) => strtolower($m[1]), $title);
        }
        $s = ['title' => mb_strimwidth($title, 0, 200, '…'), 'url' => $url, 'at' => $at, 'by' => $feed[0], 'img' => ctx_news_feed_img($x)];
        $s['text'] = ctx_news_text((string)($x->description ?: $x->summary), $s);
        $s['who']  = ctx_news_who((string)($x->children('http://purl.org/dc/elements/1.1/')->creator ?: $x->author->name ?: $x->author), $feed[0]);
        $out[] = $s;
    }
    usort($out, fn($a, $b) => $b['at'] <=> $a['at']);
    return $out;
}
