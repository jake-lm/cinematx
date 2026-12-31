<?php
// ═══════════════════════════════════════════════════════════════════════════
//  A member's saved films: add, remove, or note what's changed about them.
//  Always the signed-in member's own. Everyone else's stay in their browser and
//  never come here. initSaved() in v7.js is the only caller.
// ═══════════════════════════════════════════════════════════════════════════
require dirname(__DIR__) . '/v7/_lib.php';

const SAVED_MOST = 2000;

header('Content-Type: application/json');
function saved_no($code) { http_response_code($code); exit(json_encode(['ok' => false])); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') saved_no(405);
$from = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($from !== '' && preg_replace('#^https?://#', '', $from) !== ($_SERVER['HTTP_HOST'] ?? '')) saved_no(403);
$me = ctx_me($conn);
if (!$me) saved_no(401);
$uid = (int)$me['id'];

$films = json_decode(is_string($_POST['films'] ?? null) ? $_POST['films'] : '', true);
if (!is_array($films) || count($films) > 500) saved_no(422);

$text = fn($v, $max) => is_string($v) ? mb_substr(trim($v), 0, $max) : '';
$when = fn($v) => is_int($v) && $v > 0 && $v < 4e9 ? $v : 0;
$left = SAVED_MOST - count(ctx_saved_films($conn, $uid) ?? []);

$add  = $conn->prepare("INSERT IGNORE INTO `saved_films` (uid, k, n, title, poster, added, ends, back) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
$mark = $conn->prepare("UPDATE `saved_films` SET ends = ?, back = ? WHERE uid = ? AND k = ?");
$drop = $conn->prepare("DELETE FROM `saved_films` WHERE uid = ? AND k = ?");
foreach ($films as $x) {
    if (!is_array($x)) continue;
    [$k, $n, $f, $i] = [$text($x['k'] ?? '', 190), $text($x['n'] ?? '', 190), $text($x['f'] ?? '', 255), $text($x['i'] ?? '', 500)];
    if (!preg_match('/^(tt\d+|t:.+)$/su', $k)) continue;
    switch ($_POST['do'] ?? '') {
        case 'add':
            if ($n === '' || $f === '' || $left-- <= 0) break;
            if (!preg_match('#^(https://|/uploads/)[^\s"<>]+$#', $i)) $i = null;
            $add->execute([$uid, $k, $n, $f, $i, $when($x['a'] ?? 0) ?: time(), $when($x['e'] ?? 0), $when($x['b'] ?? 0)]);
            break;
        case 'mark':   $mark->execute([$when($x['e'] ?? 0), $when($x['b'] ?? 0), $uid, $k]); break;
        case 'remove': $drop->execute([$uid, $k]); break;
    }
}
echo json_encode(['ok' => true, 'films' => ctx_saved_films($conn, $uid)]);
