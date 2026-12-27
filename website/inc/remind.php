<?php
// Emails today's number of follow-ups once a day, from 8 am. Hostinger runs this every hour, so a failed email is tried again.
declare(strict_types=1);
if (isset($_SERVER['REMOTE_ADDR']) || isset($_SERVER['HTTP_HOST'])) { http_response_code(404); exit; }
require __DIR__ . '/store.php';

$today = date('Y-m-d');
if ((int) date('G') < 8 && !getenv('REMIND_NOW')) exit;
if (q("SELECT v FROM meta WHERE k='reminded'")->fetchColumn() === $today) exit;
$n = (int) q("SELECT COUNT(*) FROM owners WHERE stage<>'no' AND next<>'' AND next<=?", [$today])->fetchColumn();
$ok = true;
if ($n) {
    $m = mail_settings();
    if (!$m) exit;
    $what = $n === 1 ? '1 owner' : "$n owners";
    $to = array_merge([$m['to']], q("SELECT email FROM team WHERE email<>'' AND hash<>''")->fetchAll(PDO::FETCH_COLUMN));
    foreach (array_unique($to) as $i => $a) {
        $sent = send_mail($a, "Follow up with $what today", "You have $what to follow up today.\r\n\r\nSee the list: https://ownwaire.com/admin/?owners=1\r\n");
        if ($i === 0) $ok = $sent;   // only a failure to the main address is tried again, so nobody gets it twice
    }
}
if ($ok) q("REPLACE INTO meta VALUES('reminded',?)", [$today]);
echo $ok ? "Done: $n\n" : "Not sent\n";
