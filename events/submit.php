<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Takes the Submit a screening popup (v7/_submit.php), from anyone, and the
//  Add a class one (v7/_classes.php), which sends kind=class. Classes go in a
//  table of their own and wait the same way. The form in About sends
//  kind=message, which is never public: it's read at /_admin/messages.php.
//
//  Nothing sent here is public until an admin approves it (events.active = 2;
//  see _admin/event_review.php), except an admin's own. uid is the member who
//  sent it, or 0 for someone not signed in.
//
//  Being open to the world: one origin, a trap field, a few an hour from one
//  address, a ceiling on the queue, and posters are redrawn rather than
//  stored, so what's saved is a picture and nothing else.
// ═══════════════════════════════════════════════════════════════════════════
require dirname(__DIR__) . '/v7/_lib.php';

const SUBMIT_AN_HOUR = 6;
const SUBMIT_QUEUE   = 200;      // waiting, from people not signed in

header('Content-Type: application/json');
function submit_no($say, $code = 422) { http_response_code($code); exit(json_encode(['ok' => false, 'say' => $say])); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') submit_no('Nothing was sent.', 405);
$from = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($from !== '' && preg_replace('#^https?://#', '', $from) !== ($_SERVER['HTTP_HOST'] ?? '')) submit_no('Please send it from the site.', 403);
if (!$_POST) submit_no('That was too big to send. Try a smaller poster.', 413);
if (($_POST['homepage'] ?? '') !== '') exit(json_encode(['ok' => true, 'live' => false]));       // a bot; let it think so

$text = function ($k) {
    $v = $_POST[$k] ?? '';
    return is_string($v) && mb_check_encoding($v, 'UTF-8') ? mb_substr(trim(preg_replace('/[\p{C}\s]+/u', ' ', $v)), 0, 255) : '';
};
[$title, $where, $address] = [$text('title'), $text('location'), $text('address')];
$class   = ($_POST['kind'] ?? '') === 'class';
$note    = ($_POST['kind'] ?? '') === 'message';
$teacher = $text('teacher');
$link    = is_string($_POST['url'] ?? null) ? trim($_POST['url']) : '';
$at = DateTime::createFromFormat('!Y-m-d\TH:i', substr($text('screentime'), 0, 16), new DateTimeZone('America/Chicago'));
$at = $at ? $at->getTimestamp() : 0;
if ($note) {
    $body = is_string($_POST['body'] ?? null) && mb_check_encoding($_POST['body'], 'UTF-8') ? str_replace(["\r\n", "\r"], "\n", $_POST['body']) : '';
    $body = trim(preg_replace(['/[^\P{C}\n]+/u', '/\n{3,}/'], ['', "\n\n"], $body));      // line breaks stay
    $mail = $text('email');
    if ($body === '')                                              submit_no('Write something first.');
    if (mb_strlen($body) > 3000)                                   submit_no('That’s a bit long. Keep it under 3,000 characters.');
    if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) submit_no('That email doesn’t look right. Fix it, or leave it out.');
} else {
if ($class && ($title === '' || $where === '' || $teacher === '' || !$at || $link === '')) submit_no('It needs a name, who’s teaching, a place, a date and time, and a link.');
if ($class && $link !== '' && !preg_match('#^[a-z][a-z0-9+.-]*:#i', $link)) $link = 'https://' . $link;
if ($class && (!preg_match('#^https?://[^\s/]+\.[^\s]+$#i', $link) || strlen($link) > 500 || !filter_var($link, FILTER_VALIDATE_URL))) submit_no('That link doesn’t look right. It should be the page where people sign up.');
if ($title === '' || $where === '' || !$at) submit_no('It needs a title, a place, and a date and time.');
if ($at < time())                       submit_no('That date has already passed.');
if ($at > strtotime('+1 year'))         submit_no('That’s more than a year away. Check the date.');
}

$me     = ctx_state($conn) === 'member' ? ctx_me($conn) : null;
$admin  = !empty($me['admin']);

if (!$admin) {
    // The sign-in throttle's table, whose own sweep clears anything over an hour old.
    $ident = 'submit:' . ($_SERVER['REMOTE_ADDR'] ?? '');
    $conn->prepare("DELETE FROM `login_attempts` WHERE `ts` < ?")->execute([time() - 3600]);
    $q = $conn->prepare("SELECT COUNT(*) FROM `login_attempts` WHERE `ident` = ? AND `ts` > ?");
    $q->execute([$ident, time() - 3600]);
    if ($q->fetchColumn() >= SUBMIT_AN_HOUR) submit_no('That’s a lot at once. Try again in an hour.', 429);
    if (!$me && $conn->query("SELECT COUNT(*) FROM " . ($note ? '`messages` WHERE done = 0' : ($class ? '`classes`' : '`events`') . ' WHERE active = 2') . " AND uid = 0")->fetchColumn() >= SUBMIT_QUEUE) {
        submit_no('We have a pile to get through. Try again in a day or two.', 429);
    }
    $q = $conn->prepare($note ? "SELECT COUNT(*) FROM `messages` WHERE body = ? AND stamp > ?" : ($class ? "SELECT COUNT(*) FROM `classes` WHERE title = ? AND location = ? AND starts = ? AND active IN (1, 2)"
                               : "SELECT COUNT(*) FROM `events` WHERE title = ? AND location = ? AND screentime = ? AND active IN (1, 2)"));
    $q->execute($note ? [$body, time() - 86400] : [$title, $where, $at]);
    if ($q->fetchColumn()) submit_no('We already have that one. Thanks!', 409);
}

if ($note) {
    $conn->prepare("INSERT INTO `messages` (uid, email, body, stamp) VALUES (?, ?, ?, ?)")->execute([(int)($me['id'] ?? 0), $mail ?: null, $body, time()]);
    if (!$admin) $conn->prepare("INSERT INTO `login_attempts` (`ident`, `ts`) VALUES (?, ?)")->execute([$ident, time()]);
    exit(json_encode(['ok' => true, 'reply' => $mail !== '']));
}

if ($class) {
    $conn->prepare("INSERT INTO `classes` (uid, title, teacher, location, starts, url, stamp, active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
         ->execute([(int)($me['id'] ?? 0), $title, $teacher, $where, $at, $link, time(), $admin ? 1 : 2]);
    if (!$admin) $conn->prepare("INSERT INTO `login_attempts` (`ident`, `ts`) VALUES (?, ?)")->execute([$ident, time()]);
    exit(json_encode(['ok' => true, 'live' => $admin, 'member' => (bool)$me]));
}

$poster = null;
$up     = $_FILES['poster'] ?? null;
if ($up && $up['error'] !== UPLOAD_ERR_NO_FILE) {
    [$poster, $why] = ctx_take_picture($up, 'events', 1000, 1500, 'poster');
    if (!$poster) submit_no($why);
}

$conn->prepare("INSERT INTO `events` (uid, title, screentime, location, address, poster, stamp, active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
     ->execute([(int)($me['id'] ?? 0), $title, $at, $where, $address ?: null, $poster, time(), $admin ? 1 : 2]);
if (!$admin) $conn->prepare("INSERT INTO `login_attempts` (`ident`, `ts`) VALUES (?, ?)")->execute([$ident, time()]);

echo json_encode(['ok' => true, 'live' => $admin, 'member' => (bool)$me]);
