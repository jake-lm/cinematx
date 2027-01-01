# Cinema Texas — Design Brief & Accumulated Learnings

Living document. Current as of **v7**.
(`REDESIGN.md` is the v2-era analysis — superseded, kept for history.)

---

## Where we are

| | Branch | URL | Verdict |
|---|---|---|---|
| v1 | `legacy-ui`, tag `v1-ui` | — | The original. Retired from `/` at Phase 1. |
| v2 | `redesign-v2` | `/redesign/` | Too conservative — "a very small step" |
| v3 | `redesign-v3` | `/v3/` | Brutalist. **Claustrophobic** |
| v4 | `redesign-v4` | `/v4/` | Contained journal. "Prebuilt WordPress site" |
| v5 | `redesign-v5` | `/v5/` | Broadsheet, one viewport. **Claustrophobic again** |
| v6 | `redesign-v6` | `/v6/` | Modern app. Hierarchy solved |
| v7 | `redesign-v7` | **`/`** | **The List leads.** Poster grid, view modes. Live at the root. |

Every version is preserved. v1 ran at `/` until Phase 1 of the conversion; it
lives on at tag `v1-ui`, branch `legacy-ui`, and in the 2026-07-26 archive.

---

## The core diagnosis

**Claustrophobia is not a spacing problem. It is simultaneous competing claims
on attention.**

This took three attempts to get right. The evidence:

- v3 and v5 both went edge-to-edge with every element at equal visual weight.
  Five things all asking to be read at once.
- v4 did not trigger it — not because it had more air, but because it only
  asked for attention in one place at a time.

Spacing elements further apart does not fix it. It spreads the shouting.

**The fix is hierarchy.** One loud thing, everything else small, muted and
subordinate. Peripheral presence is not competing presence.

This is also why **modern app** is the right register and **newspaper** is the
wrong one. A front page deliberately gives many items competing weight — that
is what a front page *is*. An app deliberately does not.

### The measurable version

In v6: lead headline **34px**, base **13px**. That ~2.6× gap is what does the
work. Because the parts are small, real empty space is left over — and that
leftover space is what actually kills the overwhelm.

### What v1 already had right

The original site solved this. Quiet narrow left nav, quiet theatre rail
pinned to the edge, content in the middle. Chrome recessive, one thing focal.
v3–v5 promoted everything to focal and threw that away. v6 returns to it.

---

## Comfort and atmosphere

These are **two different problems** and were being treated as one.

**Comfort is subtractive** — removing friction. No overwhelm, no hunting,
predictable, legible, forgiving. Every version since v3 has been fighting this
battle; v6 largely won it.

**Atmosphere is additive** — putting presence in. Signs of life, ritual,
warmth, a sense of *somewhere* rather than *something*. Barely started.

The goal is a place people visit daily and stay in — not only for the
information, but for the feeling of being there.

### The governing principle

> **Comfort in the mechanics. Personality in the atmosphere.**
> Never make something harder to use in order to seem distinctive.

This resolves the apparent conflict between "don't look generic" (the v4 note)
and "be comfortable" (this one). Screen Slate resolves it the wrong way — it
buys uniqueness with friction, and reads as clunky and confusing as a result.
Get distinctiveness from what the site *is*, not from an unusual interface.

### Atmosphere assets already owned

- **The synced screening.** Everyone watching the same thing at the same time
  is a real daily ritual and a reason to be here *now*. No listings site can
  copy it. Currently under-used — a small card.
- **The programmer's note.** `notes.note` + `films.program` — a named human
  saying why tonight's film is on. The warmest content in the database.
  **v6 dropped it entirely**; v4 and v5 showed it. Restore it.
- **The multilingual welcome.** Pure warmth, zero function. Protect it.
- **The room.** Statuses are the beginning of a presence layer.

### Missing

- **Presence.** Nobody can tell anyone else is here. No "3 in the theatre",
  no sense of live company.
- **Return reward.** Nothing is meaningfully different because you came back.
- **Ritual beyond the showtime.** The showtime is the anchor; nothing else
  gives a reason to arrive at a particular moment.

---

## Locked decisions

Settled across sessions. Do not relitigate without a reason.

**Identity**
- Accent is **`#922E32`**, reclaimed after being given freedom to drop it.
  On dark it needs a lifted variant (`--red-hi`) for legible text.
