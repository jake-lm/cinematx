<?php
// ═══════════════════════════════════════════════════════════════════════════
//  The theatre map: a popup opened by the landing's Map button.
//  Needs $upcoming and $now. The list is complete without the map beside it;
//  initMap() in v7.js draws that the first time the popup opens, and "Near me"
//  re-sorts the list. Places live in v7/_places.php.
// ═══════════════════════════════════════════════════════════════════════════
$map_next = function (array $shows) use ($upcoming, $now) {
    foreach ($upcoming as $f) {                       // soonest first
        if ($f['timestamp'] <= $now || ($f['source'] ?? '') === 'user') continue;
        foreach ($shows as [$venue, $loc]) {
            if ($f['venue'] !== $venue || ($loc !== null && ($f['location'] ?? '') !== $loc)) continue;
            $day = date('Ymd', $f['timestamp']);
            $day = $day === date('Ymd', $now) ? 'Today'
                 : ($day === date('Ymd', strtotime('tomorrow', $now)) ? 'Tomorrow' : date('D, M j', $f['timestamp']));
            return [ctx_enrich([$f])[0]['display_title'], $day . ', ' . str_replace(':00', '', date('g:ia', $f['timestamp']))];
        }
    }
    return null;
};
?>
<section class="sheet sheet--map" id="sheet-map" role="dialog" aria-modal="true" aria-labelledby="map-title">
  <div class="sheet__head">
    <h2 class="sheet__title" id="map-title">Where the theatres are</h2>
    <button class="btn btn--quiet map__near" id="map-near" type="button"><i class="fa-solid fa-location-crosshairs" aria-hidden="true"></i> <span>Near me</span></button>
    <button class="ibtn" data-close title="Close" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
  </div>
  <div class="map">
    <div class="map__side">
      <p class="map__say" id="map-say" role="status" hidden></p>
      <ol class="map__list" id="map-list">
        <?php foreach (require __DIR__ . '/_places.php' as $i => $p): $next = $map_next($p['shows']); ?>
        <li class="maprow"<?php echo $next ? '' : ' data-quiet'; ?> data-lat="<?php echo $p['at'][0]; ?>" data-lng="<?php echo $p['at'][1]; ?>" data-name="<?php echo ctx_e($p['name']); ?>">
          <button class="maprow__go" type="button">
            <span class="maprow__n"><?php echo $i + 1; ?></span>
            <span class="maprow__txt">
              <span class="maprow__name"><?php echo ctx_e($p['name']); ?> <span class="maprow__far"></span></span>
              <span class="maprow__next"><?php if ($next): ?><b><?php echo ctx_e($next[1]); ?></b> <?php echo ctx_e($next[0]); ?><?php else: ?>No films listed right now<?php endif; ?></span>
            </span>
          </button>
          <a class="maprow__dir" href="https://www.google.com/maps/dir/?api=1&amp;destination=<?php echo rawurlencode($p['name'] . ', ' . $p['address']); ?>" target="_blank" rel="noopener"><?php echo ctx_e(strtok($p['address'], ',')); ?> &middot; Directions</a>
        </li>
        <?php endforeach; ?>
      </ol>
    </div>
    <div class="map__canvas" id="map-canvas"><p class="map__wait" id="map-wait">Drawing the map&hellip;</p></div>
  </div>
</section>
