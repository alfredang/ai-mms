<?php
/**
 * Class Reschedule workflow (user request 2026-12-20; drawn on Agentic Workflows → Training →
 * Reschedule, MMD_WorkflowGuides_Helper_Data::_rescheduleGuide; change both together).
 *
 * Every request is a mmd_reschedule_lead row (learner name, email, course title and code, original
 * start date, new start date); its status ends as success once the learner is in the new class.
 *
 *   WSQ / CASL / IBF (TGS-): EVERY request goes to the LMS (ai-lms-tms POST /api/external/reschedule-request),
 *     also one the learner typed by hand with no class picked (user rule 2026-12-21: "if the reschedule
 *     class is a wsq course, the ai-mms must trigger to ai-lms-tms to start the rescheduling flow").
 *     The LMS finds the class to leave and, from this website's schedule, the class for the date asked
 *     (found, imported from TPGateway or created there with its sessions), moves the learner, starts
 *     Trainer Assignment when the new class has no trainer, and cancels the old class and removes its
 *     calendar events when nobody is left in it. While TPGateway is still creating the new course run
 *     the LMS answers "pending" and the request is sent again every hour.
 *   Non-WSQ (C code): done here. The learner's roster row moves to the class of the new date (made when
 *     there is none); mmd_class_changed starts the Trainer Assignment Subflow when that class has no
 *     trainer and adds the learner to its Google Calendar events; an old class with nobody left is
 *     removed (so it leaves the Admin Calendar) with its Google Calendar events.
 *   Both: a confirmation email to the learner, Cc the Finance and Operations teams.
 *
 * Google is never called from the learner's request: the calendar work is noted on the row
 * (gcal_cleanup) and the every-minute job does it, always with sendUpdates=none (Google emails nobody).
 */
class MMD_Reschedule_Model_Service
{
    const LMS_ENDPOINT     = '/api/external/reschedule-request';
    const LMS_TIMEOUT_SECS = 45;   // the LMS repoints the TPGateway enrolment and edits its calendar
    const LMS_MAX_ATTEMPTS = 24;
    const CONFIRM_TEMPLATE = 'Class Reschedule Confirmation';
    const EXTRA_TO         = 'angss@tertiaryinfotech.com';
    const LOG_FILE         = 'reschedule.log';
    /** Its id on the Agentic Workflows page (execution log). */
    const WORKFLOW         = 'class-reschedule';

    /** The request rows this service works on (MMD_Refund_Model_Service, the Withdrawal workflow, has its own). */
    protected $_leadModel = 'mmd_reschedule/lead';

    /* ------------------------------------------------------------------ what the form offers */

    /** The learner's non-WSQ classes that have not started, each with the dates they can move to. */
    public function nonWsqClasses($email)
    {
        $res  = Mage::getSingleton('core/resource');
        $read = $res->getConnection('core_read');
        $name = (int) Mage::getSingleton('eav/config')->getAttribute('catalog_product', 'name')->getId();
        $rows = $read->fetchAll(
            "SELECT cr.*, COALESCE(cpev.value, cr.course_sku) AS course_title
               FROM `" . $res->getTableName('course_run_enrolments') . "` cre
               JOIN `" . $res->getTableName('course_runs') . "` cr ON cr.run_id = cre.run_id
               LEFT JOIN `" . $res->getTableName('catalog_product_entity_varchar') . "` cpev
                 ON cpev.entity_id = cr.product_id AND cpev.attribute_id = {$name} AND cpev.store_id = 0
              WHERE cre.learner_email = ? AND cr.course_sku NOT LIKE 'TGS-%' AND cr.course_start_date > ?
              ORDER BY cr.course_start_date ASC LIMIT 20",
            array($email, $this->_today())
        );
        $out = array();
        foreach ($rows as $r) {
            $out[] = array(
                'source'            => 'mms',
                'run_id'            => (string) $r['run_id'],
                'course_sku'        => (string) $r['course_sku'],
                'course_title'      => (string) $r['course_title'],
                'course_start_date' => (string) $r['course_start_date'],
                'course_end_date'   => (string) $r['course_end_date'],
                'is_tgs'            => false,
                'targets'           => array_values($this->targets($r)),
            );
        }
        return $out;
    }

