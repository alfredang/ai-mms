<?php
/**
 * Import this site's MailerLite list into its Hostinger Reach profile (Dec 2026 migration).
 *
 * Opt-outs first: everyone MailerLite holds as unsubscribed, bounced or junk (whole account,
 * any group) is created in Reach with ONLY the tag ML-unsubscribed, never a site tag, so no
 * send segment can reach them, then each is marked unsubscribed. Reach never overwrites an
 * existing contact, so once there they stay unsubscribed whatever adds them later.
 * Active members of this site's MailerLite group are created with the site tag (SG/MY/GH)
 * and a warm-up wave tag (wave-1 = most opens ... wave-3).
 *
 *   php scripts/maintenance/reach-import-mailerlite.php fetch                  read MailerLite, save the lists
 *   php scripts/maintenance/reach-import-mailerlite.php plan                   counts only
 *   php scripts/maintenance/reach-import-mailerlite.php probe  --apply         2 throwaway contacts: check they come in "subscribed"
 *   php scripts/maintenance/reach-import-mailerlite.php suppress --apply       create the opt-outs (bulk)
 *   php scripts/maintenance/reach-import-mailerlite.php active   --apply       create the active list (bulk)
 *   php scripts/maintenance/reach-import-mailerlite.php wait                   poll until Reach has created every queued contact
 *   php scripts/maintenance/reach-import-mailerlite.php mark     --apply       unsubscribe every subscribed contact that opted out in MailerLite
 *                                                                         or breaks the junk rule (gov.sg, admin/role, no-reply); re-run = check
 *   php scripts/maintenance/reach-import-mailerlite.php verify                 counts per tag and status in Reach
 *   php scripts/maintenance/reach-import-mailerlite.php orders --file=var/reach-import/orders-SG.json --apply
 *       past order emails (export: site, rows[email,last_order]); skips junk/gov, opt-outs and the
 *       active list; tags site + src-order + orders-recent (2023+) / orders-2019-22 / orders-old
 *   php scripts/maintenance/reach-import-mailerlite.php leads  --file=var/reach-import/lms-SG.json --apply
 *       other lead lists ({"site","source","rows":[{"email"}]}); skips junk/gov, opt-outs and the active list; tags site + src-<source>
 *
 * Reach QUEUES bulk imports: "accepted" is not "created". Run `verify` until the opt-out and
 * wave counts stop growing (about 10-20 minutes for 45,000 contacts) BEFORE `mark`, or mark
 * finds only the few already created (18 Dec 2026: 86 of 26,741). `mark` is safe to re-run.
 *
 * Options: --wave1=3000 --wave2=7000. Run in the site's web container as www-data.
 * Lists are saved under var/reach-import/ (personal data: delete the folder after the move).
 * Never prints email addresses.
 */
require_once dirname(__DIR__, 2) . '/app/Mage.php';
Mage::app('admin');

$args = array_slice($argv, 1);
$cmd  = isset($args[0]) ? $args[0] : 'plan';
$apply = in_array('--apply', $args, true);
$opt = function ($name, $default) use ($args) {
    foreach ($args as $a) { if (strpos($a, "--$name=") === 0) { return substr($a, strlen($name) + 3); } }
    return $default;
};

// --site / --group let one container import another site's list into the shared
// profile (MY 97171116217337309, GH 194137224356300145).
$site    = strtoupper((string) $opt('site', Mage::helper('mmd_marketing/blastguard')->siteCountry())); // SG / MY / GH
$groupId = (string) $opt('group', Mage::helper('mmd_marketing/mailerlite')->getBlastGroupId());
$profile = trim((string) Mage::getStoreConfig('mmd_marketing/reach/profile_uuid'));
$token   = trim((string) Mage::getStoreConfig('mmd_marketing/reach/api_token'));
$dir     = Mage::getBaseDir('var') . '/reach-import';
@mkdir($dir, 0770, true);
$out = function ($s) { echo '[' . gmdate('H:i:s') . "] $s\n"; };

if ($site === '' || $groupId === '' || $profile === '' || $token === '') {
    fwrite(STDERR, "Missing config: site tag '$site', MailerLite group '$groupId', Reach profile/token.\n");
    exit(2);
}
$out("site $site, MailerLite group $groupId, Reach profile $profile");

