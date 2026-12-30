<?php
/**
 * Non-WSQ (C-prefix) class emails to learners, daily 10:00 store time (cron
 * mmd_rolemanager_class_learner_mail). Runs on SG, MY and GH, each site for its own classes.
 *
 * For every CONFIRMED class (a trainer is assigned, it is not cancelled, and at
 * least one learner is registered):
 *   - Final Class Confirmation  when the class starts within 7 days
 *   - Welcome to LMS            when the class starts within 3 days
 * One email per class per purpose (user rule 2026-12-13): From the site's own Gmail
 * account, To the site's class-mail address (user rule 2026-12-14: SG sales@.com.sg ->
 * support@tertiaryinfotech.com, MY sales@.com.my -> saeid@.com.my, GH siraj@.com.gh ->
 * siraj@.com.gh; site()['sender'] / ['to']), Cc the template's CC list (an address
 * already in To is dropped), every learner in Bcc. Each learner gets each email
 * once per class start date (mmd_class_learner_mail); a learner who registers
 * later, or a class confirmed late, is caught up at the next run in a new email
 * Bcc'd to them only.
 *
 * The class's trainer gets both emails too (user rule 2026-12-14), in an email of
 * their own: To the trainer, no Cc / Bcc, "Dear <trainer>" and a line saying it is
 * the email their learners received; once per class start date in the same ledger.
 * A class whose trainer is known only by email (courses_trainers) is first assigned
 * to that trainer's active dashboard account (course_runs.trainer_user_id), so the
 * class shows in the trainer's LMS when they sign in.
 *
 * Subject and body come from the editable email templates (System > Email
 * Templates): TEMPLATE_FINAL and TEMPLATE_WELCOME (migration 1998), with the
 * locale files mmd/class_*.html as the fallback. CC list = the template's CC field.
 *
 * The roster is the MMS registrations only. Google Calendar is write-only
 * (user rule 2026-12-14): its guests are never read back or registered.
 *
 * Real learner mail only goes out from the site's own live domain (a localhost
 * copy of a database never mails learners). Kill switch:
 * mmd/class_learner_mail/enabled = 0. CLI: scripts/maintenance/class-learner-mail.php
 */
class MMD_RoleManager_Model_ClassLearnerMail
{
    const LOG_FILE      = 'class-learner-mail.log';
    const FINAL_DAYS    = 7;
    /** Late catch-up: the last moment to send on the class's first day (user rule 2026-12-18). */
    const LATE_CUTOFF   = '09:00:00';
    const WELCOME_DAYS  = 3;
    const MAX_ATTEMPTS  = 3;
    const DEFAULT_CC    = 'danny@tertiaryinfotech.com';
    const PURPOSE_FINAL   = 'final_confirmation';
    const PURPOSE_WELCOME = 'lms_welcome';
    /** Email template names (core_email_template.template_code) and their locale-file fallbacks. */
    const TEMPLATE_FINAL   = 'Non-WSQ Final Class Confirmation (7 days before)';
    const TEMPLATE_WELCOME = 'Non-WSQ Welcome to LMS (3 days before)';
    const DEFAULT_FINAL    = 'mmd_class_final_confirmation';
    const DEFAULT_WELCOME  = 'mmd_class_lms_welcome';

    protected $_report = array();

