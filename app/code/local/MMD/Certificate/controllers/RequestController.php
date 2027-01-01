<?php
/**
 * Certificate Request form: the page /certificate/request/ and its handler (SG only; user request 2026-12-29).
 * Honeypot + Cloudflare Turnstile, as the Assessment Appeal Form. Saved first, then worked on
 * (MMD_Certificate_Model_RequestService). The answer is the same whatever was found, so the page never tells a
 * stranger who attended a class.
 */
class MMD_Certificate_RequestController extends Mage_Core_Controller_Front_Action
{
    public function preDispatch()
    {
        parent::preDispatch();
        // The forward comes back through this controller: let noRoute itself run, or it never ends.
        if (!Mage::helper('mmd_workflowguides/status')->isSg() && strtolower($this->getRequest()->getActionName()) !== 'noroute') {
            $this->setFlag('', self::FLAG_NO_DISPATCH, true);
            $this->_forward('noRoute');
        }
        return $this;
    }

    public function indexAction()
    {
        $this->loadLayout();
        $this->_initLayoutMessages('core/session');
        $head = $this->getLayout()->getBlock('head');
        if ($head) {
            $head->setTitle($this->__('Certificate Request'));
            $head->setDescription($this->__('Attended a course with us and need your certificate? Fill in this form and we email it to you.'));
        }
        $this->renderLayout();
    }

    public function postAction()
    {
        $session = Mage::getSingleton('core/session');
        $post    = $this->getRequest()->getPost();
        $host    = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if (!$post || $host === '' || strpos((string) ($_SERVER['HTTP_REFERER'] ?? ''), $host) === false) { $this->_redirect('*/*/'); return; }
        $field = function ($key, $max) use ($post) {
            $v = isset($post[$key]) && is_string($post[$key]) ? $post[$key] : '';
            return mb_substr(trim(preg_replace('/\s+/u', ' ', $v)), 0, $max);
        };
        try {
            if ($field('hideit', 10) !== '') { Mage::throwException($this->__('Unable to submit your request. Please try again later.')); }
            $f = array(
                'name'        => $field('name', 200),
                'email'       => strtolower($field('email', 200)),
                'course'      => $field('course', 255),
                'course_code' => strtoupper(str_replace(' ', '', $field('course_code', 64))),
                'start_date'  => $field('course_start_date', 10),
                'end_date'    => $field('course_end_date', 10),
            );
            if (in_array('', $f, true)) { Mage::throwException($this->__('Please complete all required fields.')); }
            if (!Zend_Validate::is($f['email'], 'EmailAddress')) { Mage::throwException($this->__('Please enter a valid email.')); }
            foreach (array('start_date', 'end_date') as $key) {
                $d = DateTime::createFromFormat('!Y-m-d', $f[$key]);
                if (!$d || $d->format('Y-m-d') !== $f[$key]) { Mage::throwException($this->__('Please enter the start and end dates of your course.')); }
            }
            if ($f['start_date'] > Mage::getModel('core/date')->date('Y-m-d')) { Mage::throwException($this->__('The course start date cannot be in the future.')); }
            if ($f['end_date'] < $f['start_date']) { Mage::throwException($this->__('The course end date cannot be before the start date.')); }
            $turnstile = Mage::helper('magentocaptcha/turnstile');
            if ($turnstile->isConfigured()) {
                $r = $turnstile->verify($field(MMD_MagentoCaptcha_Helper_Turnstile::TOKEN_FIELD, 4096), $turnstile->getRemoteIp());
                if (empty($r['ok'])) { Mage::throwException($this->__('Spam check failed. Please refresh the page and try again.')); }
            }
            $service = Mage::getModel('mmd_certificate/requestService');
            $id = $service->save($f + array('ip' => (string) $turnstile->getRemoteIp(), 'user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)));
            // The request is saved: nothing after this may lose it or fail the page (the hourly job carries on).
            try { $service->process($id); } catch (Throwable $e) { Mage::logException($e); }
            $session->addSuccess($this->__('Thank you. We have your request. Once we have matched it to your class, your certificate is emailed to the address registered for that class. Please check your spam folder too. If we cannot match it, our team will follow up with you.'));
            $this->_redirect('*/*/');
            return;
        } catch (Mage_Core_Exception $e) { $session->addError($e->getMessage()); }
        catch (Exception $e) { Mage::logException($e); $session->addError($this->__('Unable to submit your request. Please try again later.')); }
        // Keep what the learner typed; form.phtml fills it in again (read once).
        unset($post['hideit'], $post['form_key'], $post[MMD_MagentoCaptcha_Helper_Turnstile::TOKEN_FIELD]);
        $session->setCertificateRequestData($post);
        $this->_redirect('*/*/');
    }
}
