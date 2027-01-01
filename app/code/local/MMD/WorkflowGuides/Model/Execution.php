<?php
/**
 * Execution log of the Agentic Workflows (Execution tab, user request 2026-12-22, laid out like the
 * n8n execution log): one row per run of a workflow in mmd_workflow_execution, with its steps.
 *
 * A workflow reports a run with one call:
 *
 *   MMD_WorkflowGuides_Model_Execution::log('certificate',
 *       array('ref' => 'cert:12:ab', 'subject' => 'Jane Tan · C000042', 'trigger' => '…', 'started' => $t0),
 *       array('make' => array('ok', 'Emailed to the learner'), 'done' => array('error', 'why')));
 *
 * Step states: ok | error | wait | skip. The run is Failed when a step is in error, Processing while
 * one waits, else Completed. A call with the same workflow and ref adds to the same run.
 *
 * log() never throws and never sends, blocks or changes anything else: a workflow, its emails and its
 * staff alerts run exactly the same when the log cannot be written. Messages are read by staff on
 * the page: plain words, no API path, table or setting name, no NRIC (see _clean()).
 */
class MMD_WorkflowGuides_Model_Execution
{
    const TABLE     = 'mmd_workflow_execution';
    const LOG_FILE  = 'workflow-execution.log';
    const KEEP_DAYS = 90;
    /** Workflows the LMS carries out => its workflow: their page lists the LMS's own executions (user request 2026-12-22). */
    const LMS_GUIDES = array('registration' => 'storefront-order', 'wsq-registration' => 'storefront-order',
        'swda-personal-form' => 'swda-personal-form', 'swda-company-form' => 'swda-company-form',
        'certificate-request' => 'certificate-request');
    /** Minutes the every-minute worker has to write the Google Calendar events before the step is Failed. */
    const CALENDAR_MINUTES = 20;

