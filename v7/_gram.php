<?php
// ═══════════════════════════════════════════════════════════════════════════
//  "On Instagram", beside the theatres: a feed that scrolls itself (initGram()
//  in v7.js) under a row of story circles, one per account. Everyone's latest
//  post comes first, ours and then the newest, then everyone's second, then third.
//  With no posts to show, it's a plain list of the accounts instead.
//  Needs $reel, $theatres and $now.
// ═══════════════════════════════════════════════════════════════════════════
require_once dirname(__DIR__) . '/list/ig_accounts.php';
$gram_all   = require __DIR__ . '/_accounts.php';
$gram_live  = ig_accounts_cached();
$gram_fake  = !$gram_live && CTX_DEBUG;      // this machine only: posters stand in, and say so
$gram_shown = [];
foreach ($gram_all as $h => [$name, $what, $venue]) {
    if ($gram_live) { if (!empty($gram_live[$h]['posts'])) $gram_shown[$h] = $gram_live[$h]; continue; }
    if (!$gram_fake || !$venue || empty($theatres[$venue])) continue;
    $posts = [];
    foreach ($theatres[$venue]['next']['films'] as $f) {
        if (!empty($f['poster']) && !in_array($f['poster'], [HYPERREAL_LOGO, WELUVVIDEO_LOGO], true)) $posts[] = ['img' => $f['poster'], 'link' => "https://www.instagram.com/$h/", 'at' => 0,
            'text' => 'Sample. Their latest caption goes here, once Instagram lets us read it.'];
    }
    if ($posts) $gram_shown[$h] = ['pic' => null, 'posts' => array_slice($posts, 0, 3)];
}
$gram_ago = function ($t) use ($now) {        // the way Instagram says it
    if (!$t) return '';
    $h = max(0, ($now - $t) / 3600);
    return $h < 1 ? max(1, floor($h * 60)) . 'm' : ($h < 24 ? floor($h) . 'h' : ($h < 168 ? floor($h / 24) . 'd' : floor($h / 168) . 'w'));
};
$gram_n = fn($n) => $n < 1000 ? (string) $n : rtrim(rtrim(number_format($n / 1000, $n < 10000 ? 1 : 0), '0'), '.') . 'k';
$gram_face = fn($h) => ($p = $gram_shown[$h]['pic'] ?? null)
    ? '<img src="' . ctx_e($p) . '" alt="" referrerpolicy="no-referrer" />' : ctx_e(mb_substr($gram_all[$h][0], 0, 1));

uasort($gram_shown, fn($a, $b) => $b['posts'][0]['at'] <=> $a['posts'][0]['at']);
$gram_us = array_key_first($gram_all);        // ours leads, however old its latest is
if (isset($gram_shown[$gram_us])) $gram_shown = [$gram_us => $gram_shown[$gram_us]] + $gram_shown;
$gram_feed = [];
for ($i = 0; $i < 3; $i++) {
    $round = [];
    foreach ($gram_shown as $h => $a) if (isset($a['posts'][$i])) $round[] = $a['posts'][$i] + ['h' => $h];
    usort($round, fn($a, $b) => [!$i && $b['h'] === $gram_us, $b['at']] <=> [!$i && $a['h'] === $gram_us, $a['at']]);
    $gram_feed = array_merge($gram_feed, $round);
}
?>
        <aside class="card gram<?php echo $gram_feed ? ' gram--feed' : ''; ?>" id="gram" aria-label="Austin film on Instagram">
          <?php $reel('On Instagram', 'flash'); ?>
          <?php if ($gram_feed): ?>
          <div class="stories" id="gram-stories">
            <?php foreach ($gram_shown as $h => $a): ?>
            <button class="story" type="button" data-handle="<?php echo ctx_e($h); ?>" title="<?php echo ctx_e($gram_all[$h][0]); ?>" aria-label="Show <?php echo ctx_e($gram_all[$h][0]); ?>">
              <span class="story__ring"><span class="gface"><?php echo $gram_face($h); ?></span></span>
              <span class="story__at"><?php echo ctx_e($h); ?></span>
            </button>
            <?php endforeach; ?>
          </div>
          <div class="feed" id="gram-feed">
            <div class="feed__roll">
              <?php foreach ($gram_feed as $i => $p): $h = $p['h']; [$name, $what] = $gram_all[$h]; $kind = $p['kind'] ?? 'IMAGE'; ?>
              <article class="post" data-handle="<?php echo ctx_e($h); ?>" aria-label="Post by <?php echo ctx_e($name); ?>"<?php echo $i ? ' inert' : ''; ?>>
                <header class="post__head">
                  <a class="post__who" href="https://www.instagram.com/<?php echo ctx_e($h); ?>/" target="_blank" rel="noopener">
                    <span class="gface"><?php echo $gram_face($h); ?></span>
                    <span class="post__id"><b><?php echo ctx_e($h); ?></b><?php if ($ago = $gram_ago($p['at'])): ?> <span class="post__ago">&middot; <?php echo $ago; ?></span><?php endif; ?><span class="post__what"><?php echo ctx_e($what); ?></span></span>
                  </a>
                  <a class="post__follow" href="https://www.instagram.com/<?php echo ctx_e($h); ?>/" target="_blank" rel="noopener" aria-label="Follow <?php echo ctx_e($name); ?> on Instagram">Follow</a>
                </header>
                <a class="post__body" href="<?php echo ctx_e($p['link']); ?>" target="_blank" rel="noopener" aria-label="Open this post on Instagram">
                  <span class="post__pic">
                    <img class="post__blur" src="<?php echo ctx_e($p['img']); ?>" alt="" loading="lazy" referrerpolicy="no-referrer" />
                    <img src="<?php echo ctx_e($p['img']); ?>" alt="" loading="lazy" referrerpolicy="no-referrer" />
                    <?php if ($kind === 'VIDEO'): ?><i class="post__kind fa-solid fa-play" aria-hidden="true"></i><?php elseif ($kind === 'CAROUSEL_ALBUM'): ?><i class="post__kind fa-solid fa-clone" aria-hidden="true"></i><?php endif; ?>
                  </span>
                  <span class="post__acts" aria-hidden="true">
                    <span><i class="fa-regular fa-heart"></i><?php if (!empty($p['likes'])) echo $gram_n($p['likes']); ?></span>
                    <span><i class="fa-regular fa-comment"></i><?php if (!empty($p['comments'])) echo $gram_n($p['comments']); ?></span>
                    <span><i class="fa-regular fa-paper-plane"></i></span>
                    <span class="post__save"><i class="fa-regular fa-bookmark"></i></span>
                  </span>
                  <span class="post__text"><b><?php echo ctx_e($h); ?></b> <?php echo ctx_e($p['text']); ?></span>
                </a>
              </article>
              <?php endforeach; ?>
            </div>
            <?php if (count($gram_feed) > 1): ?>
            <div class="feed__nav">
              <button type="button" data-gram="-1" aria-label="Previous post"><i class="fa-solid fa-chevron-up" aria-hidden="true"></i></button>
              <button type="button" data-gram="1" aria-label="Next post"><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></button>
            </div>
            <?php endif; ?>
          </div>
          <?php else: ?>
          <ul class="gram__all">
            <?php foreach ($gram_all as $h => [$name, $what]): ?>
            <li><a href="https://www.instagram.com/<?php echo ctx_e($h); ?>/" target="_blank" rel="noopener"><b><?php echo ctx_e($name); ?></b><span><?php echo ctx_e($what); ?></span></a></li>
            <?php endforeach; ?>
          </ul>
          <?php endif; ?>
        </aside>
