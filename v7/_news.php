<?php
// In the News: headlines from film sites, Austin's first. Gathered by list/feeds.php,
// where the list of sites is. Each one goes to the site that ran it.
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
          <?php foreach (['austin' => 'Around Austin', 'beyond' => 'Everywhere else'] as $side => $head): if (empty($news[$side])) continue; ?>
          <div class="news__col">
            <h3 class="kit__head"><?php echo $head; ?></h3>
            <ul class="news__list">
              <?php foreach ($news[$side] as $s): ?>
              <li><a href="<?php echo ctx_e($s['url']); ?>" target="_blank" rel="noopener"><b><?php echo ctx_e($s['title']); ?></b><span><?php echo ctx_e($s['by']); ?>, <?php echo $news_day($s['at']); ?></span></a></li>
              <?php endforeach; ?>
            </ul>
          </div>
          <?php endforeach; ?>
        </div>
      </section>