    /**
     * The dates a learner of this class can move to: the course's published dates (its Course Date
     * option) and its other classes, from tomorrow on. Keyed "start|end".
     * @return array[] key => array(id, label, start, end, run_id)
     */
    public function targets(array $run)
    {
        $res    = Mage::getSingleton('core/resource');
        $read   = $res->getConnection('core_read');
        $pid    = (int) $run['product_id'];
        $today  = $this->_today();
        $mine   = $run['course_start_date'] . '|' . $run['course_end_date'];
        $out    = array();
        $parser = Mage::getModel('mmd_rolemanager/courseRunEnrolmentService');
        // An evening class and a day class of one course are different classes: offer the same kind.
        $evening = substr((string) $run['course_start_time'], 0, 2) >= '17';

        $schedules = Mage::getModel('mmd_rolemanager/browseCourses')->schedules(array($pid));
        foreach (isset($schedules[$pid]) ? $schedules[$pid] : array() as $label) {
            $range = $parser->_parseDate($label);
            if (!is_array($range) || empty($range[0]) || $range[0] <= $today) continue;
            if ((stripos($label, 'evening') !== false) !== $evening) continue;
            $end = !empty($range[1]) ? $range[1] : $range[0];
            $out[$range[0] . '|' . $end] = array('id' => $range[0] . '|' . $end, 'label' => $label,
                'start' => $range[0], 'end' => $end, 'run_id' => 0);
        }
        $classes = $read->fetchAll(
            'SELECT run_id, course_start_date, course_end_date, course_start_time, vacancy FROM `' . $res->getTableName('course_runs')
            . '` WHERE product_id = ? AND run_id <> ? AND course_start_date > ? ORDER BY run_id',
            array($pid, (int) $run['run_id'], $today)
        );
        foreach ($classes as $c) {
            $key = $c['course_start_date'] . '|' . $c['course_end_date'];
            if ((substr((string) $c['course_start_time'], 0, 2) >= '17') !== $evening) continue;
            if (strtoupper((string) $c['vacancy']) === 'F') {   // full
                unset($out[$key]);
                continue;
            }
            if (!isset($out[$key])) {
                $out[$key] = array('id' => $key, 'label' => $this->dateRange($c['course_start_date'], $c['course_end_date']),
                    'start' => $c['course_start_date'], 'end' => $c['course_end_date'], 'run_id' => 0);
            }
            if (!$out[$key]['run_id']) $out[$key]['run_id'] = (int) $c['run_id'];
        }
        unset($out[$mine]);
        // A site that keeps bookings out of the LMS until a class is confirmed (mmd/class_formation/enabled = 0,
        // Malaysia) never gets a class made here: only its existing classes are offered.
        $on = Mage::getStoreConfig('mmd/class_formation/enabled');
        if ($on !== null && $on !== '' && !(int) $on) {
            $out = array_filter($out, function ($t) { return $t['run_id'] > 0; });
        }
        uasort($out, function ($a, $b) { return strcmp($a['start'], $b['start']); });
        return $out;
    }

    /**
     * The learner's WSQ classes that have not started, with the classes they can move to, from the LMS.
     * Empty when this site has no LMS connection or the LMS does not answer.
     */
    public function wsqClasses($email)
    {
        $answer = $this->_lms('GET', array('learnerEmail' => $email), 10);
        $out = array();
        foreach (is_array($answer['json']) && !empty($answer['json']['enrolments']) ? (array) $answer['json']['enrolments'] : array() as $e) {
            if (empty($e['courseRunId'])) continue;
            $targets = array();
            foreach (isset($e['targets']) ? (array) $e['targets'] : array() as $t) {
                if (empty($t['courseRunId']) || empty($t['startDate'])) continue;
                $end = !empty($t['endDate']) ? (string) $t['endDate'] : (string) $t['startDate'];
                $targets[] = array('id' => (string) $t['courseRunId'], 'label' => $this->dateRange($t['startDate'], $end),
                    'start' => (string) $t['startDate'], 'end' => $end);
            }
            $out[] = array(
                'source'            => 'lms',
                'run_id'            => (string) $e['courseRunId'],
                'course_sku'        => isset($e['courseCode']) ? (string) $e['courseCode'] : '',
                'course_title'      => isset($e['courseTitle']) ? (string) $e['courseTitle'] : '',
                'course_start_date' => isset($e['startDate']) ? (string) $e['startDate'] : '',
                'course_end_date'   => isset($e['endDate']) ? (string) $e['endDate'] : '',
                'is_tgs'            => true,
                'targets'           => $targets,
            );
        }
        return $out;
    }

    /* ------------------------------------------------------------------ carrying out a request */

