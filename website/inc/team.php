<?php
// People who may sign in to /admin/ besides the owner of this portal. They see the owners list and nothing else.
declare(strict_types=1);
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }

// A new one-time link to choose a password. Any earlier password stops working. The link itself is not stored, only its hash.
function team_link(int $id): void {
    $code = bin2hex(random_bytes(24));
    q("UPDATE team SET setup=?,expires=?,hash='',ver='' WHERE id=?", [hash('sha256', $code), time() + 7 * 86400, $id]);
    $_SESSION['link'] = [$id, "https://ownwaire.com/admin/?setup=$code"];
}

function team_post(string $act, callable $go): array {
    if ($act === 'person') {
        $name = mb_substr(clean($_POST['name'] ?? ''), 0, 60);
        $email = mb_substr(clean($_POST['email'] ?? ''), 0, 200);
        if ($name === '') return ['Please enter a name.', ['name' => $name, 'email' => $email]];
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['Please enter a full email address, or leave it empty.', ['name' => $name, 'email' => $email]];
        $base = substr((string) preg_replace('/[^a-z0-9]/', '', strtolower(explode(' ', $name)[0])), 0, 20) ?: 'team';
        $login = $base;
        for ($i = 2; $login === 'owner' || q('SELECT 1 FROM team WHERE login=?', [$login])->fetchColumn(); $i++) $login = $base . $i;
        q("INSERT INTO team(at,name,login,email,hash,ver,setup,expires) VALUES(?,?,?,?,'','','',0)", [time(), $name, $login, $email]);
        team_link((int) db()->lastInsertId());
        $go('?team=1');
    }
    $id = is_string($_POST['id'] ?? null) ? (int) $_POST['id'] : 0;
    if (q('SELECT 1 FROM team WHERE id=?', [$id])->fetchColumn()) {
        if (($_POST['sure'] ?? '') !== '1') $go("?team=1&sure=$id&what=" . ($act === 'newlink' ? 'link' : 'remove'));
        if ($act === 'newlink') team_link($id);
        else q('DELETE FROM team WHERE id=?', [$id]);
    }
    $go('?team=1');
}

function team_page(string $csrf, string $tabs, ?array $bad): void {
    [$linkId, $link] = $_SESSION['link'] ?? [0, ''];
    unset($_SESSION['link']);
    $sure = is_string($_GET['sure'] ?? null) ? (int) $_GET['sure'] : 0; ?>
<?= $tabs ?>
<p class="soft">People here can sign in and use the owners list. They cannot see job applications, jobs or this page.</p>
<?php foreach (q('SELECT * FROM team ORDER BY name')->fetchAll() as $t): $mine = (int) $t['id'] === $sure; ?>
<div class="box"><b class="who"><?= h($t['name']) ?></b><p class="soft">Sign-in name: <?= h($t['login']) ?><?= $t['email'] !== '' ? ' · Reminders to ' . h($t['email']) : '' ?></p>
<?php if ((int) $t['id'] === $linkId): ?><p class="good">Send this link to <?= h($t['name']) ?>. It works once, for 7 days, and is shown only now.</p><p class="code"><?= h($link) ?></p><p><a class="btn" href="https://wa.me/?text=<?= h(rawurlencode("Your ownwAIre sign-in. Open this link to choose a password: $link")) ?>" rel="noopener noreferrer" target="_blank">Send on WhatsApp</a></p>
<?php elseif ($t['hash'] === ''): ?><p class="soft"><?= time() < (int) $t['expires'] ? 'Has not chosen a password yet.' : 'The link has expired. Make a new one.' ?></p><?php endif ?>
<form method="post" action="/admin/" class="acts"><?= $csrf ?><input type="hidden" name="id" value="<?= $t['id'] ?>">
<?php if ($mine): $w = ($_GET['what'] ?? '') === 'link'; ?><input type="hidden" name="sure" value="1"><p><?= $w ? 'Make a new link? The old password and link will stop working.' : 'Remove this person? They will be signed out at once. The notes they wrote will stay.' ?></p><button class="<?= $w ? '' : 'red' ?>" name="do" value="<?= $w ? 'newlink' : 'remove' ?>"><?= $w ? 'Yes, make a new link' : 'Yes, remove' ?></button> <a href="/admin/?team=1">Cancel</a>
<?php else: ?><button class="plain" name="do" value="newlink">New sign-in link</button><button class="plain" name="do" value="remove">Remove</button><?php endif ?></form></div>
<?php endforeach ?>
<form method="post" action="/admin/" class="job add"><?= $csrf ?><h2>Add a person</h2>
<label for="name">Name</label><input id="name" name="name" maxlength="60" required value="<?= h($bad['name'] ?? '') ?>">
<label for="email">Email for daily reminders <small>(optional)</small></label><input id="email" name="email" type="email" maxlength="200" value="<?= h($bad['email'] ?? '') ?>">
<button name="do" value="person">Add and make a sign-in link</button></form>
<?php }
