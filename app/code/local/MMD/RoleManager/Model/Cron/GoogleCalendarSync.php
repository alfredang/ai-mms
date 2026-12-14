<?php
/**
 * Google Calendar writer for non-WSQ (C-prefix) classes. No cron: it runs at the
 * moment a class changes (user rule 2026-12-14, "disable all the auto google
 * calendar sync cron jobs").
 *
 * Trigger: every code path that adds a learner to a class or edits a class fires
 * the event mmd_class_changed (run_id, details); onClassChanged() then writes
 * that one class to Google Calendar. A storefront request (checkout, QR check-in)
 * never calls Google itself: it only marks the class (gcal_guests_hash =
 * 'pending') and the every-minute class formation worker writes it (drain()), so
 * the learner's page never waits on Google. If that write fails (Google down, lock
 * busy) the class page has a "Sync to Google Calendar" button
 * (adminhtml/classes/syncGoogle) that does the same write by hand. sync() with
 * no run id writes every class that has not ended (CLI / one-off use).
 *
 * ONE WAY (user rule 2026-12-14): the MMS class (course_runs + its roster, the
 * Admin Calendar) is the source and Google Calendar only receives. Nothing is
 * read from Google Calendar back into a class: no class import, no schedule or
 * Meet link read-back, no guest registration. WSQ / CASL / IBF (TGS-) classes
 * are written by ai-lms-tms, never from here (course_runs holds C-classes only).
 *
 * Calendar = the src= of the site's Credentials > Calendar Embed URL
 * (mmd_company/google/calendar_url), else the site mailbox's primary calendar
 * (mmd_email/google/user, sales@ of the site). Auth = the domain-wide-delegated
 * service account the Gmail sender uses (mmd_email/google/sa_key). No SA key =
 * no-op, so a site without credentials is skipped.
 *
 * 1. Event. A class with no gcal_event_id, not cancelled and with at least one
 *    registered learner whose order is not cancelled, gets one event. To never
 *    duplicate, an event already on that day whose title names the course or
 *    the class id is linked instead of creating a second one (that look-up is
 *    the only read). The event carries the title with the class id, venue or
 *    link, description and a daily recurrence for consecutive days.
 * 2. Meet link. An event for a class with no link gets a Google Meet link,
 *    saved to course_runs.virtual_link so the class page and emails show it.
 * 3. Learners. Every registered learner of a class that has not ended is a
 *    guest of its event. A new registration is added to the existing event;
 *    guests are only ever added, never removed. course_runs.gcal_guests_hash
 *    remembers the roster already written, so an unchanged class costs no API call.
 *    Google never emails a learner: every write uses sendUpdates=none, so nobody
 *    is notified of being added or of a later change to the event (user rule
 *    2026-12-14). The trainer is not a guest (no trainer calendar invite).
 * 4. Class edited (details = true, and always from the manual button): the
 *    event's title, time, dates, venue / link and description are rewritten
 *    from the class. A removed class has its event deleted (removeEvent).
 *
 * Co-host: the Calendar API cannot assign Meet co-hosts (that needs the Meet
 * API with a meetings.* scope, not delegated); co-host is granted from the Meet
 * call itself.
 *
 * Kill switch: mmd/gcal_sync/enabled = 0.
 */
class MMD_RoleManager_Model_Cron_GoogleCalendarSync
{
    const LOG_FILE = 'gcal-sync.log';
    const SCOPE    = 'https://www.googleapis.com/auth/calendar';
    const API      = 'https://www.googleapis.com/calendar/v3';
    const PENDING  = 'pending'; // course_runs.gcal_guests_hash: marked by a storefront request, see drain()

    protected $_token;
    protected $_calendarId;
    protected $_tz;

