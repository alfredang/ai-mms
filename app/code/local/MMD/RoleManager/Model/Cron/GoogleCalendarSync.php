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
 * Non-WSQ Registration Subflow (user requests 2026-12-18 and 2026-12-21):
 *
 * 1. Events, as soon as a learner registers (user request 2026-12-21; until then only
 *    once Confirmed). A class with no gcal_event_id, not cancelled, with at least one
 *    registered learner whose order is not cancelled gets its events while it is still
 *    Pending, with no Meet link yet. When a trainer
 *    accepts, the class is Confirmed and the next write makes the Meet link, adds the
 *    trainer and rewrites the events. One event for every class day, never a recurring
 *    series: day 1 is course_runs.gcal_event_id, the other days are in
 *    mmd_class_gcal_day (migration 2014). To never duplicate, an event already on
 *    the start day that names this class, or its course and no other class, is linked
 *    as day 1 instead of creating one (that look-up is the only read). A class that still
 *    has a recurring series (written before 2026-12-18) is turned into day events
 *    the next time it is written.
 * 2. Meet link, only once the class is Confirmed (_ensureMeet). Day 1 of a class with
 *    no link gets a Google Meet link, whatever the class type (classroom too), saved to
 *    course_runs.virtual_link so the class
 *    page (Virtual Class Link) and emails show it. Every other day's event carries
 *    the same Meet (day 1's conferenceData is copied onto it).
 * 3. Guests. Every registered learner and the class's trainer are guests of every
 *    day's event. A new registration is added to the existing events. Someone this site
 *    knows has left is taken off (a learner whose orders are all cancelled, a replaced
 *    trainer); a guest it does not know stays. course_runs.gcal_guests_hash remembers the
 *    guests and days already written, so an unchanged class costs no API call.
 *    Google never emails anyone: every write uses sendUpdates=none, so nobody
 *    is notified of being added or of a later change to the event (user rule
 *    2026-12-14). Learners never see each other on the guest list.
 * 4. Class edited (details = true, and always from the manual button): every
 *    event's title, time, venue / link and description are rewritten from the
 *    class; a day the class no longer has loses its event, a new day gets one.
 *    A removed class has its events deleted (removeClassEvents).
 *
 * 5. Same event as ai-lms-tms (user request 2026-12-21; both write to the same calendar):
 *    title, place, colour, description, guest rules and Meet request follow its
 *    lib/calendar/basicClassCalendar.ts, courseInfoDescription.ts and eventMeet.ts; keep
 *    _eventBody() and _ensureMeet() in step with them. A Virtual or Hybrid class's Meet
 *    room records automatically (_ensureRecording, its meetRecording.ts; same permission
 *    as the co-host below).
 *
 * 6. Co-host (user rule 2026-12-15). The class's trainer is made co-host of the
 *    class's Google Meet room through the Meet REST API (spaces.members, role
 *    COHOST; the site mailbox stays the owner). It needs the scope MEET_SCOPE delegated to the service account
 *    in the Google Workspace Admin console (Security > API controls > Domain-wide
 *    delegation) and the Google Meet REST API enabled on its Cloud project; until
 *    then every class reports "co-host not set: ..." and nothing else is affected.
 *
 * Kill switch: mmd/gcal_sync/enabled = 0.
 *
 * SINGAPORE (user request 2026-12-28): with mmd/lms_class_calendar/enabled = 1 this site writes
 * nothing to Google Calendar. Every public method below hands the class to
 * MMD_RoleManager_Model_LmsClassCalendar, which sends it to the LMS Admin Calendar; the LMS writes
 * Google Calendar from there. Malaysia and Ghana keep writing Google themselves.
 */
class MMD_RoleManager_Model_Cron_GoogleCalendarSync
{
    const LOG_FILE = 'gcal-sync.log';
    const SCOPE    = 'https://www.googleapis.com/auth/calendar';
    const API      = 'https://www.googleapis.com/calendar/v3';
    const MEET_API   = 'https://meet.googleapis.com';
    /** Both must be delegated: settings = open the room, host management, recording; created = list and add co-hosts. */
    const MEET_SCOPE = 'https://www.googleapis.com/auth/meetings.space.settings https://www.googleapis.com/auth/meetings.space.created';
    const OLD_LABEL  = 'Class ID (Course Run ID):'; // description written before 2026-12-21: rewritten in the LMS format
    const PENDING  = 'pending'; // course_runs.gcal_guests_hash: marked by a storefront request, see drain()

    protected $_token;
    protected $_calendarId;
    protected $_tz;
    protected $_meetToken;       // null = not asked yet, false = refused (asked once per process)
    protected $_meetTokenError = '';

