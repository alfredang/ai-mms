<?php
/**
 * Hostinger Reach copies of booked flyers (MailerLite -> Reach, Dec 2026).
 *
 *   mirrorBooking() - called by Cron_Flyer::scheduleApproved after MailerLite
 *                     booked a flyer: queue a Reach copy for the same slot and
 *                     create its draft campaign straight away.
 *   cancel()        - called when a booked flyer is reopened for changes.
 *   bookPrimary()   - primary mode: Cron_Flyer::scheduleApproved books the flyer
 *                     HERE instead of MailerLite; the booking id stored in
 *                     newsletters.mailerlite_id is "reach:<reach_id>".
 *   cancelBooking() - primary mode: reopen a booked flyer (refused once sending).
 *   sendDue()       - every 5 min: send copies whose slot has come, then
 *                     refresh stats for recent sends.
 *
 * Reach's API cannot schedule, so sendDue is the scheduler. It claims a row
 * before sending and sends only a campaign Reach still reports as a draft, so a
 * retry or a second cron run can never send twice. A slot missed by more than
 * MAX_LATE_HOURS (an outage) is skipped, never sent late.
 * Inert unless mmd_marketing/reach/mode is set on the site.
 */
class MMD_Marketing_Model_Cron_Reach
{
    const MAX_LATE_HOURS = 6;
    const MAX_ATTEMPTS   = 3;

    /** @return MMD_Marketing_Helper_Reach */
    protected function _reach() { return Mage::helper('mmd_marketing/reach'); }

    protected function _now($modify = null)
    {
        $dt = Mage::helper('mmd_marketing/blastguard')->nowLocal();
        if ($modify) { $dt->modify($modify); }
        return $dt->format('Y-m-d H:i:s');
    }

    protected function _tbl()   { return Mage::getSingleton('core/resource')->getTableName('mmd_reach_campaign'); }
    protected function _nlTbl() { return Mage::getSingleton('core/resource')->getTableName('newsletters'); }
    protected function _db()    { return Mage::getSingleton('core/resource')->getConnection('core_write'); }

    /** Queue the Reach copy of a booked flyer. Returns the reach_id or null. */
    public function mirrorBooking($newsletterId)
    {
        $reach = $this->_reach();
        if (!$reach->isEnabled() || $reach->mode() !== 'mirror') { return null; }
        $db  = $this->_db();
        $row = $db->fetchRow('SELECT * FROM ' . $this->_nlTbl() . ' WHERE newsletter_id = ?', array((int) $newsletterId));
        if (!$row || (string) $row['status'] !== 'scheduled' || empty($row['scheduled_send_at'])) {
            throw new Exception('Newsletter #' . (int) $newsletterId . ' is not a booked flyer.');
        }
        $existing = $db->fetchRow('SELECT * FROM ' . $this->_tbl() . ' WHERE newsletter_id = ?', array((int) $newsletterId));
        if ($existing && in_array((string) $existing['status'], array('sending', 'sent'), true)) {
            return (int) $existing['reach_id'];
        }
        $now  = $this->_now();
        $data = array(
            'country_code'  => $row['country_code'],
            'subject'       => (string) $row['subject'],
            'send_at'       => (string) $row['scheduled_send_at'],
            'status'        => 'pending',
            'attempts'      => 0,
            'last_error'    => null,
            'campaign_uuid' => null,
            'template_uuid' => null,
            'updated_at'    => $now,
        );
        if ($existing) {
            $db->update($this->_tbl(), $data, array('reach_id = ?' => (int) $existing['reach_id']));
            $reachId = (int) $existing['reach_id'];
        } else {
            $data['newsletter_id'] = (int) $newsletterId;
            $data['created_at']    = $now;
            $db->insert($this->_tbl(), $data);
            $reachId = (int) $db->lastInsertId();
        }
        // Create the draft now so a problem shows up at approval time, not at 08:00.
        try {
            $this->_createCampaign($reachId);
        } catch (Exception $e) {
            $db->update($this->_tbl(), array('last_error' => $e->getMessage()), array('reach_id = ?' => $reachId));
            $reach->_log('mirrorBooking #' . (int) $newsletterId . ': draft not created yet (' . $e->getMessage() . '); sendDue will retry');
        }
        $reach->_log('mirrorBooking #' . (int) $newsletterId . ' queued for ' . $row['scheduled_send_at']);
        return $reachId;
    }

