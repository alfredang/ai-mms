<?php
/**
 * Certificate of Achievement — generation (HTML → mPDF PDF), email delivery
 * (Gmail), attendance gating, and idempotent issuance.
 *
 * Visual replicates the LMS certificate: navy "CERTIFICATE / OF ACCOMPLISHMENT"
 * header, blue chevron geometry, left-aligned body, signature block, seal.
 *
 * Gate: a learner gets a certificate only for a COMPLETED class where their
 * OVERALL attendance is AT LEAST the threshold (attendanceThresholdPct(), default 60%, the same on SG, MY and GH —
 * user rule 2026-12-13) — present sessions / total sessions
 * of the run (each class day has an AM + PM session; see
 * MMD_Attendance_Helper_Data::sessionsForRun). No assessment data in MMS.
 * Malaysia (partner sign-off 21 Oct 2026; threshold 75% until 2026-12-13, now the shared threshold): a
 * "Certificate of Attendance" at the threshold OR MORE of total training TIME, exact (no rounding up): training minutes attended / the class's confirmed timetable minutes
 * (MMD_Attendance_Helper_Data::timetableForRun). A present session counts its full training minutes unless
 * actual minutes were recorded (late arrival / early departure). No certificate while the timetable is
 * unconfirmed, nor before the trainer confirms the final attendance (partner rule 22 Oct 2026).
 * See attendedMinutesForRun() / meetsAttendance() / confirmationForRun().
 */
class MMD_Certificate_Helper_Data extends Mage_Core_Helper_Abstract
{
    const ENABLED_CONFIG_PATH = 'mmd/certificate/auto_enabled';
    /** Overall attendance a learner must REACH for a certificate (percent), on every site (user rule 2026-12-13:
     *  60% on SG, MY and GH; Malaysia measures training minutes, the others sessions). Admin-editable on the
     *  class Certificate page; config.xml default 60 (user rule 16 Nov 2026, was a fixed 70%). */
    const THRESHOLD_CONFIG_PATH = 'mmd/certificate/attendance_threshold_pct';
    const ATTENDANCE_THRESHOLD_DEFAULT_PCT = 60;
    const LOG_FILE            = 'certificates.log';
    const SIGNER_NAME         = 'Dr. Alfred Ang';
    /** Every site's certificate (SG, and MY + GH, which Singapore issues) is signed Dr. Alfred Ang, Principal,
     *  Tertiary Infotech Academy (user rule 2026-12-11; was Managing Director, and "Tertiary Infotech Sdn. Bhd." on Malaysia). */
    const SIGNER_TITLE        = 'Principal';
    const SIGNER_ORG          = 'Tertiary Infotech Academy';

    public function allowedRoles()
    {
        return array('trainer', 'training_provider', 'admin', 'developer');
    }
    public function isAllowed()
    {
        return Mage::helper('mmd_rolemanager')->isRoleAllowed($this->allowedRoles());
    }
    public function isAutoEnabled()
    {
        return Mage::getStoreConfigFlag(self::ENABLED_CONFIG_PATH);
    }
    /** Percent of attendance a learner must reach (every site). */
    public function attendanceThresholdPct()
    {
        $v = Mage::getStoreConfig(self::THRESHOLD_CONFIG_PATH);
        $v = ($v === null || $v === '') ? self::ATTENDANCE_THRESHOLD_DEFAULT_PCT : (int) $v;
        return max(1, min(100, $v));
    }
    /** Admin / training provider / developer may change the threshold and the auto-send flag. */
    public function canChangeSettings()
    {
        return Mage::helper('mmd_rolemanager')->isRoleAllowed(array('admin', 'training_provider', 'developer'));
    }
    /** A trainer only reaches classes assigned to them; staff reach every class (same rule as MMD_PracticeExam). */
    public function canAccessRun(array $run)
    {
        $rm = Mage::helper('mmd_rolemanager');
        if ($rm->isRoleAllowed(array('developer', 'admin', 'training_provider', 'franchise_admin'))) return true;
        if (!$rm->isRoleAllowed(array('trainer'))) return false;
        // A class with no trainer assigned yet is open to any trainer, as the class page itself is.
        if ((int) $run['trainer_user_id'] <= 0 && (int) $run['trainer_option_id'] <= 0) return true;
        // Same match as the E-Attendance page: account, courses_trainers email, or full name.
        return Mage::helper('mmd_attendance')->isRunTrainer((int) $run['run_id']);
    }

    // ------------------------------------------------------------------ //
    // Gating
    // ------------------------------------------------------------------ //

    /**
     * Completed runs (end_date <= today — the 18:30 sweep fires AFTER the last
     * session of the final day, so a class counts as completed the same
     * evening) within $daysBack that have at least one present learner who has
     * not yet been issued a certificate. The per-learner attendance threshold
     * is applied afterwards by getEligibleLearners().
     */
    public function getEligibleRuns($daysBack = 7)
    {
        $res  = Mage::getSingleton('core/resource');
        $read = $res->getConnection('core_read');
        $runs = $res->getTableName('course_runs');
        $att  = $res->getTableName('mmd_course_run_attendance');
        $cert = $res->getTableName('mmd_course_run_certificate');

        if ($this->_isMalaysia()) {
            // Malaysia: classes whose trainer confirmation was recorded in the window — a confirmation recorded days
            // after the class ended still gets its certificates sent. getEligibleLearners() applies the threshold.
            $conf = $res->getTableName(self::CONFIRM_TABLE);
            return $read->fetchCol(
                "SELECT c.run_id FROM `$conf` c
                   JOIN (SELECT run_id, MAX(confirmation_id) AS id FROM `$conf` GROUP BY run_id) l ON l.id = c.confirmation_id
                  WHERE c.status = 'confirmed' AND c.recorded_at >= ?",
                array(gmdate('Y-m-d H:i:s', strtotime('-' . (int)$daysBack . ' days')))
            );
        }

        $today  = Mage::getModel('core/date')->date('Y-m-d');
        $cutoff = date('Y-m-d', strtotime('-' . (int)$daysBack . ' days'));

        $eligible = $read->fetchCol(
            "SELECT DISTINCT cr.run_id
               FROM `$runs` cr
               JOIN `$att` a ON a.run_id = cr.run_id AND a.is_present = 1
              WHERE cr.course_end_date IS NOT NULL
                AND cr.course_end_date <= ?
                AND cr.course_end_date >= ?
                AND EXISTS (
                    SELECT 1 FROM `$att` a2
                     WHERE a2.run_id = cr.run_id AND a2.is_present = 1
                       AND NOT EXISTS (
                           SELECT 1 FROM `$cert` c
                            WHERE c.run_id = a2.run_id
                              AND LOWER(c.learner_email) = LOWER(a2.learner_email)
                              AND c.status IN ('issued','sent')
                       )
                )",
            array($today, $cutoff)
        );
        return array_values(array_filter($eligible, function($runId){return Mage::helper('mmd_rolemanager/handover')->isActive($runId);}));
    }

