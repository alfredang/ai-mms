<?php
require_once Mage::getModuleDir('controllers', 'Mage_Adminhtml') . DS . 'System' . DS . 'Email' . DS . 'TemplateController.php';

/**
 * System > Email Templates, plus Send Test Email. Same controller name as the core
 * page, so it keeps the core ACL and the role allowlist entry.
 */
class MMD_EmailTemplates_Adminhtml_System_Email_TemplateController extends Mage_Adminhtml_System_Email_TemplateController
{
    /**
     * Send the template as it is in the editor (saved or not) to one address, with
     * "[TEST]" in the subject and sample data. The template's CC list is not copied.
     */
    public function sendTestAction()
    {
        $req = $this->getRequest();
        $out = array('ok' => false);
        try {
            if (!$req->isPost() || !$this->_validateFormKey()) {
                Mage::throwException($this->__('Invalid request. Reload the page and try again.'));
            }
            $to = trim((string) $req->getParam('to'));
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                Mage::throwException($this->__('Enter a valid email address.'));
            }
            $tpl = Mage::getModel('core/email_template');
            if ((int) $req->getParam('id')) {
                $tpl->load((int) $req->getParam('id'));
            }
            $code = (string) ($req->getParam('template_code') ?: $tpl->getTemplateCode());
            $tpl->setTemplateText((string) $req->getParam('template_text'))
                ->setTemplateStyles((string) $req->getParam('template_styles'))
                ->setTemplateSubject('[TEST] ' . (string) $req->getParam('template_subject'))
                ->setTemplateType((int) $req->getParam('type') === 1 ? Mage_Core_Model_Email_Template::TYPE_TEXT : Mage_Core_Model_Email_Template::TYPE_HTML)
                ->setIsTestSend(true);
            if (trim($tpl->getTemplateText()) === '') {
                Mage::throwException($this->__('The template content is empty.'));
            }
            $store = Mage::app()->getDefaultStoreView();
            $tpl->setDesignConfig(array('area' => 'frontend', 'store' => $store->getId()))
                ->setSenderName(Mage::getStoreConfig('trans_email/ident_general/name', $store))
                ->setSenderEmail(Mage::getStoreConfig('trans_email/ident_general/email', $store));
            if (!$tpl->send($to, null, $this->_sampleVariables($tpl, $code, $store))) {
                Mage::throwException($this->__('The email could not be sent. Check the mail log.'));
            }
            $out = array('ok' => true, 'message' => $this->__('Test email sent to %s.', $to));
        } catch (Exception $e) {
            $out['message'] = $e->getMessage();
        }
        $this->getResponse()->setHeader('Content-Type', 'application/json', true)->setBody(Mage::helper('core')->jsonEncode($out));
    }

    /** Sample data: the next class for the class emails, the latest registration for order emails. */
    protected function _sampleVariables($tpl, $code, $store)
    {
        $vars = array('store' => $store, 'code' => '123456', 'lead_name' => 'Test Learner', 'lead_type' => 'enquiry');
        $classMail = Mage::getModel('mmd_rolemanager/classLearnerMail');
        if ($classMail->isClassTemplate($code)) {
            return array_merge($vars, $classMail->sampleVariables($code));
        }
        if (strpos((string) $tpl->getTemplateText(), 'order') !== false) {
            $order = Mage::getModel('sales/order')->getCollection()->setOrder('entity_id', 'DESC')->setPageSize(1)->getFirstItem();
            if ($order->getId()) {
                $vars['order']   = $order;
                $vars['billing'] = $order->getBillingAddress();
                try {
                    $vars['payment_html'] = Mage::helper('payment')->getInfoBlock($order->getPayment())->setIsSecureMode(true)->toHtml();
                } catch (Exception $e) {
                    $vars['payment_html'] = '';
                }
            }
        }
        return $vars;
    }
}