    const BOOKING_PREFIX = 'reach:';

    /** True for a newsletters.mailerlite_id that is a Reach booking. */
    public static function isBookingId($id)
    {
        return strpos((string) $id, self::BOOKING_PREFIX) === 0;
    }

    /** reach_id from a "reach:<id>" booking id. */
    public static function bookingRowId($id)
    {
        return (int) substr((string) $id, strlen(self::BOOKING_PREFIX));
    }

    /**
     * Primary mode: book a flyer in Reach for $slot and create its draft now, so a
     * problem shows at approval (the caller then releases its claim, exactly as for
     * a MailerLite failure). $row = the newsletters row (subject, body_html,
     * preview_text, country_code). Returns the booking id "reach:<reach_id>".
     */
    public function bookPrimary($newsletterId, array $row, DateTime $slot)
    {
        if (!$this->_reach()->isPrimary()) { throw new Exception('Reach is not the primary sender on this site.'); }
        $db  = $this->_db();
        $now = $this->_now();
        $existing = $db->fetchRow('SELECT * FROM ' . $this->_tbl() . ' WHERE newsletter_id = ?', array((int) $newsletterId));
        if ($existing && in_array((string) $existing['status'], array('sending', 'sent'), true)) {
            throw new Exception('Newsletter #' . (int) $newsletterId . ' was already sent through Reach.');
        }
        $data = array(
            'country_code'  => $row['country_code'],
            'subject'       => (string) $row['subject'],
            'send_at'       => $slot->format('Y-m-d H:i:s'),
            'status'        => 'pending',
            'attempts'      => 0,
            'last_error'    => null,
            'campaign_uuid' => null,
            'template_uuid' => null,
            'updated_at'    => $now,
        );
        if ($existing) {
            $db->update($this->_tbl(), $data, array('reach_id = ?' => (int) $existing['reach_id']));
            $reachId = (int) $existing['reach_id'];
        } else {
            $data['newsletter_id'] = (int) $newsletterId;
            $data['created_at']    = $now;
            $db->insert($this->_tbl(), $data);
            $reachId = (int) $db->lastInsertId();
        }
        try {
            $campaign = $this->_createCampaign($reachId, (string) $row['body_html'], (string) $row['preview_text']);
        } catch (Exception $e) {
            $this->_set($reachId, 'cancelled', 'draft not created: ' . $e->getMessage());
            throw $e;
        }
        $this->_reach()->_log('bookPrimary #' . (int) $newsletterId . ' -> reach_id ' . $reachId
            . ', campaign ' . $campaign . ' for ' . $data['send_at']);
        return self::BOOKING_PREFIX . $reachId;
    }

    /** Primary mode: release an unsent booking. Throws once Reach has started sending. */
    public function cancelBooking($bookingId)
    {
        $id  = self::bookingRowId($bookingId);
        $row = $this->getBooking($bookingId);
        if (!$row) { throw new Exception('Reach booking ' . $bookingId . ' not found.'); }
        if (in_array((string) $row['status'], array('sending', 'sent'), true)) {
            throw new Exception('Cannot cancel: Reach has already started sending this flyer.');
        }
        $n = $this->_db()->update($this->_tbl(),
            array('status' => 'cancelled', 'updated_at' => $this->_now()),
            array('reach_id = ?' => $id, "status IN ('pending','failed','cancelled','skipped')"));
        if (!$n && (string) $row['status'] !== 'cancelled') {
            throw new Exception('Cannot cancel: the Reach booking changed state. Refresh and retry.');
        }
        $this->_reach()->_log('cancelBooking ' . $bookingId);
    }

