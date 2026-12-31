<?php
// ═══════════════════════════════════════════════════════════════════════════
//  The theatres the front page introduces, in the order they appear.
//  Keyed by the venue name list/fetch_screenings.php gives each one. A theatre
//  with nothing on the calendar is left off the page until it has something,
//  which is why the Paramount (closed for restoration) can stay in this file.
//
//  Facts checked 2026-12-30 against each theatre's own site, KUT, the Austin
//  Chronicle and Community Impact. Check anything new before adding it.
//
//  photo   src    the picture; at  where to hold it when it's cropped
//          by     the credit printed on it, and href, where that credit goes
//          ok     true once we may publish it: an open licence, or the theatre
//                 said yes. Until then it shows only where CTX_DEBUG is on (this
//                 machine), and the panel runs without a picture everywhere else.
// ═══════════════════════════════════════════════════════════════════════════
return [
    'Austin Film Society' => [
        'where' => 'Middle Fiskville Road',
        'about' => 'The nonprofit art house run by the film society Richard Linklater founded. New releases on one screen, film history on the other.',
        'link'  => 'https://www.austinfilm.org/',
        'photo' => [
            'src'  => 'https://gov.texas.gov/uploads/images/film/tft_afscinema_001.jpg',
            'at'   => '50% 50%',
            'by'   => 'Austin Film Society',
            'href' => 'https://gov.texas.gov/film/trail/afs-cinema',
            'ok'   => false,
        ],
    ],
    'Alamo Drafthouse' => [
        'where' => 'Five theatres around town',
        'about' => 'It started here in 1997. Dinner comes to your seat, and old favorites play alongside the new releases.',
        'link'  => 'https://drafthouse.com/austin',
        'photo' => [
            'src'  => 'https://upload.wikimedia.org/wikipedia/commons/thumb/1/17/Alamo_Draft_House_South_Lamar_at_Night.jpg/1280px-Alamo_Draft_House_South_Lamar_at_Night.jpg',
            'at'   => '50% 24%',
            'by'   => 'Nan Palmero, CC BY 2.0',
            'href' => 'https://commons.wikimedia.org/wiki/File:Alamo_Draft_House_South_Lamar_at_Night.jpg',
            'ok'   => true,
        ],
    ],
    'Hyperreal Film Club' => [
        'where' => 'Chicon Street, East Austin',
        'about' => 'A nonprofit microcinema. It ran pop-up screenings for years before getting a home of its own in 2024.',
        'link'  => 'https://hyperrealfilm.club/',
        'photo' => [
            'src'  => 'https://images.squarespace-cdn.com/content/v1/58a13eba20099eb147e68d26/db435e21-b790-4a73-a4be-5a17afb7fa01/hyperreal_opening_holymountain_img_0515.jpeg?format=1500w',
            'at'   => '50% 60%',
            'by'   => 'Hyperreal Film Club',
            'href' => 'https://hyperrealfilm.club/',
            'ok'   => false,
        ],
    ],
    'We Luv Video' => [
        'where' => 'North Loop',
        'about' => 'A volunteer-run video store that kept the old I Luv Video collection in town. It screens films, too.',
        'link'  => 'https://www.weluvvideo.org/',
        'photo' => [
            'src'  => 'https://images.squarespace-cdn.com/content/v1/62e166514da03e7adfe55102/4ef51fab-305b-4b2d-9778-a2dbfa490a50/We-Luv-Video-store-window-display.jpg?format=1500w',
            'at'   => '50% 50%',
            'by'   => 'We Luv Video',
            'href' => 'https://www.weluvvideo.org/',
            'ok'   => false,
        ],
    ],
    'Flick Clique' => [
        'where' => 'Sekrit Theater, Southeast Austin',
        'about' => 'A classic film club run by teenagers, usually on the first Monday of the month.',
        'link'  => 'https://www.flickclique.org/austin-flick-clique',
        'photo' => [
            'src'  => 'https://images.squarespace-cdn.com/content/v1/66bedc183903e96cad45df28/c39cd228-06f6-456a-b015-e33a5e5cce57/Screenshot+2026-09-06+at+1.22.20%E2%80%AFPM.png?format=1500w',
            'at'   => '30% 50%',
            'by'   => 'Austin Flick Clique',
            'href' => 'https://www.flickclique.org/austin-flick-clique',
            'ok'   => false,
        ],
    ],
    'Paramount Theatre' => [
        'where' => 'Congress Avenue, downtown',
        'about' => 'Open since 1915, and home to the Summer Classic Film Series.',
        'link'  => 'https://www.austintheatre.org/',
        'photo' => [
            'src'  => 'https://upload.wikimedia.org/wikipedia/commons/thumb/d/d7/Paramount_Theatre_%28Austin%2C_TX%29_at_night%2C_SXSW_2024.jpg/1280px-Paramount_Theatre_%28Austin%2C_TX%29_at_night%2C_SXSW_2024.jpg',
            'at'   => '55% 50%',
            'by'   => 'Kevin Payravi, CC BY-SA 4.0',
            'href' => 'https://commons.wikimedia.org/wiki/File:Paramount_Theatre_(Austin,_TX)_at_night,_SXSW_2024.jpg',
            'ok'   => true,
        ],
    ],
];
