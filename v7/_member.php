<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Featured Member: ctx_featured_member()'s pick for the day, with what they
//  like and what they've watched, from Letterboxd. Needs $conn, $now, $reel.
//  Never waits on Letterboxd: it draws what's saved, and when that's missing or
//  a day old, initFeatured() in v7.js fetches list/featured.php to replace it.
//  This one's public and a profile isn't, so no email or phone, and the link
//  to their profile is only there for members.
// ═══════════════════════════════════════════════════════════════════════════
$star = ctx_featured_member($conn, $now);
if (!$star) return;
[$star_lb, $star_fresh] = lb_saved($star['lb']);
$star_roles = array_column(ctx_roles_grouped(ctx_user_roles($conn, $star['id'])), 'name');
$star_site  = preg_match('#^https?://#i', (string)$star['website']) ? $star['website'] : null;
$star_page  = $state === 'member' ? '/users/profile.php?id=' . (int)$star['id'] : null;
?>
        <?php /* Featured Member */ ?>
        <section class="card">
          <?php $reel('Featured Member', 'spot-member'); ?>
          <div class="spot star">
            <div class="star__top">
              <span class="star__face"><?php if ($star['photo']): ?><img src="/uploads/profiles/<?php echo ctx_e($star['photo']); ?>" alt="" /><?php else: echo ctx_e(mb_substr($star['name'], 0, 1)); endif; ?></span>
              <div>
                <h3 class="spot__name"><?php echo $star_page ? '<a href="' . $star_page . '">' . ctx_e($star['name']) . '</a>' : ctx_e($star['name']); ?></h3>
                <p class="spot__deck"><?php echo ctx_e(implode(', ', $star_roles)); ?><?php if ($star['sign_date']) echo $star_roles ? '. Member since ' : 'Member since ', date('F Y', (int)$star['sign_date']); ?></p>
              </div>
            </div>
            <div id="star-lb"<?php echo $star_fresh ? '' : ' data-src="/list/featured.php"'; ?>><?php echo ctx_star_films($star_lb); ?></div>
            <p class="star__links">
              <a href="https://letterboxd.com/<?php echo ctx_e($star['lb']); ?>/" target="_blank" rel="noopener">On Letterboxd &rarr;</a>
              <?php if ($star_site): ?><a href="<?php echo ctx_e($star_site); ?>" target="_blank" rel="noopener">Website &rarr;</a><?php endif; ?>
            </p>
          </div>
        </section>
