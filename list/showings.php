<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Every film on The List with its showings, for the Saved popup to look its own
//  films up in. The looking up happens in the browser, so what a visitor who
//  isn't signed in has saved is never sent here. Same shape as ctx_keep()'s data.
// ═══════════════════════════════════════════════════════════════════════════
require dirname(__DIR__) . '/v7/_lib.php';

header('Content-Type: application/json');
header('Cache-Control: private, max-age=300');

$file = __DIR__ . '/cache_showings.json';
if (is_file($file) && filemtime($file) > time() - 300) { readfile($file); exit; }

$films = [];
foreach (ctx_enrich(fetch_all_screenings($conn, $CTX_NOW, $CTX_NOW + CTX_LOOKAHEAD_DAYS * 86400)) as $f) {
    [$k, $n] = ctx_film_key($f);
    $films[$k] = $films[$k] ?? ['k' => $k, 'n' => $n, 'f' => $f['display_title'], 'i' => $f['poster'] ?? null, 'v' => $f['venue'], 'u' => $f['url'] ?? null, 's' => []];
    $at  = $films[$k];
    $row = [(int)$f['timestamp'], (string)($f['location'] ?? ''),
            $f['venue'] === $at['v'] ? null : $f['venue'], ($f['url'] ?? null) === $at['u'] ? null : $f['url'],
            $f['display_title'] === $at['f'] ? null : $f['display_title']];
    while (end($row) === null) array_pop($row);
    $films[$k]['s'][] = $row;
}
$json = json_encode(array_values($films), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$tmp  = $file . '.' . getmypid();
if (@file_put_contents($tmp, $json) !== false) @rename($tmp, $file);
echo $json;
