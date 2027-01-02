<?php
// ═══════════════════════════════════════════════════════════════════════════
//  v7 — document head and shell opening
//
//  Set before including:
//    $ctx_title   string   page title (defaults to "Cinema Texas")
//    $ctx_scroll  bool     true for content pages that scroll normally.
//                          The index is the only surface locked to one screen.
//    $ctx_video   bool     load video.js and expose the theatre sync globals
//    $ctx_theatre array    from ctx_theatre(); required when $ctx_video
//    $ctx_meta    string   extra <head> markup — Open Graph, canonical, etc.
//    $ctx_share   array    what a link to this page looks like when it's sent to someone:
//                          'title', 'text', 'url'. Without it, the site's own (ctx_share_tags()).
//    $ctx_shell   string   extra class on .app — the screening rooms use this
//                          to take the whole shell dark, chrome included
// ═══════════════════════════════════════════════════════════════════════════

$ctx_title  = $ctx_title  ?? 'Cinema Texas';
$ctx_scroll = $ctx_scroll ?? false;
$ctx_video  = $ctx_video  ?? false;
$ctx_shell  = $ctx_shell  ?? '';
$root       = dirname(__DIR__);
?>
<!doctype html>
<html lang="en" prefix="og: https://ogp.me/ns#" data-theme="dark">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<meta name="theme-color" content="#0E0E10" />
<title><?php echo ctx_e($ctx_title); ?></title>
<?php if (!empty($ctx_meta)) echo $ctx_meta, "\n"; ?>
<?php echo ctx_share_tags($ctx_share ?? [], $ctx_meta ?? ''); ?>
<?php // The theme, set before first paint. Notes stay in PHP so visitors don't see them.
      // Dark is the default, set on <html> above so it holds even without this
      // script. Only a stored choice changes it. Choices saved while light was the
      // default are dropped once ('ctx-theme-reset'): most were just someone
      // switching to dark and back, and they'd hide the new default.
      // The admin panel never gets Marquee, which $ctx_shell decides here. A bare
      // 'ctx-theme' is a light/dark choice from before Marquee existed. ?>
<script>try{
  if (localStorage.getItem('ctx-theme-reset') !== '2026-12-30') {
    ['ctx-theme', 'ctx-theme-family', 'ctx-theme-mode-paper', 'ctx-theme-mode-marquee']
      .forEach(function (k) { localStorage.removeItem(k); });
    localStorage.setItem('ctx-theme-reset', '2026-12-30');
  }
  var isAdmin = <?php echo $ctx_shell === 'admin-shell' ? 'true' : 'false'; ?>;
  var fam  = isAdmin ? 'paper' : (localStorage.getItem('ctx-theme-family') || 'paper');
  var mode = localStorage.getItem('ctx-theme-mode-' + fam);
  if (mode === null && fam === 'paper') mode = localStorage.getItem('ctx-theme');
  var theme = fam === 'marquee' ? (mode === 'light' ? 'marquee' : 'marquee-dark')
                                 : (mode === 'light' ? 'light' : 'dark');
  document.documentElement.setAttribute('data-theme', theme);
  if (theme === 'light') document.querySelector('meta[name=theme-color]').content = '#F4F1EB';
}catch(e){}</script>
<link rel="stylesheet" href="/css/v7.css?v=<?php echo filemtime($root . '/css/v7.css'); ?>" />
<?php if ($ctx_video): ?>
<link rel="stylesheet" href="https://vjs.zencdn.net/7.8.3/video-js.css" />
<?php endif; ?>
<?php // The tab gets Texas without the name, which is a smudge that small; a phone's home screen gets the whole logo.
foreach ([['icon', '32x32', 'icon/32.png'], ['icon', '48x48', 'icon/48.png'], ['icon', '192x192', 'icon/192.png'], ['apple-touch-icon', '180x180', 'icon/home-180.png']] as [$rel, $size, $pic]): ?>
<link rel="<?php echo $rel; ?>" sizes="<?php echo $size; ?>" href="/img/<?php echo $pic, '?v=', @filemtime(dirname(__DIR__) . '/img/' . $pic); ?>" type="image/png" />
<?php endforeach; ?>
<script src="https://kit.fontawesome.com/7ea7b5f42f.js" crossorigin="anonymous"></script>
<?php if ($ctx_video): ?>
<script src="https://vjs.zencdn.net/7.8.3/video.js"></script>
<script>
  window.CTX_SHOWTIME = <?php echo (int)($ctx_theatre['show_ts'] ?? 0); ?>;
  window.CTX_DUR      = <?php echo (int)($ctx_theatre['film']['dur'] ?? 0); ?>;
  window.CTX_FILE     = <?php echo json_encode($ctx_theatre['film']['filename'] ?? ''); ?>;
