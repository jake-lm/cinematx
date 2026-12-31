<?php
// In the News: film stories from Austin, then from around Texas. Gathered by
// list/feeds.php, where the list of sites is. Each one goes to the site that ran it.
require_once dirname(__DIR__) . '/list/feeds.php';
$news = array_filter(ctx_news($now));
if (!$news) return;
$news_day = function ($t) use ($now) {
    $d = date('Y-m-d', $t);
    return $d === date('Y-m-d', $now) ? 'Today' : ($d === date('Y-m-d', strtotime('yesterday', $now)) ? 'Yesterday' : date('M j', $t));
};
?>
      <section class="card news" id="news" aria-label="In the News">
        <?php $reel('In the News', 'press'); ?>
        <div class="news__in">
          <?php foreach (['austin' => 'Austin', 'texas' => 'Around Texas'] as $side => $head): if (empty($news[$side])) continue; ?>
          <h3 class="kit__head"><?php echo $head; ?></h3>
          <ul class="news__row">
            <?php foreach ($news[$side] as $s): ?>
            <li><a class="clip" href="<?php echo ctx_e($s['url']); ?>" target="_blank" rel="noopener">
              <img class="clip__art" src="<?php echo ctx_e($s['img']); ?>" alt="" loading="lazy" referrerpolicy="no-referrer" />
              <span class="clip__body">
                <?php echo ctx_news_logo($s['by']); ?>
                <b class="clip__title"><?php echo ctx_e($s['title']); ?></b>
                <?php if ($s['text']): ?><span class="clip__more"><span class="clip__text"><?php echo ctx_e($s['text']); ?></span></span><?php endif; ?>
                <span class="clip__by"><?php $day = $news_day($s['at']); echo $s['who'] ? 'By ' . ctx_e($s['who']) . ', ' . str_replace(['Today', 'Yesterday'], ['today', 'yesterday'], $day) : $day; ?></span>
              </span>
            </a></li>
            <?php endforeach; ?>
          </ul>
          <?php endforeach; ?>
        </div>
      </section>
