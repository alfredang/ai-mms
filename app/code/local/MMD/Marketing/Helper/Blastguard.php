<?php
/**
 * Blast guard — the HARD RULE enforcement for newsletter → MailerLite blasts.
 *
 *  - Feature is SG-only and gated by config mmd_marketing/newsletter/blast_enabled
 *    (default 0; set to 1 only on the SG instance — see migration 300 + the admin
 *    toggle). isEnabled() is the master switch: nothing blasts when off.
 *  - Blasts may only be SCHEDULED for a Monday or a Thursday (08:00 local), or for the
 *    site's own mmd_marketing/newsletter/send_days (Ghana: Monday only, 1 per week).
 *  - HARD cap: at most MAX_PER_WEEK (2) campaigns per calendar week (Mon 00:00 →
 *    Sun 23:59:59, server TZ Asia/Singapore). Every successful schedule is written
 *    to mmd_marketing_blast_log; the count is read back from there so the limit is
 *    enforced on real data, not an in-memory guess. Test-sends to reviewers never
 *    touch this table, so they never count against the cap.
 *
 * This helper only COUNTS and PICKS SLOTS — it never calls MailerLite. The
 * controller calls canScheduleNow()/nextSendSlot() before pushing, and
 * recordBlast() only after MailerLite confirms the schedule.
 */
class MMD_Marketing_Helper_Blastguard extends Mage_Core_Helper_Abstract
{
    const MAX_PER_WEEK   = 2;
    const CONFIG_ENABLED = 'mmd_marketing/newsletter/blast_enabled';
    const SEND_HOUR      = 8;           // 08:00 local (Asia/Singapore) on the send day
    const DOW_MON        = 1;
    const DOW_THU        = 4;
    const TZ_LOCAL       = 'Asia/Singapore';

    /**
     * "Now" in the pipeline's wall-clock timezone (Asia/Singapore). ALWAYS use
     * this (never `new DateTime('now')` / `date()`) for slot math, weekly caps
     * and any comparison against scheduled_send_at / sent_at / _sent_at —
     * Magento's bootstrap forces PHP's default timezone to UTC (verified on
     * prod 2026-07-06: php.ini says Asia/Singapore, date() returns UTC), while
     * every stored pipeline timestamp and the MailerLite account run on SGT
     * wall-clock. Mixing the two put the blast detector 8 hours late and
     * stamped approval emails at "4:47am".
     */
    public function nowLocal()
    {
        return new DateTime('now', new DateTimeZone(self::TZ_LOCAL));
    }

    /**
     * HMAC token binding a review action to (newsletter, reviewer email). Signed
     * with the Magento crypt key so the public approve/reject endpoint needs no
     * login — a valid token IS the authorisation. Emails only go to the two
     * fixed reviewers, so the token also scopes each link to one of them.
     */
    public function signToken($newsletterId, $reviewerEmail)
    {
        $secret = (string) Mage::getConfig()->getNode('global/crypt/key');
        $payload = (int) $newsletterId . '|' . strtolower(trim($reviewerEmail));
        return substr(hash_hmac('sha256', $payload, $secret), 0, 40);
    }

    public function verifyToken($newsletterId, $reviewerEmail, $token)
    {
        $expected = $this->signToken($newsletterId, $reviewerEmail);
        return is_string($token) && hash_equals($expected, (string) $token);
    }

    /**
     * Franchise country of THIS install, by host: 'MY', 'GH', ... for a partner
     * site, 'SG' otherwise (localhost mirrors the SG DB). Same codebase runs on
     * every site, so anything SG-specific keys off this.
     */
    public function siteCountry()
    {
        $host = strtolower((string) parse_url(
            (string) Mage::getStoreConfig('web/unsecure/base_url'), PHP_URL_HOST));
        return preg_match('/tertiarycourses\.com\.(my|gh|ng|bt|in)$/', $host, $m) ? strtoupper($m[1]) : 'SG';
    }

    public function isPartnerSite()
    {
        return $this->siteCountry() !== 'SG';
    }

    /**
     * Human-in-the-loop approvers. Per-site config mmd_marketing/newsletter/reviewers
     * (comma-separated, set in each partner's own DB) wins; otherwise the two SG
     * managers — but ONLY on SG: a partner site must never mail them.
     */
    public function reviewers()
    {
        $cfg = trim((string) Mage::getStoreConfig('mmd_marketing/newsletter/reviewers'));
        if ($cfg !== '') {
            return array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', strtolower($cfg)))));
        }
        return $this->isPartnerSite() ? array() : array('angch@tertiaryinfotech.com', 'tansc@tertiaryinfotech.com');
    }

    /**
     * From address for review emails on the SMTP path: per-site config
     * mmd_marketing/newsletter/review_from, else the store's general identity.
     * (The Gmail OAuth path always sends as its own mailbox, mmd_email/google/user.)
     */
    public function reviewFrom()
    {
        return trim((string) Mage::getStoreConfig('mmd_marketing/newsletter/review_from'))
            ?: Mage::getStoreConfig('trans_email/ident_general/email');
    }

