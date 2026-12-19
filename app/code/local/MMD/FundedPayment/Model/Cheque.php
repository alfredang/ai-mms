<?php
/**
 * The WSQ/CASL/SFC funding method (code cheque, RS_Cheque). On SG a
 * company-sponsored funded registration shows it as "WSQ/CASL Funding",
 * since SkillsFuture Credit is for individuals only, and where the company
 * options show it carries the company note (user rules 2026-12-19).
 * Title and note follow the quote at checkout and the order afterwards (admin
 * order view, invoices, emails); every other case keeps the configured values.
 */
class MMD_FundedPayment_Model_Cheque extends RS_Cheque_Model_Cheque
{
    public function getTitle()
    {
        $helper = Mage::helper('mmd_fundedpayment');
        $title = $helper->companyFundingTitle($helper->holderOf($this));
        return $title !== null ? $title : parent::getTitle();
    }

    public function getCustomText($addNl2Br = true)
    {
        $helper = Mage::helper('mmd_fundedpayment');
        $note = $helper->companyNote($helper->holderOf($this), 'cheque');
        if ($note === null) {
            return parent::getCustomText($addNl2Br);
        }
        return $addNl2Br ? nl2br($note) : $note;
    }
}
