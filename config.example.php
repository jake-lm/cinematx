<?php
define('DB_HOST', '127.0.0.1');
define('DB_USER', 'your_db_user');
define('DB_PASS', 'your_db_password');
define('DB_NAME', 'jlmnet');
define('TMDB_API_KEY', 'your_tmdb_api_key');

// Instagram Graph API — daily "Today in Austin" post (bin/post-instagram.php).
// Leave IG_ACCESS_TOKEN blank to skip posting; --dry-run works without any of
// these set. META_APP_ID/SECRET are only needed for bin/refresh-ig-token.php.
define('IG_ACCESS_TOKEN', '');
define('IG_BUSINESS_ACCOUNT_ID', '');
define('META_APP_ID', '');
define('META_APP_SECRET', '');

// Show PHP errors in the browser. Leave false on any public server — errors
// are always written to the log either way.
define('CTX_DEBUG', false);

// Canonical public origin, used for share links and Open Graph tags. No
// trailing slash.
define('CTX_SITE_URL', 'https://cinematx.net');

// Sending email, which is how a new member confirms their address and anyone gets a
// new password (mail.php). We use Resend: host smtp.resend.com, port 2587 (the server's
// host blocks 587 and 465), the user is the word resend, the pass is an API key that can
// only send, and MAIL_FROM is an address at the domain verified there. Leave blank and,
// on a CTX_DEBUG machine, messages are written to data/outbox/ instead; anywhere else
// nobody can finish signing up.
define('MAIL_HOST', '');
define('MAIL_PORT', 587);
define('MAIL_USER', '');
define('MAIL_PASS', '');
define('MAIL_FROM', '');      // blank: the same as MAIL_USER
define('MAIL_REPLY', '');     // where answers go; blank: to MAIL_FROM
