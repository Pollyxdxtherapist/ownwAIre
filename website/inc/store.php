<?php
// Jobs, applications, the owners list and the team: storage shared by /careers/ and /admin/.
// Everything is kept in careers-data/, next to the web folder and never inside it, so no web address reaches it.
declare(strict_types=1);
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }

const KEEP_MONTHS = 12;               // the privacy policy and the careers page promise this
const MAX_CV = 5 * 1024 * 1024;
const AREAS = ['build' => 'Building the product', 'sell' => 'Sales and marketing', 'help' => 'Helping customers', 'other' => 'Something else'];
const STATUSES = ['new' => 'New', 'short' => 'Shortlisted', 'no' => 'Not a fit'];
date_default_timezone_set('Asia/Kolkata');

function data_dir(): string {
    static $d = null;
    if ($d === null) {
        $d = getenv('CAREERS_DATA') ?: dirname(__DIR__, 2) . '/careers-data';
        foreach ([$d, "$d/cv", "$d/sessions"] as $x) {
            if (!is_dir($x) && !@mkdir($x, 0700, true) && !is_dir($x)) throw new RuntimeException('No storage folder');
        }
    }
    return $d;
}

function db(): PDO {
    static $p = null;
    if ($p === null) {
        $f = data_dir() . '/applications.sqlite';
        $p = new PDO("sqlite:$f", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        @chmod($f, 0600);
        $p->exec('PRAGMA busy_timeout=5000; PRAGMA secure_delete=ON');
        $p->exec("CREATE TABLE IF NOT EXISTS applications(id INTEGER PRIMARY KEY, at INTEGER NOT NULL, name TEXT NOT NULL, email TEXT NOT NULL, phone TEXT NOT NULL,
            area TEXT NOT NULL, link TEXT NOT NULL, about TEXT NOT NULL, cv TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'new', note TEXT NOT NULL DEFAULT '');
            CREATE TABLE IF NOT EXISTS hits(kind TEXT NOT NULL, who TEXT NOT NULL, at INTEGER NOT NULL);
            CREATE TABLE IF NOT EXISTS meta(k TEXT PRIMARY KEY, v TEXT NOT NULL)");
        if ((int) $p->query('PRAGMA user_version')->fetchColumn() < 5) upgrade($p);
        purge($p);
    }
    return $p;
}

// Brings older storage up to date, one step at a time. Each step runs once.
function upgrade(PDO $p): void {
    $p->exec('BEGIN IMMEDIATE');
    if ((int) $p->query('PRAGMA user_version')->fetchColumn() < 1) {
        $p->exec("CREATE TABLE jobs(id INTEGER PRIMARY KEY AUTOINCREMENT, at INTEGER NOT NULL, title TEXT NOT NULL, place TEXT NOT NULL, terms TEXT NOT NULL, about TEXT NOT NULL, open INTEGER NOT NULL);
            ALTER TABLE applications ADD COLUMN job INTEGER NOT NULL DEFAULT 0;
            ALTER TABLE applications ADD COLUMN job_title TEXT NOT NULL DEFAULT ''");
        $p->prepare('INSERT INTO jobs(at,title,place,terms,about,open) VALUES(?,?,?,?,?,1)')->execute([time(), 'Sales intern', '', '', 'Help us reach business owners, show them ownwAIre and book demo calls.']);
        $p->exec('PRAGMA user_version=1');
    }
    // Full description for the first job, unless the owner has already changed it
    if ((int) $p->query('PRAGMA user_version')->fetchColumn() < 2) {
        $p->prepare('UPDATE jobs SET about=? WHERE id=1 AND about=?')->execute([<<<'JD'
            Help business owners in India discover ownwAIre, AI software that works with the ERP they already have.

            What you will do
            - Find owner-run businesses that want more from their ERP
            - Call and message owners, and book demos
            - Join demos and note what owners ask for
            - Keep our contact list up to date

            What you need
            - You enjoy talking to people
            - You keep going after a "no"
            - You speak English and at least one Indian language

            What you will learn
            - How to sell AI software, from first call to demo
            - How owners run their businesses
            JD, 'Help us reach business owners, show them ownwAIre and book demo calls.']);
        $p->exec('PRAGMA user_version=2');
    }
    if ((int) $p->query('PRAGMA user_version')->fetchColumn() < 3) {
        $p->exec("UPDATE jobs SET place='Work from home' WHERE id=1 AND place=''; UPDATE jobs SET terms='3 months' WHERE id=1 AND terms=''");
        $p->exec('PRAGMA user_version=3');
    }
    if ((int) $p->query('PRAGMA user_version')->fetchColumn() < 4) {
        $p->exec("CREATE TABLE owners(id INTEGER PRIMARY KEY AUTOINCREMENT, at INTEGER NOT NULL, touched INTEGER NOT NULL, business TEXT NOT NULL, name TEXT NOT NULL, phone TEXT NOT NULL, tail TEXT NOT NULL,
                email TEXT NOT NULL, city TEXT NOT NULL, system TEXT NOT NULL, source TEXT NOT NULL, stage TEXT NOT NULL, next TEXT NOT NULL);
            CREATE TABLE owner_log(id INTEGER PRIMARY KEY AUTOINCREMENT, owner INTEGER NOT NULL, at INTEGER NOT NULL, who INTEGER NOT NULL, who_name TEXT NOT NULL, text TEXT NOT NULL);
            CREATE INDEX owner_log_owner ON owner_log(owner);
            CREATE TABLE team(id INTEGER PRIMARY KEY AUTOINCREMENT, at INTEGER NOT NULL, name TEXT NOT NULL, login TEXT NOT NULL UNIQUE, email TEXT NOT NULL,
                hash TEXT NOT NULL, ver TEXT NOT NULL, setup TEXT NOT NULL, expires INTEGER NOT NULL)");
        $p->exec('PRAGMA user_version=4');
    }
    // Nemi is the product, ownwAIre is the company
    if ((int) $p->query('PRAGMA user_version')->fetchColumn() < 5) {
        $p->exec("UPDATE jobs SET about=REPLACE(about,'discover ownwAIre, AI software that works with the ERP they already have.','discover Nemi, our AI agent that works with the ERP they already have.')");
        $p->exec('PRAGMA user_version=5');
    }
    $p->exec('COMMIT');
}

function q(string $sql, array $args = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($args);
    return $s;
}

// Once a day: remove applications and uninterested owners past the promised time, and old visitor marks
function purge(PDO $p): void {
    $last = (int) $p->query("SELECT v FROM meta WHERE k='purged'")->fetchColumn();
    if (time() - $last < 86400) return;
    $p->prepare("REPLACE INTO meta VALUES('purged',?)")->execute([time()]);
    $s = $p->prepare('SELECT id,cv FROM applications WHERE at<?');
    $s->execute([strtotime('-' . KEEP_MONTHS . ' months')]);
    foreach ($s->fetchAll() as $a) {
        if ($a['cv'] !== '') @unlink(data_dir() . '/cv/' . $a['cv']);
        $p->prepare('DELETE FROM applications WHERE id=?')->execute([$a['id']]);
    }
    $s = $p->prepare("DELETE FROM owners WHERE stage='no' AND touched<?");
    $s->execute([strtotime('-' . KEEP_MONTHS . ' months')]);
    if ($s->rowCount()) $p->exec('DELETE FROM owner_log WHERE owner NOT IN (SELECT id FROM owners)');
    $p->prepare('DELETE FROM hits WHERE at<?')->execute([time() - 86400]);
}

// The visitor's address, scrambled with a key that only this server has
function who(): string {
    $f = data_dir() . '/key';
    if (!is_file($f)) { file_put_contents($f, bin2hex(random_bytes(32)), LOCK_EX); chmod($f, 0600); }
    return hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', (string) file_get_contents($f));
}
function hit(string $kind): void { q('INSERT INTO hits VALUES(?,?,?)', [$kind, who(), time()]); }
function hits(string $kind, int $secs, bool $all = false): int {
    return (int) q('SELECT COUNT(*) FROM hits WHERE kind=? AND at>?' . ($all ? '' : ' AND who=?'), array_merge([$kind, time() - $secs], $all ? [] : [who()]))->fetchColumn();
}

// Typed text with hidden characters removed; $lines keeps line breaks
function clean(mixed $x, bool $lines = false): string {
    if (!is_string($x) || !mb_check_encoding($x, 'UTF-8')) return '';
    return trim((string) preg_replace($lines ? '/[^\P{C}\n]/u' : '/\p{C}+/u', '', str_replace("\r\n", "\n", $x)));
}
// What someone applied for. Applications from before the jobs list have a kind of work instead.
function applied_for(array $a): string { return $a['job_title'] !== '' ? $a['job_title'] : (AREAS[$a['area']] ?? ''); }

// A job description as HTML: lines starting with - are bullets, and a line just above bullets is a heading
function jd(string $text): string {
    $out = '';
    $list = false;
    $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn($l) => $l !== ''));
    foreach ($lines as $i => $l) {
        $bullet = fn(string $x): bool => preg_match('/^[-•*]\s/u', $x) === 1;
        if ($bullet($l) !== $list) { $out .= $list ? '</ul>' : '<ul>'; $list = !$list; }
        if ($list) $out .= '<li>' . h(trim((string) preg_replace('/^[-•*]\s+/u', '', $l))) . '</li>';
        elseif ($bullet($lines[$i + 1] ?? '')) $out .= '<h3>' . h(rtrim($l, ':')) . '</h3>';
        else $out .= '<p>' . h($l) . '</p>';
    }
    return $out . ($list ? '</ul>' : '');
}

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

