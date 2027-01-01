# Deploying Cinema Texas

Written for a first deploy onto a fresh server with a fresh database.
Everything here has an order for a reason — the last two steps are what stop
the first visitor having a bad time.

---

## 0. Server requirements

| | |
|---|---|
| PHP | **7.4 minimum** (arrow functions). Developed against 8.4. |
| Extensions | `pdo_mysql`, `curl`, `mbstring`, `fileinfo` |
| MySQL | 5.7+ |
| Apache | `mod_rewrite`, and `AllowOverride All` on the web root, or `.htaccess` is ignored **silently** |

`AllowOverride` is the one that fails quietly. If it's off you get no pretty
post URLs *and* none of the deny rules — `.git` included. Check it explicitly.

Upload limits govern the film uploader. The default `upload_max_filesize` of
2M will reject every film:

```ini
upload_max_filesize = 512M
post_max_size       = 512M
max_execution_time  = 600
```

`session.gc_maxlifetime` is the other one that bites, and it's set once per
server rather than per-request, so it can't be fixed from application code.
PHP's stock default is 1440 seconds (24 minutes), and most distros (Debian
included) run a separate timer that deletes any session file untouched that
long — `session_boot.php` issues a 24-hour cookie, but the underlying session
file gets deleted out from under it after 24 idle minutes unless this is
raised to match:

```ini
session.gc_maxlifetime = 90000
```

Raise it in the SAPI's own `php.ini` (e.g. `/etc/php/*/apache2/php.ini`, not
the `cli` one) and reload the web server.

---

## 1. Files

Deploy the working tree. Do **not** deploy `.git` if you can avoid it — if you
deploy by cloning, confirm `https://yourdomain/.git/config` returns 404 before
going further.

Writable by the web server — set them **all** at once rather than listing
directories by hand, because the list is longer than it looks:

```bash
chown -R root:www-data motw uploads list data
find uploads -type d -exec chmod 775 {} \;
chmod 775 motw list data data/visits
```

```
motw/                 uploaded films and posters
uploads/posts/        images attached to journal posts
uploads/profiles/     member photos
uploads/events/       event posters
list/                 scrape caches are written here
data/                 visitor counts and the hashing salt
```

Two that bite:

`uploads/posts/` and `uploads/profiles/` contain tracked files, so a checkout
creates them at 755 — readable but **not** group-writable. Every image upload
then fails with a bare "image upload failed" and nothing in the Apache error
log, because the handler catches `move_uploaded_file` returning false and
answers with JSON. Chmod the whole tree, not the directories you remember.

`list/` is the other one. If it isn't writable, every page request re-scrapes
because the cache can never be saved, and The List becomes extremely slow
rather than visibly broken.

---

## 2. Config

`config.php` is gitignored and must be created by hand:

```bash
cp config.example.php config.php
```

Fill in the database credentials and `TMDB_API_KEY`. `IG_ACCESS_TOKEN`,
`IG_BUSINESS_ACCOUNT_ID`, `META_APP_ID`, and `META_APP_SECRET` are for the
daily Instagram post (step 6) — leave them blank until that's set up;
`bin/post-instagram.php --dry-run` works without them. And leave:

```php
define('CTX_DEBUG', false);
```

**Never true on a public host.** It's what decides whether PHP errors — SQL,
absolute paths, stack traces — are printed to visitors. Errors are written to
the PHP error log either way.

**Email.** New members confirm their address by a link we send, so fill in `MAIL_HOST`, `MAIL_PORT`, `MAIL_USER` and
`MAIL_PASS` (the notes are in `config.example.php`). Without them nobody new can finish signing up. Sign up once with
an address of your own to check it arrives, and isn't in spam. `uploads/` must be writable by www-data: it holds
`films/`, `profiles/`, `banners/` and `events/`.

---

## 3. Database

Run `php bin/setup-classes.php` and `php bin/setup-messages.php` once: they make the tables for classes people
send in and for the form in About, which can't save anything without them.

Run `php bin/setup-members.php` and `php bin/setup-member-films.php` once, **before the new code goes live**: every
sign-in reads the columns the first one adds. Everyone already a member counts as confirmed. The second makes the
table for films members add to their profiles.

Run `php bin/setup-jobs.php` once: it makes the job board's table. Don't run `bin/sample-jobs.php` there (it refuses).

