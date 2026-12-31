<?php
// ═══════════════════════════════════════════════════════════════════════════
//  v7 — onboarding gates
//
//  The two states between signing up and being a member. Every reference
//  build before this one branched only on signed-in/signed-out and left new
//  accounts with nowhere to land.
//
//    onboard  signed in, but no name or role yet       → firstcontact
//    gated    named, but hasn't followed the link we emailed (mail.php), or has
//             been turned off by an admin (_admin/members.php). They get the
//             front page like anyone; this is only at /?welcome=1.
//
//  Each is the ticket (_ticket.php) with one thing to do under it. Deliberately a
//  single calm card with one thing to do. Comfort is
//  subtractive: this is not the moment to show someone a front page.
//
//  Set before including:  $ctx_gate  'onboard' | 'gated'
// ═══════════════════════════════════════════════════════════════════════════

require_once dirname(__DIR__) . '/mail.php';
require_once __DIR__ . '/_ticket.php';
$err      = $_GET['error'] ?? null;
$me       = ctx_me($conn);
$my_roles = $me ? ctx_user_roles($conn, $me['id']) : [];
?>
<main class="canvas">
  <div class="gate<?php echo $ctx_gate === 'onboard' ? ' gate--join' : ''; ?>">
    <div class="gate__card">

      <?php if ($ctx_gate === 'onboard'): ?>

        <?php ctx_ticket('Who’s it for?', trim((string)$me['name']) ?: $me['email'], implode(', ', $my_roles)); ?>
        <div class="gate__in">
        <p class="gate__step">Step 2 of 3</p>

        <?php if ($err === '106' || $err === '111'): ?>
        <p class="account__err" role="alert"><?php echo $err === '106' ? 'Add your name and tick at least one box.' : 'That website doesn&rsquo;t look right.'; ?></p>
        <?php endif; ?>

        <form action="/dashboard/signup.php?action=firstcontact" method="post" data-prints>
          <div class="field">
            <label class="field__label" for="g-name">Your name</label>
            <input class="field__input" id="g-name" type="text" name="uname" maxlength="80" autocomplete="name" autocapitalize="words"
                   value="<?php echo ctx_e($me['name'] ?? ''); ?>" required />
          </div>

          <?php echo ctx_role_boxes($my_roles); ?>

          <details class="gate__optional"<?php echo array_filter([$me['lb'] ?? '', $me['website'] ?? '', $me['phone'] ?? '']) || $err === '111' ? ' open' : ''; ?>>
            <summary>Add your Letterboxd, website or phone <span>optional</span></summary>
            <div class="gate__row">
              <div class="field">
                <label class="field__label" for="g-lb">Letterboxd</label>
                <input class="field__input" id="g-lb" type="text" name="lb"
                       value="<?php echo ctx_e($me['lb'] ?? ''); ?>" placeholder="username" autocapitalize="none" autocomplete="off" />
              </div>
              <div class="field">
                <label class="field__label" for="g-site">Website</label>
                <input class="field__input" id="g-site" type="text" inputmode="url" name="website" autocomplete="url" autocapitalize="none"
                       value="<?php echo ctx_e($me['website'] ?? ''); ?>" />
              </div>
            </div>
            <div class="field">
              <label class="field__label" for="g-phone">Phone</label>
              <input class="field__input" id="g-phone" type="tel" name="phone" autocomplete="tel"
                     value="<?php echo ctx_e($me['phone'] ?? ''); ?>" />
            </div>
          </details>

          <button class="btn btn--block" type="submit">Continue</button>
          <p class="gate__aside">The rest can wait. You can change all of this on your profile.</p>
        </form>
        </div>

      <?php else: ?>

        <?php $line = implode(', ', $my_roles);
              if ($me['confirmed']): ctx_ticket('This account is off', $me['name']); ?>
        <div class="gate__in">
        <p class="gate__lede">Your films are still saved, but the members&rsquo; pages are closed to it. If that seems wrong, tell us from <a href="/#contact">the foot of the front page</a>.</p>

        <?php else: ?>
        <?php ctx_ticket('Check your email', $me['name'], $line); ?>
        <div class="gate__in">
        <p class="gate__step">Step 3 of 3</p>
        <p class="gate__lede">
          <?php if (($_SESSION['mailed'] ?? true) === false): ?>We couldn&rsquo;t send a link to <b><?php echo ctx_e($me['email']); ?></b> just now. Try again below.
          <?php else: ?>We sent a link to <b><?php echo ctx_e($me['email']); ?></b>. Follow it and you&rsquo;re in. It works for two days.<?php endif; ?>
        </p>
        <?php if ($peek = ctx_mail_peek($me['email'])): ?>
        <p class="gate__lede gate__dev">No mail is set up on this computer, so here&rsquo;s the link: <a href="<?php echo ctx_e($peek); ?>">confirm this email</a>.</p>
        <?php endif; ?>
        <a class="btn btn--block" href="/">Look around meanwhile</a>
        <button class="btn btn--quiet btn--block" type="button" data-resend>Send it again</button>
        <p class="resend__say" role="status"></p>
        <?php endif; ?>

        <p class="gate__aside">
          <?php if ($me['confirmed']): ?><a href="/dashboard/signup.php?action=logout">Sign out</a><?php else: ?>Not you, or a typo in the address? <a href="/dashboard/signup.php?action=logout">Sign out</a> and start again.<?php endif; ?>
        </p>
        </div>

      <?php endif; ?>

    </div>
  </div>
</main>