    /**
     * Carry out one request and record the outcome on its row. Never throws.
     * @return string the row's status: success, pending (the LMS did not answer: sent again every hour),
     *                failed (staff are emailed) or new (left for staff)
     */
    public function process(Mage_Core_Model_Abstract $lead)
    {
        if ($lead->getStatus() === 'success') {
            return 'success';
        }
        $t0 = microtime(true);
        try {
            $status = $lead->getIsWsq() ? $this->_moveWsq($lead) : $this->_moveNonWsq($lead);
        } catch (Exception $e) {
            Mage::logException($e);
            $this->_record($lead, 'failed', 'Could not be completed: ' . $e->getMessage());
            $status = 'failed';
        }
        Mage::log('request ' . $lead->getId() . ' ' . $lead->getCourseCode() . ' ' . $lead->getEmail() . ': '
            . $status . ' - ' . $lead->getResultNote(), null, self::LOG_FILE);
        $confirmed = $status === 'success' ? (bool) $this->sendConfirmation($lead) : null;
        $this->_execution($lead, $this->_outcomeSteps($lead, $confirmed), $t0);
        return $status;
    }

    /** What the request came to, as steps of the execution log. $confirmed: was the learner's email sent (null = not due). */
    protected function _outcomeSteps(Mage_Core_Model_Abstract $lead, $confirmed)
    {
        $steps = array();
        if ($confirmed !== null) {
            $steps['confirm'] = $confirmed ? array('ok', 'Emailed to the learner') : array('error', 'The confirmation email could not be sent');
        }
        if ($lead->getGcalCleanup()) {
            $steps['calendar'] = array('wait', 'Updated within a minute');
        }
        return $steps;
    }

    /**
     * Execution log (Agentic Workflows → this workflow → Execution): the request, its route and its
     * outcome from the row, with $more. Never throws. $t0: set when this is a new try.
     */
    protected function _execution(Mage_Core_Model_Abstract $lead, array $more, $t0 = 0)
    {
        if (!$lead->getId() || $lead->getSource() === 'refund-only') return;
        $states = array('success' => 'ok', 'pending' => 'wait');
        $status = (string) $lead->getStatus();
        // 'new' and 'failed' = the system could not do it: a person has to.
        $note   = trim((string) $lead->getResultNote());
        MMD_WorkflowGuides_Model_Execution::log(static::WORKFLOW, array(
            'ref' => 'lead:' . $lead->getId(), 'subject' => $lead->getName() . ' · ' . $lead->getCourseCode() . ' ' . $lead->getCourse(),
            'trigger' => 'Website form') + ($t0 ? array('started' => $t0, 'attempt' => true) : array()),
            array(
                'request' => array('ok', 'Request ' . $lead->getId()),
                'route'   => array('ok', $lead->getIsWsq() ? 'WSQ class: done by the LMS' : 'Non-WSQ class: done on this site'),
                'move'    => array(isset($states[$status]) ? $states[$status] : 'error', $note !== '' ? $note : 'Left for staff to do by hand'),
            ) + $more);
    }

    /** The staff alert as a step of the execution log; returns notify()'s own answer. */
    protected function _alerted(Mage_Core_Model_Abstract $lead, $sent)
    {
        $this->_execution($lead, array('alert' => $sent ? array('ok', 'Emailed to the Finance and Operations teams') : array('error', 'The alert email could not be sent')));
        return $sent;
    }

