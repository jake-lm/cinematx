<?php
// ═══════════════════════════════════════════════════════════════════════════
//  "On Instagram", beside the first theatre: one account at a time with its
//  latest posts, turning by itself (initGram() in v7.js), over a list of all of
//  them. An account with no posts to show is only in the list; if none has any,
//  the list is the whole box. Needs $reel, $theatres and $now.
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
$gram_ago = function ($t) use ($now) {
    if (!$t) return '';
    $d = max(0, (int) floor(($now - $t) / 86400));
    return $d === 0 ? 'Today' : ($d === 1 ? 'Yesterday' : ($d < 14 ? "$d days ago" : date($d < 300 ? 'F j' : 'F Y', $t)));
};
?>
        <aside class="card gram" id="gram" aria-label="Austin film on Instagram">
          <?php $reel('On Instagram', 'flash'); ?>
          <?php if ($gram_shown): ?>
          <div class="gram__stage" id="gram-stage" aria-roledescription="carousel">
            <?php $first = true; foreach ($gram_shown as $h => $a): [$name, $what] = $gram_all[$h]; $p = $a['posts'][0]; ?>
            <div class="gram__one<?php echo $first ? ' is-on' : ''; ?>" data-handle="<?php echo ctx_e($h); ?>" role="group" aria-label="<?php echo ctx_e($name); ?>">
              <a class="gram__who" href="https://www.instagram.com/<?php echo ctx_e($h); ?>/" target="_blank" rel="noopener">
                <span class="gram__pic"><?php if ($a['pic']): ?><img src="<?php echo ctx_e($a['pic']); ?>" alt="" loading="lazy" referrerpolicy="no-referrer" /><?php else: echo ctx_e(mb_substr($name, 0, 1)); endif; ?></span>
                <span class="gram__id"><span class="gram__name"><?php echo ctx_e($name); ?></span><span class="gram__at">@<?php echo ctx_e($h); ?></span></span>
              </a>
              <div class="gram__posts" data-n="<?php echo count($a['posts']); ?>">
                <?php foreach ($a['posts'] as $i => $post): ?>
                <a href="<?php echo ctx_e($post['link']); ?>" target="_blank" rel="noopener" aria-label="<?php echo ctx_e($i ? 'Another post by ' . $name : 'Latest post by ' . $name); ?>"><img src="<?php echo ctx_e($post['img']); ?>" alt="" loading="lazy" referrerpolicy="no-referrer" /></a>
                <?php endforeach; ?>
              </div>
              <p class="gram__text"><?php if ($ago = $gram_ago($p['at'])): ?><b><?php echo $ago; ?></b> <?php endif; echo ctx_e($p['text']); ?></p>
            </div>
            <?php $first = false; endforeach; ?>
          </div>
          <?php if (count($gram_shown) > 1): ?>
          <div class="gram__nav">
            <button class="ibtn" type="button" data-gram="-1" aria-label="Previous account"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i></button>
            <span class="gram__bar" aria-hidden="true"><i></i></span>
            <span class="gram__count"><span id="gram-n">1</span> of <?php echo count($gram_shown); ?></span>
            <button class="ibtn" type="button" data-gram="1" aria-label="Next account"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
          </div>
          <?php endif; endif; ?>
          <ul class="gram__all">
            <?php foreach ($gram_all as $h => [$name, $what]): ?>
            <li><a href="https://www.instagram.com/<?php echo ctx_e($h); ?>/" target="_blank" rel="noopener" data-handle="<?php echo ctx_e($h); ?>"><span class="gram__name"><?php echo ctx_e($name); ?></span><span class="gram__at"><?php echo ctx_e($what); ?></span></a></li>
            <?php endforeach; ?>
          </ul>
        </aside>
