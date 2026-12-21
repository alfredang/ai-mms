<?php
class MMD_Refund_Adminhtml_RefundleadController extends Mage_Adminhtml_Controller_Action
{
    protected function _isAllowed()
    {
        return Mage::getSingleton('admin/session')->isAllowed('admin/system/refund_leads');
    }

    public function indexAction()
    {
        $this->loadLayout()->_setActiveMenu('system/refund_leads')
            ->_title($this->__('System'))->_title($this->__('Withdrawal & Refund Requests'));
        $this->_addContent($this->getLayout()->createBlock('mmd_refund/adminhtml_refundlead'));
        $this->renderLayout();
    }

    public function gridAction()
    {
        $this->loadLayout(false);
        $this->getResponse()->setBody($this->getLayout()->createBlock('mmd_refund/adminhtml_refundlead_grid')->toHtml());
    }

    /**
     * Withdraw Now: carry out a request that is still open (New, Pending or Failed) through the Class
     * Withdrawal workflow (MMD_Refund_Model_Service): a non-WSQ class here, a WSQ class by the LMS.
     * The outcome is emailed to the Finance team, Cc the Operations team; success also sends the
     * learner's confirmation.
     */
    public function approveAction()
    {
        $id   = (int) $this->getRequest()->getParam('id');
        $lead = Mage::getModel('mmd_refund/lead')->load($id);
        if (!$lead->getId()) {
            $this->_getSession()->addError($this->__('Request #%s not found.', $id));
            return $this->_redirect('*/*/');
        }
        if (in_array($lead->getStatus(), array('success', 'closed', 'reviewed'), true)) {
            $this->_getSession()->addNotice($this->__('Request #%s is already %s.', $id, $lead->getStatus()));
            return $this->_redirect('*/*/');
        }
        if ($lead->getSource() === 'refund-only') {
            $this->_getSession()->addNotice($this->__('Request #%s is a refund only: the learner stays in the class. Pay the refund, then Close the request.', $id));
            return $this->_redirect('*/*/');
        }
        if (!$lead->getRunId()) {
            $this->_getSession()->addError($this->__('Request #%s has no class on record (the learner typed the details): remove the learner from the class page, then Close the request.', $id));
            return $this->_redirect('*/*/');
        }
        $service = Mage::getSingleton('mmd_refund/service');
        $status  = $service->process($lead);
        if ($status === 'success') {
            $service->notifyStaff($lead);
            $this->_getSession()->addSuccess($this->__('Request #%s: withdrawn. %s', $id, $lead->getResultNote()));
        } else {
            $this->_getSession()->addError($this->__('Request #%s: %s. %s', $id, $status, $lead->getResultNote()));
        }
        $this->_redirect('*/*/');
    }

    /** Mark a request closed (handled by hand, or nothing to do). */
    public function closeAction()
    {
        $id   = (int) $this->getRequest()->getParam('id');
        $lead = Mage::getModel('mmd_refund/lead')->load($id);
        if (!$lead->getId()) {
            $this->_getSession()->addError($this->__('Request #%s not found.', $id));
            return $this->_redirect('*/*/');
        }
        $lead->setStatus('closed')->save();
        $this->_getSession()->addSuccess($this->__('Request #%s closed.', $id));
        $this->_redirect('*/*/');
    }
}
