<?php
// Classes: film and video ones first, then photography, soonest first. Gathered by
// list/classes.php. Sits at the foot of the theatres' column, where Resources, which
// travels down the one beside it, comes to rest.
require_once dirname(__DIR__) . '/list/classes.php';
$classes = ctx_classes($conn, $now);
$cls_film  = array_values(array_filter($classes, fn($c) => $c['video']));
$cls_photo = [];
foreach ($classes as $c) if (!$c['video']) $cls_photo[mb_strtolower($c['title'])] ??= $c;      // the same few come round every fortnight
$cls_photo = array_slice(array_values($cls_photo), 0, 4);

$cls_row = function (array $c) { ?>
          <li><a class="lesson" href="<?php echo ctx_e($c['url']); ?>" target="_blank" rel="noopener<?php echo empty($c['sent']) ? '' : ' nofollow'; ?>">
            <span class="lesson__day"><small><?php echo date('D', $c['t']); ?></small><b><?php echo ctx_e($c['day']); ?></b></span>
            <span class="lesson__txt">
              <b class="lesson__title"><?php echo ctx_e($c['title']); ?></b>
              <span class="lesson__by"><?php echo ctx_e(implode(', ', array_filter([$c['by'], $c['where']]))); ?></span>
              <span class="lesson__by"><?php echo ctx_e(implode(', ', array_filter([$c['kind'], $c['time']]))); ?></span>
            </span>
            <?php if ($c['left']): ?><span class="lesson__left"><?php echo $c['left'] === 'full' ? 'Full, waitlist open' : 'Almost full'; ?></span><?php endif; ?>
          </a></li>
<?php }; ?>
        <section class="card lessons" id="classes" aria-label="Classes">
          <?php $reel('Classes', 'chalk'); ?>
          <div class="lessons__in" data-fold="All classes">
            <?php if ($cls_film): ?>
            <h3 class="kit__head">Film and video</h3>
            <ul class="lessons__list"><?php foreach (array_slice($cls_film, 0, 6) as $c) $cls_row($c); ?></ul>
            <?php if (count($cls_film) > 6): ?>
            <details class="lessons__more"><summary><?php echo count($cls_film) - 6; ?> more</summary>
              <ul class="lessons__list"><?php foreach (array_slice($cls_film, 6, 20) as $c) $cls_row($c); ?></ul></details>
            <?php endif; endif; ?>
            <?php if ($cls_photo): ?>
            <h3 class="kit__head">Photography</h3>
            <ul class="lessons__list lessons__list--two"><?php foreach ($cls_photo as $c) $cls_row($c); ?></ul>
            <?php endif; ?>
            <h3 class="kit__head">More places to learn</h3>
            <ul class="kit__list lessons__places">
              <li><a href="https://www.austinfilm.org/afs-course-catalog/" target="_blank" rel="noopener"><b>Austin Public</b><span>AFS&rsquo;s courses in cameras, studios and editing</span></a></li>
              <li><a href="<?php echo CLASSES_PRECISION; ?>" target="_blank" rel="noopener"><b>Precision Camera</b><span>Their full class calendar</span></a></li>
            </ul>
            <div class="lessons__add"><p>Teaching something?</p><button class="btn btn--quiet" type="button" data-open="class"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add a class</button></div>
          </div>
        </section>
<?php ob_start(); ?>
<section class="sheet sheet--class" id="sheet-class" role="dialog" aria-modal="true" aria-labelledby="class-title">
  <div class="sheet__head">
    <h2 class="sheet__title" id="class-title">Add a class</h2>
    <button class="ibtn sheet__x" data-close title="Close" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
  </div>
  <div class="sheet__body">
    <form class="submit-form submit-form--plain" id="class-form" action="/events/submit.php" method="post" novalidate>
      <input type="hidden" name="kind" value="class" />
      <div class="submit-form__in">
        <p class="submit-form__say">Teaching film, video or photography in Austin? Send it in. We look over each one, then it goes on the front page.</p>
        <div class="field"><label class="field__label" for="cls-title">Class name</label>
          <input class="field__input" id="cls-title" name="title" type="text" maxlength="255" autocomplete="off" required /></div>
        <div class="field"><label class="field__label" for="cls-teacher">Who&rsquo;s teaching</label>
          <input class="field__input" id="cls-teacher" name="teacher" type="text" maxlength="255" placeholder="You, or the school" autocomplete="off" required /></div>
        <div class="field"><label class="field__label" for="cls-where">Where</label>
          <input class="field__input" id="cls-where" name="location" type="text" maxlength="255" placeholder="A place, or &quot;online&quot;" autocomplete="off" required /></div>
        <div class="field"><label class="field__label" for="cls-when">Starts</label>
          <input class="field__input" id="cls-when" name="screentime" type="datetime-local" min="<?php echo date('Y-m-d\TH:i', $now); ?>" required /></div>
        <div class="field"><label class="field__label" for="cls-url">Link to sign up</label>
          <input class="field__input" id="cls-url" name="url" type="text" inputmode="url" maxlength="500" placeholder="https://" autocomplete="off" required /></div>
        <div class="submit-form__trap" aria-hidden="true"><label>Leave this empty <input name="homepage" type="text" tabindex="-1" autocomplete="off" /></label></div>
        <p class="submit-form__err" id="class-err" role="alert" hidden></p>
        <button class="btn btn--block submit-form__go" type="submit">Send it in</button>
      </div>
    </form>
    <div class="submit-done" id="class-done" tabindex="-1" hidden>
      <p class="submit-done__say"></p>
      <p class="submit-done__next"></p>
      <button class="btn btn--quiet" id="class-again" type="button">Add another</button>
    </div>
  </div>
</section>
<?php $ctx_extra_sheets .= ob_get_clean(); ?>
