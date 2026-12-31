<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Admin — Instagram preview & post
//
//  Renders today's actual card(s) — the same ig_build_images()/ig_caption()
//  the cron job calls — so what you approve here is exactly what would be
//  posted, with no separate preview path to drift out of sync.
//
//  Composition (mode/per-page/spotlight panels) is previewed live from the
//  URL's query params, which regenerates the mockup without touching disk —
//  only "Save composition" commits it to compose-<date>.json. Posting always
//  publishes whatever is currently *saved*, not whatever the mockup happens
//  to be showing, so an unsaved experiment can never go out by accident.
//
//  Posting is a real button click from a signed-in admin, never something the
//  page does on its own. A .posted-<date> flag stops a double click, a reload,
//  or a later cron run from publishing the same day twice.
// ═══════════════════════════════════════════════════════════════════════════
require __DIR__ . '/_guard.php';
require dirname(__DIR__) . '/v7/_lib.php';
require dirname(__DIR__) . '/list/instagram.php';

// $now is the admin's own "today" — past the 10pm cutover this is tomorrow's
// date, so the whole page (and every save handler it posts to) previews and
// edits tomorrow's post instead. $today stays the literal calendar day, only
// used to tell whether that rollover is currently in effect.
$now   = ig_admin_target_date();
$today = strtotime('today');
$prep_mode = $now !== $today;

$films = ig_today_films($conn, $now);
$saved = ig_compose_read($now);

$alamo_films    = ig_alamo_films($conn, $now);
$alamo_selected = ig_alamo_selected_keys($now, $alamo_films);
foreach ($alamo_films as &$af) { $af['checked'] = in_array(ig_alamo_key($af), $alamo_selected, true); }
unset($af);

$arthouse_films = ig_arthouse_films($conn, $now);
$excluded_keys  = ig_excluded_read($now);
foreach ($arthouse_films as &$rf) { $rf['included'] = !in_array(ig_film_key($rf), $excluded_keys, true); }
unset($rf);

$mode = $_GET['mode'] ?? $saved['mode'];
if (!in_array($mode, ['default', 'auto', 'manual'], true)) $mode = 'default';
$per_page = isset($_GET['per_page']) ? max(1, (int) $_GET['per_page']) : ($saved['per_page'] ?: 6);
$features = isset($_GET['features']) ? $_GET['features'] === '1' : !empty($saved['features']);
$theme = $_GET['theme'] ?? $saved['theme'] ?? 'paper';
if (!array_key_exists($theme, IG_THEMES)) $theme = 'paper';

$compose = ['mode' => $mode, 'per_page' => $mode === 'manual' ? $per_page : null, 'features' => $features, 'theme' => $theme];
$dirty   = $compose['mode'] !== $saved['mode']
        || ($compose['mode'] === 'manual' && (int) $compose['per_page'] !== (int) ($saved['per_page'] ?? 0))
        || $compose['features'] !== !empty($saved['features'])
        || $compose['theme'] !== ($saved['theme'] ?? 'paper');

$carousel_selection = ig_carousel_selection($films, $compose, $now);
$carousel_slots     = ig_carousel_slots($films, $compose);
foreach ($films as &$f) { $f['on_carousel'] = in_array(ig_film_key($f), $carousel_selection, true); }
unset($f);

$images  = ig_build_images($films, $now, $compose);
$pages   = ig_save_images($images, $now);
$caption = ig_caption($films, $now);

// Animated list pages. Only for the *saved* composition ($dirty = a live
// preview of unsaved changes, which the post step would never publish), and
// never rendered here: videos that already exist are attached and played in
// the mockup below, and any that are missing are started in the background
// — the page loads immediately with the still and a note.
$anim_pending = [];
if (!$dirty) {
    $anim_plan    = ig_plan_pages($films, $now, $compose);
    $pages        = ig_attach_animations($pages, $anim_plan, $now, false);
    $anim_pending = ig_pending_animations($anim_plan, $now);
    if ($anim_pending) ig_spawn_animation_render($now);
}

$posted_flag    = dirname(__DIR__) . '/uploads/social/.posted-' . date('Y-m-d', $now);
$already_posted = file_exists($posted_flag);
$configured     = defined('IG_ACCESS_TOKEN') && IG_ACCESS_TOKEN
                && defined('IG_BUSINESS_ACCOUNT_ID') && IG_BUSINESS_ACCOUNT_ID;

