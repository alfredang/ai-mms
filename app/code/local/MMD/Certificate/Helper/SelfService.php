<?php
/**
 * The learner's own certificate, generated when they ask for it (Certificate History, the class page and the
 * learner apps), as on ai-lms-tms (user request 2027-01-02). Same gate as the 18:30 email: a non-WSQ class, past
 * 6:30 pm on its last day, attendance at the threshold (Malaysia: training time and the trainer's confirmation).
 *
 * A download writes nothing: no certificate row, no stored PDF, no email. So the 18:30 email still goes out.
 * A learner who already has an issued certificate keeps their token link.
 */
class MMD_Certificate_Helper_SelfService extends Mage_Core_Helper_Abstract
{
    const READY      = 'ready';
    const NOT_ENDED  = 'not_ended';
    const ATTENDANCE = 'attendance';
    const HELD       = 'held';

    /**
     * Every non-WSQ class of a learner, and every certificate issued to them, newest first.
     *
     * @return array run_id => { run_id, class_id, course_sku, course_title, start_date, end_date, cert_no,
     *                           sent_at, state, url ('' unless state is ready) }
     */
    public function forEmail($email)
    {
        $email = strtolower(trim((string) $email));
        if ($email === '') return array();
        $res  = Mage::getSingleton('core/resource');
        $read = $res->getConnection('core_read');
        $h    = Mage::helper('mmd_certificate');
        $out  = array();

        foreach ($read->fetchAll(
            "SELECT run_id, class_id, course_sku, course_title, start_date, end_date, cert_no, token, sent_at
               FROM `" . $res->getTableName('mmd_course_run_certificate') . "`
              WHERE LOWER(TRIM(learner_email)) = ? AND status IN ('issued','sent') AND course_sku REGEXP '^C[0-9]'",
            array($email)
        ) as $c) {
            $url = $this->_base() . 'certificate/download/index?token=' . $c['token'];
            unset($c['token']);
            $out[(int) $c['run_id']] = $c + array('state' => self::READY, 'url' => $url);
        }

        foreach ($read->fetchAll(
            "SELECT enrolment_id, run_id, learner_email FROM `" . $res->getTableName('course_run_enrolments') . "`
              WHERE LOWER(TRIM(learner_email)) = ?",
            array($email)
        ) as $e) {
            $runId = (int) $e['run_id'];
            if (isset($out[$runId])) continue;
            $run = $h->loadRun($runId);
            if (!$run || !$h->isNonWsqRun($run) || !Mage::helper('mmd_rolemanager/handover')->isActive($runId)) continue;
            $state = $this->state($run, $email);
            $out[$runId] = array(
                'run_id' => $runId, 'class_id' => (string) $run['class_id'], 'course_sku' => (string) $run['course_sku'],
                'course_title' => (string) $run['course_title'], 'start_date' => $run['course_start_date'],
                'end_date' => $run['course_end_date'], 'cert_no' => '', 'sent_at' => null, 'state' => $state,
                'url' => $state === self::READY
                    ? $this->_base() . 'certificate/download/mine?e=' . (int) $e['enrolment_id']
                        . '&k=' . $this->key($e['enrolment_id'], $e['learner_email'])
                    : '',
            );
        }
        uasort($out, function ($a, $b) { return strcmp((string) $b['end_date'], (string) $a['end_date']); });
        return $out;
    }

    /** May this enrolled learner generate the certificate of this class now? One of the state constants. */
    public function state(array $run, $email)
    {
        $h    = Mage::helper('mmd_certificate');
        $date = Mage::getModel('core/date');
        $end  = $run['course_end_date'] ?: $run['course_start_date'];
        $today = $date->date('Y-m-d');
        if (!$end || $end > $today || ($end === $today && $date->date('H:i') < '18:30')) return self::NOT_ENDED;

        // A franchise site on "release after payment": certificates exist only once Singapore releases the class.
        if (strtolower((string) getenv('MMS_MODE')) === 'country' && !$h->isAutoEnabled()) return self::HELD;

        $runId = (int) $run['run_id'];
        $email = strtolower(trim((string) $email));
        $conf  = $h->confirmationForRun($runId); // null except on Malaysia
        if ($conf !== null) {
            $mins = $h->attendedMinutesForRun($run);
            if ($conf['status'] !== 'confirmed' || !$mins['confirmed']) return self::HELD;
            if (in_array($email, array_map('strtolower', array_column($conf['below'], 'email')), true)) return self::ATTENDANCE;
            $attended = isset($mins['minutes'][$email]) ? (int) $mins['minutes'][$email] : 0;
            $total    = (int) $mins['total_minutes'];
        } else {
            $res      = Mage::getSingleton('core/resource');
            $attended = (int) $res->getConnection('core_read')->fetchOne(
                'SELECT COUNT(DISTINCT session_key) FROM `' . $res->getTableName('mmd_course_run_attendance') . '`
                  WHERE run_id = ? AND LOWER(learner_email) = ? AND is_present = 1',
                array($runId, $email)
            );
            $total = count(Mage::helper('mmd_attendance')->sessionsForRun($run));
        }
        return $attended > 0 && $h->meetsAttendance($attended, $total) ? self::READY : self::ATTENDANCE;
    }

    /** Signature of one enrolment's download link; it stops working if the enrolment's email changes. */
    public function key($enrolmentId, $email)
    {
        return hash_hmac('sha256', 'certificate|' . (int) $enrolmentId . '|' . strtolower(trim((string) $email)),
            (string) Mage::getConfig()->getNode('global/crypt/key'));
    }

    protected function _base()
    {
        return rtrim(Mage::app()->getDefaultStoreView()->getBaseUrl(Mage_Core_Model_Store::URL_TYPE_WEB), '/') . '/';
    }
}
