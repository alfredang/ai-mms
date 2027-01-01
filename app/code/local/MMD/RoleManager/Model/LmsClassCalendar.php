<?php
/**
 * Non-WSQ (C-prefix) classes on the LMS Admin Calendar, Singapore only (user request 2026-12-28:
 * "for non-wsq courses, all the registrations are always added to the LMS admin calendar first,
 * then the LMS admin calendar will add to Google Calendar, also all edit/delete must start from
 * the LMS admin calendar").
 *
 * This site keeps what it has always kept: the class (course_runs), its roster, the trainer
 * invitations, the class emails, attendance and certificates. What changes is who writes the
 * calendar. Every path that wrote a class to Google Calendar still calls
 * MMD_RoleManager_Model_Cron_GoogleCalendarSync, which hands the class to this model while
 * mmd/lms_class_calendar/enabled = 1. This model sends the LMS a full copy of the class; the LMS
 * puts it on its Admin Calendar and then writes Google Calendar (one event per class day, guests,
 * Meet link once Confirmed), and answers with the event ids and the Meet link, which are kept here.
 *
 * Staff edit or delete such a class on the LMS Admin Calendar only. The LMS then asks this site to
 * apply the change (/courses/api_lms_class, MMD_AgentApi_Model_LmsClassEdit).
 *
 * Nothing is lost when the LMS does not answer: the class stays in mmd_lms_class_sync (migration
 * 2059) with the time of the next try, and the every-minute class formation worker sends it again,
 * later and later, for about three days. The copy is always made at the moment it is sent, so a
 * late one is never out of date, and it carries the time it was read: the LMS ignores an older one.
 * A storefront request never calls the LMS; it only marks the class (gcal_guests_hash = 'pending').
 *
 * Only the class goes to the LMS this way. Orders stay as they were: only TGS- registrations are
 * sent to its order intake (LmsOrderPush, TmsRegistrationFeed).
 *
 * LMS side: ai-lms-tms lib/storefrontClass/*, POST /api/external/storefront-class. Keep both in step.
 */
class MMD_RoleManager_Model_LmsClassCalendar extends MMD_RoleManager_Model_Cron_GoogleCalendarSync
{
    const LOG_FILE    = 'lms-class-calendar.log';
    const ENABLED     = 'mmd/lms_class_calendar/enabled';
    const TABLE       = 'mmd_lms_class_sync';
    const ENDPOINT    = '/api/external/storefront-class';
    const SITE        = 'sg';
    const TIMEOUT     = 60;
    const BATCH       = 20;
    /** Minutes to the next try after the 1st, 2nd, ... failure; the last one repeats. */
    const MAX_TRIES   = 76;
    protected $_waits = array(1, 5, 15, 30, 60);

    /** The LMS could not be reached in this request: the rest of the batch waits for the next minute. */
    protected $_unreachable = false;

    public function isEnabled()
    {
        if (!Mage::getStoreConfigFlag(self::ENABLED)) {
            return false;
        }
        $store = Mage::app()->getDefaultStoreView();
        return $store && $store->getCode() === 'singapore';
    }

    /** This model is the one the parent hands over to. */
    protected function _lms()
    {
        return null;
    }

    /** Google Calendar is never written from here. */
    protected function _ready()
    {
        return false;
    }

    public function removeEvent($eventId)
    {
        // The LMS removes the events of a class; a single event is never removed from here.
    }

    /** @return string the LMS page where staff edit the class, '' when no LMS address is set */
    public function lmsCalendarUrl(array $run)
    {
        $url = Mage::getSingleton('courses/lmsOrderPush')->lmsUrl();
        return $url === '' ? '' : $url . '/?' . http_build_query(array(
            'view' => 'calendar', 'adminPage' => 'calendar',
            'date' => substr((string) $run['course_start_date'], 0, 10), 'storefrontClass' => (string) $run['class_id'],
        ));
    }

