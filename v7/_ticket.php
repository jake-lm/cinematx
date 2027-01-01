<?php
// ═══════════════════════════════════════════════════════════════════════════
//  The ticket: signing up, signing in and everything between, as one object.
//  It prints what you type (initTicket() in v7.js) and its stub comes off when
//  you're let in. "The ticket" in v7.scss.
//
//  ctx_ticket(title, the line under it, the smaller line, heading tag, torn)
// ═══════════════════════════════════════════════════════════════════════════
function ctx_ticket($title, $for = '', $also = '', $tag = 'h1', $torn = false) {
    global $CTX_NOW;
    $now = $CTX_NOW ?? time(); ?>
      <div class="tix<?php echo $torn ? ' is-torn' : ''; ?>" data-tix>
        <div class="tix__main">
          <span class="tix__brand" aria-hidden="true">Cinema Texas</span>
          <<?php echo $tag; ?> class="tix__title" data-tix-title><?php echo ctx_e($title); ?></<?php echo $tag; ?>>
          <span class="tix__for" data-tix-for data-blank="Admit one"><?php echo ctx_e($for !== '' ? $for : 'Admit one'); ?></span>
          <span class="tix__also" data-tix-also><?php echo ctx_e($also); ?></span>
          <img class="tix__logo" src="/img/logo/3d-name-on-dark.svg" alt="" width="76" height="68" />
        </div>
        <div class="tix__stub" aria-hidden="true"><b><?php echo date('j', $now); ?></b><span><?php echo date('M', $now); ?></span></div>
      </div>
<?php }

/** A password box with a button to see what's in it. */
function ctx_pw_field($id, $label, $auto, $hint = '') { ?>
      <div class="field"><label class="field__label" for="<?php echo $id; ?>"><?php echo $label; ?></label>
        <span class="eye"><input class="field__input" id="<?php echo $id; ?>" type="password" name="pw" autocomplete="<?php echo $auto; ?>" maxlength="72" required<?php echo $hint ? ' aria-describedby="' . $id . '-hint"' : ''; ?> />
          <button class="eye__b" type="button" data-eye aria-label="Show password" aria-pressed="false">Show</button></span>
        <?php if ($hint): ?><p class="field__hint" id="<?php echo $id; ?>-hint"><?php echo $hint; ?></p><?php endif; ?></div>
<?php }