    /**
     * Blast hour on the pipeline's SGT clock. Default 08:00; a site in another
     * timezone sets mmd_marketing/newsletter/send_hour so the blast lands at
     * 08:00 for its readers (Ghana: 16 = 08:00 GMT).
     */
    public function sendHour()
    {
        $h = trim((string) Mage::getStoreConfig('mmd_marketing/newsletter/send_hour'));
        return ($h !== '' && ctype_digit($h) && (int) $h < 24) ? (int) $h : self::SEND_HOUR;
    }

    /**
     * Send days of this site (1 = Mon … 7 = Sun): per-site config
     * mmd_marketing/newsletter/send_days, e.g. "1" for Mondays only (Ghana, user
     * request 2026-12-21). Default Monday and Thursday.
     */
    public function sendDays()
    {
        $days = array();
        foreach (preg_split('/[\s,;]+/', (string) Mage::getStoreConfig('mmd_marketing/newsletter/send_days')) as $d) {
            if (preg_match('/^[1-7]$/', $d)) { $days[(int) $d] = (int) $d; }
        }
        ksort($days);
        return $days ? array_values($days) : array(self::DOW_MON, self::DOW_THU);
    }

    /** Send days in words, for messages: "Monday" or "Monday and Thursday". */
    public function sendDaysLabel($glue = ' and ')
    {
        $names = array(1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday');
        return implode($glue, array_map(function ($d) use ($names) { return $names[$d]; }, $this->sendDays()));
    }

    /** Weekly cap of this site: one campaign per send day, never more than MAX_PER_WEEK. */
    public function maxPerWeek()
    {
        return min(self::MAX_PER_WEEK, count($this->sendDays()));
    }

    /**
     * Category url_keys a partner site's auto-picked flyers come from, in turn:
     * per-site config mmd_marketing/newsletter/focus_categories (comma-separated).
     * Default: the AI courses catalogue.
     */
    public function focusCategories()
    {
        $keys = array_values(array_filter(preg_split('/[\s,;]+/',
            (string) Mage::getStoreConfig('mmd_marketing/newsletter/focus_categories'))));
        return $keys ?: array('artificial-intelligence-courses');
    }

    /**
     * Format a pipeline (SGT) timestamp in this site's own timezone for
     * reviewer-facing text — identical on SG/MY, shifted on GH.
     */
    public function formatForSite(DateTime $dt, $format)
    {
        $tz = (string) Mage::getStoreConfig('general/locale/timezone');
        $local = clone $dt;
        try { $local->setTimezone(new DateTimeZone($tz ?: self::TZ_LOCAL)); } catch (Exception $e) { /* keep SGT */ }
        return $local->format($format);
    }

    /** Master switch — SG-only, admin-toggleable. */
    public function isEnabled()
    {
        return (bool) (int) Mage::getStoreConfig(self::CONFIG_ENABLED);
    }

    /** Monday 00:00:00 and Sunday 23:59:59 for the calendar week containing $when. */
    protected function _weekBounds(DateTime $when)
    {
        $dow    = (int) $when->format('N');            // 1=Mon .. 7=Sun
        $monday = clone $when;
        $monday->modify('-' . ($dow - 1) . ' days')->setTime(0, 0, 0);
        $sunday = clone $monday;
        $sunday->modify('+6 days')->setTime(23, 59, 59);
        return array($monday, $sunday);
    }

    protected function _tbl()
    {
        return Mage::getSingleton('core/resource')->getTableName('mmd_marketing_blast_log');
    }

    /** Scheduled/sent campaigns whose send time falls in the week containing $when. */
    protected function _blastsInWeekOf(DateTime $when)
    {
        list($mon, $sun) = $this->_weekBounds($when);
        $res  = Mage::getSingleton('core/resource');
        $conn = $res->getConnection('core_read');
        return (int) $conn->fetchOne(
            'SELECT COUNT(*) FROM ' . $this->_tbl() . ' WHERE blasted_at BETWEEN ? AND ?',
            array($mon->format('Y-m-d H:i:s'), $sun->format('Y-m-d H:i:s'))
        );
    }

    /** Campaigns already scheduled/sent in the CURRENT calendar week. */
    public function blastsThisWeek()
    {
        return $this->_blastsInWeekOf($this->nowLocal());
    }

    /**
     * Is this exact Mon/Thu slot (same calendar day) already occupied by a
     * scheduled/sent campaign? A week may have a free slot yet the specific day
     * be taken — e.g. Monday is booked but Thursday is still open. Checks both
     * the blast ledger and any newsletters row already scheduled for that day so
     * a second flow rolls to the next free day instead of double-booking Monday.
     */
    protected function _slotTaken(DateTime $slot)
    {
        $dayStart = $slot->format('Y-m-d 00:00:00');
        $dayEnd   = $slot->format('Y-m-d 23:59:59');
        $res  = Mage::getSingleton('core/resource');
        $conn = $res->getConnection('core_read');
        $inLog = (int) $conn->fetchOne(
            'SELECT COUNT(*) FROM ' . $this->_tbl() . ' WHERE blasted_at BETWEEN ? AND ?',
            array($dayStart, $dayEnd)
        );
        if ($inLog > 0) { return true; }
        $nl = $res->getTableName('newsletters');
        $inNl = (int) $conn->fetchOne(
            'SELECT COUNT(*) FROM ' . $nl
          . " WHERE status IN ('scheduled','sent') AND scheduled_send_at BETWEEN ? AND ?",
            array($dayStart, $dayEnd)
        );
        return $inNl > 0;
    }

    /** How many of this week's 2 slots are still free (0, 1, or 2). */
    public function remainingThisWeek()
    {
        return max(0, $this->maxPerWeek() - $this->blastsThisWeek());
    }

    /**
     * HARD RULE #1 (design side): at most MAX_PER_WEEK auto-designs proposed per
     * calendar week. Counts cron-proposed flyers (is_auto=1) created this week —
     * the send-side cap (blastsThisWeek) is the separate backstop at the MailerLite
     * boundary, so the two together guarantee "max 2 campaigns OR designs per week".
     *
     * SUPERSEDED / EXPIRED rows are NOT counted. A "request changes" rework
     * supersedes the rejected row and builds a successor for the SAME course and
     * the SAME weekly slot, so the discarded row must not burn a design slot —
     * regenerateOnChanges() skips the cap on exactly that reasoning. Counting
     * them made every rejection permanently eat a slot: one Hermes flyer reworked
     * twice showed "Designs 3/2" (over its own cap) and left
     * remainingDesignsThisWeek() at 0, so propose() and autoStartNext() both bailed
     * and no new flyer could be proposed until the week rolled over
     * (SG, week of 2026-07-27: rows #30/#31 superseded, #32 shipped).
     */
    public function designsThisWeek()
    {
        list($mon, $sun) = $this->_weekBounds($this->nowLocal());
        $res  = Mage::getSingleton('core/resource');
        $conn = $res->getConnection('core_read');
        $tbl  = $res->getTableName('newsletters');
        return (int) $conn->fetchOne(
            'SELECT COUNT(*) FROM ' . $tbl
          . " WHERE is_auto = 1 AND country_code = 'SG'"
          . " AND review_status NOT IN ('superseded', 'expired')"
          . ' AND created_at BETWEEN ? AND ?',
            array($mon->format('Y-m-d H:i:s'), $sun->format('Y-m-d H:i:s'))
        );
    }

    /** How many auto-designs may still be proposed this week (0, 1, or 2). */
    public function remainingDesignsThisWeek()
    {
        return max(0, $this->maxPerWeek() - $this->designsThisWeek());
    }

    /**
     * The soonest future send-day (sendDays()) 08:00 slot whose calendar week still
     * has capacity (< MAX_PER_WEEK already booked). Looks up to 3 weeks ahead.
     * Returns a DateTime (local) or null if nothing is bookable in that window.
     */
    public function nextSendSlot()
    {
        $now = $this->nowLocal();
        for ($i = 0; $i <= 21; $i++) {
            $day = clone $now;
            $day->modify('+' . $i . ' days');
            if (!in_array((int) $day->format('N'), $this->sendDays(), true)) {
                continue;
            }
            $slot = clone $day;
            $slot->setTime($this->sendHour(), 0, 0);
            if ($slot <= $now) {
                continue;                       // slot must be in the future
            }
            if ($this->_slotTaken($slot)) {
                continue;                       // that specific day is already booked
            }
            if ($this->_blastsInWeekOf($slot) < $this->maxPerWeek()) {
                return $slot;
            }
        }
        return null;
    }

    /**
     * Can a campaign be scheduled right now? Requires the feature enabled AND a
     * bookable Mon/Thu slot within the cap. $reason is filled with a human message.
     */
    public function canScheduleNow(&$reason = '')
    {
        if (!$this->isEnabled()) {
            $reason = 'Newsletter blasting is turned off for this site.';
            return false;
        }
        if ($this->nextSendSlot() === null) {
            $reason = 'The weekly limit of ' . $this->maxPerWeek()
                    . ' campaigns is reached for the coming weeks. Try again later.';
            return false;
        }
        return true;
    }

    /**
     * Record a confirmed blast so it counts against the weekly cap. $sendAt is the
     * scheduled Mon/Thu send time (this is what the cap is measured against).
     */
    public function recordBlast($newsletterId, $countryCode, $mailerliteId, DateTime $sendAt, $userId = null)
    {
        $res  = Mage::getSingleton('core/resource');
        $conn = $res->getConnection('core_write');
        $conn->insert($this->_tbl(), array(
            'newsletter_id' => $newsletterId ? (int) $newsletterId : null,
            'country_code'  => $countryCode ?: null,
            'mailerlite_id' => $mailerliteId ?: null,
            'blasted_at'    => $sendAt->format('Y-m-d H:i:s'),
            'blasted_by'    => $userId ? (int) $userId : null,
        ));
        return (int) $conn->lastInsertId();
    }
}
