<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Films members have made: a title, what they did on it, a link to watch it, a
//  still. On their profile as soon as they add one; an admin can put one at a
//  time on the front page (_admin/member_films.php). Added and changed through
//  v7/_film.php, saved by dashboard/films.php.
//
//  member_films.picked is when it went on the front page, or null. Changing the
//  film clears it, so what's public is always what an admin looked at.
// ═══════════════════════════════════════════════════════════════════════════
const MEMBER_FILMS_MAX = 30;      // each

/** A member's films, newest first. Theirs to see even when hidden by an admin. */
function ctx_member_films($conn, $uid, $hidden = false) {
    $q = $conn->prepare('SELECT * FROM `member_films` WHERE uid = ?' . ($hidden ? '' : ' AND active = 1') . ' ORDER BY COALESCE(year, 0) DESC, id DESC');
    $q->execute([$uid]);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}

/** The one on the front page, with who made it, or null. */
function ctx_picked_film($conn) {
    return $conn->query('SELECT m.*, u.name AS who FROM `member_films` m JOIN `users` u ON u.id = m.uid AND u.active = 1
                         WHERE m.active = 1 AND m.picked IS NOT NULL ORDER BY m.picked DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** [player address, site, id] for a YouTube or Vimeo link, or null for anything else. */
function ctx_video($url) {
    if (preg_match('#^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:[^\s\#]*&)?v=|shorts/|embed/|live/)|youtu\.be/)([\w-]{11})(?![\w-])#i', (string)$url, $m)) {
        return ["https://www.youtube-nocookie.com/embed/{$m[1]}?autoplay=1", 'youtube', $m[1]];
    }
    // An unlisted Vimeo film has a second part to its address, which the player needs too.
    if (preg_match('#^https?://(?:www\.)?(?:player\.)?vimeo\.com/(?:video/)?(\d{5,12})(?:/([0-9a-f]{6,16})|\?h=([0-9a-f]{6,16}))?#i', (string)$url, $m)) {
        $h = ($m[2] ?? '') ?: ($m[3] ?? '');
        return ["https://player.vimeo.com/video/{$m[1]}?dnt=1&autoplay=1" . ($h ? "&h=$h" : ''), 'vimeo', $m[1] . ($h ? "/$h" : '')];
    }
    return null;
}

/** The film's own picture from YouTube or Vimeo, saved here. Its filename, or null. */
function ctx_video_still($url) {
    if (!$v = ctx_video($url)) return null;
    $get = function ($from) {
        $c = curl_init($from);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_USERAGENT => 'Mozilla/5.0', CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]);
        $got = curl_exec($c);
        $ok  = curl_getinfo($c, CURLINFO_HTTP_CODE) === 200;
        curl_close($c);
        return $ok ? $got : null;
    };
    if ($v[1] === 'youtube') $raw = $get("https://i.ytimg.com/vi/{$v[2]}/maxresdefault.jpg") ?? $get("https://i.ytimg.com/vi/{$v[2]}/hqdefault.jpg");
    else {
        $pic = json_decode((string)$get('https://vimeo.com/api/oembed.json?width=1280&url=' . rawurlencode('https://vimeo.com/' . $v[2])), true)['thumbnail_url'] ?? '';
        $raw = preg_match('#^https://i\.vimeocdn\.com/#', $pic) ? $get($pic) : null;
    }
    return $raw ? ctx_keep_picture($raw, 'films', 1280, 1280)[0] : null;
}

/** One film. $by: the member's name, for the front page; their profile has it already. */
function ctx_member_film_card(array $x, $by = null) {
    $h    = 'ctx_e';
    $url  = ctx_site($x['url']);
    $v    = $url ? ctx_video($url) : null;
    $art  = $x['still'] ? '<img src="/uploads/films/' . $h($x['still']) . '" alt="" loading="lazy" />' : '<span class="mfilm__name">' . $h($x['title']) . '</span>';
    $play = $v ? '<span class="mfilm__play" aria-hidden="true"><i class="fa-solid fa-play"></i></span>' : '';
    $open = $url ? ' href="' . $h($url) . '" target="_blank" rel="noopener nofollow"' : '';
    $did  = $x['did'] ? $h($x['did']) : '';
    return '<div class="mfilm">'
        . ($url ? '<a class="mfilm__art"' . $open . ($v ? ' data-play="' . $h($v[0]) . '" aria-label="Play ' . $h($x['title']) . '"' : ' aria-label="Watch ' . $h($x['title']) . '"') . '>' . $art . $play . '</a>'
                : '<span class="mfilm__art">' . $art . '</span>')
        . '<h3 class="mfilm__title">' . $h($x['title']) . ($x['year'] ? ' <span>(' . (int)$x['year'] . ')</span>' : '') . '</h3>'
        . '<p class="mfilm__by">' . ($by !== null ? $by . ($did ? ', ' . mb_strtolower($did) : '') : $did) . '</p>'
        . ($x['about'] ? '<p class="mfilm__about">' . $h($x['about']) . '</p>' : '')
        . ($url ? '<a class="mfilm__go"' . $open . '>' . ($v ? 'Watch on ' . ($v[1] === 'vimeo' ? 'Vimeo' : 'YouTube') : 'Watch it') . ' &rarr;</a>' : '')
        . '</div>';
}