    /** Observer of mmd_class_changed: write that class to Google Calendar now. */
    public function onClassChanged($observer)
    {
        $runId = (int) $observer->getEvent()->getRunId();
        if (!$runId) {
            return;
        }
        try {
            if (PHP_SAPI !== 'cli' && !Mage::app()->getStore()->isAdmin()) {
                // Storefront request: mark only, the backend worker writes within a minute.
                $res = Mage::getSingleton('core/resource');
                $res->getConnection('core_write')->update($res->getTableName('course_runs'),
                    array('gcal_guests_hash' => self::PENDING), array('run_id = ?' => $runId));
                return;
            }
            $this->push($runId, (bool) $observer->getEvent()->getDetails());
        } catch (Throwable $e) {
            Mage::log('run ' . $runId . ' trigger ERROR ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
        }
    }

    /**
     * Write the classes a storefront request marked. Called by the class formation
     * worker each minute. The mark is cleared first, so a class whose write fails is
     * not retried for ever: the class page button is the fallback.
     */
    public function drain()
    {
        try {
            $res   = Mage::getSingleton('core/resource');
            $write = $res->getConnection('core_write');
            $runs  = $res->getTableName('course_runs');
            foreach ($write->fetchCol("SELECT run_id FROM `$runs` WHERE gcal_guests_hash = ?", array(self::PENDING)) as $runId) {
                $write->update($runs, array('gcal_guests_hash' => null),
                    array('run_id = ?' => (int) $runId, 'gcal_guests_hash = ?' => self::PENDING));
                $this->push((int) $runId);
            }
        } catch (Throwable $e) {
            Mage::log('drain ERROR ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
        }
    }

    /**
     * Write one class to Google Calendar. Never throws: the caller is a
     * registration or a class edit that must not fail because Google did.
     *
     * @param bool $details also rewrite the event's title, time, venue and description
     * @return array one line per thing done ("ERROR ..." on failure)
     */
    public function push($runId, $details = false)
    {
        $c = Mage::getStoreConfig('mmd/gcal_sync/enabled');
        if ($c !== null && $c !== '' && !(int) $c) {
            return array('skipped: Google Calendar writing is switched off (mmd/gcal_sync/enabled)');
        }
        try {
            return $this->sync(false, (int) $runId, $details);
        } catch (Throwable $e) {
            Mage::log('run ' . (int) $runId . ' ERROR ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            return array('ERROR ' . $e->getMessage());
        }
    }

    /** Delete the event of a class that has been removed. Never throws. */
    public function removeEvent($eventId)
    {
        $eventId = trim((string) $eventId);
        try {
            if ($eventId === '' || !$this->_ready()) {
                return;
            }
            $this->_api('DELETE', '/calendars/' . rawurlencode($this->_calendarId) . '/events/'
                . rawurlencode($eventId) . '?sendUpdates=none');
            Mage::log('event ' . $eventId . ' deleted with its class', Zend_Log::INFO, self::LOG_FILE);
        } catch (Exception $e) {
            Mage::log('event ' . $eventId . ' delete ERROR ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
        }
    }

    /** @return bool false when this site has no service-account key or no calendar */
    protected function _ready()
    {
        if (!Mage::helper('mmd_email/gmail')->hasServiceAccount()) {
            return false;
        }
        $this->_calendarId = $this->_calendarId();
        $this->_tz         = Mage::getStoreConfig('general/locale/timezone') ?: 'Asia/Singapore';
        return $this->_calendarId !== '';
    }

    /**
     * @param bool     $dryRun  true = report what would happen, write nothing
     * @param int|null $runId   write just this class; null = every class that has not ended
     * @param bool     $details also rewrite the event's title, time, venue and description
     * @return array one line per thing done
     */
    public function sync($dryRun = false, $runId = null, $details = false)
    {
        if (!$this->_ready()) {
            return array('skipped: no service-account key (mmd_email/google/sa_key) or no calendar');
        }
        $res  = Mage::getSingleton('core/resource');
        $read = $res->getConnection('core_read');
        $runs = $res->getTableName('course_runs');
        if ($runId) {
            $rows = $read->fetchAll("SELECT * FROM `$runs` WHERE run_id = ?", array((int) $runId));
        } else {
            $rows = $read->fetchAll(
                "SELECT * FROM `$runs` WHERE course_sku REGEXP '^C[0-9]'
                    AND COALESCE(course_end_date, course_start_date) >= ? ORDER BY course_start_date, run_id",
                array(Mage::getModel('core/date')->date('Y-m-d'))
            );
        }

        $out = array();
        foreach ($rows as $r) {
            try {
                $out = array_merge($out, $this->_pushRun($r, $dryRun, $details));
            } catch (Exception $e) {
                $out[] = $r['class_id'] . ': ERROR ' . $e->getMessage();
            }
        }
        if (!$dryRun) {
            foreach ($out as $line) {
                Mage::log($line, Zend_Log::INFO, self::LOG_FILE);
            }
        }
        return $out;
    }

    /** One class, under its lock: event (create or link), then guests and details. */
    protected function _pushRun(array $r, $dryRun, $details)
    {
        $res   = Mage::getSingleton('core/resource');
        $write = $res->getConnection('core_write');
        $runs  = $res->getTableName('course_runs');
        $lock  = 'mmd-class-product-' . $r['product_id'];
        if (!(int) $write->fetchOne('SELECT GET_LOCK(?,15)', array($lock))) {
            throw new RuntimeException('another Google Calendar write for this course is still running');
        }
        try {
            $out = array();
            // Second round only when the event turned out to be deleted on Google: it is made again.
            for ($round = 0; $round < 2; $round++) {
                $fresh = $write->fetchRow("SELECT * FROM `$runs` WHERE run_id = ?", array((int) $r['run_id']));
                if (!$fresh) {
                    return array($r['class_id'] . ': class no longer exists');
                }
                if (trim((string) $fresh['gcal_event_id']) === '') {
                    $line = $this->_syncLockedRun($fresh, $dryRun);
                    if ($line !== null) {
                        $out[] = $line;
                    }
                    $fresh = $write->fetchRow("SELECT * FROM `$runs` WHERE run_id = ?", array((int) $r['run_id']));
                    if (trim((string) $fresh['gcal_event_id']) === '') {
                        break;
                    }
                }
                $line = $this->_syncGuests($fresh, $dryRun, $details);
                if ($line === false) {
                    $out[] = $r['class_id'] . ': its event was deleted on Google Calendar, making it again';
                    if ($dryRun) {
                        break;
                    }
                    continue;
                }
                if ($line !== null) {
                    $out[] = $line;
                }
                break;
            }
            return $out;
        } finally {
            $write->fetchOne('SELECT RELEASE_LOCK(?)', array($lock));
        }
    }

    protected function _syncLockedRun(array $r, $dryRun)
    {
        if (!preg_match('/^C[0-9]/', (string) $r['course_sku'])) {
            return $r['class_id'] . ': not a non-WSQ class, its calendar is written by ai-lms-tms';
        }
        if ($this->_cancelled($r)) {
            return $r['class_id'] . ': class is cancelled, no event';
        }
        if (!$this->_roster($r)) {
            return null; // no registered learner yet, no event
        }
        $res   = Mage::getSingleton('core/resource');
        $write = $res->getConnection('core_write');
        $read  = $res->getConnection('core_read');
        $runs  = $res->getTableName('course_runs');

        list($title, $virtual, $link) = $this->_facts($r);

        $event  = $this->_findEvent($r, $title);
        $action = 'linked existing';
        if (!$event) {
            $action = 'created';
            if ($dryRun) {
                return $r['class_id'] . ' ' . $r['course_start_date'] . ' "' . $title . '": WOULD CREATE'
                    . ($link === '' ? ' + Meet link' : '');
            }
            $event = $this->_createEvent($r, $title, $virtual, $link);
        }

        $set = array('gcal_event_id' => (string) $event['id']);
        if (trim((string) $r['virtual_link']) === '') {
            $evLink = $link;
            if ($evLink === '' && preg_match('#^https?://\S+$#', trim((string) (isset($event['location']) ? $event['location'] : '')))) {
                $evLink = trim($event['location']);
            }
            if ($evLink === '' && !empty($event['hangoutLink'])) {
                $evLink = $event['hangoutLink'];
            }
            // An existing event with no link at all: put a Meet link on it.
            if ($evLink === '' && !$dryRun) {
                $patched = $this->_api('PATCH', '/calendars/' . rawurlencode($this->_calendarId) . '/events/'
                    . rawurlencode($event['id']) . '?conferenceDataVersion=1&sendUpdates=none',
                    array('conferenceData' => $this->_meetRequest($r)));
                $evLink = isset($patched['hangoutLink']) ? (string) $patched['hangoutLink'] : '';
            }
            if ($evLink !== '') {
                $set['virtual_link'] = $evLink;
            }
        }
        $summary = $r['class_id'] . ' ' . $r['course_start_date'] . ' "' . $title . '": ' . $action
            . ' "' . (isset($event['summary']) ? $event['summary'] : '') . '"'
            . (isset($set['virtual_link']) ? ' link=' . $set['virtual_link'] : '');
        if ($dryRun) {
            return $summary . ' (dry run)';
        }
        $write->update($runs, $set, array('run_id = ?' => (int) $r['run_id']));
        return $summary;
    }

    /** @return array [course title, is virtual, class link ('' when none)] */
    protected function _facts(array $r)
    {
        $res   = Mage::getSingleton('core/resource');
        $title = trim((string) (isset($r['course_title']) ? $r['course_title'] : '')); // column absent on some DBs
        if ($title === '') {
            $title = (string) Mage::getResourceModel('catalog/product')
                ->getAttributeRawValue((int) $r['product_id'], 'name', 0);
        }
        $link = trim((string) $r['virtual_link']);
        if ($link === '') {
            $link = trim((string) $res->getConnection('core_read')->fetchOne(
                "SELECT google_meet_url FROM " . $res->getTableName('course_courseware') . " WHERE product_id = ? LIMIT 1",
                array((int) $r['product_id'])
            ));
        }
        return array($title, (int) $r['mode_of_training'] !== 1, $link);
    }

    /** An event on the class's start date whose title names the course or class id. */
    protected function _findEvent(array $r, $title)
    {
        $day = new DateTime($r['course_start_date'], new DateTimeZone($this->_tz));
        $rsp = $this->_api('GET', '/calendars/' . rawurlencode($this->_calendarId) . '/events?' . http_build_query(array(
            'singleEvents' => 'true',
            'maxResults'   => 250,
            'timeMin'      => $day->format(DateTime::RFC3339),
            'timeMax'      => $day->modify('+1 day')->format(DateTime::RFC3339),
        )));
        $norm = function ($s) {
            return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower((string) $s)));
        };
        $want = $norm($title);
        $cid  = strtolower((string) $r['class_id']);
        foreach (isset($rsp['items']) ? $rsp['items'] : array() as $ev) {
            if (isset($ev['status']) && $ev['status'] === 'cancelled') continue;
            $have = $norm(isset($ev['summary']) ? $ev['summary'] : '');
            if (($want !== '' && strpos($have, $want) !== false) || ($cid !== '' && strpos($have, $cid) !== false)) {
                // A recurring-series instance → adopt the series itself.
                if (!empty($ev['recurringEventId'])) {
                    $ev['id'] = $ev['recurringEventId'];
                }
                return $ev;
            }
        }
        return null;
    }

    protected function _createEvent(array $r, $title, $virtual, $link)
    {
        $ev = $this->_eventBody($r, $title, $virtual, $link);
        // Created with no guests: the learners are added by _syncGuests. The trainer is never a guest
        // (user rule 2026-12-14): the class emails (ClassLearnerMail) carry the class details instead.
        $qs = array('sendUpdates' => 'none');
        if ($link === '') {
            $ev['conferenceData'] = $this->_meetRequest($r);
            $qs['conferenceDataVersion'] = 1;
        }
        return $this->_api('POST', '/calendars/' . rawurlencode($this->_calendarId) . '/events?' . http_build_query($qs), $ev);
    }

    /** The event as the class describes it: title, place, description, time, recurrence. */
    protected function _eventBody(array $r, $title, $virtual, $link)
    {
        $start = (string) $r['course_start_date'];
        $end   = $r['course_end_date'] ? (string) $r['course_end_date'] : $start;
        $span  = (int) round((strtotime($end) - strtotime($start)) / 86400) + 1;
        $n     = (int) $r['num_sessions'];

        $venue = trim(implode(' ', array_filter(array(
            $r['venue_block'], $r['venue_street'], $r['venue_building'],
            $r['venue_floor'] ? '#' . $r['venue_floor'] . ($r['venue_unit'] ? '-' . $r['venue_unit'] : '') : '',
            $r['postal_code'],
        ))));
        $lms = Mage::getBaseUrl(Mage_Core_Model_Store::URL_TYPE_WEB) . 'lmslogin';
        $desc = array(
            'Class ID: ' . $r['class_id'],
            'Course: ' . $title . ' (' . $r['course_sku'] . ')',
        );
        if ($span > 1) {
            $desc[] = 'Dates: ' . $start . ' to ' . $end . ($n && $n !== $span ? ' (' . $n . ' sessions — see the class schedule)' : '');
        }
        if ($virtual && $link !== '') {
            $desc[] = 'Virtual Training Link: ' . $link;
        }
        $desc[] = 'LMS: ' . $lms;

        $ev = array(
            'summary'     => ($virtual ? '[VIRTUAL] ' : '') . $title . ' (' . $r['class_id'] . ')',
            'location'    => $virtual ? ($link !== '' ? $link : 'Virtual Class') : $venue,
            'description' => implode("\n", $desc),
            'guestsCanSeeOtherGuests' => false,
            'guestsCanInviteOthers'   => false,
        );
        if ($r['course_start_time'] && $r['course_end_time']) {
            $ev['start'] = array('dateTime' => $start . 'T' . substr($r['course_start_time'], 0, 8), 'timeZone' => $this->_tz);
            $ev['end']   = array('dateTime' => $start . 'T' . substr($r['course_end_time'], 0, 8), 'timeZone' => $this->_tz);
        } else {
            $ev['start'] = array('date' => $start);
            $ev['end']   = array('date' => date('Y-m-d', strtotime($start . ' +1 day')));
        }
        // Consecutive multi-day class → one daily series. Non-consecutive
        // sessions (num_sessions < span) stay a single first-day event.
        if ($span > 1 && (!$n || $n === $span)) {
            $ev['recurrence'] = array('RRULE:FREQ=DAILY;COUNT=' . $span);
        }
        return $ev;
    }

    protected function _meetRequest(array $r)
    {
        return array('createRequest' => array(
            'requestId'             => $r['class_id'] . '-' . time(),
            'conferenceSolutionKey' => array('type' => 'hangoutsMeet'),
        ));
    }

    /** Cancelled = the class page's rule: its TMS handover link is inactive. */
    protected function _cancelled(array $r)
    {
        $link = Mage::helper('mmd_rolemanager/handover')->link((int) $r['run_id']);
        return $link && !(int) $link['active'];
    }

    /**
     * The learners who belong on the event: the class roster (valid emails, never
     * the trainer) minus anyone whose every order for this course is cancelled or
     * closed. A learner with no order (Quick Register, QR check-in, /lmslogin) stays.
     */
    protected function _roster(array $r)
    {
        $res   = Mage::getSingleton('core/resource');
        $read  = $res->getConnection('core_read');
        $order = $res->getTableName('sales/order');
        $item  = $res->getTableName('sales/order_item');
        $out   = array();
        foreach (Mage::getSingleton('mmd_rolemanager/classLearnerMail')->roster($r) as $email) {
            $states = $read->fetchCol(
                "SELECT o.state FROM `$order` o JOIN `$item` i ON i.order_id = o.entity_id
                  WHERE i.product_id = ? AND LOWER(o.customer_email) = ?",
                array((int) $r['product_id'], $email)
            );
            if ($states && !array_diff($states, array('canceled', 'closed'))) {
                continue;
            }
            $out[] = $email;
        }
        return $out;
    }

    /**
     * Add the class's registered learners to its event. Guests already on the
     * event (whoever added them) stay; nobody is removed.
     *
     * With $details the event's title, time, venue and description are rewritten too.
     *
     * @return string|null|false a log line, null when nothing changed, false when the
     *                           event no longer exists on Google (the class was unlinked)
     */
    protected function _syncGuests(array $r, $dryRun, $details = false)
    {
        if ($this->_cancelled($r)) {
            return null;
        }
        $roster = $this->_roster($r);
        sort($roster);
        $hash = sha1(implode("\n", $roster));
        if (!$details && (!$roster || $hash === (string) $r['gcal_guests_hash'])) {
            return null;
        }
        $path  = '/calendars/' . rawurlencode($this->_calendarId) . '/events/' . rawurlencode($r['gcal_event_id']);
        $event = $this->_api('GET', $path);
        if (isset($event['status']) && $event['status'] === 'cancelled') {
            // The class is the source: unlink, so the next pass links or creates its event again.
            if (!$dryRun) {
                $res = Mage::getSingleton('core/resource');
                $res->getConnection('core_write')->update($res->getTableName('course_runs'),
                    array('gcal_event_id' => null, 'gcal_guests_hash' => null), array('run_id = ?' => (int) $r['run_id']));
            }
            return false;
        }
        $guests = isset($event['attendees']) && is_array($event['attendees']) ? $event['attendees'] : array();
        $have   = array();
        foreach ($guests as $g) {
            $have[strtolower(trim((string) (isset($g['email']) ? $g['email'] : '')))] = true;
        }
        $add = array_values(array_filter($roster, function ($e) use ($have) {
            return !isset($have[$e]);
        }));
        $line = $r['class_id'] . ' ' . $r['course_start_date'] . ': ' . count($add) . ' learner(s) '
            . ($dryRun ? 'WOULD BE added' : 'added') . ' to the event (' . count($roster) . ' registered)'
            . ($details ? ', event details rewritten from the class' : '');
        if ($dryRun) {
            return $line;
        }
        // Learners of one class are strangers to each other: never show them the guest list.
        $patch = array('guestsCanSeeOtherGuests' => false, 'guestsCanInviteOthers' => false);
        if ($add) {
            foreach ($add as $email) {
                $guests[] = array('email' => $email);
            }
            $patch['attendees'] = $guests;
        }
        if ($details) {
            list($title, $virtual, $link) = $this->_facts($r);
            $patch += $this->_eventBody($r, $title, $virtual, $link);
            if (!isset($patch['recurrence'])) {
                $patch['recurrence'] = array(); // a class cut to one day drops its series
            }
        }
        if ($add || $details) {
            // sendUpdates=none: Google never emails a learner about being added or about a change.
            $this->_api('PATCH', $path . '?sendUpdates=none', $patch);
        }
        $res = Mage::getSingleton('core/resource');
        $res->getConnection('core_write')->update($res->getTableName('course_runs'),
            array('gcal_guests_hash' => $hash), array('run_id = ?' => (int) $r['run_id']));
        return $line;
    }

    /** src= of the Calendar Embed URL, else the site mailbox's primary calendar. */
    protected function _calendarId()
    {
        $url = trim((string) Mage::getStoreConfig('mmd_company/google/calendar_url'));
        if ($url !== '') {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
            if (!empty($q['src'])) {
                return (string) (is_array($q['src']) ? reset($q['src']) : $q['src']);
            }
        }
        return trim((string) Mage::getStoreConfig('mmd_email/google/user'));
    }

    protected function _api($method, $path, array $body = null)
    {
        if (!$this->_token) {
            $this->_token = Mage::helper('mmd_email/gmail')->getServiceAccountToken(self::SCOPE);
        }
        $ch = curl_init(self::API . $path);
        $headers = array('Authorization: Bearer ' . $this->_token, 'Accept: application/json');
        $opts = array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_CUSTOMREQUEST  => $method,
        );
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $opts[CURLOPT_POSTFIELDS] = json_encode($body);
        }
        $opts[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opts);
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($code === 204) {
            return array();
        }
        $rsp = json_decode((string) $raw, true);
        if ($raw === false || $code >= 400 || !is_array($rsp)) {
            throw new Exception('Calendar API ' . $method . ' HTTP ' . $code . ': ' . ($err ?: substr((string) $raw, 0, 300)));
        }
        return $rsp;
    }
}
