<?php
// ═══════════════════════════════════════════════════════════════════════════
//  What our emails look like: the ticket from the site (_ticket.php), one
//  button, and little else. Sent by ctx_mail() in mail.php, always with a
//  plain-text version beside it.
//
//  Email programs are fussy: tables, and styles on every tag. The notches and
//  dots are two pictures and the logo is a third (assets/mail/). They travel
//  inside the message, so they show without anything being fetched. Everything
//  else is real text, so it still reads with pictures off. The red behind the
//  two edge pictures hides the seam when a phone shrinks them. A long address
//  breaks at its @.
//
//  title, for      on the ticket
//  peek            the grey line beside the subject in an inbox
//  say             a sentence or two above the button
//  go, url         the button
//  more            [heading => text], under the button
//  small           the small print
// ═══════════════════════════════════════════════════════════════════════════

const CTX_EMAIL_PICS = ['ticket-top' => 'assets/mail/ticket-top.png', 'ticket-end' => 'assets/mail/ticket-end.png',
                        'logo' => 'assets/mail/logo.png'];     // img/logo/3d-name-on-dark.svg at three times the size

/**
 * A name as it goes in an email, or '' if it could be read as a web address: anyone can
 * sign up with someone else's email, and our emails shouldn't carry a link for them.
 */
function ctx_email_name($name) {
    $name = trim(preg_replace('/\s+/u', ' ', (string)$name));
    return $name === '' || mb_strlen($name) > 40 || preg_match('#[/:@<>]|\w\.\w{2,}|www#iu', $name) ? '' : $name;
}

function ctx_email_html(array $m) {
    global $CTX_NOW;
    $now  = $CTX_NOW ?? time();
    $e    = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $font = "font-family:'Hanken Grotesk','Helvetica Neue',Helvetica,Arial,sans-serif;";
    $url  = $e($m['url']);
    $more = '';
    foreach ($m['more'] ?? [] as $head => $text) {
        $more .= '<tr><td style="padding:16px 0;border-top:1px solid #2B2B30;' . $font . 'font-size:16px;line-height:24px;color:#A9A59C;">'
               . '<strong style="font-weight:600;color:#F2EEE5;">' . $e($head) . '</strong><br />' . $e($text) . '</td></tr>';
    }
    ob_start(); ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<meta name="color-scheme" content="dark" />
<meta name="supported-color-schemes" content="dark" />
<meta name="format-detection" content="telephone=no, date=no, address=no, email=no" />
<title><?php echo $e($m['title']); ?></title>
<style>@media (max-width: 420px) { .t-title { font-size: 30px !important; line-height: 32px !important; } .t-logo { width: 66px !important; } .t-logo-box { width: 74px !important; } }</style>
</head>
<body style="margin:0;padding:0;background-color:#0E0E10;-webkit-text-size-adjust:100%;">
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:#0E0E10;"><?php echo $e($m['peek']), str_repeat('&#8199;&#847; ', 60); ?></div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#0E0E10" style="background-color:#0E0E10;">
<tr><td align="center" style="padding:32px 16px 40px;">
<!--[if mso]><table role="presentation" width="480" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:480px;">
<tr><td>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:separate;border-spacing:0;">
<tr><td colspan="2" style="padding:0;font-size:0;line-height:0;background-image:linear-gradient(transparent 60%,#922E32 60%);"><img src="cid:ticket-top" width="480" alt="Cinema Texas" style="display:block;width:100%;height:auto;border:0;<?php echo $font; ?>font-size:17px;line-height:40px;color:#F6DFC6;" /></td></tr>
<tr>
<td width="82.5%" bgcolor="#922E32" valign="top" style="width:82.5%;background-color:#922E32;padding:0 12px 2px 4.6%;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
<td valign="top" style="padding:0;">
<h1 class="t-title" style="margin:0;<?php echo $font; ?>font-size:36px;line-height:38px;font-weight:700;letter-spacing:-1.2px;color:#FFF3DC;"><?php echo $e($m['title']); ?></h1>
<p style="margin:10px 0 0;<?php echo $font; ?>font-size:16px;line-height:22px;font-weight:600;color:#FFF3DC;word-break:break-word;"><a style="color:#FFF3DC;text-decoration:none;"><?php echo str_replace('@', '<wbr />@', $e($m['for'])); ?></a></p>
</td>
<td class="t-logo-box" width="92" align="right" valign="bottom" style="width:92px;padding:0;font-size:0;line-height:0;"><img class="t-logo" src="cid:logo" width="84" alt="" style="display:inline-block;width:84px;height:auto;border:0;" /></td>
</tr></table>
</td>
<td width="17.5%" bgcolor="#922E32" align="center" valign="top" style="width:17.5%;background-color:#922E32;border-left:2px dashed #BF8279;padding:0;">
<p style="margin:0;<?php echo $font; ?>font-size:38px;line-height:38px;font-weight:700;letter-spacing:-1.5px;color:#FFF3DC;"><?php echo date('j', $now); ?></p>
<p style="margin:2px 0 0;<?php echo $font; ?>font-size:15px;line-height:20px;font-weight:600;color:#E9CDB9;"><?php echo date('M', $now); ?></p>
</td>
</tr>
<tr><td colspan="2" style="padding:0;font-size:0;line-height:0;background-image:linear-gradient(#922E32 35%,transparent 35%);"><img src="cid:ticket-end" width="480" alt="" style="display:block;width:100%;height:auto;border:0;" /></td></tr>
</table>

<p style="margin:32px 0 24px;<?php echo $font; ?>font-size:18px;line-height:28px;color:#F2EEE5;"><?php echo $e($m['say']); ?></p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
<tr><td align="center" bgcolor="#FFF3DC" style="border-radius:10px;background-color:#FFF3DC;"><a href="<?php echo $url; ?>" target="_blank" style="display:block;padding:16px 20px;border-radius:10px;<?php echo $font; ?>font-size:17px;line-height:22px;font-weight:700;color:#1B1210;text-decoration:none;"><?php echo $e($m['go']); ?></a></td></tr>
</table>
<?php if ($more): ?>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:32px;"><?php echo $more; ?></table>
<?php endif; ?>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:<?php echo $more ? 8 : 32; ?>px;">
<tr><td style="padding-top:20px;border-top:1px solid #2B2B30;<?php echo $font; ?>font-size:14px;line-height:22px;color:#8F8B83;"><?php echo $e($m['small']); ?>
<br /><br />Button not working? Open this instead:<br /><a href="<?php echo $url; ?>" target="_blank" style="color:#C9C5BC;text-decoration:underline;word-break:break-all;"><?php echo $url; ?></a>
<br /><br /><strong style="font-weight:600;color:#C9C5BC;">Cinema Texas</strong><br />Film culture in Austin</td></tr>
</table>

</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr>
</table>
</body>
</html>
<?php
    return ob_get_clean();
}
