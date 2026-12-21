<?php
/**
 * Newsletter numbers for the Marketing Dashboard, from Hostinger Reach once the
 * site uses it (mmd_marketing/reach/mode set), else from MailerLite.
 *
 * Same shapes as MMD_Marketing_Helper_Mailerlite's dashboard methods, plus:
 *  - per-site figures: this site's own subscribers (its Reach send segments when
 *    the newsletter is on Reach, else its site tag), not the SG group;
 *  - extra campaign KPIs Reach reports (click-to-open, unsubscribes, bounces,
 *    delivery rate) and a "provider" column;
 *  - getLatestSubscribers() for the Latest Subscribers card.
 *
 * Until MailerLite is cancelled its past campaigns stay in the list next to the
 * Reach sends, so the history does not vanish on the switch. Reach sends are the
 * newsletters booked on Reach (newsletters.mailerlite_id = "reach:<reach_id>");
 * mirror copies sent only to the test segment are left out. Their statistics come
 * from mmd_reach_campaign.stats_json, refreshed by the Reach cron every 5 minutes.
 * Reach API reads are cached 5 minutes.
 */
class MMD_Marketing_Helper_Newsletterstats extends Mage_Core_Helper_Abstract
{
    const CACHE_TTL = 300;

    /** @return MMD_Marketing_Helper_Reach */
    protected function _reach() { return Mage::helper('mmd_marketing/reach'); }

    /** @return MMD_Marketing_Helper_Mailerlite */
    protected function _ml() { return Mage::helper('mmd_marketing/mailerlite'); }

    public function usesReach() { return $this->_reach()->isEnabled(); }

    public function provider() { return $this->usesReach() ? 'Reach' : 'MailerLite'; }

    public function isConfigured() { return $this->usesReach() || $this->_ml()->isConfigured(); }

    public function siteCode() { return strtoupper((string) Mage::helper('mmd_marketing/blastguard')->siteCountry()); }

    /** Where the subscriber count comes from, for the KPI caption. */
    public function audienceLabel()
    {
        if (!$this->usesReach()) { return 'Singapore group · active'; }
        return $this->_reach()->isPrimary() ? $this->siteCode() . ' send list · subscribed' : $this->siteCode() . ' contacts · subscribed';
    }

    // ---------- subscribers ----------

    /** @return int|null this site's subscribers; null when unknown */
    public function getSubscribers()
    {
        if (!$this->usesReach()) { return $this->_ml()->getSubscribersSG(); }
        return $this->_cached('subs', function () {
            $reach = $this->_reach();
            if ($reach->isPrimary() && $reach->segmentUuids()) {
                $sum = 0;
                foreach ($reach->segmentUuids() as $u) {
                    $c = $reach->segmentCount($u);
                    if ($c === null) { return null; }
                    $sum += $c;
                }
                return $sum;
            }
            $tag = trim((string) Mage::getStoreConfig('mmd_marketing/reach/lead_tag_uuid'));
            if ($tag === '') { return null; }
            list(, $total) = $reach->listContacts(array('tag_uuid' => $tag, 'subscription_status' => 'subscribed', 'per_page' => 1));
            return (int) $total;
        });
    }

    /**
     * The newest subscribed contacts with this site's tag, newest first:
     * [['email','name','subscribed_at' (UTC),'source','note'], ...]. Reach lists
     * contacts oldest first and has no sort, so this reads the last pages.
     */
    public function getLatestSubscribers($limit = 10)
    {
        if (!$this->usesReach()) { return array(); }
        $tag = trim((string) Mage::getStoreConfig('mmd_marketing/reach/lead_tag_uuid'));
        if ($tag === '') { return array(); }
        $rows = $this->_cached('latest', function () use ($tag) {
            $reach = $this->_reach();
            $q = array('tag_uuid' => $tag, 'subscription_status' => 'subscribed', 'per_page' => 25);
            list($rows, $total) = $reach->listContacts($q + array('page' => 1));
            $last = (int) ceil($total / 25);
            if ($last > 1) {
                list($rows) = $reach->listContacts($q + array('page' => $last));
                if (count($rows) < 20) {
                    list($prev) = $reach->listContacts($q + array('page' => $last - 1));
                    $rows = array_merge($prev, $rows);
                }
            }
            $out = array();
            foreach ($rows as $r) {
                $out[] = array(
                    'email'         => (string) (isset($r['email']) ? $r['email'] : ''),
                    'name'          => trim((isset($r['name']) ? $r['name'] : '') . ' ' . (isset($r['surname']) ? $r['surname'] : '')),
                    'subscribed_at' => (string) (isset($r['subscribed_at']) ? $r['subscribed_at'] : ''),
                    'source'        => (string) (isset($r['source']) ? $r['source'] : ''),
                    'note'          => (string) (isset($r['note']) ? $r['note'] : ''),
                );
            }
            usort($out, function ($a, $b) { return strcmp($b['subscribed_at'], $a['subscribed_at']); });
            return $out;
        });
        return is_array($rows) ? array_slice($rows, 0, (int) $limit) : array();
    }

