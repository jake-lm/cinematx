<?php
// ═══════════════════════════════════════════════════════════════════════════
//  "Resources", under On Instagram: where to learn, rent, shoot, get paid for
//  and get help with a film in Austin.
//  Heading => [name, what it's good for, link]. Every link and line was checked
//  against the organisation's own site, 2026-12-30. Prices and hours are left
//  out on purpose: they change, and nobody would think to look here.
//  Needs $reel.
// ═══════════════════════════════════════════════════════════════════════════
$resources = [
    'Learn' => [
        ['Austin School of Film', 'Beginner classes, from Super 8 to editing',         'https://www.motionmediaarts.org/take-classes'],
        ['Austin Public',         'Low-cost training, cameras, studios and airtime',   'https://www.austinfilm.org/austin-public/about-austin-public/'],
        ['Cinemaker Studios',     'Shared studios and equipment, by the month',        'https://www.motionmediaarts.org/cinemaker'],
    ],
    'Gear and stages' => [
        ['Austin Studios',        'Soundstages and production offices, run by AFS',    'https://www.austinfilm.org/facilities/austin-studios/'],
        ['Aduro Studios',         'Pre-lit soundstages, lighting and crew',            'https://www.adurofilm.com/'],
        ['MPS Film',              'Cameras, lenses, lighting and grip',                'https://mpsfilm.com/'],
        ['MP&E',                  'Cinema cameras, lighting and grip trucks',          'https://hdgear.tv/'],
        ['Austin Movie Gear',     'Locally owned camera, lighting and audio rental',   'https://austinmoviegear.com/'],
        ['Austin Camera',         'Film stock, film cameras and developing',           'https://austincamera.com/'],
    ],
    'Money, permits and people' => [
        ['AFS Grants',            'Cash and services for Texas filmmakers',            'https://www.austinfilm.org/afs-grants/afs-grants-overview/'],
        ['Austin Film Commission', 'Locations, and a directory of local crew',         'https://www.austintexas.org/film-commission/'],
        ['City film permits',     'When you need one, and how to get it',              'https://www.austintexas.gov/arts-culture/film-production-austin-city-permits'],
        ['Texas Film Job Hotline', 'Film jobs and internships across the state',       'https://gov.texas.gov/film/hotline'],
        ['WIFT Austin',           'Women in Film & Television: events and programs',   'https://www.wiftaustin.org/'],
    ],
];
?>
        <?php // The outer box is what links scroll to: the card itself moves, being sticky. ?>
        <div class="kit-run" id="resources">
        <aside class="card kit" aria-label="Resources for filmmakers">
          <?php $reel('Resources', 'crate'); ?>
          <div class="kit__in" data-fold="All resources">
            <p class="kit__say">Making something? Start here.</p>
            <?php foreach ($resources as $head => $list): ?>
            <h3 class="kit__head"><?php echo ctx_e($head); ?></h3>
            <ul class="kit__list">
              <?php foreach ($list as [$name, $what, $url]): ?>
              <li><a href="<?php echo ctx_e($url); ?>" target="_blank" rel="noopener"><b><?php echo ctx_e($name); ?></b><span><?php echo ctx_e($what); ?></span></a></li>
              <?php endforeach; ?>
            </ul>
            <?php endforeach; ?>
          </div>
        </aside>
        </div>
