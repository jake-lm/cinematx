<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Where the theatres are, for the front page's map (the popup in v7/_map.php).
//
//  shows  whose screenings happen here: [venue, location] as the scrapers name
//         them, null for any location.
//  at     latitude, longitude, from OpenStreetMap.
//
//  Checked 2026-12-30 against OpenStreetMap, the theatres' own sites and the
//  Austin Chronicle. Lakeline's pin is its shopping centre, not the door.
// ═══════════════════════════════════════════════════════════════════════════
return [
    ['name' => 'AFS Cinema',             'address' => '6259 Middle Fiskville Rd, Austin, TX 78752', 'at' => [30.32436, -97.70872], 'shows' => [['Austin Film Society', null]]],
    ['name' => 'Alamo South Lamar',      'address' => '1120 S Lamar Blvd, Austin, TX 78704',        'at' => [30.25581, -97.76362], 'shows' => [['Alamo Drafthouse', 'South Lamar']]],
    ['name' => 'Alamo Mueller',          'address' => '1911 Aldrich St, Austin, TX 78723',          'at' => [30.29864, -97.70436], 'shows' => [['Alamo Drafthouse', 'Mueller']]],
    ['name' => 'Alamo Village',          'address' => '2700 W Anderson Ln, Austin, TX 78757',       'at' => [30.36005, -97.73489], 'shows' => [['Alamo Drafthouse', 'Village']]],
    ['name' => 'Alamo Slaughter Lane',   'address' => '5701 W Slaughter Ln, Austin, TX 78749',      'at' => [30.19878, -97.86884], 'shows' => [['Alamo Drafthouse', 'Slaughter Lane']]],
    ['name' => 'Alamo Lakeline',         'address' => '14028 N US Hwy 183, Austin, TX 78717',       'at' => [30.47798, -97.80333], 'shows' => [['Alamo Drafthouse', 'Lakeline']]],
    ['name' => 'Hyperreal Film Club',    'address' => '301 Chicon St, Austin, TX 78702',            'at' => [30.25898, -97.72343], 'shows' => [['Hyperreal Film Club', null], ['Flick Clique', 'Hyperreal Film Club']]],
    ['name' => 'We Luv Video',           'address' => '100 E North Loop Blvd, Austin, TX 78751',    'at' => [30.31793, -97.72221], 'shows' => [['We Luv Video', null]]],
    ['name' => 'Sekrit Theater',         'address' => '1145 Perry Rd, Austin, TX 78721',            'at' => [30.25954, -97.68445], 'shows' => [['Flick Clique', 'Sekrit Theater']]],
    ['name' => 'Paramount Theatre',      'address' => '713 Congress Ave, Austin, TX 78701',         'at' => [30.26938, -97.74186], 'shows' => [['Paramount Theatre', null]]],
];
