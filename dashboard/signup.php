<?php
require '../session_boot.php';
ctx_session_start();
date_default_timezone_set('America/Chicago');

require '../database.php';
require '../roles.php';
require '../mail.php';
require '../list/scraper_letterboxd.php';

// ── Password policy ────────────────────────────────────────────────────────
// bcrypt silently ignores everything past 72 bytes, so a longer passphrase is
// not more secure than its first 72 characters — say so rather than pretend.
const PW_MIN = 8;
const PW_MAX = 72;

// ── Login throttling ───────────────────────────────────────────────────────
// Nothing limited guessing before this. Rate limiting is the actual defence
// against brute force — not the incidental slowness of a wasted hash.
const LOGIN_WINDOW   = 900;   // 15 minutes
const LOGIN_MAX_FAIL = 10;

function auth_idents() {
    // Throttle the account and the source independently, so hammering one
    // account cannot lock out an unrelated member behind the same NAT, and a
    // spray across many accounts from one address still trips.
    return [
        'ip:' . ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'),
        'email:' . mb_strtolower(trim((string)($_POST['email'] ?? ''))),
    ];
}

function auth_throttled($conn) {
    $q = $conn->prepare("SELECT COUNT(*) FROM `login_attempts` WHERE `ident` = :i AND `ts` > :t");
    foreach (auth_idents() as $ident) {
        $q->execute([':i' => $ident, ':t' => time() - LOGIN_WINDOW]);
        if ((int)$q->fetchColumn() >= LOGIN_MAX_FAIL) return true;
    }
    return false;
}

function auth_fail($conn) {
    $q = $conn->prepare("INSERT INTO `login_attempts` (`ident`, `ts`) VALUES (:i, :t)");
    foreach (auth_idents() as $ident) $q->execute([':i' => $ident, ':t' => time()]);
    // Opportunistic sweep so the table cannot grow without bound.
    $conn->prepare("DELETE FROM `login_attempts` WHERE `ts` < :t")->execute([':t' => time() - LOGIN_WINDOW * 4]);
}

function auth_clear($conn) {
    $q = $conn->prepare("DELETE FROM `login_attempts` WHERE `ident` = :i");
    foreach (auth_idents() as $ident) $q->execute([':i' => $ident]);
}

/**
 * Letterboxd stores a bare username: it is interpolated into
 * letterboxd.com/<lb>/ on the profile and directory, and handed to
 * fetch_letterboxd_profile(). People paste the whole profile URL, which
 * silently produced letterboxd.com/https://letterboxd.com/jake// and a scraper
 * that found nothing. Unpick it rather than blaming the member.
 */
function normalize_lb($v) {
    $v = trim((string)$v);
    if ($v === '') return null;
    // Scheme optional: people paste "letterboxd.com/jake" as often as the URL.
    $v = preg_replace('#^(https?://)?(www\.)?letterboxd\.com/#i', '', $v);
    $v = ltrim($v, '@/');
    $v = explode('/', $v)[0];            // drop /films, /list/... tails
    $v = preg_replace('/[^A-Za-z0-9_]/', '', $v);
    return $v !== '' ? $v : null;
}

/**
 * A member's website goes in a link other people press, so it's only ever a web
 * address: "example.com" gets its https://, and anything else is refused (false).
 */
function normalize_site($v) {
    $v = trim((string)$v);
    if ($v === '') return null;
    if (!preg_match('#^[a-z][a-z0-9+.-]*:#i', $v)) $v = 'https://' . ltrim($v, '/');
    return preg_match('#^https?://[^\s/]+\.[^\s"<>]+$#i', $v) && strlen($v) <= 255 ? $v : false;
}

