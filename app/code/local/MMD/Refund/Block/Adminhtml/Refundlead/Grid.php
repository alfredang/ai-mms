<?php
/** Class Management → Withdrawal & Refund Requests: every request sent on the Withdrawal Form
 *  (/class-withdrawal.html) and the Refund Request form (/refund-request.html, learner stays in the class). */
class MMD_Refund_Block_Adminhtml_Refundlead_Grid extends Mage_Adminhtml_Block_Widget_Grid
{
    public function __construct()
    {
        parent::__construct();
        $this->setId('refundLeadGrid');
        $this->setDefaultSort('created_at');
        $this->setDefaultDir('DESC');
        $this->setSaveParametersInSession(true);
        $this->setUseAjax(true);
    }

    protected function _prepareCollection()
    {
        $this->setCollection(Mage::getModel('mmd_refund/lead')->getCollection());
        return parent::_prepareCollection();
    }

    protected function _prepareColumns()
    {
        $h = Mage::helper('mmd_refund');
        $this->addColumn('lead_id', array('header' => $h->__('ID'), 'index' => 'lead_id', 'width' => 50));
        $this->addColumn('created_at', array('header' => $h->__('Submitted'), 'index' => 'created_at', 'type' => 'datetime', 'width' => 140));
        // source: class-withdrawal (and refund-request, its name before 2026-12-21) = Withdrawal Form;
        // refund-only = Refund Request form, no class change.
        $this->addColumn('source', array('header' => $h->__('Type'), 'index' => 'source', 'width' => 90, 'type' => 'options',
            'options' => array('class-withdrawal' => 'Withdrawal', 'refund-request' => 'Withdrawal', 'refund-only' => 'Refund only')));
        $this->addColumn('name', array('header' => $h->__('Name'), 'index' => 'name'));
        $this->addColumn('email', array('header' => $h->__('Email'), 'index' => 'email'));
        $this->addColumn('telephone', array('header' => $h->__('Phone'), 'index' => 'telephone', 'width' => 110));
        $this->addColumn('course_code', array('header' => $h->__('Code'), 'index' => 'course_code', 'width' => 90));
        $this->addColumn('course', array('header' => $h->__('Course Title'), 'index' => 'course'));
        $this->addColumn('class_ref', array('header' => $h->__('Class'), 'index' => 'class_ref', 'width' => 80));
        $this->addColumn('course_start_date', array('header' => $h->__('Start Date'), 'index' => 'course_start_date', 'width' => 90));
        // A WSQ withdrawal's record is the LMS's (Reschedule & Cancel → Website requests); the row here is what was sent.
        $this->addColumn('is_wsq', array('header' => $h->__('WSQ'), 'index' => 'is_wsq', 'width' => 55, 'type' => 'options',
            'options' => array(0 => 'No', 1 => 'Yes (record in the LMS)')));
        $this->addColumn('order_ref', array('header' => $h->__('Order / Invoice'), 'index' => 'order_ref', 'width' => 100));
        $this->addColumn('order_amount', array('header' => $h->__('Order Amount'), 'index' => 'order_amount', 'width' => 90));
        $this->addColumn('net_amount_paid', array('header' => $h->__('Net Paid'), 'index' => 'net_amount_paid', 'width' => 90));
        $this->addColumn('skillsfuture_claimed', array('header' => $h->__('SF Claimed'), 'index' => 'skillsfuture_claimed', 'width' => 90));
        $this->addColumn('refund_amount', array('header' => $h->__('Refund Amount'), 'index' => 'refund_amount', 'width' => 90));
        $this->addColumn('status', array('header' => $h->__('Status'), 'index' => 'status', 'width' => 90, 'type' => 'options',
            'options' => MMD_Refund_Model_Lead::statuses()));
        $this->addColumn('result_note', array('header' => $h->__('What Happened'), 'index' => 'result_note'));
        $this->addColumn('message', array('header' => $h->__('Reason'), 'index' => 'message', 'truncate' => 50));
        $this->addColumn('action', array(
            'header' => $h->__('Action'), 'width' => 150, 'type' => 'action', 'getter' => 'getId',
            'filter' => false, 'sortable' => false,
            'actions' => array(
                array('caption' => $h->__('Withdraw Now'), 'url' => array('base' => '*/*/approve'), 'field' => 'id'),
                array('caption' => $h->__('Close'), 'url' => array('base' => '*/*/close'), 'field' => 'id'),
            ),
        ));
        return parent::_prepareColumns();
    }

    public function getGridUrl() { return $this->getUrl('*/*/grid', array('_current' => true)); }
    public function getRowUrl($r) { return false; }
}
