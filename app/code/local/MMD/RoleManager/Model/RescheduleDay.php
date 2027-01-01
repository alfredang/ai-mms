<?php
/** One MMS teaching day. Never publish a Course Date or dispatch a whole-class rewrite. */
class MMD_RoleManager_Model_RescheduleDay extends MMD_AgentApi_Model_Schedule
{
    public function tomorrow(array $details)
    {
        return (new DateTimeImmutable('tomorrow', new DateTimeZone($details['timezone'] ?: 'UTC')))->format('Y-m-d');
    }

    public function days(array $details)
    {
        $run = $details['run'];
        if (!preg_match('/^C[0-9]/', $run['course_sku']) || $run['course_code'] !== $run['course_sku']
            || $run['course_start_date'] < $this->tomorrow($details) || $run['class_status'] === 'Cancelled'
            || Mage::helper('mmd_rolemanager/handover')->isManaged($run['run_id'])
            // Singapore: staff change the days on the LMS Admin Calendar (user request 2026-12-28).
            || Mage::getSingleton('mmd_rolemanager/lmsClassCalendar')->manages($run['run_id'])) return array();

        $days = array_column($details['sessions'], 'date');
        if (!$days && !$details['calendar_sync']) {
            $days = Mage::helper('mmd_attendance')->classDaysForRun($run);
            $end = $run['course_end_date'] ?: $run['course_start_date'];
            if (!$days && $end === $run['course_start_date']) $days = array($end);
            if (!$days && (int)$run['num_sessions'] > 1 && (int)$run['num_sessions'] <= self::MAX_SPAN_DAYS
                && date('Y-m-d', strtotime($run['course_start_date'].' +'.($run['num_sessions'] - 1).' days')) === $end) {
                for ($i = 0; $i < $run['num_sessions']; $i++) {
                    $days[] = date('Y-m-d', strtotime($run['course_start_date'].' +'.$i.' days'));
                }
            }
        }
        $days = array_values(array_unique($days));
        sort($days);
        return $days;
    }

    public function recipients(array $details, $group)
    {
        $emails = array_column($details[$group], $group === 'learners' ? 'learner_email' : 'email');
        $emails = array_map(function ($email) { return strtolower(trim((string)$email)); }, $emails);
        sort($emails, SORT_STRING);
        return array_values(array_unique(array_filter($emails, function ($email) {
            return filter_var($email, FILTER_VALIDATE_EMAIL);
        })));
    }

    public function plan(array $details, array $input, $lock = false)
    {
        $run = $details['run'];
        $id = (int)$run['run_id'];
        $days = $this->days($details);
        $from = $input['from_date'] ?? '';
        $to = $input['to_date'] ?? '';
        if (!is_string($from) || !in_array($from, $days, true) || !is_string($to) ||
            !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $to) || date('Y-m-d', strtotime($to)) !== $to ||
            $from === $to || $to < $this->tomorrow($details)) {
            Mage::throwException('Select a current teaching day and a different future date.');
        }
        $this->_assertCourseEligible($run);
        $res = Mage::getSingleton('core/resource');
        $db = $res->getConnection('core_write');
        $suffix = $lock ? ' FOR UPDATE' : '';
        if ($from === $days[0] && $db->fetchOne('SELECT run_id FROM '.$res->getTableName('course_runs')
            .' WHERE product_id=? AND course_start_date=? AND run_id<>? LIMIT 1'.$suffix, array($run['product_id'], $to, $id))) {
            Mage::throwException('Another run of this course already starts on that date.');
        }

