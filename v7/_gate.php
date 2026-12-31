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
//  Deliberately a single calm card with one thing to do. Comfort is
//  subtractive: this is not the moment to show someone a front page.
//
//  Set before including:  $ctx_gate  'onboard' | 'gated'
// ═══════════════════════════════════════════════════════════════════════════

require_once dirname(__DIR__) . '/mail.php';
$err      = $_GET['error'] ?? null;
$me       = ctx_me($conn);
$my_roles = $me ? ctx_user_roles($conn, $me['id']) : [];
?>
<main class="canvas">
  <div class="gate">
    <div class="gate__card">

      <?php if ($ctx_gate === 'onboard'): ?>

        <span class="gate__step">Step 2 of 2</span>
        <h1 class="gate__title">Tell us who you are</h1>
        <p class="gate__lede">
          A name and a role is all it takes. The rest can wait: it&rsquo;s all on
          your profile.
        </p>

        <?php if ($err === '106' || $err === '111'): ?>
        <p class="account__err" role="alert"><?php echo $err === '106' ? 'A name and a role are both required.' : 'That website doesn&rsquo;t look right.'; ?></p>
        <?php endif; ?>

        <form action="/dashboard/signup.php?action=firstcontact" method="post">
          <div class="field">
            <label class="field__label" for="g-name">Name</label>
            <input class="field__input" id="g-name" type="text" name="uname"
                   value="<?php echo ctx_e($me['name'] ?? ''); ?>" required />
          </div>

          <div class="field">
            <label class="field__label" for="g-role">Role</label>
            <select class="field__input" id="g-role" name="roles[]" required data-role-select>
              <option value="0">Select one</option>
              <?php foreach ($roles as $top => $subs): ?>
              <option value="<?php echo ctx_e($top); ?>"
                      <?php echo in_array($top, $my_roles, true) ? ' selected' : ''; ?>
                      <?php echo $subs ? ' data-expands="role-sub-' . ctx_slug($top) . '"' : ''; ?>>
                <?php echo ctx_e($top); ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>

          <?php foreach ($roles as $top => $subs): if (!$subs) continue; ?>
          <div class="role-sub" id="role-sub-<?php echo ctx_slug($top); ?>">
            <p class="role-sub__hint">Select as many as apply.</p>
            <?php foreach ($subs as $s): ?>
            <label class="role-check role-check--sub">
              <input type="checkbox" name="roles[]" value="<?php echo ctx_e($s); ?>"
                     <?php echo in_array($s, $my_roles, true) ? ' checked' : ''; ?> />
              <?php echo ctx_e($s); ?>
            </label>
            <?php endforeach; ?>
          </div>
          <?php endforeach; ?>

          <div class="gate__optional">
            <div class="gate__optional-head">Optional</div>
            <div class="gate__row">
              <div class="field">
                <label class="field__label" for="g-lb">Letterboxd</label>
                <input class="field__input" id="g-lb" type="text" name="lb"
                       value="<?php echo ctx_e($me['lb'] ?? ''); ?>" placeholder="username" />
              </div>
              <div class="field">
                <label class="field__label" for="g-site">Website</label>
                <input class="field__input" id="g-site" type="text" name="website"
                       value="<?php echo ctx_e($me['website'] ?? ''); ?>" />
              </div>
            </div>
            <div class="field">
              <label class="field__label" for="g-phone">Phone</label>
              <input class="field__input" id="g-phone" type="tel" name="phone"
                     value="<?php echo ctx_e($me['phone'] ?? ''); ?>" />
            </div>
          </div>

          <button class="btn btn--block" type="submit">Continue</button>
        </form>

      <?php else: ?>

        <?php if ($me['confirmed']): ?>
        <h1 class="gate__title">This account is off</h1>
        <p class="gate__lede">Your films are still saved, but the members&rsquo; pages are closed to it. If that seems wrong, tell us from <a href="/#contact">the foot of the front page</a>.</p>

        <?php else: ?>
        <span class="gate__step">Almost there</span>
        <h1 class="gate__title">Check your email</h1>
        <p class="gate__lede">
          <?php if (($_SESSION['mailed'] ?? true) === false): ?>We couldn&rsquo;t send a link to <b><?php echo ctx_e($me['email']); ?></b> just now. Try again below.
          <?php else: ?>We sent a link to <b><?php echo ctx_e($me['email']); ?></b>. Follow it and your profile opens, along with the directory. It works for two days.<?php endif; ?>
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

      <?php endif; ?>

    </div>
  </div>
</main>
