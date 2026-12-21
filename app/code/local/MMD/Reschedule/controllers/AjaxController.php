<?php
/**
 * AJAX endpoints for the multi-step class-reschedule form.
 *
 * Flow:
 *   1. POST /reschedule/ajax/sendotp    { email }           → sends OTP
 *   2. POST /reschedule/ajax/verifyotp  { email, code }     → sets session
 *   3. POST /reschedule/ajax/getenrollments                 → the learner's classes that have not started,
 *                                                             each with the dates they can move to
 *   4. POST /reschedule/ajax/submit     { all fields }      → the request is recorded and carried out
 *
 * After verifyotp succeeds, core/session carries 'reschedule_verified_email' which
 * gates getEnrollments and submit.
 *
 * The reschedule itself is MMD_Reschedule_Model_Service (Class Reschedule workflow, 2026-12-20): a
 * non-WSQ class is moved here, a WSQ class by the LMS (the MMD_Courses_Model_LmsOrderPush address and
 * key). An LMS that does not answer never fails the form: the request waits as Pending and is sent
 * again every hour.
 */
class MMD_Reschedule_AjaxController extends Mage_Core_Controller_Front_Action
{
    const OTP_TTL_SECONDS  = 900;  // 15 min
    const OTP_RATE_LIMIT   = 3;    // max sends per email per rate window
    const OTP_RATE_WINDOW  = 600;  // 10 min

