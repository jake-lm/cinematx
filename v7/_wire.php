<?php
// The narrow columns that roll past on either side of In the News and Now Playing.
// $wire(heading, items, classes): each item has url, over, title, text, foot, hover.
// Needs $now.

// What a column says about one showing.
$wire_show = function (array $f, $text = false) use ($now) {
    $day = date('Y-m-d', $f['timestamp']);
    return [
        'url'  => $f['url'] ?? null, 'title' => $f['display_title'], 'text' => $text ? str_replace("\u{a0}", ' ', (string)($f['overview'] ?? '')) : '', 'hover' => ctx_screening_hover($f),
        'over' => $day === date('Y-m-d', $now) ? (date('G', $f['timestamp']) >= 17 ? 'Tonight' : 'Today') : ($day === date('Y-m-d', strtotime('tomorrow', $now)) ? 'Tomorrow' : date('D, M j', $f['timestamp'])),
        'foot' => str_replace(':00', '', date('g:ia', $f['timestamp'])) . ', ' . (($f['location'] ?? '') !== '' && $f['venue'] === 'Alamo Drafthouse' ? 'Alamo ' . $f['location'] : $f['venue']),
    ];
};

$wire = function ($head, array $items, $class) {
    if (count($items) < 3) return;
    echo '<aside class="wire ', $class, '" aria-label="', $head, '"><h3 class="wire__head">', $head, '</h3><div class="wire__view"><div class="wire__roll" style="--n:', count($items), '">';
    foreach ([false, true] as $again) {      // the second follows the first round, so the roll has no end
        echo '<ul class="wire__page"', $again ? ' aria-hidden="true"' : '', '>';
        foreach ($items as $i) {
            $in = '<small>' . ctx_e($i['over']) . '</small><b>' . ctx_e($i['title']) . '</b>' . ($i['text'] ? '<span class="wire__text">' . ctx_e($i['text']) . '</span>' : '') . '<span class="wire__foot">' . ctx_e($i['foot']) . '</span>';
            echo '<li>', $i['url']
                ? '<a class="wire__item" href="' . ctx_e($i['url']) . '" target="_blank" rel="noopener"' . ($again ? ' tabindex="-1"' : '') . ($i['hover'] ?? '') . '>' . $in . '</a>'
                : '<div class="wire__item"' . ($i['hover'] ?? '') . '>' . $in . '</div>', '</li>';
        }
        echo '</ul>';
    }
    echo '</div></div></aside>';
};
