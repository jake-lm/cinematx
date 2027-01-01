<?php
// ═══════════════════════════════════════════════════════════════════════════
//  CINEMA TEXAS — a member's profile
//  Who they are over their banner; under it the films they've made, the ones
//  they've saved and what they've written, and beside those what they've been
//  watching.
//
//  Members only. Their email and phone, and their saved films, show only if
//  they've said so (v7/_edit.php); your own page always shows you your films.
// ═══════════════════════════════════════════════════════════════════════════
require dirname(__DIR__) . '/v7/_lib.php';
require_once dirname(__DIR__) . '/list/scraper_letterboxd.php';
require_once dirname(__DIR__) . '/v7/member_films.php';

$now = $CTX_NOW;
$me  = ctx_me($conn);
if (ctx_state($conn) !== 'member') { header('Location: /' . ($me ? '?welcome=1' : '?error=113&next=' . rawurlencode($_SERVER['REQUEST_URI'] ?? ''))); exit; }

$q = $conn->prepare("SELECT * FROM `users` WHERE `id` = :id AND `active` = 1 LIMIT 1");
$q->execute([':id' => (int)($_GET['id'] ?? $me['id'])]);
$who = $q->fetch(PDO::FETCH_ASSOC);
if (!$who) { header('Location: /directory'); exit; }

// One address each. Old links, and ones from before they changed their name, come here.
$here = ctx_member_url($who['id'], $who['name']);
if ($_SERVER['REQUEST_METHOD'] === 'GET' && rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH)) !== $here) {
    $rest = http_build_query(array_diff_key($_GET, ['id' => 1]));
    header('Location: ' . $here . ($rest === '' ? '' : '?' . $rest));
    exit;
}

$is_me = (int)$who['id'] === (int)$me['id'];
$first = preg_split('/\s+/', trim($who['name']))[0];
$who_roles = ctx_roles_grouped(ctx_user_roles($conn, $who['id']));

$q = $conn->prepare("SELECT id, title, subtitle, type, stamp FROM posts WHERE active = 1 AND uid = ? AND type IN ('review','essay') ORDER BY stamp DESC");
$q->execute([$who['id']]);
$writing = $q->fetchAll(PDO::FETCH_ASSOC);

$made    = ctx_member_films($conn, $who['id'], $is_me);
$shares  = $is_me || $who['show_saved'];
$saved   = $shares ? (ctx_saved_films($conn, $who['id']) ?? []) : [];
[$soon, $library] = $saved ? ctx_saved_now($saved, ctx_listed($conn, $now), $now) : [[], []];

$lb = lb_with_faves($who, !empty($who['lb']) ? fetch_letterboxd_profile($who['lb']) : []);

$links = array_filter([
    $who['lb'] ? ['Letterboxd', 'https://letterboxd.com/' . rawurlencode($who['lb']) . '/'] : null,
    ($site = ctx_site($who['website'])) ? ['Website', $site] : null,
]);
$reach = $who['show_contact'] ? array_filter(['email' => $who['email'], 'phone' => $who['phone']]) : [];

$e = 'ctx_e';
require dirname(__DIR__) . '/v7/_reel.php';

ob_start();
if ($is_me) { require dirname(__DIR__) . '/v7/_edit.php'; require dirname(__DIR__) . '/v7/_film.php'; require dirname(__DIR__) . '/v7/_leave.php'; }
$ctx_extra_sheets = ob_get_clean();