    /**
     * Per workflow: 'unit' = what one run is; 'steps' = key => title, in the order of the flow chart
     * (MMD_WorkflowGuides_Helper_Data; change both together). A title starting with "?" is shown only
     * when that step ran (a branch, or the alert to staff).
     */
    public static function plans()
    {
        $job = array('job' => '?The scheduled job ran');
        $lms = Mage::getSingleton('mmd_rolemanager/lmsClassCalendar')->isEnabled(); // Singapore: the LMS writes Google Calendar
        return array(
            'registration' => array('unit' => 'One website order', 'steps' => array(
                'order'  => 'Learner registers on the website',
                'type'   => 'WSQ or non-WSQ course?',
                'wsq'    => '?WSQ Registration Subflow',
                'nonwsq' => '?Non-WSQ Registration Subflow',
                'end'    => 'Learner registered',
            )),
            'wsq-registration' => array('unit' => 'One WSQ order', 'steps' => array(
                'order'  => 'A WSQ course is ordered',
                'send'   => 'Send the order to the LMS',
                'held'   => 'LMS has the order?',
                'alert'  => '?Alert emailed to staff',
                'enrol'  => 'The LMS enrols the learner',
                'end'    => 'Order status: Enrolled',
            )),
            'nonwsq-registration' => array('unit' => 'One course in a website order', 'steps' => $job + array(
                'order'    => 'A non-WSQ course is ordered',
                'class'    => 'Create the class',
                'learner'  => 'Add the learner to the class',
                'calendar' => $lms ? 'LMS Admin Calendar, then Google Calendar' : 'Google Calendar events',
                'alert'    => '?Alert emailed to staff',
                'end'      => 'Handed to Trainer Assignment',
            )),
            'trainer-invitation' => array('unit' => 'One class', 'steps' => $job + array(
                'trigger' => 'A class needs a trainer',
                'subflow' => 'Assignment Subflow: invite the trainers in turn',
                'alert'   => '?Alert emailed to staff',
                'end'     => 'Trainer confirmed on the class',
            )),
            'trainer-assignment-subflow' => array('unit' => 'One trainer invitation', 'steps' => array(
                'ready'  => 'Ready to invite?',
                'pick'   => 'Pick the next approved trainer',
                'invite' => 'Invitation by email and WhatsApp',
                'alert'  => '?Alert emailed to staff',
                'remind' => '?Reminder after 3 days',
                'answer' => 'Answered within a week?',
                'end'    => 'Trainer assigned to the class',
            )),
            'trainer-ranking-subflow' => array('unit' => 'One ranking, made for each invitation', 'steps' => array(
                'list'    => 'The course\'s approved trainers',
                'classes' => 'Count the classes conducted',
                'score'   => 'Average the review score',
                'order'   => 'Default trainer first, then starred, then by rank',
                'end'     => 'Ranked list',
            )),
            'class-reschedule' => array('unit' => 'One reschedule request', 'steps' => array(
                'request'  => 'The learner asks to reschedule',
                'route'    => 'WSQ class?',
                'move'     => 'Move the learner to the new class',
                'confirm'  => 'Reschedule confirmation to the learner',
                'alert'    => '?Alert emailed to Finance and Operations',
                'calendar' => $lms ? '?LMS Admin Calendar and Google Calendar updated' : '?Google Calendar updated',
            )),
            'class-withdrawal' => array('unit' => 'One withdrawal request', 'steps' => array(
                'request'  => 'The learner asks to withdraw',
                'route'    => 'WSQ class?',
                'move'     => 'Take the learner off the class',
                'confirm'  => 'Withdrawal confirmation to the learner',
                'alert'    => 'Withdrawal alert to Finance and Operations',
                'calendar' => $lms ? '?LMS Admin Calendar and Google Calendar updated' : '?Google Calendar updated',
            )),
            'pre-class-info' => array('unit' => 'One check of the coming classes', 'steps' => $job + array(
                'check'     => 'Find the classes that start soon',
                'confirmed' => 'Class Confirmed?',
                'final'     => '7 days before: Final Class Confirmation',
                'welcome'   => '3 days before: Welcome to LMS',
            )),
            'lesson-delivery' => array('unit' => 'One check-in', 'steps' => array(
                'scan' => 'Learner scans the class QR',
                'open' => 'Check-in open?',
                'mark' => 'Signed and attendance taken',
                'new'  => '?Learner added to the class',
            )),
            'class-evaluation-subflow' => array('unit' => 'One daily run', 'steps' => $job + array(
                'publish' => 'Add the reviews to the website',
                'check'   => 'Learners gave feedback?',
                'email'   => 'Class Evaluation email to the trainer',
            )),
            'lms-course-reviews' => array('unit' => 'One learner\'s course feedback', 'steps' => array(
                'feedback' => 'Course feedback given on the LMS',
                'course'   => 'Course on this website?',
                'rating'   => '3 stars or more?',
                'add'      => 'Added to the course page',
            )),
            'certificate' => array('unit' => 'One certificate, or one daily run with none due', 'steps' => $job + array(
                'ended'    => 'The class has ended',
                'eligible' => 'Attendance enough?',
                'send'     => 'Certificate made and emailed',
            )),
            'certificate-request' => array('unit' => 'One request', 'steps' => array(
                'submit'   => 'The learner submits the Certificate Request form',
                'route'    => 'WSQ or non-WSQ course?',
                'send'     => '?Request sent to the LMS',
                'match'    => '?Learner found on the class?',
                'eligible' => '?Class ended, attendance enough?',
                'cert'     => '?Certificate made and emailed',
                'alert'    => '?Follow-up emailed to Operations',
            )),
            'swda-personal-form' => array('unit' => 'One form', 'steps' => array(
                'submit'   => 'The learner submits the SWDA Personal Form',
                'send'     => 'Send the form to the LMS',
                'class'    => 'LMS took the form, class found?',
                'alert'    => '?Form emailed to Finance and Operations',
                'proforma' => '?Proforma invoice for the SkillsFuture Credit claim',
                'claim'    => '?Claim ID checked',
                'end'      => 'The LMS enrols the learner and sends the invoice',
            )),
            'swda-company-form' => array('unit' => 'One form', 'steps' => array(
                'submit' => 'The contact person submits the SWDA Company Form',
                'send'   => 'Send the form and documents to the LMS',
                'class'  => 'LMS took the form, class found?',
                'alert'  => '?Form emailed to Finance and Operations',
                'end'    => 'The LMS enrols the learners and sends the invoice',
            )),
            'invoice-request' => array('unit' => 'One Create QuickBooks Invoice', 'steps' => array(
                'request' => 'Staff ask for the invoice',
                'order'   => 'Find the non-WSQ order',
                'create'  => 'Create QuickBooks Invoice',
                'end'     => 'Ready for staff to send',
            )),
            'newsletter' => array('unit' => 'One flyer', 'steps' => array(
                'pick'   => 'Pick the course',
                'design' => 'Design the flyer',
                'qa'     => '?QA check',
                'review' => 'Approval email to the reviewers',
                'answer' => 'Approved?',
                'book'   => 'Book the send day',
                'sent'   => 'Sent',
            )),
            'blog' => array('unit' => 'One blog post', 'steps' => array(
                'pick'     => 'Pick the course',
                'research' => 'Research the topic',
                'write'    => 'Write the post',
                'review'   => '?Approval email to the reviewers',
                'answer'   => '?Approved?',
                'book'     => '?Book the publish slot',
                'publish'  => 'Published on the blog',
                'share'    => 'Share on social media',
            )),
            'testimonials' => array('unit' => 'One learner review with a comment', 'steps' => $job + array(
                'review'  => 'A learner review is on the website',
                'rating'  => '5 stars?',
                'comment' => 'Meaningful comment of several lines?',
                'ai'      => 'AI reads it: real praise?',
                'add'     => 'Added to the testimonials',
            )),
            'lead-capture' => array('unit' => 'One enquiry', 'steps' => array(
                'arrive' => 'A visitor sends an enquiry form',
                'staff'  => 'Lead saved and emailed to staff',
                'ack'    => '?Acknowledgement to the visitor',
                'draft'  => '?AI drafts a personal reply',
                'answer' => '?Approved?',
                'reply'  => '?Personal reply emailed to the lead',
            )),
            'reach-subscriber' => array('unit' => 'One enquiry, or one hourly batch of registrations', 'steps' => array(
                'arrive' => 'A registration or an enquiry arrives',
                'allow'  => 'May the address join the list?',
                'send'   => 'Send the email to Hostinger Reach',
                'end'    => 'On the subscriber list',
            )),
            'data-sanitisation' => array('unit' => 'One weekly run', 'steps' => array(
                'switch' => 'Data Sanitisation switched on?',
                'cutoff' => 'Find the old orders and enquiries',
            ) + array_map(function ($target) { return $target[2]; }, Mage::getModel('mmd_workflowguides/dataSanitisation')->targets()) + array(
                'end'    => 'Run recorded',
            )),
        );
    }

