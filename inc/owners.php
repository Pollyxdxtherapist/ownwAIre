<?php
// The owners list in /admin/: business owners we want to sell to, what happened with each, and when to follow up.
declare(strict_types=1);
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }

const STAGES = ['new' => 'New', 'contacted' => 'Contacted', 'call' => 'Call booked', 'demo' => 'Demo booked', 'offer' => 'Offer sent', 'won' => 'Customer', 'no' => 'Not interested'];
const SYSTEMS = ['' => 'Not known', 'tally' => 'Tally', 'sap' => 'SAP', 'zoho' => 'Zoho', 'other' => 'Another system', 'none' => 'No system'];

// Last 10 digits, so that +91 98765 43210 and 098765 43210 are the same number
function tail(string $phone): string { return substr((string) preg_replace('/\D/', '', $phone), -10); }
function wa_number(string $phone): string {
    $n = (string) preg_replace('/\D/', '', $phone);
    return strlen($n) === 10 ? "91$n" : (strlen($n) === 11 && $n[0] === '0' ? '91' . substr($n, 1) : $n);
}
function add_log(int $owner, array $me, string $text): void {
    q('INSERT INTO owner_log(owner,at,who,who_name,text) VALUES(?,?,?,?,?)', [$owner, time(), $me['id'], $me['name'], $text]);
}

// The chosen follow-up day as YYYY-MM-DD, '' for no reminder, or null when the date is not usable.
// A date that was just typed counts even when another choice is still marked.
function follow_up(array $in, string $now): ?string {
    $w = is_string($in['when'] ?? null) ? $in['when'] : '';
    $d = is_string($in['date'] ?? null) ? $in['date'] : '';
    if ($d !== '' && $d !== $now) $w = 'date';
    if (in_array($w, ['1', '3', '7'], true)) return date('Y-m-d', strtotime("+$w days"));
    if ($w === 'none') return '';
    if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $d, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) return null;
    return $d < date('Y-m-d') || $d > date('Y-m-d', strtotime('+2 years')) ? null : $d;
}

function next_text(array $o): string {
    if ($o['stage'] === 'no') return '';
    if ($o['next'] === '') return 'No reminder';
    $days = (int) round((strtotime($o['next']) - strtotime(date('Y-m-d'))) / 86400);
    return match (true) {
        $days < -1 => 'Follow-up ' . -$days . ' days late',
        $days === -1 => 'Follow-up 1 day late',
        $days === 0 => 'Follow up today',
        $days === 1 => 'Follow up tomorrow',
        default => 'Follow up ' . date(date('Y') === substr($o['next'], 0, 4) ? 'D j M' : 'j M Y', strtotime($o['next'])),
    };
}

