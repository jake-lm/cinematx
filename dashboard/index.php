<?php
// ═══════════════════════════════════════════════════════════════════════════
//  CINEMA TEXAS — Dashboard
//
//  A restyle, not a rewrite. Every id, class and data attribute below is
//  exactly what js/dashboard.js binds to — the write form, the image and
//  poster uploads, autosave, draft state, publish and unpublish. That file is
//  deliberately untouched; only the shell and the stylesheet change.
// ═══════════════════════════════════════════════════════════════════════════
require dirname(__DIR__) . '/v7/_lib.php';

$me       = ctx_me($conn);
// Signing in and onboarding both live at the root now. A failed sign-in comes
// through here with ?error=, which the account panel there puts into words.
if (!$me || ctx_state($conn) !== 'member') {
    header('Location: /' . (isset($_GET['error']) ? '?error=' . (int)$_GET['error'] : ($me ? '?welcome=1' : ''))); exit;
}
// Put away for now (2026-12-31): nothing links here, and only an admin can open it,
// so what's already been written can still be edited. To bring it back, take this line
// out and put its links back in v7/_chrome.php and users/profile.php.
if (!(int)$me['admin']) { header('Location: /users/profile.php'); exit; }

$q = $conn->prepare("SELECT id, title, subtitle, type, stamp, edited, active, featured
                     FROM `posts` WHERE uid = :uid ORDER BY COALESCE(edited, stamp) DESC");
$q->execute([':uid' => $me['id']]);
$all_posts   = $q->fetchAll(PDO::FETCH_ASSOC);
$post_count  = count($all_posts);

$q = $conn->prepare("SELECT id, title, poster, screentime, location, address, stamp, edited, active
                     FROM `events` WHERE uid = :uid ORDER BY screentime DESC");
$q->execute([':uid' => $me['id']]);
$all_events  = $q->fetchAll(PDO::FETCH_ASSOC);
$event_count = count($all_events);

$e = 'ctx_e';

$ctx_title  = 'Dashboard — Cinema Texas';
$ctx_active = 'dashboard';
$ctx_scroll = true;
$ctx_video  = false;

ob_start(); ?>
<script src="https://code.jquery.com/jquery-3.2.1.min.js"
        integrity="sha256-hwg4gsxgFZhOsEEamdOYGBf13FyQuiTwlAQgxVSNgt4=" crossorigin="anonymous"></script>
<script src="/js/dashboard.js?v=<?php echo filemtime(dirname(__DIR__) . '/js/dashboard.js'); ?>"></script>
<?php $ctx_scripts = ob_get_clean();

require dirname(__DIR__) . '/v7/_head.php';
require dirname(__DIR__) . '/v7/_chrome.php';
?>

  <main class="canvas">
    <div class="listing">

      <div class="listing__head">
        <div class="listing__title">
          <h1 class="listing__h">Dashboard</h1>
          <span class="listing__sub"><?php echo $e($me['name']); ?></span>
        </div>

        <nav class="dash-nav">
          <span class="dash-tab" data-panel="write">Write</span>
          <span class="dash-tab" data-panel="posts">Posts<?php if ($post_count): ?> <span class="dash-count"><?php echo $post_count; ?></span><?php endif; ?></span>
          <span class="dash-tab" data-panel="events">Screenings<?php if ($event_count): ?> <span class="dash-count"><?php echo $event_count; ?></span><?php endif; ?></span>
        </nav>
      </div>

      <div class="dash-card">

        <?php /* ── Write ──────────────────────────────────────────────────── */ ?>
        <div class="dash-panel" id="panel-write" data-admin="<?php echo (int)$me['admin']; ?>">
          <div class="write-wrap">
            <?php if (!$me['admin']): ?><p class="write-say">Write something for the site. An admin reads it, then it goes up under your name.</p><?php endif; ?>
            <input type="text" id="post-title"    class="write-title"    placeholder="Title"    autocomplete="off" />
            <input type="text" id="post-subtitle" class="write-subtitle" placeholder="Subtitle" autocomplete="off" />

            <div class="write-row">
              <select id="post-type" class="write-type">
                <option value="">Type — optional</option>
                <option value="review">Review</option>
                <option value="essay">Essay</option>
                <option value="note">Note</option>
              </select>
              <?php if ($me['admin']): ?>
              <label class="write-featured">
                <input type="checkbox" id="post-featured" /> Featured
              </label>
              <?php endif; ?>
            </div>

            <textarea id="post-content" class="write-content" placeholder="Write something…"></textarea>

            <div class="write-image-wrap">
              <?php $image_labels = [1 => 'Image 1 — hero', 2 => 'Image 2', 3 => 'Image 3']; ?>
              <?php foreach ($image_labels as $n => $label): ?>
              <div class="write-image-slot">
                <div class="write-image-row">
                  <label class="write-image-btn" id="post-image-label-<?php echo $n; ?>">
                    <i class="fa-solid fa-image"></i> <?php echo $e($label); ?>
                    <input type="file" id="post-image-<?php echo $n; ?>" accept="image/jpeg,image/png,image/webp,image/gif" disabled />
                  </label>
                  <span class="write-image-hint" id="post-image-hint-<?php echo $n; ?>">Save a draft first</span>
                </div>
                <div class="write-image-preview" id="post-image-preview-<?php echo $n; ?>" style="display:none;">
                  <img id="post-image-thumb-<?php echo $n; ?>" src="" alt="preview" />
                  <button class="write-image-remove" id="post-image-remove-<?php echo $n; ?>" title="Remove image">&#x2715;</button>
                </div>
                <input type="text" id="post-photo-cred-<?php echo $n; ?>" class="write-photo-cred" placeholder="Photo credit — optional" autocomplete="off" />
              </div>
              <?php endforeach; ?>

              <?php // Only matters with more than one image, but showing it
                    // unconditionally means it is already set correctly the
                    // moment a second image goes in. ?>
              <div class="write-row write-image-mode-row">
                <span class="write-image-mode-label">Multiple images</span>
                <select id="post-image-mode" class="write-type">
                  <option value="cycle">Cycle in the header</option>
                  <option value="inline">Spread between paragraphs</option>
                </select>
              </div>
            </div>

            <div class="write-footer">
              <span id="autosave-status" class="autosave-status"></span>
              <div class="write-actions">
                <button id="post-save"    class="submit write-save">Save draft</button>
                <button id="post-publish" class="submit write-publish" disabled><?php echo $me['admin'] ? 'Publish' : 'Submit for approval'; ?></button>
              </div>
            </div>
          </div>
        </div>

        <?php /* ── Posts ──────────────────────────────────────────────────── */ ?>
        <div class="dash-panel" id="panel-posts">
          <?php if ($all_posts): ?>
          <ul class="drafts-list">
            <?php foreach ($all_posts as $post): $is_live = (int)$post['active'] === 1; [$post_say, $post_badge] = ctx_event_status($post['active']); ?>
            <li class="draft-row <?php echo $is_live ? 'post-live' : ''; ?>"
                data-id="<?php echo (int)$post['id']; ?>"
                data-active="<?php echo (int)$post['active']; ?>"
                data-title="<?php echo $e($post['title']); ?>"
                data-subtitle="<?php echo $e($post['subtitle']); ?>"
                data-type="<?php echo $e($post['type']); ?>">
              <div class="draft-info">
                <span class="draft-title"><?php echo $post['title'] ? $e($post['title']) : '<em>Untitled</em>'; ?></span>
                <?php if ($post['type']): ?><span class="draft-type"><?php echo $e($post['type']); ?></span><?php endif; ?>
                <?php // The checkbox only shows the flag for whichever post is
                      // open in the editor; this shows it down the whole list. ?>
                <?php if (!empty($post['featured'])): ?><span class="draft-featured">Featured</span><?php endif; ?>
                <span class="post-status <?php echo $post_badge; ?>"><?php echo $post_say; ?></span>
                <span class="draft-date"><?php echo date('j M Y', $post['edited'] ?: $post['stamp']); ?></span>
              </div>
              <div class="post-row-actions">
                <?php if ($is_live): ?>
                  <a class="post-view" href="<?php echo $e(ctx_post_url($post['id'], $post['title'])); ?>" target="_blank">view</a>
                  <button class="post-edit" data-id="<?php echo (int)$post['id']; ?>">edit</button>
                  <button class="post-unpublish" data-id="<?php echo (int)$post['id']; ?>">unpublish</button>
                <?php elseif ((int)$post['active'] === 2): ?>
                  <button class="post-unpublish" data-id="<?php echo (int)$post['id']; ?>">withdraw</button>
                <?php else: ?>
                  <button class="draft-delete" data-id="<?php echo (int)$post['id']; ?>">&#x2715;</button>
                <?php endif; ?>
              </div>
            </li>
            <?php endforeach; ?>
          </ul>
          <?php else: ?>
          <p class="drafts-empty">Nothing here yet.</p>
          <?php endif; ?>
        </div>

        <?php /* ── Screenings ─────────────────────────────────────────────── */ ?>
        <div class="dash-panel" id="panel-events" data-admin="<?php echo (int)$me['admin']; ?>">
          <div class="write-wrap">
            <p class="write-say"><?php echo $me['admin'] ? 'Yours go straight on The List.' : 'Showing something? Send it in. An admin looks it over, then it goes on The List.'; ?></p>
            <input type="text" id="event-title"    class="write-title"    placeholder="Film title" aria-label="Film title" autocomplete="off" />
            <input type="text" id="event-location" class="write-subtitle" placeholder="Where: a theatre, a bar, &quot;my backyard&quot;" aria-label="Where" autocomplete="off" />
            <input type="text" id="event-address"  class="write-subtitle" placeholder="Address (optional)" aria-label="Address, optional" autocomplete="off" />
            <input type="datetime-local" id="event-screentime" class="write-subtitle event-datetime" aria-label="Date and time" />

            <div class="write-image-wrap">
              <div class="write-image-row">
                <label class="write-image-btn enabled" id="event-poster-label">
                  <i class="fa-solid fa-image"></i> Poster
                  <input type="file" id="event-poster" accept="image/jpeg,image/png,image/webp,image/gif" />
                </label>
                <span class="write-image-hint" id="event-poster-hint">Optional, up to 5MB</span>
              </div>
              <div class="write-image-preview" id="event-poster-preview" style="display:none;">
                <img id="event-poster-thumb" src="" alt="preview" />
                <button class="write-image-remove" id="event-poster-remove" title="Remove poster">&#x2715;</button>
              </div>
            </div>

            <div class="write-footer">
              <span id="event-autosave-status" class="autosave-status"></span>
              <div class="write-actions">
                <button id="event-save"    class="submit write-save">Save draft</button>
                <button id="event-publish" class="submit write-publish"><?php echo $me['admin'] ? 'Publish' : 'Submit for approval'; ?></button>
              </div>
            </div>
          </div>

          <h3 class="events-list-heading">Your screenings</h3>
          <?php if ($all_events): ?>
          <ul class="drafts-list" id="events-list">
            <?php foreach ($all_events as $ev): $ev_live = (int)$ev['active'] === 1; [$ev_say, $ev_badge] = ctx_event_status($ev['active']); ?>
            <li class="draft-row event-row <?php echo $ev_live ? 'post-live' : ''; ?>"
                data-id="<?php echo (int)$ev['id']; ?>"
                data-active="<?php echo (int)$ev['active']; ?>">
              <div class="draft-info">
                <span class="draft-title"><?php echo $e($ev['title']); ?></span>
                <span class="draft-type"><?php echo $e($ev['location']); ?></span>
                <span class="post-status <?php echo $ev_badge; ?>"><?php echo $ev_say; ?></span>
                <span class="draft-date"><?php echo date('j M Y, g:ia', $ev['screentime']); ?></span>
              </div>
              <div class="post-row-actions">
                <?php if ($ev_live): ?>
                  <a class="post-view" href="/events/?id=<?php echo (int)$ev['id']; ?>" target="_blank">view</a>
                  <button class="event-edit" data-id="<?php echo (int)$ev['id']; ?>">edit</button>
                  <button class="event-unpublish" data-id="<?php echo (int)$ev['id']; ?>">unpublish</button>
                <?php elseif ((int)$ev['active'] === 2): ?>
                  <button class="event-edit" data-id="<?php echo (int)$ev['id']; ?>">edit</button>
                  <button class="event-unpublish" data-id="<?php echo (int)$ev['id']; ?>">withdraw</button>
                <?php else: ?>
                  <button class="event-edit" data-id="<?php echo (int)$ev['id']; ?>">edit</button>
                  <button class="event-delete" data-id="<?php echo (int)$ev['id']; ?>">&#x2715;</button>
                <?php endif; ?>
              </div>
            </li>
            <?php endforeach; ?>
          </ul>
          <?php else: ?>
          <p class="drafts-empty">No screenings submitted yet.</p>
          <?php endif; ?>
        </div>

      </div><?php /* /.dash-card */ ?>
    </div>
  </main>

<?php require dirname(__DIR__) . '/v7/_foot.php'; ?>
