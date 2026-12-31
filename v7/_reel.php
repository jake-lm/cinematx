<?php
// ═══════════════════════════════════════════════════════════════════════════
//  A front-page section's title. Each is an object of its own ("Section titles"
//  in v7.scss): $reel(title, kind, [link text, href]). Kinds: film, studio,
//  slate, paper, board, flash, star, crate. Needs $now.
//
//  The words in 'own' are in lettering of their own, dots inside a solid outline;
//  any others are in the site's. 'set' is the scenery, all of it decoration.
// ═══════════════════════════════════════════════════════════════════════════
$reel_kinds = [
    'film'    => ['own' => ['Screenings'],        'set' => '<span class="reel__holes"></span><span class="reel__holes reel__holes--foot"></span>'],
    'studio'  => ['own' => ['Film', 'Spotlight'], 'set' => '<span class="reel__sky"><i></i><i></i><i></i></span>'],
    'slate'   => ['own' => ['Director'],          'set' => '<span class="reel__stick"></span><span class="reel__stick reel__stick--top"></span>'],
    'paper'   => ['own' => ['In', 'the', 'News'], 'set' => '<span class="reel__ear">Austin and all over Texas</span><span class="reel__ear reel__ear--day">' . date('l, F j, Y', $now) . '</span>'],
    'board'   => ['own' => ['Community'],         'set' => '<span class="reel__pins"><i></i><i></i><i></i></span>'],
    'flash'   => ['own' => ['Instagram'],         'set' => '<span class="reel__flash"></span><span class="reel__flash reel__flash--b"></span><span class="reel__hearts"><i></i><i></i><i></i></span>'],
    'star'    => ['own' => ['Featured', 'Member'], 'set' => '<span class="reel__star"><i></i></span>'],
    'crate'   => ['own' => ['Resources'],         'set' => '<span class="reel__edge"></span><span class="reel__edge reel__edge--foot"></span><span class="reel__label"></span>'],
];

$reel = function ($title, $kind, $link = null) use ($reel_kinds) {
    $k     = $reel_kinds[$kind];
    $own   = fn($w) => '<span class="reel__own" data-word="' . ctx_e($w) . '">' . ctx_e($w) . '</span>';
    $words = array_map(function ($w) use ($k, $kind, $own) {
        if (!in_array($w, $k['own'], true)) return '<span class="reel__dots">' . ctx_e($w) . '</span>';
        if ($kind === 'board') return '<span>' . implode('', array_map($own, str_split($w))) . '</span>';   // cut out a letter at a time
        return $own($w);
    }, explode(' ', $title));
    ?>
          <div class="reel reel--<?php echo $kind; ?>">
            <span aria-hidden="true"><?php echo $k['set']; ?></span>
            <h2 class="reel__title" aria-label="<?php echo ctx_e($title); ?>"><?php echo implode(' ', $words); ?></h2>
            <?php if ($link): ?><a class="reel__more" href="<?php echo ctx_e($link[1]); ?>"><?php echo ctx_e($link[0]); ?> &rarr;</a><?php endif; ?>
          </div>
<?php };
