<?php
/** Email template edit page + a Send Test Email button. */
class MMD_EmailTemplates_Block_Adminhtml_Template_Edit extends Mage_Adminhtml_Block_System_Email_Template_Edit
{
    protected function _prepareLayout()
    {
        parent::_prepareLayout();
        $this->setChild('test_button', $this->getLayout()->createBlock('adminhtml/widget_button')->setData(array(
            'label'   => $this->__('Send Test Email'),
            'onclick' => 'templateControl.openTest();',
        )));
        return $this;
    }

    public function getTestButtonHtml()
    {
        return $this->getChildHtml('test_button');
    }

    public function getSendTestUrl()
    {
        return $this->getUrl('*/*/sendTest');
    }

    public function getTestRecipient()
    {
        $user = Mage::getSingleton('admin/session')->getUser();
        return $user ? (string) $user->getEmail() : '';
    }
}
