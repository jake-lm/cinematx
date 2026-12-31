<?php
// ═══════════════════════════════════════════════════════════════════════════
//  The Instagram accounts the front page points to. The first is ours and always
//  leads; the feed puts the rest in order of their latest post.
//  Handle => [name, a few words, and the venue name if we list its films].
//  Each handle was read off the organisation's own site, 2026-12-30.
//  Their posts come from list/ig_accounts.php; the account must be a business
//  or creator one for Instagram to hand them over.
// ═══════════════════════════════════════════════════════════════════════════
return [
    'cinema.texas'       => ['Cinema, Texas',                   'What’s playing, every day', null],
    'austinfilm'         => ['Austin Film Society',             'AFS Cinema',                 'Austin Film Society'],
    'hyperrealfilmclub'  => ['Hyperreal Film Club',             'Microcinema',                'Hyperreal Film Club'],
    'weluvvideo'         => ['We Luv Video',                    'Video store',                'We Luv Video'],
    'flickcliques'       => ['Flick Clique',                    'Teen film club',             'Flick Clique'],
    'drafthouse'         => ['Alamo Drafthouse',                'All locations',              'Alamo Drafthouse'],
    'paramountaustin'    => ['Paramount Theatre',               'Downtown landmark',          'Paramount Theatre'],
    'fantastic.fest'     => ['Fantastic Fest',                  'Genre film festival',        null],
    'austinfilmfest'     => ['Austin Film Festival',            'Festival and conference',    null],
    'cinelasamericasiff' => ['Cine Las Americas',               'Latin American film festival', null],
    'agliffest'          => ['aGLIFF',                          'LGBTQ+ film festival',       null],
    'aaafilmfest'        => ['Austin Asian American Film Festival', 'Film festival',          null],
    'austinschooloffilm' => ['Austin School of Film',           'Classes and workshops',      null],
];
