<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Admin — films members have added to their profiles. Put one on the front
//  page (one at a time), or hide one altogether. See v7/member_films.php.
// ═══════════════════════════════════════════════════════════════════════════
require __DIR__ . '/_guard.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_check_csrf();
    [$id, $do] = [(int)($_POST['id'] ?? 0), $_POST['do'] ?? ''];
    if ($do === 'pick') {
        // Only as they saw it: if it's been changed since the page loaded, look again.
        $q = $conn->prepare('UPDATE `member_films` SET picked = ? WHERE id = ? AND active = 1 AND COALESCE(edited, stamp) = ?');
        $q->execute([time(), $id, (int)($_POST['seen'] ?? 0)]);
        if ($q->rowCount()) $conn->prepare('UPDATE `member_films` SET picked = NULL WHERE id <> ?')->execute([$id]);
    }
    elseif ($do === 'unpick') $conn->prepare('UPDATE `member_films` SET picked = NULL WHERE id = ?')->execute([$id]);
    elseif ($do === 'hide')   $conn->prepare('UPDATE `member_films` SET active = 0, picked = NULL WHERE id = ?')->execute([$id]);
    elseif ($do === 'show')   $conn->prepare('UPDATE `member_films` SET active = 1 WHERE id = ?')->execute([$id]);
    header('Location: /_admin/member_films.php');
    exit;
}

require dirname(__DIR__) . '/v7/_lib.php';
$all = $conn->query('SELECT m.*, u.name AS who FROM `member_films` m JOIN `users` u ON u.id = m.uid AND u.active = 1 ORDER BY m.picked IS NULL, m.id DESC LIMIT 300')->fetchAll(PDO::FETCH_ASSOC);
$e   = 'ctx_e';

$ctx_title     = 'Member Films — Cinema Texas Admin';
$ctx_active    = 'member_films';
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
        <h1 class="adm__title">Member Films</h1>
        <span class="adm__meta">One at a time on the front page. It comes down if the member changes it.</span>
      </div>
      <section class="card adm-card">
        <div class="card__body card__body--flush">
          <?php if (!$all): ?><p class="adm-empty">Nobody has added a film yet.</p><?php endif; ?>
          <?php foreach ($all as $m): $url = ctx_site($m['url']); ?>
          <div class="adm-row">
            <?php if ($m['still']): ?><img class="adm-row__still" src="/uploads/films/<?php echo $e($m['still']); ?>" alt="" loading="lazy" /><?php endif; ?>
            <span class="adm-row__text">
              <span class="adm-row__title adm-row__title--full"><?php echo $e($m['title']), $m['year'] ? ' (' . (int)$m['year'] . ')' : ''; ?></span>
              <span class="adm-row__sub"><a href="<?php echo ctx_member_url($m['uid'], $m['who']); ?>" target="_blank"><?php echo $e($m['who']); ?></a><?php echo $m['did'] ? ', ' . $e($m['did']) : ''; ?><?php if ($url): ?> · <a href="<?php echo $e($url); ?>" target="_blank" rel="noopener">watch it</a><?php endif; ?></span>
              <?php if ($m['about']): ?><span class="adm-row__sub adm-row__sub--full"><?php echo $e($m['about']); ?></span><?php endif; ?>
            </span>
            <form class="adm-row__end" action="/_admin/member_films.php" method="post">
              <?php echo admin_csrf_field(); ?>
              <input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>">
              <input type="hidden" name="seen" value="<?php echo (int)($m['edited'] ?: $m['stamp']); ?>">
              <?php if (!$m['active']): ?><span class="post-status status-draft">hidden</span><button class="btn btn--quiet btn--sm" name="do" value="show">Show</button>
              <?php else: ?>
              <?php if ($m['picked']): ?><span class="post-status status-live">on the front page</span><button class="btn btn--quiet btn--sm" name="do" value="unpick">Take off</button>
              <?php else: ?><button class="btn btn--sm" name="do" value="pick">Put on the front page</button><?php endif; ?>
              <button class="btn btn--quiet btn--sm" name="do" value="hide">Hide</button>
              <?php endif; ?>
            </form>
          </div>
          <?php endforeach; ?>
        </div>
      </section>
    </div>
  </main>

<?php require dirname(__DIR__) . '/v7/_foot.php'; ?>
