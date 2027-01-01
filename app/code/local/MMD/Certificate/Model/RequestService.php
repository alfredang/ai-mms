<?php
/**
 * Certificate Request (user request 2026-12-29): the form /certificate/request/ (SG), linked from the footer, the
 * Enquiries menu and the n8n auto-reply to every email that asks for a certificate. Drawn on Agentic Workflows ->
 * Training -> Certificate Request (guide id certificate-request: MMD_WorkflowGuides_Helper_Data; change both together).
 *
 *   funded course (TGS- and every other code that is not C + digit)
 *       -> the LMS: POST <lms>/api/external/certificate-request (address and key of MMD_Courses_Model_LmsOrderPush).
 *          It finds the class, checks it, sends the certificate and tells staff itself.
 *   non-WSQ course (C code)
 *       -> here: find the class and the learner on its roster, class ended, minimum attendance met, then
 *          MMD_Certificate_Helper_Data::issueAndSend, the same certificate as the 18:30 job.
 *
 * The form is public, so what it says only FINDS the class. The certificate carries the name and goes to the email
 * on the class roster, never to another address typed on the form, and the page's answer is always the same, so it
 * never says who attended a class. What cannot be answered goes to the Operations team with the reason, once per
 * reason. Rules kept in step with ai-lms-tms lib/certificates/certificateRequestRule.ts.
 */
class MMD_Certificate_Model_RequestService
{
    const TABLE        = 'mmd_certificate_request';
    const WORKFLOW     = 'certificate-request';
    const LOG_FILE     = 'certificates.log';
    const LMS_ENDPOINT = '/api/external/certificate-request';
    const LMS_TIMEOUT  = 10;
    /** Hourly tries of a form the LMS did not take; staff are told at the 3rd and after the last. */
    const LMS_TRIES    = 24;
    const LMS_ALERT_AT = 3;
    /** An open non-WSQ request is looked at again every evening for this long. */
    const RETRY_DAYS   = 60;
    const RETRY_HOUR   = 19;
    /** Not sent twice within this many hours. */
    const RESEND_HOURS = 24;

    protected function _db() { return Mage::getSingleton('core/resource')->getConnection('core_write'); }
    protected function _t($name) { return Mage::getSingleton('core/resource')->getTableName($name); }

    public static function isNonWsqCode($code)
    {
        return (bool) preg_match('/^C[0-9]/i', trim((string) $code));
    }

    /** The reference staff see, here and on the LMS (its execution's subtitle starts with it, so a request is listed once). */
    public static function reference($id)
    {
        return 'CERT-' . (int) $id;
    }

    /**
     * Save one form and return its id. The same form sent again within a day is the same request.
     * $f: name, email, course, course_code, start_date, end_date (Y-m-d), ip, user_agent.
     */
    public function save(array $f)
    {
        $t   = $this->_t(self::TABLE);
        $old = $this->_db()->fetchOne(
            "SELECT request_id FROM `$t` WHERE email = ? AND course_code = ? AND start_date = ? AND end_date = ?
                AND created_at > UTC_TIMESTAMP() - INTERVAL " . self::RESEND_HOURS . " HOUR ORDER BY request_id DESC LIMIT 1",
            array($f['email'], $f['course_code'], $f['start_date'], $f['end_date']));
        if ($old) return (int) $old;
        $now = gmdate('Y-m-d H:i:s');
        $this->_db()->insert($t, $f + array('store_code' => Mage::app()->getStore()->getCode(), 'state' => 'new', 'created_at' => $now, 'updated_at' => $now));
        return (int) $this->_db()->lastInsertId($t);
    }

