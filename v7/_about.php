<?php
// ═══════════════════════════════════════════════════════════════════════════
//  The end of the front page: what this is. It was a page of its own, and
//  /about/ still leads here. The greeting (initWelcome() in v7.js) is carried
//  from the original site; it used to sit in the top bar.
// ═══════════════════════════════════════════════════════════════════════════
$about_first = $signed && ($about_me = ctx_me($conn)) && !empty($about_me['name']) ? preg_split('/\s+/', trim($about_me['name']))[0] : '';

// [role, name, bio, photo in /img/people/ or null, Instagram username or null]
$about_people = [
    ['Editor in Chief', 'Jake Martinez', 'Jake has been a filmmaker and web developer for most of his life, and has been thinking about this project for a while. It started as a virtual theatre, inspired by the summer of 2020, and gathered years of ideas on the way to becoming this site. His hope is to connect the Austin film scene like never before.', 'jake-martinez.jpg', 'jake_lm'],
    ['President', 'Courtney Thomas', 'Courtney holds a B.A. in Library and Information Science from the University of Texas at Austin, and is passionate about showcasing and preserving art. She loves Austin cinema, on the screen and in the seats, and joined because she believed in the cause: a film scene this good deserves someone looking after it.', null, null],
];
$about_board = ['Richard Linklater', 'Wil Kelly', 'Jake Binstock', 'Fernando Andres', 'Parker Rouse', 'Guillaume Kosmala'];

// What it takes to become a nonprofit, each with the office that handles it: [what, who, link]
$about_goal = [
    ['Form a nonprofit corporation', 'Texas Secretary of State', 'https://www.sos.texas.gov/business/start-a-texas-business'],
    ['Apply for 501(c)(3) status', 'Internal Revenue Service', 'https://www.irs.gov/charities-non-profits/applying-for-tax-exempt-status'],
    ['Apply for exemption from state taxes', 'Texas Comptroller of Public Accounts', 'https://comptroller.texas.gov/taxes/exempt/'],
];
?>
      <section class="colophon" id="about" aria-labelledby="about-title">
        <?php // The hero's projector light, mirrored: the page ends lit from the other corner. ?>
        <div class="beam beam--end" aria-hidden="true"><div class="beam__cone"></div><div class="beam__cone beam__cone--b"></div><canvas class="beam__dust" data-dust></canvas></div>
        <div>
          <p class="welcome" id="welcome"<?php echo $about_first ? ' data-name="' . ctx_e($about_first) . '"' : ''; ?>>Welcome to the Cinema<?php echo $about_first ? ', ' . ctx_e($about_first) : ''; ?></p>
          <h2 class="colophon__title" id="about-title">What the f#ck is this sh*t?</h2>
        </div>
        <div class="colophon__say">
          <p>The home base for film culture in Austin, Texas.</p>
          <p>We follow the calendars of the city&rsquo;s theatres and film clubs, from the Alamo Drafthouse to one run by teenagers, and put everything they&rsquo;re showing in one place. We don&rsquo;t sell tickets. The posters lead to the people who do.</p>
          <p>Showing something yourself? <a href="/#submit" data-open="submit">Submit a screening</a>. Anyone can, and we look over each one before it goes on The List.</p>
          <div class="tell" id="contact">
            <p>Did we miss a screening, a film club, somewhere that rents lights?</p>
            <button class="btn" type="button" data-open="tell"><i class="fa-solid fa-pen" aria-hidden="true"></i> Tell us</button>
          </div>
        </div>

        <div class="people">
          <h3 class="people__title">The people behind the madness</h3>
          <?php foreach ($about_people as [$role, $name, $bio, $photo, $insta]): ?>
          <article class="person">
            <div class="person__head">
              <?php if ($photo): ?><img class="person__photo" src="/img/people/<?php echo ctx_e($photo); ?>" alt="" width="64" height="64" loading="lazy" /><?php endif; ?>
              <div>
                <p class="person__role"><?php echo ctx_e($role); ?></p>
                <h4 class="person__name"><?php echo ctx_e($name); ?></h4>
              </div>
            </div>
            <p class="person__bio"><?php echo ctx_e($bio); ?></p>
            <?php if ($insta): ?><p class="person__link"><a href="https://www.instagram.com/<?php echo ctx_e($insta); ?>/" target="_blank" rel="noopener" aria-label="<?php echo ctx_e("$name on Instagram, @$insta"); ?>"><i class="fa-brands fa-instagram" aria-hidden="true"></i> @<?php echo ctx_e($insta); ?></a></p><?php endif; ?>
          </article>
          <?php endforeach; ?>
        </div>
        <div class="board">
          <h3 class="person__role">Advisory Board</h3>
          <ul>
            <?php foreach ($about_board as $name): ?><li><?php echo ctx_e($name); ?></li><?php endforeach; ?>
          </ul>
        </div>

        <section class="goal" id="nonprofit" aria-labelledby="goal-title">
          <div class="goal__say">
            <h3 class="people__title" id="goal-title">Not a nonprofit yet</h3>
            <p>We want to be one. Our goal is to make Cinema Texas a nonprofit corporation with <a href="https://www.irs.gov/charities-non-profits/charitable-organizations/exemption-requirements-501c3-organizations" target="_blank" rel="noopener">501(c)(3) status</a>, so that anything it brings in goes back into Austin&rsquo;s film community.</p>
            <p><strong>Until that&rsquo;s approved, money given to us isn&rsquo;t tax-deductible.</strong></p>
          </div>
          <ol class="goal__steps" aria-label="What it takes">
            <?php foreach ($about_goal as [$what, $who, $link]): ?>
            <li><a href="<?php echo ctx_e($link); ?>" target="_blank" rel="noopener"><span><b><?php echo ctx_e($what); ?></b><small><?php echo ctx_e($who); ?></small></span><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a></li>
            <?php endforeach; ?>
          </ol>
        </section>

        <p class="colophon__fine">Very few cookies are used on this site. Passwords are one-way encrypted. Visits are counted anonymously. Ask for more info, though there is none.</p>
      </section>
