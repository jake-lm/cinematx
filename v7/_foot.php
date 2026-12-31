<?php
// ═══════════════════════════════════════════════════════════════════════════
//  v7 — shell close, scrim, and the account popup
//
//  The account popup is universal: sign-in and join are utility, so they live
//  in the chrome on every page rather than taking space in the content.
//
//  Set before including:
//    $ctx_video   bool   the page loads video.js and the sync globals
//    $ctx_theatre array  from ctx_theatre(); required when $ctx_video
//    $ctx_overlay bool   emit the full-screen theatre overlay (default true).
//                        /th1/ and /th2/ mount their own player in the canvas,
//                        so they load video.js but suppress the overlay — two
//                        players would otherwise fight over the control ids.
// ═══════════════════════════════════════════════════════════════════════════

$ctx_video   = $ctx_video   ?? false;
$ctx_overlay = $ctx_overlay ?? true;
$signed    = ctx_me($conn) !== null;
?>
</div><?php /* /.app */ ?>

<div class="scrim" id="scrim"></div>

<?php
// Overlays belonging to the page itself — captured into $ctx_extra_sheets
// before this include so they land inside the scrim's stacking context.
if (!empty($ctx_extra_sheets)) echo $ctx_extra_sheets;
?>

<?php if (empty($ctx_admin_nav)) require __DIR__ . '/_saved.php'; ?>

<?php if (!$signed): ?>
<?php
$err = $_GET['error'] ?? null;
$msg = ['100' => 'That email and password don’t match.',
        '102' => 'Registration error.',
        '104' => 'That email is already registered.',
        '108' => 'That access code is not valid.',
        '109' => 'Too many failed attempts. Wait fifteen minutes and try again.',
        '110' => 'Passwords must be at least 8 characters.',
        '106' => 'Add your name and pick a role.'][$err] ?? null;
$in  = in_array($err, ['100', '109'], true);   // these two come from signing in
?>
<section class="sheet sheet--account" id="sheet-account" role="dialog" aria-modal="true" aria-label="Your account">
  <div class="sheet__head">
    <div class="tabs">
      <button class="tab<?php echo $in ? '' : ' is-on'; ?>" type="button" data-account="up" aria-pressed="<?php echo $in ? 'false' : 'true'; ?>">Sign up</button>
      <button class="tab<?php echo $in ? ' is-on' : ''; ?>" type="button" data-account="in" aria-pressed="<?php echo $in ? 'true' : 'false'; ?>">Sign in</button>
    </div>
    <button class="ibtn sheet__x" type="button" data-close title="Close" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
  </div>
  <div class="sheet__body">
    <?php if ($msg): ?><p class="account__err" data-said role="alert"><?php echo ctx_e($msg); ?></p><?php endif; ?>

    <?php // Email, password and code only. A new member's name and role are asked
          // for by _gate.php, where initJoin() sends them once this goes through. ?>
    <form id="join-form" data-pane="up"<?php echo $in ? ' hidden' : ''; ?>>
      <h2 class="account__title">Become a member</h2>
      <p class="account__say">Registration is limited, so you’ll need an access code.</p>
      <p class="account__err" id="join-error" role="alert" hidden></p>
      <input type="hidden" name="ajax" value="1" />
      <div class="field"><label class="field__label" for="j-email">Email</label>
        <input class="field__input" id="j-email" type="email" name="email" autocomplete="email" /></div>
      <div class="account__pair">
        <div class="field"><label class="field__label" for="j-pw">Password</label>
          <input class="field__input" id="j-pw" type="password" name="pw" placeholder="8+ characters" autocomplete="new-password" /></div>
        <div class="field"><label class="field__label" for="j-pw2">Confirm password</label>
          <input class="field__input" id="j-pw2" type="password" name="pw2" autocomplete="new-password" /></div>
      </div>
      <div class="field"><label class="field__label" for="j-code">Access code</label>
        <input class="field__input" id="j-code" type="text" name="code" placeholder="Ask around." autocomplete="off" /></div>
      <input class="btn btn--block account__go" type="submit" value="Sign up" />
    </form>

    <form action="/dashboard/signup.php?action=login" method="post" data-pane="in"<?php echo $in ? '' : ' hidden'; ?>>
      <h2 class="account__title">Welcome back</h2>
      <div class="field"><label class="field__label" for="s-email">Email</label>
        <input class="field__input" id="s-email" type="email" name="email" autocomplete="username" /></div>
      <div class="field"><label class="field__label" for="s-pw">Password</label>
        <input class="field__input" id="s-pw" type="password" name="pw" autocomplete="current-password" /></div>
      <button class="btn btn--block account__go" type="submit">Sign in</button>
    </form>
  </div>
</section>
<?php endif; ?>

<?php if ($ctx_video && $ctx_overlay):
  $film    = $ctx_theatre['film']    ?? null;
  $show_ts = $ctx_theatre['show_ts'] ?? 0;
?>
<div class="theatre" id="theatre">
  <div class="theatre__bar">
    <span class="theatre__name"><?php echo $film ? ctx_e($film['title']) : 'Cinema Texas'; ?></span>
    <button class="theatre__close" id="theatre-close">Close</button>
  </div>
  <div class="theatre__stage" id="theatre-stage">
    <video id="theatre-player" class="video-js" oncontextmenu="return false;"
           preload="none" muted playsinline
           poster="<?php echo $film ? '/motw/' . ctx_e($film['poster']) . '.png' : ''; ?>"></video>
  </div>
  <div class="theatre__foot">
    <button class="ctrl" id="ctrl-mute" title="Mute"><i class="fa-solid fa-volume-high"></i></button>
    <input class="vol" id="ctrl-vol" type="range" min="0" max="1" step="0.05" value="1" />
    <button class="ctrl" id="ctrl-full" title="Fullscreen"><i class="fa-solid fa-expand"></i></button>
    <span class="theatre__meta"><?php echo $film ? ctx_e($film['director']) : ''; ?> &middot; Synced to showtime</span>
  </div>
</div>
<?php endif; ?>

<?php
// Page-specific scripts, emitted last. The dashboard uses this to bring in
// jQuery and dashboard.js, whose 700-odd lines of working upload / autosave /
// publish logic are deliberately untouched by the conversion.
if (!empty($ctx_scripts)) echo $ctx_scripts;
?>
</body>
</html>
