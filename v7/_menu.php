<?php
// ═══════════════════════════════════════════════════════════════════════════
//  The phone menu: everything that isn't one of the four tabs along the foot of
//  the screen, up from the bottom under your thumb. Opened by "Menu" there.
//  Everything here is somewhere else on a wider screen. Uses _chrome.php's variables.
// ═══════════════════════════════════════════════════════════════════════════
$menu = array_filter($ctx_links, fn($l) => !in_array($l[3], $ctx_tabs, true));
if ($full) $menu[] = ['Directory', 'users', '/directory', 'directory'];
?>
<section class="sheet sheet--menu" id="sheet-menu" role="dialog" aria-modal="true" aria-label="Menu">
  <div class="menu__top">
    <?php if ($full): $face = trim((string)($me['photo'] ?? '')); ?>
    <a class="menu__me" href="<?php echo ctx_member_url($me['id'], $me['name']); ?>">
      <span class="menu__face"><?php if ($face !== ''): ?><img src="/uploads/profiles/<?php echo ctx_e(basename($face)); ?>" alt="" /><?php else: echo ctx_e(mb_strtoupper(mb_substr(trim($me['name']), 0, 1))); endif; ?></span>
      <span><b><?php echo ctx_e($me['name']); ?></b><small>Your profile</small></span></a>
    <?php elseif ($signed): ?>
    <a class="btn btn--block" href="/?welcome=1">Finish signing up</a>
    <?php else: ?>
    <button class="btn" type="button" data-open="account" data-account="up">Sign up</button>
    <button class="btn btn--quiet" type="button" data-open="account" data-account="in">Sign in</button>
    <?php endif; ?>
    <button class="ibtn sheet__x" type="button" data-close title="Close" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
  </div>
  <nav class="menu__links" aria-label="More of the site">
    <?php foreach ($menu as $l) echo $ctx_link($l, 'menu__link', '<i class="fa-solid fa-' . $l[1] . '" aria-hidden="true"></i><span>' . $l[0] . '</span>', ' data-close'), "\n    "; ?>
  </nav>
  <div class="menu__foot">
    <button type="button" data-theme-flip><i class="fa-solid fa-circle-half-stroke" aria-hidden="true"></i> <span>Light or dark</span></button>
    <?php if ($full && (int)($me['admin'] ?? 0) === 1): ?><a href="/_admin/"><i class="fa-solid fa-toolbox" aria-hidden="true"></i> Admin</a><?php endif; ?>
    <?php if ($signed): ?>
    <form action="/dashboard/signup.php?action=logout" method="post"><button type="submit"><i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i> Sign out</button></form>
    <?php endif; ?>
  </div>
</section>