Run `php bin/setup-saved.php` once: it makes the table members' saved films are
kept in. Until then everyone's stay in their own browser.

Import the schema, then create your account through the normal sign-up flow at
`/#join` rather than by hand, so the password is hashed the way the login
expects.

Then grant yourself admin — there is no UI for this, deliberately:

```sql
UPDATE users SET admin = 1 WHERE email = 'you@example.com';
```

`users.admin` is what `/_admin` gates on. Without it the panel 404s for
everyone, including you.

---

## 4. Cron

```cron
*/30 * * * * /usr/bin/php /var/www/cinematx/bin/warm-cache.php >> /var/log/cinematx-warm.log 2>&1
```

The picture in link previews is a photo of the front page (`bin/share-picture.php`).
To retake it each morning the server needs `chrome-headless-shell` in `/opt/`, and a
line in **www-data's** crontab, never root's (11:00 UTC is 5am in winter, 6am in summer):

```cron
0 11 * * * /usr/bin/php /var/www/cinematx/bin/share-picture.php >> /var/www/cinematx/data/share-picture.log 2>&1
```

Installed 2027-01-01, with the four packages it lacked (`libatk1.0-0 libatspi2.0-0
libatk-bridge2.0-0 libxdamage1`). It doesn't update itself: fetch a new one from
Chrome for Testing now and then.

Without it, previews use `img/share/front-page.jpg`.

Without this the caches refill lazily, and whichever visitor happens to arrive
after a TTL expires waits on three venue scrapes plus a TMDB lookup for every
unfamiliar title.

The log is worth reading occasionally. A venue whose page structure changes
scrapes to zero results and fails silently — The List simply stops mentioning
them — so the warmer prints a warning when a venue yields nothing.

---

## 5b. Instagram (optional)

Once `IG_ACCESS_TOKEN` and `IG_BUSINESS_ACCOUNT_ID` are filled in:

```cron
0 9 * * *  /usr/bin/php /var/www/cinematx/bin/post-instagram.php    >> /var/log/cinematx-ig.log 2>&1
0 3 1 * *  /usr/bin/php /var/www/cinematx/bin/refresh-ig-token.php  >> /var/log/cinematx-ig.log 2>&1
```

The first posts today's Austin screenings every morning. The second refreshes
the long-lived token monthly — it expires after ~60 days, and without this the
first cron job just starts failing silently two months in. It rewrites
`IG_ACCESS_TOKEN` in `config.php` in place, so `config.php` needs to stay
writable by whichever user cron runs as.

Run `php bin/post-instagram.php --dry-run` first — it writes the card to
`uploads/social/` and prints the caption without posting anything, so you can
check the render before it goes live.

---

## 5. Warm the cache before announcing the site

```bash
php bin/warm-cache.php
```

On a fresh deploy every cache is cold. Without this, the first visitor pays for
the entire listing — roughly a hundred HTTP round-trips — before a single byte
renders. It takes a few seconds from the command line and it is the difference
between the site feeling instant and feeling broken.

Expect output like:

```
warm: 36 screenings in 1.5s
      Austin Film Society      24
      Paramount Theatre         7
      Hyperreal Film Club       5
      poster                   36/36
      year                     36/36
      runtime                  36/36
      wiki                     32/36
```

Not every film has an English Wikipedia article, so `wiki` is expected to be
short of the total. `poster` and `year` well below the total means TMDB is
rejecting the key.

---

## 6. Verify before announcing

```bash
curl -o /dev/null -w '%{http_code}\n' https://yourdomain/_admin/     # 404
curl -o /dev/null -w '%{http_code}\n' https://yourdomain/.git/config # 404
curl -s https://yourdomain/ | grep -c 'Warning\|Fatal error'         # 0
```

- `/_admin/` must 404 while logged out, and while logged in as a non-admin.
- Sign in, confirm `/_admin/` loads, and schedule one showtime.
- Load `/th1` and confirm playback starts and is in sync.
- Hover a row on `/list` and confirm the preview card appears.

---

## Known, deliberate

- **`films.motw` is dead.** Nothing reads it. It's still written as `0` on
  upload and can be dropped when the schema is next touched.
- **`dashboard.js` and `quick-create.js`** are still jQuery, ~1,200 lines. They
  work; they're the last of the old front-end.
