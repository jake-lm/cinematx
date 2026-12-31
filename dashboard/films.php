<?php
// Adds, changes and removes a member's own films (v7/_film.php). Only ever theirs:
// every query has their uid in it. See v7/member_films.php.
require dirname(__DIR__) . '/v7/_lib.php';
require_once dirname(__DIR__) . '/v7/member_films.php';

header('Content-Type: application/json');
function film_no($say, $code = 422) { http_response_code($code); exit(json_encode(['ok' => false, 'say' => $say])); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') film_no('Nothing was sent.', 405);
$from = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($from !== '' && preg_replace('#^https?://#', '', $from) !== ($_SERVER['HTTP_HOST'] ?? '')) film_no('Please send it from the site.', 403);
if (!$_POST) film_no('That was too big to send. Try a smaller picture.', 413);
if (ctx_state($conn) !== 'member') film_no('Sign in first.', 403);
$me = ctx_me($conn);

$id  = (int)($_POST['id'] ?? 0);
$old = null;
if ($id) {
    $q = $conn->prepare('SELECT * FROM `member_films` WHERE id = ? AND uid = ?');
    $q->execute([$id, $me['id']]);
    if (!$old = $q->fetch(PDO::FETCH_ASSOC)) film_no('That film isn’t here any more. Reload the page.', 404);
}
$drop = function ($still) { if ($still) @unlink(dirname(__DIR__) . '/uploads/films/' . basename($still)); };

if (($_POST['do'] ?? '') === 'remove') {
    if (!$old) film_no('That film isn’t here any more. Reload the page.', 404);
    $conn->prepare('DELETE FROM `member_films` WHERE id = ? AND uid = ?')->execute([$id, $me['id']]);
    $drop($old['still']);
    exit(json_encode(['ok' => true]));
}

$text = function ($k, $max) {
    $v = $_POST[$k] ?? '';
    return is_string($v) && mb_check_encoding($v, 'UTF-8') ? mb_substr(trim(preg_replace('/[\p{C}\s]+/u', ' ', $v)), 0, $max) : '';
};
[$title, $did, $url, $about, $year] = [$text('title', 255), $text('did', 120), $text('url', 500), $text('about', 300), $text('year', 10)];
if ($title === '') film_no('It needs a title.');
if ($year !== '' && (!ctype_digit($year) || $year < 1890 || $year > date('Y') + 3)) film_no('That year doesn’t look right.');
if ($url !== '') {
    if (!preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) $url = 'https://' . $url;
    if (!ctx_site($url) || !filter_var($url, FILTER_VALIDATE_URL) || !strpos(parse_url($url, PHP_URL_HOST), '.')) film_no('That link doesn’t look right.');
}
if (!$old) {
    $q = $conn->prepare('SELECT COUNT(*) FROM `member_films` WHERE uid = ?');
    $q->execute([$me['id']]);
    if ($q->fetchColumn() >= MEMBER_FILMS_MAX) film_no('That’s the most one profile can hold. Remove one first.');
}

// Theirs if they sent one; otherwise the one we have, until the link changes.
$still = $old['still'] ?? null;
$up    = $_FILES['still'] ?? null;
if ($up && $up['error'] !== UPLOAD_ERR_NO_FILE) {
    [$still, $why] = ctx_take_picture($up, 'films', 1280, 1280, 'picture');
    if (!$still) film_no($why);
} elseif ($url !== '' && (!$still || ($old && $old['url'] !== $url && ctx_video($url)))) {
    $still = ctx_video_still($url) ?? $still;
}

$row = [$title, $year === '' ? null : (int)$year, $did ?: null, $url ?: null, $about ?: null, $still];
if ($old) {
    $conn->prepare('UPDATE `member_films` SET title = ?, year = ?, did = ?, url = ?, about = ?, still = ?, edited = ?' . ($me['admin'] ? '' : ', picked = NULL') . ' WHERE id = ? AND uid = ?')
         ->execute([...$row, time(), $id, $me['id']]);
    if ($still !== $old['still']) $drop($old['still']);
} else {
    $conn->prepare('INSERT INTO `member_films` (title, year, did, url, about, still, uid, stamp) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([...$row, $me['id'], time()]);
}
echo json_encode(['ok' => true]);
