<?php
// On Film: everything coming up on a real 16, 35 or 70mm print. Gone when nothing is.
// Needs $upcoming (index.php).
$prints = ctx_on_film($upcoming, $now);
if (!$prints) return;
$print_day = function ($t) use ($now) {
    $d = date('Y-m-d', $t);
    return $d === date('Y-m-d', $now) ? (date('G', $t) >= 17 ? 'Tonight' : 'Today') : ($d === date('Y-m-d', strtotime('tomorrow', $now)) ? 'Tomorrow' : date('D, M j', $t));
};
?>
      <section class="card prints" id="on-film" aria-label="On Film">
        <?php $reel('On Film', 'celluloid', ['On the list', '/list/?print=1']); ?>
        <ul class="prints__row">
          <?php foreach (array_slice($prints, 0, 9) as $f):
            $s    = $f['showings'];
            $more = count($s) - 1;
            $f['location'] = $s[0]['loc'];
            $place = $f['venue'] === 'Alamo Drafthouse' && $s[0]['loc'] !== '' ? 'Alamo ' . $s[0]['loc'] : $f['venue']; ?>
          <li><a class="print" href="<?php echo ctx_e($f['url'] ?: '/list/?print=1'); ?>" target="_blank" rel="noopener"<?php echo ctx_screening_hover($f); ?>>
            <span class="print__art"><?php if (!empty($f['poster'])): ?><img src="<?php echo ctx_e($f['poster']); ?>" alt="" loading="lazy" /><?php endif; ?></span>
            <span class="print__txt">
              <span class="print__mm"><?php echo (int)$f['print']; ?><small>mm</small></span>
              <b class="print__title"><?php echo ctx_e($f['display_title']); ?></b>
              <span class="print__when"><?php echo $print_day($s[0]['t']), ', ', str_replace(':00', '', date('g:ia', $s[0]['t'])); ?></span>
              <span class="print__where"><?php echo ctx_e($place); if ($more): ?>, and <?php echo $more, ' more through ', date('M j', end($s)['t']); endif; ?></span>
            </span>
          </a></li>
          <?php endforeach; ?>
        </ul>
      </section>
