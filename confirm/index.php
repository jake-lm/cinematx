<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Where the link we email leads (mail.php). In the browser that signed up it
//  works on arrival. Anywhere else it asks for one press: mail services open
//  links by themselves to check them, and that shouldn't confirm anyone.
// ═══════════════════════════════════════════════════════════════════════════
require dirname(__DIR__) . '/v7/_lib.php';
require_once dirname(__DIR__) . '/mail.php';
require_once dirname(__DIR__) . '/v7/_ticket.php';
header('Referrer-Policy: no-referrer');      // the address of this page is the key
header('Cache-Control: no-store');

$token = $_POST['t'] ?? $_GET['t'] ?? '';
$who   = ctx_confirm_for($conn, $token);
$me    = ctx_me($conn);
$mine  = $who && $me && (int)$who['id'] === (int)$me['id'];
$done  = false;
if ($who && ($mine || $_SERVER['REQUEST_METHOD'] === 'POST')) {
    ctx_confirm($conn, $who['id']);
    if ($mine) { header('Location: ' . (trim((string)$me['name']) === '' ? '/' : '/users/profile.php?id=' . (int)$me['id'] . '&welcome=1')); exit; }
    $done = true;
}

$ctx_title  = 'Confirm your email — Cinema Texas';
$ctx_active = '';
$ctx_scroll = true;
$ctx_video  = false;
$ctx_next   = '/users/profile.php';      // after signing in from here
$ctx_quiet  = true;      // no notice asking for what this page is doing
require dirname(__DIR__) . '/v7/_head.php';
require dirname(__DIR__) . '/v7/_chrome.php';
?>
<main class="canvas">
  <div class="gate">
    <div class="gate__card">
      <?php if ($done): ctx_ticket('You’re in', trim((string)$who['name']) ?: $who['email'], '', 'h1', true); ?>
      <div class="gate__in">
      <p class="gate__lede">Your email is confirmed.<?php if (!$me): ?> Sign in and your profile is ready.<?php endif; ?></p>
      <?php if (!$me): ?><button class="btn btn--block" type="button" data-open="account" data-account="in">Sign in</button><?php else: ?><a class="btn btn--block" href="/">To the front page</a><?php endif; ?>
      <?php elseif ($who): ctx_ticket('One more press', trim((string)$who['name']) ?: $who['email']); ?>
      <div class="gate__in">
      <p class="gate__lede">This confirms <?php echo ctx_e($who['email']); ?> and finishes signing up. If that wasn&rsquo;t you, just close this page.</p>
      <form method="post" action="/confirm/" data-tear>
        <input type="hidden" name="t" value="<?php echo ctx_e($token); ?>" />
        <button class="btn btn--block" type="submit">Confirm my email</button>
      </form>
      <?php else: ctx_ticket('That link is used up'); ?>
      <div class="gate__in">
      <p class="gate__lede">They work once, for two days, and a new one replaces the last. If you&rsquo;ve already confirmed, you&rsquo;re set.</p>
      <?php if (ctx_state($conn) === 'gated'): ?>
      <button class="btn btn--block" type="button" data-resend>Send a new link</button><p class="resend__say" role="status"></p>
      <?php elseif (!$me): ?><button class="btn btn--block" type="button" data-open="account" data-account="in">Sign in</button>
      <?php else: ?><a class="btn btn--block" href="/">To the front page</a><?php endif; ?>
      <?php endif; ?>
      </div>
    </div>
  </div>
</main>
<?php require dirname(__DIR__) . '/v7/_foot.php'; ?>
