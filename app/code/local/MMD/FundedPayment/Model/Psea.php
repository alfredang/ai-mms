<?php
/**
 * PSEA (code psea, user request 2026-12-20): a payment option for the nett fee of an SG self-sponsored
 * funded cart whose every course carries the PSEA badge (Helper_Data::offersPsea). Its note links the MOE
 * PSEA Withdrawal Form and the /psea-submission/ page (MMD_Psea), where the learner sends the filled form;
 * that page emails it to the Finance team and keeps a copy in the PSEA folder on Google Drive.
 * Text and links are payment config (payment/psea/*, module config.xml).
 */
class MMD_FundedPayment_Model_Psea extends Mage_Payment_Model_Method_Abstract
{
    protected $_code = 'psea';
    protected $_formBlockType = 'mmd_fundedpayment/form';
    protected $_infoBlockType = 'payment/info';
    protected $_canUseCheckout = true;
    protected $_canUseInternal = true;

    public function isAvailable($quote = null)
    {
        return parent::isAvailable($quote) && $quote && Mage::helper('mmd_fundedpayment')->offersPsea($quote);
    }

    /** The note under the option, with the withdrawal form and submission page links filled in. */
    public function getCustomText($addNl2Br = true)
    {
        $helper = Mage::helper('mmd_fundedpayment');
        $holder = $helper->holderOf($this);
        $query = array();
        $codes = $holder ? $helper->fundedSkus($holder) : array();
        if ($codes) {
            $query['course'] = implode(', ', $codes);
        }
        $submit = Mage::getUrl('mmd_psea', array('_query' => $query, '_store' => $holder ? $holder->getStoreId() : null));
        $text = strtr((string) $this->getConfigData('customtext'), array(
            '{{form_url}}'       => htmlspecialchars((string) $this->getConfigData('form_url'), ENT_QUOTES, 'UTF-8'),
            '{{submission_url}}' => htmlspecialchars($submit, ENT_QUOTES, 'UTF-8'),
        ));
        return $addNl2Br ? nl2br($text) : $text;
    }
}
