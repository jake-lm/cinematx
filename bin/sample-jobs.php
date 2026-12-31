<?php
// Made-up posts, to see the job board with something on it. Only on a CTX_DEBUG machine.
//   php bin/sample-jobs.php          puts them up
//   php bin/sample-jobs.php remove   takes them away
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/database.php';
if (!defined('CTX_DEBUG') || !CTX_DEBUG) exit("Not here: these are made up.\n");
echo $conn->exec("DELETE FROM `jobs` WHERE reach = 'sample@example.com'"), " removed.\n";
if (($argv[1] ?? '') === 'remove') exit;
$who = $conn->query("SELECT u.id FROM `users` u WHERE u.active = 1 AND u.admin = 0 AND TRIM(u.name) <> '' AND EXISTS (SELECT 1 FROM user_roles r WHERE r.uid = u.id AND r.role = 'Filmmaker') ORDER BY u.id DESC")->fetchAll(PDO::FETCH_COLUMN);
if (!$who) exit("No members to post them.\n");
$put = $conn->prepare("INSERT INTO `jobs` (uid, title, kind, paid, rate, place, dates, body, reach, until, stamp, active) VALUES (?,?,?,?,?,?,?,?,'sample@example.com',?,?,?)");
foreach ([
    ['Sound mixer for a two-day short', 'crew', 1, '$300 a day', 'East Austin', 'January 16 and 17', "Small crew of six, one house, mostly two people talking at a kitchen table. You'd need your own kit, two lavs and a boom.\n\nLunch both days, and we wrap by 7.", 0, 1],
    ['Lead for a short, 50s to 60s', 'cast', 1, '$200 a day', 'Lockhart', 'Three days in late January', "A retired projectionist goes back to break into his old theatre. Dry, quiet, a little funny. No experience needed if you're right for it.\n\nSend a photo and a minute of you telling us about your last job.", 2, 1],
    ['Editor for a feature documentary', 'post', 1, '$2,500 flat', 'Remote, or our office on Manor Road', 'February to April', "About 60 hours of footage on Austin's last video stores. We have a paper edit. We work in Resolve.", 4, 1],
    ['Two production assistants, student film', 'crew', 0, null, 'UT campus', 'Saturday, January 9', "One long day. Food, credit, and a copy of the film. Good first set if you've never been on one.", 5, 1],
    ['Weekend projectionist', 'venue', 1, '$18 an hour', 'South Austin', 'Starting in February', "Friday and Saturday nights at a small theatre. We'll train you on 35mm if you've only run digital.", 9, 1],
    ['Writing partner for a western', 'writing', 0, null, 'Anywhere', null, "I have forty pages and no second act. Looking for someone to meet every other week.", 1, 2],
] as $i => [$title, $kind, $paid, $rate, $place, $dates, $body, $ago, $active])
    $put->execute([$who[$i % count($who)], $title, $kind, $paid, $rate, $place, $dates, $body, time() + (30 - $ago) * 86400, time() - $ago * 86400 - 3000, $active]);
echo "6 put up, one of them waiting for approval.\n";