    /**
     * The writer that replaces this one where the LMS Admin Calendar comes first (Singapore), else null.
     * @return MMD_RoleManager_Model_LmsClassCalendar|null
     */
    protected function _lms()
    {
        $lms = Mage::getSingleton('mmd_rolemanager/lmsClassCalendar');
        return $lms->isEnabled() ? $lms : null;
    }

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
        if ($lms = $this->_lms()) {
            $lms->drain();
            return;
        }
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
        if ($lms = $this->_lms()) {
            return $lms->push($runId, $details);
        }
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

    /**
     * Delete every event of a class that has been removed (day 1 and the other days). Never throws.
     * @param string $classId the removed class's C###### number (the LMS Admin Calendar needs it)
     */
    public function removeClassEvents($runId, $eventId, $classId = '')
    {
        if ($lms = $this->_lms()) {
            $lms->removeClassEvents($runId, $eventId, $classId);
            return;
        }
        $this->removeEvent($eventId);
        try {
            $res   = Mage::getSingleton('core/resource');
            $write = $res->getConnection('core_write');
            $table = $res->getTableName('mmd_class_gcal_day');
            foreach ($write->fetchCol("SELECT event_id FROM `$table` WHERE run_id = ?", array((int) $runId)) as $id) {
                $this->removeEvent($id);
            }
            $write->delete($table, array('run_id = ?' => (int) $runId));
        } catch (Exception $e) {
            Mage::log('run ' . (int) $runId . ' day events delete ERROR ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
        }
    }

    /**
     * Take one learner off the guest list of every day event of a class they have left (moved,
     * withdrawn or removed by staff). sendUpdates=none: Google emails nobody. Never throws.
     * @return int the number of events changed
     */
    public function removeGuest($runId, $email)
    {
        if ($lms = $this->_lms()) {
            return $lms->removeGuest($runId, $email);
        }
        $email   = strtolower(trim((string) $email));
        $changed = 0;
        try {
            if ($email === '' || !$this->_ready()) {
                return 0;
            }
            $res  = Mage::getSingleton('core/resource');
            $read = $res->getConnection('core_read');
            $ids  = $read->fetchCol('SELECT event_id FROM `' . $res->getTableName('mmd_class_gcal_day') . '` WHERE run_id = ?', array((int) $runId));
            $ids[] = (string) $read->fetchOne('SELECT gcal_event_id FROM `' . $res->getTableName('course_runs') . '` WHERE run_id = ?', array((int) $runId));
            foreach (array_unique(array_filter($ids)) as $id) {
                $path  = '/calendars/' . rawurlencode($this->_calendarId) . '/events/' . rawurlencode($id);
                $event = $this->_getEvent($path);
                if (!$event || !empty($event['attendeesOmitted'])) {
                    continue;
                }
                $guests = isset($event['attendees']) ? $event['attendees'] : array();
                $keep   = array();
                foreach ($guests as $guest) {
                    if (strtolower(trim((string) (isset($guest['email']) ? $guest['email'] : ''))) !== $email) {
                        $keep[] = $guest;
                    }
                }
                if (count($keep) !== count($guests)) {
                    $this->_patchEvent($path, $event, array('attendees' => $keep));
                    $changed++;
                }
            }
            // The guest hash no longer matches the events: the next write of this class checks them again.
            $res->getConnection('core_write')->update($res->getTableName('course_runs'),
                array('gcal_guests_hash' => null), array('run_id = ?' => (int) $runId, 'gcal_guests_hash <> ?' => self::PENDING));
            Mage::log('run ' . (int) $runId . ': ' . $email . ' taken off ' . $changed . ' event(s) (left the class)', Zend_Log::INFO, self::LOG_FILE);
        } catch (Exception $e) {
            Mage::log('run ' . (int) $runId . ' guest removal ERROR ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
        }
        return $changed;
    }

    /** @return bool false when writing is switched off, or this site has no service-account key or no calendar */
    protected function _ready()
    {
        if ($this->_lms()) {
            return false; // the LMS is the only writer of Google Calendar on this site
        }
        $on = Mage::getStoreConfig('mmd/gcal_sync/enabled');
        if ($on !== null && $on !== '' && !(int) $on) {
            return false; // removals too: a local copy holds the live key
        }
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
        if ($lms = $this->_lms()) {
            return $lms->sync($dryRun, $runId, $details);
        }
        if (!$this->_ready()) {
            return array('skipped: Google Calendar writing is off (mmd/gcal_sync/enabled), no service-account key (mmd_email/google/sa_key) or no calendar');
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
                $line = $this->_ensureMeet($fresh, $dryRun);
                if ($line !== null) {
                    $out[]   = $line;
                    $details = true; // the link goes on every day's event
                    $fresh   = $write->fetchRow("SELECT * FROM `$runs` WHERE run_id = ?", array((int) $r['run_id']));
                }
                for ($try = 0; ; $try++) {
                    try {
                        $line = $this->_syncGuests($fresh, $dryRun, $details);
                        break;
                    } catch (Exception $e) {
                        // 412: the event changed after it was read, as when Google finishes a new Meet room. Read it again.
                        if ($try >= 2 || strpos($e->getMessage(), ' HTTP 412:') === false) {
                            throw $e;
                        }
                        sleep(1);
                    }
                }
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
                foreach (array($this->_ensureRecording($fresh, $dryRun), $this->_ensureCohost($fresh, $dryRun)) as $line) {
                    if ($line !== null) {
                        $out[] = $line;
                    }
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
        $confirmed = $this->_confirmed($r);
        if (!$confirmed && ($r['course_end_date'] ?: $r['course_start_date']) < Mage::getModel('core/date')->date('Y-m-d')) {
            return $r['class_id'] . ': class has ended without a trainer, no event';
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
                $more = count($this->_classDays($r)) - 1;
                return $r['class_id'] . ' ' . $r['course_start_date'] . ' "' . $title . '": WOULD CREATE'
                    . ($confirmed ? ($link === '' ? ' + Meet link' : '') : ' (Pending, no Meet link yet)')
                    . ($more ? ' + ' . $more . ' more day event(s)' : '');
            }
            $event = $this->_createEvent($r, $title, $virtual, $link);
        }
        $summary = $r['class_id'] . ' ' . $r['course_start_date'] . ' "' . $title . '": ' . $action
            . ' "' . (isset($event['summary']) ? $event['summary'] : '') . '"'
            . ($confirmed ? '' : ' (Pending: the Meet link is made once a trainer accepts)');
        if ($dryRun) {
            return $summary . ' (dry run)';
        }
        $write->update($runs, array('gcal_event_id' => (string) $event['id']), array('run_id = ?' => (int) $r['run_id']));
        return $summary;
    }

    /** The class page's Confirmed rule: a trainer accepted (or was assigned) and the class is not cancelled. */
    protected function _confirmed(array $r)
    {
        return Mage::helper('mmd_mobileapi/classDrive')->isConfirmed($r);
    }

    /**
     * A Confirmed class with no link gets one, saved as its Virtual Class Link: the course's own
     * Meet link, else the link already on its day-1 event, else a new Google Meet on that event.
     * A Pending class gets none (user request 2026-12-21).
     *
     * @return string|null a log line, null when there is nothing to do
     */
    protected function _ensureMeet(array $r, $dryRun)
    {
        if (trim((string) $r['virtual_link']) !== '' || $this->_cancelled($r) || !$this->_confirmed($r) || !$this->_roster($r)) {
            return null;
        }
        list(, , $link) = $this->_facts($r);
        if ($link === '') {
            $path  = '/calendars/' . rawurlencode($this->_calendarId) . '/events/' . rawurlencode($r['gcal_event_id']);
            $event = $this->_api('GET', $path);
            if (isset($event['status']) && $event['status'] === 'cancelled') {
                return null; // deleted on Google: _syncGuests unlinks it and the next round makes it again
            }
            if (preg_match('#^https?://\S+$#', trim((string) (isset($event['location']) ? $event['location'] : '')))) {
                $link = trim($event['location']);
            } else {
                $link = $this->_meetOf($event);
            }
            $conf = isset($event['conferenceData']) ? $event['conferenceData'] : array();
            $status = isset($conf['createRequest']['status']['statusCode']) ? $conf['createRequest']['status']['statusCode'] : '';
            if ($link === '' && $conf && empty($conf['createRequest'])) {
                return $r['class_id'] . ': its event has another meeting provider, no Meet link made'; // never replaced
            }
            if ($link === '' && $dryRun) {
                return $r['class_id'] . ': Meet link WOULD BE made';
            }
            if ($link === '') {
                if (empty($conf['createRequest']) || $status === 'failure') { // a request still running is not repeated
                    $this->_patchEvent($path . '?conferenceDataVersion=1', $event, array('conferenceData' => array('createRequest' => array(
                        'requestId'             => 'mms-' . hash('sha256', $this->_calendarId . '|' . $event['id'] . '|' . $event['etag']),
                        'conferenceSolutionKey' => array('type' => 'hangoutsMeet'),
                    ))));
                }
                for ($try = 0; $try < 3 && $link === ''; $try++) { // Google may make the room a moment later
                    if ($try) {
                        usleep(750000);
                    }
                    $link = $this->_meetOf($this->_api('GET', $path));
                }
            }
        }
        if ($link === '') {
            return $r['class_id'] . ': ERROR Google gave no Meet link; the next change to the class tries again';
        }
        if (!$dryRun) {
            $res = Mage::getSingleton('core/resource');
            $res->getConnection('core_write')->update($res->getTableName('course_runs'),
                array('virtual_link' => $link), array('run_id = ?' => (int) $r['run_id']));
        }
        return $r['class_id'] . ': class link ' . ($dryRun ? 'WOULD BE ' : '') . $link;
    }

    /** The Google Meet link of an event, '' when it has none. */
    protected function _meetOf(array $event)
    {
        $text = (isset($event['hangoutLink']) ? $event['hangoutLink'] : '') . ' ';
        foreach (isset($event['conferenceData']['entryPoints']) ? $event['conferenceData']['entryPoints'] : array() as $entry) {
            $text .= (isset($entry['uri']) ? $entry['uri'] : '') . ' ';
        }
        $text .= isset($event['description']) ? $event['description'] : '';
        return preg_match('#https://meet\.google\.com/[a-z]{3}-[a-z]{4}-[a-z]{3}\b#i', $text, $m) ? strtolower($m[0]) : '';
    }

    /** @return array [course title, is virtual, class link ('' when none; the course's Meet link only once Confirmed)] */
    protected function _facts(array $r)
    {
        $res   = Mage::getSingleton('core/resource');
        $title = trim((string) (isset($r['course_title']) ? $r['course_title'] : '')); // column absent on some DBs
        if ($title === '') {
            $title = (string) Mage::getResourceModel('catalog/product')
                ->getAttributeRawValue((int) $r['product_id'], 'name', 0);
        }
        $link = trim((string) $r['virtual_link']);
        if ($link === '' && $this->_confirmed($r)) {
            $link = trim((string) $res->getConnection('core_read')->fetchOne(
                "SELECT google_meet_url FROM " . $res->getTableName('course_courseware') . " WHERE product_id = ? LIMIT 1",
                array((int) $r['product_id'])
            ));
        }
        return array($title, (int) $r['mode_of_training'] === 2, $link); // Hybrid (3) has a venue
    }

    /**
     * This class's event on its start date: the one that names its class id, else one whose
     * title names the course and that belongs to no other class. ai-lms-tms writes to the same
     * calendar, and a course can have two classes on one day, so the title alone never decides.
     */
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
        $res   = Mage::getSingleton('core/resource');
        $read  = $res->getConnection('core_read');
        $found = null;
        foreach (isset($rsp['items']) ? $rsp['items'] : array() as $ev) {
            if (isset($ev['status']) && $ev['status'] === 'cancelled') continue;
            // A recurring-series instance: adopt the series itself (_syncGuests turns it into day events).
            if (!empty($ev['recurringEventId'])) {
                $ev['id'] = $ev['recurringEventId'];
            }
            $have = $norm(isset($ev['summary']) ? $ev['summary'] : '');
            $text = trim(strip_tags(preg_replace('#<br\b[^>]*>|</?(?:p|div|li)\b[^>]*>#i', "\n", (string) (isset($ev['description']) ? $ev['description'] : ''))));
            $id   = preg_match('/^\s*(?:MMS Class ID|Class ID \(Course Run ID\))\s*:\s*([A-Z]{1,2}\d{6,})/mi', $text, $m) ? strtolower($m[1]) : '';
            if ($cid !== '' && ($id === $cid || ($id === '' && strpos($have, $cid) !== false))) {
                return $ev;
            }
            $code = preg_match('/^\s*Course Code\s*:\s*([A-Z0-9-]+)/mi', $text, $m) ? strtoupper($m[1]) : '';
            if ($found || $id !== '' || $want === '' || strpos($have, $want) === false
                || ($code !== '' && $code !== strtoupper((string) $r['course_sku']))
                || preg_match('/^\s*Course Run ID\s*:/mi', $text) || preg_match('/\bWSQ - /', (string) $ev['summary'])
                || $read->fetchOne('SELECT 1 FROM ' . $res->getTableName('course_runs') . ' WHERE gcal_event_id = ? LIMIT 1', array($ev['id']))
                || $read->fetchOne('SELECT 1 FROM ' . $res->getTableName('mmd_class_gcal_day') . ' WHERE event_id = ? LIMIT 1', array($ev['id']))) {
                continue;
            }
            $found = $ev;
        }
        return $found;
    }

    protected function _createEvent(array $r, $title, $virtual, $link)
    {
        $ev = $this->_eventBody($r, $title, $virtual, $link);
        // Day 1, created with no guests and no Meet: _ensureMeet makes the Meet once Confirmed;
        // _syncGuests adds the learners and the trainer and makes the other days' events.
        return $this->_api('POST', '/calendars/' . rawurlencode($this->_calendarId) . '/events?sendUpdates=none', $ev);
    }

    /**
     * The class days: the order option's own day list when the days are not consecutive
     * ("18/19/25/26 Jul"), else every day from start to end (only the start day when the
     * class has fewer sessions than days and no list).
     */
    protected function _classDays(array $r)
    {
        $start = (string) $r['course_start_date'];
        $end   = $r['course_end_date'] ? (string) $r['course_end_date'] : $start;
        $span  = min(60, (int) round((strtotime($end) - strtotime($start)) / 86400) + 1);
        $n     = (int) $r['num_sessions'];
        try {
            $days = array_values(array_unique(array_filter((array) Mage::helper('mmd_attendance')->classDaysForRun($r))));
            sort($days);
        } catch (Exception $e) {
            $days = array();
        }
        if (count($days) >= 2 && $days[0] === $start) {
            return $days;
        }
        if ($span > 1 && (!$n || $n === $span)) {
            $days = array();
            for ($i = 0; $i < $span; $i++) {
                $days[] = date('Y-m-d', strtotime($start . ' +' . $i . ' day'));
            }
            return $days;
        }
        return array($start);
    }

    /**
     * One day's event as the class describes it, in the ai-lms-tms format (desiredSnapshot in
     * its basicClassCalendar.ts): title, place, colour, description, time. Never a recurrence: a class of several days has one event per day (user request 2026-12-18).
     *
     * @param string|null $date the class day (default: the start date)
     */
    protected function _eventBody(array $r, $title, $virtual, $link, $date = null)
    {
        $start = (string) $r['course_start_date'];
        $days  = $this->_classDays($r);
        $date  = $date ?: $start;
        $dayNo = array_search($date, $days, true);
        $dayNo = $dayNo === false ? 1 : $dayNo + 1;

        $venue = $this->_venue($r, $virtual);
        // The label "Course Run ID:" is left to ai-lms-tms, which looks its TGS- classes up by it on this calendar.
        $desc = 'Course Title: ' . $title . "\nCourse Code: " . $r['course_sku'] . "\nMMS Class ID: " . $r['class_id']
            . "\n\nCourseware/LMS: " . Mage::getBaseUrl(Mage_Core_Model_Store::URL_TYPE_WEB) . 'lmslogin';
        if ($link !== '') {
            $desc .= "\n\n" . (strpos($link, 'meet.google.com') !== false ? 'Google Meet: ' : 'Booking meeting link: ') . $link;
        }
        $now  = new DateTime('now', new DateTimeZone($this->_tz));
        $zone = array('Asia/Singapore' => 'SGT', 'Asia/Kuala_Lumpur' => 'MYT');
        $desc .= "\n\n*Autogenerated by LMS : " . $now->format('j M Y, g.iA') . ' '
            . (isset($zone[$this->_tz]) ? $zone[$this->_tz] : $now->format('T'));

        $ev = array(
            'summary'     => (count($days) > 1 ? 'Day ' . $dayNo . ' - ' : '') . ($virtual ? '[VIRTUAL] ' : '') . $title,
            'location'    => $virtual ? 'Virtual Classroom' : $venue,
            'colorId'     => $virtual ? '5' : (preg_match('/\bexternal\b/i', $title) ? '8' : '9'),
            'description' => $desc,
        ) + $this->_eventRules($r);
        if ($r['course_start_time'] && $r['course_end_time']) {
            $ev['start'] = array('dateTime' => $date . 'T' . substr($r['course_start_time'], 0, 8), 'timeZone' => $this->_tz);
            $ev['end']   = array('dateTime' => $date . 'T' . substr($r['course_end_time'], 0, 8), 'timeZone' => $this->_tz);
        } else {
            $ev['start'] = array('date' => $date);
            $ev['end']   = array('date' => date('Y-m-d', strtotime($date . ' +1 day')));
        }
        return $ev;
    }

    /** The place typed on the class, '' when none is. */
    protected function _typedVenue(array $r)
    {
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
        return $venue;
    }

    /** The class's address: the one typed on it, else (not a virtual class) the academy address, as on the class page. */
    protected function _venue(array $r, $virtual)
    {
        $venue = $this->_typedVenue($r);
        if ($venue === '' && !$virtual) {
            try {
                $venue = trim((string) Mage::helper('mmd_mobileapi/classPage')->venue($r, 1));
            } catch (Exception $e) {
                $venue = '';
            }
        }
        return $venue;
    }

    /**
     * On every event written: guests cannot see each other (learners of one class are strangers),
     * invite others or change the event, and the event remembers its class and trainer, so a
     * trainer who is replaced later is known and taken off it.
     */
    protected function _eventRules(array $r)
    {
        return array(
            'guestsCanSeeOtherGuests' => false,
            'guestsCanInviteOthers'   => false,
            'guestsCanModify'         => false,
            'extendedProperties'      => array('private' => array(
                'mmsClassId' => (string) $r['class_id'], 'mmsTrainer' => $this->_trainerEmail($r),
            )),
        );
    }

    /** The class trainer's email, '' when there is none or it is the calendar's own mailbox. */
    protected function _trainerEmail(array $r)
    {
        $trainer = Mage::helper('mmd_rolemanager/trainer')->resolveRunTrainer($r);
        $email   = $trainer ? strtolower(trim((string) $trainer['email'])) : '';
        return filter_var($email, FILTER_VALIDATE_EMAIL)
            && $email !== strtolower(trim((string) Mage::getStoreConfig('mmd_email/google/user'))) ? $email : '';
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

    /** The event's guests: the learners on the roster and the class's trainer (user request 2026-12-18). */
    protected function _guests(array $r)
    {
        $guests = $this->_roster($r);
        $email  = $this->_trainerEmail($r);
        if ($email !== '' && $guests) {
            $guests[] = $email;
        }
        $guests = array_values(array_unique($guests));
        sort($guests);
        return $guests;
    }

    /**
     * People this site knows have left the class: a learner still on the roster whose orders are
     * all cancelled, and a trainer who accepted it earlier but is no longer its trainer. (A learner
     * who is rescheduled, withdraws or is removed by staff is taken off by removeGuest.)
     */
    protected function _departed(array $r, array $guests)
    {
        $res  = Mage::getSingleton('core/resource');
        $left = Mage::getSingleton('mmd_rolemanager/classLearnerMail')->roster($r);
        foreach ($res->getConnection('core_read')->fetchCol('SELECT trainer_email FROM '
            . $res->getTableName('course_run_trainer_invitations') . " WHERE run_id = ? AND status = 'accepted'", array((int) $r['run_id'])) as $email) {
            $left[] = strtolower(trim((string) $email));
        }
        return array_values(array_diff($left, $guests));
    }

    /**
     * Add the class's learners and trainer to the events of every class day, making the
     * events of days that have none (with day 1's Meet). People known to have left the class
     * are taken off (_departed); any other guest already on an event stays.
     *
     * With $details every event's title, time, venue and description are rewritten too,
     * and a day the class no longer has loses its event.
     *
     * @return string|null|false a log line, null when nothing changed, false when the
     *                           day-1 event no longer exists on Google (the class was unlinked)
     */
    protected function _syncGuests(array $r, $dryRun, $details = false)
    {
        if ($this->_cancelled($r)) {
            return null;
        }
        $guests = $this->_guests($r);
        $days   = $this->_classDays($r);
        $gone   = $this->_departed($r, $guests);
        $hash   = sha1(implode("\n", $guests) . '|' . implode(',', $days) . '|' . implode("\n", $gone) . '|lms');
        if (!$details && (!$guests || $hash === (string) $r['gcal_guests_hash'])) {
            return null;
        }
        $cal   = '/calendars/' . rawurlencode($this->_calendarId) . '/events/';
        $path  = $cal . rawurlencode($r['gcal_event_id']);
        $event = $this->_api('GET', $path); // day 1: a 404 stays an error, as before
        if (isset($event['status']) && $event['status'] === 'cancelled') {
            // The class is the source: unlink, so the next pass links or creates its event again.
            if (!$dryRun) {
                $res = Mage::getSingleton('core/resource');
                $res->getConnection('core_write')->update($res->getTableName('course_runs'),
                    array('gcal_event_id' => null, 'gcal_guests_hash' => null), array('run_id = ?' => (int) $r['run_id']));
            }
            return false;
        }
        // A recurring series written before 2026-12-18 becomes the day-1 event plus one event per other day.
        $series = !empty($event['recurrence']);
        // Written before 2026-12-21: put into the ai-lms-tms format.
        if ($series || strpos((string) (isset($event['description']) ? $event['description'] : ''), self::OLD_LABEL) !== false) {
            $details = true;
        }
        $res   = Mage::getSingleton('core/resource');
        $write = $res->getConnection('core_write');
        $table = $res->getTableName('mmd_class_gcal_day');
        $known = $write->fetchPairs("SELECT event_date, event_id FROM `$table` WHERE run_id = ?", array((int) $r['run_id']));
        $other = array_slice($days, 1);
        $make  = array_values(array_diff($other, array_keys($known)));
        $drop  = array_diff_key($known, array_flip($other));
        $line  = $r['class_id'] . ' ' . $r['course_start_date'] . ': ' . count($guests) . ' guest(s) (learners and trainer) '
            . ($dryRun ? 'WOULD BE on' : 'on') . ' ' . count($days) . ' day event(s)'
            . ($make ? ', ' . count($make) . ' day event(s) ' . ($dryRun ? 'WOULD BE ' : '') . 'made' : '')
            . ($details && $drop ? ', ' . count($drop) . ' old day event(s) ' . ($dryRun ? 'WOULD BE ' : '') . 'removed' : '')
            . ($series ? ', recurring series turned into day events' : '')
            . ($details ? ', event details rewritten from the class' : '');
        if ($dryRun) {
            return $line;
        }
        list($title, $virtual, $link) = $this->_facts($r);

        // Day 1.
        $patch = $this->_eventRules($r);
        list($merged, $add) = $this->_mergeRoster($event, $guests, $gone);
        if ($add) {
            $patch['attendees'] = $merged;
        }
        if ($details) {
            $patch += $this->_eventBody($r, $title, $virtual, $link, $days[0]);
            $patch['recurrence'] = array();
        }
        if ($add || $details) {
            // sendUpdates=none: Google never emails anyone about being added or about a change.
            $event = $this->_patchEvent($path, $event, $patch);
        }

        // The other days: one event each, carrying day 1's Meet (the fields ai-lms-tms classMeetOf copies).
        $meet = array();
        $conf = isset($event['conferenceData']) ? $event['conferenceData'] : array();
        if (!empty($conf['conferenceId']) && !empty($conf['entryPoints'])
            && isset($conf['conferenceSolution']['key']['type']) && $conf['conferenceSolution']['key']['type'] === 'hangoutsMeet') {
            $meet = array_intersect_key($event['conferenceData'], array_flip(array('conferenceId', 'conferenceSolution', 'entryPoints')));
        }
        foreach ($other as $day) {
            $dayEvent = isset($known[$day]) ? $this->_getEvent($cal . rawurlencode($known[$day])) : null;
            if ($dayEvent && (isset($dayEvent['status']) && $dayEvent['status'] === 'cancelled')) {
                $dayEvent = null;
            }
            if (!$dayEvent) {
                $body = $this->_eventBody($r, $title, $virtual, $link, $day);
                $body['attendees'] = array_map(function ($e) { return array('email' => $e); }, $guests);
                $qs = array('sendUpdates' => 'none');
                if ($meet) {
                    $body['conferenceData'] = $meet;
                    $qs['conferenceDataVersion'] = 1;
                }
                $made = $this->_api('POST', '/calendars/' . rawurlencode($this->_calendarId) . '/events?' . http_build_query($qs), $body);
                $write->insertOnDuplicate($table, array('run_id' => (int) $r['run_id'], 'event_date' => $day,
                    'event_id' => (string) $made['id']), array('event_id'));
                continue;
            }
            $patch = $this->_eventRules($r);
            list($merged, $add) = $this->_mergeRoster($dayEvent, $guests, $gone);
            if ($add) {
                $patch['attendees'] = $merged;
            }
            if ($details) {
                $patch += $this->_eventBody($r, $title, $virtual, $link, $day);
                if ($meet && empty($dayEvent['conferenceData']['conferenceId'])) {
                    $patch['conferenceData'] = $meet;
                }
            }
            if ($add || $details) {
                $dayPath = $cal . rawurlencode($known[$day]) . (isset($patch['conferenceData']) ? '?conferenceDataVersion=1' : '');
                $this->_patchEvent($dayPath, $dayEvent, $patch);
            }
        }
        // A day the class no longer has (new dates): its event goes. Only on a class edit.
        if ($details) {
            foreach ($drop as $day => $id) {
                $this->removeEvent($id);
                $write->delete($table, array('run_id = ?' => (int) $r['run_id'], 'event_date = ?' => $day));
            }
        }
        $write->update($res->getTableName('course_runs'),
            array('gcal_guests_hash' => $hash), array('run_id = ?' => (int) $r['run_id']));
        return $line;
    }

    /** A day event (other than day 1), or null when Google no longer has it (404 / 410): it is made again. */
    protected function _getEvent($path)
    {
        try {
            return $this->_api('GET', $path);
        } catch (Exception $e) {
            if (preg_match('/ HTTP (404|410):/', $e->getMessage())) {
                return null;
            }
            throw $e;
        }
    }

    /** @return array [the event's guest list, how many guests were added or taken off] */
    protected function _mergeRoster(array $event, array $roster, array $gone = array())
    {
        if (!empty($event['attendeesOmitted'])) {
            throw new Exception('Calendar guest list is incomplete');
        }
        // The trainer the event was written for, when somebody else teaches the class now.
        $gone[]  = isset($event['extendedProperties']['private']['mmsTrainer']) ? $event['extendedProperties']['private']['mmsTrainer'] : '';
        $guests  = array();
        $have    = array();
        $changed = 0;
        foreach ($event['attendees'] ?? array() as $guest) {
            $email = strtolower(trim((string) ($guest['email'] ?? '')));
            if ($email !== '' && in_array($email, $gone, true) && !in_array($email, $roster, true)
                && empty($guest['organizer']) && empty($guest['self'])) {
                $changed++;
                continue;
            }
            $guests[]     = $guest;
            $have[$email] = true;
        }
        foreach ($roster as $email) {
            if (!isset($have[$email])) {
                $guests[] = array('email' => $email);
                $changed++;
            }
        }
        return array($guests, $changed);
    }

    protected function _patchEvent($path, array $event, array $body)
    {
        if (empty($event['etag'])) {
            throw new Exception('Calendar event version is missing');
        }
        return $this->_api('PATCH', $path . (strpos($path, '?') === false ? '?' : '&') . 'sendUpdates=none', $body, $event['etag']);
    }

    /** @return string|null why the Meet REST API cannot be used, null when it can (asked once per process) */
    protected function _meetRefused()
    {
        if ($this->_meetToken === null) {
            try {
                $this->_meetToken = Mage::helper('mmd_email/gmail')->getServiceAccountToken(self::MEET_SCOPE);
            } catch (Exception $e) {
                $this->_meetToken      = false;
                $this->_meetTokenError = $e->getMessage();
            }
        }
        return $this->_meetToken !== false ? null : 'the Google Meet permission (' . self::MEET_SCOPE
            . ') is not delegated to the service account (' . substr($this->_meetTokenError, 0, 160) . ')';
    }

    /**
     * Auto-recording ON for the Google Meet room of a Virtual or Hybrid class, as ai-lms-tms
     * does (ensureMeetAutoRecording). Never throws: a refusal is one log line.
     *
     * @return string|null a log line, null when there is nothing to do
     */
    protected function _ensureRecording(array $r, $dryRun)
    {
        if (!in_array((int) $r['mode_of_training'], array(2, 3), true) || $this->_cancelled($r)
            || !preg_match('#meet\.google\.com/([a-z]{3}-[a-z]{4}-[a-z]{3})#i', (string) $r['virtual_link'], $m)) {
            return null;
        }
        $code = strtolower($m[1]);
        $who  = $r['class_id'] . ': auto-recording of ' . $code;
        $on   = function ($space) {
            return isset($space['config']['artifactConfig']['recordingConfig']['autoRecordingGeneration'])
                && $space['config']['artifactConfig']['recordingConfig']['autoRecordingGeneration'] === 'ON';
        };
        try {
            $refused = $this->_meetRefused();
            if ($refused !== null) {
                return $who . ' not set: ' . $refused;
            }
            list($c, $space) = $this->_meet('GET', 'v2/spaces/' . $code);
            if ($c >= 400 || empty($space['name'])) {
                return $who . ' not set: ' . $this->_meetError($c, $space);
            }
            if ($on($space)) {
                return null;
            }
            if ($dryRun) {
                return $who . ' WOULD BE turned on';
            }
            list($c, $space) = $this->_meet('PATCH', 'v2/' . $space['name']
                . '?updateMask=config.artifactConfig.recordingConfig.autoRecordingGeneration',
                array('config' => array('artifactConfig' => array('recordingConfig' => array('autoRecordingGeneration' => 'ON')))));
            if ($c >= 400) {
                return $who . ' not set: ' . $this->_meetError($c, $space);
            }
            return $who . ($on($space) ? ' turned on' : ' not set: Google Meet accepted the change but recording is still off (check the Workspace recording policy)');
        } catch (Exception $e) {
            return $who . ' not set: ' . $e->getMessage();
        }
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
            $refused = $this->_meetRefused();
            if ($refused !== null) {
                return $who . ' not set: ' . $refused;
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
            return 'only the room owner can change the room' . ($msg !== '' ? ' (' . substr($msg, 0, 160) . ')' : '');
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
