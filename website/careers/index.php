<?php
declare(strict_types=1);
require dirname(__DIR__) . '/inc/store.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: frame-ancestors 'none'; form-action 'self'; base-uri 'none'");

$v = ['name' => '', 'phone' => '', 'email' => '', 'area' => '', 'link' => '', 'about' => ''];
$e = [];
$sent = isset($_GET['sent']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($v as $k => $_) {
        $x = is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
        $x = mb_check_encoding($x, 'UTF-8') ? $x : '';
        $v[$k] = trim((string) preg_replace($k === 'about' ? '/[^\P{C}\n]/u' : '/\p{C}+/u', '', str_replace("\r\n", "\n", $x)));
    }
    $cv = $_FILES['cv'] ?? null;
    $has = is_array($cv) && is_string($cv['name'] ?? null) && $cv['error'] !== UPLOAD_ERR_NO_FILE;
    $digits = preg_replace('/\D/', '', $v['phone']);
    if ($v['link'] !== '' && !preg_match('~^https?://~i', $v['link'])) $v['link'] = 'https://' . $v['link'];

    if (!$_POST) $e['cv'] = 'That file is too large. Please use one under 5 MB.';
    else {
        if ($v['name'] === '' || mb_strlen($v['name']) > 100) $e['name'] = 'Please enter your name.';
        if (strlen($digits) < 10 || strlen($digits) > 15 || strlen($v['phone']) > 30) $e['phone'] = 'Please enter a phone number with at least 10 digits.';
        if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || strlen($v['email']) > 200) $e['email'] = 'Please enter a full email address.';
        if (!isset(AREAS[$v['area']])) $e['area'] = 'Please choose one.';
        if ($v['link'] !== '' && (!filter_var($v['link'], FILTER_VALIDATE_URL) || strlen($v['link']) > 300)) $e['link'] = 'Please enter a full web address, such as linkedin.com/in/yourname.';
        if ($v['about'] === '') $e['about'] = 'Please write a line or two.';
        elseif (mb_strlen($v['about']) > 1500) $e['about'] = 'Please keep this under 1,500 letters.';
        $type = '';
        if ($has) {
            if (in_array($cv['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $cv['size'] > MAX_CV) $e['cv'] = 'That file is too large. Please use one under 5 MB.';
            elseif ($cv['error'] !== UPLOAD_ERR_OK) $e['cv'] = 'The file did not arrive. Please try again.';
            elseif (($type = cv_type($cv['tmp_name'], $cv['name'])) === '') $e['cv'] = 'Please use a PDF or Word file.';
        } elseif ($v['link'] === '') $e['cv'] = 'Please add your CV, or a link to your work above.';
    }
    $trap = ($_POST['company'] ?? '') !== '';   // hidden from people; only robots fill it in
    if (!$e && !$trap) {
        try {
            if (hits('apply', 3600) >= 20 || hits('apply', 86400, true) >= 300) $e['form'] = 'We have had too many applications in a short time. Please try again later, or email hello@ownwaire.com.';
            else {
                $file = '';
                if ($type !== '') {
                    $file = bin2hex(random_bytes(16)) . '.' . $type;
                    if (!move_uploaded_file($cv['tmp_name'], data_dir() . "/cv/$file")) throw new RuntimeException('CV not saved');
                    chmod(data_dir() . "/cv/$file", 0600);
                }
                q('INSERT INTO applications(at,name,email,phone,area,link,about,cv) VALUES(?,?,?,?,?,?,?,?)', [time(), $v['name'], $v['email'], $v['phone'], $v['area'], $v['link'], $v['about'], $file]);
                $new = (int) db()->lastInsertId();
                hit('apply');
            }
        } catch (Throwable $x) {
            if (!empty($file)) @unlink(data_dir() . "/cv/$file");
            error_log('careers: ' . $x->getMessage());
            $e['form'] = 'Something went wrong and your application was not saved. Please try again, or email hello@ownwaire.com.';
        }
    }
    if (!$e) {
        header('Location: /careers/?sent=1#apply', true, 303);
        if (isset($new)) {
            // Let the applicant go on while the alert is sent
            foreach (['litespeed_finish_request', 'fastcgi_finish_request'] as $done) if (function_exists($done)) { $done(); break; }
            try { alert_owner($new, $v['name'], $v['area']); } catch (Throwable) {}
        }
        exit;
    }
    http_response_code(422);
}
$err = fn(string $k) => isset($e[$k]) ? '<p class="err" id="e-' . $k . '">' . h($e[$k]) . '</p>' : '';
$att = fn(string $k) => isset($e[$k]) ? ' aria-invalid="true" aria-describedby="e-' . $k . '"' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Careers | ownwAIre</title>
<meta name="description" content="Work at ownwAIre, AI business software for owner-run B2B companies in India. Tell us what you do well.">
<link rel="canonical" href="https://ownwaire.com/careers/">
<link rel="icon" type="image/png" href="/icon.png">
<meta property="og:title" content="Careers at ownwAIre">
<meta property="og:description" content="Tell us what you do well.">
<meta property="og:url" content="https://ownwaire.com/careers/">
<meta property="og:type" content="website">
<meta property="og:image" content="https://ownwaire.com/icon.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anek+Latin:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="/chai-break/style.css">
<link rel="stylesheet" href="/nav.css?v=3">
<style>
.hero{padding-block:clamp(48px,7vw,96px)}.hero h1{font-size:clamp(40px,6.4vw,76px);max-width:14ch}
.hero p{font-size:clamp(20px,2vw,24px);line-height:1.4;max-width:42ch;margin-top:20px}
.apply{background:var(--indigo);color:#fff;padding:clamp(44px,6vw,80px) max(5vw,16px);scroll-margin-top:60px}
.apply .in{display:grid;grid-template-columns:minmax(0,5fr) minmax(0,6fr);gap:32px 64px;align-items:start}
.apply h2{font-size:clamp(32px,4.4vw,54px);max-width:12ch;line-height:1.08}
.card{background:#fff;color:#000;border-radius:12px;padding:clamp(20px,3vw,32px);color-scheme:light}
.card label,.card legend{display:block;font-weight:600;margin-bottom:6px;padding:0}.card small{font-size:16px;font-weight:400;color:#4b4b45}
.card input:not([type=radio]),.card textarea{width:100%;font:inherit;font-size:18px;color:#000;background:#fff;border:1.5px solid #4b4b45;border-radius:8px;min-height:50px;padding:10px 12px 8px}
.card input[type=file]{padding:10px;font-size:16px}.card textarea{min-height:120px;resize:vertical;display:block}
.f{margin-bottom:20px}fieldset{border:0;margin:0 0 20px;padding:0}
.opts{display:flex;flex-wrap:wrap;gap:8px}.card .opts label{display:flex;align-items:center;gap:8px;margin:0;min-height:46px;padding:8px 14px 6px;background:#f1f1ea;border:1px solid #d9d9cd;border-radius:8px;font-weight:500;font-size:17px;cursor:pointer}
.opts input{width:19px;height:19px;margin:0;accent-color:#3b40d0}
.err{color:#b3131b;font-weight:600;font-size:16px;margin-top:6px}[aria-invalid]{border-color:#b3131b!important}
.card :focus-visible{outline-color:#3b40d0}
.card button{width:100%;min-height:54px;border:0;border-radius:8px;background:#3b40d0;color:#fff;font:inherit;font-weight:700;cursor:pointer;padding:8px 20px 5px}.card button:disabled{opacity:.6}
.fine{font-size:16px;color:#4b4b45;margin-top:14px}.fine a{color:#3b40d0}
.trap{position:absolute;left:-9999px}
.ok{background:#90ebb2}.ok h2{font-size:clamp(30px,3.4vw,40px);max-width:none}.ok p{font-size:20px;margin-top:8px}
@media(max-width:860px){.apply .in{grid-template-columns:minmax(0,1fr)}}
</style>
</head>
<body>
<header><div class="in">
  <a class="brand" href="/" aria-label="ownwAIre">ownw<b>AI</b>re</a>
  <nav id="menu" aria-label="Menu"><a href="/#how">How it works</a><a href="/#questions">Questions</a><a href="/chai-break/">Chai Break</a><a href="/about.html">About</a></nav>
  <a class="btn" href="#apply">Apply</a>
  <button class="menu" type="button" aria-expanded="false" aria-controls="menu" aria-label="Menu"><svg viewBox="0 0 24 24" aria-hidden="true"><path class="bars" d="M3 6h18M3 12h18M3 18h18"/><path class="x" d="M5 5l14 14M19 5L5 19"/></svg></button>
</div></header>
<div class="dark hero"><div class="in"><h1>Help owners run their business with AI.</h1><p>ownwAIre is new. There is no list of openings yet, so tell us what you do well.</p></div></div>
<div class="apply" id="apply"><div class="in">
<h2>Show us what you can do.</h2>
<?php if ($sent): ?>
<div class="card ok" role="status"><h2>Thank you. We have it.</h2><p>We will call or email you if there is a fit.</p></div>
<?php else: ?>
<form class="card" method="post" action="/careers/#apply" enctype="multipart/form-data" novalidate>
<?php if ($e): ?><p class="err f" role="alert"><?= isset($e['form']) ? h($e['form']) : 'Please check the parts marked below.' . (!empty($has) && !isset($e['cv']) ? ' You will need to choose your CV again.' : '') ?></p><?php endif ?>
<div class="f"><label for="name">Your name</label><input id="name" name="name" autocomplete="name" maxlength="100" required value="<?= h($v['name']) ?>"<?= $att('name') ?>><?= $err('name') ?></div>
<div class="f"><label for="phone">Phone number</label><input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="30" required value="<?= h($v['phone']) ?>"<?= $att('phone') ?>><?= $err('phone') ?></div>
<div class="f"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="email" maxlength="200" required value="<?= h($v['email']) ?>"<?= $att('email') ?>><?= $err('email') ?></div>
<fieldset<?= isset($e['area']) ? ' aria-describedby="e-area"' : '' ?>><legend>What would you like to work on?</legend><div class="opts"><?php foreach (AREAS as $k => $t): ?><label><input type="radio" name="area" value="<?= $k ?>"<?= $v['area'] === $k ? ' checked' : '' ?>><?= h($t) ?></label><?php endforeach ?></div><?= $err('area') ?></fieldset>
<div class="f"><label for="about">What have you made better at work?</label><textarea id="about" name="about" maxlength="1500" required<?= $att('about') ?>><?= h($v['about']) ?></textarea><?= $err('about') ?></div>
<div class="f"><label for="link">Link to LinkedIn or your work <small>(optional with a CV)</small></label><input id="link" name="link" type="url" inputmode="url" maxlength="300" value="<?= h($v['link']) ?>"<?= $att('link') ?>><?= $err('link') ?></div>
<div class="f"><label for="cv">CV <small>(PDF or Word, up to 5 MB)</small></label><input id="cv" name="cv" type="file" accept=".pdf,.doc,.docx"<?= $att('cv') ?>><?= $err('cv') ?></div>
<div class="trap" aria-hidden="true"><label for="company">Leave this empty</label><input id="company" name="company" tabindex="-1" autocomplete="off"></div>
<button>Send application</button>
<p class="fine">For people aged 18 or over. By sending this, you agree that we may use your details to consider you for work at ownwAIre. We delete them after <?= KEEP_MONTHS ?> months. <a href="/privacy.html">Privacy policy</a></p>
</form>
<?php endif ?>
</div></div>
<footer><div class="in"><a class="brand" href="/">ownwAIre</a><a href="/#how">How it works</a><a href="/#questions">Questions</a><a href="/chai-break/">Chai Break</a><a href="/about.html">About</a><a href="/careers/" aria-current="page">Careers</a><a href="/privacy.html">Privacy policy</a></div></footer>
<script src="/nav.js?v=2" defer></script>
<script>
(() => {
  const f = document.querySelector('form'), b = f && f.querySelector('button');
  if (!f) return;
  f.addEventListener('submit', () => { b.disabled = true; b.textContent = 'Sending…'; });
  addEventListener('pageshow', () => { b.disabled = false; b.textContent = 'Send application'; });
  const bad = f.querySelector('[aria-invalid]'); if (bad) bad.focus();
})();
</script>
</body>
</html>