    /** The mmd_reach_campaign row of a "reach:<id>" booking, or null. */
    public function getBooking($bookingId)
    {
        if (!self::isBookingId($bookingId)) { return null; }
        $row = $this->_db()->fetchRow('SELECT * FROM ' . $this->_tbl() . ' WHERE reach_id = ?',
            array(self::bookingRowId($bookingId)));
        return $row ?: null;
    }

    /** A booked flyer was reopened: drop its unsent Reach copy. */
    public function cancel($newsletterId)
    {
        $n = $this->_db()->update($this->_tbl(),
            array('status' => 'cancelled', 'updated_at' => $this->_now()),
            array('newsletter_id = ?' => (int) $newsletterId, "status IN ('pending','failed')"));
        if ($n) { $this->_reach()->_log('cancel #' . (int) $newsletterId); }
        return (bool) $n;
    }

    public function sendDue()
    {
        $reach = $this->_reach();
        if (!$reach->isEnabled()) { return; }
        $db  = $this->_db();
        $due = $db->fetchAll('SELECT * FROM ' . $this->_tbl()
            . " WHERE status = 'pending' AND send_at <= ? ORDER BY send_at", array($this->_now()));
        foreach ($due as $r) {
            try {
                $this->_sendOne($r);
            } catch (Exception $e) {
                $reach->_log('sendDue reach_id ' . (int) $r['reach_id'] . ' error: ' . $e->getMessage());
            }
        }
        try { $this->refreshStats(); } catch (Exception $e) { $reach->_log('refreshStats error: ' . $e->getMessage()); }
    }

