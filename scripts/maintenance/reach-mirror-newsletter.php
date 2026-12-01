<?php
/**
 * Queue the Hostinger Reach copy of an already-booked flyer (one booked before
 * mmd_marketing/reach/mode was turned on). The copy goes to the configured
 * Reach segment at the flyer's own slot, sent by the mmd_marketing_reach_senddue cron.
 *
 *   php scripts/maintenance/reach-mirror-newsletter.php <newsletter_id>          # dry run
 *   php scripts/maintenance/reach-mirror-newsletter.php <newsletter_id> --apply  # queue it
 *   php scripts/maintenance/reach-mirror-newsletter.php --status                 # list copies
 *
 * Run inside the web container. Never sends anything itself.
 */
require_once dirname(__DIR__, 2) . '/app/Mage.php';
Mage::app('admin');

$args  = array_slice($argv, 1);
$reach = Mage::helper('mmd_marketing/reach');
$db    = Mage::getSingleton('core/resource')->getConnection('core_read');
$res   = Mage::getSingleton('core/resource');

echo 'Reach mode: ' . $reach->mode() . ', enabled: ' . ($reach->isEnabled() ? 'yes' : 'no')
    . ', segment: ' . ($reach->segmentUuid() !== '' ? $reach->segmentUuid() : '(none)')
    . ', sender: ' . $reach->senderName() . ' <' . $reach->senderEmail() . ">\n";

if (in_array('--status', $args, true)) {
    foreach ($db->fetchAll('SELECT reach_id, newsletter_id, status, send_at, sent_at, attempts, campaign_uuid, last_error FROM '
        . $res->getTableName('mmd_reach_campaign') . ' ORDER BY reach_id DESC LIMIT 20') as $r) {
        echo implode(' | ', array_map('strval', $r)) . "\n";
    }
    exit(0);
}

$id = isset($args[0]) ? (int) $args[0] : 0;
if ($id <= 0) { fwrite(STDERR, "usage: reach-mirror-newsletter.php <newsletter_id> [--apply] | --status\n"); exit(2); }

$row = $db->fetchRow('SELECT newsletter_id, country_code, status, subject, scheduled_send_at FROM '
    . $res->getTableName('newsletters') . ' WHERE newsletter_id = ?', array($id));
if (!$row) { fwrite(STDERR, "newsletter #$id not found\n"); exit(1); }
echo "Newsletter #$id [{$row['country_code']}] {$row['status']} at {$row['scheduled_send_at']}: {$row['subject']}\n";

if (!$reach->isEnabled()) { fwrite(STDERR, "Reach is not enabled on this site (mode/api_token/profile_uuid).\n"); exit(1); }
if ((string) $row['status'] !== 'scheduled') { fwrite(STDERR, "Only a booked (scheduled) flyer can be queued.\n"); exit(1); }

if (!in_array('--apply', $args, true)) {
    echo "DRY RUN: would queue a Reach copy for {$row['scheduled_send_at']}. Add --apply.\n";
    exit(0);
}
$reachId = Mage::getModel('mmd_marketing/cron_reach')->mirrorBooking($id);
$r = $db->fetchRow('SELECT * FROM ' . $res->getTableName('mmd_reach_campaign') . ' WHERE reach_id = ?', array($reachId));
echo "Queued reach_id $reachId: status {$r['status']}, campaign " . ($r['campaign_uuid'] ?: '(not created yet: ' . $r['last_error'] . ')') . "\n";
