<?php
/**
 * Non-WSQ (C-prefix) class emails to learners. SG only, daily 10:00 SGT (cron
 * mmd_rolemanager_class_learner_mail).
 *
 * For every CONFIRMED class (a trainer is assigned, it is not cancelled, and at
 * least one learner is registered):
 *   - Final Class Confirmation  when the class starts within 7 days
 *   - Welcome to TIA LMS        when the class starts within 3 days
 * One email per class per email (user rule 2026-12-13): From sales@tertiarycourses.com.sg,
 * To support@tertiaryinfotech.com, Cc danny@tertiaryinfotech.com, every learner
 * in Bcc. Each learner gets each email once per class start date
 * (mmd_class_learner_mail); a learner who registers later, or a class confirmed
 * late, is caught up at the next 10:00 run in a new email Bcc'd to them only.
 *
 * Before sending, guests on the class's Google Calendar events who are not yet
 * registered are registered on the site (learner account + class roster through
 * MMD_RoleManager_Helper_Enrol, the same path as /lmslogin self-registration)
 * and recorded in mmd_class_calendar_learner. Trainers, staff and declined
 * guests are skipped.
 *
 * Real learner mail only goes out from www.tertiarycourses.com.sg (a localhost
 * copy of the SG database never mails learners). Kill switch:
 * mmd/class_learner_mail/enabled = 0. CLI: scripts/maintenance/class-learner-mail.php
 */
class MMD_RoleManager_Model_ClassLearnerMail
{
    const LOG_FILE      = 'class-learner-mail.log';
    const SITE          = 'https://www.tertiarycourses.com.sg';
    const FINAL_DAYS    = 7;
    const WELCOME_DAYS  = 3;
    const MAX_ATTEMPTS  = 3;
    const FROM_NAME     = 'Tertiary Infotech Academy';
    const FROM_EMAIL    = 'sales@tertiarycourses.com.sg';
    const TO_EMAIL      = 'support@tertiaryinfotech.com';
    const PURPOSE_FINAL   = 'final_confirmation';
    const PURPOSE_WELCOME = 'lms_welcome';

    protected $_cc = array('danny@tertiaryinfotech.com');
    protected $_report = array();

