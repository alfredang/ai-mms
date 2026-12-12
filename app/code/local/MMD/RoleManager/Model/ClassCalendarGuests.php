<?php
/**
 * Read-only: the guests of a class's Google Calendar events (the site calendar,
 * sales@ on SG). Used by the non-WSQ class emails to register learners who were
 * invited on the calendar but have no MMS registration. Only GET requests.
 */
class MMD_RoleManager_Model_ClassCalendarGuests extends MMD_RoleManager_Model_Cron_GoogleCalendarSync
{
    /** Email domains of our own staff: never registered as learners. */
    protected $_staffDomains = array('tertiaryinfotech.com', 'tertiarycourses.com.sg', 'tertiarycourses.com.my',
        'tertiarycourses.com.gh', 'tertiaryinfotech.edu.sg');

    /** Do nothing on the calendar cron hook this class inherits. */
    public function run()
    {
    }

    /** @return bool true when the calendar can be read */
    public function connect()
    {
        $gmail = Mage::helper('mmd_email/gmail');
        if (!$gmail->hasServiceAccount()) {
            return false;
        }
        $this->_calendarId = $this->_calendarId();
        if ($this->_calendarId === '') {
            return false;
        }
        $this->_token = $gmail->getServiceAccountToken(self::SCOPE);
        return (bool) $this->_token;
    }

    /** Event ids linked to a class: course_runs.gcal_event_id and the direct-import event links. */
    public function eventIds(array $run)
    {
        $res = Mage::getSingleton('core/resource');
        $db  = $res->getConnection('core_read');
        $ids = array(trim((string) ($run['gcal_event_id'] ?? '')));
        $tbl = $res->getTableName('mmd_calendar_event_link');
        if ($db->isTableExists($tbl)) {
            $ids = array_merge($ids, $db->fetchCol(
                'SELECT event_id FROM ' . $tbl . ' WHERE run_id = ? AND calendar_id = ?',
                array((int) $run['run_id'], $this->_calendarId)
            ));
        }
        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * Learner guests of the class: every guest except the organiser, the calendar
     * itself, rooms, declined guests, staff domains and anyone with a staff role
     * (trainer, admin, ...) in MMS. The class's own trainer is removed by the caller.
     *
     * @return array email => array(name, event_id)
     */
    public function learnerGuests(array $run)
    {
        $out = array();
        foreach ($this->eventIds($run) as $eventId) {
            try {
                $event = $this->_api('GET', '/calendars/' . rawurlencode($this->_calendarId) . '/events/' . rawurlencode($eventId));
            } catch (Exception $e) {
                Mage::log('class ' . $run['class_id'] . ' event ' . $eventId . ': ' . $e->getMessage(), Zend_Log::WARN, 'class-learner-mail.log');
                continue;
            }
            if (($event['status'] ?? '') === 'cancelled' || !empty($event['attendeesOmitted'])) {
                continue;
            }
            $organizer = strtolower(trim((string) ($event['organizer']['email'] ?? '')));
            foreach ((array) ($event['attendees'] ?? array()) as $a) {
                $email = strtolower(trim((string) ($a['email'] ?? '')));
                if ($email === '' || isset($out[$email]) || !empty($a['self']) || !empty($a['organizer']) || !empty($a['resource'])
                    || ($a['responseStatus'] ?? '') === 'declined' || $email === $organizer
                    || $email === strtolower($this->_calendarId) || strlen($email) > 128
                    || !filter_var($email, FILTER_VALIDATE_EMAIL)
                    || in_array(substr(strrchr($email, '@'), 1), $this->_staffDomains, true)
                    || $this->_hasStaffRole($email)) {
                    continue;
                }
                $out[$email] = array('name' => $this->guestName($a, $email), 'event_id' => $eventId);
            }
        }
        return $out;
    }

    /** The guest's calendar display name, else one made from the email ("jane.tan@x" -> "Jane Tan"). */
    public function guestName(array $attendee, $email)
    {
        $name = trim(preg_replace('/\s+/', ' ', (string) ($attendee['displayName'] ?? '')));
        if ($name !== '' && strpos($name, '@') === false) {
            return mb_substr($name, 0, 120);
        }
        return $this->nameFromEmail($email);
    }

    public function nameFromEmail($email)
    {
        $local = trim(preg_replace('/[^a-z]+/i', ' ', strstr($email, '@', true)));
        return $local !== '' ? ucwords(strtolower($local)) : 'Learner';
    }

    protected function _hasStaffRole($email)
    {
        $res = Mage::getSingleton('core/resource');
        return (bool) $res->getConnection('core_read')->fetchOne(
            'SELECT 1 FROM ' . $res->getTableName('admin/user') . ' u JOIN ' . $res->getTableName('mmd_user_role_map')
            . " r ON r.user_id = u.user_id WHERE LOWER(u.email) = ? AND r.role_code <> 'learner' LIMIT 1",
            array($email)
        );
    }
}