$ctx_title  = $who['name'] . ' — Cinema Texas';
$ctx_active = $is_me ? 'profile' : 'directory';
$ctx_scroll = true;
$ctx_video  = false;
require dirname(__DIR__) . '/v7/_head.php';
require dirname(__DIR__) . '/v7/_chrome.php';
?>

  <main class="canvas">
    <div class="canvas__in canvas__in--index prof">

      <?php if ($is_me && isset($_GET['welcome'])): ?>
      <p class="prof__in">You&rsquo;re in. This is your profile: <button type="button" data-open="edit">add a photo and a few words</button>, or <a href="/list">go and save some films</a>.</p>
      <?php endif; ?>

      <?php /* ── Who ─────────────────────────────────────────────────────── */ ?>
      <header class="me<?php echo $who['banner'] ? ' me--banner' : ''; ?>">
        <?php if ($who['banner']): ?><img class="me__banner" src="/uploads/banners/<?php echo $e($who['banner']); ?>" alt="" /><?php endif; ?>
        <?php if ($is_me): ?><button class="btn me__edit" type="button" data-open="edit">Edit profile</button><?php endif; ?>
        <span class="me__face"><?php if ($who['photo']): ?><img src="/uploads/profiles/<?php echo $e($who['photo']); ?>" alt="" /><?php else: echo $e(mb_strtoupper(mb_substr($who['name'], 0, 1))); endif; ?></span>
        <div class="me__txt">
          <h1 class="me__name<?php echo mb_strlen($who['name']) > 18 ? ' me__name--long' : ''; ?>"><?php echo $e($who['name']); ?></h1>
          <p class="me__roles">
            <?php foreach ($who_roles as $i => $rg): ?><?php echo $i ? ', ' : ''; ?><a href="/directory?role=<?php echo $e(ctx_slug($rg['name'])); ?>"><?php echo $e($rg['name']); ?></a><?php
              if ($rg['subs']) echo ' (', $e(mb_strtolower(implode(', ', $rg['subs']))), ')'; endforeach; ?>
            <?php if ($who['sign_date']): ?><span>Member since <?php echo date('F Y', (int)$who['sign_date']); ?></span><?php endif; ?>
          </p>
          <?php if ($who['bio']): ?><p class="me__bio"><?php echo $e($who['bio']); ?></p><?php endif; ?>
          <?php if ($reach): ?>
          <p class="me__reach"><?php foreach ($reach as $what => $v): ?><button type="button" data-copy="<?php echo $e($v); ?>" title="Copy"><span><?php echo $e($v); ?></span><i class="fa-regular fa-copy" aria-hidden="true"></i><b role="status"></b></button><?php endforeach; ?></p>
          <?php endif; ?>
          <?php if ($links): ?>
          <p class="me__links"><?php foreach ($links as [$word, $href]): ?><a href="<?php echo $e($href); ?>"<?php echo strpos($href, 'http') === 0 ? ' target="_blank" rel="noopener nofollow"' : ''; ?>><?php echo $word; ?></a><?php endforeach; ?></p>
          <?php endif; ?>
        </div>
      </header>

      <div class="houses prof__cols">
        <div class="houses__col">

          <?php /* ── Films they've made ──────────────────────────────────── */ ?>
          <?php if ($made || $is_me): ?>
          <section class="card" id="films">
            <?php $reel('Films by ' . $first, 'finder'); ?>
            <div class="prof__body">
              <?php if ($made): ?>
              <div class="mfilms<?php echo count($made) === 1 ? ' mfilms--one' : ''; ?>">
                <?php foreach ($made as $x): ?>
                <div>
                  <?php echo ctx_member_film_card($x); ?>
                  <?php if ($is_me): ?><p class="mfilm__mine"><button type="button" data-open="film" data-film="<?php echo $e(json_encode(array_intersect_key($x, array_flip(['id', 'title', 'year', 'did', 'url', 'about'])))); ?>">Edit</button><?php
                    echo !$x['active'] ? ' <span>Hidden by an admin, so only you see it.</span>' : ($x['picked'] ? ' <span>On the front page. Changing it takes it down until we&rsquo;ve looked again.</span>' : ''); ?></p><?php endif; ?>
                </div>
                <?php endforeach; ?>
              </div>
              <?php elseif ($is_me): ?>
              <p class="prof__say prof__say--none">Made something? Put it here with a link to watch it. Now and then we pick one for the front page.</p>
              <?php endif; ?>
              <?php if ($is_me): ?><button class="btn<?php echo $made ? ' btn--quiet' : ''; ?> mfilms__add" type="button" data-open="film" data-film="">Add a film</button><?php endif; ?>
            </div>
          </section>
          <?php endif; ?>

          <?php /* ── Saved films ─────────────────────────────────────────── */ ?>
          <?php if ($is_me || $saved): ?>
          <section class="card" id="saved">
            <?php $reel('Saved Films', 'ribbon'); ?>
            <div class="prof__body">
              <?php if ($soon): ?>
              <h3 class="kit__head">Playing soon</h3>
              <div class="house__films prof__soon">
                <?php foreach ($soon as [$x, $d, $s]): $at = $s[0]; ?>
                <div class="cell cell--bill"><a class="bill" href="<?php echo $e($at['url'] ?: '/list'); ?>" target="_blank" rel="noopener">
                  <span class="bill__art<?php echo $x['i'] ? '' : ' bill__art--title'; ?>"><?php if ($x['i']): ?><img src="<?php echo $e($x['i']); ?>" alt="" loading="lazy" /><?php else: ?><span><?php echo $e($x['f']); ?></span><?php endif; ?></span>
                  <span class="bill__txt">
                    <span class="bill__day"><?php echo $e($at['day']); ?></span>
                    <span class="bill__title"><?php echo $e($x['f']); ?></span>
                    <span class="bill__time"><?php echo $e($at['time'] . ', ' . $at['place']); if (count($s) > 1) echo ', and ', count($s) - 1, ' more'; ?></span>
                  </span>
                </a><?php echo ctx_keep_icon($d); ?></div>
                <?php endforeach; ?>
              </div>
              <?php endif; ?>

              <?php if ($library):
                $shelf = function (array $films) { foreach ($films as $x): ?>
                <li class="cell"><span class="shelf__art" title="<?php echo ctx_e($x['f']); ?>"><?php if ($x['i']): ?><img src="<?php echo ctx_e($x['i']); ?>" alt="<?php echo ctx_e($x['f']); ?>" loading="lazy" /><?php else: ?><span><?php echo ctx_e($x['f']); ?></span><?php endif; ?></span><?php
                  echo ctx_keep_icon(['k' => $x['k'], 'n' => $x['n'], 'f' => $x['f'], 'i' => $x['i']]); ?></li>
                <?php endforeach; }; ?>
              <h3 class="kit__head"><?php echo $soon ? 'The rest of the library' : 'Library'; ?></h3>
              <p class="prof__say">Not playing right now.<?php if ($is_me) echo ' We&rsquo;ll tell you when they are.'; ?></p>
              <ul class="shelf"><?php $shelf(array_slice($library, 0, 24)); ?></ul>
              <?php if (count($library) > 24): ?>
              <details class="lessons__more"><summary><?php echo count($library) - 24; ?> more</summary><ul class="shelf"><?php $shelf(array_slice($library, 24)); ?></ul></details>
              <?php endif; ?>
              <?php endif; ?>

              <?php if (!$saved): ?>
              <p class="prof__say prof__say--none">Nothing saved yet. Press the bookmark on any film on <a href="/list">The List</a> and it&rsquo;s kept here, even after it leaves theatres.</p>
              <?php endif; ?>
              <?php if ($is_me): ?>
              <p class="prof__who"><?php echo $me['show_saved'] ? 'Other members can see these.' : 'Only you can see these.'; ?> <button type="button" data-open="edit">Change</button></p>
              <?php endif; ?>
            </div>
          </section>
          <?php endif; ?>

          <?php /* ── Writing ─────────────────────────────────────────────── */ ?>
          <?php if ($writing): ?>
          <section class="card">
            <?php $reel('Writing', 'typed'); ?>
            <ul class="works">
              <?php foreach ($writing as $p): ?>
              <li><a href="<?php echo $e(ctx_post_url($p['id'], $p['title'])); ?>">
                <b><?php echo $e($p['title']); ?></b>
                <?php if ($p['subtitle']): ?><span class="works__sub"><?php echo $e($p['subtitle']); ?></span><?php endif; ?>
                <span class="works__when"><?php echo ucfirst($e($p['type'])), ', ', date('F j, Y', $p['stamp']); ?></span>
              </a></li>
              <?php endforeach; ?>
            </ul>
          </section>
          <?php endif; ?>

          <?php if (!$is_me && !$made && !$saved && !$writing): ?>
          <section class="card"><p class="prof__say prof__none"><?php echo $e($first); ?> hasn&rsquo;t shared any films or writing yet.</p></section>
          <?php endif; ?>
        </div>

        <?php /* ── Letterboxd ──────────────────────────────────────────── */ ?>
        <div class="houses__side">
          <?php $faves = !empty($lb['favorites']); $lately = !empty($lb['recent']); ?>
          <?php if ($faves || $lately || $is_me): ?>
          <section class="card">
            <?php $who['lb'] ? $reel('Letterboxd', 'dots', ['Profile', 'https://letterboxd.com/' . rawurlencode($who['lb']) . '/']) : $reel('Favorites', 'dots'); ?>
            <div class="spot star<?php echo $who['lb'] ? '' : ' star--faves'; ?>">
              <?php if ($is_me && !$faves): ?>
              <p class="prof__say">Which four films would you show someone first?</p>
              <button class="btn star__pick" type="button" data-open="edit" data-to="#faves">Pick your favorites</button>
              <?php endif; ?>
              <?php echo ctx_star_films($lb, 10, (bool)$who['lb']); ?>
              <?php if ($is_me && !$lately): ?>
              <div class="star__lb">
                <?php if ($who['lb']): ?>
                <p class="prof__say">Letterboxd has nothing watched lately for <?php echo $e($who['lb']); ?>. <button type="button" data-open="edit">Check the username</button> if that seems wrong.</p>
                <?php else: ?>
                <p class="prof__say">On Letterboxd? Add your username to show what you&rsquo;ve watched lately.</p>
                <div class="lb-connect">
                  <input type="text" id="lb-input" class="field__input" placeholder="Username" aria-label="Letterboxd username" autocapitalize="none" autocomplete="off" />
                  <button class="btn" id="lb-save" type="button">Add</button>
                </div>
                <?php endif; ?>
              </div>
              <?php endif; ?>
            </div>
          </section>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </main>

<?php require dirname(__DIR__) . '/v7/_foot.php'; ?>
