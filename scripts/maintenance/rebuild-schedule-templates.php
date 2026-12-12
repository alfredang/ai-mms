<?php
/**
 * Rebuild every A-E schedule template's "Course Date" list from the generator
 * (one weekday + one weekend run a month, + one evening run for A) for
 * [START, END], protect booked dates, apply to all courses through the real
 * bulk-Apply controller action, purge past dates, verify.
 *
 * Run in the web container as www-data (prod: docker exec -u www-data):
 *   php -d memory_limit=2G scripts/maintenance/rebuild-schedule-templates.php [--end=YYYY-MM-DD]           dry run
 *   php -d memory_limit=2G scripts/maintenance/rebuild-schedule-templates.php [--end=YYYY-MM-DD] --apply   write
 * Back up every catalog_product_option* / custom_options_* table first.
 * First used 2026-12-12 (all 75 A-E templates to 2027-06-30); same day-rule on MY and GH.
 */
if (PHP_SAPI !== 'cli') { exit(1); }
ob_start();
$_SERVER['REQUEST_METHOD'] = 'POST';
require_once '/var/www/html/app/Mage.php';
Mage::app('admin');
Mage::register('isSecureArea', true);
if (session_status() === PHP_SESSION_NONE) { @session_start(); }

$APPLY = in_array('--apply', $argv, true);
$today = Mage::getModel('core/date')->date('Y-m-d');           // the site's own date (PHP runs in UTC)
$START = date('Y-m-d', strtotime($today . ' +1 day'));        // today's classes are already running
$END   = '2027-06-30';
foreach ($argv as $a) { if (preg_match('/^--end=(\d{4}-\d{2}-\d{2})$/', $a, $m)) $END = $m[1]; }
$out   = array();
$log   = function ($s) use (&$out) { $out[] = $s; };

$res   = Mage::getSingleton('core/resource');
$db    = $res->getConnection('core_write');
$gen   = Mage::getModel('mmd/schedule_generator');
// Malaysia words evening runs "... Evening (Wed/Thu, 2 evenings)" (MyLocaliser); match its labels there.
$loc   = Mage::app()->getDefaultStoreView()->getCode() === 'malaysia' ? new MMD_RoleManager_Model_Sync_MyLocaliser() : null;
$genFor = function ($code) use ($gen, $loc, &$START, &$END) {
    $rows = $gen->generateForCode($code, $START, $END);
    if ($loc) { foreach ($rows as &$e) { $e['title'] = $loc->eveningLabel($e['title']); } unset($e); }
    return $rows;
};
$tv    = $res->getTableName('catalog_product_option_type_value');
$tt    = $res->getTableName('catalog_product_option_type_title');
$po    = $res->getTableName('catalog_product_option');
$pot   = $res->getTableName('catalog_product_option_title');
$rel   = $res->getTableName('custom_options_relation');
$log("mode=" . ($APPLY ? 'APPLY' : 'DRY') . " range=$START..$END");

/* ---- 1. scope: (SG) WSQ-X00 / X00 templates with a known slot code ---- */
$scope = array();
foreach (Mage::getModel('customoptions/group')->getCollection() as $g) {
    if (preg_match('/^(\(SG\) WSQ-)?([A-E])(\d{2})\b/', trim($g->getTitle()), $m) && $gen->isKnownCode($m[2] . $m[3])) {
        $scope[(int) $g->getId()] = $gen->normalizeCode($m[2] . $m[3]);
    }
}
$log('templates in scope: ' . count($scope));

