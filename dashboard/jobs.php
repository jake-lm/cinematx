<?php
// Adds, changes and takes down a member's posts on the job board (v7/_job.php). Only
// ever theirs: every query has their uid in it. See v7/jobs.php.
require dirname(__DIR__) . '/v7/_lib.php';
require_once dirname(__DIR__) . '/v7/jobs.php';

header('Content-Type: application/json');
function job_no($say, $code = 422) { http_response_code($code); exit(json_encode(['ok' => false, 'say' => $say])); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') job_no('Nothing was sent.', 405);
$from = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($from !== '' && preg_replace('#^https?://#', '', $from) !== ($_SERVER['HTTP_HOST'] ?? '')) job_no('Please send it from the site.', 403);
if (ctx_state($conn) !== 'member') job_no('Sign in first.', 403);
$me = ctx_me($conn);

$id  = (int)($_POST['id'] ?? 0);
$old = null;
if ($id) {
    $q = $conn->prepare('SELECT * FROM `jobs` WHERE id = ? AND uid = ?');
    $q->execute([$id, $me['id']]);
    if (!$old = $q->fetch(PDO::FETCH_ASSOC)) job_no('That post isn’t here any more. Reload the page.', 404);
}
if (($_POST['do'] ?? '') === 'remove') {
    if (!$old) job_no('That post isn’t here any more. Reload the page.', 404);
    $conn->prepare('UPDATE `jobs` SET active = 4, edited = ? WHERE id = ? AND uid = ?')->execute([time(), $id, $me['id']]);
    exit(json_encode(['ok' => true]));
}

$raw  = fn($k) => is_string($_POST[$k] ?? null) && mb_check_encoding($_POST[$k], 'UTF-8') ? $_POST[$k] : '';
$text = fn($k, $max) => mb_substr(trim(preg_replace('/[\p{C}\s]+/u', ' ', $raw($k))), 0, $max);
[$title, $kind, $paid, $rate, $place, $dates, $reach] = [$text('title', 120), $text('kind', 20), $text('paid', 1), $text('rate', 80), $text('place', 120), $text('dates', 120), $text('reach', 255)];
$body = trim(preg_replace(['/[^\P{C}\n]+/u', '/\n{3,}/'], ['', "\n\n"], str_replace(["\r\n", "\r"], "\n", $raw('body'))));

if ($title === '' || $place === '' || $body === '') job_no('It needs a title, a place and a description.');
if (!isset(JOB_KINDS[$kind]))                       job_no('Pick what kind of work it is.');
if ($paid !== '0' && $paid !== '1')                 job_no('Say whether it’s paid.');
if (mb_strlen($body) > 2000)                        job_no('That’s a bit long. Keep it under 2,000 characters.');
if (!filter_var($reach, FILTER_VALIDATE_EMAIL)) {
    if ($reach !== '' && !preg_match('#^[a-z][a-z0-9+.-]*:#i', $reach)) $reach = 'https://' . $reach;
    if ($reach === '' || str_contains($reach, '@') || !ctx_site($reach) || !filter_var($reach, FILTER_VALIDATE_URL) || !strpos((string)parse_url($reach, PHP_URL_HOST), '.')) job_no('Say how to reach you: an email, or a link to apply.');
}
$until = DateTime::createFromFormat('!Y-m-d', $raw('until'), new DateTimeZone('America/Chicago'));
$until = $until ? $until->setTime(23, 59)->getTimestamp() : 0;
if ($until < time())                                     job_no('Pick a day to take it down that hasn’t passed.');
if ($until > time() + (JOB_LONGEST + 1) * 86400)         job_no('It can stay up for ' . JOB_LONGEST . ' days at most. You can post it again after.');

$q = $conn->prepare('SELECT COUNT(*) FROM `jobs` WHERE uid = ? AND id <> ? AND (active = 2 OR (active = 1 AND until > ?))');
$q->execute([$me['id'], $id, time()]);
if ($q->fetchColumn() >= JOBS_MAX) job_no('You have ' . JOBS_MAX . ' up already. Take one down first.');

$row  = [$title, $kind, (int)$paid, $paid === '1' ? ($rate ?: null) : null, $place, $dates ?: null, $body, $reach, $until, $me['admin'] ? 1 : 2];
if ($old) {
    // One that had come down goes back to the top; a correction stays where it was.
    $fresh = (int)$old['active'] === 4 || ((int)$old['active'] === 1 && $old['until'] < time());
    $conn->prepare('UPDATE `jobs` SET title = ?, kind = ?, paid = ?, rate = ?, place = ?, dates = ?, body = ?, reach = ?, until = ?, active = ?, edited = ?, stamp = ? WHERE id = ? AND uid = ?')
         ->execute([...$row, time(), $fresh ? time() : $old['stamp'], $id, $me['id']]);
} else {
    $conn->prepare('INSERT INTO `jobs` (title, kind, paid, rate, place, dates, body, reach, until, active, uid, stamp) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
         ->execute([...$row, $me['id'], time()]);
}
echo json_encode(['ok' => true]);
