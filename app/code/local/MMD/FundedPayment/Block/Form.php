<?php
/** Payment form of the FundedPayment methods (PSEA): the method's note, as the RS offline methods show theirs. */
class MMD_FundedPayment_Block_Form extends Mage_Payment_Block_Form
{
    protected function _construct()
    {
        parent::_construct();
        $this->setTemplate('rs_payment/form.phtml');
    }
}