    /** Non-WSQ: move the roster row to the class of the new date, here. */
    protected function _moveNonWsq(MMD_Reschedule_Model_Lead $lead)
    {
        $res   = Mage::getSingleton('core/resource');
        $write = $res->getConnection('core_write');
        $runs  = $res->getTableName('course_runs');
        $enrol = $res->getTableName('course_run_enrolments');
        $email = strtolower(trim((string) $lead->getEmail()));

        $old = $write->fetchRow("SELECT * FROM `$runs` WHERE run_id = ?", array((int) $lead->getRunId()));
        if (!$old || !preg_match('/^C\d/i', (string) $old['course_sku'])) {
            return $this->_record($lead, 'new', 'No class to move the learner from: staff to reschedule by hand');
        }
        if ($old['course_start_date'] <= $this->_today()) {
            return $this->_record($lead, 'failed', 'The class has already started');
        }
        $row = $write->fetchRow("SELECT * FROM `$enrol` WHERE run_id = ? AND learner_email = ?", array((int) $old['run_id'], $email));
        if (!$row) {
            return $this->_record($lead, 'failed', 'The learner is not in class ' . $old['class_id']);
        }
        $targets = $this->targets($old);
        $key     = (string) $lead->getTargetRunId();
        if (!isset($targets[$key])) {
            return $this->_record($lead, 'new', 'The new date is not one of the course\'s open dates: staff to reschedule by hand');
        }
        $target = $targets[$key];
        $newId  = $target['run_id'] ?: (int) Mage::getModel('mmd_rolemanager/courseRunEnrolmentService')->findOrCreateClass(
            (int) $old['product_id'], (string) $old['course_sku'], $target['start'], $target['end'],
            (string) $old['course_start_time'], (string) $old['course_end_time'], (int) $old['mode_of_training']);
        $new = $write->fetchRow("SELECT * FROM `$runs` WHERE run_id = ?", array($newId));
        if (!$new) {
            return $this->_record($lead, 'failed', 'The class of the new date could not be made');
        }

        // The move: one roster row, the same learner details. Already in the new class = only leave the old one.
        $write->beginTransaction();
        try {
            $there = (int) $write->fetchOne("SELECT COUNT(*) FROM `$enrol` WHERE run_id = ? AND learner_email = ?", array($newId, $email));
            if ($there) {
                $write->delete($enrol, array('enrolment_id = ?' => (int) $row['enrolment_id']));
            } else {
                $write->update($enrol, array('run_id' => $newId), array('enrolment_id = ?' => (int) $row['enrolment_id']));
            }
            $write->commit();
        } catch (Exception $e) {
            $write->rollBack();
            throw $e;
        }
        Mage::helper('mmd_rolemanager/handover')->noteIndependentMembership($newId, $email);

        $note    = 'Moved from class ' . $old['class_id'] . ' to ' . $new['class_id'] . '.';
        $cleanup = array('guest' => array('run_id' => (int) $old['run_id'], 'email' => $email));
        $left    = (int) $write->fetchOne("SELECT COUNT(*) FROM `$enrol` WHERE run_id = ?", array((int) $old['run_id']));
        if ($left === 0) {
            $notice = $this->_trainerNotice($old);   // read before the class row goes
            if ($this->_cancelClass($old)) {
                $note   .= ' Old class ' . $old['class_id'] . ' had no learner left and was cancelled'
                    . $this->_trainerNoticeNote($notice) . '.';
                $cleanup = array('events' => array('run_id' => (int) $old['run_id'], 'event_id' => (string) $old['gcal_event_id'], 'class_id' => (string) $old['class_id']),
                    'trainer' => $notice);
            } else {
                $note .= ' Old class ' . $old['class_id'] . ' has no learner left; it is kept because it is linked to the LMS or the calendar import.';
            }
        }
        if (!(int) $new['trainer_user_id'] && !(int) $new['trainer_option_id']) {
            $note .= ' The new class has no trainer: Trainer Assignment started.';
        }
        // The new class: trainer invitation when it has no trainer, the learner on its Google events, late class emails.
        Mage::dispatchEvent('mmd_class_changed', array('run_id' => $newId));

        $lead->setTargetRunId((string) $newId)
            ->setCourseStartDate((string) $old['course_start_date'])
            ->setNextCourseStartDate((string) $new['course_start_date'])
            ->setGcalCleanup(json_encode($cleanup));
        return $this->_record($lead, 'success', $note);
    }

    /**
     * Cancel a class nobody is left in: its row goes (so it leaves the Admin Calendar and All Classes)
     * and its open trainer invitations end. The course's date stays bookable on the website: a new
     * order for it forms a new class. A class linked to the LMS or the calendar import is kept.
     */
    protected function _cancelClass(array $run)
    {
        $res   = Mage::getSingleton('core/resource');
        $write = $res->getConnection('core_write');
        $runId = (int) $run['run_id'];
        foreach (array('mmd_tms_run_link', 'mmd_calendar_run_link') as $link) {
            $table = $res->getTableName($link);
            if ($write->isTableExists($table) && (int) $write->fetchOne("SELECT COUNT(*) FROM `$table` WHERE run_id = ?", array($runId))) {
                return false;
            }
        }
        $write->update($res->getTableName('course_run_trainer_invitations'), array('status' => 'expired'),
            array('run_id = ?' => $runId, 'status IN (?)' => array('pending', 'resent')));
        $write->delete($res->getTableName('course_runs'), array('run_id = ?' => $runId));
        return true;
    }

