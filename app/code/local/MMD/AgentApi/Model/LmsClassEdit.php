<?php
/**
 * A change staff made to a non-WSQ class on the LMS Admin Calendar, applied here (user request
 * 2026-12-28: "all edit/delete must start from LMS admin calendar"; Singapore only).
 *
 * The LMS asks first (POST /courses/api_lms_class) and changes nothing itself: this site holds the
 * roster, attendance, certificates and course page, so it checks the change, applies it, and answers
 * with the class as it now is. The LMS saves that copy and writes Google Calendar.
 *
 *   update          days, startTime + endTime, mode (1 Physical, 2 Virtual, 3 Hybrid), venue ('' = academy)
 *   remove_learner  learnerEmail
 *   remove_class    removeDate (default true): the date also leaves the course page
 *
 * New days also move the class's date on the course page, with its registration cut-off, so the next
 * learner joins this class. Nobody is emailed about new days, times or a removed learner (the answer
 * says who to tell); the trainer of a deleted class gets the usual "class cancelled" email.
 *
 * Refused (nothing changes): a day that already has attendance, a learner or class with attendance or
 * a certificate, a start date on which the course already has a class.
 *
 * This is a person's change to one class. It never disables, hides or edits a course.
 */
class MMD_AgentApi_Model_LmsClassEdit extends MMD_AgentApi_Model_Schedule
{
    const LOG_FILE = 'lms-class-calendar.log';

    /**
     * @return array the answer for the LMS: success + class, or success + removed + version + eventIds
     * @throws MMD_AgentApi_Model_Exception when the change is refused; its message is shown to staff
     */
    public function apply(array $in, $dryRun = true)
    {
        $lms = Mage::getSingleton('mmd_rolemanager/lmsClassCalendar');
        if (!$lms->isEnabled()) {
            $this->_err('disabled', 'Classes are not managed on the LMS Admin Calendar for this site.', 409);
        }
        $action = isset($in['action']) ? (string) $in['action'] : '';
        if (!in_array($action, array('update', 'remove_learner', 'remove_class'), true)) {
            $this->_err('validation_error', 'Unknown action.', 400);
        }
        $db    = $this->_db();
        $first = $this->_classRow($in);
        $lock  = 'mmd-class-product-' . (int) $first['product_id']; // the lock class formation takes
        if (!(int) $db->fetchOne('SELECT GET_LOCK(?, 15)', array($lock))) {
            $this->_err('busy', 'The class is being changed by someone else. Try again in a minute.', 409);
        }
        try {
            $run   = $this->_classRow($in);
            $after = null; // what runs once the change is saved
            $db->beginTransaction();
            try {
                if ($action === 'update') {
                    $notes = $this->_update($run, $in);
                } elseif ($action === 'remove_learner') {
                    $notes = $this->_removeLearner($run, $in);
                } else {
                    list($notes, $after) = $this->_removeClass($run, $in);
                }
                if ($dryRun) {
                    $db->rollBack();
                    return array('success' => true, 'dryRun' => true, 'notes' => $notes);
                }
                $db->commit();
            } catch (Throwable $e) {
                $db->rollBack();
                throw $e;
            }
        } finally {
            $db->fetchOne('SELECT RELEASE_LOCK(?)', array($lock));
        }
        Mage::log($run['class_id'] . ': ' . $action . ' on the LMS by ' . $this->_actor($in) . ' '
            . json_encode(array_diff_key($in, array('actor' => 1, 'dryRun' => 1))), Zend_Log::INFO, self::LOG_FILE);
        $this->_touchProduct($run['product_id']);

        if ($action === 'remove_class') {
            // Queued for a minute later too: when the LMS cannot finish its side now, it is asked again.
            $ids = $lms->queueRemoval($run['run_id'], $run['gcal_event_id'], $run['class_id'], 60);
            if ($after) {
                $notes[] = Mage::getSingleton('mmd_reschedule/service')->sendClassCancelledToTrainer($after)
                    ? 'The trainer, ' . $after['name'] . ', was emailed that the class is cancelled.'
                    : 'The email to the trainer, ' . $after['name'] . ', could not be sent: please tell them.';
            }
            return array('success' => true, 'dryRun' => false, 'removed' => true, 'version' => (int) round(microtime(true) * 1000),
                'eventIds' => (object) $ids, 'notes' => $notes);
        }
        // Sent once more by the every-minute worker: its answer brings the event ids back here.
        $gone = $action === 'remove_learner' ? array(strtolower(trim((string) $in['learnerEmail']))) : array();
        $lms->queueSave($run['run_id'], $run['class_id'], $gone, 30);
        return array('success' => true, 'dryRun' => false, 'notes' => $notes, 'class' => $lms->snapshot($this->_classRow($in)));
    }