/** At most $max of these an hour from one source. Uses the sign-in throttle's table. */
function auth_allow($conn, $ident, $max) {
    $q = $conn->prepare("SELECT COUNT(*) FROM `login_attempts` WHERE `ident` = ? AND `ts` > ?");
    $q->execute([$ident, time() - 3600]);
    if ((int)$q->fetchColumn() >= $max) return false;
    $conn->prepare("INSERT INTO `login_attempts` (`ident`, `ts`) VALUES (?, ?)")->execute([$ident, time()]);
    return true;
}

/**
 * Who has this address, or null if it's free. Someone who never followed their link
 * holds it only as long as the link works: after that it may not have been theirs,
 * so with $clear the account goes and the address is free again.
 */
function email_holder($conn, $email, $clear = false) {
    $q = $conn->prepare("SELECT `id`, `confirmed`, `active`, `sign_date` FROM `users` WHERE `email` = ? LIMIT 1");
    $q->execute([$email]);
    $has = $q->fetch(PDO::FETCH_ASSOC);
    if (!$has) return null;
    if ($has['confirmed'] !== null || $has['active'] || (int)$has['sign_date'] > time() - CTX_CONFIRM_FOR) return $has;
    if ($clear) foreach (['user_roles' => 'uid', 'saved_films' => 'uid', 'email_links' => 'uid', 'users' => 'id'] as $t => $c) $conn->prepare("DELETE FROM `$t` WHERE `$c` = ?")->execute([$has['id']]);
    return null;
}

$action = $_GET['action'] ?? '';

