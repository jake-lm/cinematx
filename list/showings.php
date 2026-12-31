<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Every showing on The List, by ctx_show_id(), and nothing else about it.
//  The Saved popup checks its own list against this in the browser, so what
//  someone has saved is never sent here.
// ═══════════════════════════════════════════════════════════════════════════
require dirname(__DIR__) . '/v7/_lib.php';

$films = ctx_enrich(fetch_all_screenings($conn, $CTX_NOW, $CTX_NOW + CTX_LOOKAHEAD_DAYS * 86400));

header('Content-Type: application/json');
header('Cache-Control: private, max-age=300');
echo json_encode(array_values(array_unique(array_map(
    fn($f) => ctx_show_id($f['display_title'], $f['venue'], $f['location'] ?? '', $f['timestamp']), $films
))));