    /** Is this class (or, without one, this course) edited on the LMS Admin Calendar and not here? */
    public function manages($runId, $productId = 0)
    {
        if (!$this->isEnabled()) {
            return false;
        }
        $run = (int) $runId ? $this->_run($runId) : null;
        $sku = $run ? $run['course_sku'] : $this->_db()->fetchOne('SELECT sku FROM `' . $this->_t('catalog/product') . '` WHERE entity_id = ?', array((int) $productId));
        return $this->_isOurs(array('course_sku' => $sku));
    }

    /** @return array|null what is known about the class on the LMS (class page, Execution tab) */
    public function state($runId)
    {
        return $this->_db()->fetchRow('SELECT * FROM `' . $this->_t(self::TABLE) . '` WHERE run_id = ?', array((int) $runId)) ?: null;
    }

    /* ------------------------------------------------------------------ sending */

    /** Send the classes storefront requests marked, and those whose last try failed. Every minute; never throws. */
    public function drain()
    {
        try {
            $db = $this->_db();
            if (!(int) $db->fetchOne("SELECT GET_LOCK('mmd-lms-class-drain', 0)")) {
                return; // the last minute's run is still sending
            }
            try {
                $runs = $this->_t('course_runs');
                foreach ($db->fetchAll("SELECT run_id, class_id, course_sku FROM `$runs` WHERE gcal_guests_hash = ?", array(self::PENDING)) as $r) {
                    // Queued first, then unmarked: a crash in between sends the class twice, never not at all.
                    if ($this->_isOurs($r)) {
                        $this->_queue($r['run_id'], $r['class_id'], 'save');
                    }
                    $db->update($runs, array('gcal_guests_hash' => null),
                        array('run_id = ?' => (int) $r['run_id'], 'gcal_guests_hash = ?' => self::PENDING));
                }
                $due = $db->fetchAll('SELECT * FROM `' . $this->_t(self::TABLE) . '` WHERE next_try_at <= UTC_TIMESTAMP() ORDER BY next_try_at LIMIT ' . self::BATCH);
                foreach ($due as $row) {
                    if ($this->_unreachable) {
                        break;
                    }
                    $this->_send($row);
                }
            } finally {
                $db->fetchOne("SELECT RELEASE_LOCK('mmd-lms-class-drain')");
            }
        } catch (Throwable $e) {
            Mage::log('drain ERROR ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
        }
    }

    /** Send one class now. Never throws: a class that does not get through is sent again by drain(). */
    public function push($runId, $details = false)
    {
        try {
            $run = $this->_run($runId);
            if (!$run) {
                return array('class no longer exists');
            }
            if (!$this->_isOurs($run)) {
                return array($run['class_id'] . ': not a non-WSQ class, the LMS keeps its own calendar for it');
            }
            if ($why = $this->_unusable($run)) {
                return array('skipped: ' . $run['class_id'] . ' ' . $why);
            }
            $old = $this->state($runId);
            if ($old && $old['action'] === 'remove' && $old['class_id'] !== $run['class_id'] && $old['next_try_at']) {
                $this->_send($old); // the run number was used again: the removed class goes first
            }
            $this->_queue($run['run_id'], $run['class_id'], 'save');
            return array($this->_send($this->state($runId)));
        } catch (Throwable $e) {
            Mage::log('run ' . (int) $runId . ' ERROR ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            return array('ERROR ' . $e->getMessage());
        }
    }

    /** A learner left the class (moved, withdrawn or removed): off the LMS and every day's event. Never throws. */
    public function removeGuest($runId, $email)
    {
        $email = strtolower(trim((string) $email));
        try {
            $run = $this->_run($runId);
            if ($email === '' || !$run || !$this->_isOurs($run) || $this->_unusable($run)) {
                return 0;
            }
            $this->_queue($run['run_id'], $run['class_id'], 'save', array(), array($email));
            $line = $this->_send($this->state($runId));
            return strpos($line, 'ERROR') === false ? count($this->_eventIds($this->_run($runId))) : 0;
        } catch (Throwable $e) {
            Mage::log('run ' . (int) $runId . ' guest removal ERROR ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            return 0;
        }
    }

    /** The class is gone here: off the LMS Admin Calendar, which takes its events off Google Calendar. Never throws. */
    public function removeClassEvents($runId, $eventId, $classId = '')
    {
        try {
            $old     = $this->state($runId);
            $classId = $classId !== '' ? $classId : ($old ? (string) $old['class_id'] : '');
            if (!preg_match('/^C\d{6,}$/', $classId)) {
                Mage::log('run ' . (int) $runId . ' removed, but its class number is not known: remove it on the LMS Admin Calendar', Zend_Log::ERR, self::LOG_FILE);
                return;
            }
            $this->queueRemoval($runId, $eventId, $classId);
            $this->_send($this->state($runId));
        } catch (Throwable $e) {
            Mage::log('run ' . (int) $runId . ' removal ERROR ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
        }
    }

    /** Note a removed class for the LMS and forget its events here. @return array its event ids by day */
    public function queueRemoval($runId, $eventId, $classId, $delay = 0)
    {
        $db    = $this->_db();
        $table = $this->_t('mmd_class_gcal_day');
        $ids   = $db->fetchPairs("SELECT event_date, event_id FROM `$table` WHERE run_id = ?", array((int) $runId));
        if (trim((string) $eventId) !== '') {
            $ids['day1'] = trim((string) $eventId);
        }
        $this->_queue($runId, $classId, 'remove', $ids, array(), $delay);
        $db->delete($table, array('run_id = ?' => (int) $runId));
        return $ids;
    }

    /** Note that a class has to be sent again soon, without calling the LMS now. */
    public function queueSave($runId, $classId, array $departed = array(), $delay = 0)
    {
        $this->_queue($runId, $classId, 'save', array(), $departed, $delay);
    }

    /** One class, or every class that has not ended (one-off use from the command line). */
    public function sync($dryRun = false, $runId = null, $details = false)
    {
        $db   = $this->_db();
        $runs = $this->_t('course_runs');
        $ids  = $runId ? array((int) $runId) : $db->fetchCol(
            "SELECT run_id FROM `$runs` WHERE course_sku REGEXP '^C[0-9]' AND COALESCE(course_end_date, course_start_date) >= ? ORDER BY course_start_date, run_id",
            array(Mage::getModel('core/date')->date('Y-m-d')));
        $out = array();
        foreach ($ids as $id) {
            if (!$dryRun) {
                $out = array_merge($out, $this->push($id));
                continue;
            }
            $run = $this->_run($id);
            if (!$run) {
                continue;
            }
            $why   = $this->_isOurs($run) ? $this->_unusable($run) : 'is not a non-WSQ class';
            $c     = $why ? null : $this->snapshot($run);
            $out[] = $run['class_id'] . ' ' . $run['course_sku'] . ($why ? ': skipped, ' . $why : ': WOULD SEND ' . implode(', ', $c['days'])
                . ', ' . count($c['learners']) . ' learner(s), ' . ($c['confirmed'] ? 'Confirmed' : 'Pending') . ', ' . count((array) $c['eventIds']) . ' event(s) known');
        }
        return $out;
    }

    /* ------------------------------------------------------------------ the class as the LMS reads it */

    /** Everything the LMS needs to show the class and write its events. */
    public function snapshot(array $r)
    {
        $version = (int) round(microtime(true) * 1000); // when it was read: before reading
        list($title, $virtual, $link) = $this->_facts($r);
        $mode    = in_array((int) $r['mode_of_training'], array(1, 2, 3), true) ? (int) $r['mode_of_training'] : 1;
        $trainer = Mage::helper('mmd_rolemanager/trainer')->resolveRunTrainer($r);
        $guests  = $this->_guests($r);
        $state   = $this->state($r['run_id']);
        $gone    = array_merge($this->_departed($r, $guests), $state ? (json_decode((string) $state['departed'], true) ?: array()) : array());
        $base    = Mage::app()->getDefaultStoreView()->getBaseUrl(Mage_Core_Model_Store::URL_TYPE_WEB);
        return array(
            'site'        => self::SITE,
            'runId'       => (int) $r['run_id'],
            'classId'     => (string) $r['class_id'],
            'courseCode'  => strtoupper(trim((string) $r['course_sku'])),
            'courseTitle' => $title,
            'days'        => $this->_classDays($r),
            'startTime'   => substr((string) $r['course_start_time'], 0, 5),
            'endTime'     => substr((string) $r['course_end_time'], 0, 5),
            'mode'        => $mode,
            'venue'       => $this->_venue($r, $virtual),
            'venueText'   => $this->_typedVenue($r),
            'trainer'     => $trainer ? array('name' => (string) $trainer['name'], 'email' => (string) $trainer['email'], 'guest' => $this->_trainerEmail($r) !== '') : null,
            'confirmed'   => (bool) $this->_confirmed($r),
            'cancelled'   => (bool) $this->_cancelled($r),
            'learners'    => $this->_learners($r),
            'departed'    => array_values(array_diff(array_unique($gone), $guests)),
            'meetLink'    => preg_match('#^https?://\S+$#i', $link) ? $link : '',
            'loginUrl'    => $base . 'lmslogin',
            'adminUrl'    => $base . trim((string) Mage::getConfig()->getNode('admin/routers/adminhtml/args/frontName'), '/') . '/classes/view/run_id/' . (int) $r['run_id'] . '/',
            'eventIds'    => (object) $this->_eventIds($r),
            'version'     => $version,
        );
    }

    /** The class's days, in order. */
    public function classDays(array $r)
    {
        return $this->_classDays($r);
    }

    /** The roster by name: every learner still registered (see _roster), and those with no usable email address. */
    protected function _learners(array $r)
    {
        $in  = array_flip($this->_roster($r));
        $all = array_flip(Mage::getSingleton('mmd_rolemanager/classLearnerMail')->roster($r));
        $out = array();
        foreach ($this->_db()->fetchAll('SELECT learner_name, learner_email FROM `' . $this->_t('course_run_enrolments')
            . '` WHERE run_id = ? ORDER BY enrolment_id', array((int) $r['run_id'])) as $l) {
            $email = strtolower(trim((string) $l['learner_email']));
            $name  = trim((string) $l['learner_name']);
            if (isset($in[$email])) {
                $out[$email] = array('name' => $name !== '' ? $name : $email, 'email' => $email);
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) && $name !== '' && !isset($all[$email])) {
                $out[] = array('name' => $name, 'email' => '');
            }
        }
        return array_values($out);
    }

    /** @return array the class's Google events, day => event id */
    protected function _eventIds(array $r)
    {
        $ids = $this->_db()->fetchPairs('SELECT event_date, event_id FROM `' . $this->_t('mmd_class_gcal_day') . '` WHERE run_id = ?', array((int) $r['run_id']));
        if (trim((string) $r['gcal_event_id']) !== '') {
            $ids[(string) $r['course_start_date']] = trim((string) $r['gcal_event_id']);
        }
        ksort($ids);
        return $ids;
    }

    /* ------------------------------------------------------------------ small things */

    /** Send one row of the table. @return string what happened ("... ERROR ..." on failure) */
    protected function _send($row)
    {
        if (!$row) {
            return 'nothing to send';
        }
        $id   = (int) $row['run_id'];
        $body = array('dryRun' => false, 'action' => $row['action']);
        if ($row['action'] === 'remove') {
            $body['class'] = array('site' => self::SITE, 'runId' => $id, 'classId' => $row['class_id'],
                'version' => (int) round(microtime(true) * 1000), 'eventIds' => (object) (json_decode((string) $row['event_ids'], true) ?: array()));
        } else {
            $run = $this->_run($id);
            if (!$run || $run['class_id'] !== $row['class_id'] || $this->_unusable($run)) {
                $this->_db()->delete($this->_t(self::TABLE), array('run_id = ?' => $id, 'class_id = ?' => $row['class_id']));
                return $row['class_id'] . ': class no longer exists';
            }
            $body['class'] = $this->snapshot($run);
        }
        $answer = $this->_post($body);
        $json   = $answer['json'];
        $cal    = is_array($json) && isset($json['calendar']) && is_array($json['calendar']) ? $json['calendar'] : null;
        if ($answer['status'] === 200 && !empty($json['success']) && $cal) {
            if ($row['action'] === 'save' && empty($cal['skipped'])) {
                $this->_keep($run, $cal);
            }
            $note = isset($cal['note']) ? (string) $cal['note'] : '';
            if (!empty($cal['ok'])) {
                return $this->_done($row, $note);
            }
            return $this->_failed($row, 'on the LMS Admin Calendar, but not on Google Calendar yet: ' . $note);
        }
        if ($answer['status'] === 0) {
            $this->_unreachable = true;
        }
        $why = is_array($json) && !empty($json['errors']) ? implode('; ', array_map('strval', (array) $json['errors']))
            : (is_array($json) && !empty($json['error']) ? (string) $json['error'] : ($answer['error'] ?: 'HTTP ' . $answer['status']));
        return $this->_failed($row, 'the LMS did not take the class: ' . $why, $answer['status'] === 400);
    }

    /** Keep the event ids and the Meet link the LMS answered with. */
    protected function _keep(array $run, array $cal)
    {
        $db    = $this->_db();
        $runs  = $this->_t('course_runs');
        $table = $this->_t('mmd_class_gcal_day');
        $where = array('run_id = ?' => (int) $run['run_id'], 'class_id = ?' => $run['class_id']);
        $ids   = array();
        foreach ((array) (isset($cal['eventIds']) ? $cal['eventIds'] : array()) as $day => $event) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $day) && is_string($event) && $event !== '') {
                $ids[$day] = $event;
            }
        }
        if (!empty($cal['ok'])) { // half done: the ids kept here stay until the LMS has finished
            $start = (string) $run['course_start_date'];
            $first = isset($ids[$start]) ? $ids[$start] : null;
            unset($ids[$start]);
            $db->update($runs, array('gcal_event_id' => $first), $where);
            $db->delete($table, array('run_id = ?' => (int) $run['run_id']) + ($ids ? array('event_date NOT IN (?)' => array_keys($ids)) : array()));
            foreach ($ids as $day => $event) {
                $db->insertOnDuplicate($table, array('run_id' => (int) $run['run_id'], 'event_date' => $day, 'event_id' => $event), array('event_id'));
            }
        }
        $link = isset($cal['meetLink']) ? trim((string) $cal['meetLink']) : '';
        if (preg_match('#^https://\S+$#i', $link) && strlen($link) <= 500) {
            $db->update($runs, array('virtual_link' => $link), $where + array("COALESCE(virtual_link, '') = ''" => null));
        }
    }

