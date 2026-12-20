<?php
/**
 * HRD Corp Funding (code hrdcorp, user request 2026-12-20): the first payment option of a
 * company-sponsored registration on the Malaysia site, selected by default (Helper_Data::defaultMethod).
 * Malaysia only, whatever the config says; off until the MY site switches it on (payment/hrdcorp/active).
 * No payment is collected online: the Malaysia team invoices the company.
 */
class MMD_FundedPayment_Model_Hrdcorp extends Mage_Payment_Model_Method_Abstract
{
    protected $_code = 'hrdcorp';
    protected $_formBlockType = 'mmd_fundedpayment/form';
    protected $_infoBlockType = 'payment/info';
    protected $_canUseCheckout = true;
    protected $_canUseInternal = true;

    public function isAvailable($quote = null)
    {
        return $quote
            && Mage::helper('mmd_fundedpayment')->storeCode($quote) === MMD_FundedPayment_Helper_Data::MY_STORE_CODE
            && parent::isAvailable($quote);
    }

    public function getCustomText($addNl2Br = true)
    {
        $text = (string) $this->getConfigData('customtext');
        return $addNl2Br ? nl2br($text) : $text;
    }
}
