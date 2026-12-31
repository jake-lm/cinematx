<?php
// ═══════════════════════════════════════════════════════════════════════════
//  The job board (jobs/index.php). Members post, an admin approves each one at
//  /_admin/events.php, and anyone can read them. How to reach whoever posted is
//  for signed-in members only, and never sent to the page otherwise.
//
//  jobs.active: 1 public, 2 waiting, 3 not approved, 4 taken down by its poster.
//  A post comes down by itself after `until`.
// ═══════════════════════════════════════════════════════════════════════════
const JOB_KINDS = ['crew' => 'Crew', 'cast' => 'Cast', 'post' => 'Post-production', 'writing' => 'Writing', 'venue' => 'Theatres and events', 'other' => 'Other'];
const JOBS_MAX  = 5;       // up or waiting, from one member
const JOB_DAYS  = 30;      // how long one's up unless they say otherwise
const JOB_LONGEST = 90;

/** What's up now, newest first, with who posted each. */
function ctx_jobs($conn, $now) {
    try {
        $q = $conn->prepare("SELECT j.*, u.name AS who, u.photo FROM `jobs` j JOIN `users` u ON u.id = j.uid AND u.active = 1
                             WHERE j.active = 1 AND j.until > ? ORDER BY j.stamp DESC, j.id DESC");
        $q->execute([$now]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { return []; }      // before bin/setup-jobs.php has run
}

/** Everything one member has posted, for them. */
function ctx_my_jobs($conn, $uid) {
    try {
        $q = $conn->prepare("SELECT * FROM `jobs` WHERE uid = ? ORDER BY active IN (1, 2) DESC, stamp DESC LIMIT 20");
        $q->execute([$uid]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { return []; }
}

/** Where one of their own stands, for its poster. */
function ctx_job_stands(array $j, $now) {
    if ((int)$j['active'] === 2) return 'Waiting for us to look it over';
    if ((int)$j['active'] === 3) return 'Not approved. Change it and it comes back to us';
    if ((int)$j['active'] === 4) return 'Taken down';
    return $j['until'] > $now ? 'Up until ' . date('F j', $j['until']) : 'Ended ' . date('F j', $j['until']);
}

/** "today", "yesterday", "4 days ago", "December 2" */
function ctx_ago($t, $now) {
    $days = (int)round((strtotime('today', $now) - strtotime('today', $t)) / 86400);
    return $days < 1 ? 'today' : ($days === 1 ? 'yesterday' : ($days < 14 ? "$days days ago" : date('F j', $t)));
}

function ctx_jobs_waiting($conn) {
    try { return (int)$conn->query("SELECT COUNT(*) FROM `jobs` WHERE active = 2")->fetchColumn(); } catch (PDOException $e) { return 0; }
}
