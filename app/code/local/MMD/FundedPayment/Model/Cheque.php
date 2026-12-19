<?php
/**
 * The WSQ/CASL/SFC funding method (code cheque, RS_Cheque). On SG a
 * company-sponsored funded registration shows it as "WSQ/CASL Funding",
 * since SkillsFuture Credit is for individuals only (user rule 2026-12-19).
 * The title follows the quote at checkout and the order afterwards (admin
 * order view, invoices, emails); every other case keeps payment/cheque/title.
 */
class MMD_FundedPayment_Model_Cheque extends RS_Cheque_Model_Cheque
{
    public function getTitle()
    {
        try {
            $info = $this->getInfoInstance();
        } catch (Exception $e) {
            $info = null;
        }
        $holder = null;
        if ($info instanceof Mage_Sales_Model_Order_Payment) {
            $holder = $info->getOrder();
        } elseif ($info instanceof Mage_Sales_Model_Quote_Payment) {
            $holder = $info->getQuote();
        }
        $title = $holder ? Mage::helper('mmd_fundedpayment')->companyFundingTitle($holder) : null;
        return $title !== null ? $title : parent::getTitle();
    }
}