    protected function _done(array $row, $note)
    {
        $db    = $this->_db();
        $where = array('run_id = ?' => (int) $row['run_id'], 'class_id = ?' => $row['class_id'], 'marked = ?' => $row['marked']);
        if ($row['action'] === 'remove') {
            $db->delete($this->_t(self::TABLE), $where);
        } else {
            // Marked again while it was being sent (marked is newer): stays due.
            $db->update($this->_t(self::TABLE), array('next_try_at' => null, 'tries' => 0, 'last_error' => null, 'departed' => null,
                'note' => mb_substr($note, 0, 500), 'synced_at' => gmdate('Y-m-d H:i:s')), $where);
        }
        $line = $row['class_id'] . ': ' . ($row['action'] === 'remove' ? 'off the LMS Admin Calendar' : 'on the LMS Admin Calendar') . ($note !== '' ? '. ' . $note : '');
        Mage::log($line, Zend_Log::INFO, self::LOG_FILE);
        return $line;
    }

    protected function _failed(array $row, $why, $final = false)
    {
        $tries = (int) $row['tries'] + 1;
        $final = $final || $tries >= self::MAX_TRIES;
        $wait  = $this->_waits[min($tries, count($this->_waits)) - 1];
        $this->_db()->update($this->_t(self::TABLE), array(
            'tries'       => $tries,
            'last_error'  => mb_substr($why, 0, 500),
            'next_try_at' => $final ? null : gmdate('Y-m-d H:i:s', time() + $wait * 60),
        ), array('run_id = ?' => (int) $row['run_id'], 'class_id = ?' => $row['class_id'], 'marked = ?' => $row['marked']));
        $line = $row['class_id'] . ': ERROR ' . $why . ($final ? '' : ' (sent again in ' . $wait . ' min)');
        Mage::log($line, Zend_Log::ERR, self::LOG_FILE);
        return $line;
    }

