<?php
/**
 * SG rule (user, 2026-12-05): an on-site search term leads to a WSQ / funded
 * (TGS-) course page or a category page, never to a non-WSQ (C-prefix) course.
 *
 * Lists every catalogsearch_query row on a site that sells funded courses whose
 * redirect opens a non-TGS course page. A course-code search ("C138") is left
 * (also zero-padded, "c0138") alone: it must open that course (MMD_SearchFallback_ResultController::_courseCodeUrl).
 * Sites without funded courses (MY / GH) are skipped. Exit 1 if any row is found.
 *
 *   php scripts/audit/check-search-redirects-funded-only.php          # report
 *   php scripts/audit/check-search-redirects-funded-only.php --fix    # re-match them
 *
 * --fix re-matches each row with MMD_SearchFallback_Model_Matcher (funded course ->
 * category -> catalog fallback page on SG) and first saves the old values to
 * var/search-redirect-funded-only-<store>-<time>.tsv. Run inside the web container
 * as www-data.
 */
ob_start();
require_once dirname(__FILE__) . '/../../app/Mage.php';
Mage::app();
ob_end_clean();

$fix     = in_array('--fix', $argv, true);
$conn    = Mage::getSingleton('core/resource')->getConnection('core_write');
$matcher = new MMD_SearchFallback_Model_Matcher();
Mage::app()->getCache()->clean(Zend_Cache::CLEANING_MODE_MATCHING_TAG, array(MMD_SearchFallback_Model_Matcher::CACHE_TAG));

// "c0138" / "C-138" / "C138" are the same course code
$codeKey = function ($s) {
    $s = strtoupper(trim((string) $s));
    return preg_match('/^([A-Z]+)-?0*(\d+)$/', $s, $m) ? $m[1] . $m[2] : $s;
};

$found = 0;
foreach (Mage::app()->getStores() as $store) {
    if (!$store->getIsActive()) {
        continue;
    }
    $storeId = (int) $store->getId();
    $funded = (int) $conn->fetchOne(
        "SELECT COUNT(*) FROM catalog_product_entity e
           JOIN catalog_product_website w ON w.product_id = e.entity_id AND w.website_id = ?
          WHERE e.sku LIKE 'TGS-%'",
        array((int) $store->getWebsiteId())
    );
    if ($funded === 0) {
        echo "store {$store->getCode()}: no funded courses, skipped\n";
        continue;
    }
    $base = $matcher->baseUrl($storeId);
    $host = strtolower((string) parse_url($base, PHP_URL_HOST));

    // request_path -> course SKU, following one manual 301 hop (old slug -> new slug)
    $paths = array();
    foreach ($conn->fetchAll(
        'SELECT r.request_path, r.target_path, r.options, e.sku
           FROM core_url_rewrite r
      LEFT JOIN catalog_product_entity e ON e.entity_id = r.product_id
          WHERE r.store_id = ? AND (r.product_id IS NOT NULL OR r.options LIKE \'%R%\')',
        array($storeId)
    ) as $r) {
        $paths[$r['request_path']] = $r;
    }
    $skuOf = function ($path) use ($paths) {
        for ($hop = 0; $hop < 3 && isset($paths[$path]); $hop++) {
            $r = $paths[$path];
            if ($r['sku'] !== null && strpos((string) $r['options'], 'R') === false) {
                return trim($r['sku']);
            }
            $path = ltrim((string) $r['target_path'], '/');
        }
        return isset($paths[$path]) && $paths[$path]['sku'] !== null ? trim($paths[$path]['sku']) : null;
    };

    $rows = $conn->fetchAll(
        "SELECT query_id, query_text, popularity, redirect FROM catalogsearch_query
          WHERE store_id = ? AND redirect IS NOT NULL AND redirect <> '' ORDER BY popularity DESC",
        array($storeId)
    );
    $bad = array();
    foreach ($rows as $r) {
        $u = trim((string) $r['redirect']);
        if (strtolower((string) parse_url($u, PHP_URL_HOST)) !== $host) {
            continue;
        }
        $path = ltrim((string) parse_url($u, PHP_URL_PATH), '/');
        $sku = $skuOf($path);
        if ($sku === null || stripos($sku, 'TGS-') === 0) {
            continue; // a category, a page, or a funded course
        }
        if ($codeKey($r['query_text']) === $codeKey($sku)) {
            continue; // course-code search ("C138", "c0138"): opens that course on purpose
        }
        $bad[] = $r + array('sku' => $sku);
    }
    $found += count($bad);
    echo "store {$store->getCode()}: " . count($bad) . " search terms lead to a non-WSQ course\n";
    if (!$bad) {
        continue;
    }

    if ($fix) {
        $file = Mage::getBaseDir('var') . '/search-redirect-funded-only-' . $store->getCode() . '-' . date('Ymd-His') . '.tsv';
        $lines = array();
        foreach ($bad as $r) {
            $lines[] = $r['query_id'] . "\t" . $r['redirect'];
        }
        file_put_contents($file, implode("\n", $lines) . "\n");
        echo "old values saved to {$file}\n";
    }
    $tiers = array();
    foreach ($bad as $r) {
        $m = $matcher->match($r['query_text'], $storeId);
        $new = $m ? $m['url'] : null;
        $tier = $m ? $m['tier'] : 'no-match';
        $tiers[$tier] = isset($tiers[$tier]) ? $tiers[$tier] + 1 : 1;
        echo implode("\t", array(
            $fix ? 'FIXED' : 'NONWSQ', $r['query_id'], $r['popularity'], $r['sku'],
            str_replace(array("\t", "\n", "\r"), ' ', $r['query_text']), $r['redirect'], (string) $new, $tier,
        )), "\n";
        if ($fix) {
            $conn->update(
                'catalogsearch_query',
                $new === null ? array('redirect' => null) : array('redirect' => $new, 'num_results' => 1, 'is_processed' => 1),
                array('query_id = ?' => (int) $r['query_id'])
            );
        }
    }
    ksort($tiers);
    echo ($fix ? 're-matched ' : 'would re-match ') . json_encode($tiers) . "\n";
}

if ($found && !$fix) {
    exit(1);
}
echo $found ? "fixed {$found} rows\n" : "OK: no search term leads to a non-WSQ course\n";
exit(0);
