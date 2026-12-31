<?php
// ═══════════════════════════════════════════════════════════════════════════
//  The theatres the front page introduces, in the order they appear.
//  Keyed by the venue name list/fetch_screenings.php gives each one. A theatre
//  with nothing on the calendar is left off the page until it has something,
//  which is why the Paramount (closed for restoration) can stay in this file.
//
//  Facts checked 2026-12-30 against each theatre's own site, KUT, the Austin
//  Chronicle and Community Impact. Check anything new before adding it.
// ═══════════════════════════════════════════════════════════════════════════
return [
    'Austin Film Society' => [
        'where' => 'Middle Fiskville Road',
        'about' => 'The nonprofit art house run by the film society Richard Linklater founded. New releases on one screen, film history on the other.',
        'link'  => 'https://www.austinfilm.org/',
    ],
    'Alamo Drafthouse' => [
        'where' => 'Five theatres around town',
        'about' => 'It started here in 1997. Dinner comes to your seat, and old favorites play alongside the new releases.',
        'link'  => 'https://drafthouse.com/austin',
    ],
    'Hyperreal Film Club' => [
        'where' => 'Chicon Street, East Austin',
        'about' => 'A nonprofit microcinema. It ran pop-up screenings for years before getting a home of its own in 2024.',
        'link'  => 'https://hyperrealfilm.club/',
    ],
    'We Luv Video' => [
        'where' => 'North Loop',
        'about' => 'A volunteer-run video store that kept the old I Luv Video collection in town. It screens films, too.',
        'link'  => 'https://www.weluvvideo.org/',
    ],
    'Flick Clique' => [
        'where' => 'Sekrit Theater, Southeast Austin',
        'about' => 'A classic film club for teenagers, usually on the first Monday of the month.',
        'link'  => 'https://www.flickclique.org/austin-flick-clique',
    ],
    'Paramount Theatre' => [
        'where' => 'Congress Avenue, downtown',
        'about' => 'Open since 1915, and home to the Summer Classic Film Series.',
        'link'  => 'https://www.austintheatre.org/',
    ],
];