<?php ob_start(); ?>
<section class="sheet sheet--class" id="sheet-tell" role="dialog" aria-modal="true" aria-labelledby="tell-title">
  <div class="sheet__head">
    <h2 class="sheet__title" id="tell-title">Tell us</h2>
    <button class="ibtn sheet__x" type="button" data-close title="Close" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
  </div>
  <div class="sheet__body">
    <form class="submit-form submit-form--plain" id="tell-form" action="/events/submit.php" method="post" novalidate>
      <input type="hidden" name="kind" value="message" />
      <div class="submit-form__in">
        <p class="submit-form__say">Something we missed, something wrong, or just hello.</p>
        <div class="field"><label class="field__label" for="tell-body">Your message</label>
          <textarea class="field__input" id="tell-body" name="body" rows="6" maxlength="3000" required></textarea></div>
        <div class="field"><label class="field__label" for="tell-email">Your email, if you&rsquo;d like a reply</label>
          <input class="field__input" id="tell-email" name="email" type="email" maxlength="255" autocomplete="email" value="<?php echo $signed ? ctx_e(ctx_me($conn)['email'] ?? '') : ''; ?>" /></div>
        <div class="submit-form__trap" aria-hidden="true"><label>Leave this empty <input name="homepage" type="text" tabindex="-1" autocomplete="off" /></label></div>
        <p class="submit-form__err" id="tell-err" role="alert" hidden></p>
        <button class="btn btn--block submit-form__go" type="submit">Send</button>
      </div>
    </form>
    <div class="submit-done" id="tell-done" tabindex="-1" hidden>
      <p class="submit-done__say"></p>
      <p class="submit-done__next"></p>
      <button class="btn btn--quiet" type="button" data-close>Close</button>
    </div>
  </div>
</section>
<?php $ctx_extra_sheets .= ob_get_clean(); ?>