$e  = 'ctx_e';
$qs = function ($overrides) use ($mode, $per_page, $features, $theme) {
    return http_build_query(array_merge(
        ['mode' => $mode, 'per_page' => $per_page, 'features' => $features ? 1 : 0, 'theme' => $theme],
        $overrides
    ));
};

$ctx_title     = 'Instagram — Cinema Texas Admin';
$ctx_active    = 'instagram';
$ctx_admin_nav = true;
$ctx_shell     = 'admin-shell';
$ctx_scroll    = true;
$ctx_video     = false;
require dirname(__DIR__) . '/v7/_head.php';
require dirname(__DIR__) . '/v7/_chrome.php';
?>

  <main class="canvas">
    <div class="adm">

      <div class="adm__head">
        <h1 class="adm__title">Instagram</h1>
        <span class="adm__meta"><?php echo date('l, j F', $now); ?></span>
        <span class="post-status <?php echo $prep_mode ? 'status-prep' : ($already_posted ? 'status-live' : 'status-draft'); ?>">
          <?php echo $prep_mode ? 'Preparing' : ($already_posted ? 'Posted' : 'Pending'); ?>
        </span>
      </div>

      <?php if ($prep_mode): ?>
        <div class="adm-prep-note">
          It's past 10pm, so this page has rolled forward to <strong><?php echo date('l, j F', $now); ?></strong> &mdash;
          everything below previews and edits <strong>tomorrow's</strong> post. Save whatever you like now; the
          <code>Post to Instagram</code> button stays disabled until tomorrow actually arrives, when the 7&ndash;8am
          cron job publishes the saved composition on its own.
        </div>
      <?php endif; ?>

      <?php if (isset($_GET['posted'])): ?>
        <div class="alert" style="margin-bottom:var(--s-5)">Posted &mdash; media id <?php echo $e($_GET['posted']); ?></div>
      <?php elseif (isset($_GET['error'])): ?>
        <div class="alert" style="margin-bottom:var(--s-5)">Post failed: <?php echo $e($_GET['error']); ?></div>
      <?php endif; ?>

      <div class="adm-two" style="grid-template-columns: minmax(320px, 430px) minmax(0, 1fr);">

        <div class="ig-mock">
          <div class="ig-mock__head">
            <span class="ig-mock__avatar">C</span>
            <span class="ig-mock__handle">cinematx</span>
            <?php if (count($pages) > 1): ?>
              <span class="ig-mock__pagecount"><?php echo count($pages); ?> pages</span>
            <?php endif; ?>
            <span class="ig-mock__dots">&#8226;&#8226;&#8226;</span>
          </div>

          <?php // Keyed on each file's own mtime, not the clock: an unchanged
                // card can then actually be cached instead of re-fetching it
                // on every load, while a regenerated one still busts. ?>
          <?php if (count($pages) > 1): ?>
          <div class="ig-mock__strip">
            <?php foreach ($pages as $i => [$path, $url]): $video = $pages[$i]['video'] ?? null; ?>
            <div class="ig-mock__page">
              <?php if ($video): // The animated version of this slide — the still is its poster. ?>
              <video class="ig-mock__image" src="<?php echo $e($video[1] . '?v=' . @filemtime($video[0])); ?>" poster="<?php echo $e($url . '?v=' . @filemtime($path)); ?>" autoplay muted loop playsinline></video>
              <?php else: ?>
              <img class="ig-mock__image" src="<?php echo $e($url . '?v=' . @filemtime($path)); ?>" alt="Instagram card, page <?php echo $i + 1; ?>" />
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
          <?php if ($anim_pending): ?>
          <div class="admin-note" style="margin:var(--s-2) var(--s-4)">
            Rendering the animated slide<?php echo count($anim_pending) === 1 ? '' : 's'; ?> in the background &mdash; the still shows for now. Reload in a minute.
          </div>
          <?php endif; ?>
          <?php else: [$path, $url] = $pages[0]; ?>
          <img class="ig-mock__image" src="<?php echo $e($url . '?v=' . @filemtime($path)); ?>" alt="Today's Instagram card" />
          <?php endif; ?>

          <div class="ig-mock__actions">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M20.8 8.6c0 5-8.8 10-8.8 10s-8.8-5-8.8-10a4.8 4.8 0 0 1 8.8-2.7A4.8 4.8 0 0 1 20.8 8.6Z"/></svg>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5c-1.2 0-2.3-.2-3.4-.7L3 20l1.1-4.1A8.5 8.5 0 1 1 21 11.5Z"/></svg>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M22 3 11 14"/><path d="M22 3 15 21l-4-7-7-4Z"/></svg>
            <span class="ig-mock__actions-spacer"></span>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12v18l-6-4-6 4Z"/></svg>
          </div>

          <div class="ig-mock__caption"><strong class="ig-mock__handle">cinematx</strong> <?php echo $e($caption); ?></div>
        </div>

        <div style="display:grid; gap:var(--s-5);">

          <section class="card adm-card">
            <div class="card__head">
              <span class="card__title">Composition</span>
              <?php if ($dirty): ?><span class="adm-count">Previewing</span><?php endif; ?>
            </div>
            <div class="card__body">
              <div class="field">
                <span class="field__label">Style</span>
                <div class="ig-theme-picker">
                  <a class="ig-theme-swatch<?php echo $theme === 'paper' ? ' is-on' : ''; ?>" href="?<?php echo $e($qs(['theme' => 'paper'])); ?>">
                    <svg class="ig-theme-swatch__art" viewBox="0 0 96 120" xmlns="http://www.w3.org/2000/svg">
                      <rect width="96" height="120" fill="#F4F1EB"/>
                      <rect width="96" height="4" fill="#922E32"/>
                      <rect x="10" y="14" width="30" height="8" rx="4" fill="#922E32"/>
                      <rect x="10" y="34" width="50" height="6" fill="#14120F"/>
                      <rect x="10" y="46" width="70" height="16" fill="#DED7C7"/>
                      <rect x="10" y="70" width="60" height="6" fill="#14120F"/>
                      <rect x="10" y="80" width="40" height="4" fill="#6B6659"/>
                      <rect x="10" y="88" width="30" height="4" fill="#922E32"/>
                    </svg>
                    <span>Paper</span>
                  </a>
                  <a class="ig-theme-swatch<?php echo $theme === 'marquee' ? ' is-on' : ''; ?>" href="?<?php echo $e($qs(['theme' => 'marquee'])); ?>">
                    <svg class="ig-theme-swatch__art" viewBox="0 0 96 120" xmlns="http://www.w3.org/2000/svg">
                      <rect width="96" height="120" fill="#14120F"/>
                      <g fill="#F2C14E">
                        <circle cx="8" cy="8" r="2.4"/><circle cx="24" cy="8" r="2.4"/><circle cx="40" cy="8" r="2.4"/><circle cx="56" cy="8" r="2.4"/><circle cx="72" cy="8" r="2.4"/><circle cx="88" cy="8" r="2.4"/>
                        <circle cx="8" cy="112" r="2.4"/><circle cx="24" cy="112" r="2.4"/><circle cx="40" cy="112" r="2.4"/><circle cx="56" cy="112" r="2.4"/><circle cx="72" cy="112" r="2.4"/><circle cx="88" cy="112" r="2.4"/>
                        <circle cx="8" cy="24" r="2.4"/><circle cx="8" cy="40" r="2.4"/><circle cx="8" cy="56" r="2.4"/><circle cx="8" cy="72" r="2.4"/><circle cx="8" cy="96" r="2.4"/>
                        <circle cx="88" cy="24" r="2.4"/><circle cx="88" cy="40" r="2.4"/><circle cx="88" cy="56" r="2.4"/><circle cx="88" cy="72" r="2.4"/><circle cx="88" cy="96" r="2.4"/>
                      </g>
                      <rect x="16" y="24" width="30" height="8" rx="4" fill="#F2C14E"/>
                      <rect x="16" y="44" width="50" height="6" fill="#F2EEE5"/>
                      <rect x="16" y="56" width="64" height="16" fill="#2A2620"/>
                      <rect x="16" y="80" width="60" height="6" fill="#F2EEE5"/>
                      <rect x="16" y="90" width="40" height="4" fill="#B5AFA0"/>
                    </svg>
                    <span>Marquee</span>
                  </a>
                  <a class="ig-theme-swatch<?php echo $theme === 'zine' ? ' is-on' : ''; ?>" href="?<?php echo $e($qs(['theme' => 'zine'])); ?>">
                    <svg class="ig-theme-swatch__art" viewBox="0 0 96 120" xmlns="http://www.w3.org/2000/svg">
                      <rect width="96" height="120" fill="#F0EEE4"/>
                      <rect width="96" height="6" fill="#161513"/>
                      <rect x="10" y="14" width="30" height="8" fill="#FF3D8A"/>
                      <rect x="10" y="34" width="50" height="6" fill="#161513"/>
                      <rect x="10" y="46" width="70" height="16" fill="#E3DDD0"/>
                      <rect x="10" y="70" width="60" height="6" fill="#161513"/>
                      <rect x="10" y="80" width="40" height="4" fill="#8A8578"/>
                      <rect x="10" y="88" width="30" height="4" fill="#FF3D8A"/>
                    </svg>
                    <span>Zine</span>
                  </a>
                  <a class="ig-theme-swatch<?php echo $theme === 'newsprint' ? ' is-on' : ''; ?>" href="?<?php echo $e($qs(['theme' => 'newsprint'])); ?>">
                    <svg class="ig-theme-swatch__art" viewBox="0 0 96 120" xmlns="http://www.w3.org/2000/svg">
                      <rect width="96" height="120" fill="#E8E4D5"/>
                      <rect x="10" y="10" width="70" height="10" fill="#1C1B19"/>
                      <rect x="10" y="24" width="76" height="3" fill="#1C1B19"/>
                      <rect x="10" y="29" width="76" height="1" fill="#1C1B19"/>
                      <rect x="10" y="38" width="24" height="4" fill="#922E32"/>
                      <rect x="10" y="46" width="50" height="6" fill="#1C1B19"/>
                      <rect x="10" y="58" width="70" height="16" fill="#D9D4C3"/>
                      <rect x="10" y="82" width="60" height="4" fill="#6B675C"/>
                      <rect x="10" y="90" width="30" height="4" fill="#922E32"/>
                    </svg>
                    <span>Newsprint</span>
                  </a>
                  <a class="ig-theme-swatch<?php echo $theme === 'neon' ? ' is-on' : ''; ?>" href="?<?php echo $e($qs(['theme' => 'neon'])); ?>">
                    <svg class="ig-theme-swatch__art" viewBox="0 0 96 120" xmlns="http://www.w3.org/2000/svg">
                      <rect width="96" height="120" fill="#150829"/>
                      <rect x="4" y="4" width="88" height="112" fill="none" stroke="#2DE2E6" stroke-width="2"/>
                      <circle cx="82" cy="12" r="2.5" fill="#FF3355"/>
                      <rect x="10" y="16" width="34" height="8" rx="2" fill="#FF2E9A"/>
                      <rect x="10" y="38" width="50" height="6" fill="#F5F0FF"/>
                      <rect x="10" y="50" width="70" height="16" fill="#241243"/>
                      <rect x="10" y="74" width="40" height="4" fill="#2DE2E6"/>
                      <rect x="10" y="82" width="30" height="4" fill="#8B7FA8"/>
                      <rect x="10" y="90" width="30" height="4" fill="#FF2E9A"/>
                    </svg>
                    <span>Neon</span>
                  </a>
                  <a class="ig-theme-swatch<?php echo $theme === 'terminal' ? ' is-on' : ''; ?>" href="?<?php echo $e($qs(['theme' => 'terminal'])); ?>">
                    <svg class="ig-theme-swatch__art" viewBox="0 0 96 120" xmlns="http://www.w3.org/2000/svg">
                      <rect width="96" height="120" fill="#0B0C0E"/>
                      <rect x="4" y="4" width="88" height="112" fill="none" stroke="#3A3D42" stroke-width="2"/>
                      <rect x="10" y="14" width="30" height="6" fill="#6B6E73"/>
                      <rect x="10" y="26" width="50" height="8" fill="#EDEBE2"/>
                      <rect x="10" y="42" width="76" height="1" fill="#26282C"/>
                      <rect x="10" y="50" width="18" height="4" fill="#3A3D42"/>
                      <rect x="34" y="50" width="18" height="4" fill="#3A3D42"/>
                      <rect x="62" y="50" width="18" height="4" fill="#3A3D42"/>
                      <rect x="10" y="62" width="20" height="6" fill="#EDEBE2"/>
                      <rect x="34" y="62" width="26" height="6" fill="#EDEBE2"/>
                      <rect x="66" y="62" width="16" height="6" fill="#5FD68C"/>
                      <rect x="10" y="76" width="20" height="6" fill="#EDEBE2"/>
                      <rect x="34" y="76" width="30" height="6" fill="#EDEBE2"/>
                      <rect x="66" y="76" width="16" height="6" fill="#F2C14E"/>
                    </svg>
                    <span>Terminal</span>
                  </a>
                  <a class="ig-theme-swatch<?php echo $theme === 'darkroom' ? ' is-on' : ''; ?>" href="?<?php echo $e($qs(['theme' => 'darkroom'])); ?>">
                    <svg class="ig-theme-swatch__art" viewBox="0 0 96 120" xmlns="http://www.w3.org/2000/svg">
                      <rect width="96" height="120" fill="#120D0A"/>
                      <rect x="0" y="0" width="8" height="120" fill="#1D1611"/>
                      <rect x="88" y="0" width="8" height="120" fill="#1D1611"/>
                      <g fill="#120D0A">
                        <rect x="2" y="6" width="4" height="7" rx="2"/><rect x="2" y="20" width="4" height="7" rx="2"/><rect x="2" y="34" width="4" height="7" rx="2"/><rect x="2" y="48" width="4" height="7" rx="2"/><rect x="2" y="62" width="4" height="7" rx="2"/><rect x="2" y="76" width="4" height="7" rx="2"/><rect x="2" y="90" width="4" height="7" rx="2"/><rect x="2" y="104" width="4" height="7" rx="2"/>
                        <rect x="90" y="6" width="4" height="7" rx="2"/><rect x="90" y="20" width="4" height="7" rx="2"/><rect x="90" y="34" width="4" height="7" rx="2"/><rect x="90" y="48" width="4" height="7" rx="2"/><rect x="90" y="62" width="4" height="7" rx="2"/><rect x="90" y="76" width="4" height="7" rx="2"/><rect x="90" y="90" width="4" height="7" rx="2"/><rect x="90" y="104" width="4" height="7" rx="2"/>
                      </g>
                      <rect x="16" y="14" width="24" height="6" fill="#F0E6D8"/>
                      <circle cx="76" cy="16" r="6" fill="none" stroke="#E08A3E" stroke-width="1.5"/>
                      <rect x="16" y="34" width="30" height="6" fill="#E08A3E"/>
                      <rect x="16" y="46" width="50" height="10" fill="#F0E6D8"/>
                      <rect x="16" y="66" width="16" height="24" fill="#3A2A1C"/>
                      <rect x="36" y="70" width="34" height="6" fill="#E08A3E"/>
                      <rect x="36" y="80" width="26" height="4" fill="#8A7D6E"/>
                      <rect x="36" y="88" width="20" height="4" fill="#B33B1E"/>
                    </svg>
                    <span>Darkroom</span>
                  </a>
                  <a class="ig-theme-swatch<?php echo $theme === 'austin' ? ' is-on' : ''; ?>" href="?<?php echo $e($qs(['theme' => 'austin'])); ?>">
                    <svg class="ig-theme-swatch__art" viewBox="0 0 96 120" xmlns="http://www.w3.org/2000/svg">
                      <defs>
                        <linearGradient id="austinSky" x1="0" y1="0" x2="0" y2="1">
                          <stop offset="0" stop-color="#F7E1B5"/>
                          <stop offset="1" stop-color="#E8834E"/>
                        </linearGradient>
                      </defs>
                      <rect width="96" height="120" fill="#FAF1DE"/>
                      <rect width="96" height="24" fill="url(#austinSky)"/>
                      <circle cx="74" cy="16" r="6" fill="#F6C15C" opacity="0.8"/>
                      <g fill="#4A2338">
                        <rect x="6" y="10" width="6" height="14"/>
                        <rect x="16" y="4" width="5" height="20"/>
                        <rect x="24" y="12" width="6" height="12"/>
                        <rect x="34" y="2" width="4" height="22"/>
                        <rect x="42" y="8" width="8" height="16"/>
                        <rect x="54" y="6" width="6" height="18"/>
                        <polygon points="64,10 68,2 72,10"/>
                        <rect x="64" y="10" width="8" height="14"/>
                        <rect x="82" y="8" width="7" height="16"/>
                      </g>
                      <rect x="10" y="32" width="30" height="8" rx="4" fill="#922E32"/>
                      <rect x="10" y="50" width="50" height="6" fill="#4A2338"/>
                      <rect x="10" y="62" width="16" height="24" fill="#EDE1C8"/>
                      <rect x="30" y="66" width="34" height="6" fill="#4A2338"/>
                      <rect x="30" y="76" width="26" height="4" fill="#8C7562"/>
                      <rect x="30" y="84" width="20" height="4" fill="#C0562B"/>
                    </svg>
                    <span>Evening in Austin</span>
                  </a>
                </div>
              </div>

              <div class="field">
                <span class="field__label">Mode</span>
                <div class="adm-seg" role="group" aria-label="Composition mode">
                  <a class="adm-seg__btn<?php echo $mode === 'default' ? ' is-on' : ''; ?>" href="?<?php echo $e($qs(['mode' => 'default'])); ?>">Default</a>
                  <a class="adm-seg__btn<?php echo $mode === 'auto' ? ' is-on' : ''; ?>" href="?<?php echo $e($qs(['mode' => 'auto'])); ?>">Auto</a>
                  <a class="adm-seg__btn<?php echo $mode === 'manual' ? ' is-on' : ''; ?>" href="?<?php echo $e($qs(['mode' => 'manual'])); ?>">Manual</a>
                </div>
              </div>

              <?php if ($mode === 'default'): ?>
                <div class="admin-note" style="margin:0">One card, today's usual design &mdash; whatever fits, "+N more" below it.</div>
              <?php else: ?>
              <form method="get">
                <input type="hidden" name="mode" value="<?php echo $e($mode); ?>">
                <input type="hidden" name="theme" value="<?php echo $e($theme); ?>">
                <?php if ($mode === 'manual'): ?>
                <div class="field">
                  <label class="field__label" for="per_page">Screenings per page</label>
                  <input class="field__input" type="number" min="1" max="10" id="per_page" name="per_page" value="<?php echo (int) $per_page; ?>">
                </div>
                <?php endif; ?>
                <div class="field">
                  <label class="role-check">
                    <input type="hidden" name="features" value="0">
                    <input type="checkbox" name="features" value="1"<?php echo $features ? ' checked' : ''; ?>>
                    Add spotlight panels
                  </label>
                </div>
                <button class="btn btn--quiet btn--sm" type="submit">Update preview</button>
              </form>
              <?php endif; ?>

              <?php if ($dirty): ?>
              <form action="/_admin/instagram_compose.php" method="post" style="margin-top:var(--s-4)">
                <?php echo admin_csrf_field(); ?>
                <input type="hidden" name="mode" value="<?php echo $e($mode); ?>">
                <input type="hidden" name="per_page" value="<?php echo (int) $per_page; ?>">
                <input type="hidden" name="features" value="<?php echo $features ? 1 : 0; ?>">
                <input type="hidden" name="theme" value="<?php echo $e($theme); ?>">
                <button class="btn btn--block" type="submit">Save composition</button>
              </form>
              <?php endif; ?>
            </div>
          </section>

          <section class="card adm-card">
            <div class="card__head">
              <span class="card__title">Caption</span>
            </div>
            <div class="card__body">
              <form action="/_admin/instagram_caption.php" method="post">
                <?php echo admin_csrf_field(); ?>
                <textarea class="field__input admin-textarea" name="caption" maxlength="<?php echo IG_CAPTION_MAX; ?>" rows="6"><?php echo $e($caption); ?></textarea>
                <div style="display:flex; gap:var(--s-2); margin-top:var(--s-3)">
                  <button class="btn" type="submit" name="action" value="save">Save</button>
                  <button class="btn btn--quiet" type="submit" name="action" value="reset">Reset to generated</button>
                </div>
              </form>
            </div>
          </section>

          <section class="card adm-card">
            <div class="card__head">
              <span class="card__title">Publish</span>
            </div>
            <div class="card__body">
              <?php if ($prep_mode): ?>
                <div class="admin-note">
                  This is tomorrow's draft &mdash; posting is disabled until tomorrow gets here.
                  Save whatever you want set up now; the cron job publishes it around 7&ndash;8am.
                </div>
                <button class="btn btn--block" type="button" disabled>Preparing tomorrow's post</button>
              <?php elseif ($already_posted): ?>
                <div class="admin-note">
                  Already posted today. Reloading this page regenerates the preview but will not
                  post again &mdash; the same flag also stops the cron job repeating it.
                </div>
                <button class="btn btn--block" type="button" disabled>Posted</button>
              <?php elseif (!$configured): ?>
                <div class="admin-note">
                  <code>IG_ACCESS_TOKEN</code> and <code>IG_BUSINESS_ACCOUNT_ID</code> are not set in
                  <code>config.php</code>, so there is nothing to post to yet.
                </div>
                <button class="btn btn--block" type="button" disabled>Not configured</button>
              <?php else: ?>
                <div class="admin-note">
                  Publishes the <strong>saved</strong> composition and caption to the live account
                  &mdash; not necessarily what the mockup is previewing right now.
                  <?php if ($dirty): ?> This mockup has unsaved changes; save composition first if you want them posted.<?php endif; ?>
                </div>
                <form action="/_admin/instagram_post.php" method="post"
                      onsubmit="return confirm('Publish this to the live Instagram account now? This cannot be undone.');">
                  <?php echo admin_csrf_field(); ?>
                  <button class="btn btn--block" type="submit">Post to Instagram</button>
                </form>
              <?php endif; ?>
            </div>
          </section>

          <section class="card adm-card">
            <div class="card__head">
              <span class="card__title">Today's Screenings</span>
              <span class="adm-count"><?php echo count($arthouse_films); ?></span>
            </div>
            <?php if ($arthouse_films): ?>
            <form action="/_admin/instagram_exclude.php" method="post">
              <?php echo admin_csrf_field(); ?>
              <div class="card__body card__body--flush">
                <?php foreach ($arthouse_films as $rf): ?>
                <label class="adm-row adm-row--check">
                  <input type="checkbox" name="included[]" value="<?php echo $e(ig_film_key($rf)); ?>"<?php echo $rf['included'] ? ' checked' : ''; ?>>
                  <span class="adm-row__text">
                    <span class="adm-row__title"><?php echo $e(mb_strtoupper($rf['title'])); ?></span>
                    <span class="adm-row__sub">
                      <?php echo $e($rf['venue']); ?><?php if ($rf['director']): ?> &middot; dir. <?php echo $e($rf['director']); ?><?php endif; ?>
                    </span>
                  </span>
                  <span class="adm-row__when"><?php echo $e(ig_format_times($rf['timestamps'])); ?></span>
                </label>
                <?php endforeach; ?>
              </div>
              <div class="card__body">
                <div class="admin-note" style="margin:0 0 var(--s-3)">
                  Every arthouse screening is on the card by default &mdash; uncheck any you'd
                  rather leave off today (say, swapping one in from Alamo below instead).
                </div>
                <button class="btn btn--quiet btn--sm" type="submit">Save lineup</button>
              </div>
            </form>
            <?php else: ?>
            <div class="card__body card__body--flush">
              <div class="adm-empty">Nothing scraped for today</div>
            </div>
            <?php endif; ?>
          </section>

          <section class="card adm-card">
            <div class="card__head">
              <span class="card__title">On the Carousel</span>
              <span class="adm-count"><?php echo count($carousel_selection); ?> / <?php echo $carousel_slots; ?></span>
            </div>
            <?php if ($films): ?>
            <form action="/_admin/instagram_carousel.php" method="post">
              <?php echo admin_csrf_field(); ?>
              <div class="card__body card__body--flush">
                <?php foreach ($films as $f):
                  $heroUrl  = $f['poster'] ? ig_hero_url($f['poster']) : null;
                  $cropBias = $heroUrl ? ig_poster_crop_bias($heroUrl) : 0.5;
                ?>
                <div class="adm-crop-row">
                  <label class="adm-row adm-row--check">
                    <input type="checkbox" name="carousel[]" value="<?php echo $e(ig_film_key($f)); ?>"<?php echo !empty($f['on_carousel']) ? ' checked' : ''; ?>>
                    <span class="adm-row__text">
                      <span class="adm-row__title"><?php echo $e(mb_strtoupper($f['title'])); ?></span>
                      <span class="adm-row__sub">
                        <?php echo $e($f['venue']); ?><?php if ($f['director']): ?> &middot; dir. <?php echo $e($f['director']); ?><?php endif; ?>
                      </span>
                    </span>
                    <span class="adm-row__when"><?php echo $e(ig_format_times($f['timestamps'] ?? [$f['timestamp']])); ?></span>
                  </label>
                  <?php if ($heroUrl): ?>
                  <button type="button" class="adm-crop-toggle" data-crop-toggle>Adjust crop</button>
                  <div class="adm-crop-panel" data-crop-panel>
                    <div class="adm-crop-preview" data-crop-preview
                         style="background-image:url('<?php echo $e($heroUrl); ?>'); background-position: 50% <?php echo round($cropBias * 100); ?>%;"></div>
                    <input type="range" class="adm-crop-slider" data-crop-slider min="0" max="100" step="1" value="<?php echo round($cropBias * 100); ?>">
                    <div class="adm-crop-actions">
                      <button type="button" class="btn btn--quiet btn--sm" data-crop-save data-poster-url="<?php echo $e($heroUrl); ?>">Save crop</button>
                      <span class="adm-crop-status" data-crop-status></span>
                    </div>
                  </div>
                  <?php endif; ?>
                </div>
                <?php endforeach; ?>
              </div>
              <div class="card__body">
                <div class="admin-note" style="margin:0 0 var(--s-3)">
                  <?php if ($carousel_slots === 0): ?>
                    No spotlight slots today &mdash; either Default mode or every list page is already spent. Checking a film here has no effect until Auto/Manual with spotlight panels is on.
                  <?php else: ?>
                    Defaults to the earliest <?php echo $carousel_slots; ?> screening<?php echo $carousel_slots === 1 ? '' : 's'; ?> by showtime, the most this composition has room for. Check one to guarantee it a spotlight page even if its time would leave it out; uncheck one to leave it out even if its time would include it.
                  <?php endif; ?>
                </div>
                <button class="btn btn--quiet btn--sm" type="submit">Save carousel</button>
              </div>
            </form>
            <?php else: ?>
            <div class="card__body card__body--flush">
              <div class="adm-empty">Nothing scraped for today</div>
            </div>
            <?php endif; ?>
          </section>

          <section class="card adm-card">
            <div class="card__head">
              <span class="card__title">Alamo Drafthouse</span>
              <span class="adm-count"><?php echo count($alamo_films); ?></span>
            </div>
            <?php if ($alamo_films): ?>
            <form action="/_admin/instagram_alamo.php" method="post">
              <?php echo admin_csrf_field(); ?>
              <div class="card__body card__body--flush">
                <?php foreach ($alamo_films as $af): ?>
                <label class="adm-row adm-row--check">
                  <input type="checkbox" name="alamo[]" value="<?php echo $e(ig_alamo_key($af)); ?>"<?php echo $af['checked'] ? ' checked' : ''; ?>>
                  <span class="adm-row__text">
                    <span class="adm-row__title"><?php echo $e(mb_strtoupper($af['title'])); ?></span>
                    <span class="adm-row__sub">
                      <?php echo $e($af['venue']); ?><?php if ($af['director']): ?> &middot; dir. <?php echo $e($af['director']); ?><?php endif; ?>
                    </span>
                  </span>
                  <span class="adm-row__when"><?php echo $e(ig_format_times($af['timestamps'])); ?></span>
                </label>
                <?php endforeach; ?>
              </div>
              <div class="card__body">
                <div class="admin-note" style="margin:0 0 var(--s-3)">
                  Left off the card by default &mdash; check any of today's Alamo screenings to fold
                  them in. Every location and showtime for a title is combined into one line.
                </div>
                <button class="btn btn--quiet btn--sm" type="submit">Save Alamo picks</button>
              </div>
            </form>
            <?php else: ?>
            <div class="card__body card__body--flush">
              <div class="adm-empty">Nothing scraped for today</div>
            </div>
            <?php endif; ?>
          </section>

          <section class="card adm-card">
            <div class="card__head"><span class="card__title">Where this comes from</span></div>
            <div class="card__body">
              <div class="admin-note" style="margin:0">
                Today's screenings at <strong>Austin Film Society</strong>, the
                <strong>Paramount</strong> and <strong>Hyperreal Film Club</strong>, from the same
                scrape The List runs on. Chains and member-submitted events are left out by default
                &mdash; Alamo Drafthouse can be folded in per screening above. The cron job posts this
                automatically each morning once it is enabled &mdash; until then it waits for the button.
              </div>
            </div>
          </section>

        </div>
      </div>
    </div>
  </main>

<?php require dirname(__DIR__) . '/v7/_foot.php'; ?>