    /* ------------------------------------------------------------------ update */

    protected function _update(array $run, array $in)
    {
        $set     = array();
        $notes   = array();
        $oldDays = $this->_days($run);
        $days    = $oldDays;
        if (isset($in['days'])) {
            $days = $this->_cleanDays($in['days']);
        }
        $start = substr((string) $run['course_start_time'], 0, 5);
        $end   = substr((string) $run['course_end_time'], 0, 5);
        $time  = array($start, $end);
        if (isset($in['startTime']) || isset($in['endTime'])) {
            $time = array((string) (isset($in['startTime']) ? $in['startTime'] : ''), (string) (isset($in['endTime']) ? $in['endTime'] : ''));
            foreach ($time as $t) {
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t)) {
                    $this->_err('validation_error', 'Enter the start and end time.', 400);
                }
            }
            if ($time[0] >= $time[1]) {
                $this->_err('validation_error', 'The end time must be after the start time.', 400);
            }
        }
        $datesChanged = $days !== $oldDays;
        $timesChanged = $time !== array($start, $end);
        if ($timesChanged) {
            $set['course_start_time'] = $time[0] . ':00';
            $set['course_end_time']   = $time[1] . ':00';
        }
        if (isset($in['mode'])) {
            if (!in_array((int) $in['mode'], array(1, 2, 3), true)) {
                $this->_err('validation_error', 'Unknown class type.', 400);
            }
            $set['mode_of_training'] = (int) $in['mode'];
        }
        if (isset($in['venue'])) {
            // The whole address in one field, as staff typed it.
            $set['venue_building'] = mb_substr(trim((string) $in['venue']), 0, 255);
            foreach (array('venue_block', 'venue_street', 'venue_floor', 'venue_unit', 'postal_code', 'room') as $column) {
                $set[$column] = null;
            }
        }
        if (!$datesChanged && !$set) {
            return array('Nothing to change: the class already is as asked.');
        }
        $evening = (bool) $this->_isEveningTime($time[0]);
        if ($datesChanged) {
            $this->_assertDaysCanMove($run, $oldDays, $days, $evening);
            $notes = array_merge($notes, $this->_moveCoursePageDate($run, $oldDays, $days, $time[0]));
            $set['course_start_date'] = $days[0];
            $set['course_end_date']   = $days[count($days) - 1];
            $set['num_sessions']      = count($days);
        }
        if ($datesChanged || $timesChanged) {
            // Kept with the class: its days no longer follow the date text of the learners' orders, and a
            // new registration for this date joins it whatever its time is now (CourseRunEnrolmentService).
            $set['rescheduled_days'] = json_encode($days);
        }
        if ($timesChanged && !$datesChanged && $evening !== (bool) $this->_isEveningTime($start)) {
            $notes[] = 'The course page still offers this date with its old time: change it in Edit Course.';
        }
        $this->_rewriteSessions($run, $days, $time, $timesChanged, $set);
        $this->_db()->update($this->_t('course_runs'), $set, array('run_id = ?' => (int) $run['run_id']));

        if ($datesChanged || $timesChanged) {
            $tell = array();
            if ($n = $this->_enrolmentCount($run['run_id'])) {
                $tell[] = $n === 1 ? 'the learner' : 'the ' . $n . ' learners';
            }
            $trainer = Mage::helper('mmd_rolemanager/trainer')->resolveRunTrainer($run);
            if ($trainer) {
                $tell[] = 'the trainer, ' . $trainer['name'];
            }
            if ($tell) {
                $notes[] = 'Nobody was emailed about the new schedule: please tell ' . implode(' and ', $tell) . '.';
            }
        }
        return $notes;
    }

    /** @return array the days asked for, checked and in order */
    protected function _cleanDays($raw)
    {
        $days = is_array($raw) ? array_values($raw) : array();
        foreach ($days as $day) {
            $d = is_string($day) ? DateTime::createFromFormat('!Y-m-d', $day) : false;
            if (!$d || $d->format('Y-m-d') !== $day) {
                $this->_err('validation_error', 'Enter every class date.', 400);
            }
        }
        if (!$days || count($days) > 60 || count(array_unique($days)) !== count($days)) {
            $this->_err('validation_error', 'Enter every class date once.', 400);
        }
        sort($days);
        $this->_assertSpanSane($days[0], $days[count($days) - 1]);
        return $days;
    }

    /** A day that was taught stays; the new start date must be free and not in the past. */
    protected function _assertDaysCanMove(array $run, array $old, array $new, $evening)
    {
        if ($new[0] !== $old[0] && $new[0] < Mage::getModel('core/date')->date('Y-m-d')) {
            $this->_err('date_in_past', 'The new start date is in the past.', 409);
        }
        $sessions = Mage::helper('mmd_rolemanager/handover')->sessions($run['run_id']);
        $keys     = array();
        foreach ($old as $i => $day) {
            if (isset($new[$i]) && $new[$i] === $day) {
                continue;
            }
            foreach (array('am', 'pm', 'ev') as $part) {
                $keys[] = 'd' . ($i + 1) . $part;
            }
            foreach ($sessions as $s) {
                if (isset($s['date'], $s['key']) && $s['date'] === $day) {
                    $keys[] = $s['key'];
                }
            }
        }
        if ($keys && $this->_attended($run['run_id'], null, $keys)) {
            $this->_err('attendance_exists', 'Attendance is already recorded on a day you are changing, so that day cannot move.', 409);
        }
        foreach ($this->_db()->fetchAll('SELECT class_id, course_start_time FROM `' . $this->_t('course_runs')
            . '` WHERE product_id = ? AND course_start_date = ? AND run_id <> ?', array((int) $run['product_id'], $new[0], (int) $run['run_id'])) as $other) {
            if ((bool) $this->_isEveningTime($other['course_start_time']) === $evening) {
                $this->_err('class_exists', 'This course already has a class starting on ' . date('j M Y', strtotime($new[0]))
                    . ' (' . $other['class_id'] . ').', 409);
            }
        }
    }

    /** The class's date on the course page follows its new days. @return array notes for staff */
    protected function _moveCoursePageDate(array $run, array $old, array $new, $startTime)
    {
        $optionId = $this->_courseDateOptionId($run['product_id']);
        $value    = $optionId ? $this->_dateValue($optionId, $old, $run['course_start_time']) : 0;
        if (!$value) {
            return array('The course page did not offer the old date, so it is unchanged.');
        }
        if ($this->_dateValue($optionId, $new, $startTime)) {
            // The page already offers the new date: the old one goes, or it could still be booked.
            $this->_deleteDateValue($value);
            return array('The course page already offers the new date; the old date was taken off it.');
        }
        $this->_writeCourseDateLabel($value, $this->_labelForDays($run['product_id'], $new, $startTime));
        $table = $this->_t('catalog/product_option_type_value');
        $cut   = strtotime((string) $this->_db()->fetchOne("SELECT reg_course FROM `{$table}` WHERE option_type_id = ?", array($value)));
        if ($cut) {
            // The registration cut-off keeps its distance to the start date.
            $before = (int) round((strtotime($old[0]) - $cut) / 86400);
            $this->_db()->update($table, array('reg_course' => date('m/d/y', strtotime($new[0] . ' ' . -$before . ' days'))), array('option_type_id = ?' => $value));
        }
        $this->_resortCourseDateValues($optionId);
        return array('The course page now offers the new date.');
    }

    /**
     * The Course Date value of a class, 0 when the page has none. A course can offer a daytime and an
     * evening class on the same days: the label says which.
     */
    protected function _dateValue($optionId, array $days, $startTime)
    {
        $evening = (bool) $this->_isEveningTime($startTime);
        $rows    = $this->_db()->fetchPairs('SELECT v.option_type_id, t.title FROM `' . $this->_t('catalog/product_option_type_value') . '` v JOIN `'
            . $this->_t('catalog/product_option_type_title') . '` t ON t.option_type_id = v.option_type_id AND t.store_id = 0 WHERE v.option_id = ?', array((int) $optionId));
        foreach ($rows as $id => $title) {
            list($s, $e) = $this->_parseLabel($title);
            if ($s === $days[0] && $e === $days[count($days) - 1] && (stripos($title, 'evening') !== false) === $evening) {
                return (int) $id;
            }
        }
        return 0;
    }

    protected function _deleteDateValue($id)
    {
        foreach (array('catalog/product_option_type_value', 'catalog/product_option_type_title', 'catalog/product_option_type_price') as $table) {
            $this->_db()->delete($this->_t($table), array('option_type_id = ?' => (int) $id));
        }
    }

    /** The course page text for exactly these days, e.g. "18/19/25/26 Jul 2026 (Sat/Sun/Sat/Sun)". */
    protected function _labelForDays($productId, array $days, $startTime)
    {
        $first = $days[0];
        $last  = $days[count($days) - 1];
        try {
            $label = $this->_shapedDateLabel($productId, $first, $last, $startTime); // the course's own style, when it means these days
            if ($this->_labelDays($label) === $days) {
                return $label;
            }
        } catch (MMD_AgentApi_Model_Exception $e) {
            // no template for these dates: written out below
        }
        $n    = count($days);
        $a    = new DateTime($first);
        $b    = new DateTime($last);
        $span = (int) round((strtotime($last) - strtotime($first)) / 86400) + 1;
        $names = array_map(function ($d) { return date('D', strtotime($d)); }, $days);
        if ($n === 1) {
            $label = $this->_dateLabel($first, $last);
        } elseif ($n > 2 && $span === $n) {
            $label = Mage::getModel('mmd/schedule_generator')->pairLabel($a, $b, '-') . ' (' . $names[0] . '-' . $names[$n - 1] . ')';
        } elseif ($n === 2) {
            $label = Mage::getModel('mmd/schedule_generator')->pairLabel($a, $b, '/') . ' (' . implode('/', $names) . ')';
        } else {
            $label = implode('/', array_map(function ($d) { return date('j', strtotime($d)); }, $days)) . ' ' . $b->format('M Y') . ' (' . implode('/', $names) . ')';
        }
        $label = $this->_withEvening($label, $startTime);
        if ($this->_labelDays($label) !== $days) {
            $this->_err('days_not_one_date', 'The course page cannot show these days as one class date: three or more separate days must be in the same month.', 409);
        }
        return $label;
    }

    /** The days a Course Date text stands for: "/" = these days, "-" = every day from the first to the last. */
    protected function _labelDays($label)
    {
        list($start, $end) = $this->_parseLabel($label);
        if (!$start) {
            return array();
        }
        if ($start === $end) {
            return array($start);
        }
        $text = trim((string) preg_replace('/\s*\([^)]*\)?/', '', (string) $label));
        if (preg_match('#^(\d{1,2}(?:/\d{1,2})+)\s+[A-Za-z]#', $text, $m)) {
            return array_map(function ($d) use ($start) { return substr($start, 0, 8) . str_pad($d, 2, '0', STR_PAD_LEFT); }, explode('/', $m[1]));
        }
        if (strpos($text, '/') !== false) {
            return array($start, $end);
        }
        $days = array();
        for ($t = strtotime($start); $t <= strtotime($end) && count($days) < 100; $t += 86400) {
            $days[] = date('Y-m-d', $t);
        }
        return $days;
    }

    /** A class that came from the old calendar import keeps its sessions in its own list: same change there. */
    protected function _rewriteSessions(array $run, array $days, array $time, $timesChanged, array $set)
    {
        $db    = $this->_db();
        $table = $this->_t('mmd_calendar_run_link');
        $json  = $db->isTableExists($table) ? $db->fetchOne("SELECT sessions_json FROM `{$table}` WHERE run_id = ?", array((int) $run['run_id'])) : null;
        $list  = $json ? json_decode($json, true) : null;
        if (!$list) {
            return;
        }
        $byDay = array();
        foreach ($list as $s) {
            $byDay[(string) $s['date']][] = $s;
        }
        ksort($byDay);
        $byDay = array_values($byDay);
        $out   = array();
        foreach ($days as $i => $day) {
            $group = isset($byDay[$i]) ? $byDay[$i] : $byDay[count($byDay) - 1];
            foreach ($group as $j => $s) {
                if (!isset($byDay[$i])) {
                    $s['key']       = 's' . substr(sha1($run['class_id'] . '|' . $day . '|' . $j), 0, 7);
                    $s['source_id'] = '';
                }
                $s['date'] = $day;
                if (isset($s['end_date'])) {
                    $s['end_date'] = $day;
                }
                if ($timesChanged) {
                    if ($j === 0) $s['start_time'] = $time[0];
                    if ($j === count($group) - 1) $s['end_time'] = $time[1];
                    if ($s['start_time'] >= $s['end_time']) {
                        $this->_err('session_times', 'This class has more than one session a day, and they do not fit in these times.', 409);
                    }
                }
                if (isset($set['mode_of_training'])) {
                    $s['mode'] = $set['mode_of_training'];
                    unset($s['delivery_mode']);
                }
                if (isset($set['venue_building'])) {
                    $s['venue'] = $set['venue_building'];
                }
                $out[] = $s;
            }
        }
        $db->update($table, array('sessions_json' => json_encode($out)), array('run_id = ?' => (int) $run['run_id']));
    }

    /* ------------------------------------------------------------------ removals */

    protected function _removeLearner(array $run, array $in)
    {
        $email = strtolower(trim((string) (isset($in['learnerEmail']) ? $in['learnerEmail'] : '')));
        $table = $this->_t('course_run_enrolments');
        $where = array('run_id = ?' => (int) $run['run_id'], 'LOWER(TRIM(learner_email)) = ?' => $email);
        $name  = $email === '' ? false : $this->_db()->fetchOne("SELECT learner_name FROM `{$table}` WHERE run_id = ? AND LOWER(TRIM(learner_email)) = ? LIMIT 1", array((int) $run['run_id'], $email));
        if ($name === false) {
            $this->_err('not_found', 'This learner is not in the class.', 404);
        }
        if ($this->_attended($run['run_id'], $email) || $this->_certificates($run['run_id'], $email)) {
            $this->_err('attendance_exists', 'This learner has attendance or a certificate in this class, so they cannot be removed.', 409);
        }
        $this->_db()->delete($table, $where);
        $this->_db()->delete($this->_t('mmd_course_run_attendance'), $where + array('is_present = ?' => 0));
        $notes = array((trim((string) $name) ?: $email) . ' is off the class. Their order is unchanged and they were not emailed.');
        if (!$this->_enrolmentCount($run['run_id'])) {
            $notes[] = 'Nobody is left in this class: delete it if it will not run.';
        }
        return $notes;
    }

    /** @return array [notes, what the trainer is told or null] */
    protected function _removeClass(array $run, array $in)
    {
        $id = (int) $run['run_id'];
        if ($this->_attended($id) || $this->_certificates($id)) {
            $this->_err('attendance_exists', 'This class has attendance or certificates, so it cannot be deleted.', 409);
        }
        $db      = $this->_db();
        $days    = $this->_days($run);
        $notes   = array();
        $trainer = $days[0] >= Mage::getModel('core/date')->date('Y-m-d') ? Mage::getSingleton('mmd_reschedule/service')->trainerNotice($run) : null;
        if ($trainer && $trainer['email'] === '') {
            $notes[] = 'The trainer, ' . $trainer['name'] . ', has no email address on file: please tell them.';
            $trainer = null;
        } elseif ($trainer) {
            $trainer['reason'] = 'it will not run on this date.';
        }
        if (!isset($in['removeDate']) || $in['removeDate']) {
            $optionId = $this->_courseDateOptionId($run['product_id']);
            $value    = $optionId ? $this->_dateValue($optionId, $days, $run['course_start_time']) : 0;
            if ($value) {
                $this->_deleteDateValue($value);
                $notes[] = 'The date is off the course page.';
            }
        }
        if ($n = $this->_enrolmentCount($id)) {
            $notes[] = ($n === 1 ? '1 learner was in this class. Their order is' : $n . ' learners were in this class. Their orders are')
                . ' unchanged and they were not emailed: please tell them, then reschedule or refund.';
        }
        $db->update($this->_t('course_run_trainer_invitations'), array('status' => 'expired'), array('run_id = ?' => $id, 'status IN (?)' => array('pending', 'resent')));
        foreach (array('course_run_enrolments', 'mmd_calendar_event_link', 'mmd_calendar_run_link', 'course_runs') as $table) {
            if ($db->isTableExists($this->_t($table))) {
                $db->delete($this->_t($table), array('run_id = ?' => $id));
            }
        }
        return array($notes, $trainer);
    }

    /* ------------------------------------------------------------------ small things */

    /** The class the LMS names, as it is now. */
    protected function _classRow(array $in)
    {
        $run = $this->_db()->fetchRow('SELECT * FROM `' . $this->_t('course_runs') . '` WHERE run_id = ? AND class_id = ?',
            array((int) (isset($in['runId']) ? $in['runId'] : 0), (string) (isset($in['classId']) ? $in['classId'] : '')));
        if (!$run) {
            $this->_err('not_found', 'The class no longer exists on the storefront.', 404);
        }
        $this->_assertCourseEligible($run);
        if (Mage::helper('mmd_rolemanager/handover')->link((int) $run['run_id'])) {
            $this->_err('managed_elsewhere', 'This class came from the old calendar hand-over, so its dates and learners can no longer be changed.', 409);
        }
        return $run;
    }

    protected function _days(array $run)
    {
        return Mage::getSingleton('mmd_rolemanager/lmsClassCalendar')->classDays($run);
    }

    /** Is anyone (or this learner) marked present or signed in, on any day or on these sessions? */
    protected function _attended($runId, $email = null, array $keys = null)
    {
        $db = $this->_db();
        foreach (array('mmd_course_run_attendance' => 'learner_email', 'mmd_attendance_signature' => 'signer_email') as $table => $who) {
            if (!$db->isTableExists($this->_t($table))) {
                continue;
            }
            $select = $db->select()->from($this->_t($table), 'run_id')->where('run_id = ?', (int) $runId)->limit(1);
            if ($table === 'mmd_course_run_attendance') $select->where('is_present = 1');
            if ($email !== null) $select->where("LOWER(TRIM($who)) = ?", $email);
            if ($keys !== null) $select->where('session_key IN (?)', $keys);
            if ($db->fetchOne($select)) {
                return true;
            }
        }
        return false;
    }

    protected function _certificates($runId, $email = null)
    {
        $select = $this->_db()->select()->from($this->_t('mmd_course_run_certificate'), 'run_id')->where('run_id = ?', (int) $runId)->limit(1);
        if ($email !== null) $select->where('LOWER(TRIM(learner_email)) = ?', $email);
        return (bool) $this->_db()->fetchOne($select);
    }

    protected function _actor(array $in)
    {
        return mb_substr(trim(preg_replace('/\s+/', ' ', (string) (isset($in['actor']) ? $in['actor'] : ''))), 0, 120) ?: 'staff';
    }

    protected function _db()
    {
        return Mage::getSingleton('core/resource')->getConnection('core_write');
    }

    protected function _t($name)
    {
        return Mage::getSingleton('core/resource')->getTableName($name);
    }
}
