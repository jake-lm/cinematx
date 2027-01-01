<?php
// ═══════════════════════════════════════════════════════════════════════════
//  v7 — the bar, and the rail admin keeps
//
//  Quiet chrome. It is navigation and utility, never content — which is the
//  distinction v3 and v5 lost when they let everything compete with the thing
//  you actually came to read.
//
//  Set before including:
//    $ctx_active     string  one of: index list calendar about dashboard
//                            directory profile (or, when $ctx_admin_nav is
//                            set: dashboard films showtimes instagram)
//    $ctx_admin_nav  bool    admin pages: a side rail with _admin/_nav.php's links
//
//  Everywhere else the links are along the bar. On phones four of them are tabs
//  along the foot of the screen, with the rest behind a fifth (_menu.php). Most of them are places on the front page: there
//  they scroll, and initSpy() in v7.js lights the one you're at; from any
//  other page they lead back to it.
// ═══════════════════════════════════════════════════════════════════════════

$ctx_active = $ctx_active ?? '';
$me         = ctx_me($conn);
$signed     = $me !== null;
// Member-only links are gated on full membership, not merely on being signed
// in — someone who hasn't confirmed their email yet cannot use them.
$full       = ctx_state($conn) === 'member';
$on         = fn($k) => $ctx_active === $k ? ' is-on' : '';
$at         = $ctx_active === 'index' ? '' : CTX_HOME;
// [label, icon, link, the section it follows or the page it is]
$ctx_links  = [
    ['Tonight',     'ticket',          $at . '#tonight',     'tonight'],
    ['On Film',     'film',            $at . '#on-film',     'on-film'],
    ['News',        'newspaper',       $at . '#news',        'news'],
    ['Community',   'masks-theater',   $at . '#community',   'community'],
    ['Resources',   'clapperboard',    $at . '#resources',   'resources'],
    ['Classes',     'chalkboard-user', $at . '#classes',     'classes'],
    ['Now Playing', 'circle-play',     $at . '#now-playing', 'now-playing'],
    ['About',       'circle-info',     $at . '#about',       'about'],
    ['Jobs',        'briefcase',       '/jobs',              'jobs'],
    ['The List',    'calendar-days',   '/list',              'list'],
];
$ctx_pages  = ['list', 'jobs', 'directory'];   // pages of their own, not places on the front one
$ctx_tabs  = ['tonight', 'on-film', 'news', 'community'];   // the four on phones
$ctx_link = function ($l, $class, $inner, $more = '') use ($on, $ctx_pages) {
    [, , $href, $key] = $l;
    return '<a class="' . $class . $on($key) . '" href="' . $href . '"' . (in_array($key, $ctx_pages, true) ? '' : ' data-spy="' . $key . '"') . $more . '>' . $inner . '</a>';
};
?>
<?php if (!empty($ctx_admin_nav)): ?>
<aside class="rail">
  <div class="rail__top">
    <?php // Two marks, one shown at a time: the wordmark when there is room for
          // it, the icon when the rail is narrow. alt carries the name so the
          // link is never anonymous once the words are gone. ?>
    <a class="rail__mark" href="<?php echo CTX_HOME; ?>">
      <img class="rail__icon" src="/img/iconimg.png" alt="Cinema Texas" width="100" height="100" />
      <span class="rail__word">Cinema Texas</span>
    </a>
  </div>
  <nav class="rail__nav"><?php require dirname(__DIR__) . '/_admin/_nav.php'; ?></nav>
</aside>
<?php else: ?>
<aside class="rail">
  <nav class="rail__nav" aria-label="Site">
    <?php // Phones only. ?>
    <?php $ctx_by = array_column($ctx_links, null, 3);
    foreach ($ctx_tabs as $t) echo $ctx_link($ctx_by[$t], 'rail__link', '<span class="ico"><i class="fa-solid fa-' . $ctx_by[$t][1] . '"></i></span><span class="txt">' . $ctx_by[$t][0] . '</span>'), "\n    "; ?>
    <button class="rail__link<?php echo $ctx_active && !in_array($ctx_active, ['index', ...$ctx_tabs], true) ? ' is-on' : ''; ?>" type="button" data-open="menu" data-more aria-haspopup="dialog">
      <span class="ico"><i class="fa-solid fa-bars"></i></span><span class="txt">Menu</span></button>
  </nav>