    /**
     * Record a run, or add steps to the run with the same ref. Never throws.
     * $meta: ref, subject, trigger, started (microtime(true)), run_id,
     *        keep    = true: leave a run that is already on record and not Failed as it is
     *        attempt = true: this is a new try of the same run; what failed or waited before is cleared
     */
    public static function log($workflow, array $meta, array $steps)
    {
        try {
            $plans = self::plans();
            if (!isset($plans[$workflow]) || !$steps) return false;
            $res   = Mage::getSingleton('core/resource');
            $db    = $res->getConnection('core_write');
            $table = $res->getTableName(self::TABLE);
            $ref   = isset($meta['ref']) && $meta['ref'] !== '' ? mb_substr((string) $meta['ref'], 0, 96) : null;
            $now   = microtime(true);

            $old = $ref === null ? null
                : $db->fetchRow("SELECT * FROM `$table` WHERE workflow = ? AND ref_key = ?", array($workflow, $ref));
            if ($old && !empty($meta['keep']) && $old['status'] !== 'error') return true;

            $all = $old ? (array) json_decode($old['steps'], true) : array();
            if (!empty($meta['attempt'])) {
                $all = array_filter($all, function ($s) { return $s['state'] === 'ok' || $s['state'] === 'skip'; });
            }
            $changed = !$old || !empty($meta['attempt']);
            foreach ($steps as $key => $step) {
                $step = (array) $step;
                $text = self::_clean(isset($step[1]) ? $step[1] : '');
                if (isset($all[$key]) && $all[$key]['state'] === $step[0] && $all[$key]['message'] === $text) continue;
                $all[$key] = array('state' => $step[0], 'message' => $text, 'at' => self::_utc($now));
                $changed = true;
            }
            if (!$changed) return true;
            $states = array_column($all, 'state');
            $status = in_array('error', $states, true) ? 'error' : (in_array('wait', $states, true) ? 'waiting' : 'success');
            $row = array('status' => $status, 'steps' => json_encode($all),
                'finished_at' => $status === 'waiting' ? null : self::_utc($now));
            if (isset($meta['subject'])) $row['subject'] = mb_substr(self::_plain($meta['subject']), 0, 255);
            if (isset($meta['trigger'])) $row['trigger_label'] = mb_substr(self::_plain($meta['trigger']), 0, 120);
            if (!empty($meta['run_id'])) $row['run_id'] = (int) $meta['run_id'];
            if ($old) {
                if (!empty($meta['attempt'])) $row['attempts'] = (int) $old['attempts'] + 1;
                $db->update($table, $row, array('execution_id = ?' => (int) $old['execution_id']));
                return true;
            }
            $row += array('workflow' => $workflow, 'ref_key' => $ref,
                'started_at' => self::_utc(isset($meta['started']) ? min((float) $meta['started'], $now) : $now));
            $db->insertOnDuplicate($table, $row, array('status', 'steps', 'finished_at'));
            return true;
        } catch (Throwable $e) {
            try { Mage::log($workflow . ': ' . $e->getMessage(), Zend_Log::WARN, self::LOG_FILE); } catch (Throwable $e2) {}
            return false;
        }
    }