    /**
     * Learners for a run whose OVERALL attendance exceeds the threshold
     * (distinct present sessions / total sessions of the run) and who do NOT
     * already have an issued/sent cert.
     *
     * @param int        $runId
     * @param array|null $run   optional pre-loaded run row (loadRun shape) —
     *                          avoids a second lookup from the cron sweep
     */
    public function getEligibleLearners($runId, $run = null)
    {
        if (!Mage::helper('mmd_rolemanager/handover')->isActive($runId)) return array();
        $res  = Mage::getSingleton('core/resource');
        $read = $res->getConnection('core_read');
        $att  = $res->getTableName('mmd_course_run_attendance');
        $cert = $res->getTableName('mmd_course_run_certificate');

        if ($run === null) {
            $run = $this->loadRun($runId);
        }
        if (!$run) {
            return array();
        }
        $totalSessions = max(1, count(Mage::helper('mmd_attendance')->sessionsForRun($run)));
        $myAtt = null;
        if ($this->_isMalaysia()) {
            // Malaysia: by training minutes; nothing is issued until the timetable is confirmed.
            $myAtt = $this->attendedMinutesForRun($run);
            if (!$myAtt['confirmed']) {
                Mage::log('run ' . (int)$runId . ': class timetable not confirmed - certificates on hold', null, self::LOG_FILE);
                return array();
            }
            // ...and nothing until the trainer has confirmed the final attendance.
            $conf = $this->confirmationForRun($runId);
            if ($conf['status'] !== 'confirmed') {
                Mage::log('run ' . (int)$runId . ': ' . $this->confirmationHoldMessage($conf), null, self::LOG_FILE);
                return array();
            }
            $below = array_flip(array_map('strtolower', array_column($conf['below'], 'email')));
        }

        // Attendance is per session (one row per run+learner+session_key), so
        // collapse to one row per learner and count their present sessions.
        $rows = $read->fetchAll(
            "SELECT a.learner_email, MAX(a.learner_name) AS learner_name, MAX(a.customer_id) AS customer_id,
                    COUNT(DISTINCT CASE WHEN a.is_present = 1 THEN a.session_key END) AS present_sessions
               FROM `$att` a
              WHERE a.run_id = ?
                AND NOT EXISTS (
                    SELECT 1 FROM `$cert` c
                     WHERE c.run_id = a.run_id
                       AND LOWER(c.learner_email) = LOWER(a.learner_email)
                       AND c.status IN ('issued','sent')
                )
              GROUP BY a.learner_email
             HAVING present_sessions > 0",
            array((int)$runId)
        );

        $eligible = array();
        foreach ($rows as $row) {
            if (Mage::helper('mmd_rolemanager/handover')->isManaged($runId)
                && !$read->fetchOne('SELECT enrolment_id FROM ' . $res->getTableName('course_run_enrolments') . ' WHERE run_id=? AND LOWER(learner_email)=?',array((int)$runId,strtolower($row['learner_email'])))) continue;
            $ok = $myAtt !== null
                ? $this->meetsAttendance($this->_minutesOf($myAtt, $row['learner_email']), $myAtt['total_minutes'])
                    && !isset($below[strtolower($row['learner_email'])])
                : $this->meetsAttendance((int)$row['present_sessions'], $totalSessions);
            if ($ok) {
                unset($row['present_sessions']);
                $eligible[] = $row;
            }
        }
        return $eligible;
    }

    /**
     * Full class roster with per-learner attendance + certificate status —
     * drives the trainer's Certificate of Achievement panel. Roster =
     * course_run_enrolments, else the order history (WSQ classes have no
     * materialised enrolments), plus attendance-only walk-ins. No threshold filter
     * here — the trainer sees everyone and decides who to send to manually.
     *
     * @return array { total_sessions, learners: [ { learner_email,
     *                 learner_name, learner_phone, customer_id, present_sessions,
     *                 attendance_pct, cert_status, cert_no, sent_at } ] }
     */
    public function getClassCertRoster(array $run)
    {
        $res      = Mage::getSingleton('core/resource');
        $read     = $res->getConnection('core_read');
        $att      = $res->getTableName('mmd_course_run_attendance');
        $cert     = $res->getTableName('mmd_course_run_certificate');
        $enrolTbl = $res->getTableName('course_run_enrolments');
        $runId    = (int)$run['run_id'];

        $attHelper = Mage::helper('mmd_attendance');
        $total     = max(1, count($attHelper->sessionsForRun($run)));

        $enrol = $read->fetchAll(
            "SELECT learner_name, learner_email FROM `$enrolTbl` WHERE run_id = ? ORDER BY learner_name",
            array($runId)
        );
        if (empty($enrol)) {
            $enrol = $attHelper->orderRosterForRun($run);
        }

        $attBy = array();
        foreach ($read->fetchAll(
            "SELECT LOWER(learner_email) AS e, MAX(learner_name) AS n, MAX(customer_id) AS cid,
                    COUNT(DISTINCT CASE WHEN is_present = 1 THEN session_key END) AS p
               FROM `$att` WHERE run_id = ? GROUP BY LOWER(learner_email)",
            array($runId)
        ) as $r) {
            $attBy[$r['e']] = $r;
        }

        $certBy = array();
        foreach ($read->fetchAll(
            "SELECT LOWER(learner_email) AS e, status, cert_no, sent_at FROM `$cert` WHERE run_id = ?",
            array($runId)
        ) as $r) {
            $certBy[$r['e']] = $r;
        }

        $myAtt = $this->_isMalaysia() ? $this->attendedMinutesForRun($run) : null;

        $emails = array();
        foreach ($enrol as $l) $emails[] = (string) $l['learner_email'];
        $phones = $this->phonesForRun($run, array_merge($emails, array_keys($attBy)));

        $out = array(); $seen = array();
        foreach ($enrol as $l) {
            $email = strtolower(trim((string)$l['learner_email']));
            if ($email === '' || isset($seen[$email])) continue;
            $seen[$email] = true;
            $out[] = $this->_rosterRow($email, trim((string)$l['learner_name']), $attBy, $certBy, $total, $myAtt)
                + array('learner_phone' => isset($phones[$email]) ? $phones[$email] : '');
        }
        foreach ($attBy as $email => $a) { // attendance rows not in the roster (walk-ins)
            if (isset($seen[$email])) continue;
            $seen[$email] = true;
            $out[] = $this->_rosterRow($email, (string)$a['n'], $attBy, $certBy, $total, $myAtt)
                + array('learner_phone' => isset($phones[$email]) ? $phones[$email] : '');
        }
        return array('total_sessions' => $total, 'learners' => $out,
            // Malaysia: minutes-based attendance from the confirmed class timetable.
            'timetable_confirmed' => $myAtt ? $myAtt['confirmed'] : null,
            'total_minutes'       => $myAtt ? $myAtt['total_minutes'] : null,
            // Malaysia: the trainer's final attendance confirmation (null elsewhere).
            'confirmation'        => $myAtt ? $this->confirmationForRun($runId) : null);
    }

