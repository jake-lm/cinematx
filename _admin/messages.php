<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Admin — what people wrote in the form in About (v7/_about.php, saved by
//  events/submit.php). New ones first. Done keeps a message, Delete doesn't.
// ═══════════════════════════════════════════════════════════════════════════
require __DIR__ . '/_guard.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_check_csrf();
    $sql = ['done' => "UPDATE `messages` SET done = 1 WHERE id = ?", 'undo' => "UPDATE `messages` SET done = 0 WHERE id = ?", 'delete' => "DELETE FROM `messages` WHERE id = ?"][$_POST['do'] ?? ''] ?? null;
    if ($sql) $conn->prepare($sql)->execute([(int)($_POST['id'] ?? 0)]);
    header('Location: /_admin/messages.php');
    exit;
}

require dirname(__DIR__) . '/v7/_lib.php';
$notes = [];
try {
    $notes = $conn->query("SELECT m.*, u.name AS who FROM `messages` m LEFT JOIN `users` u ON u.id = m.uid ORDER BY m.done, m.stamp DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $x) {}      // none until bin/setup-messages.php has run
$new = count(array_filter($notes, fn($n) => !$n['done']));
$e   = 'ctx_e';

$ctx_title     = 'Messages — Cinema Texas Admin';
$ctx_active    = 'messages';
$ctx_admin_nav = true;
$ctx_shell     = 'admin-shell';
$ctx_scroll    = true;
$ctx_video     = false;
require dirname(__DIR__) . '/v7/_head.php';
require dirname(__DIR__) . '/v7/_chrome.php';
?>

  <main class="canvas">
    <div class="adm">
      <div class="adm__head">
        <h1 class="adm__title">Messages</h1>
        <span class="adm__meta"><?php echo $new; ?> new</span>
      </div>
      <section class="card adm-card">
        <div class="card__body card__body--flush">
          <?php foreach ($notes as $n): ?>
          <div class="adm-row">
            <span class="adm-row__text">
              <span class="adm-row__note"><?php echo nl2br($e($n['body'])); ?></span>
              <span class="adm-row__sub"><?php echo date('D, M j, g:ia', $n['stamp']), ' · ';
                if ($n['who']): ?><a href="/users/profile.php?id=<?php echo (int)$n['uid']; ?>" target="_blank"><?php echo $e($n['who']); ?></a><?php else: ?>A visitor<?php endif;
                if ($n['email']): ?> · <a href="mailto:<?php echo $e($n['email']); ?>"><?php echo $e($n['email']); ?></a><?php else: ?> · no email left<?php endif; ?></span>
            </span>
            <form class="adm-row__end" action="/_admin/messages.php" method="post">
              <?php echo admin_csrf_field(); ?>
              <input type="hidden" name="id" value="<?php echo (int)$n['id']; ?>">
              <button class="btn btn--sm<?php echo $n['done'] ? ' btn--quiet' : ''; ?>" name="do" value="<?php echo $n['done'] ? 'undo' : 'done'; ?>"><?php echo $n['done'] ? 'Mark as new' : 'Done'; ?></button>
              <button class="btn btn--quiet btn--sm" name="do" value="delete" onclick="return confirm('Delete this message for good?');">Delete</button>
            </form>
          </div>
          <?php endforeach; ?>
          <?php if (!$notes): ?><div class="adm-empty">Nothing yet. The form is at the bottom of the front page.</div><?php endif; ?>
        </div>
      </section>
    </div>
  </main>

<?php require dirname(__DIR__) . '/v7/_foot.php'; ?>