    protected function _sendOne(array $r)
    {
        $reach = $this->_reach();
        $db    = $this->_db();
        $id    = (int) $r['reach_id'];

        // The flyer must still be booked (or already blasted by MailerLite).
        $nlStatus = (string) $db->fetchOne('SELECT status FROM ' . $this->_nlTbl() . ' WHERE newsletter_id = ?',
            array((int) $r['newsletter_id']));
        // 'scheduling' = primary booking whose approval request has not finished yet.
        if ($nlStatus === 'scheduling') { return; }
        if (!in_array($nlStatus, array('scheduled', 'sent'), true)) {
            $this->_set($id, 'cancelled', 'newsletter status is ' . ($nlStatus === '' ? 'missing' : $nlStatus));
            return;
        }
        if ((string) $r['send_at'] < $this->_now('-' . self::MAX_LATE_HOURS . ' hours')) {
            $this->_set($id, 'skipped', 'slot ' . $r['send_at'] . ' missed by more than ' . self::MAX_LATE_HOURS . 'h');
            return;
        }
        // Claim: only one run may move this row out of pending.
        $claimed = $db->update($this->_tbl(),
            array('status' => 'sending', 'attempts' => new Zend_Db_Expr('attempts + 1'), 'updated_at' => $this->_now()),
            array('reach_id = ?' => $id, "status = 'pending'"));
        if (!$claimed) { return; }

        try {
            $uuid = (string) $r['campaign_uuid'];
            if ($uuid === '') {
                $uuid = $this->_createCampaign($id);
            }
            $c      = $reach->getCampaign($uuid);
            $status = isset($c['status']) ? (string) $c['status'] : '';
            if (in_array($status, array('sending', 'publish'), true)) {
                $this->_set($id, 'sent', null, true); // already went out on an earlier run
                return;
            }
            if ($status !== 'draft') {
                throw new Exception('campaign ' . $uuid . ' is "' . $status . '", not a draft');
            }
            if (!isset($c['is_all_contacts']) || $c['is_all_contacts'] !== false) {
                throw new Exception('campaign ' . $uuid . ' is not limited to the segment');
            }
            $reach->sendCampaign($uuid);
            $this->_set($id, 'sent', null, true);
            $reach->_log('SENT reach_id ' . $id . ' (newsletter #' . (int) $r['newsletter_id'] . ', campaign ' . $uuid . ')');
        } catch (Exception $e) {
            $attempts = (int) $r['attempts'] + 1;
            $this->_set($id, $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending', $e->getMessage());
            throw $e;
        }
    }

    /** Create the draft campaign for a row and store its ids. Returns the campaign uuid. */
    protected function _createCampaign($reachId, $bodyHtml = null, $previewText = null)
    {
        $db = $this->_db();
        $r  = $db->fetchRow('SELECT rc.*, n.body_html, n.preview_text FROM ' . $this->_tbl() . ' rc JOIN '
            . $this->_nlTbl() . ' n ON n.newsletter_id = rc.newsletter_id WHERE rc.reach_id = ?', array((int) $reachId));
        if (!$r) { throw new Exception('reach_id ' . (int) $reachId . ' not found'); }
        if ((string) $r['campaign_uuid'] !== '') { return (string) $r['campaign_uuid']; }
        // The caller's copy wins: scheduleApproved may have re-rendered the fee
        // in the same request, before its newsletters row update.
        if ($bodyHtml !== null && $bodyHtml !== '') { $r['body_html'] = $bodyHtml; }
        if ($previewText !== null) { $r['preview_text'] = $previewText; }
        list($campaign, $template) = $this->_reach()->createCampaign((string) $r['subject'], (string) $r['body_html'],
            (string) $r['preview_text'], 'Newsletter #' . (int) $r['newsletter_id'] . ' - ' . $r['subject']);
        $db->update($this->_tbl(), array('campaign_uuid' => $campaign, 'template_uuid' => $template,
            'updated_at' => $this->_now()), array('reach_id = ?' => (int) $reachId));
        return $campaign;
    }

    protected function _set($reachId, $status, $error = null, $stampSent = false)
    {
        $data = array('status' => $status, 'last_error' => $error, 'updated_at' => $this->_now());
        if ($stampSent) { $data['sent_at'] = $this->_now(); }
        $this->_db()->update($this->_tbl(), $data, array('reach_id = ?' => (int) $reachId));
    }

    const CFG_ORDERS_SYNCED = 'mmd_marketing/reach/orders_synced_at';

    /** This site's single live store (config override, else the default store view). */
    protected function _storeId()
    {
        $cfg = trim((string) Mage::getStoreConfig('mmd_company/mailerlite/store_id'));
        return ($cfg !== '' && ctype_digit($cfg)) ? (int) $cfg : (int) Mage::app()->getDefaultStoreView()->getId();
    }

    /**
     * Hourly: every order email placed since the last run goes to Reach with this
     * site's tag and src-order (junk / gov.sg skipped). Reach never overwrites an
     * existing contact, so anyone who unsubscribed stays unsubscribed. Independent
     * of MailerLite. The first run only marks "now"; history is the one-off import.
     */
    public function syncOrders()
    {
        $reach = $this->_reach();
        if (!$reach->isEnabled()) { return; }
        $db    = $this->_db();
        $since = trim((string) Mage::getStoreConfig(self::CFG_ORDERS_SYNCED));
        $nowUtc = gmdate('Y-m-d H:i:s');
        if ($since === '') {
            Mage::getConfig()->saveConfig(self::CFG_ORDERS_SYNCED, $nowUtc);
            Mage::getConfig()->cleanCache();
            return;
        }
        $rows = $db->fetchAll('SELECT LOWER(TRIM(customer_email)) AS email, MAX(created_at) AS last_at FROM '
            . Mage::getSingleton('core/resource')->getTableName('sales/order')
            . " WHERE store_id = ? AND created_at > ? AND customer_email IS NOT NULL AND customer_email <> ''"
            . ' GROUP BY LOWER(TRIM(customer_email))', array($this->_storeId(), $since));
        if (!$rows) { return; }
        $t0 = microtime(true);
        $emails = array(); $max = $since;
        foreach ($rows as $r) {
            if ($r['last_at'] > $max) { $max = $r['last_at']; }
            if (MMD_Marketing_Helper_Reach::junkReason($r['email']) === null) { $emails[] = $r['email']; }
        }
        // Execution log (Agentic Workflows → Reach Subscriber → Execution): one run per hourly batch.
        $n    = count($emails);
        $meta = array('subject' => count($rows) . ' new registration(s)', 'trigger' => 'Scheduled job (hourly)', 'started' => $t0);
        $done = array('arrive' => array('ok', count($rows) . ' registration email(s)'),
            'allow' => array('ok', $n . ' may join' . ($n < count($rows) ? ', ' . (count($rows) - $n) . ' left out (government or role mailbox)' : '')));
        try {
            $tags = array_values($reach->tagUuids(array('src-order')));
            $site = trim((string) Mage::getStoreConfig('mmd_marketing/reach/lead_tag_uuid'));
            if ($site !== '') { $tags[] = $site; }
            foreach (array_chunk($emails, 1000) as $chunk) { $reach->bulkAdd($chunk, $tags, 'order email'); }
        } catch (Throwable $e) {
            MMD_WorkflowGuides_Model_Execution::log('reach-subscriber', $meta, $done + array('send' => array('error', $e->getMessage())));
            throw $e;
        }
        MMD_WorkflowGuides_Model_Execution::log('reach-subscriber', $meta, $done + ($n
            ? array('send' => array('ok', $n . ' sent'), 'end' => array('ok', 'Added with the tag for registrations'))
            : array('send' => array('skip', 'Nothing to send'), 'end' => array('skip', 'No new subscriber'))));
        Mage::getConfig()->saveConfig(self::CFG_ORDERS_SYNCED, $max);
        Mage::getConfig()->cleanCache();
        $reach->_log('syncOrders: ' . count($emails) . ' order emails added (' . (count($rows) - count($emails)) . ' junk/gov skipped), up to ' . $max);
    }

    /**
     * Daily: unsubscribe every subscribed contact that breaks the junk rule
     * (gov.sg, role / no-reply mailboxes) and tag it junk-filter. Catches contacts
     * added outside ai-mms (n8n writes to Reach directly). Unsubscribed, not
     * deleted, so nothing can add them back as subscribed.
     */
    public function cleanupJunk()
    {
        $reach = $this->_reach();
        if (!$reach->isEnabled()) { return 0; }
        // One run per Reach profile: MY and GH share SG's, so they set cleanup_junk = 0.
        if ((string) Mage::getStoreConfig('mmd_marketing/reach/cleanup_junk') === '0') { return 0; }
        $terms = array('gov.sg', 'reply', 'admin', 'hello', 'info', 'newsletter', 'contact', 'enquir', 'inquir',
            'inqury', 'postmaster', 'webmaster', 'hostmaster', 'mailer-daemon', 'abuse', 'test');
        $found = array();
        foreach ($terms as $t) {
            for ($page = 1; $page <= 200; $page++) {
                list($rows, $total) = $reach->listContacts(array('search' => $t, 'subscription_status' => 'subscribed',
                    'per_page' => 100, 'page' => $page));
                foreach ($rows as $c) {
                    if (MMD_Marketing_Helper_Reach::junkReason($c['email']) !== null) { $found[$c['uuid']] = $c['email']; }
                }
                if (count($rows) < 100 || $page * 100 >= $total) { break; }
            }
        }
        $ids = $reach->tagUuids(array('junk-filter'));
        // A rate-limited contact is left for tomorrow's run rather than ending this one.
        $done = array(); $failed = 0;
        foreach ($found as $uuid => $email) {
            try {
                $reach->updateContact($uuid, array('subscription_status' => 'unsubscribed'));
                $done[] = $uuid;
            } catch (Exception $e) {
                $failed++;
                sleep(20);
            }
        }
        foreach (array_chunk($done, 500) as $chunk) {
            try { $reach->tagContacts($ids['junk-filter'], $chunk); } catch (Exception $e) { $failed++; }
        }
        $reach->_log('cleanupJunk: ' . count($done) . ' junk/gov contacts unsubscribed'
            . ($failed ? ", $failed failed (retried next run)" : ''));
        return count($done);
    }

    /** Days after a send that its hard bounces are still collected. */
    const BOUNCE_DAYS    = 14;
    const BOUNCE_MAX_RUN = 1000;

    /**
     * Daily: unsubscribe every address that hard-bounced in one of this site's
     * recent newsletters (user request 2026-12-25). Reach itself keeps a bounced
     * address subscribed and sends to it again. Unsubscribed, not deleted, so
     * nothing can add it back as subscribed. Soft bounces (full mailbox, server
     * down) stay on the list: a campaign whose filter returns more contacts than
     * its hard-bounce count is left for staff. Only where Reach is the primary
     * sender, so a local copy with the live token never changes a contact.
     * @return int contacts unsubscribed
     */
    public function unsubscribeBounced()
    {
        $reach = $this->_reach();
        if (!$reach->isPrimary()) { return 0; }
        $uuids = $this->_db()->fetchCol('SELECT campaign_uuid FROM ' . $this->_tbl()
            . " WHERE status = 'sent' AND campaign_uuid IS NOT NULL AND sent_at >= ? ORDER BY sent_at",
            array($this->_now('-' . self::BOUNCE_DAYS . ' days')));
        $done = 0; $failed = 0;
        foreach ($uuids as $uuid) {
            try {
                $found = $reach->bouncedSubscribers($uuid);
                if (!$found) { continue; }
                $s = $reach->getStatistics($uuid);
                if (count($found) > (isset($s['bounced_count']) ? (int) $s['bounced_count'] : 0)) {
                    $reach->_log('unsubscribeBounced: campaign ' . $uuid . ' skipped, ' . count($found)
                        . ' contacts but fewer hard bounces reported');
                    continue;
                }
            } catch (Exception $e) {
                $failed++;
                $reach->_log('unsubscribeBounced: campaign ' . $uuid . ' not read: ' . $e->getMessage());
                continue;
            }
            foreach (array_keys($found) as $contact) {
                if ($done + $failed >= self::BOUNCE_MAX_RUN) { break 2; }
                try {
                    $reach->updateContact($contact, array('subscription_status' => 'unsubscribed'));
                    $done++;
                } catch (Exception $e) {
                    $failed++; // still subscribed, so tomorrow's run finds it again
                }
            }
        }
        $reach->_log('unsubscribeBounced: ' . $done . ' hard-bounced contacts unsubscribed'
            . ($failed ? ", $failed failed (retried next run)" : ''));
        return $done;
    }

    /** Cache Reach statistics for copies sent in the last 30 days (max 5 a run). */
    public function refreshStats()
    {
        $db   = $this->_db();
        $rows = $db->fetchAll('SELECT reach_id, campaign_uuid FROM ' . $this->_tbl()
            . " WHERE status = 'sent' AND campaign_uuid IS NOT NULL AND sent_at >= ? ORDER BY updated_at LIMIT 5",
            array($this->_now('-30 days')));
        foreach ($rows as $r) {
            $s = $this->_reach()->getStatistics((string) $r['campaign_uuid']);
            $db->update($this->_tbl(), array('stats_json' => json_encode($s), 'updated_at' => $this->_now()),
                array('reach_id = ?' => (int) $r['reach_id']));
        }
    }
}
