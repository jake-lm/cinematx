# Cinema Texas — Project Notes

## What This Is
A PHP/MySQL website for a pseudo-cinema streaming experience. Users visit theatre pages (`/th1`, etc.) and watch films synced to a universal showtime schedule. Includes a member directory, admin panel, and header with sign-in.

---

## Compile Pipeline
**Always run after editing `v7.scss`:**
```
sass css/v7.scss css/v7.css --no-source-map
```
No cache buster to bump — `_head.php` appends `?v=<filemtime>` automatically.

`css/sass.scss` is the **old** stylesheet. Nothing loads it any more; the v7
conversion is complete. Don't edit it.

---

## Key Files

| File | Purpose |
|------|---------|
| `css/v7.scss` | Master stylesheet — edit this, never `v7.css` |
| `js/v7.js` | All front-end behaviour, vanilla, no jQuery |
| `v7/_lib.php` | Bootstrap: `ctx_e()`, `ctx_me()`, `ctx_state()`, `ctx_theatre()`, `ctx_journal()`, `ctx_members()` |
| `v7/_head.php` `_chrome.php` `_foot.php` | The shell — set `$ctx_title`, `$ctx_scroll`, `$ctx_video`, `$ctx_overlay`, `$ctx_shell`, `$ctx_meta`, `$ctx_scripts` before including |
| `v7/_screening.php` | Shared body of `/th1/` and `/th2/`; they set `$ctx_screen` and include it |
| `v7/screenings.php` | Title cleaning, series parsing, `ctx_bits()`, `ctx_hover()` |
| `list/tmdb.php` | TMDB lookup — poster, year, runtime, plot, genres, director, Wikipedia link. Versioned cache (`TMDB_CACHE_V`). `tmdb_best()` prefers an exact normalised title match over TMDB's relevance order |
| `list/calendar.php` `list/showings.php` `list/saved.php` | Add to calendar (one showing, by `ctx_show_id()`), every film with its showings, and a member's saved films. Films are recognised by `ctx_film_key()`; `initSaved()` applies the same rules |
| `list/wide.php` `list/classes.php` | Alamo's new releases for Now Playing, and classes around town. Both fetched by the cache warmer |
| `mail.php` `confirm/` | Sending email over SMTP, and the link that confirms a new member. No mail settings on a `CTX_DEBUG` machine: messages go to `data/outbox/` |
| `v7/_ticket.php` `reset/` | The ticket on every sign-in and sign-up step, and setting a new password from an emailed link (`ctx_send_reset()` in `mail.php`). A changed password signs out every other device (`ctx_session_check()`) |
| `v7/_menu.php` | The phone menu, the last of the five tabs along the bottom. `$ctx_tabs` in `_chrome.php` picks the other four; everything else goes in here |
| `bin/share-picture.php` | Link previews: the tags are `ctx_share_tags()` in `v7/_lib.php` (a page sets `$ctx_share`), and the picture is the front page at `/?picture=1`, photographed by Chrome. Never put a member's name in them |
| `v7/_email.php` `assets/mail/` | What our emails look like: the ticket as tables, with two pictures packed inside. `mail.php` holds the words and the sending |
| `users/profile.php` `v7/_edit.php` | A member's profile, and the popup that edits it (saved by `updateprof` in `dashboard/signup.php`) |
| `v7/member_films.php` `dashboard/films.php` | Films members made; an admin picks one for the front page at `/_admin/member_films.php` |
| `jobs/index.php` `v7/jobs.php` `dashboard/jobs.php` | The job board: anyone reads, members post and see how to reply. `jobs.active` as in `events`, 4 taken down by its poster; approved at `/_admin/events.php` |
| `events/submit.php` | Takes everything visitors send: screenings, classes (`kind=class`) and messages (`kind=message`) |
| `list/cache.php` | `ctx_cached_scrape()` — TTL, locking, stale-beats-empty |
| `bin/warm-cache.php` | Cron entry point. CLI only |
| `_admin/_guard.php` | Admin auth + CSRF. Included first by every `_admin/` file |
| `motw/stream.php` | Video streaming with HTTP range support (206) for seeking |
| `database.php` | PDO connection, timezone, and the central error policy |

`index.php` is a three-line shim to `v7/index.php`. The `v7/` partials will be
flattened into the project root eventually.

---

## Design System (v7)
Tokens live at the top of `v7.scss`. Paper is the base set; dark is an override
under `:root[data-theme="dark"]`. Visitors get **dark by default** (since
2026-12-30, set on `<html>` in `_head.php`) unless they've picked light.

- **Paper:** `--bg #F4F1EB`, `--surface #FBF9F5`
- **Accent red:** `--red #922E32` (unchanged from v1 — it is sacred)
- **Theatre:** `--dark #14120F`, `--dark-ink #F2EEE5`, `--dark-red #C4494E`.
  These are **fixed and never flip with the theme** — a screening room is dark
  in both. `.app--screening` remaps the whole shell onto them.
- **Fonts:** Hanken Grotesk for everything, longer text included (`--f-read`). Instagram renders still use Fraunces / Instrument Sans from `assets/fonts/`

