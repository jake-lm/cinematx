<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Put a new Instagram token in place, by hand, after adding a permission
//
//    php bin/new-ig-token.php
//
//  Paste the short-lived USER token from Meta's Graph API Explorer when asked
//  (it isn't echoed). This checks it, trades it for the Page token that posts
//  and reads for us, tries that on another account, and only then writes it to
//  config.php. If any step fails, config.php is left exactly as it was.
//  Monthly renewal is a different job: bin/refresh-ig-token.php.
// ═══════════════════════════════════════════════════════════════════════════

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
require $root . '/config.php';
require $root . '/list/instagram.php';      // IG_GRAPH_VERSION, ig_graph_call()
require $root . '/list/ig_accounts.php';

if (($argv[1] ?? '') === '--posts') {       // run by this script once the new token is saved
    $got = ig_accounts_fetch(array_keys(require $root . '/v7/_accounts.php'));
    if ($got) file_put_contents($root . '/list/' . IG_ACCOUNTS_CACHE, json_encode(['fetched' => time(), 'accounts' => $got]));
    echo "\nPosts found for ", count($got), " accounts", $got ? ': @' . implode(', @', array_keys($got)) : '', "\n";
    exit;
}

$stop = function ($why) { fwrite(STDERR, "\n$why\nNothing was changed.\n"); exit(1); };
$api  = fn($path, $q) => ig_graph_call('https://graph.facebook.com/' . IG_GRAPH_VERSION . "/$path", $q) ?? [];

echo 'Paste the token, then press Return (it stays hidden): ';
$tty = stream_isatty(STDIN);
if ($tty) {
    register_shutdown_function(fn() => shell_exec('stty echo'));
    shell_exec('stty -echo');
}
$token = trim((string) fgets(STDIN));
if ($tty) shell_exec('stty echo');
echo "\n";
if (!preg_match('/^[A-Za-z0-9]{50,}$/', $token)) $stop("That doesn't look like a token.");

$info = $api('debug_token', ['input_token' => $token, 'access_token' => META_APP_ID . '|' . META_APP_SECRET])['data'] ?? [];
if (empty($info['is_valid'])) $stop('Meta says that token is not valid. They only last an hour or so: generate a fresh one.');
if ((string) $info['app_id'] !== (string) META_APP_ID) $stop('That token is for "' . ($info['application'] ?? 'another app') . '". Choose CinemaTX Poster under Meta App.');
if ($info['type'] !== 'USER') $stop('That is a ' . strtolower($info['type']) . ' token. Under "User or Page", choose "Get User Access Token".');

$need = ['instagram_basic', 'instagram_content_publish', 'instagram_manage_insights', 'pages_show_list', 'pages_read_engagement', 'business_management'];
if ($missing = array_diff($need, $info['scopes'] ?? [])) $stop('Still missing: ' . implode(', ', $missing) . '. Add them under Permissions and generate again.');
echo "Permissions are all there.\n";

$long = $api('oauth/access_token', ['grant_type' => 'fb_exchange_token', 'client_id' => META_APP_ID, 'client_secret' => META_APP_SECRET, 'fb_exchange_token' => $token]);
if (empty($long['access_token'])) $stop('Meta would not extend the token: ' . ($long['error']['message'] ?? 'no reply'));

$page = null;
$list = $api('me/accounts', ['fields' => 'name,access_token,instagram_business_account', 'limit' => 100, 'access_token' => $long['access_token']]);
foreach ($list['data'] ?? [] as $p) {
    if ((string) ($p['instagram_business_account']['id'] ?? '') === (string) IG_BUSINESS_ACCOUNT_ID) $page = $p;
}
if (empty($page['access_token'])) $stop('That login does not reach the Page our Instagram account is tied to. When Meta asks which Pages and accounts to allow, include Cinema, TX and @cinema.texas.');
echo "Found the Page: {$page['name']}.\n";

$try = $api(IG_BUSINESS_ACCOUNT_ID, ['fields' => 'business_discovery.username(hyperrealfilmclub){username}', 'access_token' => $page['access_token']]);
if (empty($try['business_discovery'])) $stop('Meta still will not let us read other accounts: ' . ($try['error']['message'] ?? 'no reply'));
echo "Reading other accounts works.\n";

$path = $root . '/config.php';
$new  = preg_replace_callback("/define\\('IG_ACCESS_TOKEN',\\s*'[^']*'\\);/", fn() => "define('IG_ACCESS_TOKEN', '{$page['access_token']}');", (string) file_get_contents($path), 1, $n);
if ($n !== 1 || !preg_match('/^[A-Za-z0-9]+$/', $page['access_token'])) $stop('Could not find where the token goes in config.php.');
if (file_put_contents($path, $new, LOCK_EX) === false) $stop('Could not write config.php.');
echo "Saved to config.php.\n";
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --posts');
