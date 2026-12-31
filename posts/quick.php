<?php
require '../session_boot.php';
ctx_session_start();
require '../database.php';
header('Content-Type: application/json');

if (!isset($_SESSION['username'])) {
  echo json_encode(['success' => false, 'error' => 'not_logged_in']); exit;
}

$uid_q = $conn->prepare("SELECT id, name, photo, admin FROM users WHERE email = :email AND active = 1");
$uid_q->execute([':email' => $_SESSION['username']]);
$uid_row = $uid_q->fetch(PDO::FETCH_ASSOC);

if (!$uid_row) {
  echo json_encode(['success' => false, 'error' => 'user_not_found']); exit;
}
$uid          = $uid_row['id'];
$author_name  = $uid_row['name'];
$author_photo = $uid_row['photo'];

$type = trim($_POST['type'] ?? '');

if ($type === 'delete') {
  $post_id = (int)($_POST['post_id'] ?? 0);
  if (!$post_id) { echo json_encode(['success' => false, 'error' => 'missing id']); exit; }
  $stmt = $conn->prepare("UPDATE posts SET active=0 WHERE id=:id AND uid=:uid");
  $stmt->execute([':id' => $post_id, ':uid' => $uid]);
  echo json_encode(['success' => true]); exit;
}

$content  = trim($_POST['content']  ?? '');
$title    = trim($_POST['title']    ?? '');
$subtitle = trim($_POST['subtitle'] ?? '');

if (!$content && !$title) {
  echo json_encode(['success' => false, 'error' => 'content required']); exit;
}

$post_type = in_array($type, ['post', 'review', 'essay', 'note']) ? $type : 'post';

try {
  $stmt = $conn->prepare(
    "INSERT INTO posts (uid, title, subtitle, content, type, stamp, active)
     VALUES (:uid, :title, :subtitle, :content, :type, :stamp, :active)"
  );
  $stmt->execute([
    ':uid'      => $uid,
    ':title'    => $title    ?: '',
    ':subtitle' => $subtitle ?: null,
    ':content'  => $content,
    ':type'     => $post_type,
    ':stamp'    => time(),
    ':active'   => $uid_row['admin'] ? 1 : 2,      // a member's waits for an admin; see dashboard/post.php
  ]);
} catch (PDOException $e) {
  echo json_encode(['success' => false, 'error' => 'not_saved']); exit;
}

echo json_encode([
  'success' => true,
  'post' => [
    'id'           => (int)$conn->lastInsertId(),
    'uid'          => $uid,
    'content'      => $content,
    'author_name'  => $author_name,
    'author_photo' => $author_photo,
    'date'         => date('M j'),
  ]
]);
