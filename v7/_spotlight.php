<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Director Spotlight — who the front page's third card is about.
//  To change director, change this file; v7/index.php only lays it out.
//
//  Posters are TMDB's; each film links to its Wikipedia page. The photo is on Wikimedia Commons, CC0 (taken at
//  the Berlinale, 2024). The facts come from Sundance's interview with them,
//  Wikipedia, Cinapse's Fantastic Fest review and TMDB, checked 2026-12-31.
//  These are real people: check anything new against a source before adding it.
//  ALWAYS list the director's first feature, and say it's their first, however
//  hard its poster is to find. It goes last: the list runs newest to oldest.
//  Before them: Emily Hagins, in git (8677ea7).
// ═══════════════════════════════════════════════════════════════════════════
return [
    'name'  => 'David and Nathan Zellner',
    'photo' => 'https://upload.wikimedia.org/wikipedia/commons/thumb/5/5d/Sasquatch_Sunset_%28Berlinale_2024%29_Titania-Palast%2C_David_und_Nathan_Zellner_2.jpg/960px-Sasquatch_Sunset_%28Berlinale_2024%29_Titania-Palast%2C_David_und_Nathan_Zellner_2.jpg',
    'crop'  => ['178% auto', '43% 4%'],   // zoom, position
    'deck'  => 'Legendary Austin duo who’ve been making films their whole lives.',
    'link'  => ['An interview with them', 'https://www.sundance.org/blogs/give-me-the-backstory-get-to-know-david-and-nathan-zellner-the-filmmakers-behind-sasquatch-sunset/'],
    'body'  => 'David studied film at UT, and the two have been based in Austin for more than 20 years. They write, direct and turn up in their own films, going back to <a href="https://en.wikipedia.org/wiki/Plastic_Utopia" target="_blank" rel="noopener"><em>Plastic Utopia</em></a> in 1997. Their latest, <em>Alpha Gang</em>, had its Texas premiere at Fantastic Fest in 2026.',
    // [Wikipedia page, title, year, line, poster: TMDB's name for it, or a file of ours starting with /]
    'films' => [
        ['Alpha_Gang',                  'Alpha Gang',                  2026, 'Aliens pose as a biker gang, then catch human feelings.',     'lCMMf7RgnPX0TVOXvCZuR3r92Ek'],
        ['Sasquatch_Sunset',            'Sasquatch Sunset',            2024, 'A year in the life of a Sasquatch family.',                   '9zdqkbwVGrUl0biGCqCOgvbgaM5'],
        ['Damsel_(2018_film)',          'Damsel',                      2018, 'A pioneer sets out to save his bride from a kidnapping. Maybe.', 'dNZxjsJwmKorpPvd0kquJffYROr'],
        ['Kumiko,_the_Treasure_Hunter', 'Kumiko, the Treasure Hunter', 2014, 'A Tokyo office worker hunts for the money buried in a movie.', 'wZU05LeIZE6azWUCnjYhEHeCDHB'],
        ['Kid-Thing',                   'Kid-Thing',                   2012, 'A 10-year-old runs wild on the outskirts of Austin.',         '6wlaHLefGCmcjCgcCiCLxiICwl1'],
        ['Plastic_Utopia',              'Plastic Utopia',              1997, 'Their first feature. A bitter mime turns to crime.',          '/img/spotlight/plastic-utopia.jpg'],   // TMDB has no poster; this is Letterboxd's
    ],
];