// ---------- HTTP ----------
function ml_key() {
    $h = Mage::helper('mmd_marketing/mailerlite');
    $m = new ReflectionMethod($h, '_getKey'); $m->setAccessible(true);
    return (string) $m->invoke($h);
}
function http($method, $url, $headers, $body = null) {
    for ($try = 1; $try <= 8; $try++) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_HTTPHEADER => $headers));
        if ($body !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body)); }
        $raw = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code === 429 || $code >= 500 || $code === 0) { sleep(min(60, 10 * $try)); continue; }
        return array($code, json_decode((string) $raw, true), (string) $raw);
    }
    return array($code, null, (string) $raw);
}
function ml_get($path) {
    return http('GET', 'https://connect.mailerlite.com/api' . $path,
        array('Authorization: Bearer ' . ml_key(), 'Accept: application/json'));
}
function reach($method, $path, $body = null) {
    global $profile, $token;
    // Reach allows 90 requests a minute for the whole account, shared with the live
    // sites and n8n. A 429 waits and retries: read as an empty page it once ended a
    // mark scan at "0 to mark" with 26,000 opt-outs still subscribed (18 Dec 2026).
    for ($try = 0; ; $try++) {
        usleep((int) getenv("REACH_PAUSE_US") ?: 100000);
        $res = http($method, 'https://developers.hostinger.com/api/reach/v1/profiles/' . $profile . $path,
            array('Authorization: Bearer ' . $token, 'Accept: application/json', 'Content-Type: application/json'), $body);
        if ($res[0] !== 429 || $try >= 20) { return $res; }
        sleep(min(60, 10 * ($try + 1)));
    }
}
function rdata($js) { return (is_array($js) && isset($js['data']) && is_array($js['data'])) ? $js['data'] : $js; }

function tag_ids(array $names) {
    list($code, $js) = reach('POST', '/tags', array('names' => $names));
    $ids = array();
    foreach ((array) rdata($js) as $t) { $ids[isset($t['value']) ? $t['value'] : $t['name']] = $t['uuid']; }
    foreach ($names as $n) { if (empty($ids[$n])) { fwrite(STDERR, "tag $n not created (http $code)\n"); exit(1); } }
    return $ids;
}

function load_lists() {
    global $dir;
    $f = $dir . '/lists.json';
    if (!is_file($f)) { fwrite(STDERR, "Run fetch first.\n"); exit(1); }
    return json_decode(file_get_contents($f), true);
}

function bulk(array $emails, array $tagUuids, $note, $label) {
    global $out;
    $done = 0;
    foreach (array_chunk($emails, 1000) as $i => $chunk) {
        list($code, $js, $raw) = reach('POST', '/contacts/bulk', array(
            'contacts' => array_map(function ($e) { return array('email' => $e); }, $chunk),
            'tag_uuids' => $tagUuids, 'note' => $note));
        if ($code < 200 || $code >= 300) { $out("$label batch $i FAILED http $code " . substr($raw, 0, 200)); exit(1); }
        $done += count($chunk);
        $out("$label: $done / " . count($emails) . ' accepted');
    }
}

// ---------- commands ----------
if ($cmd === 'fetch' && $opt('group', '') !== '') {
    // another site's group: keep the account-wide opt-outs already fetched, replace the active list
    $L = load_lists();
    $rows = array(); $cursor = null;
    do {
        list($code, $js) = ml_get('/groups/' . $groupId . '/subscribers?filter[status]=active&limit=1000' . ($cursor ? '&cursor=' . urlencode($cursor) : ''));
        if ($code !== 200 || !is_array($js)) { $out("MailerLite http $code"); exit(1); }
        foreach ($js['data'] as $sub) { $rows[strtolower(trim($sub['email']))] = array('opens' => (int) ($sub['opens_count'] ?? 0), 'sent' => (int) ($sub['sent'] ?? 0)); }
        $cursor = $js['meta']['next_cursor'] ?? null; usleep(600000);
    } while ($cursor);
    $L['active'] = array_diff_key($rows, $L['suppress']); $L['group'] = $groupId;
    file_put_contents($dir . '/lists-' . $site . '.json', json_encode($L));
    $out("group $groupId active: " . count($rows) . ' (after opt-outs ' . count($L['active']) . ') saved for ' . $site);
    exit(0);
}