- **Dark is the default, for now; paper is a real option.** (Changed
  2026-12-30, with the landing's projector light. v7 had shipped with paper
  first.) A visitor's own choice wins, except
  that choices saved before the change were cleared once.
- **Hanken Grotesk for everything.** (2026-12-30, replacing Fraunces and
  Instrument Sans; longer text too since 2027-01-01, when the serif, Newsreader,
  was turned down as not modern.) The type should be simple. The landing's name is in capitals. Fraunces was
  never liked, and Bevan was tried for the name and rejected as too stylized and
  too heavy.
- The **theatre is always dark**, in both modes, on tokens that never flip.
- The **multilingual welcome** stays. Ten languages, ten-second cadence.
  It is the one piece of interface that simply has personality.
- **"Cinema Texas" gets emphasis** — but through scale and letterform, held at
  a muted tone. Presence without contrast. Never absent from the screen.

**Structure**
- **A top bar, no left rail** (2026-12-30; admin keeps its collapsible rail). Three links didn't earn a strip of
  every page. The links are places on the front page (Tonight, On Film, News, Community, Resources, Classes, Now Playing, About), lit
  as you pass them, and The List, which is a page. Phones have them along the foot of the screen, in a strip that
  swipes and follows along, with The List second so it's always in sight. A section that isn't on the page has no link. Members' own pages are in a menu
  under their name. **About** is the end of the front page (`v7/_about.php`), as big as the name at the top;
  `/about/` leads there. It ends the page in the hero's projector light, mirrored (`.beam--end`).
- **The hero's three posters** (`ctx_next_up()`): the next film to start is in front. The two behind are the next at other
  theatres that day; with too few theatres, whatever's soonest.
- **Submit a screening** and **Sign up** sit with the hero's other buttons. Submitting is open to
  anyone, in a popup like the map's (`v7/_submit.php`, `events/submit.php`). An admin approves each one first.
- **One press saves a film**, no account needed (`ctx_keep()`, `v7/_saved.php`). The film, not a showing: it stays
  as a library after its run and says "Playing again" if it returns. Only "Add to calendar" asks which showing. A
  member's are kept with their account and seen only by them; anyone else's stay in their browser until they sign in.