    /** One step's states, a line each, in chart order, for the page. */
    public static function describe(array $row)
    {
        $plans = self::plans();
        $done  = (array) json_decode($row['steps'], true);
        $out   = array();
        foreach (isset($plans[$row['workflow']]) ? $plans[$row['workflow']]['steps'] : array() as $key => $title) {
            if (!isset($done[$key]) && $title[0] === '?') continue;
            $s = isset($done[$key]) ? $done[$key] : array('state' => 'none', 'message' => '', 'at' => '');
            $out[] = array('title' => ltrim($title, '?')) + $s;
        }
        return $out;
    }

    /** One page of a workflow's runs for the Execution tab, newest first. $before = the id of the last run shown. */
    public function page($workflow, $status = '', $before = '', $size = 50, $search = '')
    {
        $lms = isset(self::LMS_GUIDES[$workflow]) ? Mage::getModel('courses/lmsOrderPush')->executions(self::LMS_GUIDES[$workflow]) : null;
        if (is_array($lms)) return $this->_pageWithLms($workflow, $lms, $status, $before, $size, $search);
        $table  = $this->_t(self::TABLE);
        $counts = array('' => 0, 'success' => 0, 'waiting' => 0, 'error' => 0);
        foreach ($this->_db()->fetchPairs("SELECT status, COUNT(*) FROM `$table` WHERE workflow = ? GROUP BY status", array($workflow)) as $state => $n) {
            $counts[$state] = (int) $n;
            $counts['']    += (int) $n;
        }
        $where = 'workflow = ?';
        $bind  = array($workflow);
        if ($search !== '') {
            $like   = '%' . addcslashes($search, '%_\\') . '%';
            $where .= ' AND (subject LIKE ? OR trigger_label LIKE ?)';
            array_push($bind, $like, $like);
        }
        if (in_array($status, array('success', 'waiting', 'error'), true)) {
            $where .= ' AND status = ?';
            $bind[] = $status;
        }
        $total = (int) $this->_db()->fetchOne("SELECT COUNT(*) FROM `$table` WHERE $where", $bind);
        if ((int) $before > 0) {
            $where .= ' AND execution_id < ?';
            $bind[] = (int) $before;
        }
        $rows = $this->_db()->fetchAll("SELECT * FROM `$table` WHERE $where ORDER BY execution_id DESC LIMIT " . ((int) $size + 1), $bind);
        $more = count($rows) > $size;
        $runs = array_map(array($this, '_localRun'), array_slice($rows, 0, $size));
        return array('runs' => $runs, 'more' => $more, 'counts' => $counts, 'total' => $total,
            'notice' => $lms === false ? 'The LMS could not be reached: only the runs recorded on this website are listed.' : '');
    }

    /** A row of the log as the page shows it. */
    protected function _localRun(array $x)
    {
        $end   = $x['finished_at'] ? self::_seconds($x['finished_at']) : microtime(true);
        $steps = array();
        foreach (self::describe($x) as $s) {
            $steps[] = array('title' => $s['title'], 'state' => $s['state'], 'message' => $s['message'], 'at' => $this->_when($s['at']));
        }
        return array('id' => (string) $x['execution_id'], 'status' => $x['status'], 'subject' => (string) $x['subject'], 'about' => '',
            'trigger' => (string) $x['trigger_label'], 'attempts' => (int) $x['attempts'],
            'start' => $this->_when($x['started_at']), 'end' => $this->_when($x['finished_at']),
            'duration' => self::_duration($end - self::_seconds($x['started_at'])), 'steps' => $steps);
    }

