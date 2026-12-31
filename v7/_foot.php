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

<?php if (empty($ctx_admin_nav)) { require __DIR__ . '/_saved.php'; require __DIR__ . '/_menu.php'; } ?>

<?php if (!$signed):
require_once __DIR__ . '/_ticket.php';
$err = $_GET['error'] ?? null;
$msg = ['100' => 'That email and password don’t match.',
        '109' => 'Too many failed attempts. Wait fifteen minutes and try again.',
        '113' => 'That page is for members. Sign in and we’ll take you there.'][$err] ?? null;
// Where to go once they're in: the members' page they were after, or $ctx_next. Otherwise they stay put.
$next = $ctx_next ?? $_GET['next'] ?? '';
if (!is_string($next) || !preg_match('#^/(?![/\\\\])[^\s\\\\]*$#', $next)) $next = $msg ? '/' : '';
// Whatever opens it says which part: data-account. ?>
<section class="sheet sheet--account" id="sheet-account" role="dialog" aria-modal="true" aria-label="Your account" data-next="<?php echo ctx_e($next); ?>">
  <button class="ibtn sheet__x account__x" type="button" data-close title="Close" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
  <div class="account">
    <?php ctx_ticket($msg ? 'Welcome back' : 'Become a member', '', '', 'h2'); ?>

    <?php // Email and password only. A new member's name and roles are asked for by
          // _gate.php, where initJoin() sends them once this goes through. ?>
    <form id="join-form" data-pane="up" data-title="Become a member" novalidate<?php echo $msg ? ' hidden' : ''; ?>>
      <p class="account__say">It&rsquo;s free. Keep the films you want to see, post and answer jobs, and be found in the directory.</p>
      <p class="account__err" role="alert" hidden></p>
      <input type="hidden" name="ajax" value="1" />
      <div class="field"><label class="field__label" for="j-email">Email</label>
        <input class="field__input" id="j-email" type="email" name="email" autocomplete="email" autocapitalize="none" spellcheck="false" />
        <p class="field__hint field__hint--bad" id="j-taken" role="status" hidden>That email has an account already. <button type="button" data-account="in">Sign in</button></p></div>
      <?php ctx_pw_field('j-pw', 'Password', 'new-password', '8 or more characters'); ?>
      <div class="submit-form__trap" aria-hidden="true"><label>Leave this empty <input name="homepage" type="text" tabindex="-1" autocomplete="off" /></label></div>
      <button class="btn btn--block account__go" type="submit">Sign up</button>
      <p class="account__swap">Already a member? <button type="button" data-account="in">Sign in</button></p>
    </form>

    <form id="signin-form" action="/dashboard/signup.php?action=login" method="post" data-pane="in" data-title="Welcome back" novalidate<?php echo $msg ? '' : ' hidden'; ?>>
      <p class="account__err<?php echo $err === '113' ? ' account__err--soft' : ''; ?>"<?php echo $msg ? ' data-said' : ' hidden'; ?> role="alert"><?php echo ctx_e($msg); ?></p>
      <div class="field"><label class="field__label" for="s-email">Email</label>
        <input class="field__input" id="s-email" type="email" name="email" autocomplete="username" autocapitalize="none" spellcheck="false" /></div>
      <?php ctx_pw_field('s-pw', 'Password', 'current-password'); ?>
      <button class="btn btn--block account__go" type="submit">Sign in</button>
      <p class="account__swap"><button type="button" data-account="forgot">Forgot your password?</button></p>
      <p class="account__swap">New here? <button type="button" data-account="up">Become a member</button></p>
    </form>

    <form id="forgot-form" data-pane="forgot" data-title="Lost your ticket?" novalidate hidden>
      <p class="account__say">Tell us your email and we&rsquo;ll send you a link to pick a new password.</p>
      <p class="account__err" role="alert" hidden></p>
      <div class="field"><label class="field__label" for="f-email">Email</label>
        <input class="field__input" id="f-email" type="email" name="email" autocomplete="username" autocapitalize="none" spellcheck="false" /></div>
      <button class="btn btn--block account__go" type="submit">Email me a link</button>
      <p class="account__swap"><button type="button" data-account="in">Back to signing in</button></p>
    </form>

    <div data-pane="sent" data-title="Check your email" tabindex="-1" hidden>
      <p class="account__say">If <b data-sent-to></b> has an account, a link is on its way. It works once, for an hour.</p>
      <p class="gate__dev" hidden>No mail is set up on this computer, so here&rsquo;s the link: <a href="#">pick a new password</a>.</p>
      <p class="account__swap">Nothing there? Check your spam folder, or <button type="button" data-account="forgot">try again</button>.</p>
    </div>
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