</aside>
<?php endif; ?>

<header class="bar">
  <?php // First name only — "Welcome to the Cinema, Jake Martinez" reads like
        // a form letter. Absent when signed out, and the rotator omits the
        // comma entirely rather than trailing one. Pages have a $first of their own.
  $ctx_first = $me && !empty($me['name']) ? preg_split('/\s+/', trim($me['name']))[0] : ''; ?>
  <?php if (!empty($ctx_admin_nav)): ?>
  <button class="ibtn rail__toggle" id="rail-toggle" title="Collapse"><i class="fa-solid fa-bars"></i></button>
  <a class="bar__mark" href="<?php echo CTX_HOME; ?>">Cinema Texas</a>
  <span class="welcome" id="welcome"<?php echo $ctx_first ? ' data-name="' . ctx_e($ctx_first) . '"' : ''; ?>>Welcome to the Cinema<?php echo $ctx_first ? ', ' . ctx_e($ctx_first) : ''; ?></span>
  <?php else: ?>
  <a class="bar__mark" href="<?php echo CTX_HOME; ?>" aria-label="Cinema Texas"><?php // Logo no. 8 (brand/logos/), since 2026-12-31; the old face is /img/iconimg.png at 26x26. ?><img class="on-dark" src="/img/logo/3d-name-on-dark.svg" alt="" width="49" height="44" /><img class="on-light" src="/img/logo/3d-name-on-light.svg" alt="" width="49" height="44" /><span>Cinema Texas</span></a>
  <nav class="bar__nav" aria-label="Site">
    <?php foreach (array_merge(array_slice($ctx_links, 0, -2), [end($ctx_links), $ctx_links[count($ctx_links) - 2]]) as $l) echo $ctx_link($l, 'bar__link' . ($l[3] === 'list' ? ' bar__link--page' : ''), $l[0]), "\n    ";
          if ($full) echo $ctx_link(['Directory', 'users', '/directory', 'directory'], 'bar__link', 'Directory'), "\n"; ?>
  </nav>
  <?php endif; ?>

  <div class="bar__end">
    <?php
    // Marquee theme switcher — parked 2026-07-30. Built and demoed (palettes
    // in v7.scss, initThemeSwitcher() in v7.js, the family/mode read in
    // _head.php's FOUC script — none of that needs to change), but held back
    // rather than shipped. Flip this to `!empty($ctx_admin_nav)` to restore
    // the swatch popover below on public pages.
    $ctx_theme_switcher_enabled = false;
    if (!$ctx_theme_switcher_enabled || !empty($ctx_admin_nav)): ?>
    <button class="ibtn bar__wide" id="theme" title="Light"><i class="fa-solid fa-sun"></i></button>
    <?php else: ?>
    <?php // Paper/Marquee family plus light/dark mode — admin keeps the plain
          // button above untouched; initTheme() and initThemeSwitcher() in
          // v7.js each no-op when their own markup isn't on the page, so the
          // two never run against each other. ?>
    <button class="ibtn" id="theme-trigger" title="Theme" aria-haspopup="true" aria-expanded="false"><i class="fa-solid fa-moon"></i></button>
    <div class="theme-menu" id="theme-menu">
      <div class="theme-swatches">
        <button type="button" class="theme-swatch" data-family="paper">
          <svg class="theme-swatch__art" viewBox="0 0 72 54" xmlns="http://www.w3.org/2000/svg">
            <rect width="72" height="54" fill="#F4F1EB"/>
            <rect width="16" height="54" fill="#FBF9F5"/>
            <rect x="4" y="8" width="8" height="8" rx="2" fill="#922E32"/>
            <rect x="24" y="8" width="30" height="5" fill="#1A1813"/>
            <rect x="24" y="20" width="40" height="14" fill="#E5E0D5"/>
            <rect x="24" y="38" width="24" height="4" fill="#6E6960"/>
          </svg>
          <span>Paper</span>
        </button>
        <button type="button" class="theme-swatch" data-family="marquee">
          <svg class="theme-swatch__art" viewBox="0 0 72 54" xmlns="http://www.w3.org/2000/svg">
            <rect width="72" height="54" fill="#14120F"/>
            <rect width="16" height="54" fill="#1E1B17"/>
            <rect x="4" y="8" width="8" height="8" rx="2" fill="#922E32"/>
            <rect x="24" y="8" width="30" height="5" fill="#F2C14E"/>
            <rect x="24" y="20" width="40" height="14" fill="#2A2620"/>
            <rect x="24" y="38" width="24" height="4" fill="#B5AFA0"/>
          </svg>
          <span>Marquee</span>
        </button>
      </div>
      <button type="button" class="theme-mode" id="theme-mode"><i class="fa-solid fa-moon"></i><span>Dark</span></button>
    </div>
    <?php endif; ?>
    <?php if ($full && empty($ctx_admin_nav)): // Their own pages. On phones they're in _menu.php. ?>
    <button class="you" type="button" data-you aria-haspopup="true" aria-expanded="false"><?php echo ctx_e($ctx_first ?: 'You'); ?> <i class="fa-solid fa-chevron-down" aria-hidden="true"></i></button>
    <div class="you-menu" id="you-menu">
      <a class="you-menu__link<?php echo $on('profile'); ?>" href="<?php echo ctx_member_url($me['id'], $me['name']); ?>">
        <i class="fa-solid fa-user"></i><span>Profile</span></a>
      <a class="you-menu__link" href="<?php echo ctx_member_url($me['id'], $me['name'], 'edit=1'); ?>">
        <i class="fa-solid fa-gear"></i><span>Edit profile</span></a>
    </div>
    <?php endif; ?>
    <?php if (empty($ctx_admin_nav)): ?>
    <button class="ibtn savedb" type="button" data-open="saved" title="Saved films" aria-label="Saved films"><svg viewBox="0 0 12 16" aria-hidden="true"><path d="M1.5 1.5h9v12.4L6 10.6l-4.5 3.3z"/></svg><span class="savedb__n" id="saved-n" hidden></span></button>
    <?php endif; ?>
    <?php if ($signed): ?>
      <?php if ($full && (int)($me['admin'] ?? 0) === 1): ?>
      <a class="ibtn bar__wide" href="/_admin/" title="Admin"><i class="fa-solid fa-toolbox"></i></a>
      <?php endif; ?>
      <form action="/dashboard/signup.php?action=logout" method="post" class="bar__out">
        <button class="ibtn" type="submit" title="Sign out"><i class="fa-solid fa-arrow-right-from-bracket"></i></button>
      </form>
    <?php else: ?>
      <button class="btn" data-open="account" data-account="in">Sign in</button>
    <?php endif; ?>
  </div>
</header>
<?php // Until they've followed the link we emailed. $ctx_quiet: this page already says so. ?>
<?php if (empty($ctx_admin_nav) && empty($ctx_quiet) && ctx_state($conn) === 'gated' && !$me['confirmed']): ?>
<p class="notice"><span>Confirm your email to finish signing up. The link went to <b><?php echo ctx_e($me['email']); ?></b>.</span> <button type="button" data-resend>Send it again</button> <span class="resend__say" role="status"></span></p>
<?php elseif (isset($_GET['bye']) && !$me): // from dashboard/leave.php ?>
<p class="notice" role="status">Your account is deleted. Thanks for being here. We&rsquo;ll see you at the movies.</p>
<?php endif; ?>
