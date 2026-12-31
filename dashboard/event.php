<?php
require '../session_boot.php';
ctx_session_start();
require '../database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['username'])) {
  echo json_encode(['success' => false, 'error' => 'not_logged_in']);
  exit;
}

$uid_q = $conn->prepare("SELECT `id`, `admin`, `active` FROM `users` WHERE `email` = :email AND `active` = 1");
$uid_q->execute([':email' => $_SESSION['username']]);
$who = $uid_q->fetch(PDO::FETCH_ASSOC) ?: [];
$uid = $who['id'] ?? null;

// events.active: 0 draft, 1 live, 2 waiting for an admin, 3 not approved.
// A member's screening reaches 1 only through _admin/event_review.php, and
// changing one that's live sends it back to 2, or approval would mean nothing.
$is_admin = (int)($who['admin'] ?? 0) === 1 && (int)($who['active'] ?? 0) === 1;
$to_review = $is_admin ? '' : ', active = IF(active = 1, 2, active)';

if (!$uid) {
  echo json_encode(['success' => false, 'error' => 'user_not_found']);
  exit;
}

$action = $_GET['action'] ?? '';

function parse_screentime($str) {
  $tz = new DateTimeZone('America/Chicago');
  $dt = DateTime::createFromFormat('Y-m-d\TH:i', $str, $tz);
  return $dt ? $dt->getTimestamp() : null;
}

