<?php
// ═══════════════════════════════════════════════════════════════════════════
//  CINEMA, TX — the brand on one page
//  A working sheet, not a public page: unlinked and noindexed. The marks are
//  drawn by brand/build.py; the theme samples are real Instagram renders.
// ═══════════════════════════════════════════════════════════════════════════
require dirname(__DIR__) . '/v7/_lib.php';

$marks = [
    'reel'     => ['The reel', 'The comma from the name, with a film reel for a head and a snipped strip of film for a tail.', true],
    'star'     => ['The lone star', 'The same comma with a Texas star. It leans on the TX half of the name.', false],
    'comma'    => ['The comma', 'Nothing added. The boldest and simplest, but it needs people to know us already.', false],
];
$colours = [
    ['Paper', '#F4F1EB', 'The ground in light mode.'], ['Ink', '#1A1813', 'Text and the wordmark.'],
    ['Oxblood', '#922E32', 'The comma, links, times. One accent, used sparingly.'],
    ['House dark', '#14120F', 'The screening room, and dark posts. The site itself uses #0E0E10.'], ['Lifted red', '#C4494E', 'Oxblood on dark, where the original is too dim.'],
];
$week = ['Mon' => ['newsprint', 'Newsprint'], 'Tue' => ['darkroom', 'Film Reel'], 'Wed' => ['zine', 'Zine'], 'Thu' => ['austin', 'Evening in Austin'],
         'Fri' => ['marquee', 'Marquee'], 'Sat' => ['paper', 'Paper'], 'Sun' => ['neon', 'Neon']];

$ctx_title = 'Brand — Cinema, TX'; $ctx_active = ''; $ctx_scroll = true; $ctx_video = false;
$ctx_meta  = '<meta name="robots" content="noindex" />';
require dirname(__DIR__) . '/v7/_head.php';
require dirname(__DIR__) . '/v7/_chrome.php';
?>
<style>
.brand { max-width: 1080px; } .brand section { padding: var(--s-6) 0; border-top: 1px solid var(--line-2); }
.brand h1 { margin: 0 0 var(--s-3); font: 600 clamp(28px,3vw,40px)/1.05 var(--f-display); letter-spacing: -.025em; }
.brand h2 { margin: 0 0 var(--s-2); font: 600 var(--t-xl)/1.2 var(--f-display); }
.brand p { max-width: 62ch; margin: 0 0 var(--s-5); font: 400 var(--t-md)/1.55 var(--f-read); color: var(--text-2); }
.brand img { display: block; }
.b-opt { display: grid; grid-template-columns: 220px minmax(0,1fr); gap: var(--s-6); align-items: center; padding: var(--s-5) 0; border-top: 1px solid var(--line); }
.b-opt:first-of-type { border-top: 0; } .b-opt > img { width: 220px; border-radius: 50%; }
.b-opt p { margin-bottom: var(--s-4); } .b-row { display: flex; flex-wrap: wrap; align-items: center; gap: var(--s-4); } .b-row img { border-radius: 50%; }
.b-prof { display: flex; align-items: center; gap: var(--s-3); padding: var(--s-2) var(--s-4) var(--s-2) var(--s-2); background: var(--surface); border: 1px solid var(--line); border-radius: 40px; font-size: var(--t); }
.b-sw { display: grid; grid-template-columns: repeat(auto-fit,minmax(170px,1fr)); gap: var(--s-4); } .b-sw i { display: block; height: 84px; border-radius: var(--radius); border: 1px solid var(--line); margin-bottom: var(--s-2); }
.b-sw b, .b-week b { display: block; font-size: var(--t); } .b-sw span, .b-week span { font-size: var(--t-sm); color: var(--text-3); }
.b-type { display: grid; gap: var(--s-5); } .b-type span { font-size: var(--t-sm); color: var(--text-3); }
.b-week { display: grid; grid-template-columns: repeat(auto-fill,minmax(190px,1fr)); gap: var(--s-5) var(--s-4); } .b-week img { width: 100%; border-radius: 6px; margin-bottom: var(--s-2); }
@media (max-width: 760px) { .b-opt { grid-template-columns: 1fr; } }
</style>
<main class="canvas"><div class="brand">
  <h1>Cinema<span style="color:var(--red-hi)">,</span> TX, on one page</h1>
  <p>The comma is the brand. It is the one odd, memorable thing in the name, and it is already red everywhere we appear. The mark grows out of it.</p>

  <section><h2>The mark</h2><p>Three candidates. Each is shown at profile size, then as it appears beside a post, in a comment, and in a browser tab.</p>
  <?php foreach ($marks as $k => [$name, $why, $pick]): ?>
    <div class="b-opt"><img src="/brand/<?php echo $k; ?>-red.svg" alt="<?php echo $name; ?>" />
      <div><h2><?php echo $name; ?><?php if ($pick): ?> <span class="pill">Recommended</span><?php endif; ?></h2><p><?php echo $why; ?></p>
        <div class="b-row">
          <span class="b-prof"><img src="/brand/<?php echo $k; ?>-red.svg" width="40" height="40" alt="" /><b>Cinema, TX</b></span>
          <img src="/brand/<?php echo $k; ?>-red.svg" width="26" height="26" alt="" /><img src="/brand/<?php echo $k; ?>-red.svg" width="16" height="16" alt="" />
          <img src="/brand/<?php echo $k; ?>-paper.svg" width="76" height="76" alt="On paper" /><img src="/brand/<?php echo $k; ?>-dark.svg" width="76" height="76" alt="On dark" />
        </div></div></div>
  <?php endforeach; ?></section>

  <section><h2>Colour</h2><p>One accent. If two things on a page are red, one of them is probably wrong.</p>
    <div class="b-sw"><?php foreach ($colours as [$n, $h, $u]): ?><div><i style="background:<?php echo $h; ?>"></i><b><?php echo $n; ?> <?php echo $h; ?></b><span><?php echo $u; ?></span></div><?php endforeach; ?></div></section>

  <section><h2>Type</h2><p>Two faces. One plain sans for the name and everything around it, one serif for reading.</p><div class="b-type">
    <div><div style="font:500 60px/1 var(--f-name);letter-spacing:-.045em;text-transform:uppercase">Cinema<span style="font:inherit;color:var(--red-hi)">,</span> Texas</div><span>Hanken Grotesk, medium. The name, in capitals on the landing.</span></div>
    <div><div style="font:600 40px/1.05 var(--f-display);letter-spacing:-.025em">What&rsquo;s on tonight</div><span>Hanken Grotesk, semibold. Film titles, headlines, times, venues, buttons.</span></div>
    <div><div style="font:400 21px/1.45 var(--f-read)">A restored print, one night only, and the director&rsquo;s staying for questions.</div><span>Newsreader. Anything written to be read.</span></div></div></section>

  <section><h2>The week on Instagram</h2><p>Every day has its own look, so the feed never goes stale. What holds it together is everything that doesn&rsquo;t change: &ldquo;Cinema, TX&rdquo; top left, the date up top, every film with its time and venue, the site at the foot, and now the mark.</p>
    <div class="b-week"><?php foreach ($week as $d => [$t, $n]): ?><div><img src="/brand/themes/<?php echo $t; ?>.jpg" alt="<?php echo $n; ?> sample" loading="lazy" /><b><?php echo $d; ?></b><span><?php echo $n; ?></span></div><?php endforeach; ?></div></section>
</div></main>
<?php require dirname(__DIR__) . '/v7/_foot.php'; ?>