// Handles a sent form. Returns [message, typed values] when something needs fixing; otherwise it goes to another page.
function owners_post(string $act, array $me, bool $boss, callable $go): array {
    $id = is_string($_POST['id'] ?? null) ? (int) $_POST['id'] : 0;
    $o = $id ? q('SELECT * FROM owners WHERE id=?', [$id])->fetch() : null;
    if ($id && !$o) $go('?owners=1');

    if ($act === 'owner') {
        $v = ['id' => $id];
        foreach (['business' => 120, 'name' => 100, 'phone' => 30, 'email' => 200, 'city' => 80, 'source' => 120] as $k => $max) $v[$k] = mb_substr(clean($_POST[$k] ?? ''), 0, $max);
        $v['system'] = is_string($_POST['system'] ?? null) && isset(SYSTEMS[$_POST['system']]) ? $_POST['system'] : '';
        $t = tail($v['phone']);
        if ($v['business'] === '') return ['Please enter the business name.', $v];
        if ($v['phone'] !== '' && strlen($t) < 10) return ['Please enter a phone number with at least 10 digits, or leave it empty.', $v];
        if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) return ['Please enter a full email address, or leave it empty.', $v];
        if ($t !== '' && ($same = q('SELECT id,business,stage FROM owners WHERE tail=? AND id<>?', [$t, $id])->fetch())) {
            return ["This phone number is already on the list: {$same['business']} (" . STAGES[$same['stage']] . ').', $v + ['same' => $same['id']]];
        }
        $args = [$v['business'], $v['name'], $v['phone'], $t, $v['email'], $v['city'], $v['system'], $v['source']];
        if ($id) {
            q('UPDATE owners SET business=?,name=?,phone=?,tail=?,email=?,city=?,system=?,source=? WHERE id=?', [...$args, $id]);
            $go("?owner=$id&saved=1");
        }
        q("INSERT INTO owners(business,name,phone,tail,email,city,system,source,stage,next,at,touched) VALUES(?,?,?,?,?,?,?,?,'new',?,?,?)", [...$args, date('Y-m-d'), time(), time()]);
        $id = (int) db()->lastInsertId();
        add_log($id, $me, 'Added to the list');
        $go("?owner=$id&saved=1");
    }
    if ($act === 'update' && $o) {
        $stage = is_string($_POST['stage'] ?? null) && isset(STAGES[$_POST['stage']]) ? $_POST['stage'] : $o['stage'];
        $text = mb_substr(clean($_POST['text'] ?? '', true), 0, 3000);
        $next = $stage === 'no' ? '' : follow_up($_POST, $o['next']);
        if ($next === null) return ['Please choose a follow-up date from today onwards.', ['text' => $text, 'stage' => $stage]];
        $line = $stage !== $o['stage'] ? STAGES[$o['stage']] . ' → ' . STAGES[$stage] : '';
        q('UPDATE owners SET stage=?,next=?,touched=? WHERE id=?', [$stage, $next, time(), $id]);
        if ($line !== '' || $text !== '') add_log($id, $me, trim("$line\n$text"));
        $go("?owner=$id&saved=1");
    }
    if ($act === 'delowner' && $o && $boss) {
        if (($_POST['sure'] ?? '') !== '1') $go("?owner=$id&sure=1");
        q('DELETE FROM owner_log WHERE owner=?', [$id]);
        q('DELETE FROM owners WHERE id=?', [$id]);
        $go('?owners=1&deleted=1');
    }
    $go('?owners=1');
}

function owner_fields(array $v): void { ?>
<label for="business">Business name</label><input id="business" name="business" maxlength="120" required value="<?= h($v['business'] ?? '') ?>">
<label for="name">Owner's name</label><input id="name" name="name" maxlength="100" value="<?= h($v['name'] ?? '') ?>">
<label for="phone">Phone</label><input id="phone" name="phone" type="tel" maxlength="30" value="<?= h($v['phone'] ?? '') ?>">
<label for="email">Email <small>(optional)</small></label><input id="email" name="email" type="email" maxlength="200" value="<?= h($v['email'] ?? '') ?>">
<label for="city">City</label><input id="city" name="city" maxlength="80" value="<?= h($v['city'] ?? '') ?>">
<label for="system">System they use now</label><select id="system" name="system"><?php foreach (SYSTEMS as $k => $t): ?><option value="<?= $k ?>"<?= ($v['system'] ?? '') === $k ? ' selected' : '' ?>><?= $t ?></option><?php endforeach ?></select>
<label for="source">How we found them <small>(optional, such as a friend or an event)</small></label><input id="source" name="source" maxlength="120" value="<?= h($v['source'] ?? '') ?>">
<?php }