    // ---------- campaigns ----------

    /** Reach sends of this site's own newsletters, newest first, with their statistics. */
    public function getReachSentCampaigns($limit = 50)
    {
        if (!$this->usesReach()) { return array(); }
        try {
            $res  = Mage::getSingleton('core/resource');
            $rows = $res->getConnection('core_read')->fetchAll(
                'SELECT r.subject, r.sent_at, r.stats_json FROM ' . $res->getTableName('mmd_reach_campaign') . ' r'
              . ' JOIN ' . $res->getTableName('newsletters') . " n ON n.mailerlite_id = CONCAT('reach:', r.reach_id)"
              . " WHERE r.status = 'sent' ORDER BY r.sent_at DESC LIMIT " . (int) $limit);
        } catch (Exception $e) { return array(); }
        $out = array();
        foreach ($rows as $r) {
            $s = json_decode((string) $r['stats_json'], true);
            $s = is_array($s) ? (isset($s['data']) && is_array($s['data']) ? $s['data'] : $s) : array();
            $n = function ($k) use ($s) { return isset($s[$k]) ? (int) $s[$k] : 0; };
            $f = function ($k) use ($s) { return isset($s[$k]) ? round((float) $s[$k], 1) : 0.0; };
            $sent = $n('total_sent');
            $out[] = array(
                'name'          => (string) $r['subject'],
                'sent_at'       => (string) $r['sent_at'],
                'recipients'    => $sent,
                'opens'         => $n('opened_count'),
                'clicks'        => $n('clicked_count'),
                'open_rate'     => $f('open_rate'),        // Reach gives percentages
                'click_rate'    => $f('click_rate'),
                'ctor'          => $f('click_to_open_rate'),
                'unsubscribes'  => $n('unsubscribed_count'),
                'bounces'       => $n('bounced_count') + $n('soft_bounced_count'),
                'delivery_rate' => $sent ? round($n('delivered_count') / $sent * 100, 1) : null,
                'has_stats'     => isset($s['total_sent']),
                'provider'      => 'Reach',
            );
        }
        return $out;
    }

    /** Recent sent campaigns, Reach and (until it is cancelled) MailerLite, newest first. */
    public function getSentCampaigns($limit = 6)
    {
        $out = $this->getReachSentCampaigns(50);
        if ($this->_ml()->isConfigured()) {
            foreach ($this->_ml()->getSentCampaigns(25) as $c) {
                $out[] = $c + array('ctor' => null, 'unsubscribes' => null, 'bounces' => null,
                    'delivery_rate' => null, 'has_stats' => true, 'provider' => 'MailerLite');
            }
        }
        usort($out, function ($a, $b) { return strcmp((string) $b['sent_at'], (string) $a['sent_at']); });
        return array_slice($out, 0, (int) $limit);
    }

    /** Upcoming sends: Reach bookings waiting for their slot, plus MailerLite "ready". scheduled_for is UTC. */
    public function getScheduledCampaigns()
    {
        $out = array();
        if ($this->usesReach()) {
            try {
                $res  = Mage::getSingleton('core/resource');
                $rows = $res->getConnection('core_read')->fetchAll(
                    'SELECT r.subject, r.send_at FROM ' . $res->getTableName('mmd_reach_campaign') . ' r'
                  . ' JOIN ' . $res->getTableName('newsletters') . " n ON n.mailerlite_id = CONCAT('reach:', r.reach_id)"
                  . " WHERE r.status = 'pending' ORDER BY r.send_at");
                $tz = new DateTimeZone((string) Mage::getStoreConfig('general/locale/timezone') ?: 'Asia/Singapore');
                foreach ($rows as $r) {
                    $dt = new DateTime($r['send_at'], $tz);
                    $dt->setTimezone(new DateTimeZone('UTC'));
                    $out[] = array('name' => (string) $r['subject'], 'subject' => (string) $r['subject'],
                        'scheduled_for' => $dt->format('Y-m-d H:i:s'), 'provider' => 'Reach');
                }
            } catch (Exception $e) { /* table missing on an old DB: show none */ }
        }
        if ($this->_ml()->isConfigured()) {
            foreach ($this->_ml()->getScheduledCampaigns() as $c) { $out[] = $c + array('provider' => 'MailerLite'); }
        }
        return $out;
    }

