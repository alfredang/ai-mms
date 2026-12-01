<?php
/**
 * Hostinger Reach copies of booked flyers (MailerLite -> Reach, Dec 2026).
 *
 *   mirrorBooking() - called by Cron_Flyer::scheduleApproved after MailerLite
 *                     booked a flyer: queue a Reach copy for the same slot and
 *                     create its draft campaign straight away.
 *   cancel()        - called when a booked flyer is reopened for changes.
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
        if (!$reach->isEnabled()) { return null; }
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
    protected function _createCampaign($reachId)
    {
        $db = $this->_db();
        $r  = $db->fetchRow('SELECT rc.*, n.body_html, n.preview_text FROM ' . $this->_tbl() . ' rc JOIN '
            . $this->_nlTbl() . ' n ON n.newsletter_id = rc.newsletter_id WHERE rc.reach_id = ?', array((int) $reachId));
        if (!$r) { throw new Exception('reach_id ' . (int) $reachId . ' not found'); }
        if ((string) $r['campaign_uuid'] !== '') { return (string) $r['campaign_uuid']; }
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
