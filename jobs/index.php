<?php
// ═══════════════════════════════════════════════════════════════════════════
//  CINEMA TEXAS — Jobs
//
//  Film work around Austin, posted by members (v7/jobs.php). Anyone can read it;
//  replying takes an account. Each post opens where it is, and #job-12 opens that one.
// ═══════════════════════════════════════════════════════════════════════════
require dirname(__DIR__) . '/v7/_lib.php';
require_once dirname(__DIR__) . '/v7/jobs.php';

$now    = $CTX_NOW;
$me     = ctx_me($conn);
$member = ctx_state($conn) === 'member';
$jobs   = ctx_jobs($conn, $now);
$mine   = $member ? ctx_my_jobs($conn, $me['id']) : [];

$n = array_count_values(array_column($jobs, 'kind'));
$n_paid = count(array_filter($jobs, fn($j) => $j['paid']));

$e   = 'ctx_e';
$tab = fn($key, $word, $count) => '<button type="button" data-kind="' . $key . '" aria-pressed="' . ($key === 'all' ? 'true' : 'false') . '">' . $word . ' <span>' . $count . '</span></button>';

$ctx_extra_sheets = '';
if ($member) { ob_start(); require dirname(__DIR__) . '/v7/_job.php'; $ctx_extra_sheets = ob_get_clean(); }

$ctx_title  = 'Film jobs in Austin — Cinema Texas';
$ctx_share  = ['url' => '/jobs/', 'title' => 'Film jobs in Austin', 'text' => 'Crew calls, casting and film work around Austin, posted by the people hiring.'];
$ctx_active = 'jobs';
$ctx_scroll = true;
$ctx_video  = false;
require dirname(__DIR__) . '/v7/_head.php';
require dirname(__DIR__) . '/v7/_chrome.php';

// The button does whatever they can do next.
$post_btn = $member ? '<button class="btn dir__do" type="button" data-open="job" data-job="">Post a job</button>'
          : ($me ? '' : '<button class="btn dir__do" type="button" data-open="account" data-account="up">Sign up to post a job</button>');
?>

  <main class="canvas">
    <div class="canvas__in canvas__in--index dir" id="jobs">

      <header class="dir__head">
        <div>
          <h1 class="dir__title">Jobs</h1>
          <p class="dir__say">Film work around Austin: crew calls, casting, editing, and the odd weekend in a projection booth.</p>
        </div>
        <?php echo $post_btn; ?>
      </header>

      <?php if ($mine): ?>
      <section class="myjobs" aria-labelledby="myjobs-title">
        <h2 id="myjobs-title">Your posts</h2>
        <ul>
          <?php foreach ($mine as $j): $down = (int)$j['active'] === 4 || ((int)$j['active'] === 1 && $j['until'] <= $now); ?>
          <li><b><?php echo $e($j['title']); ?></b><span><?php echo $e(ctx_job_stands($j, $now)); ?></span>
            <button type="button" data-open="job" data-job="<?php echo $e(json_encode(['id' => $j['id'], 'title' => $j['title'], 'kind' => $j['kind'], 'paid' => $j['paid'], 'rate' => $j['rate'], 'place' => $j['place'], 'dates' => $j['dates'], 'body' => $j['body'], 'reach' => $j['reach'], 'until' => $down ? '' : date('Y-m-d', $j['until']), 'down' => $down])); ?>"><?php echo $down ? 'Post it again' : 'Edit'; ?></button></li>
          <?php endforeach; ?>
        </ul>
      </section>
      <?php endif; ?>

      <?php if ($jobs): ?>
      <div class="dir__bar">
        <div class="dir__tabs" role="group" aria-label="Show">
          <?php echo $tab('all', 'Everything', count($jobs));
          if ($n_paid && $n_paid < count($jobs)) echo $tab('paid', 'Paid', $n_paid);
          if (count($n) > 1) foreach (JOB_KINDS as $k => $word) if (isset($n[$k])) echo $tab($k, $word, $n[$k]); ?>
        </div>
      </div>

      <div class="jobs">
        <?php foreach ($jobs as $j): $mail = filter_var($j['reach'], FILTER_VALIDATE_EMAIL); ?>
        <details class="job" id="job-<?php echo (int)$j['id']; ?>" data-tags="<?php echo $j['kind'], $j['paid'] ? ' paid' : ''; ?>">
          <summary>
            <span class="job__txt">
              <span class="job__title"><?php echo $e($j['title']); ?></span>
              <span class="job__meta"><?php echo $e(implode(', ', array_filter([$j['place'], $j['dates']]))); ?></span>
            </span>
            <span class="job__pay<?php echo $j['paid'] ? '' : ' job__pay--none'; ?>"><?php echo $j['paid'] ? $e($j['rate'] ?: 'Paid') : 'Unpaid'; ?></span>
            <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
          </summary>
          <div class="job__in">
            <div class="job__body"><?php echo '<p>' . str_replace(["\n\n", "\n"], ['</p><p>', '<br />'], $e($j['body'])) . '</p>'; ?></div>
            <div class="job__foot">
              <span class="job__who">
                <span class="job__face"><?php if ($j['photo']): ?><img src="/uploads/profiles/<?php echo $e($j['photo']); ?>" alt="" loading="lazy" /><?php else: echo $e(mb_strtoupper(mb_substr(trim($j['who']), 0, 1))); endif; ?></span>
                <span><?php echo $member ? '<a href="' . ctx_member_url($j['uid'], $j['who']) . '">' . $e($j['who']) . '</a>' : $e($j['who']); ?>
                  <small><?php echo $e(JOB_KINDS[$j['kind']] ?? 'Other'); ?>, posted <?php echo ctx_ago($j['stamp'], $now); ?></small></span>
              </span>
              <?php if (!$member): ?>
              <?php if (!$me): ?><button class="btn" type="button" data-open="account" data-account="up">Sign up to reply</button><?php else: ?><span class="job__wait">Confirm your email to reply</span><?php endif; ?>
              <?php elseif ($mail): ?>
              <span class="job__reach"><span class="me__reach"><button type="button" data-copy="<?php echo $e($j['reach']); ?>" title="Copy"><span><?php echo $e($j['reach']); ?></span><i class="fa-regular fa-copy" aria-hidden="true"></i><b role="status"></b></button></span>
                <a class="btn" href="mailto:<?php echo $e($j['reach']); ?>?subject=<?php echo rawurlencode($j['title']); ?>">Email them</a></span>
              <?php else: ?>
              <a class="btn" href="<?php echo $e($j['reach']); ?>" target="_blank" rel="noopener nofollow ugc">Apply &rarr;</a>
              <?php endif; ?>
            </div>
          </div>
        </details>
        <?php endforeach; ?>
      </div>
      <?php else: ?>
      <div class="jobs__none">
        <p>Nothing up right now.</p>
        <p>Need a sound mixer, an actor, or someone to hold a light? <?php echo $member ? 'Yours could be the first.' : 'Members can post here for free.'; ?></p>
      </div>
      <?php endif; ?>

      <p class="jobs__fine">We look over posts, but we don&rsquo;t know everyone who sends them. Never pay anyone to get a job. <a href="/#contact">Tell us</a> if something looks wrong.</p>
    </div>
  </main>

<?php require dirname(__DIR__) . '/v7/_foot.php'; ?>
