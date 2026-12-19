<?php
/**
 * The IBF-STS funding method (code citrep, RS_Citrep). On SG, where the
 * company options show, it carries the company note (user rule 2026-12-19);
 * see MMD_FundedPayment_Helper_Data::companyNote().
 */
class MMD_FundedPayment_Model_Citrep extends RS_Citrep_Model_Citrep
{
    public function getCustomText($addNl2Br = true)
    {
        $helper = Mage::helper('mmd_fundedpayment');
        $note = $helper->companyNote($helper->holderOf($this), 'citrep');
        if ($note === null) {
            return parent::getCustomText($addNl2Br);
        }
        return $addNl2Br ? nl2br($note) : $note;
    }
}
