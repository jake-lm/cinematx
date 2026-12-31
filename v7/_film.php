<?php
// Add a film you made, or change one: a popup on your own profile. The buttons that
// open it carry the film (data-film); initFilms() in v7.js fills it in. Saved by
// dashboard/films.php.
?>
<section class="sheet sheet--edit" id="sheet-film" role="dialog" aria-modal="true" aria-labelledby="film-title">
  <div class="sheet__head">
    <h2 class="sheet__title" id="film-title">Add a film</h2>
    <button class="ibtn sheet__x" type="button" data-close title="Close" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
  </div>
  <div class="sheet__body">
    <form class="submit-form submit-form--plain" id="film-form" action="/dashboard/films.php" method="post" enctype="multipart/form-data" novalidate>
      <input type="hidden" name="id" value="" />
      <div class="submit-form__in">
        <p class="submit-form__say">Something you made or worked on. It goes on your profile, and now and then we pick one for the front page, with your name on it.</p>
        <div class="field"><label class="field__label" for="mf-title">Title</label>
          <input class="field__input" id="mf-title" name="title" type="text" maxlength="255" autocomplete="off" required /></div>
        <div class="gate__row">
          <div class="field"><label class="field__label" for="mf-did">What you did <span class="submit-form__opt">optional</span></label>
            <input class="field__input" id="mf-did" name="did" type="text" maxlength="120" placeholder="Director, editor" autocomplete="off" /></div>
          <div class="field"><label class="field__label" for="mf-year">Year <span class="submit-form__opt">optional</span></label>
            <input class="field__input" id="mf-year" name="year" type="text" inputmode="numeric" maxlength="4" autocomplete="off" /></div>
        </div>
        <div class="field"><label class="field__label" for="mf-url">Link to watch it <span class="submit-form__opt">optional</span></label>
          <input class="field__input" id="mf-url" name="url" type="text" inputmode="url" maxlength="500" placeholder="YouTube, Vimeo, or anywhere" autocapitalize="none" autocomplete="off" /></div>
        <div class="field"><label class="field__label" for="mf-about">What it&rsquo;s about <span class="submit-form__opt">optional</span></label>
          <textarea class="field__input" id="mf-about" name="about" rows="3" maxlength="300"></textarea></div>
        <div class="field"><label class="field__label" for="mf-still">A still <span class="submit-form__opt">optional</span></label>
          <input class="field__input" id="mf-still" name="still" type="file" accept="image/jpeg,image/png,image/webp,image/gif" />
          <p class="edit__say">Leave it out and we&rsquo;ll use the picture from YouTube or Vimeo.</p></div>
        <p class="submit-form__err" id="film-err" role="alert" hidden></p>
        <button class="btn btn--block submit-form__go" type="submit">Save</button>
        <button class="edit__off" id="film-remove" type="button" hidden>Remove this film</button>
      </div>
    </form>
  </div>
</section>