    /** One row per class: what has to be sent. $departed adds up until the LMS has taken it. */
    protected function _queue($runId, $classId, $action, array $eventIds = array(), array $departed = array(), $delay = 0)
    {
        $old = $this->state($runId);
        if ($old && $old['class_id'] === (string) $classId && $action === 'save') {
            $departed = array_values(array_unique(array_merge(json_decode((string) $old['departed'], true) ?: array(), $departed)));
        }
        $this->_db()->insertOnDuplicate($this->_t(self::TABLE), array(
            'run_id'      => (int) $runId,
            'class_id'    => (string) $classId,
            'action'      => $action,
            'event_ids'   => $eventIds ? json_encode($eventIds) : null,
            'departed'    => $departed ? json_encode($departed) : null,
            'marked'      => bin2hex(random_bytes(8)),
            'tries'       => 0,
            'next_try_at' => gmdate('Y-m-d H:i:s', time() + (int) $delay),
        ), array('class_id', 'action', 'event_ids', 'departed', 'marked', 'tries', 'next_try_at'));
    }

    protected function _run($runId)
    {
        return $this->_db()->fetchRow('SELECT * FROM `' . $this->_t('course_runs') . '` WHERE run_id = ?', array((int) $runId)) ?: null;
    }

    protected function _isOurs(array $run)
    {
        return (bool) preg_match('/^C[0-9]/i', trim((string) $run['course_sku']));
    }

