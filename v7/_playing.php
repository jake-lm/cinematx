<?php
// Now Playing: the new releases The List leaves out, the eight with the most showings
// this week. Alamo's only, being the one chain we can read (list/wide.php).
//
// The columns either side are for everything that isn't one: smaller new films, wherever
// they're showing, and old ones back in a theatre. Needs $upcoming (index.php), whose
// films haven't been looked up; only the ones that end up here are.
require_once dirname(__DIR__) . '/list/wide.php';
[$wide, $wide_rest] = ctx_wide_releases($now);
if (count($wide) < 4) return;

$wide_name = fn($t) => mb_strtolower(ctx_clean_title($t));
$wide_seen = array_fill_keys(array_map(fn($f) => $wide_name($f['title']), $wide), true);
$small = $old = [];
foreach (array_merge($wide_rest, $upcoming) as $f) {
    $k = $wide_name($f['title']);
    if (isset($wide_seen[$k]) || (empty($f['year']) && !isset($f['week'])) || empty($f['poster']) || ($f['source'] ?? '') === 'user') continue;
    $wide_seen[$k] = true;
    if (empty($f['year']) || $f['year'] >= date('Y', $now) - 1) $small[] = $f; elseif ($f['year'] <= date('Y', $now) - 10) $old[] = $f;
}
$wide_edge = function (array $films, $text) use ($wire_show) {
    usort($films, fn($a, $b) => $a['timestamp'] <=> $b['timestamp']);
    return array_map(function ($f) use ($wire_show, $text) {
        $i = $wire_show($f, $text);
        if (!$text) $i['title'] = preg_replace('/\s*\(\d{4}\)$/', '', $i['title']) . ' (' . $f['year'] . ')';
        return $i;
    }, ctx_enrich(array_slice($films, 0, 14)));
};
?>
      <div class="newsroom newsroom--films">
      <section class="card playing" id="now-playing" aria-label="Now Playing">
        <?php $reel('Now Playing', 'led', ['All of Alamo', 'https://drafthouse.com/austin']); ?>
        <p class="playing__say">The big new releases, at Alamo Drafthouse.</p>
        <ul class="playing__row">
          <?php foreach ($wide as $f):
            $day    = date('Y-m-d', $f['timestamp']) === date('Y-m-d', $now) ? '' : date('D ', $f['timestamp']);
            $places = count(array_unique(array_column($f['showings'], 'loc'))); ?>
          <li><a class="wide" href="<?php echo ctx_e($f['url']); ?>" target="_blank" rel="noopener"<?php echo ctx_screening_hover($f); ?>>
            <span class="wide__art"><img src="<?php echo ctx_e(str_replace('/t/p/w300/', '/t/p/w342/', $f['poster'])); ?>" alt="" loading="lazy" /></span>
            <b class="wide__title"><?php echo ctx_e($f['display_title']); ?></b>
            <span class="wide__when">Next <?php echo $day, str_replace(':00', '', date('g:ia', $f['timestamp'])); ?><span class="wide__loc">, <?php echo ctx_e($f['location']); ?></span></span>
            <span class="wide__bits"><?php echo ctx_e(implode(', ', array_filter([$f['mpa'], $places > 1 ? "$places theatres" : null]))); ?></span>
          </a></li>
          <?php endforeach; ?>
        </ul>
      </section>
      <?php $wire('Smaller releases', $wide_edge($small, true), 'wire--a'); $wire('Back in theatres', $wide_edge($old, false), 'wire--b'); ?>
      </div>