    /** An execution of the LMS as the page shows it, with the LMS's own steps, times and status. */
    protected function _lmsRun(array $x)
    {
        $status = array('completed' => 'success', 'failed' => 'error', 'stopped' => 'stopped');
        $state  = array('completed' => 'ok', 'failed' => 'error', 'processing' => 'wait', 'skipped' => 'skip', 'stopped' => 'stop');
        $lms    = function ($text) { return preg_replace('/\b(LMS-)?TMS\b/', 'LMS', $text); };   // its name in this admin
        $steps  = array();
        foreach ((array) ($x['steps'] ?? array()) as $s) {
            $steps[] = array('title' => $lms(self::_plain($s['name'] ?? '')), 'state' => $state[$s['status'] ?? ''] ?? 'none',
                'message' => $lms(self::_clean($s['detail'] ?? '')), 'at' => $this->_when(self::_fromIso($s['at'] ?? '')));
        }
        $s = isset($x['durationMs']) ? $x['durationMs'] / 1000 : null;
        return array('id' => 'lms-' . ($x['id'] ?? ''), 'status' => $status[$x['status'] ?? ''] ?? 'waiting',
            'subject' => self::_plain($x['title'] ?? ''), 'about' => self::_clean($x['subtitle'] ?? ''),
            'trigger' => $lms(self::_plain($x['trigger'] ?? '')), 'attempts' => 1,
            'start' => $this->_when(self::_fromIso($x['startedAt'] ?? '')), 'end' => $this->_when(self::_fromIso($x['finishedAt'] ?? '')),
            'duration' => $s === null ? '' : self::_duration($s < 1 ? $s : floor($s)), 'steps' => $steps);
    }

    /**
     * The LMS's executions together with what only this website knows: an order the LMS does not hold, a
     * cancellation it did not take, a form it did not take, and the non-WSQ courses of Web Registration.
     * An order or a form is listed once: an order's title is its number, a form's subtitle starts with it.
     */
    protected function _pageWithLms($workflow, array $lms, $status, $before, $size, $search)
    {
        $all  = array();
        $held = array();
        foreach ($lms as $x) {
            $held[preg_replace('/^Order /', '', (string) ($x['title'] ?? ''))] = true;
            $held[explode(' · ', (string) ($x['subtitle'] ?? ''))[0]] = true;
            $all[] = array('at' => self::_fromIso($x['startedAt'] ?? '')) + $this->_lmsRun($x);
        }
        foreach ($this->_waiting($workflow, '1 = 1') as $x) {
            $ref  = explode(':', (string) $x['ref_key']) + array('', '', '');
            $only = ($ref[2] === 'cancelled' && $x['status'] === 'error') || isset(((array) json_decode($x['steps'], true))['nonwsq']);
            if ($ref[1] !== '' && isset($held[$ref[1]]) && !$only) continue;
            $all[] = array('at' => $x['started_at']) + $this->_localRun($x);
        }
        usort($all, function ($a, $b) { return strcmp($b['at'], $a['at']); });

        $counts = array('' => count($all), 'success' => 0, 'waiting' => 0, 'error' => 0);
        foreach ($all as $r) $counts[$r['status']] = ($counts[$r['status']] ?? 0) + 1;
        $all = array_values(array_filter($all, function ($r) use ($status, $search) {
            return ($status === '' || $r['status'] === $status)
                && ($search === '' || mb_stripos($r['subject'] . ' ' . $r['about'] . ' ' . $r['trigger'], $search) !== false);
        }));
        $from = $before === '' ? 0 : (int) array_search($before, array_column($all, 'id'), true) + 1;
        return array('runs' => array_slice($all, $from, $size), 'more' => count($all) > $from + $size, 'counts' => $counts,
            'total' => count($all), 'notice' => '');
    }

    /** A UTC time of the log in the site's time zone. */
    protected function _when($utc)
    {
        return $utc ? Mage::getModel('core/date')->date('j M Y, H:i:s', substr($utc, 0, 19)) : '';
    }

    /** 2026-12-21T14:24:21.351Z as the log keeps a time. */
    protected static function _fromIso($iso)
    {
        return preg_match('/^(\d{4}-\d\d-\d\d)T(\d\d:\d\d:\d\d)(\.\d{3})?/', (string) $iso, $m) ? $m[1] . ' ' . $m[2] . ($m[3] ?? '') : '';
    }

    /* ------------------------------------------------------------------ the job */

    /** Every 5 minutes: bring waiting runs up to date, record failed jobs, drop old rows. */
    public function run()
    {
        $this->refresh();
        $this->_guard('failedJobs');
        $this->_guard('purge');
    }

    /**
     * Bring the waiting runs of a workflow (all when empty) up to date from what the system now says:
     * a trainer answered, the calendar event was written, the LMS enrolled the learner. Also called
     * when the Execution tab is opened, so it shows the state of the moment. Reads only, except the log.
     */
    public function refresh($workflow = '')
    {
        foreach (array('nonwsq-registration' => 'refreshCalendar', 'trainer-assignment-subflow' => 'refreshInvitations',
            'trainer-invitation' => 'refreshAssignments', 'wsq-registration' => 'refreshOrders', 'registration' => 'refreshOrders') as $id => $method) {
            if ($workflow === '' || $workflow === $id) $this->_guard($method, $id);
        }
    }