/* booked (product_id|option_type_id) and (product_id|title) from live orders */
$booked = array();
foreach ($db->fetchAll(
    "SELECT oi.product_id, o.increment_id, oi.product_options FROM sales_flat_order_item oi
       JOIN sales_flat_order o ON o.entity_id = oi.order_id
      WHERE o.created_at > DATE_SUB(NOW(), INTERVAL 13 MONTH)
        AND o.state NOT IN ('canceled','closed') AND oi.parent_item_id IS NULL") as $r) {
    $opts = @unserialize($r['product_options']);
    foreach ((array) (isset($opts['options']) ? $opts['options'] : array()) as $o) {
        if (strcasecmp(trim(isset($o['label']) ? $o['label'] : ''), 'course date') !== 0) continue;
        $booked[$r['product_id'] . '|id|' . (isset($o['option_value']) ? $o['option_value'] : '')][] = $r['increment_id'];
        $booked[$r['product_id'] . '|t|' . trim(isset($o['value']) ? $o['value'] : '')][] = $r['increment_id'];
    }
}

$titleIgiByGid = array();
$totals = array('protected' => 0, 'rekeyed' => 0, 'reused' => 0, 'new' => 0);
$problems = 0;

foreach ($scope as $gid => $code) {
    $group = Mage::getModel('customoptions/group')->load($gid);
    $opts  = @unserialize($group->getHashOptions());
    if (!is_array($opts)) {
        // A template no course uses (MY/GH carry SG's WSQ templates unused) has nothing to apply.
        if (!(int) $db->fetchOne("SELECT COUNT(*) FROM {$rel} WHERE group_id = ?", array($gid))) {
            $log("skip $gid {$group->getTitle()}: hash_options does not unserialize, no courses use it"); unset($scope[$gid]); continue;
        }
        $log("SKIP $gid: hash_options does not unserialize"); $problems++; continue;
    }

    $cd = array(); $ctVals = array();
    foreach ($opts as $oid => $o) {
        $t = strtolower(trim(isset($o['title']) ? $o['title'] : ''));
        if ($t === 'course date') $cd[] = $oid;
        if ($t === 'course time' && !empty($o['values'])) $ctVals = array_values($o['values']);
    }
    if (count($cd) !== 1) { $log("SKIP $gid {$group->getTitle()}: " . count($cd) . " Course Date options"); $problems++; continue; }
    $cdOid = $cd[0];

    // Course Time links: first (by sort_order) = daytime, last = evening.
    usort($ctVals, function ($a, $b) { return (int) $a['sort_order'] - (int) $b['sort_order']; });
    $igiOf = function ($v) { return (string) ((isset($v['in_group_id']) && $v['in_group_id'] !== '') ? $v['in_group_id'] : (isset($v['option_type_id']) ? $v['option_type_id'] : '')); };
    $dayDep = $ctVals ? $igiOf($ctVals[0]) : '';
    $eveDep = $ctVals ? $igiOf($ctVals[count($ctVals) - 1]) : '';
    if ($code[0] === 'a' && count($ctVals) < 2) $log("NOTE $gid {$group->getTitle()}: only " . count($ctVals) . " Course Time value(s); evening dates link to it");

    $members = array_map('intval', $db->fetchCol("SELECT DISTINCT product_id FROM {$rel} WHERE group_id = ?", array($gid)));

    // New in_group_ids must sit above every existing one in this template AND
    // above every member course's value in this group's band (gid*65535 .. +65535):
    // hand-added dates take max+1, which is exactly the next template id.
    $maxIgi = 0; $maxOt = 0;
    foreach ($opts as $o) foreach ((array) (isset($o['values']) ? $o['values'] : array()) as $k => $v) {
        $maxIgi = max($maxIgi, (int) (isset($v['in_group_id']) ? $v['in_group_id'] : 0));
        $maxOt  = max($maxOt, (int) (isset($v['option_type_id']) ? $v['option_type_id'] : $k));
    }
    $band = $gid * 65535;
    if ($members) {
        $pmax = (int) $db->fetchOne(
            "SELECT MAX(tv.in_group_id) FROM {$tv} tv JOIN {$po} o ON o.option_id = tv.option_id
              WHERE o.product_id IN (" . implode(',', $members) . ") AND tv.in_group_id > ? AND tv.in_group_id < ?",
            array($band, $band + 65535));
        if ($pmax > $band) $maxIgi = max($maxIgi, $pmax - $band);
    }

    // Build the new Course Date list, reusing the old value for an unchanged label.
    $oldByTitle = array();
    foreach ((array) $opts[$cdOid]['values'] as $k => $v) $oldByTitle[trim($v['title'])] = $v;
    $newVals = array(); $titleIgi = array(); $reused = 0; $added = 0; $sort = 0;
    foreach ($genFor($code) as $e) {
        $isEve = stripos($e['title'], 'Evening') !== false;
        if (isset($oldByTitle[$e['title']])) {
            $v = $oldByTitle[$e['title']]; $reused++;
        } else {
            $v = array('option_type_id' => (string) ++$maxOt, 'is_delete' => '', 'in_group_id' => (string) ++$maxIgi,
                'title' => $e['title'], 'price' => '0.00', 'price_type' => 'fixed', 'sku' => '',
                'customoptions_qty' => '', 'images' => array());
            $added++;
        }
        $v['reg_course']    = $e['reg_course'];
        $v['sort_order']    = (string) ++$sort;
        $v['dependent_ids'] = $isEve ? $eveDep : $dayDep;
        $newVals[(int) $v['option_type_id']] = $v;
        $titleIgi[$e['title']] = (int) $v['in_group_id'];
    }
    $titleIgiByGid[$gid] = $titleIgi;
    if ($maxIgi >= 65535) { $log("SKIP $gid: in_group_id would overflow its band"); $problems++; continue; }

    // Live product-side Course Date values of the members.
    $rows = $members ? $db->fetchAll(
        "SELECT o.product_id, o.option_id, tv.option_type_id, tv.in_group_id, tv.admin_managed, tv.reg_course, tt.title
           FROM {$po} o
           JOIN {$pot} ot ON ot.option_id = o.option_id AND ot.store_id = 0 AND LOWER(TRIM(ot.title)) = 'course date'
           JOIN {$tv} tv ON tv.option_id = o.option_id
           LEFT JOIN {$tt} tt ON tt.option_type_id = tv.option_type_id AND tt.store_id = 0
          WHERE o.product_id IN (" . implode(',', $members) . ")") : array();

    $protect = array(); $rekey = array(); $igiTaken = array();
    foreach ($rows as $r) $igiTaken[$r['option_id'] . '|' . $r['in_group_id']] = true;
    foreach ($rows as $r) {
        $d = DateTime::createFromFormat('m/d/y', trim($r['reg_course']));
        if (!$d || $d->format('Y-m-d') < $today) continue;           // past: purged below
        $title = trim((string) $r['title']);
        if ((int) $r['admin_managed'] === 1) {
            // Same label as a new template date but a different id -> would duplicate.
            if (isset($titleIgi[$title]) && (int) $r['in_group_id'] !== $band + $titleIgi[$title]) {
                $target = $band + $titleIgi[$title];
                if (!isset($igiTaken[$r['option_id'] . '|' . $target])) {
                    $rekey[] = array($r['option_type_id'], $target, $r['product_id'], $title);
                    $igiTaken[$r['option_id'] . '|' . $target] = true;
                }
            }
            continue;
        }
        if (isset($titleIgi[$title])) continue;                       // stays (same label)
        $ords = array_merge(
            isset($booked[$r['product_id'] . '|id|' . $r['option_type_id']]) ? $booked[$r['product_id'] . '|id|' . $r['option_type_id']] : array(),
            isset($booked[$r['product_id'] . '|t|' . $title]) ? $booked[$r['product_id'] . '|t|' . $title] : array());
        if ($ords) $protect[] = array($r['option_type_id'], $r['product_id'], $title, implode(',', array_unique($ords)));
    }

    $log(sprintf("%-4d %-42s courses=%-3d old=%-3d new=%-3d reused=%-3d added=%-3d protect=%d rekey=%d",
        $gid, $group->getTitle(), count($members), count((array) $opts[$cdOid]['values']), count($newVals), $reused, $added, count($protect), count($rekey)));
    foreach ($protect as $p) $log("     keep booked: pid {$p[1]} '{$p[2]}' orders {$p[3]}");
    $totals['protected'] += count($protect); $totals['rekeyed'] += count($rekey);
    $totals['reused'] += $reused; $totals['new'] += $added;

    if ($APPLY) {
        $opts[$cdOid]['values'] = $newVals;
        $group->setHashOptions(serialize($opts))->save();
        foreach ($protect as $p) $db->update($tv, array('admin_managed' => 1), array('option_type_id = ?' => (int) $p[0], 'admin_managed = ?' => 0));
        foreach ($rekey as $k) $db->update($tv, array('in_group_id' => $k[1]), array('option_type_id = ?' => (int) $k[0]));
    }
}

/* ---- 5. apply through the real bulk-Apply action ---- */
if ($APPLY && !$problems) {
    $applyList = array();
    foreach ($scope as $gid => $code) $applyList[] = array('group_id' => $gid, 'title' => Mage::getModel('customoptions/group')->load($gid)->getTitle());
    file_put_contents(Mage::getBaseDir('var') . DS . 'bulk_schedule_state.json',
        json_encode(array('status' => 'idle', 'apply_list' => $applyList)));

    require_once Mage::getModuleDir('controllers', 'MMD_Adminhtml') . '/Customoptions/OptionsController.php';
    $ctl = 'MMD_Adminhtml_Customoptions_OptionsController';
    eval('class TmpApplyRunner extends ' . $ctl . ' { protected function _validateFormKey() { return true; } protected function _isAllowed() { return true; } }');
    $req = new Mage_Core_Controller_Request_Http();
    $req->setModuleName('adminhtml')->setControllerName('customoptions_options')->setActionName('runBulkApplyBatch')->setRouteName('adminhtml');
    $resp = new Mage_Core_Controller_Response_Http();
    $resp->headersSentThrowsException = false;
    (new TmpApplyRunner($req, $resp))->runBulkApplyBatchAction();
    $state = json_decode($resp->getBody(), true);
    $errs = 0;
    foreach ((array) (isset($state['apply_results']) ? $state['apply_results'] : array()) as $r) if ($r['status'] !== 'ok') { $errs++; $log('APPLY ' . $r['text']); }
    $log('apply: status=' . (isset($state['status']) ? $state['status'] : '?') . ' results=' . count((array) (isset($state['apply_results']) ? $state['apply_results'] : array())) . " errors=$errs");

    /* ---- 6. purge past dates (same job as the weekly cron) ---- */
    Mage::getModel('mmd/schedule_cron')->purgePastDates();

    /* ---- 6b. one row per label, then date order, on every in-scope course ---- */
    $svc = new MMD_RoleManager_Model_CourseRunEnrolmentService();
    $dedup = 0; $resorted = 0; $pastByTitle = 0;
    foreach ($scope as $gid => $code) {
        $band = $gid * 65535;
        $titleIgi = isset($titleIgiByGid[$gid]) ? $titleIgiByGid[$gid] : array();
        $members = array_map('intval', $db->fetchCol("SELECT DISTINCT product_id FROM {$rel} WHERE group_id = ?", array($gid)));
        foreach ($members as $pid) {
            foreach ($db->fetchCol("SELECT o.option_id FROM {$po} o JOIN {$pot} ot ON ot.option_id=o.option_id AND ot.store_id=0 WHERE o.product_id=? AND LOWER(TRIM(ot.title))='course date'", array($pid)) as $oid) {
                $vals = $db->fetchAll("SELECT tv.option_type_id, tv.in_group_id, tv.admin_managed, tv.sort_order, tt.title FROM {$tv} tv LEFT JOIN {$tt} tt ON tt.option_type_id=tv.option_type_id AND tt.store_id=0 WHERE tv.option_id=? ORDER BY tv.option_type_id", array($oid));
                // Past by label too: hand-added rows can have an empty reg_course,
                // which the reg_course-based purge never sees.
                $pastIds = array();
                foreach ($vals as $i => $v) {
                    $p = $svc->_parseDate((string) $v['title']);
                    if ($p && $p[0] < $today) { $pastIds[] = (int) $v['option_type_id']; unset($vals[$i]); }
                }
                if ($pastIds) {
                    $db->delete($tv, array('option_type_id IN (?)' => $pastIds));
                    $db->delete($tt, array('option_type_id IN (?)' => $pastIds));
                    $db->delete($res->getTableName('catalog_product_option_type_price'), array('option_type_id IN (?)' => $pastIds));
                    $pastByTitle += count($pastIds);
                }
                $byTitle = array();
                foreach ($vals as $v) $byTitle[trim((string) $v['title'])][] = $v;
                $keep = array();
                foreach ($byTitle as $t => $copies) {
                    $k = $copies[0];
                    foreach ($copies as $c) if (isset($titleIgi[$t]) && (int) $c['in_group_id'] === $band + $titleIgi[$t]) { $k = $c; break; }
                    $adm = 0; foreach ($copies as $c) $adm = max($adm, (int) $c['admin_managed']);
                    $drop = array();
                    foreach ($copies as $c) if ($c['option_type_id'] !== $k['option_type_id']) $drop[] = (int) $c['option_type_id'];
                    if ($drop) {
                        $db->delete($tv, array('option_type_id IN (?)' => $drop));
                        $db->delete($tt, array('option_type_id IN (?)' => $drop));
                        $db->delete($res->getTableName('catalog_product_option_type_price'), array('option_type_id IN (?)' => $drop));
                        $dedup += count($drop);
                        if ($adm !== (int) $k['admin_managed']) $db->update($tv, array('admin_managed' => $adm), array('option_type_id = ?' => (int) $k['option_type_id']));
                    }
                    $k['title'] = $t;
                    $keep[] = $k;
                }
                // Date order (start day; evening row first on a shared day, as in the template).
                foreach ($keep as &$k) {
                    $p = $svc->_parseDate($k['title']);
                    $k['_ts'] = $p ? $p[0] : '9999-12-31';
                    $k['_ev'] = stripos($k['title'], 'Evening') !== false ? 0 : 1;
                }
                unset($k);
                usort($keep, function ($a, $b) { return strcmp($a['_ts'], $b['_ts']) ?: ($a['_ev'] - $b['_ev']) ?: strcmp($a['title'], $b['title']); });
                foreach ($keep as $i => $k) {
                    if ((int) $k['sort_order'] !== $i + 1) { $db->update($tv, array('sort_order' => $i + 1), array('option_type_id = ?' => (int) $k['option_type_id'])); $resorted++; }
                }
            }
        }
    }
    $log("removed $pastByTitle past row(s) found by label; deduped $dedup duplicate row(s); renumbered $resorted sort position(s)");
    foreach (array('block_html', 'full_page', 'collections') as $t) { try { Mage::app()->getCacheInstance()->cleanType($t); } catch (Exception $e) {} }
    Mage::app()->cleanCache(array('catalog_product'));
    $log('purged past dates, caches cleaned');
} elseif ($APPLY) {
    $log("NOT APPLIED: $problems problem(s) above; templates already rebuilt were saved, products untouched");
}

/* ---- 7. verify (both modes; meaningful after --apply) ---- */
$bad = array('cd_options' => 0, 'dup_titles' => 0, 'past' => 0, 'missing_tpl' => 0, 'orphans' => 0, 'unsorted_courses' => 0);
$svc = new MMD_RoleManager_Model_CourseRunEnrolmentService();
foreach ($scope as $gid => $code) {
    $members = array_map('intval', $db->fetchCol("SELECT DISTINCT product_id FROM {$rel} WHERE group_id = ?", array($gid)));
    if (!$members) continue;
    $want = array(); foreach ($genFor($code) as $e) $want[$e['title']] = 1;
    foreach ($members as $pid) {
        $cdOpts = $db->fetchCol("SELECT o.option_id FROM {$po} o JOIN {$pot} ot ON ot.option_id=o.option_id AND ot.store_id=0 WHERE o.product_id=? AND LOWER(TRIM(ot.title))='course date'", array($pid));
        if (count($cdOpts) !== 1) { $bad['cd_options']++; if ($APPLY) $log("VERIFY pid $pid: " . count($cdOpts) . " Course Date options"); continue; }
        $vals = $db->fetchAll("SELECT tv.reg_course, tt.title FROM {$tv} tv LEFT JOIN {$tt} tt ON tt.option_type_id=tv.option_type_id AND tt.store_id=0 WHERE tv.option_id=? ORDER BY tv.sort_order, tv.option_type_id", array($cdOpts[0]));
        $prev = '';
        foreach ($vals as $v) { $p = $svc->_parseDate((string) $v['title']); $s = $p ? $p[0] : '9999-12-31'; if ($s < $prev) { $bad['unsorted_courses']++; break; } $prev = $s; }
        $seen = array();
        foreach ($vals as $v) {
            $t = trim((string) $v['title']);
            if (isset($seen[$t])) $bad['dup_titles']++;
            $seen[$t] = 1;
            $d = DateTime::createFromFormat('m/d/y', trim($v['reg_course']));
            $p = $svc->_parseDate($t);
            if (($d && $d->format('Y-m-d') < $today) || ($p && $p[0] < $today)) $bad['past']++;
        }
        foreach ($want as $t => $_) if (!isset($seen[$t])) { $bad['missing_tpl']++; }
        $bad['orphans'] += (int) $db->fetchOne("SELECT COUNT(*) FROM {$po} o WHERE o.product_id=? AND NOT EXISTS (SELECT 1 FROM {$rel} r WHERE r.option_id=o.option_id)", array($pid));
    }
}
$log('totals: ' . json_encode($totals));
$log('verify: ' . json_encode($bad));
ob_end_clean();
echo implode("\n", $out), "\n";
