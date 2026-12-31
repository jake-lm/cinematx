<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Saved films: one popup with two jobs. From the bookmark in the bar it lists
//  what's been saved; from "Add to calendar" it asks which showing. Everything
//  in it is drawn by initSaved() in v7.js, and the buttons that open it come
//  from ctx_keep().
//
//  A member's are kept with their account (list/saved.php) and printed here.
//  Anyone else's stay in their own browser, and move over when they sign in.
// ═══════════════════════════════════════════════════════════════════════════
$saved_me   = ctx_me($conn);
$saved_mine = $saved_me ? ctx_saved_films($conn, $saved_me['id']) : null;
?>
<section class="sheet sheet--saved" id="sheet-saved" role="dialog" aria-modal="true" aria-labelledby="saved-title">
  <div class="sheet__head">
    <h2 class="sheet__title" id="saved-title" tabindex="-1">Saved films</h2>
    <button class="ibtn sheet__x" type="button" data-close title="Close" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
  </div>
  <div class="sheet__body" id="saved-body"></div>
</section>
<?php if ($saved_mine !== null): ?><script type="application/json" id="saved-mine"><?php echo json_encode($saved_mine, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?></script><?php endif; ?>