    protected function _guard($method, $arg = null)
    {
        try {
            $this->$method($arg);
        } catch (Throwable $e) {
            Mage::log($method . ': ' . $e->getMessage(), Zend_Log::WARN, self::LOG_FILE);
        }
    }

    protected function _db() { return Mage::getSingleton('core/resource')->getConnection('core_write'); }
    protected function _t($name) { return Mage::getSingleton('core/resource')->getTableName($name); }

    protected function _waiting($workflow, $where = "status = 'waiting'")
    {
        return $this->_db()->fetchAll('SELECT * FROM `' . $this->_t(self::TABLE) . "` WHERE workflow = ? AND $where ORDER BY execution_id DESC LIMIT 500", array($workflow));
    }

    protected function _run($runId)
    {
        return $runId ? $this->_db()->fetchRow('SELECT * FROM `' . $this->_t('course_runs') . '` WHERE run_id = ?', array((int) $runId)) : false;
    }

    /** Non-WSQ registrations whose Google Calendar step waits for the every-minute worker. */
    protected function refreshCalendar($workflow)
    {
        $lms = Mage::getSingleton('mmd_rolemanager/lmsClassCalendar');
        if ($lms->isEnabled()) {
            return $this->_refreshLmsCalendar($workflow, $lms);
        }
        $on = Mage::getStoreConfig('mmd/gcal_sync/enabled');
        $on = ($on === null || $on === '' || (int) $on) && Mage::helper('mmd_email/gmail')->hasServiceAccount();
        $today = Mage::getModel('core/date')->date('Y-m-d');
        foreach ($this->_waiting($workflow) as $x) {
            $run = $this->_run($x['run_id']);
            if (!$run) {
                $step = array('skip', 'The class was removed since');
            } elseif (trim((string) $run['gcal_event_id']) !== '' && $run['gcal_guests_hash'] !== 'pending') {
                $step = array('ok', 'The class is on the calendar and its guests are up to date');
            } elseif (!$on) {
                $step = array('skip', 'Google Calendar is not used on this site');
            } elseif (($run['course_end_date'] ?: $run['course_start_date']) < $today) {
                $step = array('skip', 'The class has ended');
            } elseif (strtotime($x['started_at'] . ' UTC') < time() - self::CALENDAR_MINUTES * 60) {
                $step = array('error', 'The class is not on Google Calendar yet. Open the class page and click Sync to Google Calendar.');
            } else {
                continue;
            }
            self::log($workflow, array('ref' => $x['ref_key']), array('calendar' => $step));
        }
    }

    /** The same where the class goes to the LMS Admin Calendar first (Singapore). */
    protected function _refreshLmsCalendar($workflow, $lms)
    {
        $today = Mage::getModel('core/date')->date('Y-m-d');
        foreach ($this->_waiting($workflow) as $x) {
            $run   = $this->_run($x['run_id']);
            $state = $run ? $lms->state($run['run_id']) : null;
            if (!$run) {
                $step = array('skip', 'The class was removed since');
            } elseif ($state && !$state['next_try_at'] && !$state['last_error'] && $state['synced_at'] >= $x['started_at']) {
                $step = array('ok', 'The class is on the LMS Admin Calendar and Google Calendar, with its learners as guests');
            } elseif (($run['course_end_date'] ?: $run['course_start_date']) < $today) {
                $step = array('skip', 'The class has ended');
            } elseif (strtotime($x['started_at'] . ' UTC') < time() - self::CALENDAR_MINUTES * 60) {
                $step = array('error', 'The class is not up to date on the LMS Admin Calendar yet. Open the class page, read the reason and click Sync to LMS Admin Calendar.');
            } else {
                continue;
            }
            self::log($workflow, array('ref' => $x['ref_key']), array('calendar' => $step));
        }
    }

