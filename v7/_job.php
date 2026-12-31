<?php
// Post a job, or change one: a popup on the job board, for members. The buttons that
// open it carry the post (data-job); initJobs() in v7.js fills it in. Saved by
// dashboard/jobs.php. Needs $me, $now.
?>
<section class="sheet sheet--edit" id="sheet-job" role="dialog" aria-modal="true" aria-labelledby="job-title">
  <div class="sheet__head">
    <h2 class="sheet__title" id="job-title">Post a job</h2>
    <button class="ibtn sheet__x" type="button" data-close title="Close" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
  </div>
  <div class="sheet__body">
    <form class="submit-form submit-form--plain" id="job-form" action="/dashboard/jobs.php" method="post" novalidate>
      <input type="hidden" name="id" value="" />
      <div class="submit-form__in">
        <p class="submit-form__say"><?php echo $me['admin'] ? 'Yours go up right away.' : 'We look over each one before it goes up.'; ?> Anyone can read it, but only signed-in members see how to reach you.</p>
        <div class="field"><label class="field__label" for="jb-title">What you need</label>
          <input class="field__input" id="jb-title" name="title" type="text" maxlength="120" placeholder="Sound mixer for a two-day short" autocomplete="off" required /></div>
        <div class="gate__row">
          <div class="field"><label class="field__label" for="jb-kind">Kind of work</label>
            <select class="field__input" id="jb-kind" name="kind"><?php foreach (JOB_KINDS as $k => $word): ?><option value="<?php echo $k; ?>"><?php echo $word; ?></option><?php endforeach; ?></select></div>
          <div class="field"><label class="field__label" for="jb-place">Where</label>
            <input class="field__input" id="jb-place" name="place" type="text" maxlength="120" placeholder="East Austin, or remote" autocomplete="off" required /></div>
        </div>
        <fieldset class="roles jobpay"><legend class="field__label">Is it paid?</legend>
          <div class="roles__in">
            <label class="roles__one"><input type="radio" name="paid" value="1" /><span>Paid</span></label>
            <label class="roles__one"><input type="radio" name="paid" value="0" /><span>Unpaid</span></label>
          </div></fieldset>
        <div class="field" id="jb-rate-row"><label class="field__label" for="jb-rate">How much <span class="submit-form__opt">optional, but it helps</span></label>
          <input class="field__input" id="jb-rate" name="rate" type="text" maxlength="80" placeholder="$300 a day" autocomplete="off" /></div>
        <div class="field"><label class="field__label" for="jb-body">The details</label>
          <textarea class="field__input" id="jb-body" name="body" rows="6" maxlength="2000" placeholder="What it is, what they&rsquo;d do, what to bring" required></textarea></div>
        <div class="gate__row">
          <div class="field"><label class="field__label" for="jb-dates">When <span class="submit-form__opt">optional</span></label>
            <input class="field__input" id="jb-dates" name="dates" type="text" maxlength="120" placeholder="January 16 and 17" autocomplete="off" /></div>
          <div class="field"><label class="field__label" for="jb-until">Take it down after</label>
            <input class="field__input" id="jb-until" name="until" type="date" min="<?php echo date('Y-m-d', $now); ?>" max="<?php echo date('Y-m-d', $now + JOB_LONGEST * 86400); ?>" value="<?php echo date('Y-m-d', $now + JOB_DAYS * 86400); ?>" required /></div>
        </div>
        <div class="field"><label class="field__label" for="jb-reach">How to reach you</label>
          <input class="field__input" id="jb-reach" name="reach" type="text" maxlength="255" value="<?php echo ctx_e($me['email']); ?>" placeholder="An email, or a link to apply" autocapitalize="none" autocomplete="off" required /></div>
        <p class="submit-form__err" id="job-err" role="alert" hidden></p>
        <button class="btn btn--block submit-form__go" type="submit">Post it</button>
        <button class="edit__off" id="job-remove" type="button" hidden>Take it down</button>
      </div>
    </form>
  </div>
</section>
