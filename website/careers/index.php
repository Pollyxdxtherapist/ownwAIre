<?php
declare(strict_types=1);
require dirname(__DIR__) . '/inc/store.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: frame-ancestors 'none'; form-action 'self'; base-uri 'none'");

$v = ['name' => '', 'phone' => '', 'email' => '', 'link' => '', 'about' => ''];
$e = [];
$sent = isset($_GET['sent']);
$job = $gone = false;
if (isset($_GET['job'])) {
    $job = q('SELECT * FROM jobs WHERE id=? AND open=1', [is_string($_GET['job']) ? (int) $_GET['job'] : 0])->fetch();
    $gone = !$job;
    if ($gone) http_response_code(404);
}

if ($job && $_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($v as $k => $_) {
        $v[$k] = clean($_POST[$k] ?? '', $k === 'about');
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
                q('INSERT INTO applications(at,name,email,phone,area,link,about,cv,job,job_title) VALUES(?,?,?,?,?,?,?,?,?,?)', [time(), $v['name'], $v['email'], $v['phone'], '', $v['link'], $v['about'], $file, $job['id'], $job['title']]);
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
        header("Location: /careers/?job={$job['id']}&sent=1#apply", true, 303);
        if (isset($new)) {
            // Let the applicant go on while the alert is sent
            foreach (['litespeed_finish_request', 'fastcgi_finish_request'] as $done) if (function_exists($done)) { $done(); break; }
            try { alert_owner($new, $v['name'], $job['title']); } catch (Throwable) {}
        }
        exit;
    }
    http_response_code(422);
}
$err = fn(string $k) => isset($e[$k]) ? '<p class="err" id="e-' . $k . '">' . h($e[$k]) . '</p>' : '';
$att = fn(string $k) => isset($e[$k]) ? ' aria-invalid="true" aria-describedby="e-' . $k . '"' : '';
$meta = fn(array $j): string => h(implode(' · ', array_filter([$j['place'], $j['terms']], fn($x) => $x !== '')));
$jobs = $job ? [] : q('SELECT * FROM jobs WHERE open=1 ORDER BY at DESC, id DESC')->fetchAll();
$title = $job ? "{$job['title']} | Careers at ownwAIre" : 'Careers | ownwAIre';
$desc = $job ? "Apply to work at ownwAIre as: {$job['title']}." : 'Jobs at ownwAIre, the company behind Nemi, an AI agent for owner-run B2B companies in India.';
$url = 'https://ownwaire.com/careers/' . ($job ? "?job={$job['id']}" : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($title) ?></title>
<meta name="description" content="<?= h($desc) ?>">
<link rel="canonical" href="<?= $url ?>">
<link rel="icon" type="image/png" href="/icon.png">
<meta property="og:title" content="<?= h($title) ?>">
<meta property="og:description" content="<?= h($desc) ?>">
<meta property="og:url" content="<?= $url ?>">
<meta property="og:type" content="website">
<meta property="og:image" content="https://ownwaire.com/icon.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anek+Latin:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="/chai-break/style.css">
<link rel="stylesheet" href="/nav.css?v=5">
<style>
.hero{padding-block:clamp(48px,7vw,96px)}.hero h1{font-size:clamp(40px,6.4vw,76px);max-width:14ch}
.hero p{font-size:clamp(20px,2vw,24px);line-height:1.4;max-width:42ch;margin-top:20px}
.hero .back{display:inline-block;color:#90ebb2;font-weight:600;padding:8px 0;margin-bottom:12px}
.jobs{list-style:none;display:grid;gap:16px;max-width:860px}.jobs a{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:2px 20px;align-items:center;background:#fff;color:#000;text-decoration:none;border-radius:4px 22px 22px 22px;padding:22px clamp(20px,3vw,32px) 18px;box-shadow:0 8px 24px #0000002e}
.jobs b{font-size:clamp(26px,3vw,36px);font-weight:800;line-height:1.15;overflow-wrap:anywhere}.jobs small{text-wrap:balance;grid-column:1;font-size:18px;color:#4b4b45;overflow-wrap:anywhere}.jobs i{grid-column:2;grid-row:1/span 2;font-style:normal;font-weight:700;background:#90ebb2;border-radius:8px;padding:12px 18px 9px}.jobs b:has(+i){grid-row:1/span 2}.jobs a:hover b{text-decoration:underline;text-underline-offset:5px}
.jobs a:focus-visible{outline-color:#90ebb2}.none{font-size:22px;font-weight:600}
.role p{font-size:20px;line-height:1.5;max-width:40ch;margin-top:18px;overflow-wrap:anywhere}
.role h3{font-size:24px;font-weight:800;line-height:1.2;margin-top:30px}.role ul{list-style:disc;margin-top:10px;padding-left:22px;max-width:40ch}.role li{font-size:20px;line-height:1.45;margin-top:8px;overflow-wrap:anywhere}.role li::marker{color:#90ebb2}
.card{scroll-margin-top:84px}
.apply{background:var(--indigo);color:#fff;padding:clamp(44px,6vw,80px) max(5vw,16px);scroll-margin-top:60px}
.two{display:grid;grid-template-columns:minmax(0,5fr) minmax(0,6fr);gap:32px 64px;align-items:start}
.apply h2{font-size:clamp(32px,4.4vw,54px);max-width:12ch;line-height:1.08}
.card{background:#fff;color:#000;border-radius:12px;padding:clamp(20px,3vw,32px);color-scheme:light}
.card label{display:block;font-weight:600;margin-bottom:6px;padding:0}.card small{font-size:16px;font-weight:400;color:#4b4b45}
.card input,.card textarea{width:100%;font:inherit;font-size:18px;color:#000;background:#fff;border:1.5px solid #4b4b45;border-radius:8px;min-height:50px;padding:10px 12px 8px}
.card input[type=file]{padding:10px;font-size:16px}.card textarea{min-height:120px;resize:vertical;display:block}
.f{margin-bottom:20px}
.err{color:#b3131b;font-weight:600;font-size:16px;margin-top:6px}[aria-invalid]{border-color:#b3131b!important}
.card :focus-visible{outline-color:#3b40d0}
.card button{width:100%;min-height:54px;border:0;border-radius:8px;background:#3b40d0;color:#fff;font:inherit;font-weight:700;cursor:pointer;padding:8px 20px 5px}.card button:disabled{opacity:.6}
.fine{font-size:16px;color:#4b4b45;margin-top:14px}.fine a{color:#3b40d0}
.trap{position:absolute;left:-9999px}
.ok{background:#90ebb2}.ok h2{font-size:clamp(30px,3.4vw,40px);max-width:none}.ok p{font-size:20px;margin-top:8px}
@media(max-width:860px){.two{grid-template-columns:minmax(0,1fr)}}
</style>
</head>
<body>
<header><div class="in">
  <a class="brand" href="/" aria-label="ownwAIre">ownw<b>AI</b>re</a>
  <nav id="menu" aria-label="Menu"><a href="/#how">How it works</a><a href="/#questions">Questions</a><a href="/chai-break/">Chai Break</a><a href="/about.html">About</a><a href="/careers/" aria-current="<?= $job ? 'true' : 'page' ?>">Careers</a></nav>
  <a class="btn" href="#apply"><?= $job ? 'Apply' : 'See jobs' ?></a>
  <button class="menu" type="button" aria-expanded="false" aria-controls="menu" aria-label="Menu"><svg viewBox="0 0 24 24" aria-hidden="true"><path class="bars" d="M3 6h18M3 12h18M3 18h18"/><path class="x" d="M5 5l14 14M19 5L5 19"/></svg></button>
</div></header>
<?php if (!$job): ?>
<div class="dark hero"><div class="in"><h1>Help owners run their business with AI.</h1><?php if ($gone): ?><p role="status">That job is no longer open.</p><?php endif ?></div></div>
<div class="apply" id="apply"><div class="in">
<?php if ($jobs): ?><ul class="jobs"><?php foreach ($jobs as $j): ?><li><a href="/careers/?job=<?= $j['id'] ?>"><b><?= h($j['title']) ?></b><?php if ($meta($j) !== ''): ?><small><?= $meta($j) ?></small><?php endif ?><i>Apply</i></a></li><?php endforeach ?></ul>
<?php else: ?><p class="none">We have no open jobs right now. Please check again later.</p><?php endif ?>
</div></div>
<?php else: ?>
<div class="dark hero"><div class="in"><a class="back" href="/careers/">All jobs</a><h1><?= h($job['title']) ?></h1><?php if ($meta($job) !== ''): ?><p><?= $meta($job) ?></p><?php endif ?></div></div>
<div class="apply"><div class="in two">
<div class="role"><h2>About the job</h2><?= jd($job['about']) ?></div>
<?php if ($sent): ?>
<div class="card ok" id="apply" role="status"><h2>Thank you. We have it.</h2><p>We will call or email you if there is a fit.</p></div>
<?php else: ?>
<form class="card" id="apply" method="post" action="/careers/?job=<?= $job['id'] ?>#apply" enctype="multipart/form-data" novalidate>
<?php if ($e): ?><p class="err f" role="alert"><?= isset($e['form']) ? h($e['form']) : 'Please check the parts marked below.' . (!empty($has) && !isset($e['cv']) ? ' You will need to choose your CV again.' : '') ?></p><?php endif ?>
<div class="f"><label for="name">Your name</label><input id="name" name="name" autocomplete="name" maxlength="100" required value="<?= h($v['name']) ?>"<?= $att('name') ?>><?= $err('name') ?></div>
<div class="f"><label for="phone">Phone number</label><input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="30" required value="<?= h($v['phone']) ?>"<?= $att('phone') ?>><?= $err('phone') ?></div>
<div class="f"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="email" maxlength="200" required value="<?= h($v['email']) ?>"<?= $att('email') ?>><?= $err('email') ?></div>
<div class="f"><label for="about">Why would you be good at this?</label><textarea id="about" name="about" maxlength="1500" required<?= $att('about') ?>><?= h($v['about']) ?></textarea><?= $err('about') ?></div>
<div class="f"><label for="link">Link to LinkedIn or your work <small>(optional with a CV)</small></label><input id="link" name="link" type="url" inputmode="url" maxlength="300" value="<?= h($v['link']) ?>"<?= $att('link') ?>><?= $err('link') ?></div>
<div class="f"><label for="cv">CV <small>(PDF or Word, up to 5 MB)</small></label><input id="cv" name="cv" type="file" accept=".pdf,.doc,.docx"<?= $att('cv') ?>><?= $err('cv') ?></div>
<div class="trap" aria-hidden="true"><label for="company">Leave this empty</label><input id="company" name="company" tabindex="-1" autocomplete="off"></div>
<button>Send application</button>
<p class="fine">For people aged 18 or over. By sending this, you agree that we may use your details to consider you for work at ownwAIre. We delete them after <?= KEEP_MONTHS ?> months. <a href="/privacy.html">Privacy policy</a></p>
</form>
<?php endif ?>
</div></div>
<?php endif ?>
<footer><div class="in"><a class="brand" href="/">ownwAIre</a><a href="/#how">How it works</a><a href="/#questions">Questions</a><a href="/chai-break/">Chai Break</a><a href="/about.html">About</a><a href="/careers/" aria-current="page">Careers</a><a href="/privacy.html">Privacy policy</a></div></footer>
<script src="/nav.js?v=4" defer></script>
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