    /** Trainer invitations waiting for an answer. */
    protected function refreshInvitations($workflow)
    {
        foreach ($this->_waiting($workflow) as $x) {
            $inv = $this->_db()->fetchRow('SELECT * FROM `' . $this->_t('course_run_trainer_invitations') . '` WHERE id = ?', array((int) substr((string) $x['ref_key'], 4)));
            $steps = array();
            if ($inv && !empty($inv['reminded_at'])) {
                $steps['remind'] = array('ok', 'Sent on ' . Mage::getModel('core/date')->date('j M Y, H:i', $inv['reminded_at']));
            }
            switch ($inv ? $inv['status'] : 'gone') {
                case 'pending':
                    $old = json_decode($x['steps'], true);
                    if (!$steps || isset($old['remind'])) continue 2;
                    break;
                case 'accepted':
                    $steps += array('answer' => array('ok', 'Accepted'), 'end' => array('ok', $inv['trainer_name'] . ' is the trainer of the class'));
                    break;
                case 'declined':
                    $steps += array('answer' => array('ok', 'Declined: the next trainer is invited'), 'end' => array('skip', 'Not this trainer'));
                    break;
                case 'expired':
                    $steps += array('answer' => array('skip', 'No answer in 7 days: the invitation expired and the next trainer is invited'), 'end' => array('skip', 'Not this trainer'));
                    break;
                case 'resent':
                    $steps += array('answer' => array('skip', 'Replaced by a newer invitation to the same trainer'), 'end' => array('skip', 'See the newer invitation'));
                    break;
                default:
                    $steps += array('answer' => array('skip', 'The invitation was closed: the class has another trainer or was removed'), 'end' => array('skip', 'Not this trainer'));
            }
            self::log($workflow, array('ref' => $x['ref_key']), $steps);
        }
    }

    /** Classes waiting for a confirmed trainer. */
    protected function refreshAssignments($workflow)
    {
        $today = Mage::getModel('core/date')->date('Y-m-d');
        // Failed ones too (no trainer left to invite): staff may have assigned a trainer since.
        foreach ($this->_waiting($workflow, "status IN ('waiting', 'error') AND run_id IS NOT NULL") as $x) {
            $run = $this->_run($x['run_id']);
            if (!$run) {
                $steps = array('subflow' => array('skip', 'The class was removed since'), 'end' => array('skip', 'No class'));
            } elseif ((int) $run['trainer_user_id'] > 0 || (int) $run['trainer_option_id'] > 0) {
                $yes = $this->_db()->fetchOne('SELECT trainer_name FROM `' . $this->_t('course_run_trainer_invitations') . "` WHERE run_id = ? AND status = 'accepted' LIMIT 1", array((int) $x['run_id']));
                $steps = $yes ? array('subflow' => array('ok', $yes . ' accepted'), 'end' => array('ok', $yes))
                    : array('subflow' => array('ok', 'A trainer was assigned by staff'), 'end' => array('ok', 'Assigned by staff'));
            } elseif ((string) $run['course_start_date'] < $today) {
                $steps = array('subflow' => array('error', 'The class started with no confirmed trainer'));
            } else {
                continue;
            }
            self::log($workflow, array('ref' => $x['ref_key']), $steps);
        }
    }

    /** WSQ orders waiting for the LMS to enrol the learner (it sets the order status to Enrolled). */
    protected function refreshOrders($workflow)
    {
        foreach ($this->_waiting($workflow) as $x) {
            $number = explode(':', (string) $x['ref_key']);
            $order  = $this->_db()->fetchRow('SELECT state, status FROM `' . $this->_t('sales_flat_order') . '` WHERE increment_id = ?', array(isset($number[1]) ? $number[1] : ''));
            if ($order && $order['status'] === MMD_Courses_Model_TmsOrderEnrolled::STATUS) {
                $end = array('ok', 'The LMS enrolled the learner and the order is Enrolled');
            } elseif (!$order || in_array($order['state'], array('canceled', 'closed', 'complete'), true)) {
                $end = array('skip', $order ? 'The order is ' . $order['state'] . ': its status is not changed' : 'The order is no longer on record');
            } else {
                continue;
            }
            self::log($workflow, array('ref' => $x['ref_key']), $workflow === 'registration'
                ? array('wsq' => $end, 'end' => $end) : array('enrol' => $end, 'end' => $end));
        }
    }

