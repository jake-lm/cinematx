<?php
// Instagram: who we are, in seven slides. Every slide on one page, or ?n=3 for one of
// them at 1080 by 1350, which render.sh saves as a PNG. Slides 1 and 2 are one picture:
// the projector's beam leaves the first and lands on the screen in the second.
require dirname(__DIR__, 3) . '/v7/_lib.php';
$now = $CTX_NOW;
require dirname(__DIR__, 3) . '/v7/_reel.php';
$one = (int)($_GET['n'] ?? 0);

$dust = '';
mt_srand(7);
for ($i = 0; $i < 90; $i++) {
    $x = mt_rand(60, 1420); $mid = 1130 - ($x / 1500) * 480; $half = 20 + ($x / 1500) * 330;
    $dust .= sprintf('<circle cx="%d" cy="%d" r="%.1f" opacity="%.2f"/>', $x, $mid + mt_rand(-100, 100) / 100 * $half, mt_rand(8, 34) / 10, mt_rand(15, 75) / 100);
}
$scene = function ($shift) use ($dust) { ?>
  <svg class="scene" style="left:-<?php echo $shift; ?>px" width="2160" height="1350" viewBox="0 0 2160 1350" aria-hidden="true">
    <defs>
      <linearGradient id="b" gradientUnits="userSpaceOnUse" x1="0" y1="1130" x2="1500" y2="650"><stop offset="0" stop-color="#FFE9C4" stop-opacity=".62"/><stop offset=".35" stop-color="#FFE3B8" stop-opacity=".26"/><stop offset="1" stop-color="#FFE3B8" stop-opacity=".13"/></linearGradient>
      <radialGradient id="g" gradientUnits="userSpaceOnUse" cx="0" cy="1130" r="520"><stop offset="0" stop-color="#FFD9A0" stop-opacity=".5"/><stop offset="1" stop-color="#FFD9A0" stop-opacity="0"/></radialGradient>
      <radialGradient id="r" gradientUnits="userSpaceOnUse" cx="1620" cy="640" r="900"><stop offset="0" stop-color="#FFE3B8" stop-opacity=".16"/><stop offset="1" stop-color="#FFE3B8" stop-opacity="0"/></radialGradient>
      <filter id="s" x="-10%" y="-10%" width="120%" height="120%"><feGaussianBlur stdDeviation="9"/></filter>
      <filter id="h" filterUnits="userSpaceOnUse" x="700" y="-400" width="1900" height="2200"><feGaussianBlur stdDeviation="75"/></filter>
    </defs>
    <rect width="2160" height="1350" fill="#0E0E10"/>
    <rect width="2160" height="1350" fill="url(#r)"/>
    <rect width="700" height="1350" fill="url(#g)"/>
    <g filter="url(#s)"><path d="M-10 1118 L1160 90 L1160 1210 L-10 1142Z" fill="url(#b)"/><path d="M-10 1124 L1160 330 L1160 760 L-10 1136Z" fill="url(#b)" opacity=".55"/></g>
    <rect x="1160" y="90" width="920" height="1120" fill="#FFE2B4" opacity=".34" filter="url(#h)"/>
    <g fill="#FFEFD2"><?php echo $dust; ?></g>
  </svg>
<?php };
$has = fn($n) => !$one || $one === $n;
?>
<!doctype html>
<html lang="en" data-theme="dark"><head><meta charset="utf-8"><title>Instagram: who we are</title><meta name="robots" content="noindex">
<link rel="stylesheet" href="/css/v7.css?v=<?php echo filemtime(dirname(__DIR__, 3) . '/css/v7.css'); ?>">
<style>
*, *::before, *::after { animation: none !important; transition: none !important; }
html, body { margin: 0; height: auto; overflow: auto; background: #333; }
body { display: flex; flex-wrap: wrap; gap: <?php echo $one ? 0 : 24; ?>px; width: <?php echo $one ? '1080px' : 'auto'; ?>; }
.s { position: relative; flex: none; overflow: hidden; width: 1080px; height: 1350px; box-sizing: border-box; padding: 84px 80px; font: 400 40px/1.35 'Hanken Grotesk', sans-serif; color: #F2EEE5; background: #0E0E10; }
.s > * { position: relative; }
.s h1, .s h2, .s p, .s ul, .s dl, .s dd { margin: 0; padding: 0; list-style: none; }
.s > h2, .screen h2 { font: 700 104px/.98 'Hanken Grotesk', sans-serif; letter-spacing: -.04em; text-wrap: balance; }
.s p, .s dd { text-wrap: pretty; }
.s .scene { position: absolute; top: 0; }
.paper { background: #F4F1EB; color: #1A1813; }

.s1 h1 { font: 600 232px/.9 'Hanken Grotesk', sans-serif; letter-spacing: -.045em; margin: 20px 0 0 -12px; text-transform: uppercase; color: #F6F1E6; }
.s1 h1 i { font-style: normal; color: #C4494E; }
.s1 p { position: absolute; right: 80px; bottom: 84px; width: 500px; font-size: 50px; font-weight: 500; line-height: 1.16; letter-spacing: -.02em; text-align: right; }

.s2 .screen { position: absolute; left: 80px; top: 90px; width: 920px; height: 1120px; box-sizing: border-box; padding: 64px 60px; background: #FBF6EA; color: #1A1813; }
.s .screen h2 { font-size: 100px; }
.s2 ul { position: absolute; left: 60px; right: 60px; bottom: 52px; }
.s2 li { padding: 15px 0; border-top: 2px solid rgba(26, 24, 19, .16); font-size: 50px; font-weight: 600; line-height: 1.2; letter-spacing: -.025em; color: #922E32; }

.s3 > h2 { font-size: 92px; margin-bottom: 52px; }
.s3 .t + .t { margin-top: 24px; }
.s3 .t { border-radius: 14px; overflow: hidden; background: #1B1B1F; }
.s3 .t p { padding: 17px 34px 21px; font-size: 37px; line-height: 1.25; color: #E4DFD5; }
.s3 .reel { zoom: 1.46; --reel-h: 70px; --reel-pad: 23px; border: 0; }
.s3 .reel .reel__title { font-size: 44px; }
.s3 .reel__pins i:first-child { display: none; }
.s3 .reel__live { display: none; }      /* today's date would go stale */

.s4 > h2 { font-size: 150px; letter-spacing: -.05em; line-height: .94; }
.s4 > h2 b { position: relative; display: inline-block; font-weight: inherit; isolation: isolate; }
.s4 > h2 b::before { content: ''; position: absolute; z-index: -1; inset: .13em -.1em .02em; background: #F7DD5B; border-radius: 8px 22px 10px 26px; transform: rotate(-1.6deg); }
.s4 dl { position: absolute; left: 80px; right: 80px; bottom: 84px; }
.s4 dl > div { display: grid; grid-template-columns: 270px 1fr; align-items: baseline; padding: 27px 0; border-top: 3px solid #1A1813; }
.s4 dt { font-size: 56px; font-weight: 700; letter-spacing: -.03em; }
.s4 dd { font-size: 40px; line-height: 1.25; color: #3D3932; }

.s5 { background: #14120F; }
.s5 .sign { margin: 6px -20px 0; padding: 26px; border-radius: 10px; background: #922E32; box-shadow: 0 0 170px rgba(255, 214, 150, .26); }
.s5 .lit { padding: 20px 0 8px; background: linear-gradient(#FFF9E6, #FFF1CB); }
.s5 .lit span { display: block; height: 214px; white-space: nowrap; border-bottom: 5px solid rgba(60, 40, 20, .22); font: 400 166px/214px 'Anton', sans-serif; text-align: center; letter-spacing: .035em; word-spacing: .08em; color: #1A1511; }
.s5 .lit span:last-child { border: 0; color: #A3262B; }
.s5 > h2 { margin: 74px 0 26px; font-size: 104px; }
.s5 p { max-width: 920px; font-size: 44px; line-height: 1.32; color: #D8D2C6; }

.s6 > h2 { font-size: 116px; margin-bottom: 76px; }
.s6 article { padding: 36px 0 44px; border-top: 3px solid #1A1813; }
.s6 small { display: block; font-size: 36px; font-weight: 600; color: #922E32; }
.s6 h3 { margin: 2px 0 14px; font: 700 72px/1.05 'Hanken Grotesk', sans-serif; letter-spacing: -.035em; }
.s6 article p { font-size: 44px; line-height: 1.36; color: #3D3932; }

.s7 { background: #922E32; color: #FFF6E8; }
.s7 svg { position: absolute; right: 70px; top: 600px; width: 430px; }
.s7 > h2 { font-size: 158px; line-height: .92; letter-spacing: -.05em; }
.s7 div { position: absolute; left: 80px; bottom: 84px; }
.s7 b { display: block; font-size: 84px; font-weight: 700; line-height: 1.05; letter-spacing: -.035em; }
.s7 div p { margin-bottom: 12px; font-size: 44px; font-weight: 500; }
</style></head><body>

<?php if ($has(1)): ?><section class="s s1"><?php $scene(0); ?>
  <h1>Cinema<i>,</i><br>Texas</h1>
  <p>The home base for film culture in Austin</p>
</section><?php endif; ?>

<?php if ($has(2)): ?><section class="s s2"><?php $scene(1080); ?>
  <div class="screen">
    <h2>Every screening we can find, on one page</h2>
    <ul><li>Alamo Drafthouse</li><li>AFS Cinema</li><li>Hyperreal Film Club</li><li>Paramount Theatre</li><li>We Luv Video</li><li>Flick Clique</li></ul>
  </div>
</section><?php endif; ?>

<?php if ($has(3)): ?><section class="s s3">
  <h2>What else you’ll find</h2>
  <?php foreach ([['Film Spotlight', 'marker', 'One film to go see, every day'],
                  ['On Film', 'celluloid', 'Everything showing on an actual print'],
                  ['In The News', 'bulletin', 'Film stories from Austin and Texas'],
                  ['Director Spotlight', 'slate', 'A Texas filmmaker, and what to watch'],
                  ['Community', 'board', 'The theatres and clubs, on a map']] as [$t, $k, $say]): ?>
  <div class="t"><?php $reel($t, $k); ?><p><?php echo ctx_e($say); ?></p></div>
  <?php endforeach; ?>
</section><?php endif; ?>

<?php if ($has(4)): ?><section class="s s4 paper">
  <h2>Want to <b>make</b> your own?</h2>
  <dl>
    <div><dt>Classes</dt><dd>Cameras, editing and studio work, taught around town</dd></div>
    <div><dt>Gear</dt><dd>Where to rent a camera or a light</dd></div>
    <div><dt>Jobs</dt><dd>Crew calls, casting, and people who need an editor</dd></div>
    <div><dt>People</dt><dd>A directory of who does what in Austin</dd></div>
  </dl>
</section><?php endif; ?>

<?php if ($has(5)): ?><section class="s s5">
  <div class="sign"><div class="lit"><span>YOUR FILM</span><span>YOUR YARD</span><span>FRIDAY 8PM</span></div></div>
  <h2>Showing something?</h2>
  <p>A theatre, a bar, a bedsheet on a fence: anyone can send in a screening. We look over each one, then it goes up with the rest.</p>
</section><?php endif; ?>

<?php if ($has(6)): ?><section class="s s6 paper">
  <h2>The people behind the madness</h2>
  <article><small>Editor in Chief</small><h3>Jake Martinez</h3><p>A filmmaker and web developer. Cinema Texas started as his virtual theatre, inspired by the summer of 2020.</p></article>
  <article><small>President</small><h3>Courtney Thomas</h3><p>She studied library and information science at UT, and loves Austin cinema, on the screen and in the seats.</p></article>
</section><?php endif; ?>

<?php if ($has(7)): ?><section class="s s7">
  <svg viewBox="272 145 456 710" aria-hidden="true"><?php preg_match_all('/<path[^>]* d="([^"]+)"/', file_get_contents(dirname(__DIR__, 2) . '/comma-red.svg'), $m); foreach ($m[1] as $d) echo '<path fill="#7F2529" d="' . $d . '"/>'; ?></svg>
  <h2>Join the Texas cinematic revolution!</h2>
  <div><p>It’s free to sign up.</p><b>cinematx.net</b></div>
</section><?php endif; ?>
</body></html>