The design brief, and what each of v1–v7 taught, is in **DESIGN.md**. The core
finding: claustrophobia came from simultaneous competing claims on attention,
not from tight spacing. Hierarchy is the fix — one loud element, everything
else compact and muted.

---

## Theatre Sync (`startSync()` in `js/v7.js`)
Reads `window.CTX_SHOWTIME`, `CTX_DUR`, `CTX_FILE`, injected by `_head.php`
when `$ctx_video` is set. One implementation drives both the front-page overlay
and the standalone `/th1/` `/th2/` pages.

1. `player.preload('auto')` — **required.** The markup says `preload="none"` so
   the homepage doesn't pull a 250MB film just for having the card on screen,
   but then the browser fetches nothing and `loadedmetadata` never fires.
2. Set source to `/motw/stream.php?f=<filename>` (range handler, needed to seek)
3. `diff = now - showtime`; return if pre-show or past the end
4. `muted(true)` → `currentTime(diff)` → wait for `seeked` → `play()`
5. On muted autoplay, inject an unmute nudge
6. Every 3s, correct drift over 2s; snap back on any scrub

**Why `stream.php` exists:** PHP's dev server returns `200 OK` for range
requests instead of `206 Partial Content`, which blocks seeking.

---

## Database Tables (relevant)
- `showtimes` — `id`, `f_id`, `showtime` (unix), `endtime`, `theatre`
- `films` — `id`, `title`, `director`, `dur` (seconds), `filename`, `poster`, `wiki`, `program`, `active`, `motw` (dead)
- `notes` — `f_id`, `note`, `stamp`
- `events` — submitted screenings, by members or anyone (`uid` 0 = not signed in): `title`, `poster`, `screentime`, `location`, `address`, `active` (0 draft, 1 live, 2 waiting for approval, 3 not approved; everyone's go live only through `_admin/event_review.php`, except admins' own).
- `saved_films` — `uid`, `k` (IMDb id or `t:` title), `title`, `ends`, `back`. Private to the member. Visitors' stay in localStorage (`ctx-films`) and move here when they sign in
- `classes` — sent-in classes; `active` as in `events`. `messages` — the form in About, read at `/_admin/messages.php`; `done` 1 once dealt with
- `users` — `admin` gates `/_admin/`; `active` is 1 for members everyone can see. `confirmed` is when they followed our link: null and inactive means they haven't yet, set and inactive means an admin turned them off. `show_contact`, `show_saved` are their own choices, off to start. `faves` is the four favorite films they picked, as JSON; null means never picked, and any saved from Letterboxd stand in (it blocks reading profile pages now; its feed still works)
- `email_links` — confirming links, hashed. `member_films` — `picked` is when it went on the front page, `active` 0 hidden by an admin
- `posts` — `active` as in `events`: a member's writing waits at 2

Showtimes are Unix time, `America/Chicago`.

---

## Deferred Ideas
- **Theatre curtain animation** — on hover over `.motw .banner`, two curtain divs (`.curtain-l`, `.curtain-r`) drop from `top: -100%` to `top: 0` in deep red gradient, followed by the overlay fading in. Pure CSS. Was prototyped and reverted — revisit when ready.

---

## Security posture (as of 2026-07-27)
Done, don't re-open:
- `/_admin/` is gated by `_admin/_guard.php` — session + `users.admin` flag, 404 on denial, CSRF token on every write.
- Error display is centralised in `database.php` behind `CTX_DEBUG` (config.php). **Never set it true on a public host.** Errors always log.
- `dashboard/signup.php` is parameterised; uid always comes from the session, never POST.
- `function.php` reduced to `addto`/`removefrom`; the injectable search/paging branches and `entries.php` are gone.
- `motw/stream.php` and `_admin/delete.php` use `basename()` before touching the filesystem.

## Deploying
See **DEPLOY.md**. The two steps that matter most and are easiest to skip:
`AllowOverride All` (or `.htaccess` is ignored silently, including the deny
rules) and running `php bin/warm-cache.php` once before announcing the site.

## Active TODOs
- [ ] **Social icons (Discord/Instagram)** — added to `header.php` as FA icons in `.menu .social`, visible fix attempted (color added to `.social a`) but user still couldn't see them — may need further investigation
- [ ] **Firefox admin scroll fix** — deferred
- [ ] **Mobile `/th1` optimization** — deferred
- [ ] **Discord/Instagram real URLs** — social icon hrefs are currently `#`
- [ ] **Retire `script.js` / `script-jlm.js`** — nothing loads them any more; the v7 conversion is complete and `startSync()` in `v7.js` supersedes `theatre_1()`. Safe to delete once you're happy.
- [ ] **Rewrite `dashboard.js` / `quick-create.js`** in vanilla — ~1,200 lines of jQuery, the last of the old front-end.
- [ ] **Drop `films.motw`** — dead column, still written as 0 on upload.

---

## Conventions
- PHP sessions for auth: `$_SESSION['username']`
- Error param: `$_GET['error'] ?? null` pattern used in `index.php`
- Video files live in `/motw/` directory alongside `stream.php`
- Poster images: `/motw/<poster>.png`
