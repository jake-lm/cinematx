<?php
// ═══════════════════════════════════════════════════════════════════════════
//  The picture in a link preview: a photo of the front page, retaken by cron
//  each morning so its posters are current. Never from the web.
//
//    php bin/share-picture.php [front page address] [where to save it]
//
//  Chrome opens /?picture=1 (.app--picture in v7.scss) and photographs it. The new
//  picture replaces the last only if it passes every check below, so a bad
//  morning leaves yesterday's up. ctx_share_tags() in v7/_lib.php uses it.
//
//  Chrome's place is CTX_CHROME in the environment, or one of the usual ones.
// ═══════════════════════════════════════════════════════════════════════════
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__);
$page = rtrim($argv[1] ?? 'https://cinematx.net', '/') . '/?picture=1';
$save = $argv[2] ?? $root . '/uploads/share/front-page.jpg';
$stop = function ($why) { fwrite(STDERR, date('c') . " share picture: $why; kept the last one\n"); exit(1); };

$chrome = null;
foreach ([getenv('CTX_CHROME'), '/opt/chrome-headless-shell/chrome-headless-shell', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'] as $c) {
    if ($c && is_executable($c)) { $chrome = $c; break; }
}
if (!$chrome) $stop('no Chrome');

// Is the page itself all right? No point photographing an error, or a hero with no posters.
$html = @file_get_contents($page, false, stream_context_create(['http' => ['timeout' => 20]]));
if (!$html || strpos($html, '</html>') === false || preg_match('/Fatal error|Warning:/', $html)) $stop("the page didn't load");
if (strpos($html, 'class="hero__poster"') === false) $stop('no posters on the front page');

// Photograph it, in a folder of its own that goes afterwards. A minute at most.
$dir = sys_get_temp_dir() . '/ctx-share-' . bin2hex(random_bytes(6));
mkdir($dir, 0700);
register_shutdown_function(function () use ($dir) {
    if (!is_dir($dir)) return;
    $all = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($all as $f) $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($dir);
});
// Taller than needed and cropped: some Chromes count their own toolbar in the window.
$run = proc_open([$chrome, '--headless', '--disable-gpu', '--hide-scrollbars', '--no-first-run', '--mute-audio', '--force-device-scale-factor=1',
    '--window-size=1200,800', '--virtual-time-budget=10000', "--user-data-dir=$dir/profile", "--screenshot=$dir/page.png", $page],
    [1 => ['file', '/dev/null', 'w'], 2 => ['file', "$dir/log", 'w']], $pipes, $dir, ['HOME' => $dir, 'PATH' => '/usr/bin:/bin']);
if (!$run) $stop("Chrome didn't start");
$end = time() + 60;
while (($at = proc_get_status($run))['running'] && time() < $end) usleep(200000);
if ($at['running']) { proc_terminate($run, 9); $stop('Chrome took over a minute'); }

$png = is_file("$dir/page.png") ? @imagecreatefrompng("$dir/page.png") : false;
if (!$png || imagesx($png) !== 1200 || imagesy($png) < 630) $stop("no picture came out" . (is_file("$dir/log") ? ': ' . trim(substr((string)file_get_contents("$dir/log"), -200)) : ''));
$pic = imagecrop($png, ['x' => 0, 'y' => 0, 'width' => 1200, 'height' => 630]);

// Is there something in both halves: the name on the left, the posters on the right? An empty one is nearly one color.
foreach (['left' => [20, 90], 'right' => [760, 90]] as $half => [$x0, $y0]) {
    $seen = [];
    for ($x = $x0; $x < $x0 + 400; $x += 5) for ($y = $y0; $y < $y0 + 440; $y += 5) {
        $c = imagecolorat($pic, $x, $y);
        $seen[(($c >> 21) & 7) << 6 | (($c >> 13) & 7) << 3 | (($c >> 5) & 7)] = ($seen[(($c >> 21) & 7) << 6 | (($c >> 13) & 7) << 3 | (($c >> 5) & 7)] ?? 0) + 1;
    }
    if (max($seen) > 0.97 * array_sum($seen)) $stop("the $half half came out empty");
}

if (!is_dir(dirname($save)) && !@mkdir(dirname($save), 0755, true)) $stop("can't make " . dirname($save));
if (!imagejpeg($pic, "$save.new", 86) || filesize("$save.new") < 20000 || !rename("$save.new", $save)) { @unlink("$save.new"); $stop("couldn't save it"); }
echo date('c') . ' share picture: saved, ' . round(filesize($save) / 1024) . " KB\n";
