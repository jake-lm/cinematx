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
// Beside it, two newspaper columns. The first has the recent headlines there wasn't
// room for: one from each publication, then a second from each, and only the newest of
// a weekly round-up.
$news_shown = array_column(array_merge(...array_values($news)), 'url');
$news_rest  = $news_by = [];
foreach (ctx_news_all() as $side => $stories) {
    foreach ($stories as $s) if (!in_array($s['url'], $news_shown, true) && $s['at'] <= $now && $s['at'] > $now - NEWS_DAYS[$side] * 86400) $news_rest[] = $s;
}
usort($news_rest, fn($a, $b) => $b['at'] <=> $a['at']);
$news_turn = [[], []];
foreach ($news_rest as $s) {
    if (stripos($s['title'], 'This Week in') === 0 && ($news_by['weekly'] = ($news_by['weekly'] ?? 0) + 1) > 1) continue;
    $paper = ctx_news_paper($s['by']);
    $turn  = $news_by[$paper] = ($news_by[$paper] ?? -1) + 1;
    if ($turn < 2) $news_turn[$turn][] = $s;
}
$news_rest = array_slice(array_merge(...$news_turn), 0, 12);
$news_more = array_map(fn($s) => [
    'url' => $s['url'], 'over' => $s['by'], 'title' => $s['title'], 'text' => $s['text'],
    'foot' => implode(', ', array_filter([$s['who'], $s['who'] ? str_replace(['Today', 'Yesterday'], ['today', 'yesterday'], $news_day($s['at'])) : $news_day($s['at'])])),
], $news_rest);

// The second has the films showing once in the next week and not again for as far
// ahead as the list goes, at any theatre. Needs $upcoming (index.php), which hasn't been
// looked up; only the few that qualify are.
$news_name  = fn($t) => mb_strtolower(ctx_clean_title($t));
$news_shows = [];
foreach ($upcoming as $f) $news_shows[$news_name($f['title'])][$f['timestamp'] . $f['venue'] . ($f['location'] ?? '')] = $f;
$news_once = array_filter(array_map(fn($all) => count($all) === 1 ? reset($all) : null, $news_shows), fn($f) => $f && $f['timestamp'] > $now && $f['timestamp'] < strtotime('today +8 days', $now));
$news_once = array_filter(ctx_enrich(array_values($news_once)), fn($f) => ($n = $news_name($f['display_title'])) === $news_name($f['title']) || empty($news_shows[$n]));   // now its name is settled, still only once
usort($news_once, fn($a, $b) => $a['timestamp'] <=> $b['timestamp']);
$news_once = array_map(function ($f) use ($now) {
    $day = date('Y-m-d', $f['timestamp']);
    return [
        'url'  => $f['url'] ?? null, 'title' => $f['display_title'], 'text' => '', 'hover' => ctx_screening_hover($f),
        'over' => $day === date('Y-m-d', $now) ? (date('G', $f['timestamp']) >= 17 ? 'Tonight' : 'Today') : ($day === date('Y-m-d', strtotime('tomorrow', $now)) ? 'Tomorrow' : date('D, M j', $f['timestamp'])),
        'foot' => str_replace(':00', '', date('g:ia', $f['timestamp'])) . ', ' . (($f['location'] ?? '') !== '' && $f['venue'] === 'Alamo Drafthouse' ? 'Alamo ' . $f['location'] : $f['venue']),
    ];
}, array_slice($news_once, 0, 12));

$news_wire = function ($head, array $items, $class) {
    if (count($items) < 3) return;
    echo '<aside class="wire ', $class, '" aria-label="', $head, '"><h3 class="wire__head">', $head, '</h3><div class="wire__view"><div class="wire__roll" style="--n:', count($items), '">';
    foreach ([false, true] as $again) {      // the second follows the first round, so the roll has no end
        echo '<ul class="wire__page"', $again ? ' aria-hidden="true"' : '', '>';
        foreach ($items as $i) {
            $in = '<small>' . ctx_e($i['over']) . '</small><b>' . ctx_e($i['title']) . '</b>' . ($i['text'] ? '<span class="wire__text">' . ctx_e($i['text']) . '</span>' : '') . '<span class="wire__foot">' . ctx_e($i['foot']) . '</span>';
            echo '<li>', $i['url']
                ? '<a class="wire__item" href="' . ctx_e($i['url']) . '" target="_blank" rel="noopener"' . ($again ? ' tabindex="-1"' : '') . ($i['hover'] ?? '') . '>' . $in . '</a>'
                : '<div class="wire__item"' . ($i['hover'] ?? '') . '>' . $in . '</div>', '</li>';
        }
        echo '</ul>';
    }
    echo '</div></div></aside>';
};
?>
      <div class="newsroom">
      <section class="card news" id="news" aria-label="In the News">
        <?php $reel('In the News', 'bulletin'); ?>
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
      <?php $news_wire('More headlines', $news_more, 'wire--a'); $news_wire('One night only', $news_once, 'wire--b'); ?>
      </div>