    /**
     * Contact number per learner (lower-case email => phone): the class enrolment's phone (QR check-in, 1938),
     * else the billing telephone of the learner's latest order — this course's order first, then any order.
     */
    public function phonesForRun(array $run, array $emails)
    {
        $emails = array_values(array_unique(array_filter(array_map(function ($e) { return strtolower(trim((string) $e)); }, $emails))));
        if (!$emails) return array();
        $res  = Mage::getSingleton('core/resource');
        $read = $res->getConnection('core_read');
        $out  = array();
        foreach ($read->fetchAll(
            "SELECT LOWER(learner_email) AS e, learner_phone AS p FROM `" . $res->getTableName('course_run_enrolments') . "`
              WHERE run_id = ? AND learner_phone IS NOT NULL AND learner_phone <> ''",
            array((int) $run['run_id'])
        ) as $r) {
            $out[$r['e']] = trim((string) $r['p']);
        }
        $missing = array_values(array_diff($emails, array_keys($out)));
        if (!$missing) return $out;
        $oTbl = $res->getTableName('sales/order');
        $rows = $read->fetchAll(
            "SELECT LOWER(o.customer_email) AS e, a.telephone AS p,
                    EXISTS (SELECT 1 FROM `" . $res->getTableName('sales/order_item') . "` oi
                             WHERE oi.order_id = o.entity_id AND oi.product_id = ?) AS same_course
               FROM `$oTbl` o
               JOIN `" . $res->getTableName('sales/order_address') . "` a
                 ON a.parent_id = o.entity_id AND a.address_type = 'billing'
              WHERE LOWER(o.customer_email) IN (" . implode(',', array_fill(0, count($missing), '?')) . ")
                AND a.telephone IS NOT NULL AND TRIM(a.telephone) <> ''
              ORDER BY same_course DESC, o.entity_id DESC",
            array_merge(array((int) $run['product_id']), $missing)
        );
        foreach ($rows as $r) {
            if (!isset($out[$r['e']])) $out[$r['e']] = trim((string) $r['p']);
        }
        return $out;
    }

    const CHECKLIST_TABLE = 'mmd_course_run_cert_checklist';

    /** Learners the trainer ticked as "feedback completed" for a class: [lower-case email => true]. */
    public function feedbackDoneForRun($runId)
    {
        $res = Mage::getSingleton('core/resource');
        $out = array();
        foreach ($res->getConnection('core_read')->fetchCol(
            'SELECT LOWER(learner_email) FROM `' . $res->getTableName(self::CHECKLIST_TABLE) . '` WHERE run_id = ? AND feedback_done = 1',
            array((int) $runId)
        ) as $e) {
            $out[$e] = true;
        }
        return $out;
    }

    /**
     * Learners whose feedback form is in for a class: [lower-case email => true]. The web form and the learner app
     * record the email (mmd_mobile_feedback); a response without one is matched on the name typed on the form.
     *
     * @param array $learners getClassCertRoster()['learners']
     */
    public function feedbackSubmittedForRun($runId, array $learners)
    {
        $res = Mage::getSingleton('core/resource');
        $out = array();
        foreach ($res->getConnection('core_read')->fetchCol(
            'SELECT LOWER(learner_email) FROM `' . $res->getTableName('mmd_mobile_feedback') . '` WHERE run_id = ? AND review_id IS NOT NULL',
            array((int) $runId)
        ) as $e) {
            $out[$e] = true;
        }
        $norm = function ($name) { return trim(preg_replace('/\s+/u', ' ', mb_strtolower((string) $name, 'UTF-8'))); };
        $names = array();
        foreach (Mage::helper('mmd_feedbackform')->responsesForRun((int) $runId) as $r) {
            $names[$norm($r['nickname'])] = true;
        }
        unset($names['']);
        foreach ($learners as $l) {
            if (isset($names[$norm($l['learner_name'])])) $out[strtolower($l['learner_email'])] = true;
        }
        return $out;
    }

    public function setFeedbackDone($runId, $email, $done, $adminId)
    {
        $res = Mage::getSingleton('core/resource');
        $res->getConnection('core_write')->insertOnDuplicate(
            $res->getTableName(self::CHECKLIST_TABLE),
            array('run_id' => (int) $runId, 'learner_email' => strtolower(trim((string) $email)), 'feedback_done' => $done ? 1 : 0,
                  'updated_by_admin_id' => $adminId ?: null, 'updated_at' => Varien_Date::now()),
            array('feedback_done', 'updated_by_admin_id', 'updated_at')
        );
    }

    // ------------------------------------------------------------------ //
    // Malaysia: final attendance confirmation by the trainer (partner rule, 22 Oct 2026)
    // ------------------------------------------------------------------ //

    const CONFIRM_TABLE = 'mmd_course_run_cert_confirmation';

