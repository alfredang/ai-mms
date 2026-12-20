<?php
/**
 * Company Invoicing (code invoicing, RS_Invoicing).
 *  - SG cart or order of funded (TGS-) courses only, all self- or all company-sponsored
 *    (splitsFunding()): titled "Invoice for Nett Fee" with its own note
 *    (payment/invoicing/title_funded, customtext_funded), first of the payment options and
 *    selected by default (funding-options.phtml) (user request 2026-12-20).
 *  - SG cart or order of non-WSQ (C-) courses only: no note, as the configured one speaks of
 *    SWDA funding and Enhanced SFEC: no funding information for non-WSQ courses (user rule
 *    2026-12-20).
 *  - Every other case keeps the configured title, note and sort order.
 * Title and note follow the quote at checkout and the order afterwards (admin order view,
 * invoices, emails).
 */
class MMD_FundedPayment_Model_Invoicing extends RS_Invoicing_Model_Invoicing
{
    /** Set by isAvailable(), which Mage_Payment_Helper_Data::getStoreMethods calls before it reads sort_order. */
    protected $_nettFeeFirst = false;

    public function isAvailable($quote = null)
    {
        $this->_nettFeeFirst = $quote && Mage::helper('mmd_fundedpayment')->splitsFunding($quote);
        return parent::isAvailable($quote);
    }

    public function getConfigData($field, $storeId = null)
    {
        if ($field === 'sort_order' && $this->_nettFeeFirst) {
            return -1;
        }
        return parent::getConfigData($field, $storeId);
    }

    public function getTitle()
    {
        if ($this->_isNettFee()) {
            return (string) parent::getConfigData('title_funded');
        }
        return parent::getTitle();
    }

    public function getCustomText($addNl2Br = true)
    {
        $helper = Mage::helper('mmd_fundedpayment');
        if ($this->_isNettFee()) {
            $text = (string) parent::getConfigData('customtext_funded');
            return $addNl2Br ? nl2br($text) : $text;
        }
        if ($helper->isNonWsqOnly($helper->holderOf($this))) {
            return '';
        }
        return parent::getCustomText($addNl2Br);
    }

    protected function _isNettFee()
    {
        $helper = Mage::helper('mmd_fundedpayment');
        return $helper->splitsFunding($helper->holderOf($this))
            && trim((string) parent::getConfigData('title_funded')) !== '';
    }
}
