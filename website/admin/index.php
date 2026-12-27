<?php
// Private portal: the owners list, applications, jobs and team. Whoever runs the portal ("boss") signs in as "owner" and sees everything;
// people added under Team see only the owners list. Passwords are stored only as hashes, in careers-data/.
declare(strict_types=1);
require dirname(__DIR__) . '/inc/store.php';
require dirname(__DIR__) . '/inc/owners.php';
require dirname(__DIR__) . '/inc/team.php';
header("Content-Security-Policy: default-src 'none'; style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, private');

const IDLE = 86400;   // signed out after a day without use
ini_set('session.use_strict_mode', '1');
ini_set('session.gc_probability', '1');
ini_set('session.gc_divisor', '50');
ini_set('session.gc_maxlifetime', (string) IDLE);
session_save_path(data_dir() . '/sessions');
session_name('__Host-owner');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

$pwFile = data_dir() . '/admin.json';
$setupFile = data_dir() . '/setup.json';
$load = fn(string $f): array => is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
$admin = $load($pwFile);
// Who is signed in: id 0 is the boss, any other id is in the team table. Looked up on every request, so a removed person is out at once.
$me = null;
if (isset($_SESSION['ver'], $_SESSION['uid']) && $_SESSION['ver'] !== '' && time() - ($_SESSION['seen'] ?? 0) < IDLE) {
    $u = $_SESSION['uid'] === 0 ? ['id' => 0, 'name' => 'Admin', 'ver' => $admin['ver'] ?? ''] : q('SELECT id,name,ver FROM team WHERE id=?', [$_SESSION['uid']])->fetch();
    if ($u && $u['ver'] !== '' && hash_equals($u['ver'], $_SESSION['ver'])) $me = $u;
}
$in = $me !== null;
$boss = $in && $me['id'] === 0;
if ($in) $_SESSION['seen'] = time();
// Where to go after signing in, when a link in an email was opened first
$back = '';
foreach (['id', 'owner', 'owners'] as $k) if (is_string($_GET[$k] ?? null) && ctype_digit($_GET[$k])) { $back = "?$k=" . $_GET[$k]; break; }
$go = function (string $to): never { header("Location: /admin/$to", true, 303); exit; };
$signIn = function (int $uid, string $ver): void { session_regenerate_id(true); $_SESSION = ['csrf' => bin2hex(random_bytes(32)), 'uid' => $uid, 'ver' => $ver, 'seen' => time()]; };
$code = is_string($_REQUEST['setup'] ?? null) ? $_REQUEST['setup'] : '';
$setup = $load($setupFile);
$canSet = $code !== '' && $setup && time() < ($setup['expires'] ?? 0) && hash_equals((string) $setup['sha256'], hash('sha256', $code));
$joiner = $code !== '' && !$canSet ? q("SELECT * FROM team WHERE setup=? AND setup<>'' AND expires>?", [hash('sha256', $code), time()])->fetch() : false;
$login = clean($_POST['login'] ?? '');
$typed = null;
$msg = '';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$act = $post && is_string($_POST['do'] ?? null) ? $_POST['do'] : '';

if ($post && !hash_equals($_SESSION['csrf'], is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '')) { $msg = 'This page was open too long. Please try again.'; $act = ''; }

if ($act === 'set' && ($canSet || $joiner)) {
    $p = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (mb_strlen($p) < 12) $msg = 'Please use at least 12 letters or numbers.';
    elseif (strlen($p) > 72) $msg = 'Please use a shorter password.';
    elseif ($p !== ($_POST['again'] ?? '')) $msg = 'The two passwords are not the same.';
    elseif ($joiner) {
        $ver = bin2hex(random_bytes(16));
        q("UPDATE team SET hash=?,ver=?,setup='',expires=0 WHERE id=?", [password_hash($p, PASSWORD_BCRYPT, ['cost' => 12]), $ver, $joiner['id']]);
        $signIn((int) $joiner['id'], $ver);
        $go('');
    } else {
        $admin = ['hash' => password_hash($p, PASSWORD_BCRYPT, ['cost' => 12]), 'ver' => bin2hex(random_bytes(16))];
        if (file_put_contents("$pwFile.new", json_encode($admin), LOCK_EX) && chmod("$pwFile.new", 0600) && rename("$pwFile.new", $pwFile)) {
            unlink($setupFile);
            $signIn(0, $admin['ver']);
            $go('');
        }
        $msg = 'The password was not saved. Please try again.';
    }
} elseif ($act === 'signin' && !$in) {
    if (hits('login', 900) >= 6 || hits('login', 3600, true) >= 60) $msg = 'Too many tries. Please wait 15 minutes.';
    else {
        hit('login');
        $p = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        // An empty name means the boss, who used to sign in with a password alone
        $name = mb_strtolower($login);
        $u = $name === '' || $name === 'owner' ? ($admin ? ['id' => 0] + $admin : null) : q("SELECT id,hash,ver FROM team WHERE login=? AND hash<>''", [$name])->fetch();
        // Checked against a made-up hash for unknown names, so that both take the same time
        if (password_verify($p, $u ? $u['hash'] : '$2y$12$abcdefghijklmnopqrstuuGx1y0bO1yT0yq0m3nq0kq1b3s5v7x9y') && $u) { q("DELETE FROM hits WHERE kind='login' AND who=?", [who()]); $signIn((int) $u['id'], $u['ver']); $go($back); }
        $msg = 'That name or password is not right.';
    }
} elseif ($in && $act === 'signout') {
    $_SESSION = [];
    session_destroy();
    $go('');
} elseif ($in && in_array($act, ['owner', 'update', 'delowner'], true)) {
    [$msg, $typed] = owners_post($act, $me, $boss, $go);
} elseif ($boss && in_array($act, ['person', 'newlink', 'remove'], true)) {
    [$msg, $typed] = team_post($act, $go);
} elseif ($boss && ($act === 'job' || $act === 'deljob')) {
    $id = (int) ($_POST['id'] ?? 0);
    if ($act === 'deljob') {
        if (($_POST['sure'] ?? '') !== '1') $go("?edit=$id&sure=1");
        q('DELETE FROM jobs WHERE id=?', [$id]);
        $go('?jobs=1&deleted=1');
    }
    $draft = ['id' => $id, 'title' => mb_substr(clean($_POST['title'] ?? ''), 0, 100), 'place' => mb_substr(clean($_POST['place'] ?? ''), 0, 100), 'terms' => mb_substr(clean($_POST['terms'] ?? ''), 0, 150), 'about' => mb_substr(clean($_POST['about'] ?? '', true), 0, 5000), 'open' => ($_POST['open'] ?? '') === '1' ? 1 : 0];
    if ($draft['title'] === '' || $draft['about'] === '') $msg = 'Please fill in the job title and description.';
    else {
        $args = [$draft['title'], $draft['place'], $draft['terms'], $draft['about'], $draft['open']];
        if ($id) q('UPDATE jobs SET title=?,place=?,terms=?,about=?,open=? WHERE id=?', [...$args, $id]);
        else q('INSERT INTO jobs(title,place,terms,about,open,at) VALUES(?,?,?,?,?,?)', [...$args, time()]);
        $go('?jobs=1&saved=1');
    }
} elseif ($boss && $act !== '') {
    $a = q('SELECT * FROM applications WHERE id=?', [(int) ($_POST['id'] ?? 0)])->fetch();
    if (!$a) $go('');
    if ($act === 'save' && isset(STATUSES[$_POST['status'] ?? ''])) {
        q('UPDATE applications SET status=?, note=? WHERE id=?', [$_POST['status'], mb_substr(mb_scrub((string) ($_POST['note'] ?? '')), 0, 4000), $a['id']]);
        $go("?id={$a['id']}&saved=1");
    }
    if ($act === 'delete' && ($_POST['sure'] ?? '') === '1') {
        if ($a['cv'] !== '') @unlink(data_dir() . '/cv/' . $a['cv']);
        q('DELETE FROM applications WHERE id=?', [$a['id']]);
        $go('?deleted=1');
    }
    if ($act === 'delete') $go("?id={$a['id']}&sure=1");
}

if ($boss && isset($_GET['cv'])) {
    $a = q('SELECT name,cv FROM applications WHERE id=?', [(int) $_GET['cv']])->fetch();
    $f = $a && $a['cv'] !== '' ? data_dir() . '/cv/' . $a['cv'] : '';
    if ($f === '' || !is_file($f)) { http_response_code(404); exit('This CV is no longer here.'); }
    $ext = pathinfo($f, PATHINFO_EXTENSION);
    $name = trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $a['name']), '-') ?: 'applicant';
    header('Content-Type: ' . ['pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'][$ext]);
    header("Content-Disposition: attachment; filename=\"CV-$name.$ext\"");
    header('Content-Length: ' . filesize($f));
    readfile($f);
    exit;
}

