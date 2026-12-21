<?php
class MMD_Refund_Block_Adminhtml_Refundlead extends Mage_Adminhtml_Block_Widget_Grid_Container
{
    public function __construct()
    {
        $this->_controller = 'adminhtml_refundlead';
        $this->_blockGroup = 'mmd_refund';
        $this->_headerText = Mage::helper('mmd_refund')->__('Withdrawal & Refund Requests');
        parent::__construct();
        $this->_removeButton('add');
    }
}
