<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Recent posts from other people's Instagram accounts (v7/_accounts.php),
//  through Meta's Business Discovery: public posts of business and creator
//  accounts, read with our own token. That token needs instagram_basic,
//  pages_read_engagement and instagram_manage_insights; without the last,
//  Meta answers error 10 and the front page shows the accounts without posts.
//
//  Fetched by bin/warm-cache.php only. A page request just reads the file.
//  The picture addresses Meta gives out expire, so anything too old is ignored.
// ═══════════════════════════════════════════════════════════════════════════
require_once __DIR__ . '/cache.php';

const IG_ACCOUNTS_CACHE = 'cache_ig_accounts.json';
const IG_ACCOUNTS_TTL   = 7200;
const IG_ACCOUNTS_STALE = 86400;

/** [handle => ['pic' => url, 'posts' => [['img','text','link','at','kind','likes','comments'], …]]] */
function ig_accounts_cached() {
    $path = __DIR__ . '/' . IG_ACCOUNTS_CACHE;
    if (!is_file($path)) return [];
    $data = json_decode((string) file_get_contents($path), true) ?: [];
    return ($data['fetched'] ?? 0) > time() - IG_ACCOUNTS_STALE ? ($data['accounts'] ?? []) : [];
}

function ig_accounts_warm(array $handles) {
    return ctx_cached_scrape(IG_ACCOUNTS_CACHE, IG_ACCOUNTS_TTL, function () use ($handles) {
        $out = ig_accounts_fetch($handles);
        return $out ? ['fetched' => time(), 'accounts' => $out] : [];
    });
}

function ig_accounts_fetch(array $handles) {
    if (!defined('IG_ACCESS_TOKEN') || !IG_ACCESS_TOKEN || !defined('IG_BUSINESS_ACCOUNT_ID') || !IG_BUSINESS_ACCOUNT_ID) return [];
    require_once __DIR__ . '/instagram.php';      // ig_graph_call()
    $out = [];
    foreach ($handles as $h) {
        $res = ig_graph_call('https://graph.facebook.com/' . IG_GRAPH_VERSION . '/' . IG_BUSINESS_ACCOUNT_ID, [
            'fields'       => "business_discovery.username($h){profile_picture_url,media.limit(3){media_type,media_url,thumbnail_url,caption,permalink,timestamp,like_count,comments_count}}",
            'access_token' => IG_ACCESS_TOKEN,
        ]);
        if ($err = $res['error'] ?? null) {
            error_log("ig accounts: $h: (" . ($err['code'] ?? '?') . ') ' . ($err['message'] ?? ''));
            if (in_array($err['code'] ?? 0, [4, 10, 32, 190, 200, 613], true)) break;   // our access or our limit, not this account
            continue;
        }
        $a = $res['business_discovery'] ?? null;
        if (!$a) continue;
        $posts = [];
        foreach ($a['media']['data'] ?? [] as $p) {
            $img = $p['media_type'] === 'VIDEO' ? ($p['thumbnail_url'] ?? null) : ($p['media_url'] ?? null);
            if (!$img || empty($p['permalink'])) continue;
            $posts[] = ['kind' => $p['media_type'], 'likes' => $p['like_count'] ?? null, 'comments' => $p['comments_count'] ?? null,   // likes can be hidden
                        'img' => $img, 'link' => $p['permalink'], 'at' => strtotime($p['timestamp'] ?? '') ?: 0,
                        'text' => mb_substr(trim(preg_replace('/\s+/u', ' ', $p['caption'] ?? '')), 0, 220)];
        }
        if ($posts) $out[$h] = ['pic' => $a['profile_picture_url'] ?? null, 'posts' => $posts];
    }
    return $out;
}
