<?php
/**
 * Copy each course's approved trainers, default trainer and starred trainers from ai-lms-tms
 * into ai-mms (mmd_product_trainer), so the Trainer Ranking Subflow (Helper/Trainer.php
 * rankedProductTrainerAccounts: default, then up to 3 starred, then score and classes) works
 * from the same lists as the LMS. SG only: the LMS is Singapore's.
 *
 * Input: a JSON file exported from the LMS database:
 *   {"courses":[{"code","list","stars","default_name","default_email"}],
 *    "trainers":[{"name","email","status"}]}
 * built in the LMS Postgres with json_build_object over course (course_code, trainers_list,
 * favorite_trainers, default_trainer_id -> app_user full_name/email) and app_user joined to
 * user_role_map role 'Trainer' (DISTINCT ON LOWER(full_name), oldest first, as the LMS sender).
 *
 * Per course found by SKU (= LMS course_code):
 *   - every approved trainer is matched to a trainer-role admin_user by email, else by name;
 *     a trainer with no account is reported, never created;
 *   - missing rows are added; sort_order follows the LMS list order;
 *   - is_default = the LMS default trainer (one per course), is_starred = the LMS stars (max 3);
 *     courses the LMS lists keep no other default or star;
 *   - rows ai-mms has and the LMS list does not are reported; --prune removes them (only rows
 *     that do not control the storefront, i.e. show_on_storefront IS NULL).
 *
 * Usage (web container, as www-data):
 *   php scripts/maintenance/import-lms-approved-trainers.php --file=/tmp/lms-approved-trainers.json [--apply] [--prune]
 * Without --apply nothing is written.
 */
require_once dirname(__DIR__, 2) . '/app/Mage.php';
Mage::app('admin');

$opt   = getopt('', array('file:', 'apply', 'prune'));
$apply = isset($opt['apply']);
$prune = isset($opt['prune']);
$data  = json_decode((string) @file_get_contents(isset($opt['file']) ? $opt['file'] : ''), true);
if (!is_array($data) || empty($data['courses'])) { fwrite(STDERR, "usage: --file=<lms export json> [--apply] [--prune]\n"); exit(1); }

$res  = Mage::getSingleton('core/resource');
$db   = $res->getConnection('core_write');
$pt   = $res->getTableName('mmd_product_trainer');
$key  = function ($n) { return strtolower(trim(preg_replace('/\s+/', ' ', preg_replace('/\[[^\]]+\]/', '', (string) $n)))); };
$split = function ($raw) {
    $s = trim((string) $raw);
    if ($s === '') return array();
    return array_values(array_filter(array_map('trim', explode(strpos($s, '|') !== false ? '|' : ',', $s)), 'strlen'));
};

