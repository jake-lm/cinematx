<?php
// The Letterboxd half of the front page's Featured Member (v7/_member.php), read
// fresh if what's saved is a day old. Takes no name: only ever today's member.
require dirname(__DIR__) . '/v7/_lib.php';
session_write_close();      // Letterboxd can take a while; don't hold up their other pages
$star = ctx_featured_member($conn, $CTX_NOW);
if ($star) echo ctx_star_films(lb_with_faves($star, fetch_letterboxd_profile($star['lb'])));
