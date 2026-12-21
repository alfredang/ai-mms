<?php
class MMD_Reschedule_Adminhtml_RescheduleleadController extends Mage_Adminhtml_Controller_Action
{
    protected function _isAllowed()
    {
        return Mage::getSingleton('admin/session')->isAllowed('admin/system/reschedule_leads');
    }

    public function indexAction()
    {
        $this->loadLayout()->_setActiveMenu('system/reschedule_leads')
            ->_title($this->__('System'))->_title($this->__('Class Reschedule Requests'));
        $this->_addContent($this->getLayout()->createBlock('mmd_reschedule/adminhtml_reschedulelead'));
        $this->renderLayout();
    }

    public function gridAction()
    {
        $this->loadLayout(false);
        $this->getResponse()->setBody(
            $this->getLayout()->createBlock('mmd_reschedule/adminhtml_reschedulelead_grid')->toHtml()
        );
    }

    /**
     * Reschedule Now: carry out a request that is still open (New, Pending or Failed) through the
     * Class Reschedule workflow (MMD_Reschedule_Model_Service): a non-WSQ class here, a WSQ class by
     * the LMS. Success sends the learner's confirmation, Cc the Finance and Operations teams.
     */
    public function approveAction()
    {
        $id   = (int) $this->getRequest()->getParam('id');
        $lead = Mage::getModel('mmd_reschedule/lead')->load($id);

        if (!$lead->getId()) {
            $this->_getSession()->addError($this->__('Request #%s not found.', $id));
            return $this->_redirect('*/*/');
        }
        if (in_array($lead->getStatus(), array('success', 'closed'), true)) {
            $this->_getSession()->addNotice($this->__('Request #%s is already %s.', $id, $lead->getStatus()));
            return $this->_redirect('*/*/');
        }
        // A WSQ request typed by hand has no class on record: the LMS finds its classes.
        if (!$lead->getIsWsq() && (!$lead->getRunId() || !$lead->getTargetRunId())) {
            $this->_getSession()->addError($this->__('Request #%s has no class or no new date on record (the learner typed the details): move the learner from the class page, then Close the request.', $id));
            return $this->_redirect('*/*/');
        }

        $status = Mage::getSingleton('mmd_reschedule/service')->process($lead);
        if ($status === 'success') {
            $this->_getSession()->addSuccess($this->__('Request #%s: rescheduled. %s', $id, $lead->getResultNote()));
        } else {
            $this->_getSession()->addError($this->__('Request #%s: %s. %s', $id, $status, $lead->getResultNote()));
        }
        $this->_redirect('*/*/');
    }

    /** Mark lead as closed (no action taken). */
    public function closeAction()
    {
        $id   = (int) $this->getRequest()->getParam('id');
        $lead = Mage::getModel('mmd_reschedule/lead')->load($id);

        if (!$lead->getId()) {
            $this->_getSession()->addError($this->__('Lead #%s not found.', $id));
            return $this->_redirect('*/*/');
        }

        $lead->setStatus('closed')->save();
        $this->_getSession()->addSuccess($this->__('Lead #%s closed.', $id));
        $this->_redirect('*/*/');
    }
}