// LMS trainer name -> email.
$lmsEmail = array();
foreach ((array) $data['trainers'] as $t) {
    if (!empty($t['email'])) $lmsEmail[$key($t['name'])] = strtolower(trim($t['email']));
}
// ai-mms trainer-role accounts by email and by name.
$byEmail = array(); $byName = array();
foreach ($db->fetchAll(
    "SELECT u.user_id, LOWER(TRIM(u.email)) email, TRIM(CONCAT(COALESCE(u.firstname,''),' ',COALESCE(u.lastname,''))) name
       FROM admin_user u JOIN mmd_user_role_map r ON r.user_id = u.user_id AND r.role_code = 'trainer'") as $u) {
    if ($u['email'] !== '') $byEmail[$u['email']] = (int) $u['user_id'];
    $nk = $key($u['name']);
    if ($nk !== '') $byName[$nk] = isset($byName[$nk]) ? 0 : (int) $u['user_id'];   // 0 = ambiguous name
}
$account = function ($name, $email = null) use ($key, $lmsEmail, $byEmail, $byName) {
    $e = $email ? strtolower(trim($email)) : (isset($lmsEmail[$key($name)]) ? $lmsEmail[$key($name)] : '');
    if ($e !== '' && isset($byEmail[$e])) return $byEmail[$e];
    $nk = $key($name);
    return !empty($byName[$nk]) ? $byName[$nk] : null;
};

$n = array('courses' => 0, 'no_product' => 0, 'added' => 0, 'reordered' => 0, 'defaults' => 0, 'stars' => 0,
           'unmatched' => 0, 'extra' => 0, 'pruned' => 0);
$unmatched = array(); $noProduct = array(); $extras = array();

foreach ($data['courses'] as $c) {
    $code = trim((string) $c['code']);
    $pid  = (int) $db->fetchOne('SELECT entity_id FROM catalog_product_entity WHERE sku = ?', array($code));
    if (!$pid) { $n['no_product']++; $noProduct[] = $code; continue; }
    $n['courses']++;

    $names = $split($c['list']);
    $defaultUid = !empty($c['default_name']) ? $account($c['default_name'], isset($c['default_email']) ? $c['default_email'] : null) : null;
    if (!empty($c['default_name']) && !$defaultUid) { $unmatched[$c['default_name']] = true; }
    // The default trainer leads even when the LMS list leaves them out (namesWithDefaultTrainer).
    if (!empty($c['default_name']) && !in_array($key($c['default_name']), array_map($key, $names), true)) {
        array_unshift($names, $c['default_name']);
    }
    // Stars: the default trainer is not one of them (MAX_STARRED_TRAINERS counts the others).
    $defKey   = $key(isset($c['default_name']) ? $c['default_name'] : '');
    $starKeys = array_slice(array_values(array_diff(array_unique(array_filter(array_map($key, $split($c['stars'])))), array($defKey))), 0, 3);

    $want = array();   // user_id => sort_order, LMS list order
    $starUids = array();
    foreach ($names as $i => $name) {
        $uid = $account($name);
        if (!$uid) { $unmatched[$name] = true; continue; }
        if (!isset($want[$uid])) $want[$uid] = count($want);
        if (in_array($key($name), $starKeys, true)) $starUids[$uid] = true;
    }
    $have = array();
    foreach ($db->fetchAll("SELECT user_id, sort_order, is_default, is_starred, show_on_storefront FROM `$pt` WHERE product_id = ?", array($pid)) as $r) {
        $have[(int) $r['user_id']] = $r;
    }

    $explicitSite = false;
    foreach ($have as $h) { if ($h['show_on_storefront'] !== null) $explicitSite = true; }
    foreach ($want as $uid => $sort) {
        $isDef  = (int) ($uid === $defaultUid);
        $isStar = (int) (isset($starUids[$uid]) && !$isDef);
        if (!isset($have[$uid])) {
            $n['added']++;
            // A course page that already picks its profiles by hand (any 0/1 flag) keeps them:
            // the new trainer joins the invitation pool hidden from the website.
            $row = array('product_id' => $pid, 'user_id' => $uid, 'sort_order' => $sort, 'is_default' => $isDef, 'is_starred' => $isStar);
            if ($explicitSite) $row['show_on_storefront'] = 0;
            if ($apply) $db->insert($pt, $row);
        } else {
            $h = $have[$uid];
            if ((int) $h['sort_order'] !== $sort) $n['reordered']++;
            if ((int) $h['sort_order'] !== $sort || (int) $h['is_default'] !== $isDef || (int) $h['is_starred'] !== $isStar) {
                if ($apply) $db->update($pt, array('sort_order' => $sort, 'is_default' => $isDef, 'is_starred' => $isStar),
                    array('product_id = ?' => $pid, 'user_id = ?' => $uid));
            }
        }
        $n['defaults'] += $isDef; $n['stars'] += $isStar;
    }
    // Rows the LMS list does not have: no default or star, listed after the LMS ones.
    $next = count($want);
    foreach ($have as $uid => $h) {
        if (isset($want[$uid])) continue;
        $n['extra']++; $extras[] = "$code user $uid";
        if ($prune && $h['show_on_storefront'] === null) {
            $n['pruned']++;
            if ($apply) $db->delete($pt, array('product_id = ?' => $pid, 'user_id = ?' => $uid));
        } elseif ($apply) {
            $db->update($pt, array('sort_order' => $next++, 'is_default' => 0, 'is_starred' => 0),
                array('product_id = ?' => $pid, 'user_id = ?' => $uid));
        }
    }
}
$n['unmatched'] = count($unmatched);

echo ($apply ? 'APPLIED' : 'DRY RUN') . ': ' . json_encode($n) . "\n";
if ($noProduct) echo 'No ai-mms course for: ' . implode(', ', $noProduct) . "\n";
if ($unmatched) echo 'No ai-mms trainer account for: ' . implode(' | ', array_keys($unmatched)) . "\n";
