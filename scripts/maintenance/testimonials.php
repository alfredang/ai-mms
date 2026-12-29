<?php
/**
 * Testimonials workflow by hand (Agentic Workflows → Marketing; MMD_Reviews_Model_Testimonials).
 *
 *   php scripts/maintenance/testimonials.php --since=2026-10-01                    show the decisions, change nothing
 *   php scripts/maintenance/testimonials.php --since=2026-10-01 --apply            add the good reviews
 *   ... --skip=123,456                                                             leave these reviews out
 *
 * Reviews already decided on are not read again. Run as www-data in the web container.
 */
if (PHP_SAPI !== 'cli') exit(1);
ob_start();   // no output before Magento has set up its session
require dirname(__DIR__, 2) . '/app/Mage.php';
Mage::app();
ob_end_clean();
$args  = getopt('', array('since:', 'skip:', 'apply'));
$since = isset($args['since']) ? $args['since'] : '';
if (!preg_match('/^\d{4}-\d\d-\d\d$/', $since)) {
    fwrite(STDERR, "Give the first day: --since=YYYY-MM-DD\n");
    exit(1);
}
$apply = isset($args['apply']);
$rows  = Mage::getModel('mmd_reviews/testimonials')->process(Mage::getModel('core/date')->gmtDate('Y-m-d H:i:s', $since . ' 00:00:00'), array(
    'dry' => !$apply, 'limit' => PHP_INT_MAX, 'trigger' => 'Check of past reviews',
    'skip' => array_map('intval', array_filter(explode(',', isset($args['skip']) ? $args['skip'] : ''))),
));
$count = array();
foreach ($rows as $r) {
    @$count[$r['verdict']]++;
    printf("%-9s %6d  %-16s %s | %s\n", $r['verdict'], $r['review_id'], $r['sku'], $r['name'], $r['verdict'] === 'added' ? $r['headline'] : $r['reason']);
}
echo ($apply ? 'APPLIED' : 'DRY RUN (nothing changed)') . ' ' . json_encode($count) . "\n";
exit(isset($count['error']) ? 1 : 0);
