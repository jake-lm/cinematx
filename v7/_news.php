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
// Newspaper columns rolling past either side, on a desk: the headlines there wasn't
// room for. Decoration, so not links and not read out.
$news_shown = array_column(array_merge(...array_values($news)), 'url');
$news_rest  = [];
foreach (ctx_news_all() as $side => $stories) {
    foreach ($stories as $s) if (!in_array($s['url'], $news_shown, true) && $s['at'] <= $now && $s['at'] > $now - NEWS_DAYS[$side] * 86400) $news_rest[] = $s;
}
usort($news_rest, fn($a, $b) => $b['at'] <=> $a['at']);
$news_wire = function ($odd) use ($news_rest) {
    $mine = array_values(array_filter($news_rest, fn($i) => $i % 2 === $odd, ARRAY_FILTER_USE_KEY));
    if (count($mine) < 3) return;
    while (count($mine) < 12) $mine = array_merge($mine, $mine);
    $mine = array_slice($mine, 0, 14);
    echo '<div class="wire', $odd ? ' wire--b' : '', '" aria-hidden="true"><div class="wire__roll">';
    for ($twice = 0; $twice < 2; $twice++) {      // the second follows the first round, so the roll has no end
        echo '<div class="wire__page">';
        foreach ($mine as $i => $s) echo '<p class="wire__item"><small>', ctx_e($s['by']), '</small><b>', ctx_e($s['title']), '</b><i style="--n:', 3 + ($i * 5) % 4, '"></i></p>';
        echo '</div>';
    }
    echo '</div></div>';
};
?>
      <div class="newsroom">
      <?php $news_wire(0); ?>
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
      <?php $news_wire(1); ?>
      </div>
