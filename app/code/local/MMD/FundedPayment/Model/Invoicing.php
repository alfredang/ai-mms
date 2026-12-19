<?php
/**
 * Company Invoicing (code invoicing, RS_Invoicing). Its note
 * (payment/invoicing/customtext) speaks of SWDA funding and Enhanced SFEC, so on
 * SG a cart or order of non-WSQ (C-) courses only shows no note: no funding
 * information for non-WSQ courses (user rule 2026-12-20). Every other case keeps
 * the configured text. Follows the quote at checkout and the order afterwards
 * (admin order view, invoices, emails).
 */
class MMD_FundedPayment_Model_Invoicing extends RS_Invoicing_Model_Invoicing
{
    public function getCustomText($addNl2Br = true)
    {
        $helper = Mage::helper('mmd_fundedpayment');
        if ($helper->isNonWsqOnly($helper->holderOf($this))) {
            return '';
        }
        return parent::getCustomText($addNl2Br);
    }
}
