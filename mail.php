<?php
// ═══════════════════════════════════════════════════════════════════════════
//  Sending email. Any mail service will do: it needs the SMTP details in
//  config.php (MAIL_HOST, MAIL_PORT, MAIL_USER, MAIL_PASS, MAIL_FROM).
//
//  With none set, a CTX_DEBUG machine writes each message to data/outbox/
//  instead, and the page that would say "check your email" links to it.
// ═══════════════════════════════════════════════════════════════════════════

if (!defined('CTX_SITE_URL')) define('CTX_SITE_URL', 'https://cinematx.net');

function ctx_mail_ready() { return defined('MAIL_HOST') && MAIL_HOST !== '' && defined('MAIL_PASS') && MAIL_PASS !== ''; }

/** Sends plain text. True if the mail service took it. */
function ctx_mail($to, $subject, $text) {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n<>]/', $to . $subject)) return false;
    if (!ctx_mail_ready()) {
        if (!defined('CTX_DEBUG') || !CTX_DEBUG) { error_log('Mail: nothing is set up to send it (MAIL_HOST in config.php).'); return false; }
        $dir = __DIR__ . '/data/outbox';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        return @file_put_contents($dir . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.txt', "To: $to\nSubject: $subject\n\n$text\n") !== false;
    }
    $from = defined('MAIL_FROM') && MAIL_FROM !== '' ? MAIL_FROM : MAIL_USER;
    $host = parse_url(CTX_SITE_URL, PHP_URL_HOST) ?: 'localhost';
    $back = defined('MAIL_REPLY') && MAIL_REPLY !== '' ? 'Reply-To: <' . MAIL_REPLY . ">\r\n" : '';
    $body = "From: Cinema Texas <$from>\r\n{$back}To: <$to>\r\nSubject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n"
          . 'Date: ' . date('r') . "\r\nMessage-ID: <" . bin2hex(random_bytes(12)) . "@$host>\r\n"
          . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
          . chunk_split(base64_encode(str_replace("\n", "\r\n", $text)));
    $port = defined('MAIL_PORT') ? (int)MAIL_PORT : 587;
    $s    = null;
    try {
        $s = @stream_socket_client(($port === 465 ? 'ssl://' : 'tcp://') . MAIL_HOST . ":$port", $no, $why, 10);
        if (!$s) throw new RuntimeException("can't reach " . MAIL_HOST . ": $why");
        stream_set_timeout($s, 15);
        // Says one line and checks the answer starts with the number it should. Never logs what was said.
        $say = function ($line, $want, $step) use ($s) {
            if ($line !== null) fwrite($s, $line . "\r\n");
            do { $got = fgets($s, 1024); } while ($got !== false && isset($got[3]) && $got[3] === '-');
            if ($got === false || strpos($got, (string)$want) !== 0) throw new RuntimeException("$step: " . trim((string)$got));
        };
        $say(null, 220, 'hello');
        $say("EHLO $host", 250, 'hello');
        if ($port !== 465) {
            $say('STARTTLS', 220, 'encryption');
            if (!stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new RuntimeException('encryption failed');
            $say("EHLO $host", 250, 'hello');
        }
        $say('AUTH LOGIN', 334, 'sign in');
        $say(base64_encode(MAIL_USER), 334, 'sign in');
        $say(base64_encode(MAIL_PASS), 235, 'sign in');
        $say("MAIL FROM:<$from>", 250, 'from');
        $say("RCPT TO:<$to>", 25, 'to');
        $say('DATA', 354, 'message');
        $say($body . "\r\n.", 250, 'message');
        fwrite($s, "QUIT\r\n");
        fclose($s);
        return true;
    } catch (RuntimeException $x) {
        error_log('Mail: ' . $x->getMessage());
        if ($s) fclose($s);
        return false;
    }
}

/** On a CTX_DEBUG machine with no mail service, the link in the newest message to $to. */
function ctx_mail_peek($to) {
    if (ctx_mail_ready() || !defined('CTX_DEBUG') || !CTX_DEBUG) return null;
    foreach (array_reverse(glob(__DIR__ . '/data/outbox/*.txt') ?: []) as $f) {
        $m = (string)file_get_contents($f);
        if (strpos($m, "To: $to\n") === 0) return preg_match('#https?://\S+#', $m, $u) ? $u[0] : null;
    }
    return null;
}

// ── Confirming an address ──────────────────────────────────────────────────
// A new account can look around and save films. The members' parts open once it has
// followed this link (users.confirmed, which also turns on users.active).

const CTX_CONFIRM_FOR = 172800;      // two days

/** A new link's secret part, kept only as a hash. It replaces any they had. */
function ctx_mail_link($conn, $uid, callable $hash, $for) {
    $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
    $conn->prepare("DELETE FROM `email_links` WHERE uid = ? OR expires < ?")->execute([$uid, time()]);
    $conn->prepare("INSERT INTO `email_links` (hash, uid, expires) VALUES (?, ?, ?)")->execute([$hash($token), $uid, time() + $for]);
    return $token;
}

/** Never from the request's Host, which a stranger can set, except on a CTX_DEBUG machine with no mail. */
function ctx_mail_site() {
    return !ctx_mail_ready() && defined('CTX_DEBUG') && CTX_DEBUG ? 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost:8080') : rtrim(CTX_SITE_URL, '/');
}

/** Emails a member their link. Any sent before it stop working. */
function ctx_send_confirm($conn, array $who) {
    $token = ctx_mail_link($conn, $who['id'], fn($t) => hash('sha256', $t), CTX_CONFIRM_FOR);
    $site  = ctx_mail_site();
    return ctx_mail($who['email'], 'Confirm your email for Cinema Texas',
        "Welcome to Cinema Texas.\n\nFollow this link to confirm it's you and finish signing up:\n\n$site/confirm/?t=$token\n\n"
      . "It works for two days. If you didn't sign up, ignore this and nothing will happen.\n\nCinema Texas\nFilm culture in Austin\n");
}

/** Whose link this is: their row in `users`, or null if it's no good any more. */
function ctx_confirm_for($conn, $token) {
    if (!is_string($token) || $token === '' || strlen($token) > 100) return null;
    $q = $conn->prepare("SELECT u.* FROM `email_links` l JOIN `users` u ON u.id = l.uid WHERE l.hash = ? AND l.expires > ? AND u.confirmed IS NULL");
    $q->execute([hash('sha256', $token), time()]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

function ctx_confirm($conn, $uid) {
    $conn->prepare("UPDATE `users` SET confirmed = ?, active = 1 WHERE id = ? AND confirmed IS NULL")->execute([time(), $uid]);
    $conn->prepare("DELETE FROM `email_links` WHERE uid = ?")->execute([$uid]);
}

// ── A forgotten password ───────────────────────────────────────────────────
// Kept in the same table, but hashed differently, so neither kind of link does the other's job.

const CTX_RESET_FOR = 3600;      // an hour

function ctx_reset_hash($token) { return hash_hmac('sha256', $token, 'reset'); }

/** Emails a member a link to /reset/. Any sent before it stop working. */
function ctx_send_reset($conn, array $who) {
    $token = ctx_mail_link($conn, $who['id'], 'ctx_reset_hash', CTX_RESET_FOR);
    return ctx_mail($who['email'], 'Set a new password for Cinema Texas',
        "Follow this link to pick a new password:\n\n" . ctx_mail_site() . "/reset/?t=$token\n\n"
      . "It works once, for an hour. If you didn't ask for it, ignore this and your password stays as it is.\n\nCinema Texas\nFilm culture in Austin\n");
}

/** Whose link this is, or null if it's no good any more. */
function ctx_reset_for($conn, $token) {
    if (!is_string($token) || $token === '' || strlen($token) > 100) return null;
    $q = $conn->prepare("SELECT u.* FROM `email_links` l JOIN `users` u ON u.id = l.uid WHERE l.hash = ? AND l.expires > ?");
    $q->execute([ctx_reset_hash($token), time()]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}
