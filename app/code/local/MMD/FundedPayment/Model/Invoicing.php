<?php
/**
 * Company Invoicing (code invoicing, RS_Invoicing).
 *  - SG cart or order of funded (TGS-) courses only, all self- or all company-sponsored
 *    (splitsFunding()): titled "Invoice for Nett Fee" with its own note
 *    (payment/invoicing/title_funded, customtext_funded), first of the payment options and
 *    selected by default (funding-options.phtml) (user request 2026-12-20).
 *  - Cart or order with no funded course, SG, MY and GH (fullInvoice()): titled "Invoice for Full
 *    Payment" with its own note (payment/invoicing/title_full, customtext_full), which carries no
 *    funding information (user rule 2026-12-20); first and selected by default when the cart is
 *    self-sponsored (defaultMethod(), default-method.phtml). A company-sponsored MY cart keeps
 *    "Company Invoicing" (user request 2026-12-20).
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
        $helper = Mage::helper('mmd_fundedpayment');
        $this->_nettFeeFirst = $quote && ($helper->splitsFunding($quote) || $helper->defaultMethod($quote) === $this->getCode());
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
        if ($this->_isFull()) {
            return (string) parent::getConfigData('title_full');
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
        if ($this->_isFull()) {
            $text = (string) parent::getConfigData('customtext_full');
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

    protected function _isFull()
    {
        $helper = Mage::helper('mmd_fundedpayment');
        $holder = $helper->holderOf($this);
        return $holder && $helper->fullInvoice($holder)
            && trim((string) parent::getConfigData('title_full')) !== '';
    }
}