// $bad holds what was typed when a form needs fixing
function owners_page(array $me, bool $boss, string $csrf, string $tabs, callable $when, ?array $bad): void {
    if (isset($_GET['addowner']) || ($bad && isset($bad['business']) && !$bad['id'])): ?>
<p><a href="/admin/?owners=1">All owners</a></p>
<h1>Add an owner</h1>
<?php if (isset($bad['same'])): ?><p><a href="/admin/?owner=<?= (int) $bad['same'] ?>">Open the one on the list</a></p><?php endif ?>
<form method="post" action="/admin/" class="job"><?= $csrf ?><?php owner_fields($bad ?? []) ?>
<button name="do" value="owner">Add owner</button></form>
<?php return; endif;

    $id = $bad ? (int) ($_POST['id'] ?? 0) : (is_string($_GET['owner'] ?? null) ? (int) $_GET['owner'] : 0);
    $o = $id ? q('SELECT * FROM owners WHERE id=?', [$id])->fetch() : null;
    if ($o):
        $log = q('SELECT * FROM owner_log WHERE owner=? ORDER BY id DESC', [$id])->fetchAll();
        $stage = $bad['stage'] ?? $o['stage'];
        $ahead = $o['next'] > date('Y-m-d');
        $pick = $ahead ? 'date' : '3';
        $fix = isset($bad['business']); ?>
<p><a href="/admin/?owners=1">All owners</a></p>
<?php if (isset($_GET['saved'])): ?><p class="good" role="status">Saved.</p><?php endif ?>
<h1><?= h($o['business']) ?></h1>
<p class="soft"><?= h(implode(' · ', array_filter([$o['name'], $o['city'], $o['system'] !== '' ? SYSTEMS[$o['system']] : ''], fn($x) => $x !== ''))) ?></p>
<p class="next"><span class="tag s-<?= $o['stage'] ?>"><?= STAGES[$o['stage']] ?></span> <?= next_text($o) ?></p>
<?php if ($o['phone'] !== '' || $o['email'] !== ''): ?><ul class="do"><?php if ($o['phone'] !== ''): ?><li><a href="tel:<?= h((string) preg_replace('/[^\d+]/', '', $o['phone'])) ?>">Call <?= h($o['phone']) ?></a></li><li><a href="https://wa.me/<?= h(wa_number($o['phone'])) ?>" rel="noopener noreferrer" target="_blank">WhatsApp</a></li><?php endif ?><?php if ($o['email'] !== ''): ?><li><a href="mailto:<?= h($o['email']) ?>"><?= h($o['email']) ?></a></li><?php endif ?></ul><?php endif ?>
<form method="post" action="/admin/" class="box"><?= $csrf ?><input type="hidden" name="id" value="<?= $id ?>">
<label for="text">What happened?</label><textarea id="text" name="text" maxlength="3000"><?= h($bad['text'] ?? '') ?></textarea>
<label for="stage">Stage</label><select id="stage" name="stage"><?php foreach (STAGES as $k => $t): ?><option value="<?= $k ?>"<?= $stage === $k ? ' selected' : '' ?>><?= $t ?></option><?php endforeach ?></select>
<fieldset class="next-up"><legend>Follow up</legend><?php foreach (['1' => 'Tomorrow', '3' => 'In 3 days', '7' => 'In 7 days', 'none' => 'No reminder', 'date' => 'On this date'] as $k => $t): ?><label><input type="radio" name="when" value="<?= $k ?>"<?= $pick === (string) $k ? ' checked' : '' ?>><?= $t ?></label><?php endforeach ?>
<input type="date" name="date" aria-label="Follow-up date" min="<?= date('Y-m-d') ?>" value="<?= $ahead ? $o['next'] : '' ?>"></fieldset>
<button name="do" value="update">Save</button></form>
<h2>History</h2>
<ul class="log"><?php foreach ($log as $l): ?><li><span class="soft"><?= $when((int) $l['at']) ?> · <?= (int) $l['who'] === $me['id'] ? 'You' : h($l['who_name']) ?></span><br><?= nl2br(h($l['text'])) ?></li><?php endforeach ?></ul>
<details<?= $fix ? ' open' : '' ?>><summary>Edit details</summary>
<?php if (isset($bad['same'])): ?><p><a href="/admin/?owner=<?= (int) $bad['same'] ?>">Open the one on the list</a></p><?php endif ?>
<form method="post" action="/admin/" class="job"><?= $csrf ?><input type="hidden" name="id" value="<?= $id ?>"><?php owner_fields($fix ? $bad : $o) ?>
<button name="do" value="owner">Save details</button></form></details>
<?php if ($boss): ?><form method="post" action="/admin/" class="del"><?= $csrf ?><input type="hidden" name="id" value="<?= $id ?>">
<?php if (isset($_GET['sure'])): ?><input type="hidden" name="sure" value="1"><p>Delete this owner and the history? This cannot be undone.</p><button class="red" name="do" value="delowner">Yes, delete</button> <a href="/admin/?owner=<?= $id ?>">Keep it</a>
<?php else: ?><button class="plain" name="do" value="delowner">Delete owner</button><?php endif ?></form><?php endif ?>
<?php return; endif;

    $today = date('Y-m-d');
    $views = ['due' => ['To do', "stage<>'no' AND next<>'' AND next<='$today'"], 'open' => ['Open', "stage NOT IN('won','no')"], 'won' => ['Customers', "stage='won'"], 'no' => ['Not interested', "stage='no'"]];
    $n = [];
    foreach ($views as $k => $x) $n[$k] = (int) q("SELECT COUNT(*) FROM owners WHERE $x[1]")->fetchColumn();
    $s = is_string($_GET['show'] ?? null) && isset($views[$_GET['show']]) ? $_GET['show'] : ($n['due'] ? 'due' : 'open');
    $find = mb_substr(clean($_GET['find'] ?? ''), 0, 80);
    $page = max(1, is_string($_GET['page'] ?? null) ? (int) $_GET['page'] : 1);
    $where = $views[$s][1];
    $args = [];
    if ($find !== '') {
        $like = '%' . strtr($find, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
        $where = "(business LIKE ? ESCAPE '\\' OR name LIKE ? ESCAPE '\\' OR city LIKE ? ESCAPE '\\'";
        $args = [$like, $like, $like];
        if (strlen($d = tail($find)) >= 4) { $where .= ' OR tail LIKE ?'; $args[] = "%$d%"; }
        $where .= ')';
    }
    $total = (int) q("SELECT COUNT(*) FROM owners WHERE $where", $args)->fetchColumn();
    $order = in_array($s, ['won', 'no'], true) || $find !== '' ? 'touched DESC' : "next='', next, touched";
    $rows = q("SELECT * FROM owners WHERE $where ORDER BY $order, id LIMIT 50 OFFSET " . ($page - 1) * 50, $args)->fetchAll();
    $link = '/admin/?owners=1&amp;' . ($find !== '' ? 'find=' . h(rawurlencode($find)) : "show=$s"); ?>
<?= $tabs ?>
<?php if (isset($_GET['deleted'])): ?><p class="good" role="status">Deleted.</p><?php endif ?>
<p><a class="btn" href="/admin/?addowner=1">Add an owner</a></p>
<nav class="pills" aria-label="Show"><?php foreach ($views as $k => $x): ?><a href="/admin/?owners=1&amp;show=<?= $k ?>"<?= $find === '' && $s === $k ? ' aria-current="page"' : '' ?>><?= $x[0] ?> <?= $n[$k] ?></a><?php endforeach ?></nav>
<form method="get" action="/admin/" class="find" role="search"><input type="hidden" name="owners" value="1"><input type="search" name="find" aria-label="Find a business, name, city or phone" placeholder="Name, city or phone" maxlength="80" value="<?= h($find) ?>"><button>Find</button></form>
<?php if (!$rows): ?><p class="empty"><?= $find !== '' ? 'Nobody found.' : ['due' => 'Nobody to follow up today.', 'open' => 'No owners yet. Add the first one.', 'won' => 'No customers yet.', 'no' => 'Nobody here.'][$s] ?></p><?php else: ?>
<ul class="list"><?php foreach ($rows as $o): ?><li><a href="/admin/?owner=<?= $o['id'] ?>"><b><?= h($o['business']) ?></b><span class="tag s-<?= $o['stage'] ?>"><?= STAGES[$o['stage']] ?></span><span class="soft"><?= h(implode(' · ', array_filter([$o['name'], $o['city'], next_text($o)], fn($x) => $x !== ''))) ?></span></a></li><?php endforeach ?></ul>
<?php if ($total > 50): ?><p class="pages"><?php if ($page > 1): ?><a href="<?= $link ?>&amp;page=<?= $page - 1 ?>">Back</a><?php endif ?><?php if ($page * 50 < $total): ?><a href="<?= $link ?>&amp;page=<?= $page + 1 ?>">More</a><?php endif ?></p><?php endif ?>
<?php endif ?>
<p class="soft foot">Owners marked Not interested are deleted after <?= KEEP_MONTHS ?> months.</p>
<?php }