    /** What the Withdrawal Form's controller (MMD_Refund_AjaxController) changes: the code email and the session key. */
    protected $_otpTemplate = 'Class Reschedule Verification Code (OTP)';
    protected $_sessionKey  = 'reschedule_verified_email';

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    protected function _json($code, array $data)
    {
        $this->getResponse()
            ->setHttpResponseCode($code)
            ->setHeader('Content-Type', 'application/json; charset=utf-8', true)
            ->setBody(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    protected function _post($key, $default = '')
    {
        return trim((string) $this->getRequest()->getPost($key, $default));
    }

    protected function _session()
    {
        return Mage::getSingleton('core/session');
    }

    protected function _verifiedEmail()
    {
        return (string) $this->_session()->getData($this->_sessionKey);
    }

    protected function _resource()
    {
        return Mage::getSingleton('core/resource');
    }

    protected function _write()
    {
        return $this->_resource()->getConnection('core_write');
    }

    protected function _read()
    {
        return $this->_resource()->getConnection('core_read');
    }

    // ------------------------------------------------------------------
    // Step 1 — send OTP
    // ------------------------------------------------------------------

    public function sendotpAction()
    {
        $email = $this->_post('email');
        if (!Zend_Validate::is($email, 'EmailAddress')) {
            return $this->_json(400, array('ok' => false, 'message' => 'Invalid email address.'));
        }

        $tbl  = $this->_resource()->getTableName('mmd_reschedule_otp');
        $read = $this->_read();

        // Rate limit: max OTP_RATE_LIMIT sends per email per OTP_RATE_WINDOW seconds
        $recent = (int) $read->fetchOne(
            "SELECT COUNT(*) FROM `{$tbl}` WHERE email = ? AND created_at >= DATE_SUB(NOW(), INTERVAL " . self::OTP_RATE_WINDOW . " SECOND)",
            array($email)
        );
        if ($recent >= self::OTP_RATE_LIMIT) {
            return $this->_json(429, array('ok' => false, 'message' => 'Too many attempts. Please wait 10 minutes before requesting another code.'));
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->_write()->insert($tbl, array(
            'email'      => $email,
            'code'       => $code,
            'expires_at' => date('Y-m-d H:i:s', time() + self::OTP_TTL_SECONDS),
            'used'       => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ));

        try {
            $tplId = Mage::getModel('core/email_template')->loadByCode($this->_otpTemplate)->getId()
                ?: Mage::getModel('core/email_template')->loadByCode('MMD Reschedule OTP')->getId();   // name before migration 1998
            if (!$tplId) {
                Mage::throwException('OTP email template not found.');
            }
            $tpl = Mage::getModel('core/email_template');
            $tpl->setDesignConfig(array('area' => 'frontend', 'store' => Mage::app()->getStore()->getId()));
            $tpl->sendTransactional($tplId, 'general', $email, $email, array('code' => $code));
            if (!$tpl->getSentSuccess()) {
                Mage::throwException('Mail transport returned failure.');
            }
        } catch (Exception $e) {
            Mage::logException($e);
            return $this->_json(500, array('ok' => false, 'message' => 'Could not send email. Please try again or call +65 6100 0613.'));
        }

        return $this->_json(200, array('ok' => true));
    }

    // ------------------------------------------------------------------
    // Step 2 — verify OTP
    // ------------------------------------------------------------------

    public function verifyotpAction()
    {
        $email = $this->_post('email');
        $code  = preg_replace('/\D/', '', $this->_post('code'));

        if (!Zend_Validate::is($email, 'EmailAddress') || strlen($code) !== 6) {
            return $this->_json(400, array('ok' => false, 'message' => 'Invalid input.'));
        }

        $tbl = $this->_resource()->getTableName('mmd_reschedule_otp');
        $row = $this->_read()->fetchRow(
            "SELECT otp_id FROM `{$tbl}` WHERE email = ? AND code = ? AND used = 0 AND expires_at > NOW() ORDER BY otp_id DESC LIMIT 1",
            array($email, $code)
        );

        // Wrong-code cap per email (not per session — a fresh cookie per guess
        // would reset that). 5 misses burn every outstanding code for the email.
        $failId = 'MMD_RESCHEDULE_OTP_FAIL_' . md5(strtolower($email));
        if (!$row) {
            $failures = (int) Mage::app()->getCache()->load($failId) + 1;
            if ($failures >= 5) {
                $this->_write()->update($tbl, array('used' => 1), array('email = ?' => $email, 'used = ?' => 0));
                Mage::app()->getCache()->remove($failId);
                return $this->_json(429, array('ok' => false, 'message' => 'Too many incorrect codes. Please request a new one.'));
            }
            Mage::app()->getCache()->save((string) $failures, $failId, array(), self::OTP_TTL_SECONDS);
            return $this->_json(400, array('ok' => false, 'message' => 'Invalid or expired code. Please try again.'));
        }
        Mage::app()->getCache()->remove($failId);

        $this->_write()->update($tbl, array('used' => 1), array('otp_id = ?' => (int) $row['otp_id']));
        $this->_session()->setData($this->_sessionKey, $email);

        return $this->_json(200, array('ok' => true));
    }

    // ------------------------------------------------------------------
    // Step 3 — the learner's classes that have not started, each with the dates they can move to
    // ------------------------------------------------------------------

    public function getenrollmentsAction()
    {
        $email = $this->_verifiedEmail();
        if (!$email) {
            return $this->_json(401, array('ok' => false, 'message' => 'Session expired. Please refresh and start again.'));
        }
        $service = Mage::getSingleton('mmd_reschedule/service');
        $courses = array();
        try {
            $courses = $service->nonWsqClasses($email);          // non-WSQ: this site's own classes
        } catch (Exception $e) {
            Mage::logException($e);
        }
        try {
            $courses = array_merge($courses, $service->wsqClasses($email));   // WSQ: from the LMS
        } catch (Exception $e) {
            Mage::logException($e);
        }
        return $this->_json(200, array('ok' => true, 'courses' => $courses));
    }

    // ------------------------------------------------------------------
    // Step 4 — submit: the request is recorded, then carried out (MMD_Reschedule_Model_Service)
    // ------------------------------------------------------------------

    public function submitAction()
    {
        $verifiedEmail = $this->_verifiedEmail();
        $email         = $this->_post('email');

        if (!$verifiedEmail || strtolower($verifiedEmail) !== strtolower($email)) {
            return $this->_json(403, array('ok' => false, 'message' => 'Email verification required. Please refresh and try again.'));
        }

        // Honeypot
        if ($this->_post('hideit') !== '') {
            return $this->_json(400, array('ok' => false, 'message' => 'Submission rejected.'));
        }

        $name        = $this->_post('name');
        $nric        = $this->_post('nric');
        $telephone   = $this->_post('telephone');
        $course      = $this->_post('course');
        $courseCode  = $this->_post('course_code');
        $startDate   = $this->_post('course_start_date');
        $nextDate    = $this->_post('next_course_start_date');
        $runId       = $this->_post('run_id');
        $targetRunId = $this->_post('target_run_id');
        // Form field is_tgs (TGS- course); is_wsq still accepted from forms opened before the rename.
        $isWsq       = ($this->_post('is_tgs') !== '' ? $this->_post('is_tgs') : $this->_post('is_wsq')) === '1';
        $comment     = $this->_post('comment');

        if (!$name || !$nric || !Zend_Validate::is($email, 'EmailAddress')
            || !$telephone || !$course || !$courseCode || !$startDate
        ) {
            return $this->_json(400, array('ok' => false, 'message' => 'Please complete all required fields.'));
        }

        // Turnstile (if configured)
        $turnstile = Mage::helper('magentocaptcha/turnstile');
        if ($turnstile->isConfigured()) {
            $r = $turnstile->verify(
                (string) $this->getRequest()->getPost(MMD_MagentoCaptcha_Helper_Turnstile::TOKEN_FIELD, ''),
                $turnstile->getRemoteIp()
            );
            if (empty($r['ok'])) {
                return $this->_json(400, array('ok' => false, 'message' => 'Spam check failed. Please refresh and try again.'));
            }
        }

        $service = Mage::getSingleton('mmd_reschedule/service');

        // A non-WSQ class is read from this site's own roster, never from what the browser sent:
        // the learner must be in the class, and its title, code and dates are the class's own.
        if (!$isWsq && $runId !== '') {
            $mine = null;
            foreach ($service->nonWsqClasses($email) as $c) {
                if ($c['run_id'] === $runId) $mine = $c;
            }
            if ($mine) {
                $course = $mine['course_title'];
                $courseCode = $mine['course_sku'];
                $startDate = $mine['course_start_date'];
            } else {
                $runId = $targetRunId = '';     // typed-in details: staff reschedule it by hand
            }
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $startDate)) {
            $startDate = substr($startDate, 0, 10);
        }

        // Record the request first: whatever happens next, it is in the backend.
        $lead = Mage::getModel('mmd_reschedule/lead')
            ->setStoreId(Mage::app()->getStore()->getId())
            ->setStoreCode(Mage::app()->getStore()->getCode())
            ->setName($name)->setNric($nric)->setEmail($email)->setTelephone($telephone)
            ->setCourse($course)->setCourseCode($courseCode)
            ->setCourseStartDate($startDate)->setNextCourseStartDate($nextDate)
            ->setRunId($runId ?: null)->setTargetRunId($targetRunId ?: null)
            ->setIsWsq($isWsq ? 1 : 0)
            ->setMessage($comment)->setSource('class-reschedule')
            ->setIp($turnstile->getRemoteIp())
            ->setUserAgent(substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255))
            ->setStatus('new')
            ->save();

        // Carry it out now. A WSQ class always goes to the LMS, with or without a class picked (user
        // rule 2026-12-21): the LMS finds the classes of a request typed by hand. A non-WSQ class is
        // moved here when the learner picked it and its new date (unless this site keeps non-WSQ
        // reschedules for staff: Class Reschedule → Non-WSQ Reschedule Mode = Manual).
        $status = 'new';
        if ($isWsq || ($runId !== '' && $targetRunId !== ''
            && Mage::getStoreConfig('mmd_reschedule/automation/non_wsq_mode') !== 'manual')) {
            $status = $service->process($lead);
        }
        if ($status !== 'success') {
            $service->notifyStaff($lead);     // To the Finance team, Cc the Operations team
        }

        // Clear verified session so the same OTP can't be reused for another submission
        $this->_session()->unsetData($this->_sessionKey);

        return $this->_json(200, array(
            'ok'      => true,
            'status'  => $status,
            'message' => $status === 'success'
                ? 'Your class has been rescheduled to ' . $service->dateRange($lead->getNextCourseStartDate())
                    . '. A confirmation email has been sent to ' . $email . '.'
                : $this->__('Thank you. We have received your reschedule request and will confirm it by email within 7 working days.'),
        ));
    }
}