if ($cmd === 'leads') {
    // Other lead lists (e.g. LMS learners, direct applications, enrolments):
    // file = {"site":"SG","source":"lms","rows":[{"email":…}]}; tags site + src-<source>.
    $L = load_lists();
    $X = json_decode((string) @file_get_contents(Mage::getBaseDir() . '/' . (string) $opt('file', '')), true);
    if (!is_array($X) || empty($X['rows']) || empty($X['source'])) { fwrite(STDERR, "need site, source and rows in the file\n"); exit(1); }
    $site = strtoupper((string) $X['site']);
    $src  = 'src-' . preg_replace('/[^a-z0-9-]/', '', strtolower((string) $X['source']));
    $add = array(); $skip = array();
    foreach ($X['rows'] as $r) {
        $e = strtolower(trim((string) $r['email']));
        $why = MMD_Marketing_Helper_Reach::junkReason($e);
        if ($why !== null) { $skip[$why] = ($skip[$why] ?? 0) + 1; continue; }
        if (isset($L['suppress'][$e])) { $skip['opted out'] = ($skip['opted out'] ?? 0) + 1; continue; }
        if (isset($L['active'][$e])) { $skip['already listed'] = ($skip['already listed'] ?? 0) + 1; continue; }
        $add[$e] = true;
    }
    $out("$site $src: " . count($add) . ' to add, skipped ' . json_encode($skip));
    if (!$apply) { exit("add --apply\n"); }
    $ids = tag_ids(array($site, $src));
    if ($add) { bulk(array_keys($add), array($ids[$site], $ids[$src]), "$src lead", "$site $src"); }
    exit(0);
}

if ($cmd === 'orders') {
    $L = load_lists();
    $file = (string) $opt('file', '');
    $X = json_decode((string) @file_get_contents(Mage::getBaseDir() . '/' . $file), true);
    if (!is_array($X) || empty($X['rows'])) { fwrite(STDERR, "no rows in $file\n"); exit(1); }
    $site = strtoupper((string) $X['site']);
    $known = $L['suppress'] + $L['active'];
    foreach (glob($dir . '/lists-*.json') as $f) { $o = json_decode(file_get_contents($f), true); $known += $o['active']; }
    $buckets = array('orders-recent' => array(), 'orders-2019-22' => array(), 'orders-old' => array()); $skip = array();
    foreach ($X['rows'] as $r) {
        $e = strtolower(trim($r['email']));
        $why = MMD_Marketing_Helper_Reach::junkReason($e);
        if ($why !== null) { $skip[$why] = ($skip[$why] ?? 0) + 1; continue; }
        if (isset($L['suppress'][$e])) { $skip['opted out'] = ($skip['opted out'] ?? 0) + 1; continue; }
        if (isset($known[$e])) { $skip['already listed'] = ($skip['already listed'] ?? 0) + 1; continue; }
        $y = (int) substr((string) $r['last_order'], 0, 4);
        $buckets[$y >= 2023 ? 'orders-recent' : ($y >= 2019 ? 'orders-2019-22' : 'orders-old')][] = $e;
    }
    $out("$site orders: " . json_encode(array_map('count', $buckets)) . ' skipped ' . json_encode($skip));
    if (!$apply) { exit("add --apply\n"); }
    $ids = tag_ids(array($site, 'src-order', 'orders-recent', 'orders-2019-22', 'orders-old'));
    foreach ($buckets as $b => $emails) {
        if ($emails) { bulk($emails, array($ids[$site], $ids['src-order'], $ids[$b]), 'past order email', "$site $b"); }
    }
    exit(0);
}

