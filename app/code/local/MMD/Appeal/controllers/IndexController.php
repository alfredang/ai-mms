<?php
/** Assessment Appeal Form — the page /appeal/ (every site; SG's category page assessment-appeal-form.html
 *  shows the same form, mmd_appeal/form.phtml) and its handler appeal/index/post.
 *  Honeypot + Turnstile. User request 2026-12-20 (the form replaces the Google Form, on SG, MY and GH):
 *  asks the Google Form's questions too (time of assessment, name of assessor); each appeal is saved in
 *  mmd_appeal_lead, sent to the LMS and emailed To the Finance team, Cc the Operations team
 *  (MMD_Appeal_Helper_Data). */
class MMD_Appeal_IndexController extends Mage_Core_Controller_Front_Action
{
    public function indexAction()
    {
        $this->loadLayout();
        $this->_initLayoutMessages('core/session');
        $head = $this->getLayout()->getBlock('head');
        if ($head) {
            $head->setTitle($this->__('Assessment Appeal Form'));
        }
        $this->renderLayout();
    }

    public function postAction()
    {
        $session = Mage::getSingleton('core/session');
        if (empty($_SERVER['HTTP_REFERER']) || strpos((string) $_SERVER['HTTP_REFERER'], (string) $_SERVER['HTTP_HOST']) === false) { $this->_redirect('*/*/'); return; }
        $post = $this->getRequest()->getPost();
        if (!$post) { $this->_redirect('*/*/'); return; }
        $field = function ($key, $max) use ($post) {
            return mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($post[$key] ?? ''))), 0, $max);
        };
        $courseCode = $field('course_code', 64);
        // Back to the page the form was on (SG's category page or /appeal/), with its ?course= kept.
        $back = Mage::getUrl('appeal', $courseCode !== '' ? array('_query' => array('course' => $courseCode)) : array());
        try {
            if (!empty($post['hideit']) && trim((string) $post['hideit']) !== '') { Mage::throwException($this->__('Unable to submit your request. Please try again later.')); }
            $name       = $field('name', 255);
            $email      = $field('email', 255);
            $telephone  = $field('telephone', 64);
            $nric       = $field('nric', 32);
            $course     = $field('course', 255);
            $startDate  = $field('course_start_date', 64);
            $endDate    = $field('course_end_date', 64);
            $assessDate = $field('assessment_date', 10);
            $assessTime = $field('assessment_time', 5);
            $assessor   = $field('assessor_name', 255);
            $comment    = mb_substr(trim(str_replace(array("\r\n", "\r"), "\n", (string) ($post['comment'] ?? ''))), 0, 5000);
            if ($name === '' || !Zend_Validate::is($email, 'EmailAddress') || $telephone === '' || $nric === ''
                || $course === '' || $courseCode === '' || $startDate === '' || $assessDate === ''
                || $assessTime === '' || $assessor === '' || $comment === '') {
                Mage::throwException($this->__('Please complete all required fields.'));
            }
            $d = DateTime::createFromFormat('!Y-m-d', $assessDate);
            if (!$d || $d->format('Y-m-d') !== $assessDate || $assessDate > Mage::getModel('core/date')->date('Y-m-d')) {
                Mage::throwException($this->__('Please enter the date of your assessment (not a future date).'));
            }
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $assessTime)) {
                Mage::throwException($this->__('Please enter the time of your assessment.'));
            }
            $turnstile = Mage::helper('magentocaptcha/turnstile');
            if ($turnstile->isConfigured()) { $r = $turnstile->verify((string) ($post[MMD_MagentoCaptcha_Helper_Turnstile::TOKEN_FIELD] ?? ''), $turnstile->getRemoteIp()); if (empty($r['ok'])) { Mage::throwException($this->__('Spam check failed. Please refresh the page and try again.')); } }
            $lead = Mage::getModel('mmd_appeal/lead')->setStoreId(Mage::app()->getStore()->getId())->setStoreCode(Mage::app()->getStore()->getCode())
                ->setName($name)->setNric($nric)->setEmail($email)->setTelephone($telephone)
                ->setCourse($course)->setCourseCode($courseCode)->setCourseStartDate($startDate)->setCourseEndDate($endDate)
                ->setAssessmentDate($assessDate)->setAssessmentTime($assessTime)->setAssessorName($assessor)
                ->setMessage($comment)->setSource('assessment-appeal')->setIp($turnstile->getRemoteIp())
                ->setUserAgent(substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255))->setStatus('new')
                ->setLmsStatus('pending')->setCreatedAt(gmdate('Y-m-d H:i:s'))->save();
            // The appeal is saved: neither the LMS call nor the email may lose it or fail the page.
            $helper = Mage::helper('mmd_appeal');
            try { $helper->pushToLms($lead); } catch (Exception $e) { Mage::logException($e); }
            try { $helper->notifyStaff($lead); } catch (Exception $e) { Mage::logException($e); }
            $session->addSuccess($this->__('Thank you. Your appeal has been lodged. The Assessment Appeal Panel will review it and tell you the outcome within 2 weeks.'));
            $this->_redirectReferer($back);
            return;
        } catch (Mage_Core_Exception $e) { $session->addError($e->getMessage()); }
        catch (Exception $e) { Mage::logException($e); $session->addError($this->__('Unable to submit your request. Please try again later.')); }
        // Keep what the candidate typed; mmd_appeal/form.phtml fills the form in again (read once). Always back to
        // /appeal/: on SG's category page the form sits in a cached CMS block, which cannot show the refill.
        unset($post['hideit'], $post['form_key'], $post[MMD_MagentoCaptcha_Helper_Turnstile::TOKEN_FIELD]);
        $session->setAppealFormData($post);
        $this->getResponse()->setRedirect($back);
    }
}
