<?php
// ═══════════════════════════════════════════════════════════════════════════
//  A front-page section's title. Each is an object of its own ("Section titles"
//  in v7.scss): $reel(title, kind, [link text, href]). Kinds: house, marker,
//  slate, celluloid, bulletin, board, flash, star, chalk,
//  crate, led, finder; and on a profile ribbon, typed, dots. Needs $now.
//
//  The words in 'own' are in lettering of their own, dots inside a solid outline;
//  any others are in the site's. 'set' is the scenery, all of it decoration.
// ═══════════════════════════════════════════════════════════════════════════
$reel_kinds = [
    'house'   => ['own' => [],                    'set' => ''],
    'marker'  => ['own' => ['Spotlight'],         'set' => ''],
    'slate'   => ['own' => ['Director'],          'set' => '<span class="reel__stripes"></span><span class="reel__stripes reel__stripes--b"></span>'],
    'bulletin' => ['own' => ['News'],             'set' => '<span class="reel__live"><span>' . date('l, F j', $now) . '</span></span>'],
    'celluloid' => ['own' => [],                  'set' => '<span class="reel__holes"></span>'],
    'chalk'   => ['own' => [],                    'set' => ''],
    'led'     => ['own' => [],                    'set' => ''],
    'board'   => ['own' => ['Community'],         'set' => '<span class="reel__pins"><i></i><i></i><i></i></span>'],
    'flash'   => ['own' => ['Instagram'],         'set' => '<span class="reel__flash"></span><span class="reel__flash reel__flash--b"></span><span class="reel__hearts"><i></i><i></i><i></i></span>'],
    'star'    => ['own' => ['Featured', 'Member'], 'set' => '<span class="reel__star"><i></i></span>'],
    'finder'  => ['own' => [],                    'set' => '<span class="reel__frame"></span><span class="reel__rec">REC</span>'],
    'ribbon'  => ['own' => [],                    'set' => '<span class="reel__ribbon"></span>'],
    'typed'   => ['own' => [],                    'set' => ''],
    'dots'    => ['own' => [],                    'set' => '<span class="reel__three"><i></i><i></i><i></i></span>'],
    'crate'   => ['own' => ['Resources'],         'set' => '<span class="reel__edge"></span><span class="reel__edge reel__edge--foot"></span><span class="reel__label"></span>'],
];

$reel = function ($title, $kind, $link = null) use ($reel_kinds) {
    $k     = $reel_kinds[$kind];
    $own   = fn($w) => '<span class="reel__own" data-word="' . ctx_e($w) . '">' . ctx_e($w) . '</span>';
    $words = array_map(function ($w) use ($k, $kind, $own) {
        if (!in_array($w, $k['own'], true)) return '<span class="reel__dots">' . ctx_e($w) . '</span>';
        if ($kind === 'board') return '<span>' . implode('', array_map($own, str_split($w))) . '</span>';   // cut out a letter at a time
        if ($kind === 'marker') return '<span class="reel__mark"><span class="reel__dots">' . ctx_e($w) . '</span></span>';   // gone over with a highlighter
        if ($kind === 'bulletin') return '<span class="reel__block"><span class="reel__dots">' . ctx_e($w) . '</span></span>';
        return $own($w);
    }, explode(' ', $title));
    ?>
          <div class="reel reel--<?php echo $kind; ?>">
            <?php if ($k['set']): ?><span aria-hidden="true"><?php echo $k['set']; ?></span><?php endif; ?>

            <h2 class="reel__title" aria-label="<?php echo ctx_e($title); ?>"><?php echo implode(' ', $words); ?></h2>
            <?php if ($link): ?><a class="reel__more" href="<?php echo ctx_e($link[1]); ?>"<?php echo $link[1][0] === '/' ? '' : ' target="_blank" rel="noopener"'; ?>><?php echo ctx_e($link[0]); ?> &rarr;</a><?php endif; ?>
          </div>
<?php };