- **In the News is Austin and Texas only** (`list/feeds.php`, `v7/_news.php`): three stories from Austin, three from
  around Texas. National film coverage is dropped even when a Texas site runs it; Hyperreal always gets a place.
  Each is one picture with the site's own logo top left (`img/news/`), the headline and writer over the foot, and
  two lines of summary on hover. No picture, no story, and never two of the six from one publication
  (CultureMap's city editions count as one). On desktop the whole section is inset a further 12% each side, narrower
  than its neighbours on purpose, and that space only holds two newspaper columns (`.wire`), all links: "More
  headlines" (the other recent stories) and "One night only" (films showing once in the next week and not again).
  They roll slowly and hold still under the pointer; up to 1180px they're two short lists underneath. On phones it's
  one large and two slim, stacked: swiping hid two of every three.
- **On Film** (`v7/_prints.php`, `ctx_on_film()`): what's showing on real 16, 35 or 70mm, the gauge the biggest thing on
  each. Only when the theatre bills it that way; a description that mentions a print doesn't count, since the print
  may be what was scanned. Gone when nothing is. `/list/?print=1` is the same thing in full.
- **Now Playing** (`v7/_playing.php`, `list/wide.php`) is the eight new releases with the most showings this week,
  which The List leaves out. Low on the page and inset like the news, with the same columns (`v7/_wire.php`) for
  smaller releases and old films back in theatres. Alamo's only, and it says so.
- **Classes** (`v7/_classes.php`, `list/classes.php`) are read from Austin School of Film and Precision Camera, film and
  video first. Anyone can add one; an admin approves it. Austin Public posts no dates, so it's a link.
- **Contact is a button in About** that opens a form (`#sheet-tell`), not an address. It's read at `/_admin/messages.php`; an email is optional.
- **Anyone can sign up** (2026-12-31); there's no access code. They confirm by a link we email, and until then get the
  whole public site with a yellow line under the bar, never a wall. Because it's open: email and phone are hidden
  unless a member shows them, a member's writing waits for an admin like their screenings do, Featured Member skips
  the first week, and an account can be turned off at `/_admin/members.php`.
- **"Join the Texas cinematic revolution!"** (`.join`) is a small blue flag hung from the navbar's empty stretch, only
  for people not signed in; across the top on phones. The hero's own Sign up button went. A wide strip under a
  smaller hero was tried first: the hero is better at full size.
- **Panels beside the main column** (`initPanels()`): the last one in each column stops with its header under the navbar.
  One taller than the window scrolls inside itself, only with the pointer over it and only once its header is up there;
  past its end the page moves again. The header never leaves view. Not on phones or tablets, which have one column.
- **The Directory** (`directory/index.php`): a card each, the head of their profile in small, with their banner or one of
  six lights, their face and four favorites. Roles are along the top; the kinds of filmmaker open under Filmmaker.
  Contact details aren't on the cards: they're a press away, on the profile.
- **Jobs** (`jobs/index.php`): the first piece of what may become a forum. A line each with the pay at its end, always
  said, even when it's "Unpaid"; pressing one opens it in place. How to reply shows only to signed-in members.
- **Instagram posts about us** live in `brand/posts/`, a folder each: each slide is a real cinema object with the words on it (marquee, tickets, film cans, slate, bedsheet, chairs, picket signs), built in 3D and
  path traced in `studio/`: `sets.js` holds the sets, `proof.sh` makes quick proofs, `print.sh` the finished PNGs. The same sets can be animated.
- **A profile** (`users/profile.php`) is their banner with their name set large on it, then films they've made, films
  they've saved and what they've written, with their four favorites and Letterboxd beside. Everything is edited in one popup there; the
  dashboard (writing and screenings) is put away for now: no links, and only admins can open it. Saved films are private until they say otherwise.
- **Member Film** (`v7/member_films.php`): members add films they made, with a link and a still (YouTube's or Vimeo's
  own if they don't send one). They show on the profile at once; an admin puts one at a time on the front page, from
  `/_admin/member_films.php`. Changing the film takes it down until it's looked at again. It plays in place, and
  nothing loads from YouTube or Vimeo until someone presses play.
- **Every section title is an object** (`v7/_reel.php`), the same in both themes, with one small thing that moves:
  Screenings plain theatre red with the house lights coming up and down, Film Spotlight black on paper with a
  highlighter over one word (those two are the top of the page: keep them simple and inviting), Director Spotlight a clapperboard's
  stripes drifting along the top, In the News a news
  channel's bulletin with a light pulsing by the date (modern, not old newsprint), On Film a strip of negative moving along, Now Playing a lit
  theatre sign, Classes a blackboard, Community a corkboard in a breeze, On Instagram their colours and script with hearts going up, Featured
  Member a star on the sidewalk, Resources a road case and its sticker, Member Film a viewfinder with its light blinking. On profiles: Saved Films paper with a bookmark, Writing a blinking caret, Letterboxd its three dots. The lettering keeps the site's dots, inside a
  solid outline so thin strokes don't fray (`.reel__own`).
- **The name is Cinema Texas** (2026-12-30), never "TX". The hero alone keeps its red comma: "Cinema, Texas". The
  web address, email and Instagram handle are unchanged.
- **Not a nonprofit yet, and About says so**, with what it takes and the offices that decide it. Don't write
  anything that implies 501(c)(3) status or deductible donations until it's approved.
- **Between the hero and About, the front page sits a tenth of the window in from each side** on desktop, easing to
  the usual margin on small laptops. Those two keep the full width; phones are unaffected.
- **Phones get bigger labels and buttons** from one block at the end of `v7.scss`: nothing under 11px, and what you
  press about 40px tall or with an unseen margin.
- **The theatres' logos** (`ctx_venue_logo()`, `img/theatres/`) are in the top right corner of their panels, taking no height of their own, and small in the top left corner
  of a poster. We Luv Video's flyers go without, having one already.
- **Featured Member**, between Instagram and Resources: one member a day in a shuffled order, with their Letterboxd
  favorites and latest films. Only members who've linked Letterboxd. Never shows an email or phone.
- Utility (sign in, join, account) lives in **chrome, never in the page**.
- Content is **contained** — the canvas caps out so wide screens gain margin
  rather than sprawl. Full-bleed has failed every time it was tried.
- **The landing.** The index opens on the name, a search and what's on next,
  then scrolls to the cards. Settled 2026-12-30; it replaces "everything above
  the fold, the page does not scroll". The hierarchy rule still governs it: the
  name is the one loud thing, everything else there is small and has a job.
- The index carries **a taste of the entire site** — cinema, list, journal,
  room, members. Also stated three times.

**Content model**
- **The front page explains itself** (2026-12-30). The list opens with its title,
  a sentence and one row of controls, not a labelled strip. Below both columns,
  **one full-width panel per theatre**: its photo, a line or two about it, and its
  next five films (words and photos in `v7/_theatres.php`; a photo we don't yet have
  the right to publish shows on localhost only). **Film
  Spotlight** is the best-liked film showing at 5pm or later: IMDb and Rotten Tomatoes
  counting equally, each trusted more the more people voted (`ctx_acclaim()`). One film holds it all day, played or
  not, then can't come back for a week (`data/spotlight.json` remembers). A red banner
  says when its last showing has started, then when it's over.
- **Each section title has a scene of its own** (2026-12-30), on a strip that's
  dark in both themes (`.reel` in `v7.scss`): Screenings is dust floating in a
  warm glow, the two Spotlights are cut-out letters with a lamp passing behind them, Community is light
  from several places drifting together (`.reel--mix`; a silhouetted audience was tried first and dropped,
  too literal), Resources is the same in a film set's colours, tungsten and daylight. All in Hanken at its
  heaviest, cut with a halftone dot mesh (`halftone()`), all slow. A script face and a 3-2-1
  countdown were tried the same day and dropped: too much.
- **The List reads two ways** (2026-12-30), on its own page and the front page: **by time**, a day at a time, or
  **by film**, two boxes to a row with a film in each (`ctx_by_film()`, `ctx_film_box()`). The poster is the loud
  element: it runs to the box's edges and fades into a glow made from its own colours, on top in a narrow box and
  down the left in a wide one. Everything else is compact. Showtimes are a strip of dates with only the chosen
  date's times under it, because most films play once and a full timetable was mostly empty space; a place is said
  once unless the film moves around. Films follow their next showing; counts are films, not screenings. It replaced
  the front page's In depth view. The front page fetches it when asked (`list/films.php`) and shows six at first.
  The choice is remembered, and `?by=film` links to it.
- **A theatre's photo is a banner behind its name**, 210px (190 on phones), not a picture above it: the big
  photos pushed the films out of sight. It sits right and fades under the words so the sign stays visible.
- **Cinema Texas is the home base for film culture in Austin** (2026-12-30), not only a list of screenings, and
  the line under the name says so. **Resources** (`v7/_resources.php`) is where that includes making films: who
  teaches, rents, funds and permits, a few words each, no prices since they'd go stale. It stays in view beside
  the theatres, under On Instagram.
- **On Instagram** heads the column beside the theatres, which keep to the left (`v7/_gram.php`,
  accounts in `v7/_accounts.php`, posts in `list/ig_accounts.php`, fetched by the cache warmer). It's laid
  out like the app's own feed, in our colours: story circles, then posts that roll up by themselves every
  7 seconds, the ring round the current story keeping time. It holds for hover, focus and reduced motion, and
  leaves the mouse wheel to the page. Pictures are never cropped, since most are posters. With no posts it's a
  plain list of the accounts; on a `CTX_DEBUG` machine posters stand in, labelled as samples. Posts need
  `instagram_manage_insights` on our token.
- **The theatre map** is a popup off the hero's Theatre map button (`v7/_map.php`, places in `v7/_places.php`,
  `initMap()` in `v7.js`): streets in our own ink and paper, red numbered pins matching the list beside
  them. The library and tiles (MapLibre, OpenFreeMap) load only when it's first opened, and the list
  stands alone if they don't. "Near me" is worked out in the browser; the position never reaches our server.
- **Director Spotlight holds the Journal's place on the front page**, for now
  (2026-12-30). The Journal card is parked in `v7/index.php`, not removed; who
  the spotlight is on lives in `v7/_spotlight.php`. Its films always include the
  director's first feature, marked as their first.
- Weight order is **1 The List · 2 The Journal · 3 The Theatre · 4 The Lobby**
  (settled at v7; supersedes the earlier "journal earns the most room").
  Nothing may be isolated — everything stays represented above the fold.
- The list is a **social surface, not a timetable**. Member-submitted
  screenings sit in the same chronological stream, visibly attributed.
- Every screening for the window is **on the front page**. The separate
  `/list/` page is optional, never mandatory.
- The **social layer is prominent** — statuses, the lobby, who's here.

**Depth**
- Reached through **overlays that blur the page behind them**. Reading in full
  never costs you your place.

---

## What each version taught

**v2** — Preserving the existing philosophy too faithfully produces a tidy-up,
not a redesign. Also surfaced the biggest technical finding of the project:
the original stylesheet asked for Montserrat 600/700/900 while importing only
weight 300, and referenced Roboto 19 times without ever loading it. The site
as rendered was substantially not the site as designed.

**v3** — Brutalism and full-bleed are exhausting. Confirmed dropping the
original panel-shadow and Bebas Neue was fine. The zine/riso register is
usable but only as an accent.

**v4** — Containment works. Paper works. Serif for prose works. But a centred
column with a right sidebar and stacked full-width sections reads as a stock
template no matter how well it's typeset. Skeleton matters more than surface.

**v5** — Above-the-fold is achievable, and the marquee-letterboard idea for
the list is good. But packing five equal-weight zones into one screen
reproduces the v3 problem exactly.

**v6** — Hierarchy plus app-compact scale resolves the tension between
"everything above the fold" and "not overwhelming". This is the direction.

**v7** — The list can lead without becoming a wall, because posters carry
weight without demanding to be read. Also: check the data before adopting
another site's mechanic — multi-showtime collapsing is a Screen Slate win that
does not transfer to a repertory city.

---

## v7 — weight order

Settled ranking: **1 The List · 2 The Journal · 3 The Theatre · 4 The Lobby.**

The reason the list leads is **cadence**. Screenings change every day; essays
change weekly at best. The thing that makes the site a daily habit has to be
the thing that is different every day. The journal is the reason to stay once
you arrive, not the reason to arrive.

**Why a list can lead without becoming a wall:** posters carry visual weight
without demanding to be *read*. A grid of artwork dominates the page while the
journal stays readable beside it — they dominate on different axes. That is
what lets a four-level hierarchy sit above the fold without reproducing the
v3/v5 problem.

Mechanics decided:
- **View modes** — poster grid (default) and compact rows, persisted.
- **Venue filter** — chips. Austin has three venues, so *grouping* by venue
  buys little but *filtering* is genuinely useful (AFS is 65% of listings).
- **Every screening is in the DOM.** The panel scrolls internally, so nothing
  hides behind a required navigation and the page still never scrolls. The
  `/list/` page is optional, never mandatory.
- **Series parsing.** Venue titles bake the programme into the title
  (`Discovery Zone: MIRACLE MILE`). Stripping it took poster coverage from
  89% to **100%** and recovered the series as real metadata. TMDB arbitrates
  the ambiguity — a prefix is only treated as a series when the raw title
  failed to match and the cleaned one succeeded, so a genuine colon title like
  `BLACK IS BEAUTIFUL: THE KWAME BRATHWAITE STORY` is left alone.

Rejected after checking the data: **multi-showtime collapsing.** It is a large
win for Screen Slate because NYC first-run houses play a film five times a
day. Austin's venues are repertory — only six titles repeat across a week.
The mechanic does not pay for itself here.

---

## Conversion plan

Decided: content pages scroll normally (only the index is one screen);
`/th1/` and `/th2/` survive as full pages; the dashboard keeps its jQuery for
now; cutover happens **per page** as each is finished.

| Phase | | Status |
|---|---|---|
| 0 | Shared chrome + shared data includes | **done** |
| 0.5 | Onboarding states in v7 (`onboard`, `gated`) | **done** |
| 1 | Swap `/` to v7 | **done** |
| 2 | `/list/` — immediately after, same journey | **done** |
| 3 | `/posts/`, `/about/` | **done** |
| 4 | `/directory/`, `/users/profile.php` | **done** |
| 5 | `/dashboard/` — markup restyle only | **done** |
| 6 | `/th1/`, `/th2/` | |
| — | `_admin/` — deliberately left on the old stylesheet | won't do |

### Phase 0 shape

    v7/_lib.php      bootstrap, escaping, one function per content pillar
    v7/_head.php     <head> + shell open;  $ctx_scroll picks the shell variant
    v7/_chrome.php   bar (and admin's rail);  $ctx_active drives the nav highlight
    v7/_foot.php     shell close, scrim, universal account popup (sign up and sign in), theatre

`ctx_state()` returns **guest / onboard / gated / member** — the front page
has to branch four ways, not two. Every reference build so far handled only
two, which is why the onboarding states are a cutover blocker.

`CTX_HOME` in `_lib.php` is the cutover switch: it points at `/v7/` today and
becomes `/` when the root swaps. Nothing else needs editing.

### Tech debt, written down so "later" is real

- **`dashboard.js` + `quick-create.js` (1,222 lines of jQuery)** stay as-is
  through the conversion; only their markup is restyled. Rewriting working
  upload / autosave / draft logic is the highest-risk change available for no
  user-visible gain. Revisit once everything is on v7 and stable.
- ~~The **signup SQL injection**~~ — **fixed at Phase 0.5**, along with two
  worse bugs found beside it. `activateacct` and `updateprof` both took `uid`
  straight from POST with no session check, so any caller could deactivate an
  arbitrary account or repoint another member's email at their own. All uid
  values now come from the session; all queries are bound.
- `script-jlm.js` and `script.js` retire when the last old page converts,
  taking the `[th1]` console noise with them.

## Taste profile

Evidence-based, from six versions of feedback.

**Reliably wanted**
- Modularity — panels as the atom. Never once objected to, in any version.
- The red. Reclaimed unprompted.
- Reveal-on-demand rather than navigate-away. Proposed the blur-modal himself.
- Everything represented on the index.
- Contained fields. Every positive reaction came when content sat in a
  defined area; every negative one when it spanned the viewport.
- The left rail. Raised weather.com's collapsible rail unprompted in the very
  first exchange, and called the navbar "very important" early on. (Retired it themselves on 2026-12-30.)

**Reliably rejected**
- Full-bleed sprawl
- Anything that reads as a template
- Being made to hunt or scan
- Equal-weight information walls
- Excessive scrolling

**Working style**
- Iterative, and wants to be asked before big swings.
- Gives precise corrections — take them literally.
- Thinks in terms of *form follows function* and future extensibility.
- References: Cahiers du Cinéma (philosophy, **not** its visual trademarks),
  art-house zine, Austin.

---

## Technical notes

**The reference builds are parallel and non-destructive.** Each version is a
directory (`/v6/`) plus a stylesheet (`css/v6.scss`) and a script (`js/v6.js`).
`/index.php` has never been touched.

**PHP endpoints are unchanged across every version.** The front-end binding
layer is rewritten each time; the server contracts are not:
- `/posts/quick.php` — `type=post|delete`
- `/dashboard/signup.php?action=signup|login|logout|firstcontact`
- `/dashboard/recent.php?action=list` — returns no URL; build from `kind`+`id`
- `list/fetch_screenings.php` — `fetch_all_screenings($conn, $now, $end)`

**The theatre sync algorithm** is carried forward intact from `theatre_1()`:
park pre-show, seek to elapsed, muted autoplay, correct drift beyond 2s every
3s, snap back on scrub. `stream.php` is required for range requests.

**Compile:** `sass css/v6.scss css/v6.css --no-source-map`

### Verification gotchas worth remembering

- **Reading computed style immediately after a class change returns the
  mid-transition value.** This produced several false bug reports. Always
  measure in a separate step.
- **The preview pane cannot composite `backdrop-filter`** — overlays look
  transparent in screenshots but are opaque in a real browser. Verify via DOM.
- **The pane also fails to repaint scrolled content.** Hide upper sections or
  size the viewport up rather than scrolling.
- **Rail state persists to localStorage**, so a reload may start collapsed and
  a subsequent toggle click will do the opposite of what you expect.

---

## Open items for next session

1. **`events` table is empty.** The member-submitted screening treatment has
   never been verified against real data. Submitting one through the dashboard
   would close this.
2. **Only the front page exists in v6.** The List, dashboard, directory,
   profiles, post pages and `/th1` are all still on the original `sass.scss`.
   The List is the natural next surface — it is a co-equal pillar and it is
   where the future job-listings generalisation will live.
3. **Listing generalisation.** Job listings and similar are coming. The shape
   to preserve is *a stream of dated items carrying a source, a type, and
   sometimes a person* — which is already true today. Do not build the
   abstraction before there is a second type.
4. **Five reference builds are live.** Pruning the rejected ones costs
   nothing; they remain on their branches.
5. **Data duplication.** Each reference build copies the theatre/list/journal
   queries. When one wins, that block moves to a shared include.
