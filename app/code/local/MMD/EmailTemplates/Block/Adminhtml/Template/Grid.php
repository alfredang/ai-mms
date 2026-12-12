<?php
/** Email templates grid + a CC column after the subject. */
class MMD_EmailTemplates_Block_Adminhtml_Template_Grid extends Mage_Adminhtml_Block_System_Email_Template_Grid
{
    protected function _prepareColumns()
    {
        parent::_prepareColumns();
        $this->addColumnAfter('cc_emails', array(
            'header' => $this->__('CC'),
            'index'  => 'cc_emails',
        ), 'subject');
        $this->sortColumnsByOrder();
        return $this;
    }
}
