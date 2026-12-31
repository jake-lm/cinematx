<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Saved screenings: one popup with two jobs. From the bookmark in the bar it
//  lists what's been saved; from a film with several showings it asks which.
//  Everything in it is drawn by initSaved() in v7.js, and what's saved stays in
//  the visitor's own browser. The buttons that open it come from ctx_keep().
// ═══════════════════════════════════════════════════════════════════════════
?>
<section class="sheet sheet--saved" id="sheet-saved" role="dialog" aria-modal="true" aria-labelledby="saved-title">
  <div class="sheet__head">
    <h2 class="sheet__title" id="saved-title" tabindex="-1">Saved screenings</h2>
    <button class="ibtn sheet__x" type="button" data-close title="Close" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
  </div>
  <div class="sheet__body" id="saved-body"></div>
</section>