if ($cmd === 'fetch') {
    $pull = function ($path) use ($out) {
        $rows = array(); $cursor = null;
        do {
            list($code, $js) = ml_get($path . (strpos($path, '?') ? '&' : '?') . 'limit=1000' . ($cursor ? '&cursor=' . urlencode($cursor) : ''));
            if ($code !== 200 || !is_array($js)) { $out("MailerLite $path http $code"); exit(1); }
            foreach ($js['data'] as $s) {
                $rows[strtolower(trim($s['email']))] = array(
                    'opens' => (int) (isset($s['opens_count']) ? $s['opens_count'] : 0),
                    'sent'  => (int) (isset($s['sent']) ? $s['sent'] : 0));
            }
            $cursor = isset($js['meta']['next_cursor']) ? $js['meta']['next_cursor'] : null;
            usleep(600000);
        } while ($cursor);
        return $rows;
    };
    $suppress = array();
    foreach (array('unsubscribed', 'bounced', 'junk') as $st) {
        $r = $pull('/subscribers?filter[status]=' . $st);
        $out("account $st: " . count($r));
        foreach ($r as $e => $_) { $suppress[$e] = $st; }
    }
    $active = $pull('/groups/' . $groupId . '/subscribers?filter[status]=active');
    $out("group $groupId active: " . count($active));
    $active = array_diff_key($active, $suppress);
    file_put_contents($dir . '/lists.json', json_encode(array(
        'fetched_at' => gmdate('c'), 'group' => $groupId, 'suppress' => $suppress, 'active' => $active)));
    chmod($dir . '/lists.json', 0640);
    $out('saved: suppress ' . count($suppress) . ', active ' . count($active));
    exit(0);
}

if ($cmd === 'plan' || $cmd === 'active') {
    $L = is_file($dir . '/lists-' . $site . '.json') ? json_decode(file_get_contents($dir . '/lists-' . $site . '.json'), true) : load_lists();
    $active = $L['active'];
    uasort($active, function ($a, $b) { return $b['opens'] <=> $a['opens'] ?: $b['sent'] <=> $a['sent']; });
    $w1 = (int) $opt('wave1', 3000); $w2 = (int) $opt('wave2', 7000);
    $waves = array('wave-1' => array(), 'wave-2' => array(), 'wave-3' => array()); $i = 0;
    foreach ($active as $e => $s) {
        $waves[$i < $w1 ? 'wave-1' : ($i < $w1 + $w2 ? 'wave-2' : 'wave-3')][] = $e; $i++;
    }
    $out('lists fetched ' . $L['fetched_at'] . ': suppress ' . count($L['suppress']) . ', active ' . count($active)
        . ' (wave-1 ' . count($waves['wave-1']) . ', wave-2 ' . count($waves['wave-2']) . ', wave-3 ' . count($waves['wave-3']) . ')');
    if ($cmd === 'plan') {
        list($c, $js) = reach('GET', '/limits'); $out('Reach limits: ' . json_encode(rdata($js)));
        exit(0);
    }
    if (!$apply) { exit("add --apply\n"); }
    $ids = tag_ids(array($site, 'wave-1', 'wave-2', 'wave-3'));
    foreach ($waves as $w => $emails) {
        if ($emails) { bulk($emails, array($ids[$site], $ids[$w]), 'MailerLite active ' . $site, "$site $w"); }
    }
    exit(0);
}

if ($cmd === 'suppress') {
    if (!$apply) { exit("add --apply\n"); }
    $L = load_lists();
    $ids = tag_ids(array('ML-unsubscribed'));
    bulk(array_keys($L['suppress']), array($ids['ML-unsubscribed']), 'MailerLite unsubscribed/bounced/junk', 'opt-outs');
    exit(0);
}