    /** Work on one request, one caller at a time. Returns its new state, or null when there is nothing to do. */
    public function process($id)
    {
        $t0 = microtime(true);
        $t  = $this->_t(self::TABLE);
        $claimed = $this->_db()->query(
            "UPDATE `$t` SET claimed_at = UTC_TIMESTAMP(), attempts = attempts + 1
              WHERE request_id = ? AND state NOT IN ('sent', 'lms') AND (claimed_at IS NULL OR claimed_at < UTC_TIMESTAMP() - INTERVAL 10 MINUTE)",
            array((int) $id))->rowCount();
        if (!$claimed) return null;
        $r = $this->_db()->fetchRow("SELECT * FROM `$t` WHERE request_id = ?", array((int) $id));
        $steps = array('submit' => array('ok', $r['course_code'] . ', ' . $r['start_date'] . ' to ' . $r['end_date']));
        try {
            $out = self::isNonWsqCode($r['course_code']) ? $this->_local($r, $steps) : $this->_toLms($r, $steps);
        } catch (Throwable $e) {
            Mage::log(self::reference($id) . ': ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            $out = array('state' => 'review', 'reason' => 'The request could not be checked: ' . $e->getMessage());
            $steps += array('match' => array('error', $out['reason']));
        }
        $reason = (string) ($out['reason'] ?? '');
        $row = array('state' => $out['state'], 'reason' => mb_substr($reason, 0, 500), 'claimed_at' => null, 'updated_at' => gmdate('Y-m-d H:i:s'));
        foreach (array('run_id', 'lms_request_id') as $k) if (!empty($out[$k])) $row[$k] = $out[$k];

        // Staff are told once per reason. An LMS that is only slow to answer is given a few tries first.
        $tell = $out['state'] === 'review'
            || ($out['state'] === 'failed' && in_array((int) $r['attempts'], array(self::LMS_ALERT_AT, self::LMS_TRIES), true));
        $key  = $out['state'] === 'failed' ? 'LMS not reached, try ' . (int) $r['attempts'] : $row['reason'];
        if ($tell && $key !== (string) $r['alerted_reason']) {
            $last = $out['state'] === 'failed' && (int) $r['attempts'] >= self::LMS_TRIES;
            $sent = $this->_tellStaff($r, $reason . ($out['state'] !== 'failed' ? '' : ($last ? ' It is not tried again.' : ' It is tried again every hour.')));
            if ($sent) $row['alerted_reason'] = $key;
            $steps['alert'] = $sent ? array('ok', 'Emailed to the Operations team') : array('error', 'The email to the Operations team did not go');
        }
        $this->_db()->update($t, $row, array('request_id = ?' => (int) $id));
        MMD_WorkflowGuides_Model_Execution::log(self::WORKFLOW, array(
            'ref' => 'request:' . self::reference($id), 'subject' => $r['name'] . ' · ' . $r['course_code'] . ' ' . $r['course'],
            'trigger' => 'Website form', 'started' => $t0, 'run_id' => (int) ($out['run_id'] ?? 0), 'attempt' => true,
        ), $steps);
        return $out['state'];
    }

    /** Hand a funded course's request to the LMS. */
    protected function _toLms(array $r, array &$steps)
    {
        $steps['route'] = array('ok', 'Funded course: the LMS sends the certificate');
        $conn = Mage::getSingleton('courses/lmsOrderPush')->lmsConnection();
        if (!$conn) {
            $steps['send'] = array('error', 'This site has no connection to the LMS');
            return array('state' => 'review', 'reason' => 'This site has no connection to the LMS, so the certificate was not sent.');
        }
        $ch = curl_init($conn['url'] . self::LMS_ENDPOINT);
        curl_setopt_array($ch, array(
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode(array('dryRun' => false, 'request' => $this->lmsPayload($r))),
            CURLOPT_HTTPHEADER     => array('x-api-key: ' . $conn['key'], 'Content-Type: application/json', 'Accept: application/json'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => self::LMS_TIMEOUT,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        ));
        $raw    = curl_exec($ch);
        $errno  = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode((string) $raw, true);
        if (!$errno && $status === 200 && !empty($json['success']) && !empty($json['id'])) {
            $steps['send'] = array('ok', 'The LMS has the request');
            return array('state' => 'lms', 'lms_request_id' => (string) $json['id']);
        }
        $why = $errno ? 'connection failed (' . $errno . ')' : 'HTTP ' . $status . (!empty($json['error']) ? ', ' . $json['error'] : '');
        $refused = !$errno && $status === 400;   // the form itself: trying again cannot help
        $steps['send'] = array('error', ($refused ? 'The LMS did not accept the form: ' : 'The LMS could not be reached: ') . $why);
        return array('state' => $refused ? 'review' : 'failed', 'reason' => $steps['send'][1] . '.');
    }

    /** What the LMS is sent (ai-lms-tms normalizeCertificateRequest reads it). */
    public function lmsPayload(array $r)
    {
        return array(
            'sourceSite'  => (string) $r['store_code'],
            'sourceId'    => (int) $r['request_id'],
            'learnerName' => (string) $r['name'],
            'email'       => (string) $r['email'],
            'courseTitle' => (string) $r['course'],
            'courseCode'  => (string) $r['course_code'],
            'startDate'   => (string) $r['start_date'],
            'endDate'     => (string) $r['end_date'],
            'submittedAt' => gmdate('c', strtotime($r['created_at'] . ' UTC')),
        );
    }

    /** A non-WSQ class: find the learner on its roster, check, make and email the certificate. */
    protected function _local(array $r, array &$steps)
    {
        $steps['route'] = array('ok', 'Non-WSQ course: handled on this website');
        $cert  = Mage::helper('mmd_certificate');
        $match = self::match($r, $this->_candidates($r));
        if (!isset($match['hit'])) {
            $steps['match'] = array('error', $match['reason']);
            return array('state' => 'review', 'reason' => $match['reason']);
        }
        $run     = $match['hit']['run'];
        $learner = $match['hit']['learner'];
        $found   = array('run_id' => (int) $run['run_id']);
        $steps['match'] = array('ok', 'Class ' . $run['class_id'] . ', matched by ' . $match['by']);

        $issued = $learner['cert_status'] === 'sent';
        $sentAt = $issued ? strtotime($learner['sent_at'] . ' UTC') : 0;
        if ($issued && ($sentAt >= strtotime($r['created_at'] . ' UTC') || $sentAt > time() - self::RESEND_HOURS * 3600)) {
            $steps += array('eligible' => array('ok', 'Certificate already issued'), 'cert' => array('ok', 'Already emailed, so not sent twice'));
            return $found + array('state' => 'sent');
        }
        if (!$issued) {
            $date = Mage::getModel('core/date');
            $end  = $run['course_end_date'] ?: $run['course_start_date'];
            if ($end > $date->date('Y-m-d') || ($end === $date->date('Y-m-d') && (int) $date->date('H') < 18)) {
                $steps['eligible'] = array('wait', 'The class has not ended: looked at again every evening');
                return $found + array('state' => 'waiting', 'reason' => 'The class has not ended.');
            }
            if (!$learner['meets_attendance']) {
                $why = $learner['present_sessions'] ? 'Attendance is ' . $learner['attendance_pct'] . '%, below the ' . $cert->attendanceThresholdPct() . '% minimum.'
                    : 'No attendance is on record for this learner.';
                $steps['eligible'] = array('error', $why);
                return $found + array('state' => 'review', 'reason' => $why . ' If they attended, correct the attendance of class ' . $run['class_id'] . ', or send the certificate from its Certificate page.');
            }
        }
        $steps['eligible'] = array('ok', $issued ? 'Certificate issued before: sent again' : 'Class ended, attendance ' . $learner['attendance_pct'] . '%');
        $res  = $cert->issueAndSend($run, $learner + array('trigger' => 'Certificate Request form'), null, $issued);
        $sent = $res['status'] === 'sent' || ($res['status'] === 'skipped' && $res['message'] === 'Already sent.');
        $steps['cert'] = array($sent ? 'ok' : 'error', $sent ? 'Emailed to the learner' : $res['message']);
        return $found + ($sent ? array('state' => 'sent') : array('state' => 'review', 'reason' => 'The certificate was not sent: ' . $res['message']));
    }

    /**
     * Learners who could be the one on the form: the rosters of the course's classes on those dates, and of its
     * classes that hold the email on the form, whatever the dates.
     */
    protected function _candidates(array $r)
    {
        $runs = $this->_t('course_runs');
        $ids  = $this->_db()->fetchCol(
            "SELECT cr.run_id FROM `$runs` cr LEFT JOIN `" . $this->_t('catalog_product_entity') . "` p ON p.entity_id = cr.product_id
              WHERE (UPPER(cr.course_sku) = :code OR UPPER(p.sku) = :code)
                AND ((cr.course_start_date <= :end AND COALESCE(cr.course_end_date, cr.course_start_date) >= :start)
                  OR EXISTS (SELECT 1 FROM `" . $this->_t('course_run_enrolments') . "` e WHERE e.run_id = cr.run_id AND LOWER(e.learner_email) = :email)
                  OR EXISTS (SELECT 1 FROM `" . $this->_t('mmd_course_run_attendance') . "` a WHERE a.run_id = cr.run_id AND LOWER(a.learner_email) = :email))
              ORDER BY cr.course_start_date DESC LIMIT 40",
            array('code' => $r['course_code'], 'start' => $r['start_date'], 'end' => $r['end_date'], 'email' => $r['email']));
        $cert = Mage::helper('mmd_certificate');
        $out  = array();
        foreach ($ids as $runId) {
            $run = Mage::helper('mmd_rolemanager/handover')->isActive($runId) ? $cert->loadRun((int) $runId) : null;
            if (!$run) continue;
            $roster = $cert->getClassCertRoster($run);
            foreach ($roster['learners'] as $learner) $out[] = array('run' => $run, 'learner' => $learner);
        }
        return $out;
    }

    /** The words of a name in any order; a single word names nobody. */
    public static function nameKey($name)
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtoupper((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: array();
        sort($words);
        return count($words) < 2 ? '' : implode(' ', $words);
    }

    /**
     * Which class the form means: by email first (the dates may be wrong when the learner took the course once),
     * else by full name on those dates. Returns array(hit, by) or array(reason).
     */
    public static function match(array $r, array $candidates)
    {
        $key  = self::nameKey($r['name']);
        $sets = array(
            'email' => array_filter($candidates, function ($c) use ($r) { return strtolower(trim($c['learner']['learner_email'])) === $r['email']; }),
            'name'  => $key === '' ? array() : array_filter($candidates, function ($c) use ($key) { return MMD_Certificate_Model_RequestService::nameKey($c['learner']['learner_name']) === $key; }),
        );
        foreach ($sets as $by => $list) {
            if (!$list) continue;
            $hit = self::_onDates($r, $list) ?: ($by === 'email' ? array_values($list) : array());
            if (count($hit) === 1) return array('hit' => $hit[0], 'by' => $by);
            if ($hit) {
                $classes = implode(', ', array_unique(array_map(function ($c) { return $c['run']['class_id']; }, $hit)));
                return array('reason' => 'More than one learner or class fits this request (' . $classes . '). Check which one it is, then send the certificate from the class\'s Certificate page.');
            }
        }
        return array('reason' => $sets['name']
            ? 'A learner with this name took the course, but not on these dates and not with this email. Check with the learner, then send the certificate from the class\'s Certificate page.'
            : 'This learner was not found on a class of this course, by email or by name. If they attended, add them to the class, then send the certificate from its Certificate page.');
    }

    /** Classes on both dates of the form, else starting on the first, else overlapping. */
    protected static function _onDates(array $r, array $list)
    {
        $end = function ($c) { return $c['run']['course_end_date'] ?: $c['run']['course_start_date']; };
        foreach (array(
            function ($c) use ($r, $end) { return $c['run']['course_start_date'] === $r['start_date'] && $end($c) === $r['end_date']; },
            function ($c) use ($r) { return $c['run']['course_start_date'] === $r['start_date']; },
            function ($c) use ($r, $end) { return $c['run']['course_start_date'] <= $r['end_date'] && $end($c) >= $r['start_date']; },
        ) as $fits) {
            $hit = array_values(array_filter($list, $fits));
            if ($hit) return $hit;
        }
        return array();
    }

    /** To the Operations team (Company Setting -> Teams) and the site's lead mailbox. Never to the address on the form. */
    protected function _tellStaff(array $r, $reason)
    {
        return Mage::helper('mmd_leadmail')->notify('Certificate Request to follow up', $r['name'], $r['email'], '', array(
            array('Reference', self::reference($r['request_id'])),
            array('Course Title', $r['course']),
            array('Course Code', $r['course_code']),
            array('Course Start Date', $r['start_date']),
            array('Course End Date', $r['end_date']),
            array('Why it was not sent', $reason),
        ), 'The learner asked for this certificate on the website and has not been emailed about it.',
            Mage::helper('mmd_email/teams')->emails('operations'), array());
    }

    /**
     * Cron, hourly at :23. Forms the LMS has not taken: every hour, LMS_TRIES times. Non-WSQ requests still open (class
     * not ended, or left for staff who have corrected the class since): once every evening, for RETRY_DAYS.
     */
    public function retry()
    {
        $t = $this->_t(self::TABLE);
        if (!$this->_db()->isTableExists($t)) return 'no table';
        $evening = (int) Mage::getModel('core/date')->date('H') === self::RETRY_HOUR;
        $rows = $this->_db()->fetchAll(
            "SELECT request_id, course_code, state FROM `$t` WHERE state NOT IN ('sent', 'lms') AND created_at > UTC_TIMESTAMP() - INTERVAL " . self::RETRY_DAYS . " DAY
                AND (state = 'new' OR (state = 'failed' AND attempts < " . self::LMS_TRIES . ")" . ($evening ? " OR (state IN ('waiting', 'review') AND course_code REGEXP '^C[0-9]')" : '') . ")
              ORDER BY request_id LIMIT 200");
        if (!$rows) return 'no open certificate request';
        // As the storefront, so the download link in the email is the website's and not cron.php's.
        $emulation = Mage::getSingleton('core/app_emulation');
        $before    = $emulation->startEnvironmentEmulation(Mage::app()->getDefaultStoreView()->getId());
        $out = array();
        try {
            foreach ($rows as $row) $out[] = self::reference($row['request_id']) . ':' . $this->process($row['request_id']);
        } finally {
            $emulation->stopEnvironmentEmulation($before);
        }
        return implode(' ', $out);
    }
}
