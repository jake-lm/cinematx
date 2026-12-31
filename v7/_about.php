<?php
// ═══════════════════════════════════════════════════════════════════════════
//  The end of the front page: what this is. It was a page of its own, and
//  /about/ still leads here. The greeting (initWelcome() in v7.js) is carried
//  from the original site; it used to sit in the top bar.
// ═══════════════════════════════════════════════════════════════════════════
$about_first = $signed && ($about_me = ctx_me($conn)) && !empty($about_me['name']) ? preg_split('/\s+/', trim($about_me['name']))[0] : '';
?>
      <section class="colophon" id="about" aria-labelledby="about-title">
        <div>
          <p class="welcome" id="welcome"<?php echo $about_first ? ' data-name="' . ctx_e($about_first) . '"' : ''; ?>>Welcome to the Cinema<?php echo $about_first ? ', ' . ctx_e($about_first) : ''; ?></p>
          <h2 class="colophon__title" id="about-title">What the f#ck is this sh*t?</h2>
        </div>
        <div class="colophon__say">
          <p>The home base for film culture in Austin, Texas.</p>
          <p>We follow the calendars of the city&rsquo;s theatres and film clubs, from the Alamo Drafthouse to one run by teenagers, and put everything they&rsquo;re showing in one place. We don&rsquo;t sell tickets. The posters lead to the people who do.</p>
          <p>Members can add screenings of their own. <strong>Registration is limited</strong>, and it takes an access code. Ask around.</p>
          <p>Did we miss a screening, a film club, somewhere that rents lights? Tell us: <a href="mailto:contact.cinematx@gmail.com">contact.cinematx@gmail.com</a></p>
          <p class="colophon__fine">Very few cookies are used on this site. Passwords are one-way encrypted. Visits are counted anonymously. Email for more info, though there is none.</p>
        </div>
      </section>
