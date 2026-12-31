<?php
// Films by title, for picking favorites in the profile popup (initFaves() in v7.js).
// Members only: it asks TMDB on our key. Writes nothing.
require dirname(__DIR__) . '/v7/_lib.php';
header('Content-Type: application/json');
if (ctx_state($conn) !== 'member') { http_response_code(403); exit('{"films":[]}'); }
session_write_close();
$q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';
echo json_encode(['films' => mb_strlen($q) > 1 ? tmdb_search_movies($q) : []]);
