<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Edit your profile: a popup, on your own profile only (users/profile.php). The
//  one place any of this is changed; saved by updateprof in dashboard/signup.php.
//  Needs $me, $roles.
// ═══════════════════════════════════════════════════════════════════════════
$edit_roles = ctx_user_roles($conn, $me['id']);
$edit_err   = ['106' => 'Add your name and pick a role.', '111' => 'That website doesn’t look right.'][$_GET['error'] ?? ''] ?? null;
?>
<section class="sheet sheet--edit" id="sheet-edit" role="dialog" aria-modal="true" aria-labelledby="edit-title"<?php echo isset($_GET['edit']) ? ' data-now' : ''; ?>>
  <div class="sheet__head">
    <h2 class="sheet__title" id="edit-title">Edit your profile</h2>
    <button class="ibtn sheet__x" type="button" data-close title="Close" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
  </div>
  <div class="sheet__body">
    <?php if ($edit_err): ?><p class="account__err" role="alert"><?php echo ctx_e($edit_err); ?></p><?php endif; ?>

    <div class="edit__pics">
      <?php foreach (['photo' => 'photo', 'banner' => 'banner'] as $what => $word): ?>
      <div>
        <label class="btn btn--quiet"><?php echo $me[$what] ? "Change $word" : "Add a $word"; ?><input type="file" data-pic="<?php echo $what; ?>" accept="image/jpeg,image/png,image/webp,image/gif" /></label>
        <?php if ($me[$what]): ?><button class="edit__off" type="button" data-unpic="<?php echo $what; ?>">Remove</button><?php endif; ?>
      </div>
      <?php endforeach; ?>
      <p class="edit__say" id="edit-pic" role="status">Up to 5MB. Wide pictures suit the banner.</p>
    </div>

    <form class="submit-form submit-form--plain" action="/dashboard/signup.php?action=updateprof" method="post">
      <div class="submit-form__in">
        <div class="field"><label class="field__label" for="d-name">Name</label>
          <input class="field__input" id="d-name" type="text" name="uname" maxlength="80" value="<?php echo ctx_e($me['name']); ?>" autocomplete="name" required /></div>
        <div class="field"><label class="field__label" for="d-bio">About you</label>
          <textarea class="field__input" id="d-bio" name="bio" rows="3" maxlength="300" placeholder="A sentence or two"><?php echo ctx_e($me['bio']); ?></textarea></div>
        <div class="field"><label class="field__label" for="d-role">Role</label>
          <select class="field__input" id="d-role" name="roles[]" required data-role-select>
            <option value="0">Select one</option>
            <?php foreach ($roles as $top => $subs): ?>
            <option value="<?php echo ctx_e($top); ?>"<?php echo in_array($top, $edit_roles, true) ? ' selected' : '', $subs ? ' data-expands="role-sub-' . ctx_e(ctx_slug($top)) . '"' : ''; ?>><?php echo ctx_e($top); ?></option>
            <?php endforeach; ?>
          </select></div>
        <?php foreach ($roles as $top => $subs): if (!$subs) continue; ?>
        <div class="role-sub" id="role-sub-<?php echo ctx_e(ctx_slug($top)); ?>">
          <p class="role-sub__hint">Select as many as apply.</p>
          <?php foreach ($subs as $s): ?>
          <label class="role-check role-check--sub"><input type="checkbox" name="roles[]" value="<?php echo ctx_e($s); ?>"<?php echo in_array($s, $edit_roles, true) ? ' checked' : ''; ?> /> <?php echo ctx_e($s); ?></label>
          <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
        <div class="gate__row">
          <div class="field"><label class="field__label" for="d-lb">Letterboxd username</label>
            <input class="field__input" id="d-lb" type="text" name="lb" maxlength="255" value="<?php echo ctx_e($me['lb']); ?>" autocapitalize="none" autocomplete="off" /></div>
          <div class="field"><label class="field__label" for="d-site">Website</label>
            <input class="field__input" id="d-site" type="text" inputmode="url" name="website" maxlength="255" value="<?php echo ctx_e($me['website']); ?>" autocapitalize="none" /></div>
        </div>
        <div class="field"><label class="field__label" for="d-phone">Phone <span class="submit-form__opt">(optional)</span></label>
          <input class="field__input" id="d-phone" type="tel" name="phone" maxlength="50" value="<?php echo ctx_e($me['phone']); ?>" autocomplete="tel" /></div>

        <fieldset class="edit__show">
          <legend>What other members can see</legend>
          <label><input type="checkbox" name="show_saved" value="1"<?php echo $me['show_saved'] ? ' checked' : ''; ?> /> <span>My saved films</span></label>
          <label><input type="checkbox" name="show_contact" value="1"<?php echo $me['show_contact'] ? ' checked' : ''; ?> /> <span>My email (<?php echo ctx_e($me['email']); ?>) and phone</span></label>
        </fieldset>
        <button class="btn btn--block submit-form__go" type="submit">Save</button>
      </div>
    </form>
  </div>
</section>
