<?php
/** Email template edit form + a CC field under the subject. */
class MMD_EmailTemplates_Block_Adminhtml_Template_Form extends Mage_Adminhtml_Block_System_Email_Template_Edit_Form
{
    protected function _prepareForm()
    {
        // The parent consumes the form data kept after a failed save; read it first.
        $posted = Mage::getSingleton('adminhtml/session')->getData('email_template_form_data');
        parent::_prepareForm();
        $fieldset = $this->getForm()->getElement('base_fieldset');
        $fieldset->addField('cc_emails', 'text', array(
            'name'  => 'cc_emails',
            'label' => $this->__('CC'),
            'note'  => $this->__('Copied on every email sent with this template. Separate addresses with commas. Leave empty for no CC.'),
        ), 'template_subject');
        $value = is_array($posted) && array_key_exists('cc_emails', $posted)
            ? $posted['cc_emails'] : $this->getEmailTemplate()->getCcEmails();
        $this->getForm()->getElement('cc_emails')->setValue($value);
        return $this;
    }
}
