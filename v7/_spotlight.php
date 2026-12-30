<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Director Spotlight — who the front page's third card is about.
//  To change director, change this file; v7/index.php only lays it out.
//
//  Photo, posters and film ids are TMDB's. The facts below come from
//  cheesynuggets.com (the director's own site) and TMDB, checked 2026-12-30.
//  These are real people: check anything new against a source before adding it.
// ═══════════════════════════════════════════════════════════════════════════
return [
    'name'  => 'Emily Hagins',
    'photo' => 'https://image.tmdb.org/t/p/w500/ogkbtKPDBfErzZt57xclFCEIt3.jpg',
    'crop'  => ['145% auto', '44% 16%'],   // zoom, position: this one hides a sponsor's logo
    'deck'  => 'She made a zombie feature in Austin when she was 12.',
    'link'  => ['Her site', 'https://cheesynuggets.com/'],
    'body'  => 'Hagins grew up here, and a documentary, <a href="https://www.themoviedb.org/movie/83587" target="_blank" rel="noopener"><em>Zombie Girl: The Movie</em></a>, followed her through that first shoot. At 17 she wrote and directed her third feature, which premiered at SXSW. She&rsquo;s based in Los Angeles now.',
    // [TMDB id, title, year, line, poster]
    'films' => [
        [95099,  'Pathogen',                2006, 'Zombies take over Austin. A middle schooler fights back.', 'bdAp35kFvn7U9mLkw6SLUvZyhhi'],
        [84391,  'My Sucky Teen Romance',   2011, 'Vampires turn up at the local sci-fi convention.',          'cJahTWDItCpP8VgrfadQOmBoX9C'],
        [172566, 'Grow Up, Tony Phillips',  2013, 'A high school senior won’t outgrow Halloween.',             'i1sVQapCN8Vs591u8a7GpHujRcT'],
        [429238, 'Coin Heist',              2017, 'Four teens plan to break into the U.S. Mint.',              '6xnUDsQT2PoIdmdmh8jngh5Wacj'],
        [862970, 'Sorry About the Demon',   2022, 'A heartbroken man moves in with a houseful of spirits.',    '9NooPiMm8xK8NNIgQQQS89y1MlG'],
    ],
];