</script>
<?php endif; ?>
<script src="/js/v7.js?v=<?php echo filemtime($root . '/js/v7.js'); ?>" defer></script>
</head>
<?php // Zoidberg is there on purpose, for anyone who views the source. ?>
<!--


                             ,oooooo888888888oooooo.
                        .oo88^^^^^^            ^^^^^Y8o.
                     .dP'                              `Yb.
                   dP'                                   `Yb
                 .dP'                                     `Yb.
                dP'                                         `Yb
               d8                                             8b
              ,8P                                             `8b
              88'                                              88
              88                                               88
              dP                                               88
             d8'                                               88
             8P                                               ,dY
           ,dP                                                88'
          CP   ,,.....                ,,.....                 88
          `b,d8P'^^^'Y8b           ,d8P'^^^'Y8b.             ,dY
           dP'         `Yb        dP'         `Yb            88'
          dP             Yb      dP             Yb           88
         dP     db        Yb    dP     db        Yb         ,dY
         88     YP        88    88     YP        88         88'
         Yb               dP    Yb               dP         88
          Yb             dP      Yb             dP         ,dY
         dP`Yb.       ,dP'        `Yb.       ,dP'          88'
        CCo_ `YbooooodP'            `YbooooodP'            88
         dP"oo_    ,dP            Ybo__                    88
        88    "ooodP'                ""88oooooP'           88
         Yb .ood""                                        ,dY
         ,dP"                                             88'
       ,dP'                                               88
      dP'    ,dP'     ,dP       ,dP'      .bmw.           88
     d8     dP       dP        dP        o88888b          88
     88    dP       dP       ,dP       o8888888P          88
     Y8.   88      88       d8P       o8888888P          ,dY
     `8b   Yb      88       88       ,8888888P           88'
      88    Yb     Y8.      88       888888P'            88
      88    `8b    `8b      88       88                 ,dY
      88     88     88      Yb.      Yb                 88'
      Y8.   ,Y8    ,Y8      ,88      ,8b                88
       `"ooo"`"oooo" `"ooooo" `8boooooP                ,8Y
           88boo__      """       """  ____oooooooo888888
          dP  ^^""ooooooooo..oooooo"""^^^^^             88
          88               88                           88
          88               88                           88
          Yboooo__         88          ____oooooooo88888P
            ^^^"""ooooooooo''oooooo"""^^^^^

-->
<body>

<div class="app<?php echo $ctx_scroll ? ' app--scroll' : ''; ?><?php echo $ctx_shell ? ' ' . $ctx_shell : ''; ?><?php echo $ctx_shell === 'admin-shell' ? '' : ' app--top'; ?>" id="app">
<?php // Only admin has a side rail (see _chrome.php). It starts open; whatever
      // someone last chose wins, applied before first paint so the page never jumps. ?>
<?php if ($ctx_shell === 'admin-shell'): ?><script>try{var r=localStorage.getItem('ctx-rail');if(r)document.getElementById('app').classList.toggle('is-collapsed',r==='collapsed')}catch(e){}</script><?php endif; ?>
