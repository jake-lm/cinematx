<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Admin — say yes or no to a screening, a class, a post or a job someone sent in
//
//  events.active: 2 waits here, 1 is public, 3 is not approved (a member
//  can change theirs and send it again). Never deletes: it isn't the admin's row.
//  `seen` is when it last changed as of the page being looked at, so nobody
//  approves words they haven't read.
// ═══════════════════════════════════════════════════════════════════════════
require __DIR__ . '/_guard.php';
admin_check_csrf();

$moves = ['approve' => [2, 1], 'decline' => [2, 3], 'takedown' => [1, 3]];
$move  = $moves[$_POST['do'] ?? ''] ?? null;
$error = '';
if ($move) {
    [$table, $when] = ['class' => ['classes', 'stamp'], 'post' => ['posts', 'COALESCE(edited, stamp)'], 'job' => ['jobs', 'COALESCE(edited, stamp)']][$_POST['what'] ?? ''] ?? ['events', 'COALESCE(edited, stamp)'];
    $q = $conn->prepare("UPDATE `$table` SET active = :to WHERE id = :id AND active = :from AND $when = :seen");
    $q->execute([':to' => $move[1], ':from' => $move[0], ':id' => (int)($_POST['event_id'] ?? 0), ':seen' => (int)($_POST['seen'] ?? 0)]);
    if (!$q->rowCount()) $error = '?error=' . urlencode('That one changed since you opened the page. Have another look.');
}
header('Location: /_admin/events.php' . $error);
