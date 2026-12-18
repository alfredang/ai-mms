<?php
/**
 * Send one website order to the LMS-TMS by hand, as the order-time push does
 * (MMD_Courses_Model_LmsOrderPush): the full receipt of each funded (TGS-) item, then the
 * receipt check, and the escalation email when the TMS still does not hold it.
 *
 *   php scripts/maintenance/lms-order-push.php <order number>              send it and check it arrived
 *   php scripts/maintenance/lms-order-push.php <order number> --dry-run    show what would be sent
 *   php scripts/maintenance/lms-order-push.php <order number> --cancelled  send it as a cancellation
 *
 * --checkout marks the run started by checkout itself (LmsOrderPush::flushQueue starts this script
 * in the background so the buyer's page does not wait for the LMS); its log line has no MANUAL prefix.
 */
if (PHP_SAPI !== 'cli') exit(1);
$order = isset($argv[1]) ? trim($argv[1]) : '';
if ($order === '' || $order[0] === '-') {
    fwrite(STDERR, "Usage: php scripts/maintenance/lms-order-push.php <order number> [--dry-run] [--cancelled]\n");
    exit(1);
}
$dryRun    = in_array('--dry-run', $argv, true);
$cancelled = in_array('--cancelled', $argv, true);
$checkout  = in_array('--checkout', $argv, true);
require dirname(__DIR__, 2) . '/app/Mage.php';
Mage::app('admin');
$push = Mage::getModel('courses/lmsOrderPush');
if (!$push->isOn()) {
    echo "The order push is off (Singapore site and mmd/lms_order_trigger/enabled = 1 needed).\n";
    if (!$dryRun) exit(1);
}
$line = $push->push($order, $cancelled ? 'cancelled' : 'placed', $dryRun);
if (!$dryRun) $push->_log(($checkout ? '' : 'MANUAL ') . $line);
echo $line, "\n";
