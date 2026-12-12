<?php
class MMD_EmailTemplates_Model_Observer
{
    /**
     * Add the template's CC list to the outgoing mail (aschroder_smtppro_template_before_send
     * and email_template_send_before). Only templates stored in core_email_template carry
     * a list; test sends from the edit page skip it.
     */
    public function applyCc(Varien_Event_Observer $observer)
    {
        try {
            $mail = $observer->getEvent()->getMail();
            $tpl  = $observer->getEvent()->getTemplate();
            if (!$mail instanceof Zend_Mail || !$tpl instanceof Varien_Object || $tpl->getIsTestSend()) {
                return;
            }
            $list = Mage::helper('mmd_emailtemplates')->ccList($tpl->getCcEmails());
            if (!$list) {
                return;
            }
            $have = array_map('strtolower', $mail->getRecipients());
            foreach ($list as $email) {
                if (!in_array($email, $have, true)) {
                    $mail->addCc($email);
                }
            }
        } catch (Exception $e) {
            Mage::logException($e);
        }
    }

    /** Store the CC field when an email template is saved on System > Email Templates. */
    public function saveCc(Varien_Event_Observer $observer)
    {
        $obj = $observer->getEvent()->getObject();
        if (!$obj instanceof Mage_Core_Model_Email_Template) {
            return;
        }
        $req = Mage::app()->getRequest();
        if ($req->getControllerName() !== 'system_email_template' || $req->getActionName() !== 'save') {
            return;
        }
        $obj->setCcEmails(Mage::helper('mmd_emailtemplates')->normalizeCc($req->getParam('cc_emails')));
    }
}
