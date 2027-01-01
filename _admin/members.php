<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Admin — who's a member. Anyone can sign up now, so this is where one can be
//  turned off: users.active 0 with users.confirmed set. They can still sign in,
//  but nobody sees them and the members' parts are shut to them.
// ═══════════════════════════════════════════════════════════════════════════
require __DIR__ . '/_guard.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_check_csrf();
    $to = ['off' => 0, 'on' => 1][$_POST['do'] ?? ''] ?? null;
    if ($to !== null) $conn->prepare("UPDATE `users` SET active = ? WHERE id = ? AND admin = 0 AND confirmed IS NOT NULL")->execute([$to, (int)($_POST['id'] ?? 0)]);
    header('Location: /_admin/members.php');
    exit;
}

require dirname(__DIR__) . '/v7/_lib.php';
$all = $conn->query("SELECT id, name, email, photo, active, admin, confirmed, sign_date, last_date FROM `users` ORDER BY sign_date DESC LIMIT 500")->fetchAll(PDO::FETCH_ASSOC);
$e   = 'ctx_e';

$ctx_title     = 'Members — Cinema Texas Admin';
$ctx_active    = 'members';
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
        <h1 class="adm__title">Members</h1>
        <span class="adm__meta"><?php echo count(array_filter($all, fn($m) => $m['active'])); ?> members</span>
      </div>
      <section class="card adm-card">
        <div class="card__body card__body--flush">
          <?php foreach ($all as $m): $named = trim((string)$m['name']) !== ''; ?>
          <div class="adm-row">
            <span class="adm-row__text">
              <span class="adm-row__title"><?php if ($m['active'] && $named): ?><a href="<?php echo ctx_member_url($m['id'], $m['name']); ?>" target="_blank"><?php echo $e($m['name']); ?></a><?php else: echo $named ? $e($m['name']) : 'No name yet'; endif; ?></span>
              <span class="adm-row__sub"><?php echo $e($m['email']), ' · joined ', $m['sign_date'] ? date('M j, Y', $m['sign_date']) : 'a while ago'; ?></span>
            </span>
            <form class="adm-row__end" action="/_admin/members.php" method="post">
              <?php echo admin_csrf_field(); ?>
              <input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>">
              <?php if ($m['admin']): ?><span class="post-status status-live">admin</span>
              <?php elseif (!$m['confirmed']): ?><span class="post-status status-prep">hasn&rsquo;t confirmed</span>
              <?php elseif ($m['active']): ?><button class="btn btn--quiet btn--sm" name="do" value="off" onclick="return confirm('Turn off this account? Nobody will see it until you turn it back on.');">Turn off</button>
              <?php else: ?><span class="post-status status-draft">off</span><button class="btn btn--quiet btn--sm" name="do" value="on">Turn on</button><?php endif; ?>
            </form>
          </div>
          <?php endforeach; ?>
        </div>
      </section>
    </div>
  </main>

<?php require dirname(__DIR__) . '/v7/_foot.php'; ?>
