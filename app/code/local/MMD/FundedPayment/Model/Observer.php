<?php

class MMD_FundedPayment_Model_Observer
{
    /**
     * payment_method_is_active (frontend): on SG, offer only the payment options
     * the cart allows (MMD_FundedPayment_Helper_Data::allowedMethods). The old
     * "Enhanced SFEC" radio (sfec) is never offered: it is a checkbox now.
     * Quote_Payment::importData runs the same check, so a hidden method cannot
     * be posted either.
     */
    public function filterFundedMethods(Varien_Event_Observer $observer)
    {
        $result = $observer->getEvent()->getResult();
        $method = $observer->getEvent()->getMethodInstance();
        $quote  = $observer->getEvent()->getQuote();

        if (!$result->isAvailable || !$quote || !$method
            || in_array($method->getCode(), MMD_FundedPayment_Helper_Data::METHODS_UNFILTERED, true)
        ) {
            return;
        }
        $allowed = Mage::helper('mmd_fundedpayment')->allowedMethods($quote);
        if ($allowed !== null && !in_array($method->getCode(), $allowed, true)) {
            $result->isAvailable = false;
        }
    }

    /**
     * sales_quote_payment_import_data_before (frontend): keep the Enhanced SFEC
     * checkbox on the payment (additional_information, copied to the order
     * payment). Only a company-sponsored funded SG cart can claim it.
     */
    public function importSfecClaim(Varien_Event_Observer $observer)
    {
        $payment = $observer->getEvent()->getPayment();
        $input   = $observer->getEvent()->getInput();
        if (!$payment || !$input) {
            return;
        }
        $helper = Mage::helper('mmd_fundedpayment');
        $quote  = $payment->getQuote();
        if (!$helper->isSgQuote($quote)) {
            return;
        }
        if ($input->getData(MMD_FundedPayment_Helper_Data::SFEC_KEY) && $helper->canClaimSfec($quote)) {
            $payment->setAdditionalInformation(MMD_FundedPayment_Helper_Data::SFEC_KEY, 1);
        } else {
            $payment->unsAdditionalInformation(MMD_FundedPayment_Helper_Data::SFEC_KEY);
        }
    }

    /**
     * controller_action_predispatch_checkout_onepage_savebilling (frontend): check the SG step-2
     * TPG details (MMD_FundedPayment_Helper_Registration) and keep them on the quote; saveBilling
     * saves the quote. Wrong or missing values answer the step with the error and stop it.
     */
    public function checkRegistrationDetails(Varien_Event_Observer $observer)
    {
        $action = $observer->getEvent()->getControllerAction();
        $request = $action->getRequest();
        $quote = Mage::getSingleton('checkout/session')->getQuote();
        $reg = Mage::helper('mmd_fundedpayment/registration');
        if (!$request->isPost() || !$quote->getId() || !$quote->hasItems()) {
            return;
        }
        $mode = $reg->mode($quote);
        if ($mode === null) {
            return;
        }
        $posted = $request->getPost(MMD_FundedPayment_Helper_Registration::POST_KEY, []);
        $result = $reg->validate($mode, is_array($posted) ? $posted : []);
        if ($result['errors']) {
            $action->setFlag('', Mage_Core_Controller_Varien_Action::FLAG_NO_DISPATCH, true);
            $action->getResponse()
                ->setHeader('Content-type', 'application/json', true)
                ->setBody(Mage::helper('core')->jsonEncode(['error' => 1, 'message' => $result['errors']]));
            return;
        }
        $data = $result['data'];
        Mage::register('mmd_reg_company_name', isset($data['company_name']) ? $data['company_name'] : '', true);
        unset($data['company_name']);
        $quote->addData($data);
    }

    /**
     * controller_action_postdispatch_checkout_onepage_savebilling (frontend): the funded SG
     * company name goes on the billing address (the order's company everywhere); a learner
     * registering as an individual for a funded course has no company. Runs after saveBilling,
     * so it also holds when the learner picked a saved address.
     */
    public function applyRegistrationCompany(Varien_Event_Observer $observer)
    {
        if (Mage::registry('mmd_reg_company_name') === null) {
            return;
        }
        $quote = Mage::getSingleton('checkout/session')->getQuote();
        $mode = Mage::helper('mmd_fundedpayment/registration')->mode($quote);
        if ($mode === null || $mode === MMD_FundedPayment_Helper_Registration::MODE_NON_WSQ
            || !Mage::getSingleton('checkout/session')->getStepData('billing', 'complete')
        ) {
            return;
        }
        $billing = $quote->getBillingAddress();
        $company = (string) Mage::registry('mmd_reg_company_name');
        if ($billing && $billing->getId() && (string) $billing->getCompany() !== $company) {
            $billing->setCompany($company)->save();
        }
    }

    /**
     * core_block_abstract_to_html_after: add "Enhanced SFEC: Yes" under the
     * payment method wherever a payment info block is shown (admin order,
     * invoice, order email), whatever the payment method.
     */
    public function appendSfecToPaymentInfo(Varien_Event_Observer $observer)
    {
        $block = $observer->getEvent()->getBlock();
        if (!$block instanceof Mage_Payment_Block_Info) {
            return;
        }
        try {
            $info = $block->getInfo();
        } catch (Exception $e) {
            return;
        }
        if (!Mage::helper('mmd_fundedpayment')->hasSfecClaim($info)) {
            return;
        }
        $transport = $observer->getEvent()->getTransport();
        $transport->setHtml($transport->getHtml()
            . '<div class="mmd-enhanced-sfec"><strong>' . $block->__('Enhanced SFEC') . ':</strong> '
            . $block->__('Yes') . '</div>');
    }
}