    /** Why a class cannot go on a calendar, '' when it can. Some old rows have a year like 2916. */
    protected function _unusable(array $run)
    {
        $start = strtotime((string) $run['course_start_date']);
        return !$start || $start > time() + 3 * 366 * 86400 ? 'has no usable start date (' . $run['course_start_date'] . ')' : '';
    }

    protected function _db()
    {
        return Mage::getSingleton('core/resource')->getConnection('core_write');
    }

    protected function _t($name)
    {
        return Mage::getSingleton('core/resource')->getTableName($name);
    }

    /** @return array status (0 = no answer), json, error */
    protected function _post(array $body)
    {
        $conn = Mage::getSingleton('courses/lmsOrderPush')->lmsConnection();
        if (!$conn) {
            return array('status' => 0, 'json' => null, 'error' => 'this site has no LMS connection');
        }
        $ch = curl_init($conn['url'] . self::ENDPOINT);
        curl_setopt_array($ch, array(
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($body),
            CURLOPT_HTTPHEADER     => array('x-api-key: ' . $conn['key'], 'Content-Type: application/json', 'Accept: application/json'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        ));
        $raw    = curl_exec($ch);
        $errno  = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode((string) $raw, true);
        return array('status' => $errno ? 0 : $status, 'json' => is_array($json) ? $json : null,
            'error' => $errno ? 'no answer from the LMS (curl ' . $errno . ')' : '');
    }
}
