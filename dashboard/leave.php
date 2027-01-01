<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Deletes the account of whoever is signed in (v7/_leave.php). For good.
//
//  Takes the word "delete" and their password, so neither a stray press nor
//  someone else at their computer can do it. Whose account always comes from
//  the session. Admins can't: the site could be left without one.
//
//  Goes:   the account, its pictures, and everything in LEAVE_GOES.
//  Stays:  screenings and classes already on the site, with no one's name on
//          them (uid 0, the same as a visitor's). Other people may be going.
// ═══════════════════════════════════════════════════════════════════════════
require dirname(__DIR__) . '/v7/_lib.php';

const LEAVE_GOES = ['user_roles', 'saved_films', 'email_links', 'mylist', 'member_films', 'jobs', 'posts', 'messages'];

header('Content-Type: application/json');
function leave_no($say, $code = 422) { http_response_code($code); exit(json_encode(['ok' => false, 'say' => $say])); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') leave_no('Nothing was sent.', 405);
$from = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($from !== '' && preg_replace('#^https?://#', '', $from) !== ($_SERVER['HTTP_HOST'] ?? '')) leave_no('Please send it from the site.', 403);
$me = ctx_me($conn);
if (!$me) leave_no('You’re signed out. Sign in and try again.', 403);
$uid = (int)$me['id'];

$q = $conn->prepare("SELECT `password`, `admin`, `photo`, `banner`, `email` FROM `users` WHERE `id` = ?");
$q->execute([$uid]);
$who = $q->fetch(PDO::FETCH_ASSOC);
if (!$who || $who['admin']) leave_no('An admin account can’t be deleted here.', 403);

$word = $_POST['word'] ?? '';
$pw   = $_POST['pw'] ?? '';
if (!is_string($word) || strtolower(trim($word)) !== 'delete') leave_no('Type the word delete in the first box.');
if (!is_string($pw) || $pw === '') leave_no('Put your password in too.');

// Eight wrong passwords an hour, in the sign-in throttle's table.
$q = $conn->prepare("SELECT COUNT(*) FROM `login_attempts` WHERE `ident` = ? AND `ts` > ?");
$q->execute(["leave:$uid", time() - 3600]);
if ((int)$q->fetchColumn() >= 8) leave_no('That’s too many tries. Wait an hour and try again.', 429);
if (!password_verify($pw, (string)$who['password'])) {
    $conn->prepare("INSERT INTO `login_attempts` (`ident`, `ts`) VALUES (?, ?)")->execute(["leave:$uid", time()]);
    leave_no('That’s not your password.');
}

// Every picture of theirs, listed before the rows that name them go.
$pics = [['profiles', $who['photo']], ['banners', $who['banner']]];
$list = function ($sql, $dir) use ($conn, $uid, &$pics) {
    $q = $conn->prepare($sql);
    $q->execute([$uid]);
    foreach ($q->fetchAll(PDO::FETCH_NUM) as $row) foreach ($row as $file) $pics[] = [$dir, $file];
};

try {
    $list("SELECT still FROM `member_films` WHERE uid = ?", 'films');
    $list("SELECT image, image2, image3 FROM `posts` WHERE uid = ?", 'posts');
    $list("SELECT poster FROM `events` WHERE uid = ? AND active <> 1", 'events');

    $conn->beginTransaction();
    foreach (['events', 'classes'] as $t) {
        $conn->prepare("DELETE FROM `$t` WHERE uid = ? AND active <> 1")->execute([$uid]);
        $conn->prepare("UPDATE `$t` SET uid = 0 WHERE uid = ?")->execute([$uid]);
    }
    foreach (LEAVE_GOES as $t) $conn->prepare("DELETE FROM `$t` WHERE uid = ?")->execute([$uid]);
    $conn->prepare("DELETE FROM `login_attempts` WHERE `ident` IN (?, ?, ?)")->execute(["leave:$uid", "resend:$uid", 'email:' . mb_strtolower($who['email'])]);
    $conn->prepare("DELETE FROM `users` WHERE `id` = ? AND `admin` = 0")->execute([$uid]);
    $conn->commit();
} catch (PDOException $x) {
    if ($conn->inTransaction()) $conn->rollBack();
    error_log('Leave: ' . $x->getMessage());
    leave_no('That didn’t work, and nothing was deleted. Try again in a few minutes.', 500);
}

foreach ($pics as [$dir, $file]) if ($file) @unlink(dirname(__DIR__) . "/uploads/$dir/" . basename($file));

// Sign them out here. Anywhere else, ctx_session_check() finds no account and does the same.
$_SESSION = [];
$p = session_get_cookie_params();
setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
session_destroy();
echo json_encode(['ok' => true]);
