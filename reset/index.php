<?php
// ═══════════════════════════════════════════════════════════════════════════
//  A new password, for someone who followed the link from "Forgot your password?"
//  (action=forgot in dashboard/signup.php, ctx_send_reset() in mail.php). Setting one
//  signs them in here and out everywhere else (ctx_session_check()).
// ═══════════════════════════════════════════════════════════════════════════
require dirname(__DIR__) . '/v7/_lib.php';
require_once dirname(__DIR__) . '/mail.php';
require_once dirname(__DIR__) . '/v7/_ticket.php';
header('Referrer-Policy: no-referrer');      // the address of this page is the key
header('Cache-Control: no-store');

$token = $_POST['t'] ?? $_GET['t'] ?? '';
$who   = ctx_reset_for($conn, $token);
$err   = null;
if ($who && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $pw = is_string($_POST['pw'] ?? null) ? $_POST['pw'] : '';
    if (strlen($pw) < 8)       $err = 'Use at least 8 characters.';
    elseif (strlen($pw) > 72)  $err = 'That’s too long. 72 characters is the most we can take.';
    else {
        $hash = password_hash($pw, PASSWORD_DEFAULT);
        $conn->prepare("UPDATE `users` SET `password` = ?, `last_date` = ? WHERE `id` = ?")->execute([$hash, time(), $who['id']]);
        ctx_confirm($conn, $who['id']);      // the link came to their email, so that's confirmed too; it also uses up the link
        $conn->prepare("DELETE FROM `login_attempts` WHERE `ident` = ?")->execute(['email:' . mb_strtolower($who['email'])]);
        ctx_session_login($who['email'], $hash);
        header('Location: /');
        exit;
    }
}

$ctx_title  = 'New password — Cinema Texas';
$ctx_active = '';
$ctx_scroll = true;
$ctx_video  = false;
$ctx_quiet  = true;
require dirname(__DIR__) . '/v7/_head.php';
require dirname(__DIR__) . '/v7/_chrome.php';
?>
<main class="canvas">
  <div class="gate">
    <div class="gate__card">
      <?php if ($who): ctx_ticket('New password', $who['email']); ?>
      <form class="gate__in" method="post" action="/reset/" data-tear>
        <input type="hidden" name="t" value="<?php echo ctx_e($token); ?>" />
        <input type="email" value="<?php echo ctx_e($who['email']); ?>" autocomplete="username" readonly hidden />
        <?php if ($err): ?><p class="account__err" role="alert"><?php echo ctx_e($err); ?></p><?php endif; ?>
        <?php ctx_pw_field('r-pw', 'New password', 'new-password', '8 or more characters'); ?>
        <button class="btn btn--block" type="submit">Save it and sign in</button>
        <p class="gate__aside">You&rsquo;ll be signed out anywhere else you were signed in.</p>
      </form>
      <?php else: ctx_ticket('That link is used up'); ?>
      <div class="gate__in">
        <p class="gate__lede">They work once, for an hour, and a new one replaces the last.</p>
        <button class="btn btn--block" type="button" data-open="account" data-account="forgot">Send me a new one</button>
      </div>
      <?php endif; ?>
    </div>
  </div>
</main>
<?php require dirname(__DIR__) . '/v7/_foot.php'; ?>
