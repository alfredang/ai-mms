<?php
class MMD_WorkflowGuides_Adminhtml_WorkflowguidesController extends Mage_Adminhtml_Controller_Action
{
    protected function _isAllowed()
    {
        return Mage::helper('mmd_workflowguides')->isAllowed();
    }

    public function indexAction()
    {
        $this->loadLayout()
             ->_title($this->__('Agentic Workflows'));
        $this->renderLayout();
    }

    /**
     * Agentic Workflows → Registration → Email alerts and escalation: save the "workflow stopped" alert's To and Cc
     * lists and the trainer invitation's Cc list. Admin and Training Provider only.
     */
    public function saveRecipientsAction()
    {
        $back = array('guide' => 'registration', 'tab' => 'emails');
        if (!$this->getRequest()->isPost() || !$this->_validateFormKey()
            || !Mage::helper('mmd_rolemanager')->isRoleAllowed(array('admin', 'training_provider'))) {
            $this->_getSession()->addError($this->__('The lists were not saved.'));
            return $this->_redirect('*/*/index', $back);
        }
        $helper = Mage::helper('mmd_workflowguides/status');
        $fields = array(
            'alert_to'  => MMD_WorkflowGuides_Helper_Status::ALERT_TO_PATH,
            'alert_cc'  => MMD_WorkflowGuides_Helper_Status::ALERT_CC_PATH,
            'lms_alert_to' => MMD_WorkflowGuides_Helper_Status::LMS_ALERT_TO_PATH,
            'lms_alert_cc' => MMD_WorkflowGuides_Helper_Status::LMS_ALERT_CC_PATH,
            'invite_cc' => MMD_WorkflowGuides_Helper_Status::INVITE_CC_PATH,
            'order_copy' => MMD_WorkflowGuides_Helper_Status::ORDER_COPY_PATH,
        );
        $lists = array();
        foreach ($fields as $field => $path) {
            $raw   = (string) $this->getRequest()->getPost($field);
            $clean = $helper->cleanAddresses($raw);
            if (count($clean) !== count(array_filter(preg_split('/[,;\s]+/', $raw), 'strlen'))) {
                $this->_getSession()->addError($this->__('One of the addresses is not a valid email address. Nothing was saved.'));
                return $this->_redirect('*/*/index', $back);
            }
            // Magento splits the order copy list on a bare comma.
            $lists[$path] = implode($path === MMD_WorkflowGuides_Helper_Status::ORDER_COPY_PATH ? ',' : ', ', $clean);
        }
        foreach ($lists as $path => $value) {
            Mage::getModel('core/config')->saveConfig($path, $value, 'default', 0);
        }
        Mage::app()->getCacheInstance()->cleanType('config');
        $this->_getSession()->addSuccess($this->__('The email lists were saved.'));
        return $this->_redirect('*/*/index', $back);
    }
}
