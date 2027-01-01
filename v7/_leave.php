<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Delete your account: opened from the foot of _edit.php, on your own profile.
//  It takes the word "delete" and their password; initLeave() in v7.js sends
//  both to dashboard/leave.php, which does it and says what goes and what stays.
// ═══════════════════════════════════════════════════════════════════════════
?>
<section class="sheet sheet--edit sheet--leave" id="sheet-leave" role="dialog" aria-modal="true" aria-labelledby="leave-title">
  <div class="sheet__head">
    <h2 class="sheet__title" id="leave-title">Delete your account</h2>
    <button class="ibtn sheet__x" type="button" data-close title="Close" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
  </div>
  <div class="sheet__body">
    <?php if ($me['admin']): ?>
    <p class="leave__say">This is an admin account, so it can&rsquo;t be deleted here. Another admin has to take you off the admins first.</p>
    <button class="btn btn--quiet btn--block" type="button" data-open="edit">Back</button>
    <?php else: ?>
    <p class="leave__say">This deletes your profile and pictures, your saved films, the films you&rsquo;ve made, your job posts, your writing and any messages you sent us. <strong>It can&rsquo;t be undone.</strong></p>
    <p class="leave__say">Screenings and classes of yours that are already on the site stay, without your name.</p>
    <form id="leave-form" novalidate>
      <div class="field"><label class="field__label" for="leave-word">Type <b>delete</b> to go ahead</label>
        <input class="field__input" id="leave-word" type="text" name="word" maxlength="20" autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" required /></div>
      <div class="field"><label class="field__label" for="leave-pw">Your password</label>
        <span class="eye"><input class="field__input" id="leave-pw" type="password" name="pw" maxlength="72" autocomplete="current-password" required />
          <button class="eye__b" type="button" data-eye aria-label="Show password" aria-pressed="false">Show</button></span></div>
      <p class="account__err" id="leave-err" role="alert" hidden></p>
      <div class="leave__go">
        <button class="btn btn--quiet" type="button" data-open="edit">Keep my account</button>
        <button class="btn" type="submit" disabled>Delete my account</button>
      </div>
    </form>
    <?php endif; ?>
  </div>
</section>