    /** A job of a workflow that stopped with an error the workflow itself could not record. */
    protected function failedJobs()
    {
        $jobs = array(
            'mmd_rolemanager_class_formation'             => array('nonwsq-registration', 'Create the class (every minute)'),
            'mmd_rolemanager_trainer_invitation'          => array('trainer-invitation', 'Trainer invitations (Monday 10:00)'),
            'mmd_rolemanager_trainer_invitation_reminder' => array('trainer-invitation', 'Reminders and expiry (hourly)'),
            'mmd_rolemanager_class_learner_mail'          => array('pre-class-info', 'Class learner emails (daily 10:00)'),
            'mmd_rolemanager_class_learner_mail_sweep'    => array('pre-class-info', 'Class learner emails check (hourly)'),
            'mmd_feedbackform_digest'                     => array('class-evaluation-subflow', 'Class Evaluation (daily 18:30 and 22:30)'),
            'mmd_certificate_auto_send'                   => array('certificate', 'Certificate auto-send (daily 18:30)'),
            'mmd_marketing_flyer_propose'                 => array('newsletter', 'Flyer proposal (Monday and Thursday 10:00)'),
            'mmd_marketing_flyer_ensureslot'              => array('newsletter', 'Send day check (Sunday and Wednesday 10:00)'),
            'mmd_blog_autoblog'                           => array('blog', 'New blog post (daily 09:00)'),
            'mmd_reviews_testimonials'                    => array('testimonials', 'Testimonials (hourly)'),
            'mmd_leads_draft_review'                      => array('lead-capture', 'AI reply drafts (every 5 minutes)'),
        );
        $rows = $this->_db()->fetchAll('SELECT schedule_id, job_code, messages, executed_at FROM `' . $this->_t('cron_schedule')
            . "` WHERE status = 'error' AND executed_at IS NOT NULL AND job_code IN ('" . implode("','", array_keys($jobs)) . "')");
        foreach ($rows as $r) {
            // Once a day for the same cause: an every-minute job must not fill the log.
            $why = trim((string) strtok((string) $r['messages'], "\n"));
            list($workflow, $name) = $jobs[$r['job_code']];
            self::log($workflow, array('ref' => 'job:' . substr(md5($r['job_code'] . $why), 0, 12) . ':' . substr($r['executed_at'], 0, 10),
                'keep' => true, 'subject' => $name, 'trigger' => 'Scheduled job', 'started' => strtotime($r['executed_at'] . ' UTC')),
                array('job' => array('error', $why !== '' ? $why : 'The job stopped with an error')));
        }
    }

    protected function purge()
    {
        $this->_db()->delete($this->_t(self::TABLE), array('started_at < ?' => gmdate('Y-m-d H:i:s', time() - self::KEEP_DAYS * 86400)));
    }

    /* ------------------------------------------------------------------ small things */

    /** Seconds with milliseconds as a UTC DATETIME(3). */
    protected static function _utc($t)
    {
        return gmdate('Y-m-d H:i:s', (int) $t) . '.' . sprintf('%03d', (int) (($t - (int) $t) * 1000));
    }

    protected static function _seconds($utc)
    {
        return strtotime(substr($utc, 0, 19) . ' UTC') + (float) ('0' . substr($utc, 19));
    }

    /** 0.42 s · 12 s · 3 min 5 s · 2 h 10 min · 4 d 3 h */
    protected static function _duration($s)
    {
        $s = max(0, $s);
        if ($s < 10) return round($s, $s < 1 ? 2 : 1) . ' s';
        $s = (int) round($s);
        if ($s < 60) return $s . ' s';
        if ($s < 3600) return intdiv($s, 60) . ' min' . ($s % 60 ? ' ' . $s % 60 . ' s' : '');
        if ($s < 86400) return intdiv($s, 3600) . ' h' . (intdiv($s % 3600, 60) ? ' ' . intdiv($s % 3600, 60) . ' min' : '');
        return intdiv($s, 86400) . ' d' . (intdiv($s % 86400, 3600) ? ' ' . intdiv($s % 86400, 3600) . ' h' : '');
    }

    /** One line of plain text the utf8 columns can hold. */
    protected static function _plain($text)
    {
        return trim(preg_replace(array('/[\x{10000}-\x{10FFFF}]/u', '/\s+/u'), array('', ' '), strip_tags(mb_convert_encoding((string) $text, 'UTF-8', 'UTF-8'))));
    }

    /** A message for staff: no database error, address of an API, setting name or NRIC / FIN. */
    protected static function _clean($text)
    {
        $text = self::_plain($text);
        if (preg_match('/SQLSTATE|Integrity constraint|syntax error|undefined (variable|array key|method|function)|call to a member/i', $text)) {
            return 'A system error stopped this step. The IT team can see the details in the server log.';
        }
        $text = preg_replace(array(
            '~https?://\S+~i',                          // addresses
            '~\b(GET|POST|PUT|PATCH)\s+/\S+~',          // API calls
            '~\s*\((check |see )?mmd[/_][^)]*\)~i',     // setting names in brackets
            '~\b[STFGM]\d{7}[A-Z]\b~i',                 // NRIC / FIN
        ), array('', '', '', '(hidden)'), $text);
        return mb_substr(trim(preg_replace('/ {2,}/', ' ', $text)), 0, 400);
    }
}