$csrf = '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
$when = fn(int $t): string => date(date('Y') === date('Y', $t) ? 'j M, g:i a' : 'j M Y', $t);
$tag = fn(string $s): string => "<span class=\"tag $s\">" . h(STATUSES[$s]) . '</span>';
$one = $boss && isset($_GET['id']) ? q('SELECT * FROM applications WHERE id=?', [(int) $_GET['id']])->fetch() : null;
$edit = $draft ?? null;
if ($boss && !$edit && isset($_GET['edit'])) {
    $edit = $_GET['edit'] === 'new' ? ['id' => 0, 'title' => '', 'place' => '', 'terms' => '', 'about' => '', 'open' => 1] : q('SELECT * FROM jobs WHERE id=?', [(int) $_GET['edit']])->fetch();
}
$tab = match (true) {
    !$boss || isset($_GET['owners']) || isset($_GET['owner']) || isset($_GET['addowner']) || in_array($act, ['owner', 'update'], true) => 'Owners',
    isset($_GET['team']) || $act === 'person' => 'Team',
    $edit || isset($_GET['jobs']) => 'Jobs',
    default => 'Applications',
};
$tabs = '<nav class="tabs" aria-label="Main">';
foreach ($boss ? ['Applications' => '', 'Jobs' => '?jobs=1', 'Owners' => '?owners=1', 'Team' => '?team=1'] : ['Owners' => ''] as $t => $u) $tabs .= "<a href=\"/admin/$u\"" . ($tab === $t ? ' aria-current="page"' : '') . ">$t</a>";
$tabs .= '</nav>';
$signName = $joiner ? $joiner['login'] : 'owner';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $in ? $tab : 'Sign in' ?> | ownwAIre</title>
<link rel="icon" type="image/png" href="/icon.png">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anek+Latin:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="/admin/admin.css?v=4">
</head>
<body>
<header><a class="brand" href="/admin/">ownw<b>AI</b>re</a><?php if ($in): ?><form method="post" action="/admin/"><?= $csrf ?><button class="plain" name="do" value="signout">Sign out</button></form><?php endif ?></header>
<main>
<?php if ($msg !== ''): ?><p class="err" role="alert"><?= h($msg) ?></p><?php endif ?>
<?php if ($canSet || $joiner): ?>
<h1>Choose your password</h1>
<p>Your sign-in name is <b><?= h($signName) ?></b>.</p>
<form method="post" action="/admin/" class="narrow"><?= $csrf ?><input type="hidden" name="setup" value="<?= h($code) ?>">
<input class="vh" name="username" autocomplete="username" value="<?= h($signName) ?>" tabindex="-1" aria-hidden="true" readonly>
<label for="password">New password, at least 12 letters or numbers</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="12" required>
<label for="again">The same password again</label><input id="again" name="again" type="password" autocomplete="new-password" minlength="12" required>
<button name="do" value="set">Save and sign in</button></form>
<?php elseif (!$in): ?>
<h1>Sign in</h1>
<?php if ($code !== ''): ?><p class="err">This setup link has been used or has expired.</p><?php endif ?>
<form method="post" action="/admin/<?= $back ?>" class="narrow"><?= $csrf ?>
<label for="login">Sign-in name</label><input id="login" name="login" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="40" value="<?= h($login) ?>">
<label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required>
<button name="do" value="signin">Sign in</button></form>
<?php elseif ($tab === 'Owners'): owners_page($me, $boss, $csrf, $tabs, $when, $typed); ?>
<?php elseif ($tab === 'Team'): team_page($csrf, $tabs, $typed); ?>
<?php elseif ($edit): ?>
<p><a href="/admin/?jobs=1">All jobs</a></p>
<h1><?= $edit['id'] ? 'Edit job' : 'Add a job' ?></h1>
<form method="post" action="/admin/" class="job"><?= $csrf ?><input type="hidden" name="id" value="<?= $edit['id'] ?>">
<label for="title">Job title</label><input id="title" name="title" maxlength="100" required value="<?= h($edit['title']) ?>">
<label for="place">Where <small>(optional, such as Surat or Work from home)</small></label><input id="place" name="place" maxlength="100" value="<?= h($edit['place']) ?>">
<label for="terms">Length and pay <small>(optional, such as 3 months, ₹10,000 a month)</small></label><input id="terms" name="terms" maxlength="150" value="<?= h($edit['terms']) ?>">
<label for="about">Job description <small>(start a line with - for a bullet point)</small></label><textarea id="about" name="about" maxlength="5000" required><?= h($edit['about']) ?></textarea>
<fieldset><legend>Show on the careers page?</legend><label><input type="radio" name="open" value="1"<?= $edit['open'] ? ' checked' : '' ?>>Yes, it is open</label><label><input type="radio" name="open" value="0"<?= $edit['open'] ? '' : ' checked' ?>>No, hide it</label></fieldset>
<button name="do" value="job">Save job</button></form>
<?php if ($edit['id']): ?><form method="post" action="/admin/" class="del"><?= $csrf ?><input type="hidden" name="id" value="<?= $edit['id'] ?>">
<?php if (isset($_GET['sure'])): ?><input type="hidden" name="sure" value="1"><p>Delete this job? Applications you already have for it will stay.</p><button class="red" name="do" value="deljob">Yes, delete</button> <a href="/admin/?edit=<?= $edit['id'] ?>">Keep it</a>
<?php else: ?><button class="plain" name="do" value="deljob">Delete job</button><?php endif ?></form><?php endif ?>
<?php elseif ($tab === 'Jobs'): $jobs = q('SELECT j.*, (SELECT COUNT(*) FROM applications a WHERE a.job=j.id) n FROM jobs j ORDER BY open DESC, at DESC, id DESC')->fetchAll(); ?>
<?= $tabs ?>
<?php if (isset($_GET['saved'])): ?><p class="good" role="status">Saved. <a href="/careers/">See the careers page</a></p><?php elseif (isset($_GET['deleted'])): ?><p class="good" role="status">Deleted.</p><?php endif ?>
<p><a class="btn" href="/admin/?edit=new">Add a job</a></p>
<?php if (!$jobs): ?><p class="empty">No jobs yet.</p><?php else: ?><ul class="list"><?php foreach ($jobs as $j): ?><li><a href="/admin/?edit=<?= $j['id'] ?>"><b><?= h($j['title']) ?></b><span class="tag <?= $j['open'] ? 'short' : '' ?>"><?= $j['open'] ? 'Open' : 'Hidden' ?></span><span class="soft"><?= $j['n'] ?> application<?= (int) $j['n'] === 1 ? '' : 's' ?></span></a></li><?php endforeach ?></ul><?php endif ?>
<?php elseif ($one): $wa = wa_number($one['phone']); ?>
<p><a href="/admin/">All applications</a></p>
<?php if (isset($_GET['saved'])): ?><p class="good" role="status">Saved.</p><?php endif ?>
<h1><?= h($one['name']) ?></h1>
<p class="soft"><?= h(applied_for($one)) ?> · <?= $when((int) $one['at']) ?></p>
<ul class="do"><li><a href="tel:<?= h((string) preg_replace('/[^\d+]/', '', $one['phone'])) ?>">Call <?= h($one['phone']) ?></a></li><li><a href="https://wa.me/<?= h($wa) ?>" rel="noopener noreferrer" target="_blank">WhatsApp</a></li><li><a href="mailto:<?= h($one['email']) ?>"><?= h($one['email']) ?></a></li></ul>
<h2>Why they would be good at this</h2><p class="text"><?= nl2br(h($one['about'])) ?></p>
<?php if ($one['cv'] !== '' || $one['link'] !== ''): ?><ul class="do"><?php if ($one['cv'] !== ''): ?><li><a class="btn" href="/admin/?cv=<?= $one['id'] ?>">Download CV</a></li><?php endif ?><?php if ($one['link'] !== ''): ?><li><a href="<?= h($one['link']) ?>" rel="noopener noreferrer nofollow" target="_blank"><?= h($one['link']) ?></a></li><?php endif ?></ul><?php endif ?>
<form method="post" action="/admin/" class="box"><?= $csrf ?><input type="hidden" name="id" value="<?= $one['id'] ?>">
<fieldset><legend>Decision</legend><?php foreach (STATUSES as $k => $t): ?><label><input type="radio" name="status" value="<?= $k ?>"<?= $one['status'] === $k ? ' checked' : '' ?>><?= h($t) ?></label><?php endforeach ?></fieldset>
<label for="note">Private note</label><textarea id="note" name="note" maxlength="4000"><?= h($one['note']) ?></textarea>
<button name="do" value="save">Save</button></form>
<form method="post" action="/admin/" class="del"><?= $csrf ?><input type="hidden" name="id" value="<?= $one['id'] ?>">
<?php if (isset($_GET['sure'])): ?><input type="hidden" name="sure" value="1"><p>Delete this application and its CV? This cannot be undone.</p><button class="red" name="do" value="delete">Yes, delete</button> <a href="/admin/?id=<?= $one['id'] ?>">Keep it</a>
<?php else: ?><button class="plain" name="do" value="delete">Delete application</button><?php endif ?></form>
<?php else:
    $n = q('SELECT status, COUNT(*) FROM applications GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
    $s = isset(STATUSES[$_GET['show'] ?? '']) ? $_GET['show'] : '';
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $total = $s === '' ? array_sum($n) : ($n[$s] ?? 0);
    $rows = q('SELECT id,at,name,area,job_title,status,cv FROM applications' . ($s === '' ? '' : ' WHERE status=?') . ' ORDER BY at DESC, id DESC LIMIT 50 OFFSET ' . ($page - 1) * 50, $s === '' ? [] : [$s])->fetchAll(); ?>
<?= $tabs ?>
<?php if (alert_failed()): ?><p class="err">The last email could not be sent. Please check here and under Owners yourself.</p><?php endif ?>
<?php if (isset($_GET['deleted'])): ?><p class="good" role="status">Deleted.</p><?php endif ?>
<nav class="pills" aria-label="Show"><a href="/admin/"<?= $s === '' ? ' aria-current="page"' : '' ?>>All <?= array_sum($n) ?></a><?php foreach (STATUSES as $k => $t): ?><a href="/admin/?show=<?= $k ?>"<?= $s === $k ? ' aria-current="page"' : '' ?>><?= h($t) ?> <?= $n[$k] ?? 0 ?></a><?php endforeach ?></nav>
<?php if (!$rows): ?><p class="empty">Nothing here yet. New applications from <a href="/careers/">the careers page</a> appear here.</p><?php else: ?>
<ul class="list"><?php foreach ($rows as $a): ?><li><a href="/admin/?id=<?= $a['id'] ?>"><b><?= h($a['name']) ?></b><?= $tag($a['status']) ?><span class="soft"><?= h(applied_for($a)) ?> · <?= $when((int) $a['at']) ?><?= $a['cv'] !== '' ? ' · CV' : '' ?></span></a></li><?php endforeach ?></ul>
<?php if ($total > 50): ?><p class="pages"><?php if ($page > 1): ?><a href="/admin/?show=<?= $s ?>&amp;page=<?= $page - 1 ?>">Newer</a><?php endif ?><?php if ($page * 50 < $total): ?><a href="/admin/?show=<?= $s ?>&amp;page=<?= $page + 1 ?>">Older</a><?php endif ?></p><?php endif ?>
<?php endif ?>
<p class="soft foot">Applications are deleted after <?= KEEP_MONTHS ?> months.</p>
<?php endif ?>
</main>
</body>
</html>
