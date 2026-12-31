<?php
// ═══════════════════════════════════════════════════════════════════════════
//  The front page's by-film view — every film on The List, boxed
//
//  Fetched the first time that view is opened rather than rendered into the
//  page, which stays light for everyone who never opens it. All of them at
//  once, so the theatre tabs can narrow them without asking again; initList()
//  shows six at a time, and the posters load as they come into view.
// ═══════════════════════════════════════════════════════════════════════════
require dirname(__DIR__) . '/v7/_lib.php';

$now   = $CTX_NOW;
$films = ctx_enrich(fetch_all_screenings($conn, $now, $now + CTX_LOOKAHEAD_DAYS * 86400));

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, max-age=60');
foreach (ctx_by_film($films, $now) as $f) echo ctx_film_box($f);