// Which kind of document this really is, by its first bytes; '' when it is none we accept
function cv_type(string $path, string $name): string {
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $top = (string) file_get_contents($path, false, null, 0, 1024);
    $ok = match ($ext) {
        'pdf' => str_contains($top, '%PDF-'),
        'docx' => str_starts_with($top, "PK\x03\x04"),
        'doc' => str_starts_with($top, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"),
        default => false,
    };
    return $ok ? $ext : '';
}

// Email addresses are in careers-data/mail.json: {"to": "...", "from": "..."}; without it, no emails.
function mail_settings(): ?array {
    $f = data_dir() . '/mail.json';
    $m = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
    return is_array($m) && isset($m['to'], $m['from']) ? $m : null;
}
function send_mail(string $to, string $subject, string $body): bool {
    $m = mail_settings();
    if (!$m) return false;
    $head = ['From' => "ownwAIre <{$m['from']}>", 'MIME-Version' => '1.0', 'Content-Type' => 'text/plain; charset=UTF-8', 'Content-Transfer-Encoding' => 'base64', 'Auto-Submitted' => 'auto-generated'];
    $ok = @mail($to, mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n", 9), chunk_split(base64_encode($body)), $head, '-f' . $m['from']);
    if ($to === $m['to']) file_put_contents(data_dir() . '/alert.json', json_encode(['ok' => $ok, 'at' => date('c')]), LOCK_EX);
    return $ok;
}
// Tells the owner about a new application.
// Only the name and the job are emailed; everything else stays in the portal. A failed alert never loses an application.
function alert_owner(int $id, string $name, string $job): void {
    if (!mail_settings()) return;
    $name = trim((string) preg_replace('/\p{C}+/u', ' ', $name));
    send_mail(mail_settings()['to'], "New application: $name", "$name has applied to work at ownwAIre.\r\nJob: $job\r\n\r\nRead it: https://ownwaire.com/admin/?id=$id\r\n");
}
// Whether the last alert could not be sent
function alert_failed(): bool {
    $f = data_dir() . '/alert.json';
    return is_file($f) && (json_decode((string) file_get_contents($f), true)['ok'] ?? true) === false;
}
