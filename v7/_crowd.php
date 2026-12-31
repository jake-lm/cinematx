<?php
// ═══════════════════════════════════════════════════════════════════════════
//  The audience under the front page's "Community" title: two rows of people
//  seen from behind, drawn rather than pictured. Fixed seed, so it's the same
//  crowd every visit. A few of them lean now and then (.crowd__lean in v7.scss).
// ═══════════════════════════════════════════════════════════════════════════
return (function () {
    // Shoulders, neck and head around x = 0; the head's crown is near y = 12.
    $body = '<path d="M-39 190V110C-39 72-24 65-9 61V46H9V61C24 65 39 72 39 110V190Z"/><ellipse cy="32" rx="15.5" ry="19.5"/>';
    $hair = [
        '',                                                                     // short
        '<circle cy="27" r="24"/>',                                             // big curls
        '<circle cy="7" r="8"/>',                                               // a bun
        '<path d="M-19 68V31a19 21 0 0 1 38 0V68Z"/>',                          // long
        '<path d="M-17 27a17 17 0 0 1 34 0l11 3v3H-17Z"/>',                     // a cap
        '<path d="M-17 48V30a17 19 0 0 1 34 0V48Z"/>',                          // a bob
        '<path d="M-27 25c9-3 11-3 12-6 2-11 6-10 15-10s13-1 15 10c1 3 3 3 12 6Z"/>',  // a brimmed hat
    ];
    $seed = 7;
    $r    = function ($lo, $hi) use (&$seed) {
        $seed = ($seed * 1103515245 + 12345) % 2147483648;
        return $lo + ($hi - $lo) * ($seed / 2147483648);
    };

    $rows = '';
    foreach ([['back', 0.74, 58, 22], ['front', 1.0, 76, 34]] as [$name, $scale, $gap, $drop]) {
        $people = '';
        for ($x = 20, $last = -1; $x < 1760; $x += $gap * $r(0.92, 1.2)) {
            if ($r(0, 1) < 0.1) continue;                                       // an empty seat
            do { $h = (int)$r(0, count($hair) - 0.001); } while ($h === $last); // no twins side by side
            $last = $h;
            $k    = $scale * $r(0.92, 1.08);
            $lean = $r(0, 1) < 0.3
                ? sprintf(' class="crowd__lean" style="--lean:%.1fdeg;animation-delay:-%.1fs"', $r(0, 1) < 0.5 ? -5 : 5, $r(0, 16)) : '';
            $people .= sprintf('<g transform="translate(%.0f %.0f) scale(%.2f)"><g%s>%s%s</g></g>', $x, $drop + $r(-3, 4), $k, $lean, $body, $hair[$h]);
        }
        $rows .= "<g class=\"crowd__$name\">$people</g>";
    }
    return '<svg class="crowd" width="1760" height="104" viewBox="0 0 1760 104" aria-hidden="true">' . $rows . '</svg>';
})();