    /**
     * The class's current confirmation state = its latest row: 'confirmed' (certificates may be issued to learners
     * at the threshold or more who are not on the trainer's below-threshold list), 'reopened' (attendance changed afterwards — record
     * it again), 'excluded' (no certificates for this class) or 'none'. Null on other sites.
     *
     * @return array|null { status, trainer_name, below: [{email,name,pct}], note, recorded_by, recorded_at }
     */
    public function confirmationForRun($runId)
    {
        if (!$this->_isMalaysia()) {
            return null;
        }
        $res = Mage::getSingleton('core/resource');
        $row = $res->getConnection('core_read')->fetchRow(
            "SELECT c.status, c.trainer_name, c.below_list, c.note, c.recorded_at,
                    TRIM(CONCAT(COALESCE(u.firstname, ''), ' ', COALESCE(u.lastname, ''))) AS recorded_by
               FROM `" . $res->getTableName(self::CONFIRM_TABLE) . "` c
               LEFT JOIN `" . $res->getTableName('admin_user') . "` u ON u.user_id = c.recorded_by_admin_id
              WHERE c.run_id = ? ORDER BY c.confirmation_id DESC LIMIT 1",
            array((int)$runId)
        );
        if (!$row) {
            return array('status' => 'none', 'trainer_name' => '', 'below' => array(), 'note' => '', 'recorded_by' => '', 'recorded_at' => '');
        }
        $row['below'] = json_decode((string)$row['below_list'], true) ?: array();
        unset($row['below_list']);
        return $row;
    }

    /** Why a Malaysia class's certificates are on hold, for admin messages and the log. */
    public function confirmationHoldMessage(array $conf)
    {
        if ($conf['status'] === 'excluded') {
            return 'This class is excluded from certificates' . ($conf['note'] !== '' ? ': ' . rtrim($conf['note'], '.') : '') . '.';
        }
        if ($conf['status'] === 'reopened') {
            return 'Attendance changed after it was confirmed as final. The trainer must confirm the final attendance again on the E-Attendance page before certificates are sent.';
        }
        return 'Certificates are sent once the trainer confirms the final attendance on the E-Attendance page.';
    }

    /**
     * The trainer confirms a finished class's attendance as final (partner rule, 22 Oct 2026); certificates are then
     * sent automatically to learners with at least the threshold of the training time (sendAfterConfirmation). The list of
     * learners below the threshold at this moment is kept with the confirmation. Corrections afterwards are logged with their
     * reason and reopen the confirmation — there is no bypass.
     */
    public function recordTrainerConfirmation(array $run, $adminId)
    {
        $runId = (int)$run['run_id'];
        $cur   = $this->confirmationForRun($runId);
        if ($cur === null) throw new Exception('Final attendance confirmation is only used on the Malaysia site.');
        if ($cur['status'] === 'excluded') throw new Exception($this->confirmationHoldMessage($cur));
        if ($cur['status'] === 'confirmed') throw new Exception('The final attendance of this class is already confirmed.');
        $today = Mage::getModel('core/date')->date('Y-m-d');
        if (empty($run['course_end_date']) || $run['course_end_date'] > $today) {
            throw new Exception('The final attendance can be confirmed once the class has ended (last day '
                . date('j M Y', strtotime($run['course_end_date'])) . ').');
        }
        $user = $adminId ? Mage::getModel('admin/user')->load($adminId) : null;
        $trainerName = $user && $user->getId() ? trim($user->getFirstname() . ' ' . $user->getLastname()) : '';
        $roster = $this->getClassCertRoster($run);
        if (!$roster['timetable_confirmed']) {
            throw new Exception('The class timetable is not set. Enter it on the E-Attendance page first.');
        }
        $below = array();
        foreach ($roster['learners'] as $l) {
            if (empty($l['meets_attendance'])) {
                $below[] = array('email' => $l['learner_email'], 'name' => $l['learner_name'], 'pct' => (int)$l['attendance_pct']);
            }
        }
        Mage::getSingleton('core/resource')->getConnection('core_write')->insert(
            Mage::getSingleton('core/resource')->getTableName(self::CONFIRM_TABLE),
            array('run_id' => $runId, 'class_id' => isset($run['class_id']) ? $run['class_id'] : null, 'status' => 'confirmed',
                  'trainer_name' => $trainerName !== '' ? mb_substr($trainerName, 0, 255) : null, 'below_list' => json_encode($below),
                  'recorded_by_admin_id' => $adminId ?: null, 'recorded_at' => Varien_Date::now())
        );
        return $this->confirmationForRun($runId);
    }