    /** Cron entry point. */
    public function cron()
    {
        try {
            $this->run(false);
        } catch (Exception $e) {
            Mage::log('run error: ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
        }
    }

    public function isEnabled()
    {
        $flag = Mage::getStoreConfig('mmd/class_learner_mail/enabled');
        return ($flag === null || $flag === '' || (int) $flag) && strtoupper(getenv('MMS_COUNTRY_CODE') ?: 'SG') === 'SG';
    }

    /** The live SG site, not a localhost copy of its database. */
    public function isProductionSite()
    {
        $host = parse_url((string) Mage::getStoreConfig('web/secure/base_url', Mage::app()->getDefaultStoreView()), PHP_URL_HOST);
        return strtolower((string) $host) === 'www.tertiarycourses.com.sg';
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
        $preview = trim((string) ($opts['preview_to'] ?? ''));
        if (!$this->isEnabled()) {
            return $this->_note('skipped: disabled (or not the SG site)');
        }
        if (!$dryRun && $preview === '' && !$this->isProductionSite()) {
            return $this->_note('skipped: learner mail is sent only from www.tertiarycourses.com.sg (use --dry-run or --preview-to here)');
        }
        $today = !empty($opts['today']) ? (string) $opts['today'] : Mage::getModel('core/date')->date('Y-m-d');
        $runs  = $this->candidateRuns($today, (int) ($opts['run_id'] ?? 0));
        $this->_note(sprintf('today %s: %d C-class(es) start %s to %s', $today, count($runs),
            $this->_addDays($today, 1), $this->_addDays($today, self::FINAL_DAYS)));

        $readOnly = $dryRun || $preview !== '';
        $this->importCalendarLearners($runs, $readOnly);

        $sent = $failed = 0;
        foreach ($runs as $run) {
            $roster = $this->roster($run);
            $why = !$this->isConfirmed($run) ? 'not confirmed (no trainer, or cancelled)' : (!$roster ? 'no registered learner' : '');
            if ($why !== '') {
                $this->_note(sprintf('%s %s %s: skip, %s', $run['class_id'], $run['course_code'], $run['course_start_date'], $why));
                continue;
            }
            $purposes = array(self::PURPOSE_FINAL);
            if ($run['course_start_date'] <= $this->_addDays($today, self::WELCOME_DAYS)) {
                $purposes[] = self::PURPOSE_WELCOME;
            }
            $ctx = $this->context($run);
            foreach ($purposes as $purpose) {
                $mail = $purpose === self::PURPOSE_FINAL ? $this->finalConfirmation($ctx) : $this->welcomeLms($ctx);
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
                $line = sprintf('%s %s: to %s, cc %s, bcc %d learner(s) %s', $run['class_id'], $purpose, self::TO_EMAIL,
                    implode(', ', $this->_cc), count($pending), implode(' ', array_map(function ($e) { return $this->_mask($e); }, $pending)));
                if ($dryRun) {
                    $this->_note('would send ' . $line);
                    continue;
                }
                try {
                    $this->_send(self::TO_EMAIL, $mail['subject'], $mail['html'], $this->_cc, $pending);
                    foreach ($pending as $email) $this->_finish($run, $email, $purpose, 'sent', null);
                    $this->_note('sent ' . $line);
                    $sent++;
                } catch (Exception $e) {
                    foreach ($pending as $email) $this->_finish($run, $email, $purpose, 'failed', $e->getMessage());
                    $this->_note('FAILED ' . $line . ': ' . $e->getMessage());
                    Mage::log($run['class_id'] . ' ' . $purpose . ': ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
                    $failed++;
                }
            }
        }
        $this->_note(sprintf('done: sent %d, failed %d', $sent, $failed));
        if (!$readOnly) {
            Mage::log(implode("\n", $this->_report), Zend_Log::INFO, self::LOG_FILE);
        }
        return $this->_report;
    }

    /** C-prefix classes of this site starting tomorrow to 7 days ahead (the course's current SKU). */
    public function candidateRuns($today, $runId = 0)
    {
        $res = Mage::getSingleton('core/resource');
        $db  = $res->getConnection('core_read');
        $sql = 'SELECT cr.*, UPPER(TRIM(p.sku)) AS course_code FROM ' . $res->getTableName('course_runs') . ' cr'
            . ' JOIN ' . $res->getTableName('catalog/product') . ' p ON p.entity_id = cr.product_id'
            . ' WHERE cr.course_start_date BETWEEN ? AND ?';
        $bind = array($this->_addDays($today, 1), $this->_addDays($today, self::FINAL_DAYS));
        if ($runId) {
            $sql .= ' AND cr.run_id = ?';
            $bind[] = $runId;
        }
        $rows = $db->fetchAll($sql . ' ORDER BY cr.course_start_date, cr.run_id', $bind);
        return array_values(array_filter($rows, function ($r) {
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

    /**
     * Register the calendar guests of each class who are not on its roster yet.
     * Read-only mode only reports them.
     */
    public function importCalendarLearners(array $runs, $readOnly)
    {
        if (!$runs) {
            return;
        }
        $guests = Mage::getModel('mmd_rolemanager/classCalendarGuests');
        try {
            if (!$guests->connect()) {
                $this->_note('calendar: not configured, no guests read');
                return;
            }
        } catch (Exception $e) {
            $this->_note('calendar: ' . $e->getMessage());
            return;
        }
        $res     = Mage::getSingleton('core/resource');
        $write   = $res->getConnection('core_write');
        $logTbl  = $res->getTableName('mmd_class_calendar_learner');
        $trainer = Mage::helper('mmd_mobileapi/trainer');
        $enrol   = Mage::helper('mmd_rolemanager/enrol');
        $handover = Mage::helper('mmd_rolemanager/handover');
        foreach ($runs as $run) {
            $link = $handover->link((int) $run['run_id']);
            if ($link && !(int) $link['active']) {
                continue;   // cancelled
            }
            $onRoster = array_flip($this->roster($run));
            foreach ($guests->learnerGuests($run) as $email => $g) {
                if (isset($onRoster[$email]) || $trainer->teaches($email, (int) $run['run_id'])) {
                    continue;
                }
                if ($readOnly) {
                    $this->_note(sprintf('%s calendar: would register %s', $run['class_id'], $this->_mask($email)));
                    continue;
                }
                try {
                    $enrol->enrolLearner($g['name'], $email, $run);
                    $write->query('INSERT IGNORE INTO ' . $logTbl . ' (run_id, learner_email, learner_name, event_id, created_at) VALUES (?, ?, ?, ?, ?)',
                        array((int) $run['run_id'], $email, $g['name'], $g['event_id'], gmdate('Y-m-d H:i:s')));
                    $this->_note(sprintf('%s calendar: registered %s', $run['class_id'], $this->_mask($email)));
                } catch (Exception $e) {
                    $this->_note(sprintf('%s calendar: could not register %s: %s', $run['class_id'], $this->_mask($email), $e->getMessage()));
                }
            }
        }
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
            'meet'       => preg_match('#^https://#i', $meet) ? $meet : '',
        );
    }

    /** Final Class Confirmation (the WSQ confirmation layout without SWDA funding and TRAQOM). */
    public function finalConfirmation(array $c)
    {
        $e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
        $h2 = 'margin:26px 0 6px;font-size:16px;line-height:22px;color:#0B4F9C;';
        $lbl = 'padding:0 16px 0 0;white-space:nowrap;color:#6B7280;vertical-align:top;';
        $rows = array(array('Course', '<strong>' . $e($c['course']) . '</strong>'), array('Course Code', $e($c['code'])),
            array('Class No', '<strong>' . $e($c['class_id']) . '</strong>'), array('Date', $e($c['dates'])));
        if ($c['time'] !== '') $rows[] = array('Time', $e($c['time']));
        $rows[] = array('Class', $e($c['mode_label']));
        $table = '';
        foreach ($rows as $r) $table .= '<tr><td style="' . $lbl . '">' . $r[0] . '</td><td>' . $r[1] . '</td></tr>';

        $body = $this->_open()
            . '<p style="margin:0 0 14px;">Dear Learner,</p>'
            . '<p style="margin:0 0 18px;">Welcome to Tertiary Infotech Academy! This is your final confirmation for <strong>' . $e($c['course'])
            . '</strong>, which starts on <strong>' . $e($c['start']) . '</strong>. We look forward to seeing you in class.</p>'
            . $this->_card('Your class', '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="font-size:14px;line-height:22px;">' . $table . '</table>');

        if ($c['mode'] !== 2 && $c['venue'] !== '') {
            $maps = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($c['venue']);
            $body .= '<h2 style="' . $h2 . '">Venue</h2>';
            if ($c['academy']) {
                $body .= '<p style="margin:0;font-weight:bold;">Tertiary Infotech Academy</p>';
            }
            $body .= '<p style="margin:0 0 6px;">' . $e($c['venue']) . '</p>'
                . '<p style="margin:0 0 10px;"><a href="' . $e($maps) . '" style="color:#0B4F9C;font-weight:bold;text-decoration:none;">View on Google Maps</a></p>';
            if ($c['academy']) {
                $body .= '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="font-size:14px;line-height:24px;margin:0 0 10px;">'
                    . '<tr><td style="' . $lbl . '">MRT</td><td>3-minute walk from Woodlands MRT (NS9), Exit 2</td></tr>'
                    . '<tr><td style="' . $lbl . '">Parking</td><td>Woods Square: car $1.20/hour, motorcycle $0.80/hour</td></tr>'
                    . '<tr><td style="' . $lbl . '">Entry</td><td>Get an entry pass from the lobby reception on Level 1</td></tr></table>'
                    . '<p style="margin:0;">For corporate on-site training, the class is held at your company&rsquo;s premises as arranged.</p>';
            }
        }
        if ($c['mode'] !== 1) {
            $body .= '<h2 style="' . $h2 . '">Join the class online</h2>';
            if ($c['meet'] !== '') {
                $body .= '<p style="margin:0 0 14px;">' . ($c['mode'] === 3 ? 'If you are joining online, your class is on Google Meet.' : 'Your class is on Google Meet.')
                    . ' Join a few minutes before the class starts.</p>'
                    . $this->_button('Join Google Meet', $c['meet'])
                    . '<p style="margin:8px 0 0;font-size:13px;color:#4B5563;">or go to <a href="' . $e($c['meet']) . '" style="color:#0B4F9C;">' . $e($c['meet']) . '</a></p>';
            } else {
                $body .= '<p style="margin:0;">We will email you the link to join the class online before the class starts.</p>';
            }
        }
        $body .= '<h2 style="' . $h2 . '">Course materials</h2>'
            . '<p style="margin:0;">Before the class starts, you will receive another email, <strong>Welcome to TIA LMS</strong>, on how to sign in to TIA LMS to access your course materials.</p>'
            . '<h2 style="' . $h2 . '">Course fee</h2>'
            . '<p style="margin:0;">All learners must <strong>pay the course fee before the class starts</strong>.</p>'
            . '<h2 style="' . $h2 . '">What to bring</h2>'
            . '<p style="margin:0;">Your own laptop, and your phone to check in to class.</p>'
            . '</td></tr><tr><td style="padding:22px 28px 26px;font-size:14px;line-height:22px;">'
            . $this->_notice('Cannot attend or have a question?', 'Please let us know before the class starts: email '
                . '<a href="mailto:enquiry@tertiaryinfotech.com" style="color:#0B4F9C;font-weight:bold;">enquiry@tertiaryinfotech.com</a> or call <strong>6100 0613</strong>.')
            . '<p style="margin:20px 0 14px;">Thank you for choosing us as your learning partner.</p>'
            . '<p style="margin:0;">Best regards,<br>Tertiary Courses SG Team</p>'
            . $this->_close();
        return array('subject' => 'Final Class Confirmation: ' . $c['course'] . ' on ' . $c['start'], 'html' => $body);
    }

    /** Welcome to TIA LMS (approved layout of 12 Dec 2026). */
    public function welcomeLms(array $c)
    {
        $e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
        $h2 = 'margin:22px 0 6px;font-size:16px;line-height:22px;color:#0B4F9C;';
        $lbl = 'padding:0 16px 0 0;white-space:nowrap;color:#6B7280;';
        $login = self::SITE . '/learnerlogin';
        $cls = $e($c['class_id']);
        $mailto = 'mailto:enquiry@tertiaryinfotech.com?subject=' . rawurlencode('TIA LMS access - Class No ' . $c['class_id'])
            . '&body=' . rawurlencode("Name: \nEmail: \nClass No: " . $c['class_id']);
        $body = $this->_open()
            . '<p style="margin:0 0 14px;">Dear Learner,</p>'
            . '<p style="margin:0 0 18px;">You can access the course materials for <strong>' . $e($c['course']) . '</strong> from the Tertiary Infotech Academy LMS.</p>'
            . $this->_button('Sign in to TIA LMS', $login)
            . '<p style="margin:8px 0 22px;font-size:13px;color:#4B5563;">or go to <a href="' . $login . '" style="color:#0B4F9C;">' . $login . '</a></p>'
            . $this->_card('Your class', '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="font-size:14px;line-height:22px;">'
                . '<tr><td style="' . $lbl . 'vertical-align:top;">Course</td><td style="font-weight:bold;">' . $e($c['course']) . '</td></tr>'
                . '<tr><td style="' . $lbl . '">Course Code</td><td>' . $e($c['code']) . '</td></tr>'
                . '<tr><td style="' . $lbl . '">Class No</td><td style="font-weight:bold;">' . $cls . '</td></tr>'
                . '<tr><td style="' . $lbl . '">Date</td><td>' . $e($c['dates']) . '</td></tr></table>')
            . '<h2 style="margin:26px 0 6px;font-size:16px;line-height:22px;color:#0B4F9C;">1. Sign in with a one-time password (OTP)</h2>'
            . '<p style="margin:0;">Enter your registered email address on the LMS login page and request an OTP. Enter the OTP to sign in, then open your course to view and download the course materials. If the OTP does not arrive, please check your <strong>spam or junk folder</strong>.</p>'
            . '<h2 style="' . $h2 . '">2. Cannot sign in? Self-register</h2>'
            . '<p style="margin:0 0 8px;">If you cannot sign in, or your course does not appear after you sign in, self-register on the login page with the following information:</p>'
            . '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="font-size:14px;line-height:24px;margin:0 0 0 4px;">'
            . '<tr><td style="padding:0 14px 0 0;white-space:nowrap;color:#6B7280;">Name</td><td>Your full name</td></tr>'
            . '<tr><td style="padding:0 14px 0 0;white-space:nowrap;color:#6B7280;">Email</td><td>Your email address</td></tr>'
            . '<tr><td style="padding:0 14px 0 0;white-space:nowrap;color:#6B7280;">Class No</td><td><strong>' . $cls . '</strong></td></tr></table>'
            . '<h2 style="' . $h2 . '">3. Learn on the go with the mobile app</h2>'
            . '<p style="margin:0 0 12px;">You can also access your course materials from the <strong>TC LMS SG</strong> app. Sign in with the same email address.</p>'
            . '<table role="presentation" cellspacing="0" cellpadding="0" border="0"><tr>'
            . '<td style="padding:0 10px 0 0;"><a href="https://apps.apple.com/sg/app/tc-lms-sg-tertiary-courses/id6787036413"><img src="' . self::SITE . '/media/email/app-store-badge.png" width="120" height="40" alt="Download on the App Store" border="0" style="display:block;width:120px;height:40px;"></a></td>'
            . '<td><a href="https://play.google.com/store/apps/details?id=com.tertiaryinfotech.tertiarycoursesapp"><img src="' . self::SITE . '/media/email/google-play-badge.png" width="134" height="40" alt="Get it on Google Play" border="0" style="display:block;width:134px;height:40px;"></a></td>'
            . '</tr></table>'
            . '</td></tr><tr><td style="padding:22px 28px 26px;font-size:14px;line-height:22px;">'
            . $this->_notice('Still having trouble?', 'Email your <strong>name</strong> and <strong>email address</strong> to <a href="' . $e($mailto)
                . '" style="color:#0B4F9C;font-weight:bold;">enquiry@tertiaryinfotech.com</a>. Our support team will check and fix the issue for you.')
            . '<p style="margin:20px 0 0;">Best regards,<br>Tertiary Courses SG Team<br><span style="color:#6B7280;font-size:13px;">Tel: 61000613</span></p>'
            . $this->_close();
        return array('subject' => 'Welcome to TIA LMS - ' . $c['course'], 'html' => $body);
    }

    protected function _open()
    {
        return '<div style="margin:0;padding:0;background:#F3F5F8;font-family:Arial,Helvetica,sans-serif;color:#1F2937;">'
            . '<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="background:#F3F5F8;"><tr><td align="center" style="padding:24px 12px;">'
            . '<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="max-width:600px;background:#FFFFFF;border:1px solid #E3E8EF;border-radius:10px;">'
            . '<tr><td style="padding:28px 28px 6px;font-size:14px;line-height:22px;">';
    }

    protected function _close()
    {
        return '</td></tr></table></td></tr></table></div>';
    }

    protected function _card($title, $inner)
    {
        return '<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="background:#F7F9FC;border:1px solid #E3E8EF;border-radius:8px;">'
            . '<tr><td style="padding:14px 18px;font-size:14px;line-height:22px;">'
            . '<p style="margin:0 0 6px;font-size:12px;font-weight:bold;letter-spacing:.5px;color:#6B7280;text-transform:uppercase;">' . $title . '</p>'
            . $inner . '</td></tr></table>';
    }

    protected function _button($label, $url)
    {
        $u = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        return '<table role="presentation" cellspacing="0" cellpadding="0" border="0"><tr><td align="center" bgcolor="#0B4F9C" style="border-radius:6px;">'
            . '<a href="' . $u . '" style="display:inline-block;padding:12px 26px;font-size:15px;font-weight:bold;color:#FFFFFF;text-decoration:none;border-radius:6px;">' . $label . '</a>'
            . '</td></tr></table>';
    }

    protected function _notice($title, $html)
    {
        return '<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="background:#FFF8E6;border:1px solid #F5D98B;border-radius:8px;">'
            . '<tr><td style="padding:14px 18px;"><p style="margin:0 0 4px;font-weight:bold;">' . $title . '</p><p style="margin:0;">' . $html . '</p></td></tr></table>';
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

    /** Sent only from sales@tertiarycourses.com.sg (the site Gmail account); refuses any other sender. */
    protected function _send($to, $subject, $html, array $cc, array $bcc)
    {
        $gmail = Mage::helper('mmd_email/gmail');
        if (!$gmail->isConfigured()) {
            throw new Exception('Gmail sending is not configured.');
        }
        $config = $gmail->getConfig();
        if (strtolower($config['user']) !== self::FROM_EMAIL) {
            throw new Exception('The site Gmail account is ' . $config['user'] . ', not ' . self::FROM_EMAIL . '.');
        }
        $gmail->send($to, $subject, $html, self::FROM_NAME, $cc, '', $bcc);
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
