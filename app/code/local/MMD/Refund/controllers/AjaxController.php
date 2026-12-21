<?php
require_once Mage::getModuleDir('controllers', 'MMD_Reschedule') . DS . 'AjaxController.php';

/**
 * AJAX endpoints of the Withdrawal Form (/class-withdrawal.html), the Class Withdrawal workflow
 * (user request 2026-12-21). The email code steps are the Class Reschedule form's:
 *
 *   1. POST /refund/ajax/sendotp    { email }        → sends the code
 *   2. POST /refund/ajax/verifyotp  { email, code }  → sets the session
 *   3. POST /refund/ajax/getenrollments              → the learner's classes that have not started,
 *                                                      each with its order number and amount
 *   4. POST /refund/ajax/submit     { all fields }   → the request is recorded and carried out
 *
 * The withdrawal itself is MMD_Refund_Model_Service: a non-WSQ class here, a WSQ class by the LMS.
 * Every request alerts the Finance team, Cc the Operations team, with the refund amount.
 */
class MMD_Refund_AjaxController extends MMD_Reschedule_AjaxController
{
    protected $_otpTemplate = 'Class Withdrawal Verification Code (OTP)';
    protected $_sessionKey  = 'withdrawal_verified_email';

    public function getenrollmentsAction()
    {
        $email = $this->_verifiedEmail();
        if (!$email) {
            return $this->_json(401, array('ok' => false, 'message' => 'Session expired. Please refresh and start again.'));
        }
        return $this->_json(200, array('ok' => true, 'courses' => Mage::getSingleton('mmd_refund/service')->classes($email)));
    }

    public function submitAction()
    {
        $verifiedEmail = $this->_verifiedEmail();
        $email         = $this->_post('email');
        if (!$verifiedEmail || strtolower($verifiedEmail) !== strtolower($email)) {
            return $this->_json(403, array('ok' => false, 'message' => 'Email verification required. Please refresh and try again.'));
        }
        if ($this->_post('hideit') !== '') {
            return $this->_json(400, array('ok' => false, 'message' => 'Submission rejected.'));
        }

        $name       = $this->_post('name');
        $nric       = $this->_post('nric');
        $telephone  = $this->_post('telephone');
        $course     = $this->_post('course');
        $courseCode = $this->_post('course_code');
        $startDate  = $this->_post('course_start_date');
        $runId      = $this->_post('run_id');
        $isWsq      = $this->_post('is_tgs') === '1';
        $orderRef   = $this->_post('order_ref');
        $netPaid    = $this->_post('net_amount_paid');
        $sfClaimed  = $this->_post('skillsfuture_claimed');
        $refundAmt  = $this->_post('refund_amount');
        $comment    = $this->_post('comment');

        if (!$name || !$nric || !$telephone || !$course || !$courseCode || $netPaid === '' || $refundAmt === '') {
            return $this->_json(400, array('ok' => false, 'message' => 'Please complete all required fields.'));
        }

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

        $service = Mage::getSingleton('mmd_refund/service');

        // The class is read from the learner's own classes, never from what the browser sent: the
        // learner must be in it, and its title, code and dates are the class's own.
        $mine = null;
        if ($runId !== '') {
            foreach ($service->classes($email) as $c) {
                if ($c['run_id'] === $runId && (bool) $c['is_tgs'] === $isWsq) $mine = $c;
            }
        }
        $endDate = '';
        if ($mine) {
            $course     = $mine['course_title'];
            $courseCode = $mine['course_sku'];
            $startDate  = $mine['course_start_date'];
            $endDate    = $mine['course_end_date'];
        } else {
            $runId = '';      // typed-in details: staff withdraw the learner by hand
            $isWsq = (bool) preg_match('/^TGS-/i', $courseCode);
        }
        $facts = $service->orderFacts($email, $courseCode, $startDate);

        // Record the request first: whatever happens next, it is in the backend.
        $lead = Mage::getModel('mmd_refund/lead')
            ->setStoreId(Mage::app()->getStore()->getId())
            ->setStoreCode(Mage::app()->getStore()->getCode())
            ->setName($name)->setNric($nric)->setEmail($email)->setTelephone($telephone)
            ->setCourse($course)->setCourseCode($courseCode)
            ->setCourseStartDate(substr($startDate, 0, 64))->setCourseEndDate($endDate)
            ->setRunId($runId ?: null)->setIsWsq($isWsq ? 1 : 0)
            ->setOrderRef($orderRef !== '' ? $orderRef : ($facts ? $facts['order_ref'] : ''))
            ->setOrderAmount($facts ? $facts['amount'] : '')
            ->setOrderPaid($facts ? $facts['paid'] : '')
            ->setPaymentMethod($facts ? mb_substr($facts['method'], 0, 128) : '')
            ->setNetAmountPaid($netPaid)->setSkillsfutureClaimed($sfClaimed)->setRefundAmount($refundAmt)
            ->setMessage($comment)->setSource('class-withdrawal')
            ->setIp($turnstile->getRemoteIp())
            ->setUserAgent(substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255))
            ->setStatus('new')
            ->save();

        // Carry it out now. A WSQ request always goes to the LMS, which keeps its record; with no
        // class chosen it is recorded there and left for staff.
        $status = 'new';
        if ($isWsq || $runId !== '') {
            $status = $service->process($lead);
        } else {
            $lead->setResultNote('No class chosen on the form: staff to withdraw the learner by hand')->save();
        }
        $service->notifyStaff($lead);     // every withdrawal: To the Finance team, Cc the Operations team

        $this->_session()->unsetData($this->_sessionKey);

        return $this->_json(200, array(
            'ok'      => true,
            'status'  => $status,
            'message' => $status === 'success'
                ? 'You have been withdrawn from ' . $course . ' (' . $service->dateRange($startDate, $endDate) . '). '
                    . 'A confirmation email has been sent to ' . $email . '. Our Finance team will reply about any refund within 7 working days.'
                : $this->__('Thank you. We have received your withdrawal request and will reply by email within 7 working days.'),
        ));
    }
}
