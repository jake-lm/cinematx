<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Every film on The List with its showings, for the Saved popup to look its own
//  films up in. The looking up happens in the browser, so what a visitor who
//  isn't signed in has saved is never sent here. Same shape as ctx_keep()'s data.
// ═══════════════════════════════════════════════════════════════════════════
require dirname(__DIR__) . '/v7/_lib.php';

header('Content-Type: application/json');
header('Cache-Control: private, max-age=300');

echo json_encode(ctx_listed($conn, $CTX_NOW), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