    /**
     * What the trainer of a class about to be cancelled is told (user rule 2026-12-21), read while
     * the class row still exists. Null when the class has no trainer with an email address. The
     * email itself goes from the every-minute cleanupCalendar job, never from the learner's request.
     */
    protected function _trainerNotice(array $run)
    {
        $trainer = Mage::helper('mmd_rolemanager/trainer')->resolveRunTrainer($run);
        if (!$trainer || !filter_var(trim((string) $trainer['email']), FILTER_VALIDATE_EMAIL)) {
            return $trainer && !empty($trainer['name']) ? array('email' => '', 'name' => (string) $trainer['name']) : null;
        }
        $title = (string) Mage::getResourceModel('catalog/product')->getAttributeRawValue((int) $run['product_id'], 'name', 0);
        return array(
            'email'      => trim((string) $trainer['email']),
            'name'       => (string) $trainer['name'],
            'class_id'   => (string) $run['class_id'],
            'course'     => $title !== '' ? $title : (string) $run['course_sku'],
            'code'       => (string) $run['course_sku'],
            'start'      => (string) $run['course_start_date'],
            'end'        => (string) $run['course_end_date'],
            'start_time' => (string) (isset($run['course_start_time']) ? $run['course_start_time'] : ''),
            'end_time'   => (string) (isset($run['course_end_time']) ? $run['course_end_time'] : ''),
        );
    }

    /** The same, for a class staff delete on the LMS Admin Calendar (MMD_AgentApi_Model_LmsClassEdit). */
    public function trainerNotice(array $run)
    {
        return $this->_trainerNotice($run);
    }

    /** The part of the request note about the trainer of a cancelled class. */
    protected function _trainerNoticeNote($notice)
    {
        if (!$notice) return '';
        return $notice['email'] !== ''
            ? '; its trainer ' . $notice['name'] . ' is emailed that the class is cancelled'
            : ' (its trainer ' . $notice['name'] . ' has no email address on file: please tell them)';
    }

