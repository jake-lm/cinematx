<?php
// The film a member made that an admin has put up (_admin/member_films.php). Nothing
// at all when there isn't one. Needs $conn, $reel, $state.
require_once __DIR__ . '/member_films.php';
$mfilm = ctx_picked_film($conn);
if (!$mfilm) return;
$mfilm_by = 'By ' . ($state === 'member' ? '<a href="' . ctx_member_url($mfilm['uid'], $mfilm['who']) . '">' . ctx_e($mfilm['who']) . '</a>' : ctx_e($mfilm['who']));
?>
        <section class="card">
          <?php $reel('Member Film', 'finder'); ?>
          <div class="spot"><?php echo ctx_member_film_card($mfilm, $mfilm_by); ?></div>
        </section>
