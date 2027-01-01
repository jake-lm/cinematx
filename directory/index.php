<?php
// ═══════════════════════════════════════════════════════════════════════════
//  CINEMA TEXAS — The Directory
//
//  Everyone who's a member, newest first. Each card is the head of their profile
//  in small, and leads there. All of them are on the page; initDirectory() in
//  v7.js does the searching and narrowing. ?role=director opens it narrowed.
//
//  Members only. An email or phone can be searched for only if its owner shows it.
// ═══════════════════════════════════════════════════════════════════════════
require dirname(__DIR__) . '/v7/_lib.php';

$me = ctx_me($conn);
if (ctx_state($conn) !== 'member') { header('Location: /' . ($me ? '?welcome=1' : '?error=113&next=' . rawurlencode($_SERVER['REQUEST_URI'] ?? ''))); exit; }

$members = $conn->query(
    "SELECT u.id, u.name, u.photo, u.banner, u.bio, u.lb, u.faves, GROUP_CONCAT(r.role SEPARATOR '|') AS roles,
            IF(u.show_contact = 1, CONCAT_WS(' ', u.email, u.phone), '') AS reach
     FROM `users` u JOIN `user_roles` r ON r.uid = u.id
     WHERE u.active = 1 AND TRIM(u.name) <> ''
     GROUP BY u.id ORDER BY u.sign_date DESC, u.id DESC"
)->fetchAll(PDO::FETCH_ASSOC);

$q = $conn->prepare('SELECT `uid` FROM `mylist` WHERE `fid` = ?');
$q->execute([$me['id']]);
$kept = array_flip($q->fetchAll(PDO::FETCH_COLUMN));

$n = [];   // how many of each role
foreach ($members as &$m) {
    $m['roles'] = ctx_roles_grouped(explode('|', $m['roles']));
    $m['tags']  = [];
    foreach ($m['roles'] as $rg) array_push($m['tags'], $rg['name'], ...$rg['subs']);
    foreach ($m['tags'] as $t) $n[$t] = ($n[$t] ?? 0) + 1;
    $m['faves'] = lb_with_faves($m, lb_saved($m['lb'])[0])['favorites'] ?? [];
}
unset($m);
$n_kept = count(array_filter($members, fn($m) => isset($kept[$m['id']])));

$e   = 'ctx_e';
$tab = fn($key, $word, $count) => '<button type="button" data-role="' . ctx_e($key) . '" aria-pressed="' . ($key === 'all' ? 'true' : 'false') . '">' . ctx_e($word) . ' <span>' . $count . '</span></button>';

$ctx_title  = 'Directory — Cinema Texas';
$ctx_active = 'directory';
$ctx_scroll = true;
$ctx_video  = false;
require dirname(__DIR__) . '/v7/_head.php';
require dirname(__DIR__) . '/v7/_chrome.php';
?>

  <main class="canvas">
    <div class="canvas__in canvas__in--index dir" id="directory">

      <header class="dir__head">
        <div>
          <h1 class="dir__title">Directory</h1>
          <p class="dir__say">The people of Cinema Texas: who makes films here, who writes about them, and who never misses one.</p>
        </div>
        <label class="finder dir__find">
          <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
          <input class="finder__input" id="dir-search" type="search" autocomplete="off" spellcheck="false" placeholder="A name, a role, a favorite film" aria-label="Search members" />
        </label>
      </header>

      <div class="dir__bar">
        <div class="dir__tabs" role="group" aria-label="Role">
          <?php echo $tab('all', 'Everyone', count($members));
          foreach ($roles as $top => $subs) if (isset($n[$top])) echo $tab(ctx_slug($top), $top, $n[$top]);
          echo str_replace('<button', '<button id="dir-kept"' . ($n_kept ? '' : ' hidden'), $tab('saved', 'Saved', $n_kept)); ?>
        </div>
        <?php foreach ($roles as $top => $subs): if (!$subs || !($subs = array_filter($subs, fn($s) => isset($n[$s])))) continue; ?>
        <div class="dir__tabs dir__tabs--sub" role="group" aria-label="Kinds of <?php echo $e(mb_strtolower($top)); ?>" data-under="<?php echo $e(ctx_slug($top)); ?>" hidden>
          <?php foreach ($subs as $s) echo $tab(ctx_slug($s), $s, $n[$s]); ?>
        </div>
        <?php endforeach; ?>
      </div>

      <ul class="dir__all">
        <?php foreach ($members as $m):
          $is_me = (int)$m['id'] === (int)$me['id'];
          $on    = isset($kept[$m['id']]);
          $find  = implode(' ', [$m['name'], implode(' ', $m['tags']), $m['bio'], $m['reach'], preg_replace('/\D/', '', $m['reach']), implode(' ', array_column($m['faves'], 'title'))]); ?>
        <li class="who who--<?php echo $m['banner'] ? 'banner' : (int)$m['id'] % 6; ?>" data-tags="<?php echo $e(implode(' ', array_map('ctx_slug', $m['tags'])) . ($on ? ' saved' : '')); ?>" data-find="<?php echo $e($find); ?>">
          <?php if ($m['banner']): ?><img class="who__banner" src="/uploads/banners/<?php echo $e($m['banner']); ?>" alt="" loading="lazy" /><?php endif; ?>
          <div class="who__top">
            <span class="who__face"><?php if ($m['photo']): ?><img src="/uploads/profiles/<?php echo $e($m['photo']); ?>" alt="" loading="lazy" /><?php else: echo $e(mb_strtoupper(mb_substr(trim($m['name']), 0, 1))); endif; ?></span>
            <?php if ($m['faves']): ?>
            <span class="who__faves"><?php foreach (array_slice($m['faves'], 0, 4) as $f): if (empty($f['poster'])) continue; ?><img src="<?php echo $e($f['poster']); ?>" alt="<?php echo $e($f['title']); ?>" title="<?php echo $e($f['title']); ?>" loading="lazy" /><?php endforeach; ?></span>
            <?php endif; ?>
          </div>
          <div class="who__txt">
            <h2 class="who__name"><a href="<?php echo ctx_member_url($m['id'], $m['name']); ?>"><?php echo $e($m['name']); ?></a><?php if ($is_me): ?> <span>You</span><?php endif; ?></h2>
            <p class="who__roles"><?php echo $e(implode(', ', array_map(fn($rg) => $rg['name'] . ($rg['subs'] ? ' (' . mb_strtolower(implode(', ', $rg['subs'])) . ')' : ''), $m['roles']))); ?></p>
            <?php if ($m['bio']): ?><p class="who__bio"><?php echo $e($m['bio']); ?></p><?php endif; ?>
          </div>
          <?php if (!$is_me): ?>
          <button class="who__keep" type="button" data-save="<?php echo (int)$m['id']; ?>" aria-pressed="<?php echo $on ? 'true' : 'false'; ?>" aria-label="Save <?php echo $e($m['name']); ?>" title="<?php echo $on ? 'Saved' : 'Save'; ?>"><svg viewBox="0 0 12 16" aria-hidden="true"><path d="M1.5 1.5h9v12.4L6 10.6l-4.5 3.3z"/></svg></button>
          <?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
      <p class="dir__none" role="status" hidden>Nobody matches that. <button type="button" id="dir-clear">Show everyone</button></p>
    </div>
  </main>

<?php require dirname(__DIR__) . '/v7/_foot.php'; ?>