if ($action === 'create') {
  $title      = trim($_POST['title']      ?? '');
  $location   = trim($_POST['location']   ?? '');
  $address    = trim($_POST['address']    ?? '');
  $screentime = parse_screentime($_POST['screentime'] ?? '');

  if (!$title || !$location || !$screentime) {
    echo json_encode(['success' => false, 'error' => 'missing_fields']); exit;
  }

  $stmt = $conn->prepare("INSERT INTO `events` (uid, title, screentime, location, address, stamp, active)
                          VALUES (:uid, :title, :screentime, :location, :address, :stamp, 0)");
  $stmt->execute([
    ':uid'        => $uid,
    ':title'      => $title,
    ':screentime' => $screentime,
    ':location'   => $location,
    ':address'    => $address ?: null,
    ':stamp'      => time(),
  ]);

  echo json_encode(['success' => true, 'event_id' => (int)$conn->lastInsertId()]);
}
else if ($action === 'update') {
  $event_id   = (int)($_POST['event_id'] ?? 0);
  $title      = trim($_POST['title']      ?? '');
  $location   = trim($_POST['location']   ?? '');
  $address    = trim($_POST['address']    ?? '');
  $screentime = parse_screentime($_POST['screentime'] ?? '');

  if (!$title || !$location || !$screentime) {
    echo json_encode(['success' => false, 'error' => 'missing_fields']); exit;
  }

  $stmt = $conn->prepare("UPDATE `events`
                          SET title=:title, screentime=:screentime, location=:location,
                              address=:address, edited=:edited{$to_review}
                          WHERE id=:id AND uid=:uid");
  $stmt->execute([
    ':title'      => $title,
    ':screentime' => $screentime,
    ':location'   => $location,
    ':address'    => $address ?: null,
    ':edited'     => time(),
    ':id'         => $event_id,
    ':uid'        => $uid,
  ]);

  echo json_encode(['success' => true]);
}
else if ($action === 'publish') {
  $event_id = (int)($_POST['event_id'] ?? 0);

  if ((int)$who['active'] !== 1) { echo json_encode(['success' => false, 'error' => 'not_a_member']); exit; }

  $when = $conn->prepare("SELECT screentime FROM `events` WHERE id=:id AND uid=:uid");
  $when->execute([':id' => $event_id, ':uid' => $uid]);
  $when = $when->fetchColumn();
  if ($when === false)     { echo json_encode(['success' => false, 'error' => 'not_found']); exit; }
  if ((int)$when < time()) { echo json_encode(['success' => false, 'error' => 'past']); exit; }

  $active = $is_admin ? 1 : 2;
  $stmt = $conn->prepare("UPDATE `events` SET active=:active WHERE id=:id AND uid=:uid");
  $stmt->execute([':active' => $active, ':id' => $event_id, ':uid' => $uid]);

  echo json_encode(['success' => true, 'active' => $active]);
}
else if ($action === 'unpublish') {
  $event_id = (int)($_POST['event_id'] ?? 0);

  $stmt = $conn->prepare("UPDATE `events` SET active=0 WHERE id=:id AND uid=:uid AND active IN (1, 2)");
  $stmt->execute([':id' => $event_id, ':uid' => $uid]);

  echo json_encode(['success' => true]);
}
else if ($action === 'get') {
  $event_id = (int)($_GET['event_id'] ?? 0);

  $stmt = $conn->prepare("SELECT id, title, poster, screentime, location, address, stamp, edited, active
                          FROM `events` WHERE id=:id AND uid=:uid");
  $stmt->execute([':id' => $event_id, ':uid' => $uid]);
  $event = $stmt->fetch(PDO::FETCH_ASSOC);

  if ($event) {
    $tz = new DateTimeZone('America/Chicago');
    $event['screentime_local'] = (new DateTime('@' . $event['screentime']))->setTimezone($tz)->format('Y-m-d\TH:i');
    echo json_encode(['success' => true, 'event' => $event]);
  } else {
    echo json_encode(['success' => false, 'error' => 'not_found']);
  }
}
else if ($action === 'upload_poster') {
  $event_id = (int)($_POST['event_id'] ?? 0);

  $check = $conn->prepare("SELECT id, poster FROM `events` WHERE id=:id AND uid=:uid");
  $check->execute([':id' => $event_id, ':uid' => $uid]);
  $row = $check->fetch(PDO::FETCH_ASSOC);
  if (!$row) {
    echo json_encode(['success' => false, 'error' => 'not_found']); exit;
  }

  if (isset($_GET['remove']) && $_GET['remove'] === '1') {
    if (!empty($row['poster'])) {
      $old = __DIR__ . '/../uploads/events/' . $row['poster'];
      if (file_exists($old)) unlink($old);
    }
    $conn->prepare("UPDATE `events` SET poster=NULL WHERE id=:id AND uid=:uid")
         ->execute([':id' => $event_id, ':uid' => $uid]);
    echo json_encode(['success' => true]); exit;
  }

  if (!isset($_FILES['poster']) || $_FILES['poster']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'error' => 'upload_error']); exit;
  }

  $allowed_types = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
  $finfo = finfo_open(FILEINFO_MIME_TYPE);
  $mime  = finfo_file($finfo, $_FILES['poster']['tmp_name']);
  finfo_close($finfo);

  if (!in_array($mime, $allowed_types)) {
    echo json_encode(['success' => false, 'error' => 'invalid_type']); exit;
  }
  if ($_FILES['poster']['size'] > 5 * 1024 * 1024) {
    echo json_encode(['success' => false, 'error' => 'too_large']); exit;
  }

  $ext_map  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
  $ext      = $ext_map[$mime];
  $filename = $event_id . '_' . time() . '.' . $ext;
  $dest     = __DIR__ . '/../uploads/events/' . $filename;

  if (!empty($row['poster'])) {
    $old = __DIR__ . '/../uploads/events/' . $row['poster'];
    if (file_exists($old)) unlink($old);
  }

  if (!move_uploaded_file($_FILES['poster']['tmp_name'], $dest)) {
    echo json_encode(['success' => false, 'error' => 'move_failed']); exit;
  }

  $conn->prepare("UPDATE `events` SET poster=:poster, edited=:edited{$to_review} WHERE id=:id AND uid=:uid")
       ->execute([':poster' => $filename, ':edited' => time(), ':id' => $event_id, ':uid' => $uid]);

  echo json_encode(['success' => true, 'filename' => $filename]);
}
else if ($action === 'delete') {
  $event_id = (int)($_POST['event_id'] ?? 0);

  $check = $conn->prepare("SELECT poster FROM `events` WHERE id=:id AND uid=:uid AND active IN (0, 3)");
  $check->execute([':id' => $event_id, ':uid' => $uid]);
  $row = $check->fetch(PDO::FETCH_ASSOC);

  $stmt = $conn->prepare("DELETE FROM `events` WHERE id=:id AND uid=:uid AND active IN (0, 3)");
  $stmt->execute([':id' => $event_id, ':uid' => $uid]);

  if ($row && !empty($row['poster'])) {
    $old = __DIR__ . '/../uploads/events/' . $row['poster'];
    if (file_exists($old)) unlink($old);
  }

  echo json_encode(['success' => true]);
}
else {
  echo json_encode(['success' => false, 'error' => 'unknown_action']);
}
