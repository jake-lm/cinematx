<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Submit a screening: a popup anyone can fill in, signed in or not.
//  Opened by data-open="submit", or a link to /#submit. initSubmit() in v7.js
//  sends it to /events/submit.php, where it waits for an admin.
// ═══════════════════════════════════════════════════════════════════════════
$sub_admin = $state === 'member' && !empty(ctx_me($conn)['admin']);
?>
<section class="sheet sheet--submit" id="sheet-submit" role="dialog" aria-modal="true" aria-labelledby="submit-title">
  <div class="sheet__head">
    <h2 class="sheet__title" id="submit-title">Submit a screening</h2>
    <button class="ibtn sheet__x" data-close title="Close" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
  </div>
  <div class="sheet__body">
    <form class="submit-form" id="submit-form" action="/events/submit.php" method="post" enctype="multipart/form-data" novalidate>
      <div class="submit-form__art">
        <label class="drop" id="submit-drop">
          <input class="drop__file" type="file" name="poster" accept="image/*" />
          <span class="drop__say"><i class="fa-solid fa-image" aria-hidden="true"></i> Add a poster <small>optional</small></span>
          <img class="drop__img" alt="Your poster" hidden />
        </label>
        <button class="drop__off" id="submit-unposter" type="button" hidden>Remove poster</button>
      </div>
      <div class="submit-form__in">
        <p class="submit-form__say"><?php echo $sub_admin ? 'Yours goes straight on The List.' : 'Showing something in Austin? Send it in. We look over each one, then it goes on The List.'; ?></p>
        <div class="field"><label class="field__label" for="sub-title">Film title</label>
          <input class="field__input" id="sub-title" name="title" type="text" maxlength="255" autocomplete="off" required /></div>
        <div class="field"><label class="field__label" for="sub-where">Where</label>
          <input class="field__input" id="sub-where" name="location" type="text" maxlength="255" placeholder="A theatre, a bar, &quot;my backyard&quot;" autocomplete="off" required /></div>
        <div class="field"><label class="field__label" for="sub-address">Address <span class="submit-form__opt">optional</span></label>
          <input class="field__input" id="sub-address" name="address" type="text" maxlength="255" autocomplete="off" /></div>
        <div class="field"><label class="field__label" for="sub-when">Date and time</label>
          <input class="field__input" id="sub-when" name="screentime" type="datetime-local" min="<?php echo date('Y-m-d\TH:i', $now); ?>" required /></div>
        <?php // Bots fill in every box. People never see this one. ?>
        <div class="submit-form__trap" aria-hidden="true"><label>Leave this empty <input name="homepage" type="text" tabindex="-1" autocomplete="off" /></label></div>
        <p class="submit-form__err" id="submit-err" role="alert" hidden></p>
        <button class="btn btn--block submit-form__go" type="submit"><?php echo $sub_admin ? 'Publish' : 'Submit for approval'; ?></button>
      </div>
    </form>
    <div class="submit-done" id="submit-done" tabindex="-1" hidden>
      <p class="submit-done__say"></p>
      <p class="submit-done__next"></p>
      <button class="btn btn--quiet" id="submit-again" type="button">Submit another</button>
    </div>
  </div>
</section>