if ($cmd === 'mark') {
    if (!$apply) { exit("add --apply\n"); }
    $L = load_lists();
    $sup = $L['suppress'];
    // Walk every contact in the profile: catches opt-outs created above AND any existing
    // contact (e.g. a mirrored lead) that MailerLite holds as unsubscribed.
    $todo = array(); $page = 1;
    do {
        list($code, $js) = reach('GET', '/contacts?per_page=100&page=' . $page . '&subscription_status=subscribed');
        if ($code !== 200) { $out("scan page $page failed: http $code; nothing marked, re-run later"); exit(1); }
        $rows = (array) rdata($js);
        // keyed by uuid: contacts added during the scan shift pages and repeat rows
        foreach ($rows as $c) {
            $e = strtolower($c['email']);
            if (isset($sup[$e])) { $todo[$c['uuid']] = 'opted out'; }
            elseif (($j = MMD_Marketing_Helper_Reach::junkReason($e)) !== null) { $todo[$c['uuid']] = $j; } // gov.sg, admin/role, invalid
        }
        // Reach's meta has total + per_page, no last_page.
        $last = isset($js['meta']['last_page']) ? (int) $js['meta']['last_page']
            : (int) ceil((isset($js['meta']['total']) ? (int) $js['meta']['total'] : 0) / 100);
        if ($page % 50 === 0) { $out("scanned page $page / $last"); }
        $page++;
    } while ($rows && $page <= $last);
    $out('to mark unsubscribed: ' . count($todo) . ' ' . json_encode(array_count_values(array_values($todo))));
    $todo = array_keys($todo);
    foreach ($todo as $n => $uuid) {
        list($code, $js, $raw) = reach('PATCH', '/contacts/' . $uuid, array('subscription_status' => 'unsubscribed'));
        if ($code !== 200) { $out("PATCH http $code " . substr($raw, 0, 150)); }
        if (($n + 1) % 500 === 0) { $out('marked ' . ($n + 1) . ' / ' . count($todo)); }
    }
    $out('mark done');
    exit(0);
}

if ($cmd === 'wait') {
    // Reach creates bulk imports from a queue. Wait until the opt-out tag and the
    // site's wave tags hold (nearly) every listed contact, or stop growing.
    $L = load_lists();
    $ids = tag_ids(array($site, 'wave-1', 'wave-2', 'wave-3', 'ML-unsubscribed'));
    $count = function ($tag) use ($ids) {
        list($c, $js) = reach('GET', '/contacts?per_page=1&tag_uuid=' . $ids[$tag]);
        return isset($js['meta']['total']) ? (int) $js['meta']['total'] : -1;
    };
    $wantOpt = count($L['suppress']); $wantAct = count($L['active']); $prev = null; $same = 0;
    for ($i = 0; $i < 90; $i++) {
        $opt = $count('ML-unsubscribed');
        $act = $count('wave-1') + $count('wave-2') + $count('wave-3');
        $out("queue: opt-outs $opt / $wantOpt, active $act / $wantAct");
        if ($opt >= $wantOpt * 0.995 && $act >= $wantAct * 0.995) { $out('queue done'); exit(0); }
        $same = ($prev === "$opt/$act" && $opt > 0) ? $same + 1 : 0;
        if ($same >= 3) { $out('counts stopped growing: treating the queue as done'); exit(0); }
        $prev = "$opt/$act";
        sleep(60);
    }
    $out('queue still not done after 90 minutes'); exit(1);
}

if ($cmd === 'probe') {
    if (!$apply) { exit("add --apply\n"); }
    $ids = tag_ids(array('reach-probe'));
    $emails = array('reach-probe-1@tertiaryinfotech.com', 'reach-probe-2@tertiaryinfotech.com');
    bulk($emails, array($ids['reach-probe']), 'import probe', 'probe');
    sleep(20);
    list($code, $js) = reach('GET', '/contacts?per_page=10&tag_uuid=' . $ids['reach-probe']);
    foreach ((array) rdata($js) as $c) { $out('probe contact status: ' . $c['subscription_status']); }
    exit(0);
}

if ($cmd === 'verify') {
    $ids = tag_ids(array($site, 'wave-1', 'wave-2', 'wave-3', 'ML-unsubscribed'));
    foreach ($ids as $name => $uuid) {
        foreach (array('subscribed', 'unsubscribed', 'pending') as $st) {
            list($code, $js) = reach('GET', '/contacts?per_page=1&tag_uuid=' . $uuid . '&subscription_status=' . $st);
            $out(sprintf('%-16s %-12s %s', $name, $st, isset($js['meta']['total']) ? $js['meta']['total'] : '?'));
        }
    }
    list($c, $js) = reach('GET', '/limits'); $out('Reach limits: ' . json_encode(rdata($js)));
    exit(0);
}

fwrite(STDERR, "unknown command $cmd\n");
exit(2);