    /** @return int|null campaigns sent in the last 30 days */
    public function getCampaignsSentLast30Days()
    {
        $since = Mage::helper('mmd_marketing/blastguard')->nowLocal()->modify('-30 days')->format('Y-m-d H:i:s');
        $n = 0;
        foreach ($this->getReachSentCampaigns(200) as $c) { if ($c['sent_at'] >= $since) { $n++; } }
        if ($this->_ml()->isConfigured()) {
            $ml = $this->_ml()->getCampaignsSentLast30Days();
            if ($ml === null && !$this->usesReach()) { return null; }
            $n += (int) $ml;
        }
        return $n;
    }

    /** Header tiles: same keys as the MailerLite helper, averages over sends that have statistics. */
    public function getPerformanceSummary()
    {
        $camps = array_filter($this->getSentCampaigns(50), function ($c) { return !empty($c['has_stats']) && $c['recipients'] > 0; });
        $n = count($camps); $or = 0; $cr = 0; $reached = 0; $unsub = 0; $ctorSum = 0; $ctorN = 0;
        foreach ($camps as $c) {
            $or += $c['open_rate']; $cr += $c['click_rate']; $reached += $c['recipients'];
            $unsub += (int) $c['unsubscribes'];
            if ($c['ctor'] !== null) { $ctorSum += $c['ctor']; $ctorN++; }
        }
        return array(
            'subscribers_sg' => $this->getSubscribers(),
            'campaigns_30d'  => $this->getCampaignsSentLast30Days(),
            'scheduled'      => count($this->getScheduledCampaigns()),
            'avg_open_rate'  => $n ? round($or / $n, 1) : 0,
            'avg_click_rate' => $n ? round($cr / $n, 1) : 0,
            'avg_ctor'       => $ctorN ? round($ctorSum / $ctorN, 1) : null,
            'unsubscribes'   => $unsub,
            'total_reached'  => $reached,
        );
    }

    // ---------- growth snapshots ----------

    /** Snapshot group id for this site's Reach count (MailerLite rows keep their group id). */
    protected function _snapGroup() { return 'reach-' . $this->siteCode(); }

    /** Record today's subscriber count (idempotent per day). */
    public function snapshotSubscribers()
    {
        if (!$this->usesReach()) { $this->_ml()->snapshotSubscribers(); return; }
        $count = $this->getSubscribers();
        if ($count === null) { return; }
        try {
            $res = Mage::getSingleton('core/resource');
            $res->getConnection('core_write')->query(
                'INSERT INTO ' . $res->getTableName('mmd_marketing_subscriber_snapshot') . ' (snap_date, group_id, active_count) VALUES (?,?,?)'
              . ' ON DUPLICATE KEY UPDATE active_count = VALUES(active_count)',
                array(Mage::helper('mmd_marketing/blastguard')->nowLocal()->format('Y-m-d'), $this->_snapGroup(), (int) $count));
        } catch (Exception $e) { /* best effort */ }
    }

    /** Monthly closing counts: MailerLite history, with Reach months taking over from the switch. */
    public function getMonthlySubscriberSnapshots($months = 13)
    {
        $legacy = $this->_ml()->getMonthlySubscriberSnapshots(null, $months);
        if (!$this->usesReach()) { return $legacy; }
        $byMonth = array();
        foreach ($legacy as $m) { $byMonth[$m['month']] = $m; }
        foreach ($this->_ml()->getMonthlySubscriberSnapshots($this->_snapGroup(), $months) as $m) { $byMonth[$m['month']] = $m; }
        ksort($byMonth);
        return array_values($byMonth);
    }

    // ---------- cache ----------

    protected function _cached($key, $fn)
    {
        $cache = Mage::app()->getCache();
        $id = 'MMD_NLSTATS_' . $this->siteCode() . '_' . $key;
        $hit = $cache->load($id);
        if ($hit !== false) { return json_decode($hit, true); }
        try {
            $val = $fn();
        } catch (Exception $e) {
            $this->_reach()->_log('dashboard read failed (' . $key . '): ' . $e->getMessage());
            return null;
        }
        $cache->save(json_encode($val), $id, array('mmd_newsletter_stats'), self::CACHE_TTL);
        return $val;
    }
}