if ($action === 'update_lb') {
  // A single-field sibling to updateprof — that endpoint rewrites every
  // profile column at once, so posting just `lb` to it would blank out the
  // member's real name, phone, website and role. This one touches nothing
  // else, and like every other write here, whose row it touches comes from
  // the session, never from POST.
  header('Content-Type: application/json');
  if (!isset($_SESSION['username'])) { echo json_encode(['success' => false]); exit; }

  $uid_q = $conn->prepare("SELECT `id` FROM `users` WHERE `email` = :email");
  $uid_q->execute([':email' => $_SESSION['username']]);
  $uid = $uid_q->fetchColumn();
  if (!$uid) { echo json_encode(['success' => false]); exit; }

  $lb = normalize_lb($_POST['lb'] ?? '');
  $conn->prepare("UPDATE `users` SET `lb` = :lb WHERE `id` = :uid")->execute([':lb' => $lb, ':uid' => $uid]);
  echo json_encode(['success' => true, 'lb' => $lb]);
  exit;
}
else if ($action === 'check_email') {
  // Read-only and reveals nothing the signup form doesn't already disclose
  // via error 104 on submit — this just answers sooner, while typing.
  header('Content-Type: application/json');
  $email = trim((string)($_POST['email'] ?? ''));

  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['valid' => false]);
    exit;
  }

  echo json_encode(['valid' => true, 'available' => !email_holder($conn, $email)]);
  exit;
}
else if($action==='login') {
	$user = trim((string)($_POST['email'] ?? ''));
	$pass = (string)($_POST['pw'] ?? '');

  // Only the disguised /_admin/ login form (see _admin/_guard.php) sends
  // this — it wants both a failed attempt and a success to land back on
  // /_admin/ rather than away from it. Anything else keeps the old
  // hardcoded destinations below. Restricted to a same-site path so a
  // crafted redirect can't send a login through to another host.
  $redirect = $_POST['redirect'] ?? null;
  if ($redirect !== null && (!is_string($redirect) || $redirect === '' || $redirect[0] !== '/' || ($redirect[1] ?? '') === '/')) {
    $redirect = null;
  }
  if ($redirect !== null) $redirect = strtok($redirect, '?');

  // The popup asks for JSON, so a wrong password can be put right where it was typed.
  $say = function ($error) use ($redirect) {
    if (!empty($_POST['ajax'])) { header('Content-Type: application/json'); echo json_encode($error ? ['success' => false, 'error' => $error] : ['success' => true]); exit; }
    header('Location: ' . ($error ? ($redirect ?? '/dashboard/') . "?error=$error" : ($redirect ?? '/')));
    exit;
  };
  if (auth_throttled($conn)) $say('109');

  $sql1 = $conn->prepare("SELECT * FROM `users` WHERE `email` = :email LIMIT 1");
  $sql1->execute([':email' => $user]);
  $qUser = $sql1->fetch();

  // Guarded: an unknown email used to index into `false` and warn.
  $pwv = $qUser ? password_verify($pass, $qUser['password']) : false;

	if($user === "" || $pass === "" || $pwv === false) {
    auth_fail($conn);
    $say('100');
	}
	else {
    auth_clear($conn);
    // If PHP's default algorithm has moved on since this hash was written,
    // now is the only moment the plaintext is available to upgrade it.
    $hash = $qUser['password'];
    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
      $hash = password_hash($pass, PASSWORD_DEFAULT);
      $conn->prepare("UPDATE `users` SET `password` = :p WHERE `id` = :id")
           ->execute([':p' => $hash, ':id' => $qUser['id']]);
    }
    ctx_session_login($qUser['email'], $hash);

    $stmt = $conn->prepare("UPDATE `users` SET `last_date` = :last_date WHERE `email` = :email");
    $stmt->execute([':last_date' => time(), ':email' => $user]);

    $say(null);
	}
}
else if ($action === 'forgot') {
  // Says the same thing whether or not there's an account. The link is followed at /reset/.
  header('Content-Type: application/json');
  $no    = function ($say) { echo json_encode(['ok' => false, 'say' => $say]); exit; };
  $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
  if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $no('That email doesn’t look right.');
  if (!ctx_mail_ready() && !CTX_DEBUG) $no('We can’t send email just now. Try again later.');
  if (!auth_allow($conn, 'forgot:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 10) || !auth_allow($conn, 'forgot:' . mb_substr(mb_strtolower($email), 0, 150), 4)) $no('We’ve sent a few already. Check your spam folder, or try again in an hour.');
  $q = $conn->prepare("SELECT `id`, `email` FROM `users` WHERE `email` = ? LIMIT 1");
  $q->execute([$email]);
  $who = $q->fetch(PDO::FETCH_ASSOC);
  if ($who) ctx_send_reset($conn, $who);
  echo json_encode(['ok' => true, 'peek' => $who ? ctx_mail_peek($who['email']) : null]);
  exit;
}
else if($action==='signup') {
  // Anyone can. The account works straight away for looking around and saving films;
  // users.active waits for them to follow the link we email (mail.php).
  header('Content-Type: application/json');
  $no = function ($code) { echo json_encode(['success' => false, 'error' => $code]); exit; };

  $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
  $pass  = is_string($_POST['pw'] ?? null) ? $_POST['pw'] : '';
  if (($_POST['homepage'] ?? '') !== '') { echo json_encode(['success' => true]); exit; }      // a bot; let it think so
  if ($email === '' || $pass === '') $no('102');
  if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) $no('103');
  if (strlen($pass) < PW_MIN || strlen($pass) > PW_MAX) $no('110');
  if (email_holder($conn, $email, true)) $no('104');
  if (!auth_allow($conn, 'join:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 10)) $no('109');

  $hash = password_hash($pass, PASSWORD_DEFAULT);
  try {
    $conn->prepare("INSERT INTO `users` (email, password, active, sign_date, last_date) VALUES (?, ?, 0, ?, ?)")
         ->execute([$email, $hash, time(), time()]);
  } catch (PDOException $x) {
    if ($x->getCode() === '23000') $no('104');      // someone took it a moment ago
    throw $x;
  }
  $who = ['id' => (int)$conn->lastInsertId(), 'email' => $email];
  ctx_session_login($email, $hash);
  $_SESSION['mailed'] = ctx_send_confirm($conn, $who);      // false: the page offers to try again
  echo json_encode(['success' => true]);
  exit;
}
else if ($action === 'resend') {
  header('Content-Type: application/json');
  $q = $conn->prepare("SELECT `id`, `email` FROM `users` WHERE `email` = ? AND `confirmed` IS NULL");
  $q->execute([$_SESSION['username'] ?? '']);
  $who = $q->fetch(PDO::FETCH_ASSOC);
  if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$who) { echo json_encode(['ok' => false, 'say' => 'Your email is already confirmed. Reload the page.']); exit; }
  if (!auth_allow($conn, 'resend:' . $who['id'], 4)) { echo json_encode(['ok' => false, 'say' => 'We’ve sent a few already. Check your spam folder, or try again in an hour.']); exit; }
  $_SESSION['mailed'] = ctx_send_confirm($conn, $who);
  echo json_encode($_SESSION['mailed'] ? ['ok' => true, 'say' => 'Sent. Give it a minute, and check your spam folder.'] : ['ok' => false, 'say' => 'That didn’t send. Try again in a few minutes.']);
  exit;
}
else if ($action === 'updateprof' || $action === 'firstcontact') {
  // Who someone is: from the popup on their profile, or, the first time, from
  // v7/_gate.php, which asks for less. Whose row it is always comes from the session.
  // The email isn't changed here; a new one would need confirming first.
  $first = $action === 'firstcontact';
  $q = $conn->prepare("SELECT `id`, `active`, `lb`, `faves` FROM `users` WHERE `email` = ?");
  $q->execute([$_SESSION['username'] ?? '']);
  $who = $q->fetch(PDO::FETCH_ASSOC);
  if (!$who) { header('Location: /?error=100'); exit; }
  $uid  = (int)$who['id'];
  $back = $first ? '/?' : '/users/profile.php?id=' . $uid . '&edit=1&';

  $text  = fn($k, $max) => is_string($_POST[$k] ?? null) && mb_check_encoding($_POST[$k], 'UTF-8') ? mb_substr(trim(preg_replace('/[\p{C}\s]+/u', ' ', $_POST[$k])), 0, $max) : '';
  $name  = $text('uname', 80);
  $site  = normalize_site($text('website', 255));
  $picks = array_values(array_diff(array_filter((array)($_POST['roles'] ?? []), 'is_string'), ['0', '']));
  if ($name === '' || !$picks) { header("Location: {$back}error=106"); exit; }
  if ($site === false)         { header("Location: {$back}error=111"); exit; }

  $set = ['name' => $name, 'phone' => $text('phone', 50) ?: null, 'website' => $site, 'lb' => normalize_lb($_POST['lb'] ?? '')];
  if (!$first) $set += ['bio' => $text('bio', 300) ?: null, 'show_contact' => empty($_POST['show_contact']) ? 0 : 1, 'show_saved' => empty($_POST['show_saved']) ? 0 : 1];
  $missed = false;
  if (!$first && isset($_POST['faves_sent'])) {
    $showing = lb_with_faves($who, lb_saved($who['lb'])[0])['favorites'];
    [$faves, $missed] = lb_take_faves((array)($_POST['faves'] ?? []), $showing);
    if ($faves !== $showing) $set['faves'] = json_encode($faves, JSON_UNESCAPED_UNICODE);
  }
  $conn->prepare('UPDATE `users` SET ' . implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($set))) . ' WHERE `id` = ?')->execute([...array_values($set), $uid]);
  ctx_save_user_roles($conn, $uid, $picks);

  if ($missed) { header("Location: {$back}error=112"); exit; }
  header('Location: ' . ($first ? ($who['active'] ? '/' : '/?welcome=1') : '/users/profile.php?id=' . $uid));
  exit;
}
else if($action==='logout') {
	$_SESSION = [];
	if (ini_get('session.use_cookies')) {
		$p = session_get_cookie_params();
		setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
	}
	session_destroy();
	?>
  <script type="text/javascript" language="javascript">
    window.location="../dashboard"
  </script>
  <?php
}
?>