    /**
     * Right after the trainer confirms the final attendance: send the certificates of the qualifying learners
     * (at least the threshold, not yet issued) when automatic sending is on. The 6:30 pm sweep picks up anything missed.
     *
     * @return array { auto: bool, sent: int, errors: int }
     */
    public function sendAfterConfirmation(array $run, $adminId)
    {
        if (!$this->isAutoEnabled()) {
            return array('auto' => false, 'sent' => 0, 'errors' => 0);
        }
        $sent = 0; $errors = 0;
        foreach ($this->getEligibleLearners((int)$run['run_id'], $run) as $l) {
            try {
                $r = $this->issueAndSend($run, $l, $adminId);
                if ($r['status'] === 'sent') $sent++; elseif ($r['status'] === 'error') $errors++;
            } catch (Exception $e) {
                $errors++;
                Mage::log('send after confirmation, run ' . (int)$run['run_id'] . ': ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            }
        }
        return array('auto' => true, 'sent' => $sent, 'errors' => $errors);
    }

    /** Attendance changed after a confirmation: it no longer holds and must be recorded again. */
    public function reopenConfirmation($runId, $classId, $adminId, $note)
    {
        $cur = $this->confirmationForRun($runId);
        if (!$cur || $cur['status'] !== 'confirmed') return false;
        Mage::getSingleton('core/resource')->getConnection('core_write')->insert(
            Mage::getSingleton('core/resource')->getTableName(self::CONFIRM_TABLE),
            array('run_id' => (int)$runId, 'class_id' => $classId ?: null, 'status' => 'reopened', 'note' => mb_substr($note, 0, 500),
                  'recorded_by_admin_id' => $adminId ?: null, 'recorded_at' => Varien_Date::now())
        );
        return true;
    }

    protected function _rosterRow($email, $name, array $attBy, array $certBy, $total, $myAtt = null)
    {
        $a = isset($attBy[$email]) ? $attBy[$email] : null;
        $c = isset($certBy[$email]) ? $certBy[$email] : null;
        $present = $a ? (int)$a['p'] : 0;
        $row = array(
            'learner_email'    => $email,
            'learner_name'     => $name !== '' ? $name : ($a ? (string)$a['n'] : ''),
            'customer_id'      => ($a && !empty($a['cid'])) ? (int)$a['cid'] : null,
            'present_sessions' => $present,
            'attendance_pct'   => (int)round($present * 100 / $total),
            'meets_attendance' => $this->meetsAttendance($present, $total),
            'cert_status'      => $c ? (string)$c['status'] : '',
            'cert_no'          => $c ? (string)$c['cert_no'] : '',
            'sent_at'          => $c ? (string)$c['sent_at'] : '',
        );
        if ($myAtt !== null) {
            $mins = $this->_minutesOf($myAtt, $email);
            $tot  = (int)$myAtt['total_minutes'];
            $row['minutes_attended'] = $mins;
            // Rounded DOWN so a learner just under the threshold never shows it.
            $row['attendance_pct']   = ($myAtt['confirmed'] && $tot > 0) ? intdiv($mins * 100, $tot) : 0;
            $row['meets_attendance'] = $myAtt['confirmed'] && $this->meetsAttendance($mins, $tot);
        }
        return $row;
    }

    /**
     * Malaysia: training minutes attended per learner, from the class's confirmed timetable. A present
     * session counts its full training minutes, or the actual minutes recorded for a late arrival /
     * early departure (never more than the session). Sessions outside the timetable don't count.
     *
     * @return array { confirmed: bool, total_minutes: int|null, minutes: [lower-case email => int] }
     */
    public function attendedMinutesForRun(array $run)
    {
        $tt  = Mage::helper('mmd_attendance')->timetableForRun($run);
        $len = array();
        foreach ($tt['sessions'] as $s) {
            $len[$s['key']] = (int)$s['training_minutes'];
        }
        $res  = Mage::getSingleton('core/resource');
        $mins = array();
        foreach ($res->getConnection('core_read')->fetchAll(
            "SELECT LOWER(learner_email) AS e, session_key, minutes_attended
               FROM `" . $res->getTableName('mmd_course_run_attendance') . "`
              WHERE run_id = ? AND is_present = 1",
            array((int)$run['run_id'])
        ) as $r) {
            if (!isset($len[$r['session_key']])) continue;
            $m = $r['minutes_attended'] === null ? $len[$r['session_key']] : min((int)$r['minutes_attended'], $len[$r['session_key']]);
            $mins[$r['e']] = (isset($mins[$r['e']]) ? $mins[$r['e']] : 0) + $m;
        }
        return array('confirmed' => (bool)$tt['confirmed'], 'total_minutes' => $tt['total_minutes'], 'minutes' => $mins);
    }

    protected function _minutesOf(array $myAtt, $email)
    {
        $e = strtolower(trim((string)$email));
        return isset($myAtt['minutes'][$e]) ? (int)$myAtt['minutes'][$e] : 0;
    }

    public function loadRun($runId)
    {
        $res  = Mage::getSingleton('core/resource');
        $read = $res->getConnection('core_read');
        $runs = $res->getTableName('course_runs');
        $pV   = $res->getTableName('catalog_product_entity_varchar');
        $optV = $res->getTableName('eav_attribute_option_value');
        $eA   = $res->getTableName('eav_attribute');
        $eT   = $res->getTableName('eav_entity_type');
        $auTbl= $res->getTableName('admin_user');
        $nameAttrId = (int)$read->fetchOne(
            "SELECT a.attribute_id FROM `$eA` a JOIN `$eT` t ON t.entity_type_id=a.entity_type_id
              WHERE t.entity_type_code='catalog_product' AND a.attribute_code='name'"
        );
        return $read->fetchRow(
            "SELECT cr.run_id, cr.class_id, cr.course_sku, cr.product_id,
                    cr.course_start_date, cr.course_end_date, cr.trainer_option_id, cr.trainer_user_id,
                    COALESCE(pn.value, cr.course_sku) AS course_title,
                    -- Phase 2: account-confirmed trainer wins, EAV is the fallback.
                    COALESCE(
                        NULLIF(TRIM(CONCAT(COALESCE(au.firstname,''),' ',COALESCE(au.lastname,''))), ''),
                        tov.value, ''
                    ) AS trainer_name
               FROM `$runs` cr
               LEFT JOIN `$pV` pn ON pn.entity_id=cr.product_id AND pn.store_id=0 AND pn.attribute_id=$nameAttrId
               LEFT JOIN `$auTbl` au ON au.user_id=cr.trainer_user_id
               LEFT JOIN `$optV` tov ON tov.option_id=cr.trainer_option_id AND tov.store_id=0
              WHERE cr.run_id = ?",
            array((int)$runId)
        ) ?: null;
    }

    // ------------------------------------------------------------------ //
    // Issue + send (idempotent)
    // ------------------------------------------------------------------ //

    /**
     * Issue (generate PDF + email) one certificate. Idempotent: an atomic
     * INSERT on the unique (run_id, learner_email) key claims the slot; if a
     * 'sent' cert already exists it returns 'skipped' — UNLESS $force is set,
     * in which case it re-renders and OVERWRITES the stored PDF in place at the
     * same token (LMS "Create Certificate" overwrite semantics; no versioning).
     *
     * @return array { status: 'sent'|'skipped'|'error', message }
     */
    public function issueAndSend(array $run, array $learner, $adminId = null, $force = false)
    {
        $t0 = microtime(true);
        try {
            $r = $this->_issueAndSend($run, $learner, $adminId, $force);
        } catch (Throwable $e) {
            $this->_execution($run, $learner, $adminId, $t0, array('status' => 'error', 'message' => $e->getMessage()));
            throw $e;
        }
        if ($r['status'] !== 'skipped') $this->_execution($run, $learner, $adminId, $t0, $r);
        return $r;
    }

    /** Execution log (Agentic Workflows → Certificate → Execution). */
    private function _execution(array $run, array $learner, $adminId, $t0, array $r)
    {
        $email = (string) $learner['learner_email'];
        MMD_WorkflowGuides_Model_Execution::log('certificate', array(
            'ref'     => 'cert:' . (int) $run['run_id'] . ':' . md5(strtolower(trim($email))),
            'subject' => ($learner['learner_name'] ?: $email) . ' · ' . $run['class_id'] . ' ' . $run['course_title'],
            'trigger' => !empty($learner['trigger']) ? $learner['trigger'] : ($adminId ? 'Staff' : 'Scheduled job (daily 18:30)'), 'started' => $t0, 'run_id' => (int) $run['run_id'], 'attempt' => true,
        ), array(
            'ended'    => array('ok', 'Class ' . $run['class_id'] . ', ' . $this->formatDates($run['course_start_date'], $run['course_end_date'])),
            'eligible' => array('ok', $adminId ? 'Issued by staff' : 'Attendance reaches the minimum'),
            'send'     => array($r['status'] === 'sent' ? 'ok' : 'error', $r['message']),
        ));
    }

    protected function _issueAndSend(array $run, array $learner, $adminId = null, $force = false)
    {
        $res   = Mage::getSingleton('core/resource');
        $write = $res->getConnection('core_write');
        $read  = $res->getConnection('core_read');
        $tbl   = $res->getTableName('mmd_course_run_certificate');

        if (!$this->isNonWsqRun($run)) {
            return array('status' => 'skipped', 'message' => 'Certificates for WSQ and funded courses are issued by ai-lms-tms.');
        }
        $email = trim((string)$learner['learner_email']);
        $name  = trim((string)($learner['learner_name'] ?: $email));
        if ($email === '') {
            return array('status' => 'error', 'message' => 'Learner has no email.');
        }

        // Atomic claim. If a row already exists for (run_id, email) with a
        // non-error status, INSERT IGNORE leaves it and we skip.
        $token  = bin2hex(random_bytes(24));
        $certNo = $run['class_id'] . '-' . str_pad((string)((int)$read->fetchOne(
            "SELECT COUNT(*)+1 FROM `$tbl` WHERE run_id = ?", array((int)$run['run_id'])
        )), 4, '0', STR_PAD_LEFT);

        $write->query(
            "INSERT IGNORE INTO `$tbl`
                (run_id, class_id, course_sku, course_title, trainer_name, start_date, end_date,
                 learner_email, learner_name, customer_id, cert_no, token, status, issued_by_admin_id)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?, 'issued', ?)",
            array(
                (int)$run['run_id'], $run['class_id'] ?: null, $run['course_sku'] ?: null,
                $run['course_title'] ?: null, $run['trainer_name'] ?: null,
                $run['course_start_date'] ?: null, $run['course_end_date'] ?: null,
                $email, $name, !empty($learner['customer_id']) ? (int)$learner['customer_id'] : null,
                $certNo, $token, $adminId ? (int)$adminId : null
            )
        );

        $row = $read->fetchRow(
            "SELECT * FROM `$tbl` WHERE run_id = ? AND LOWER(learner_email) = ?",
            array((int)$run['run_id'], strtolower($email))
        );
        if (!$row) {
            return array('status' => 'error', 'message' => 'Failed to claim certificate row.');
        }
        if ($row['status'] === 'sent' && !$force) {
            return array('status' => 'skipped', 'message' => 'Already sent.');
        }

        try {
            $dates = $this->formatDates($run['course_start_date'], $run['course_end_date']);
            $pdf   = $this->renderPdf($this->buildCertHtml($name, $run['course_title'], $dates));
            $this->_emailCertificate($email, $name, $run, $row['token'], $pdf);

            // Store the rendered bytes as the source of truth — downloads serve
            // this verbatim. On a forced re-issue this OVERWRITES in place
            // (same row, same token), matching LMS overwrite semantics.
            $write->update($tbl,
                array(
                    'status'        => 'sent',
                    'sent_at'       => now(),
                    'error_message' => null,
                    'pdf_blob'      => $pdf,
                    'source'        => 'mpdf',
                ),
                array('certificate_id = ?' => (int)$row['certificate_id'])
            );
            Mage::log(($force ? 'Certificate re-issued (overwrite) to ' : 'Certificate sent to ') . $email . ' for run ' . $run['run_id'], Zend_Log::INFO, self::LOG_FILE);
            return array('status' => 'sent', 'message' => ($force ? 'Certificate re-issued to ' : 'Certificate sent to ') . $email);
        } catch (Exception $e) {
            $write->update($tbl,
                array('status' => 'error', 'error_message' => substr($e->getMessage(), 0, 500)),
                array('certificate_id = ?' => (int)$row['certificate_id'])
            );
            Mage::log('Certificate error for ' . $email . ': ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            return array('status' => 'error', 'message' => $e->getMessage());
        }
    }

    // ------------------------------------------------------------------ //
    // PDF rendering
    // ------------------------------------------------------------------ //

    public function renderPdf($html)
    {
        if (!class_exists('\\Mpdf\\Mpdf')) {
            // Composer autoloader is normally registered by Mage bootstrap; ensure it.
            $autoload = Mage::getBaseDir() . '/vendor/autoload.php';
            if (is_file($autoload)) require_once $autoload;
        }
        if (!class_exists('\\Mpdf\\Mpdf')) {
            throw new Exception('mPDF is not available.');
        }
        $tmp = Mage::getBaseDir('var') . DS . 'tmp' . DS . 'mpdf';
        if (!is_dir($tmp)) @mkdir($tmp, 0777, true);

        $mpdf = new \Mpdf\Mpdf(array(
            'mode'        => 'utf-8',
            'format'      => 'A4',
            'orientation' => 'P',
            'margin_left' => 0, 'margin_right' => 0, 'margin_top' => 0,
            'margin_bottom' => 0, 'margin_header' => 0, 'margin_footer' => 0,
            'tempDir'     => $tmp,
        ));
        $mpdf->WriteHTML($html);
        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    public function formatDates($start, $end)
    {
        $fmt = function($d) { return $d ? date('d M Y', strtotime($d)) : ''; };
        $s = $fmt($start); $e = $fmt($end);
        if ($s === '' && $e === '') return 'N/A';
        if ($e === '' || $e === $s) return $s ?: $e;
        return $s . ' - ' . $e;
    }

    /**
     * Certificate HTML, replicating the LMS Slides design for mPDF.
     */
    public function buildCertHtml($name, $course, $dates)
    {
        $esc  = function($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
        $name = $esc($name); $course = $esc($course); $dates = $esc($dates);
        $sigImg = Mage::getModuleDir('', 'MMD_Certificate') . DS . 'assets' . DS . 'signature.png';

        // Chevron decoration as inline SVG (top-right + bottom-right corners).
        // mPDF honours position:fixed on DIRECT body children placed at explicit
        // page coordinates — nested position:absolute is unreliable, so every
        // element below is a fixed-position direct child of <body>.
        $chevTop = '<svg width="230" height="300" viewBox="0 0 230 300" xmlns="http://www.w3.org/2000/svg">'
            . '<polygon points="40,0 230,0 230,300 150,150" fill="#1e3a8a"/>'
            . '<polygon points="0,0 110,0 230,235 230,300 120,300" fill="#3b82f6"/>'
            . '<polygon points="70,0 150,0 230,150 230,250" fill="#2563eb"/>'
            . '<polygon points="120,30 230,200 230,300 150,160" fill="#22d3ee" opacity="0.85"/>'
            . '<polygon points="20,0 70,0 200,250 150,250" fill="#1e40af" opacity="0.45"/>'
            . '</svg>';
        $chevBot = '<svg width="250" height="150" viewBox="0 0 250 150" xmlns="http://www.w3.org/2000/svg">'
            . '<polygon points="90,150 0,150 100,20 190,20" fill="#1e3a8a"/>'
            . '<polygon points="40,150 0,150 80,40 120,40" fill="#3b82f6"/>'
            . '<polygon points="150,150 230,40 250,80 190,150" fill="#22d3ee" opacity="0.8"/>'
            . '</svg>';

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>
        @page { margin: 0; }
        body { font-family: sans-serif; color: #1f2937; }
        .fx { position: fixed; }
        .chev-top { position: fixed; top: 0mm; left: 145mm; }
        .chev-bot { position: fixed; top: 247mm; left: 145mm; }
        .h1 { position: fixed; top: 52mm; left: 24mm; width: 150mm; font-size: 50px; font-weight: 800; color: #1e3a8a; letter-spacing: 1px; }
        .h2 { position: fixed; top: 70mm; left: 25mm; width: 150mm; font-size: 21px; font-weight: 600; color: #475569; letter-spacing: 7px; }
        .lead { position: fixed; top: 100mm; left: 24mm; width: 150mm; font-size: 15px; color: #475569; }
        .name { position: fixed; top: 107mm; left: 24mm; width: 150mm; font-size: 30px; font-weight: 800; color: #111827; border-bottom: 2px solid #cbd5e1; padding-bottom: 5px; }
        .for  { position: fixed; top: 128mm; left: 24mm; width: 150mm; font-size: 15px; color: #475569; }
        .course { position: fixed; top: 135mm; left: 24mm; width: 150mm; font-size: 23px; font-weight: 800; color: #2563eb; }
        .held { position: fixed; top: 150mm; left: 24mm; width: 150mm; font-size: 15px; color: #475569; }
        .held b { color: #111827; }
        .sig-img { position: fixed; top: 236mm; left: 26mm; }
        .sig-name { position: fixed; top: 250mm; left: 24mm; width: 60mm; font-size: 15px; color: #111827; border-top: 1px solid #94a3b8; padding-top: 6px; }
        .sig-title { position: fixed; top: 258mm; left: 24mm; width: 70mm; font-size: 13px; color: #475569; }
        .sig-org { position: fixed; top: 263mm; left: 24mm; width: 80mm; font-size: 13px; font-weight: 700; color: #1e3a8a; }
        .logo { position: fixed; top: 250mm; left: 150mm; width: 13mm; height: 13mm; background: #1e3a8a; border-radius: 8px; color: #fff; text-align: center; }
        .logo .l { font-size: 26px; font-weight: 800; }
        .seal { position: fixed; top: 246mm; left: 171mm; width: 26mm; height: 26mm; border: 2px solid #1e3a8a; border-radius: 50%; text-align: center; color: #1e3a8a; background: #ffffff; }
        .seal .t { font-size: 22px; font-weight: 800; }
        .seal .s { font-size: 7px; letter-spacing: 1px; }
        </style></head><body>
            <div class="chev-top">' . $chevTop . '</div>
            <div class="chev-bot">' . $chevBot . '</div>
            <div class="h1">CERTIFICATE</div>
            <div class="h2">' . ($this->_isMalaysia() ? 'OF ATTENDANCE' : 'OF ACCOMPLISHMENT') . '</div>
            <div class="lead">This Certificate is proudly presented to</div>
            <div class="name">' . ($name !== '' ? $name : '&nbsp;') . '</div>
            <div class="for">' . ($this->_isMalaysia() ? 'For attending the course' : 'For completing the course') . '</div>
            <div class="course">' . ($course !== '' ? $course : '&nbsp;') . '</div>
            <div class="held">Held on <b>' . ($dates !== '' ? $dates : 'N/A') . '</b></div>
            <div class="sig-img"><img src="' . $esc($sigImg) . '" style="width: 45mm; height: 12.9mm;" /></div>
            <div class="sig-name">' . self::SIGNER_NAME . '</div>
            <div class="sig-title">' . self::SIGNER_TITLE . '</div>
            <div class="sig-org">' . self::SIGNER_ORG . '</div>
            <div class="logo"><div class="l">T</div></div>
            <div class="seal"><div class="t">T</div><div class="s">TERTIARY<br>INFOTECH</div></div>
        </body></html>';
    }

    // ------------------------------------------------------------------ //
    // Email
    // ------------------------------------------------------------------ //

    protected function _emailCertificate($toEmail, $toName, array $run, $token, $pdfBytes)
    {
        $info     = $this->companyInfo();
        $info['support_email'] = $this->certificateReplyTo();
        $my       = $this->_isMalaysia();
        $subject  = ($my ? 'Certificate of Attendance: ' : 'Certificate for Completing ') . $run['course_title'];
        $body     = $this->buildEmailBody($toName, $run['course_title'], $token, $info);
        $kind     = $my ? 'Certificate-of-Attendance' : 'Certificate-of-Achievement';
        $fileName = preg_replace('/[^A-Za-z0-9_\- ]/', '', $toName) . '-' . $kind . '.pdf';
        $fileName = trim($fileName) !== '' ? $fileName : $kind . '.pdf';

        // Prefer Gmail (SG/admin store). Fall back to Zend_Mail with attachment.
        $gmail = Mage::helper('mmd_email/gmail');
        if ($gmail->isConfigured()) {
            $gmail->sendWithAttachment(
                $toEmail, $subject, $body, $pdfBytes, $fileName, 'application/pdf',
                $info['short_name'], array(), $info['support_email'], $this->certificateBcc()
            );
            return;
        }

        $mail = new Zend_Mail('UTF-8');
        $mail->addTo($toEmail, $toName)
             ->setFrom($info['from_email'], $info['short_name'])
             ->setSubject($subject)
             ->setBodyHtml($body)
             ->createAttachment(
                 $pdfBytes, 'application/pdf',
                 Zend_Mime::DISPOSITION_ATTACHMENT, Zend_Mime::ENCODING_BASE64, $fileName
             );
        if ($info['support_email']) $mail->setReplyTo($info['support_email']);
        foreach ($this->certificateBcc() as $b) $mail->addBcc($b);
        $mail->send();
    }

    /** Reply-To (and the signature's email) of the certificate email, per site (user rule 2026-12-14). */
    public function certificateReplyTo()
    {
        switch (Mage::helper('mmd_mobileapi')->countryCode()) {
            case 'MY': return 'sales@tertiarycourses.com.my';
            case 'GH': return 'siraj@tertiarycourses.com.gh';
            default:   return 'sales@tertiarycourses.com.sg';
        }
    }

    /**
     * Blind copy of every certificate email, per site (user rule 2026-12-14). The email goes out from the
     * site's own Gmail account (MY sales@tertiarycourses.com.my, GH siraj@tertiarycourses.com.gh).
     */
    public function certificateBcc()
    {
        switch (Mage::helper('mmd_mobileapi')->countryCode()) {
            case 'MY': return array('saeid@tertiarycourses.com.my');
            case 'GH': return array('siraj@tertiarycourses.com.gh');
            default:   return array();
        }
    }

    /**
     * ai-mms issues certificates for non-WSQ (C-prefix) courses only; WSQ and other funded courses get theirs
     * from ai-lms-tms (user rule 2026-12-14). Uses the live product SKU, the run's snapshot as fallback.
     */
    public function isNonWsqRun(array $run)
    {
        $sku = '';
        if (!empty($run['product_id'])) {
            $res = Mage::getSingleton('core/resource');
            $sku = (string) $res->getConnection('core_read')->fetchOne(
                'SELECT sku FROM ' . $res->getTableName('catalog/product') . ' WHERE entity_id = ?',
                array((int) $run['product_id'])
            );
        }
        if ($sku === '') $sku = (string) (isset($run['course_sku']) ? $run['course_sku'] : '');
        return (bool) preg_match('/^C[0-9]/i', trim($sku));
    }

    public function buildEmailBody($name, $course, $token, array $info)
    {
        // Malaysia: build the link from the site's web address, not the running script — the daily auto-send runs
        // from cron.php, and getBaseUrl() there yields ".../cron.php/certificate/..." (403). Singapore unchanged
        // pending its owner's approval.
        $base = $this->_isMalaysia()
            ? Mage::app()->getDefaultStoreView()->getBaseUrl(Mage_Core_Model_Store::URL_TYPE_WEB)
            : Mage::getBaseUrl();
        $url = rtrim($base, '/') . '/certificate/download/index?token=' . $token;
        $e   = function($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
        $intro = $this->_isMalaysia()
            ? '<p>Congratulations on completing the course <i>' . $e($course) . '</i>! '
            . 'Thank you for your participation and commitment throughout the program.</p>'
            . '<p>Please find attached your Certificate of Attendance in recognition of your achievement.</p>'
            : '<p>Congratulations on successfully completing the course <i>' . $e($course) . '</i>! '
            . 'We are truly proud of your perseverance, dedication, and motivation throughout the program.</p>'
            . '<p>Please find attached your Certificate of Achievement in recognition of your accomplishment.</p>';
        return '<p>Hello ' . $e($name) . ',</p>'
            . $intro
            . '<p>You can also download your certificate here: <a href="' . $e($url) . '">' . $e($url) . '</a></p>'
            . '<p>Your commitment to learning and professional growth is commendable, and we wish you continued success '
            . 'in applying your new skills.</p>'
            . (!$this->_isSingapore() ? '' :
              '<p>For learners who have achieved at least 75% attendance and passed their assessment for WSQ courses, '
            . 'they can view and download their WSQ SOA (Statement of Attainment) through '
            . '<a href="https://www.MySkillsFuture.gov.sg">www.MySkillsFuture.gov.sg</a>.</p>'
            . '<p>Please note that SkillsFuture Singapore uses OpenCerts to issue the WSQ Statements of Attainment (SOA). '
            . 'The OpenCerts will be ready for viewing/downloading 4-5 weeks upon completion of WSQ courses.</p>')
            . '<p>Best regards,<br/><strong>Support Team</strong><br/><strong>' . $e($this->_isMalaysia() ? $info['name'] : $info['short_name']) . '</strong><br/>'
            . 'Email: <a href="mailto:' . $e($info['support_email']) . '">' . $e($info['support_email']) . '</a></p>';
    }

    public function companyInfo()
    {
        $my = $this->_isMalaysia();
        return array(
            'name'          => self::SIGNER_ORG,
            'short_name'    => 'Tertiary Infotech',
            'support_email' => Mage::getStoreConfig('trans_email/ident_support/email') ?: 'enquiry@tertiaryinfotech.com',
            'from_email'    => Mage::getStoreConfig('trans_email/ident_general/email') ?: 'noreply@tertiarycourses.com.sg',
            'website'       => $my ? 'https://www.tertiarycourses.com.my' : 'https://www.tertiarycourses.com.sg',
        );
    }

    /**
     * The certificate attendance gate, the same on every site: at least attendanceThresholdPct() (user rule
     * 2026-12-13). Integer maths so exactly 60% passes and 59.9% never rounds up. Malaysia calls it with attended /
     * total training MINUTES, the other sites with present / total sessions.
     */
    public function meetsAttendance($present, $total)
    {
        $present = (int) $present;
        $total   = max(1, (int) $total);
        return $present * 100 >= $total * $this->attendanceThresholdPct();
    }

    /** The certificate's name as shown to learners on this site. */
    public function certificateName()
    {
        return $this->_isMalaysia() ? 'Certificate of Attendance' : 'Certificate of Achievement';
    }

    /** Human wording of the gate, for the admin/learner dashboard copy. */
    public function attendanceRuleLabel()
    {
        return $this->_isMalaysia()
            ? 'at least ' . $this->attendanceThresholdPct() . '% of total training hours'
            : 'at least ' . $this->attendanceThresholdPct() . '%';
    }

    /**
     * Malaysia partner site? Certificates are issued from admin / cron, so key off the site's
     * own store view rather than the current (admin) store.
     */
    /** Singapore site? Only SG mentions WSQ / SkillsFuture (Ghana and Malaysia never show Singapore schemes). */
    protected function _isSingapore()
    {
        $store = Mage::app()->getDefaultStoreView();
        return $store && $store->getCode() === 'singapore';
    }

    protected function _isMalaysia()
    {
        $store = Mage::app()->getDefaultStoreView();
        return $store && $store->getCode() === 'malaysia';
    }
}