        $link = $details['calendar_sync'];
        if (!$link) {
            // Native MMS attendance uses d1am/d1pm or d1ev. Only persist the dates, never artificial sessions.
            $native = array();
            foreach ($days as $i => $date) $native[] = array('date' => $date, 'key' => 'd'.($i + 1).'am');
            $link = array('sessions_json' => json_encode($native));
        } elseif (count($details['sessions']) !== count(json_decode($link['sessions_json'], true))) {
            Mage::throwException('Review the incomplete sessions before moving a day.');
        }
        $change = $this->_planTeachingDay($run, $link, $from, $to, $lock, true)['token_payload'];
        $index = array_search($from, $days, true);
        $days[$index] = $to;
        $map = $db->fetchPairs('SELECT event_date,event_id FROM '.$res->getTableName('mmd_class_gcal_day')
            .' WHERE run_id=? ORDER BY event_date'.$suffix, array($id));
        if (isset($map[$to])) Mage::throwException('A linked event already exists on the new date. Review Google Calendar first.');
        $events = array($map[$from] ?? '', $index === 0 ? $run['gcal_event_id'] : '');
        foreach ($details['sessions'] as $s) {
            if ($s['date'] === $from) $events[] = $s['source_id'] ?? '';
        }
        $events = array_values(array_unique(array_filter($events)));
        $sync = !empty($input['sync']);
        if ($sync && !$events) Mage::throwException('No Google event is linked to that day. Clear Google Calendar sync to save in MMS only.');
        $learners = !empty($input['learners']) ? $this->recipients($details, 'learners') : array();
        $trainers = !empty($input['trainers']) ? $this->recipients($details, 'trainers') : array();
        if ((!empty($input['learners']) && !$learners) || (!empty($input['trainers']) && !$trainers)) {
            Mage::throwException('The selected group has no valid email address. Review the class roster.');
        }
        return array('id' => $id, 'product' => $run['product_id'], 'class' => $run['class_id'], 'sku' => $run['course_sku'],
            'title' => $run['course_title'], 'from_date' => $from, 'to_date' => $to, 'day' => $index + 1,
            'days' => $days, 'sessions' => $details['calendar_sync'] ? $change['sessions'] : array(),
            'calendar' => $link['calendar_id'] ?? '', 'map' => $map[$from] ?? null, 'events' => $events,
            'sync' => $sync, 'learners' => $learners, 'trainers' => $trainers,
            'schedule_hash' => $change['schedule_hash'],
            'hours' => array($run['course_start_time'], $run['course_end_time']), 'timezone' => $details['timezone']);
    }

    public function saveDay(array $approved)
    {
        $res = Mage::getSingleton('core/resource');
        $db = $res->getConnection('core_write');
        $id = $approved['id'];
        $lock = 'mmd-class-product-'.$approved['product'];
        if (!(int)$db->fetchOne('SELECT GET_LOCK(?,10)', array($lock))) Mage::throwException('This class is busy. Try again shortly.');
        try {
            $db->beginTransaction();
            try {
                foreach (array('course_runs', 'mmd_calendar_run_link') as $table) {
                    $db->fetchOne('SELECT run_id FROM '.$res->getTableName($table).' WHERE run_id=? FOR UPDATE', array($id));
                }
                $details = Mage::getModel('mmd_rolemanager/classDetails')->loadDetails($id);
                if (!$details || $this->plan($details, $approved, true) !== $approved) {
                    Mage::throwException('The class changed. Review the dates and recipients again.');
                }
                $dates = $approved['days'];
                $where = array('run_id = ?' => $id);
                $db->update($res->getTableName('course_runs'), array('course_start_date' => reset($dates),
                    'course_end_date' => end($dates), 'rescheduled_days' => json_encode($dates)), $where);
                if ($approved['sessions']) {
                    $db->update($res->getTableName('mmd_calendar_run_link'), array(
                        'sessions_json' => json_encode($approved['sessions'], JSON_THROW_ON_ERROR), 'state' => 'needs_review'), $where);
                }
                if ($approved['map']) {
                    $db->update($res->getTableName('mmd_class_gcal_day'), array('event_date' => $approved['to_date']),
                        $where + array('event_date = ?' => $approved['from_date']));
                }
                $db->commit();
            } catch (Throwable $e) {
                $db->rollBack();
                throw $e;
            }

            // External services cannot participate in the local transaction. Report their outcomes independently.
            $warnings = array();
            if ($approved['sync']) {
                try {
                    Mage::getModel('mmd_rolemanager/rescheduleCalendar')->moveEvents($approved);
                } catch (Throwable $e) {
                    Mage::logException($e);
                    $warnings[] = 'Google Calendar sync was incomplete. Check the linked events before retrying.';
                }
            }
        } finally {
            $db->fetchOne('SELECT RELEASE_LOCK(?)', array($lock));
        }
        $failed = 0;
        foreach (array_unique(array_merge($approved['learners'], $approved['trainers'])) as $to) {
            try {
                Mage::getModel('mmd_rolemanager/classLearnerMail')->sendDayChange($approved, $to);
            } catch (Throwable $e) {
                Mage::logException($e);
                $failed++;
            }
        }
        if ($failed) $warnings[] = $failed.' notification email(s) failed. Check the mail log.';
        return $warnings;
    }
}