    /** Cron entry point. */
    public function cron()
    {
        try {
            $this->run(false);
        } catch (Exception $e) {
            Mage::log('run error: ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            $this->_failed('Class learner emails (daily 10:00)', $e);
        }
    }

    /**
     * Hourly safety net, 07:30 to 21:30 (user rule 2026-12-18: every confirmed class gets Welcome
     * to LMS, learners and trainer, the latest at 09:00 on its first day). Any confirmed class
     * starting from today (until 09:00) to 2 days ahead, and 3 days ahead once the 10:00 run is
     * over, that still lacks an email for a learner or the trainer gets it now: a class confirmed
     * by a path that fired no event, or a send that failed. The ledger keeps it to once a person.
     */
    public function sweep()
    {
        try {
            $late = Mage::getModel('core/date')->date('H:i:s') >= '10:30:00' ? self::WELCOME_DAYS : self::WELCOME_DAYS - 1;
            $this->run(false, array('late' => true, 'max_days' => $late));
        } catch (Exception $e) {
            Mage::log('sweep error: ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            $this->_failed('Class learner emails check (hourly)', $e);
        }
    }

    /**
     * Late catch-up (user rule 2026-12-18): classes marked by mmd_class_changed
     * (course_runs.class_mail_due: a trainer accepted or was assigned at the last minute, a
     * learner was added) get the emails they have not had yet within a minute, to learners and
     * trainer; the latest is 09:00 site time on the class's first day (LATE_CUTOFF). Called by the every-minute class
     * worker. The mark is cleared first, so a failure is not retried every minute (the daily
     * 10:00 run is the fallback). The ledger keeps each email to once per person.
     */
    public function processDue()
    {
        try {
            $res   = Mage::getSingleton('core/resource');
            $write = $res->getConnection('core_write');
            $runs  = $res->getTableName('course_runs');
            $due   = $write->fetchCol("SELECT run_id FROM `$runs` WHERE class_mail_due = 1 LIMIT 20");
            foreach ($due as $runId) {
                if (!$write->update($runs, array('class_mail_due' => 0),
                    array('run_id = ?' => (int) $runId, 'class_mail_due = ?' => 1))) continue;
                if (!$this->isEnabled() || !$this->isProductionSite()) continue;
                $lines = $this->run(false, array('run_id' => (int) $runId, 'late' => true));
                Mage::log('late catch-up run_id=' . $runId . ': ' . implode(' | ', array_slice($lines, 1)), Zend_Log::INFO, self::LOG_FILE);
            }
        } catch (Exception $e) {
            Mage::log('late catch-up error: ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            $this->_failed('Class emails for a class confirmed late (every minute)', $e);
        }
    }

    /** A failed job in the execution log (Agentic Workflows → Pre-Class Info → Execution). */
    private function _failed($job, $e)
    {
        MMD_WorkflowGuides_Model_Execution::log('pre-class-info', array('subject' => $job, 'trigger' => 'Scheduled job'),
            array('job' => array('error', $e->getMessage())));
    }

    /**
     * One run in the execution log: the daily run always, the hourly check and the late catch-up only
     * when they sent or failed to send something. $log: list of array(class id, purpose, 'sent'|'failed').
     */
    private function _execution($t0, array $opts, array $runs, array $waiting, array $log)
    {
        if (!$log && !empty($opts['late'])) return;
        $steps = array(
            'check'     => array('ok', count($runs) . ' class(es) start soon'),
            'confirmed' => array($runs ? 'ok' : 'skip', !$runs ? 'No class' : (count($runs) - count($waiting)) . ' Confirmed'
                . ($waiting ? '; no email for ' . implode(', ', $waiting) . ' (no trainer, no learner or cancelled)' : '')),
        );
        foreach (array('final' => self::PURPOSE_FINAL, 'welcome' => self::PURPOSE_WELCOME) as $key => $purpose) {
            $ids = array('sent' => array(), 'failed' => array());
            foreach ($log as $l) if ($l[1] === $purpose) $ids[$l[2]][$l[0]] = $l[0];
            $steps[$key] = $ids['failed'] ? array('error', 'Not sent for ' . implode(', ', $ids['failed']) . ($ids['sent'] ? '; sent for ' . implode(', ', $ids['sent']) : ''))
                : ($ids['sent'] ? array('ok', 'Sent for ' . implode(', ', $ids['sent'])) : array('skip', 'None due'));
        }
        $sent = array_unique(array_column($log, 0));
        MMD_WorkflowGuides_Model_Execution::log('pre-class-info', array(
            'subject' => $sent ? 'Class emails for ' . implode(', ', $sent) : 'No class email due',
            'trigger' => empty($opts['late']) ? 'Scheduled job (daily 10:00)' : (empty($opts['run_id']) ? 'Scheduled job (hourly check)' : 'A class was confirmed or changed late'),
            'started' => $t0,
        ), $steps);
    }

    public function isEnabled()
    {
        $flag = Mage::getStoreConfig('mmd/class_learner_mail/enabled');
        return ($flag === null || $flag === '' || (int) $flag) && $this->site() !== null;
    }

    /** The live site of this country, not a localhost copy of its database. */
    public function isProductionSite()
    {
        $site = $this->site();
        $host = parse_url((string) Mage::getStoreConfig('web/secure/base_url', Mage::app()->getDefaultStoreView()), PHP_URL_HOST);
        return $site && strtolower((string) $host) === parse_url($site['url'], PHP_URL_HOST);
    }

    /**
     * What differs per site: address, sender, names and contacts. SG values are the
     * approved ones (12 Dec 2026); MY and GH read their phone and sales email from the
     * site's own store configuration. Null on any other site.
     */
    public function site()
    {
        $country = Mage::helper('mmd_mobileapi')->countryCode();
        $store   = Mage::app()->getDefaultStoreView();
        $cfg     = function ($path) use ($store) { return trim((string) Mage::getStoreConfig($path, $store)); };
        switch ($country) {
            case 'SG':
                $site = array('url' => 'https://www.tertiarycourses.com.sg', 'sender' => 'sales@tertiarycourses.com.sg', 'to' => 'support@tertiaryinfotech.com',
                    'brand' => 'Tertiary Infotech Academy', 'lms' => 'TIA LMS', 'team' => 'Tertiary Courses SG Team',
                    'phone' => '6100 0613', 'enquiry' => 'enquiry@tertiaryinfotech.com', 'directions' => true);
                break;
            case 'MY':
                $site = array('url' => 'https://www.tertiarycourses.com.my', 'sender' => 'sales@tertiarycourses.com.my', 'to' => 'saeid@tertiarycourses.com.my',
                    'brand' => 'Tertiary Courses Malaysia', 'lms' => 'TC LMS', 'team' => 'Tertiary Courses Malaysia Team',
                    'phone' => $cfg('general/store_information/phone'), 'enquiry' => $cfg('trans_email/ident_sales/email') ?: 'sales@tertiarycourses.com.my',
                    'directions' => false);
                break;
            case 'GH':
                $site = array('url' => 'https://www.tertiarycourses.com.gh', 'sender' => 'siraj@tertiarycourses.com.gh', 'to' => 'siraj@tertiarycourses.com.gh',
                    'brand' => 'Tertiary Courses Ghana', 'lms' => 'TC LMS', 'team' => 'Tertiary Courses Ghana Team',
                    'phone' => $cfg('general/store_information/phone'), 'enquiry' => $cfg('trans_email/ident_sales/email'),
                    'directions' => false);
                break;
            default:
                return null;
        }
        $site['from_name'] = $site['brand'];
        $site['app'] = Mage::helper('mmd_mobileapi')->storeApp();
        return $site;
    }

    /**
     * @param bool  $dryRun report only: no registrations, no mail, no ledger
     * @param array $opts   run_id (one class), preview_to (send every email of the
     *                      selected classes to this address only, "[PREVIEW]" subject,
     *                      no registrations, no ledger), today (Y-m-d)
     * @return string[] report lines
     */
    public function run($dryRun = false, array $opts = array())
    {
        $this->_report = array();
        $t0 = microtime(true);
        $log = $waiting = array();
        $preview = trim((string) ($opts['preview_to'] ?? ''));
        if (!$this->isEnabled()) {
            return $this->_note('skipped: disabled (or not the SG, MY or GH site)');
        }
        if (!$dryRun && $preview === '' && !$this->isProductionSite()) {
            return $this->_note('skipped: learner mail is sent only from ' . $this->site()['url'] . ' (use --dry-run or --preview-to here)');
        }
        $today = !empty($opts['today']) ? (string) $opts['today'] : Mage::getModel('core/date')->date('Y-m-d');
        $runs  = $this->candidateRuns($today, (int) ($opts['run_id'] ?? 0), !empty($opts['late']),
            isset($opts['max_days']) ? (int) $opts['max_days'] : self::FINAL_DAYS);
        $this->_note(sprintf('today %s: %d C-class(es) start %s to %s', $today, count($runs),
            empty($opts['late']) ? $this->_addDays($today, 1) : $today, $this->_addDays($today, isset($opts['max_days']) ? (int) $opts['max_days'] : self::FINAL_DAYS)));

        $readOnly = $dryRun || $preview !== '';

        $sent = $failed = 0;
        foreach ($runs as $run) {
            $roster = $this->roster($run);
            $why = !$this->isConfirmed($run) ? 'not confirmed (no trainer, or cancelled)' : (!$roster ? 'no registered learner' : '');
            if ($why !== '') {
                $this->_note(sprintf('%s %s %s: skip, %s', $run['class_id'], $run['course_code'], $run['course_start_date'], $why));
                $waiting[] = $run['class_id'];
                continue;
            }
            $purposes = array(self::PURPOSE_FINAL);
            if ($run['course_start_date'] <= $this->_addDays($today, self::WELCOME_DAYS)) {
                $purposes[] = self::PURPOSE_WELCOME;
            }
            $ctx = $this->context($run);
            foreach ($purposes as $purpose) {
                $mail = $this->render($purpose, $ctx);
                $t = $this->_trainerCopy($run, $purpose, $mail, $dryRun, $preview);
                $sent   += $t > 0 ? 1 : 0;
                $failed += $t < 0 ? 1 : 0;
                if ($t) $log[] = array($run['class_id'], $purpose, $t > 0 ? 'sent' : 'failed');
                if ($preview !== '') {
                    $this->_send($preview, '[PREVIEW] ' . $mail['subject'], $mail['html'], array(), array());
                    $this->_note(sprintf('%s %s: preview "%s" sent to %s', $run['class_id'], $purpose, $mail['subject'], $preview));
                    continue;
                }
                $pending = array();
                foreach ($roster as $email) {
                    if ($dryRun ? !$this->_alreadySent($run, $email, $purpose) : $this->_claim($run, $email, $purpose)) {
                        $pending[] = $email;
                    }
                }
                if (!$pending) {
                    continue;
                }
                $line = sprintf('%s %s: to %s, cc %s, bcc %d learner(s) %s', $run['class_id'], $purpose, $this->site()['to'],
                    implode(', ', $mail['cc']) ?: '-', count($pending), implode(' ', array_map(function ($e) { return $this->_mask($e); }, $pending)));
                if ($dryRun) {
                    $this->_note('would send ' . $line);
                    continue;
                }
                try {
                    $this->_send($this->site()['to'], $mail['subject'], $mail['html'], $mail['cc'], $pending);
                    foreach ($pending as $email) $this->_finish($run, $email, $purpose, 'sent', null);
                    $this->_note('sent ' . $line);
                    $sent++;
                    $log[] = array($run['class_id'], $purpose, 'sent');
                } catch (Exception $e) {
                    foreach ($pending as $email) $this->_finish($run, $email, $purpose, 'failed', $e->getMessage());
                    $this->_note('FAILED ' . $line . ': ' . $e->getMessage());
                    Mage::log($run['class_id'] . ' ' . $purpose . ': ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
                    $failed++;
                    $log[] = array($run['class_id'], $purpose, 'failed');
                }
            }
        }
        $this->_note(sprintf('done: sent %d, failed %d', $sent, $failed));
        if (!$readOnly) {
            Mage::log(implode("\n", $this->_report), Zend_Log::INFO, self::LOG_FILE);
            $this->_execution($t0, $opts, $runs, $waiting, $log);
        }
        return $this->_report;
    }

    /**
     * C-prefix classes of this site starting tomorrow to 7 days ahead (the course's current SKU).
     * $late (the catch-up): also a class starting today, until 09:00 site time (LATE_CUTOFF).
     */
    public function candidateRuns($today, $runId = 0, $late = false, $maxDays = self::FINAL_DAYS)
    {
        $res = Mage::getSingleton('core/resource');
        $db  = $res->getConnection('core_read');
        $sql = 'SELECT cr.*, UPPER(TRIM(p.sku)) AS course_code FROM ' . $res->getTableName('course_runs') . ' cr'
            . ' JOIN ' . $res->getTableName('catalog/product') . ' p ON p.entity_id = cr.product_id'
            . ' WHERE cr.course_start_date BETWEEN ? AND ?';
        $bind = array($late ? $today : $this->_addDays($today, 1), $this->_addDays($today, (int) $maxDays));
        if ($runId) {
            $sql .= ' AND cr.run_id = ?';
            $bind[] = $runId;
        }
        $rows = $db->fetchAll($sql . ' ORDER BY cr.course_start_date, cr.run_id', $bind);
        // A class starting today (catch-up only): until LATE_CUTOFF (09:00 site time) that day.
        $tooLate = Mage::getModel('core/date')->date('H:i:s') >= self::LATE_CUTOFF;
        return array_values(array_filter($rows, function ($r) use ($today, $tooLate) {
            if ($r['course_start_date'] === $today && $tooLate) return false;
            return (bool) preg_match('/^C[0-9]/', $r['course_code']);
        }));
    }

    /** The same rule as the class page's "Confirmed" status (trainer assigned, not cancelled). */
    public function isConfirmed(array $run)
    {
        return Mage::helper('mmd_mobileapi/classDrive')->isConfirmed($run);
    }

    /** Registered learners of the class (valid, distinct, lower-case emails; never the class's trainer). */
    public function roster(array $run)
    {
        $res = Mage::getSingleton('core/resource');
        $emails = $res->getConnection('core_read')->fetchCol(
            'SELECT DISTINCT LOWER(TRIM(learner_email)) FROM ' . $res->getTableName('course_run_enrolments')
            . ' WHERE run_id = ? ORDER BY enrolment_id', array((int) $run['run_id'])
        );
        $trainer = Mage::helper('mmd_mobileapi/trainer');
        return array_values(array_filter($emails, function ($e) use ($trainer, $run) {
            return filter_var($e, FILTER_VALIDATE_EMAIL) && !$trainer->teaches($e, (int) $run['run_id']);
        }));
    }

    // ── Email content ────────────────────────────────────────────────────────

    /** Everything the two emails print about the class. */
    public function context(array $run)
    {
        $res  = Mage::getSingleton('core/resource');
        $db   = $res->getConnection('core_read');
        $name = (string) $db->fetchOne(
            'SELECT v.value FROM ' . $res->getTableName('catalog_product_entity_varchar') . ' v JOIN ' . $res->getTableName('eav/attribute')
            . " a ON a.attribute_id = v.attribute_id AND a.entity_type_id = 4 AND a.attribute_code = 'name'"
            . ' WHERE v.entity_id = ? AND v.store_id = 0', array((int) $run['product_id'])
        );
        $mode  = (int) ($run['mode_of_training'] ?? 1);
        $mode  = in_array($mode, array(1, 2, 3), true) ? $mode : 1;
        $page  = Mage::helper('mmd_mobileapi/classPage');
        $venue = $page->venue($run, $mode);
        $start = $run['course_start_date'];
        $end   = $run['course_end_date'] ?: $start;
        $meet  = trim((string) ($run['virtual_link'] ?? ''));
        return array(
            'course'     => trim($name) !== '' ? trim($name) : $run['course_code'],
            'code'       => $run['course_code'],
            'class_id'   => (string) $run['class_id'],
            'start'      => $this->_date($start),
            'dates'      => $end !== $start ? $this->_date($start) . ' - ' . $this->_date($end) : $this->_date($start),
            'time'       => $this->_timeRange($run['course_start_time'] ?? '', $run['course_end_time'] ?? ''),
            'mode'       => $mode,
            'mode_label' => array(1 => 'Physical class', 2 => 'Virtual class', 3 => 'Hybrid class (physical and virtual)')[$mode],
            'venue'      => $venue,
            'academy'    => $venue !== '' && ($venue === $page->academyAddress() || stripos($venue, '12 Woodlands Square') !== false),
            'start_raw'  => $start,
            'meet'       => preg_match('#^https://#i', $meet) ? $meet : '',
        );
    }

    /**
     * Subject, HTML and CC list of one email, from its editable template (or the
     * locale file when the template row is missing). Every value is HTML-escaped
     * except course_name, which is plain text for the subject.
     */
    public function render($purpose, array $c)
    {
        $vars = $this->variables($purpose, $c);
        $tpl  = $this->template($purpose);
        $tpl->setDesignConfig(array('area' => 'frontend', 'store' => Mage::app()->getDefaultStoreView()->getId()));
        $html    = $tpl->getProcessedTemplate($vars);
        $subject = trim(preg_replace('/\s+/', ' ', $tpl->getProcessedTemplateSubject($vars)));
        $cc = $tpl->getId() ? Mage::helper('mmd_emailtemplates')->ccList($tpl->getCcEmails()) : array(self::DEFAULT_CC);
        return array('subject' => $subject, 'html' => $html, 'cc' => $cc);
    }

    /** The template row by name, else the locale-file default. */
    public function template($purpose)
    {
        $final = $purpose === self::PURPOSE_FINAL;
        $tpl = Mage::getModel('core/email_template')->loadByCode($final ? self::TEMPLATE_FINAL : self::TEMPLATE_WELCOME);
        if (!$tpl->getId()) {
            $tpl = Mage::getModel('core/email_template')->loadDefault($final ? self::DEFAULT_FINAL : self::DEFAULT_WELCOME);
        }
        return $tpl;
    }

    public function isClassTemplate($code)
    {
        return in_array(trim((string) $code), array(self::TEMPLATE_FINAL, self::TEMPLATE_WELCOME), true);
    }

    /** Variables for a test send from the Email Templates page: the next class, else sample values. */
    public function sampleVariables($code)
    {
        $purpose = trim((string) $code) === self::TEMPLATE_WELCOME ? self::PURPOSE_WELCOME : self::PURPOSE_FINAL;
        $today = Mage::getModel('core/date')->date('Y-m-d');
        $runs  = $this->site() ? $this->candidateRuns($today) : array();
        if ($runs) {
            return $this->variables($purpose, $this->context($runs[0]));
        }
        $start = $this->_addDays($today, self::FINAL_DAYS);
        return $this->variables($purpose, array(
            'course' => 'Sample Course', 'code' => 'C000', 'class_id' => 'C000000', 'start' => $this->_date($start),
            'dates' => $this->_date($start), 'time' => '9:30 AM - 5:30 PM', 'mode' => 1, 'mode_label' => 'Physical class',
            'venue' => Mage::helper('mmd_mobileapi/classPage')->academyAddress(), 'academy' => true, 'meet' => '', 'start_raw' => $start,
        ));
    }

    public function variables($purpose, array $c)
    {
        $e    = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
        $site = $this->site() ?: array('url' => '', 'brand' => '', 'lms' => 'LMS', 'team' => '', 'phone' => '', 'enquiry' => '', 'directions' => false, 'app' => null);
        $app  = $site['app'] ?: array('name' => '', 'ios' => '', 'android' => '');
        $mode = (int) $c['mode'];
        $showVenue = $mode !== 2 && $c['venue'] !== '';
        $mailto = 'mailto:' . $site['enquiry'] . '?subject=' . rawurlencode($site['lms'] . ' access - Class No ' . $c['class_id'])
            . '&body=' . rawurlencode("Name: \nEmail: \nClass No: " . $c['class_id']);
        return array(
            'course'        => $e($c['course']),
            'course_name'   => (string) $c['course'],
            'code'          => $e($c['code']),
            'class_id'      => $e($c['class_id']),
            'start'         => $e($c['start']),
            'dates'         => $e($c['dates']),
            'time'          => $e($c['time']),
            'mode_label'    => $e($c['mode_label']),
            'brand'         => $e($site['brand']),
            'lms_name'      => $e($site['lms']),
            'show_venue'    => $showVenue ? '1' : '',
            'venue'         => $e($c['venue']),
            'maps_url'      => $e('https://www.google.com/maps/search/?api=1&query=' . rawurlencode($c['venue'])),
            'venue_is_academy'   => $showVenue && $c['academy'] ? '1' : '',
            'academy_directions' => $showVenue && $c['academy'] && $site['directions'] ? '1' : '',
            'show_online'   => $mode !== 1 ? '1' : '',
            'meet_url'      => $e($c['meet']),
            'meet_intro'    => $mode === 3 ? 'If you are joining online, your class is on Google Meet.' : 'Your class is on Google Meet.',
            'enquiry_email' => $e($site['enquiry']),
            'enquiry_phone' => $e($site['phone']),
            'team_name'     => $e($site['team']),
            'team_phone'    => $e($site['phone']),
            'login_url'     => $e($site['url'] . '/learnerlogin'),
            'site_url'      => $e($site['url']),
            'show_app'      => ($app['ios'] !== '' || $app['android'] !== '') ? '1' : '',
            'app_name'      => $e($app['name']),
            'ios_url'       => $e($app['ios']),
            'android_url'   => $e($app['android']),
            'support_mailto' => $e($mailto),
        );
    }

    // ── Ledger + sending ─────────────────────────────────────────────────────

    protected function _table()
    {
        return Mage::getSingleton('core/resource')->getTableName('mmd_class_learner_mail');
    }

    protected function _key(array $run, $email, $purpose)
    {
        return array((int) $run['run_id'], $run['course_start_date'], $email, $purpose);
    }

    protected function _alreadySent(array $run, $email, $purpose)
    {
        $db = Mage::getSingleton('core/resource')->getConnection('core_read');
        if (!$db->isTableExists($this->_table())) {
            return false;   // migration 1997 not applied yet (dry run only)
        }
        return (bool) $db->fetchOne(
            "SELECT 1 FROM " . $this->_table() . " WHERE run_id = ? AND start_date = ? AND learner_email = ? AND purpose = ? AND status IN ('sent','sending')",
            $this->_key($run, $email, $purpose)
        );
    }

    /** Claim one email before sending it; a failed email is retried at later runs, up to MAX_ATTEMPTS. */
    protected function _claim(array $run, $email, $purpose)
    {
        $w   = Mage::getSingleton('core/resource')->getConnection('core_write');
        $now = gmdate('Y-m-d H:i:s');
        $key = $this->_key($run, $email, $purpose);
        if ($w->query('INSERT IGNORE INTO ' . $this->_table()
            . " (run_id, start_date, learner_email, purpose, status, attempts, created_at, updated_at) VALUES (?, ?, ?, ?, 'sending', 1, ?, ?)",
            array_merge($key, array($now, $now)))->rowCount()) {
            return true;
        }
        return $w->query('UPDATE ' . $this->_table() . " SET status = 'sending', attempts = attempts + 1, updated_at = ?"
            . " WHERE run_id = ? AND start_date = ? AND learner_email = ? AND purpose = ? AND status = 'failed' AND attempts < ?",
            array_merge(array($now), $key, array(self::MAX_ATTEMPTS)))->rowCount() > 0;
    }

    protected function _finish(array $run, $email, $purpose, $status, $error)
    {
        Mage::getSingleton('core/resource')->getConnection('core_write')->update($this->_table(),
            array('status' => $status, 'last_error' => $error === null ? null : mb_substr($error, 0, 500), 'updated_at' => gmdate('Y-m-d H:i:s')),
            array('run_id = ?' => (int) $run['run_id'], 'start_date = ?' => $run['course_start_date'],
                'learner_email = ?' => $email, 'purpose = ?' => $purpose));
    }

    // ── Trainer copy ─────────────────────────────────────────────────────────

    /**
     * Send the class's trainer their own copy of this email.
     * @return int 1 sent, -1 failed, 0 nothing to send
     */
    protected function _trainerCopy(array $run, $purpose, array $mail, $dryRun, $preview)
    {
        $t     = Mage::helper('mmd_rolemanager/trainer')->resolveRunTrainer($run);
        $email = $t ? strtolower(trim((string) $t['email'])) : '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->_note(sprintf('%s %s: trainer has no email, no trainer copy', $run['class_id'], $purpose));
            return 0;
        }
        $readOnly = $dryRun || $preview !== '';
        $this->_assignTrainerAccount($run, $email, $readOnly);
        $html = $this->_forTrainer($mail['html'], trim((string) $t['name']), (string) $run['class_id']);
        if ($preview !== '') {
            $this->_send($preview, '[PREVIEW trainer] ' . $mail['subject'], $html, array(), array());
            $this->_note(sprintf('%s %s: trainer preview sent to %s', $run['class_id'], $purpose, $preview));
            return 0;
        }
        if ($dryRun ? $this->_alreadySent($run, $email, $purpose) : !$this->_claim($run, $email, $purpose)) {
            return 0;
        }
        $line = sprintf('%s %s: trainer copy to %s', $run['class_id'], $purpose, $this->_mask($email));
        if ($dryRun) {
            $this->_note('would send ' . $line);
            return 0;
        }
        try {
            $this->_send($email, $mail['subject'], $html, array(), array());
            $this->_finish($run, $email, $purpose, 'sent', null);
            $this->_note('sent ' . $line);
            return 1;
        } catch (Exception $e) {
            $this->_finish($run, $email, $purpose, 'failed', $e->getMessage());
            $this->_note('FAILED ' . $line . ': ' . $e->getMessage());
            Mage::log($line . ': ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            return -1;
        }
    }

    /**
     * The learner email, greeting the trainer by name, with a note that their learners received it
     * and the trainer's class-day checklist: take attendance every session, run the class survey
     * before the class ends (user rule 2026-12-18). Public for the preview script.
     */
    public function _forTrainer($html, $name, $classId = '')
    {
        $e    = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
        $note = '<p style="margin:0 0 14px;padding:10px 12px;background:#eff6ff;border-left:3px solid #2563eb;font-size:14px;">'
            . 'You are the trainer for this class. This is the email your learners received. Your checklist for the class is below.</p>';
        $out = preg_replace('/Dear Learner,<\/p>/', 'Dear ' . $e($name !== '' ? $name : 'Trainer') . ',</p>' . $note, (string) $html, 1, $n);
        $out = $n ? $out : $note . $html;
        $box = $this->_trainerChecklist($classId);
        // Before the sign-off block (the "Still having trouble?" / regards cell), else at the end.
        $at = strpos($out, '<tr><td style="padding:22px 28px 26px;');
        return $at !== false ? substr($out, 0, $at) . '<tr><td style="padding:6px 28px 0;">' . $box . '</td></tr>' . substr($out, $at) : $out . $box;
    }

    /** Email-safe "Trainer checklist" box: attendance every session, class survey before the end. */
    protected function _trainerChecklist($classId)
    {
        $e    = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
        $site = $this->site();
        $url  = $site ? $site['url'] . '/lmslogin' : '';
        $cls  = $classId !== '' ? ' <strong>' . $e($classId) . '</strong>' : '';
        $step = function ($no, $title, $text) use ($e) {
            return '<tr><td width="34" valign="top" style="padding:0 12px 14px 0;">'
                . '<div style="width:28px;height:28px;line-height:28px;border-radius:14px;background:#0B4F9C;color:#FFFFFF;font-size:14px;font-weight:bold;text-align:center;">' . $no . '</div></td>'
                . '<td valign="top" style="padding:0 0 14px;font-size:14px;line-height:21px;color:#1F2937;">'
                . '<div style="font-weight:bold;font-size:15px;color:#0B4F9C;margin:3px 0 2px;">' . $title . '</div>' . $text . '</td></tr>';
        };
        $html = '<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:22px 0 0;background:#EEF6FF;border:1px solid #BFD7F5;border-radius:8px;">'
            . '<tr><td style="padding:16px 18px 4px;">'
            . '<p style="margin:0 0 12px;font-size:12px;font-weight:bold;letter-spacing:.5px;color:#0B4F9C;text-transform:uppercase;">Trainer checklist for class day</p>'
            . '<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">'
            . $step(1, '&#9989; Take attendance, every session',
                'Sign in to the LMS, open class' . $cls . ' and go to <strong>E-Attendance</strong>. Show the <strong>Take Attendance QR</strong> at the start of the morning and the afternoon session; learners scan it and check in. Attendance decides who receives a certificate.')
            . $step(2, '&#128221; Class survey, before the class ends',
                'On the last day, show the <strong>Course Feedback QR</strong> from the class page and give learners a few minutes to complete the class survey before they leave.')
            . '</table>';
        if ($url !== '') {
            $html .= '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 16px;"><tr><td align="center" bgcolor="#0B4F9C" style="border-radius:6px;">'
                . '<a href="' . $e($url) . '" style="display:inline-block;padding:10px 22px;font-size:14px;font-weight:bold;color:#FFFFFF;text-decoration:none;border-radius:6px;">Open your class in the LMS</a></td></tr></table>';
        }
        return $html . '</td></tr></table>';
    }

    /**
     * A class whose trainer is known only by email gets that trainer's active dashboard account as its
     * trainer (course_runs.trainer_user_id), so it shows in their LMS. Never replaces an assigned account.
     */
    protected function _assignTrainerAccount(array $run, $email, $readOnly)
    {
        if ((int) $run['trainer_user_id'] > 0) {
            return;
        }
        $res = Mage::getSingleton('core/resource');
        $uid = (int) $res->getConnection('core_read')->fetchOne(
            'SELECT u.user_id FROM ' . $res->getTableName('admin_user') . ' u'
            . ' JOIN ' . $res->getTableName('mmd_user_role_map') . " m ON m.user_id = u.user_id AND m.role_code = 'trainer'"
            . ' WHERE LOWER(u.email) = ? AND u.is_active = 1 LIMIT 1', array($email)
        );
        if (!$uid) {
            $this->_note(sprintf('%s: trainer %s has no active trainer account to assign', $run['class_id'], $this->_mask($email)));
            return;
        }
        if ($readOnly) {
            $this->_note(sprintf('%s: would assign trainer account %d to the class', $run['class_id'], $uid));
            return;
        }
        $res->getConnection('core_write')->update($res->getTableName('course_runs'), array('trainer_user_id' => $uid),
            array('run_id = ?' => (int) $run['run_id'], '(trainer_user_id IS NULL OR trainer_user_id = 0)'));
        $this->_note(sprintf('%s: trainer account %d assigned to the class', $run['class_id'], $uid));
    }

    /** Manual date-change notices are private to the recipient selected at review. */
    public function sendDayChange(array $plan, $to)
    {
        if (!$this->isProductionSite() || !$this->isEnabled()) {
            throw new RuntimeException('Class email is disabled on this site.');
        }
        $title = htmlspecialchars($plan['title'], ENT_QUOTES, 'UTF-8');
        $class = htmlspecialchars($plan['class'], ENT_QUOTES, 'UTF-8');
        $new = (new DateTimeImmutable($plan['to_date']))->format('l, j M Y');
        $old = (new DateTimeImmutable($plan['from_date']))->format('l, j M Y');
        $html = '<p>The schedule for <strong>'.$title.'</strong> ('.$class.') has changed.</p>'
            .'<p>Day '.(int)$plan['day'].' has moved from '.$old.' to <strong>'.$new.'</strong>.</p>'
            .'<p>The class times and meeting arrangements remain the same. Please update your calendar.</p>';
        $this->_send($to, 'Class date changed to '.$new.' ('.$plan['class'].')', $html, array(), array());
    }

    /** Sent only from the site's own Gmail account (see site()); refuses any other sender. */
    protected function _send($to, $subject, $html, array $cc, array $bcc)
    {
        $site  = $this->site();
        $gmail = Mage::helper('mmd_email/gmail');
        if (!$site || !$gmail->isConfigured()) {
            throw new Exception('Gmail sending is not configured.');
        }
        $user = strtolower((string) $gmail->getConfig()['user']);
        $want = $site['sender'];
        $ok   = $want[0] === '@' ? substr($user, -strlen($want)) === $want : $user === $want;
        if (!$ok) {
            throw new Exception('The site Gmail account is ' . $user . ', not ' . ($want[0] === '@' ? 'a *' . $want . ' mailbox' : $want) . '.');
        }
        $cc = array_values(array_filter($cc, function ($c) use ($to) { return strcasecmp(trim($c), trim($to)) !== 0; }));
        $gmail->send($to, $subject, $html, $site['from_name'], $cc, '', $bcc);
    }

    // ── Formatting ───────────────────────────────────────────────────────────

    protected function _addDays($ymd, $days)
    {
        return (new DateTime($ymd))->modify('+' . (int) $days . ' day')->format('Y-m-d');
    }

    protected function _date($ymd)
    {
        return (new DateTime($ymd))->format('j M Y');
    }

    protected function _timeRange($from, $to)
    {
        $f = function ($t) {
            return preg_match('/^\d{1,2}:\d{2}/', (string) $t) ? date('g:i A', strtotime('2000-01-01 ' . $t)) : '';
        };
        $a = $f($from);
        $b = $f($to);
        return $a !== '' && $b !== '' ? $a . ' - ' . $b : $a;
    }

    protected function _mask($email)
    {
        return substr($email, 0, 2) . '***' . strstr($email, '@');
    }

    protected function _note($line)
    {
        $this->_report[] = $line;
        return $this->_report;
    }
}