    /** "Class cancelled" email to the trainer, Cc the Operations team. Gmail first, then Zend_Mail. */
    public function sendClassCancelledToTrainer(array $n)
    {
        if (empty($n['email'])) return false;
        $esc   = Mage::helper('core');
        $store = (string) Mage::getStoreConfig('general/store_information/name') ?: 'Tertiary Courses';
        $clock = function ($t) { $ts = strtotime('2000-01-01 ' . $t); return $t !== '' && $ts ? date('g:i A', $ts) : (string) $t; };
        $times = trim($clock($n['start_time']) . ($n['end_time'] !== '' ? ' to ' . $clock($n['end_time']) : ''));
        $subject = 'Class cancelled: ' . $n['course'] . ' (' . $n['class_id'] . '), ' . $this->dateRange($n['start'], $n['end']);
        $row = function ($label, $value) use ($esc) {
            return '<tr><td style="padding:4px 12px 4px 0;color:#555">' . $label . '</td><td style="padding:4px 0"><strong>'
                . $esc->escapeHtml($value) . '</strong></td></tr>';
        };
        $html = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#222">'
            . '<p>Dear ' . $esc->escapeHtml($n['name']) . ',</p>'
            . '<p>The class below has been <strong>cancelled</strong>: '
            . $esc->escapeHtml(isset($n['reason']) ? $n['reason'] : 'its last learner withdrew or moved to another class, so no learner is left.') . ' You do not need to conduct it, and its Google Calendar events have been removed.</p>'
            . '<table style="border-collapse:collapse">'
            . $row('Course', $n['course']) . $row('Course Code', $n['code']) . $row('Class ID', $n['class_id'])
            . $row('Date', $this->dateRange($n['start'], $n['end'])) . ($times !== '' ? $row('Time', $times) : '')
            . '</table>'
            . '<p>If a learner registers for this date again, a new class is formed and you may be invited again.</p>'
            . '<p>Thank you,<br>' . $esc->escapeHtml($store) . '</p></div>';
        $cc = array_values(array_filter(Mage::helper('mmd_email/teams')->emails('operations'), function ($a) use ($n) {
            return strcasecmp($a, $n['email']) !== 0;
        }));
        try {
            Mage::helper('mmd_email/gmail')->send($n['email'], $subject, $html, $store, $cc);
            return true;
        } catch (Exception $e) {
            Mage::log('class cancelled mail: Gmail failed, trying Zend_Mail: ' . $e->getMessage(), Zend_Log::WARN, self::LOG_FILE);
        }
        try {
            $mail = new Zend_Mail('UTF-8');
            $mail->addTo($n['email'], $n['name']);
            $mail->setFrom(Mage::getStoreConfig('trans_email/ident_general/email') ?: 'noreply@tertiarycourses.com.sg', $store);
            foreach ($cc as $address) $mail->addCc($address);
            $mail->setSubject($subject)->setBodyHtml($html)->send();
            return true;
        } catch (Exception $e) {
            Mage::log('class cancelled mail to ' . $n['email'] . ' failed: ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            return false;
        }
    }

    /**
     * WSQ: the LMS moves the learner, invites a trainer for the new class and cancels an emptied old class.
     * Every WSQ request is sent, with or without a class picked: a request typed by hand carries the
     * course code, the original start date and the new date as typed, and the LMS finds the classes.
     */
    protected function _moveWsq(MMD_Reschedule_Model_Lead $lead)
    {
        // The date as the learner typed it, kept for every later try (the row's date becomes the class's).
        $asked = (string) $lead->getTargetRunId() === '' ? (string) $lead->getNextCourseStartDate() : '';
        $answer = $this->_lms('POST', array('dryRun' => false, 'request' => array(
            'sourceSite'        => (string) $lead->getStoreCode(),
            'sourceId'          => (int) $lead->getId(),
            'learnerEmail'      => (string) $lead->getEmail(),
            'learnerName'       => (string) $lead->getName(),
            'learnerPhone'      => (string) $lead->getTelephone(),
            'courseCode'        => (string) $lead->getCourseCode(),
            'courseTitle'       => (string) $lead->getCourse(),
            'currentRunId'      => (string) $lead->getRunId(),
            'targetRunId'       => (string) $lead->getTargetRunId(),
            'originalStartDate' => (string) $lead->getCourseStartDate(),
            'newStartDate'      => $asked,
            'submittedAt'       => (string) $lead->getCreatedAt(),
        )), self::LMS_TIMEOUT_SECS);
        $json = $answer['json'];
        $lead->setLmsAttempts((int) $lead->getLmsAttempts() + 1)->setLmsResponse(mb_substr((string) $answer['raw'], 0, 4000));

        if ($answer['off']) {
            $lead->setLmsStatus('pending_push');
            return $this->_record($lead, 'new', 'This site has no LMS connection: staff to reschedule in the LMS');
        }
        if ($answer['status'] === 200 && is_array($json) && !empty($json['success']) && !empty($json['moved'])) {
            $lead->setLmsStatus('pushed');
            // The classes the LMS found for a request typed by hand.
            if (!$lead->getRunId() && !empty($json['currentRunId'])) $lead->setRunId((string) $json['currentRunId']);
            if (!$lead->getTargetRunId() && !empty($json['targetRunId'])) $lead->setTargetRunId((string) $json['targetRunId']);
            if (!empty($json['target']['startDate'])) $lead->setNextCourseStartDate(substr((string) $json['target']['startDate'], 0, 10));
            return $this->_record($lead, 'success', isset($json['summary']) ? (string) $json['summary'] : 'Moved in the LMS.');
        }
        // The LMS is waiting for TPGateway (the new course run is being created): asked again every hour.
        if ($answer['status'] === 200 && is_array($json) && !empty($json['success']) && !empty($json['pending'])) {
            $lead->setLmsStatus('pending_push');
            $gaveUp = (int) $lead->getLmsAttempts() >= self::LMS_MAX_ATTEMPTS;
            $why    = isset($json['summary']) ? (string) $json['summary'] : 'The LMS is preparing the new class';
            return $this->_record($lead, $gaveUp ? 'failed' : 'pending', $why . ($gaveUp ? ' (not ready after ' . self::LMS_MAX_ATTEMPTS . ' tries)' : ' Asked again every hour.'));
        }
        // The LMS answered and refused (a blocker, or a step that failed): a person has to look.
        if ($answer['status'] >= 400 && $answer['status'] < 500 && is_array($json)) {
            $lead->setLmsStatus('failed');
            $why = !empty($json['blockers']) ? implode('; ', (array) $json['blockers']) : (isset($json['error']) ? (string) $json['error'] : 'HTTP ' . $answer['status']);
            return $this->_record($lead, 'failed', 'The LMS could not move the learner: ' . $why);
        }
        // No answer (connection, timeout, 5xx): the move may or may not have happened; the LMS's move is
        // safe to ask for again, so it is sent again every hour.
        $lead->setLmsStatus('pending_push');
        $gaveUp = (int) $lead->getLmsAttempts() >= self::LMS_MAX_ATTEMPTS;
        return $this->_record($lead, $gaveUp ? 'failed' : 'pending',
            'The LMS did not answer (' . ($answer['error'] ?: 'HTTP ' . $answer['status']) . ')' . ($gaveUp ? '' : ': sent again every hour'));
    }

    /** One call to the LMS: the reschedule endpoint, or the one given. */
    protected function _lms($method, array $data, $timeout, $endpoint = self::LMS_ENDPOINT)
    {
        $out  = array('off' => false, 'status' => 0, 'json' => null, 'raw' => '', 'error' => '');
        $conn = Mage::getSingleton('courses/lmsOrderPush')->lmsConnection();
        if (!$conn) {
            $out['off'] = true;
            return $out;
        }
        $url = $conn['url'] . $endpoint . ($method === 'GET' ? '?' . http_build_query($data) : '');
        $ch  = curl_init($url);
        $opt = array(
            CURLOPT_HTTPHEADER     => array('x-api-key: ' . $conn['key'], 'Content-Type: application/json', 'Accept: application/json'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => (int) $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        );
        if ($method === 'POST') {
            $opt[CURLOPT_POST]       = true;
            $opt[CURLOPT_POSTFIELDS] = json_encode($data);
        }
        curl_setopt_array($ch, $opt);
        $raw   = curl_exec($ch);
        $errno = curl_errno($ch);
        $out['status'] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $out['raw']   = (string) $raw;
        $out['error'] = $errno ? 'connection failed (curl ' . $errno . ')' : '';
        $json = json_decode((string) $raw, true);
        $out['json']  = is_array($json) ? $json : null;
        return $out;
    }

    protected function _record(Mage_Core_Model_Abstract $lead, $status, $note)
    {
        $lead->setStatus($status)->setResultNote(mb_substr((string) $note, 0, 500));
        if ($status === 'success') {
            $lead->setCompletedAt(Varien_Date::now());
        }
        $lead->save();
        return $status;
    }

    /* ------------------------------------------------------------------ emails */

    /** The learner's confirmation, Cc the Finance and Operations teams. */
    public function sendConfirmation(Mage_Core_Model_Abstract $lead)
    {
        try {
            $id = Mage::getModel('core/email_template')->loadByCode(self::CONFIRM_TEMPLATE)->getId();
            if (!$id) {
                Mage::log('template "' . self::CONFIRM_TEMPLATE . '" not found', null, self::LOG_FILE);
                return false;
            }
            $teams = Mage::helper('mmd_email/teams');
            $cc    = array_unique(array_merge($teams->emails('finance'), $teams->emails('operations')));
            if (!$cc) {
                // A site with no teams set (partners): its own lead mailbox sees the confirmation.
                $cc = array_filter(array(trim((string) Mage::getStoreConfig('mmd_leadmail/notify/to_email'))));
            }
            $tpl = Mage::getModel('core/email_template');
            $tpl->setDesignConfig(array('area' => 'frontend', 'store' => Mage::app()->getDefaultStoreView()->getId()));
            foreach ($cc as $address) {
                if (strcasecmp($address, (string) $lead->getEmail()) !== 0) $tpl->getMail()->addCc($address);
            }
            $esc = Mage::helper('core');
            // NOTE: never name these vars 'name' / 'email': core send() overwrites them (see MMD_LeadMail).
            $tpl->sendTransactional($id, Mage::getStoreConfig('contacts/email/sender_email_identity') ?: 'general',
                (string) $lead->getEmail(), (string) $lead->getName(), array(
                    'learner_name'  => $esc->escapeHtml((string) $lead->getName()),
                    'course_title'  => $esc->escapeHtml((string) $lead->getCourse()),
                    'course_code'   => $esc->escapeHtml((string) $lead->getCourseCode()),
                    'original_date' => $esc->escapeHtml($this->dateRange($lead->getCourseStartDate())),
                    'new_date'      => $esc->escapeHtml($this->dateRange($lead->getNextCourseStartDate())),
                    'store_name'    => $esc->escapeHtml((string) Mage::getStoreConfig('general/store_information/name')),
                ));
            return (bool) $tpl->getSentSuccess();
        } catch (Exception $e) {
            Mage::logException($e);
            return false;
        }
    }

    /** Tell staff about a request the system did not complete: To the Finance team, Cc the Operations team. */
    public function notifyStaff(Mage_Core_Model_Abstract $lead)
    {
        $teams  = Mage::helper('mmd_email/teams');
        $labels = array('new' => 'Received: to be rescheduled by staff', 'pending' => 'Waiting for the LMS', 'failed' => 'Failed');
        $status = (string) $lead->getStatus();
        return $this->_alerted($lead, Mage::helper('mmd_leadmail')->notify('Class Reschedule Request', $lead->getName(), $lead->getEmail(), $lead->getTelephone(), array(
            array('NRIC', $lead->getNric()),
            array('Course Title', $lead->getCourse()),
            array('Course Code', $lead->getCourseCode()),
            array('Original Start Date', $lead->getCourseStartDate()),
            array('New Start Date', $lead->getNextCourseStartDate()),
            array('Status', isset($labels[$status]) ? $labels[$status] : $status),
            array('What happened', $lead->getResultNote()),
        ), $lead->getMessage(),
            array_merge($teams->emails('finance'), array(self::EXTRA_TO)),
            $teams->emails('operations') ?: null));
    }

    /* ------------------------------------------------------------------ jobs */

    /**
     * Every minute: the Google Calendar work of the requests just done, and the "class cancelled"
     * email to the trainer of a class a request emptied. One try per request.
     */
    public function cleanupCalendar()
    {
        $leads = Mage::getModel($this->_leadModel)->getCollection()
            ->addFieldToFilter('gcal_cleanup', array('notnull' => true))
            ->setPageSize(20);
        $gcal = Mage::getSingleton('mmd_rolemanager/cron_googleCalendarSync');
        $done = 0;
        foreach ($leads as $lead) {
            $work = json_decode((string) $lead->getGcalCleanup(), true);
            $lead->setGcalCleanup(null)->save();   // cleared first: a write that fails is not tried for ever
            $step = array('skip', 'Nothing to change');
            if (!empty($work['events'])) {
                $gcal->removeClassEvents((int) $work['events']['run_id'], (string) $work['events']['event_id'],
                    isset($work['events']['class_id']) ? (string) $work['events']['class_id'] : '');
                $step = array('ok', 'The events of the emptied class were taken off');
                if (!empty($work['trainer']['email'])) {
                    $told = $this->sendClassCancelledToTrainer($work['trainer']);
                    $step = $told ? array('ok', $step[1] . ' and its trainer was told') : array('error', 'The email to the trainer of the cancelled class could not be sent');
                }
            } elseif (!empty($work['guest'])) {
                $n = $gcal->removeGuest((int) $work['guest']['run_id'], (string) $work['guest']['email']);
                $step = $n ? array('ok', 'The learner was taken off ' . $n . ' event(s)') : array('skip', 'No event listed the learner');
            }
            $this->_execution($lead, array('calendar' => $step));
            $done++;
        }
        return $done ? $done . ' request(s): Google Calendar updated' : 'nothing to do';
    }

    /** Every hour: WSQ requests the LMS has not answered yet (status pending), the last 7 days. */
    public function retryLms()
    {
        $leads = Mage::getModel($this->_leadModel)->getCollection()
            ->addFieldToFilter('status', 'pending')
            ->addFieldToFilter('is_wsq', 1)
            ->addFieldToFilter('created_at', array('gt' => gmdate('Y-m-d H:i:s', time() - 7 * 86400)))
            ->setPageSize(20);
        $out = array();
        foreach ($leads as $lead) {
            $status = $this->process($lead);
            if ($status === 'failed') $this->notifyStaff($lead);
            $out[]  = $lead->getId() . ':' . $status;
        }
        return $out ? 'reschedules ' . implode(' ', $out) : 'no reschedule to send';
    }

    /* ------------------------------------------------------------------ small things */

    /** "5 Jan 2027" or "5 Jan 2027 to 6 Jan 2027"; text that is not a date is returned as it is. */
    public function dateRange($start, $end = null)
    {
        $from = strtotime(substr((string) $start, 0, 10));
        if (!$from || !preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $start)) {
            return (string) $start;
        }
        $to = $end ? strtotime(substr((string) $end, 0, 10)) : 0;
        return date('j M Y', $from) . ($to && $to !== $from ? ' to ' . date('j M Y', $to) : '');
    }

    /** Today in the site's own time zone (PHP itself runs in UTC). */
    protected function _today()
    {
        return Mage::getModel('core/date')->date('Y-m-d');
    }
}
