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
 * 5. Co-host (user rule 2026-12-15). The class's trainer is made co-host of the
 *    class's Google Meet room through the Meet REST API (spaces.members, role
 *    COHOST; the site mailbox stays the owner). The trainer is still not a guest
 *    of the event. It needs the scope MEET_SCOPE delegated to the service account
 *    in the Google Workspace Admin console (Security > API controls > Domain-wide
 *    delegation) and the Google Meet REST API enabled on its Cloud project; until
 *    then every class reports "co-host not set: ..." and nothing else is affected.
 *
 * Kill switch: mmd/gcal_sync/enabled = 0.
 */
class MMD_RoleManager_Model_Cron_GoogleCalendarSync
{
    const LOG_FILE = 'gcal-sync.log';
    const SCOPE    = 'https://www.googleapis.com/auth/calendar';
    const API      = 'https://www.googleapis.com/calendar/v3';
    const MEET_API   = 'https://meet.googleapis.com';
    const MEET_SCOPE = 'https://www.googleapis.com/auth/meetings.space.settings';
    const PENDING  = 'pending'; // course_runs.gcal_guests_hash: marked by a storefront request, see drain()

    protected $_token;
    protected $_calendarId;
    protected $_tz;
    protected $_meetToken;       // null = not asked yet, false = refused (asked once per process)
    protected $_meetTokenError = '';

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
            $fresh = $write->fetchRow("SELECT * FROM `$runs` WHERE run_id = ?", array((int) $r['run_id']));
            if ($fresh && trim((string) $fresh['gcal_event_id']) !== '') {
                $line = $this->_ensureCohost($fresh, $dryRun);
                if ($line !== null) {
                    $out[] = $line;
                }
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
                // The room was made with the event, so the description did not carry it yet.
                if (!$dryRun && $link === '' && strpos((string) (isset($event['description']) ? $event['description'] : ''), $evLink) === false) {
                    $body = $this->_eventBody($r, $title, $virtual, $evLink);
                    $this->_api('PATCH', '/calendars/' . rawurlencode($this->_calendarId) . '/events/'
                        . rawurlencode($event['id']) . '?sendUpdates=none',
                        array('description' => $body['description'], 'location' => $body['location']));
                }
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
        // The room field may hold the address followed by "Map <url>": the address alone.
        $room = trim((string) preg_replace('#\s*\bMap\s+https?://\S+#i', '', (string) $r['room']));
        if ($room !== '' && stripos($venue, $room) === false) {
            $venue = trim($venue . ($venue !== '' ? ', ' : '') . $room);
        }
        if ($venue === '' && !$virtual) {
            // No venue on the class: the class page shows the academy address, so does the event.
            try {
                $venue = trim((string) Mage::helper('mmd_mobileapi/classPage')->venue($r, 1));
            } catch (Exception $e) {
                $venue = '';
            }
        }
        // The class days: the order option's own day list when the days are not
        // consecutive ("18/19/25/26 Jul"), else the start-to-end span.
        $days = array();
        try {
            $days = array_values(array_unique(array_filter((array) Mage::helper('mmd_attendance')->classDaysForRun($r))));
            sort($days);
        } catch (Exception $e) {
            $days = array();
        }
        if (count($days) < 2 || $days[0] !== $start) {
            $days = array();
        }
        $trainer = Mage::helper('mmd_rolemanager/trainer')->resolveRunTrainer($r);
        $trainerName = $trainer ? trim((string) $trainer['name']) : '';
        $lms = Mage::getBaseUrl(Mage_Core_Model_Store::URL_TYPE_WEB) . 'lmslogin';
        // Every class fact on the event (user rule 2026-12-15). "Class ID" is the non-WSQ
        // course run ID; the label "Course Run ID:" alone is left to ai-lms-tms, which looks
        // its own TGS classes up by it on the same calendar.
        $desc = array(
            'Course Title: ' . $title,
            'Course Code: ' . $r['course_sku'],
            'Class ID (Course Run ID): ' . $r['class_id'],
            'Dates: ' . ($days ? implode(', ', $days) : $start . ($span > 1 ? ' to ' . $end : '')),
        );
        if ($r['course_start_time'] && $r['course_end_time']) {
            $desc[] = 'Time: ' . substr($r['course_start_time'], 0, 5) . ' to ' . substr($r['course_end_time'], 0, 5);
        }
        $desc[] = 'Mode: ' . ($virtual ? 'Virtual' : 'Physical');
        $desc[] = 'Venue: ' . ($virtual ? 'Online' : ($venue !== '' ? $venue : 'To be confirmed'));
        $desc[] = 'Trainer: ' . ($trainerName !== '' ? $trainerName : 'To be confirmed');
        if ($link !== '') {
            $desc[] = (strpos($link, 'meet.google.com') !== false ? 'Google Meet: ' : 'Virtual Training Link: ') . $link;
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
        // ONE event (so one Meet link) that repeats on every class day: a daily series for
        // consecutive days, the listed days otherwise.
        if ($days && count($days) !== $span) {
            $timed = isset($ev['start']['dateTime']);
            $more  = array();
            foreach (array_slice($days, 1) as $d) {
                $more[] = str_replace('-', '', $d) . ($timed ? 'T' . str_replace(':', '', substr($r['course_start_time'], 0, 8)) : '');
            }
            $ev['recurrence'] = array(($timed ? 'RDATE;TZID=' . $this->_tz . ':' : 'RDATE;VALUE=DATE:') . implode(',', $more));
        } elseif ($span > 1 && (!$n || $n === $span || $days)) {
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
        list($guests, $add) = $this->_mergeRoster($event, $roster);
        $line = $r['class_id'] . ' ' . $r['course_start_date'] . ': ' . count($add) . ' learner(s) '
            . ($dryRun ? 'WOULD BE added' : 'added') . ' to the event (' . count($roster) . ' registered)'
            . ($details ? ', event details rewritten from the class' : '');
        if ($dryRun) {
            return $line;
        }
        // Learners of one class are strangers to each other: never show them the guest list.
        $patch = array('guestsCanSeeOtherGuests' => false, 'guestsCanInviteOthers' => false);
        if ($add) {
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
            $this->_patchEvent($path, $event, $patch);
        }
        if (!empty($event['recurrence']) || !empty($patch['recurrence'])) {
            $this->_syncOccurrenceGuests($path, $roster, $r);
        }
        $res = Mage::getSingleton('core/resource');
        $res->getConnection('core_write')->update($res->getTableName('course_runs'),
            array('gcal_guests_hash' => $hash), array('run_id = ?' => (int) $r['run_id']));
        return $line;
    }

    protected function _mergeRoster(array $event, array $roster)
    {
        if (!empty($event['attendeesOmitted'])) {
            throw new Exception('Calendar guest list is incomplete');
        }
        $guests = $event['attendees'] ?? array();
        $have = array();
        foreach ($guests as $guest) {
            $have[strtolower(trim((string) ($guest['email'] ?? '')))] = true;
        }
        $added = array();
        foreach ($roster as $email) {
            if (!isset($have[$email])) {
                $guests[] = array('email' => $email);
                $added[] = $email;
            }
        }
        return array($guests, $added);
    }

    protected function _syncOccurrenceGuests($seriesPath, array $roster, array $run)
    {
        $timezone = new DateTimeZone($this->_tz);
        $first = new DateTimeImmutable($run['course_start_date'], $timezone);
        $last = new DateTimeImmutable($run['course_end_date'] ?: $run['course_start_date'], $timezone);
        $query = array('maxResults' => 250, 'timeMin' => $first->format(DateTime::RFC3339),
            'timeMax' => $last->modify('+1 day')->format(DateTime::RFC3339));
        $pageToken = '';
        do {
            $page = $this->_api('GET', $seriesPath . '/instances?' . http_build_query($query
                + ($pageToken === '' ? array() : array('pageToken' => $pageToken))));
            foreach ($page['items'] ?? array() as $occurrence) {
                if (($occurrence['status'] ?? '') === 'cancelled' || empty($occurrence['id'])) {
                    continue;
                }
                list($guests, $added) = $this->_mergeRoster($occurrence, $roster);
                if ($added) {
                    $path = '/calendars/' . rawurlencode($this->_calendarId) . '/events/' . rawurlencode($occurrence['id']);
                    $updated = $this->_patchEvent($path, $occurrence, array('attendees' => $guests));
                    list(, $unverified) = $this->_mergeRoster($updated, $roster);
                    if ($unverified) {
                        throw new Exception('Calendar occurrence guest update requires verification');
                    }
                }
            }
            $pageToken = (string) ($page['nextPageToken'] ?? '');
        } while ($pageToken !== '');
    }

    protected function _patchEvent($path, array $event, array $body)
    {
        if (empty($event['etag'])) {
            throw new Exception('Calendar event version is missing');
        }
        return $this->_api('PATCH', $path . '?sendUpdates=none', $body, $event['etag']);
    }

    /**
     * Make the class's trainer co-host of its Google Meet room. Never throws and never
     * stops the calendar write: a refusal is one log line.
     *
     * @return string|null a log line, null when there is nothing to do or to say
     */
    protected function _ensureCohost(array $r, $dryRun)
    {
        if ($this->_cancelled($r)) {
            return null;
        }
        if (!preg_match('#meet\.google\.com/([a-z]{3}-[a-z]{4}-[a-z]{3})#i', (string) $r['virtual_link'], $m)) {
            return null; // no Google Meet room on this class
        }
        $code    = strtolower($m[1]);
        $trainer = Mage::helper('mmd_rolemanager/trainer')->resolveRunTrainer($r);
        $email   = $trainer ? strtolower(trim((string) $trainer['email'])) : '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null; // no trainer yet: the next class change tries again
        }
        if ($email === strtolower(trim((string) Mage::getStoreConfig('mmd_email/google/user')))) {
            return null; // the trainer is the room's owner
        }
        $who = $r['class_id'] . ': co-host ' . $email;
        try {
            if ($this->_meetToken === null) {
                try {
                    $this->_meetToken = Mage::helper('mmd_email/gmail')->getServiceAccountToken(self::MEET_SCOPE);
                } catch (Exception $e) {
                    $this->_meetToken      = false;
                    $this->_meetTokenError = $e->getMessage();
                }
            }
            if ($this->_meetToken === false) {
                return $who . ' not set: the Google Meet permission (' . self::MEET_SCOPE
                    . ') is not delegated to the service account (' . substr($this->_meetTokenError, 0, 160) . ')';
            }
            list($code1, $space) = $this->_meet('GET', 'v2/spaces/' . $code);
            if ($code1 >= 400 || empty($space['name'])) {
                return $who . ' not set: ' . $this->_meetError($code1, $space);
            }
            $name    = $space['name']; // spaces/<id>
            $version = null;
            $fail    = array(0, null);
            // The members resource began in Google's Developer Preview: v2, then v2beta.
            foreach (array('v2', 'v2beta') as $v) {
                list($c, $list) = $this->_meet('GET', $v . '/' . $name . '/members?pageSize=100');
                if ($c < 400) {
                    foreach (isset($list['members']) && is_array($list['members']) ? $list['members'] : array() as $member) {
                        if (strtolower((string) (isset($member['email']) ? $member['email'] : '')) === $email
                            && isset($member['role']) && $member['role'] === 'COHOST') {
                            return null; // already co-host
                        }
                    }
                    $version = $v;
                    break;
                }
                $fail = array($c, $list);
                if ($c !== 404 && $c !== 501) {
                    break;
                }
            }
            if ($version === null) {
                return $who . ' not set: ' . $this->_meetError($fail[0], $fail[1]);
            }
            if ($dryRun) {
                return $who . ' WOULD BE added to ' . $code;
            }
            $body = array('email' => $email, 'role' => 'COHOST');
            list($c, $made) = $this->_meet('POST', $version . '/' . $name . '/members', $body);
            if ($c >= 400 && in_array($c, array(400, 412), true)
                && preg_match('/moderation|host management/i', $this->_meetError($c, $made))) {
                // Co-hosts need host management on the room: turn it on, then add once more.
                list($c2, $mod) = $this->_meet('PATCH', 'v2/' . $name . '?updateMask=config.moderation',
                    array('config' => array('moderation' => 'ON')));
                if ($c2 >= 400) {
                    return $who . ' not set: ' . $this->_meetError($c2, $mod);
                }
                list($c, $made) = $this->_meet('POST', $version . '/' . $name . '/members', $body);
            }
            if ($c >= 400 && $c !== 409) {
                return $who . ' not set: ' . $this->_meetError($c, $made);
            }
            return $who . ' added to ' . $code;
        } catch (Exception $e) {
            return $who . ' not set: ' . $e->getMessage();
        }
    }

    protected function _meetError($code, $body)
    {
        $msg = is_array($body) && isset($body['error']['message']) ? (string) $body['error']['message'] : '';
        if (stripos($msg, 'insufficient authentication scopes') !== false) {
            return 'the Google Meet permission (' . self::MEET_SCOPE . ') is not delegated to the service account';
        }
        if (preg_match('/has not been used in project|is disabled/i', $msg)) {
            return 'the Google Meet REST API is not enabled on the Google Cloud project';
        }
        if ($code === 404 || $code === 501) {
            return 'Google Meet does not offer co-host management to this project' . ($msg !== '' ? ' (' . substr($msg, 0, 160) . ')' : '');
        }
        if ($code === 403) {
            return 'only the room owner can add a co-host' . ($msg !== '' ? ' (' . substr($msg, 0, 160) . ')' : '');
        }
        return 'Google Meet API HTTP ' . $code . ($msg !== '' ? ': ' . substr($msg, 0, 200) : '');
    }

    /** @return array [http code, decoded body or null]; never throws on an HTTP error */
    protected function _meet($method, $path, array $body = null)
    {
        $ch = curl_init(self::MEET_API . '/' . $path);
        $headers = array('Authorization: Bearer ' . $this->_meetToken, 'Accept: application/json');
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
        if ($raw === false) {
            throw new Exception('Google Meet API ' . $method . ': ' . $err);
        }
        $rsp = json_decode((string) $raw, true);
        return array($code, is_array($rsp) ? $rsp : null);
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

    protected function _api($method, $path, array $body = null, $etag = null)
    {
        if (!$this->_token) {
            $this->_token = Mage::helper('mmd_email/gmail')->getServiceAccountToken(self::SCOPE);
        }
        $ch = curl_init(self::API . $path);
        $headers = array('Authorization: Bearer ' . $this->_token, 'Accept: application/json');
        if ($etag !== null) {
            $headers[] = 'If-Match: ' . $etag;
        }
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
