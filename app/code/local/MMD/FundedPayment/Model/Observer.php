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
     * TPG details and the learner rows of non-WSQ courses (MMD_FundedPayment_Helper_Registration)
     * and keep them on the quote; saveBilling saves the quote. Wrong or missing values answer the
     * step with the error and stop it.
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
        $posted = $request->getPost(MMD_FundedPayment_Helper_Registration::POST_KEY, []);
        $posted = is_array($posted) ? $posted : [];
        $errors = [];
        $data = [];
        if ($mode !== null) {
            $result = $reg->validate($mode, $posted);
            $errors = $result['errors'];
            $data = $result['data'];
        }
        // Non-WSQ courses, every site: one learner (name + email) per pax. No rows are asked of
        // a person registering only themself: the buyer is enrolled under the one name given.
        $learners = null;
        if (isset($posted['learners']) && is_array($posted['learners'])) {
            $learners = $reg->validateLearners($quote, $posted['learners']);
            $errors = array_merge($errors, $learners['errors']);
        }
        if ($errors) {
            $action->setFlag('', Mage_Core_Controller_Varien_Action::FLAG_NO_DISPATCH, true);
            $action->getResponse()
                ->setHeader('Content-type', 'application/json', true)
                ->setBody(Mage::helper('core')->jsonEncode(['error' => 1, 'message' => $errors]));
            return;
        }
        if ($learners) {
            $reg->storeLearners($quote, $learners['data']);
        } else {
            $reg->clearLearners($quote);
        }
        if ($mode === null) {
            return;
        }
        Mage::register('mmd_reg_company_name', isset($data['company_name']) ? $data['company_name'] : '', true);
        unset($data['company_name']);
        $quote->addData($data);
    }

    /**
     * sales_convert_quote_item_to_order_item: the learners named at step 2 for a non-WSQ course go
     * on the order item (the registration): product_options mmd_learners for class formation, and
     * a "Learners" line shown wherever the item's options are (order page, emails, invoice).
     * Never fails the order.
     */
    public function copyLearnersToOrderItem(Varien_Event_Observer $observer)
    {
        try {
            $item = $observer->getEvent()->getItem();
            $orderItem = $observer->getEvent()->getOrderItem();
            if (!$item instanceof Mage_Sales_Model_Quote_Item || !$orderItem) {
                return;
            }
            $reg = Mage::helper('mmd_fundedpayment/registration');
            $learners = array_slice($reg->quoteItemLearners($item), 0, max(1, (int) $item->getQty()));
            if (!$learners) {
                return;
            }
            $options = $orderItem->getProductOptions();
            $options = is_array($options) ? $options : [];
            $lines = [];
            foreach ($learners as $i => $l) {
                $lines[] = ($i + 1) . '. ' . $l['name'] . ' (' . $l['email'] . ')';
            }
            $options[MMD_FundedPayment_Helper_Registration::LEARNERS_OPTION] = $learners;
            $options['additional_options'][] = ['label' => $reg->__('Learners'), 'value' => implode("\n", $lines)];
            $orderItem->setProductOptions($options);
        } catch (Exception $e) {
            Mage::logException($e);
        }
    }

    /**
     * sales_convert_quote_item_to_order_item: an Employer-Sponsored funded course registered as a
     * Multinational Corporation or Public Institution on the course page keeps that as its Funding
     * Eligibility on the order item (order page, emails, invoice, the LMS feed's
     * facts.fundingEligibility); the price is the course's 50% value the page ticked
     * (MMD_FundedPayment_Helper_Data::fundingCompanyType, 2026-12-19). Never fails the order.
     */
    public function copyFundingCompanyType(Varien_Event_Observer $observer)
    {
        try {
            $item = $observer->getEvent()->getItem();
            $orderItem = $observer->getEvent()->getOrderItem();
            if (!$item instanceof Mage_Sales_Model_Quote_Item || !$orderItem) {
                return;
            }
            $type = Mage::helper('mmd_fundedpayment')->fundingCompanyType($item);
            if ($type === '') {
                return;
            }
            $options = $orderItem->getProductOptions();
            if (!is_array($options) || empty($options['options']) || !is_array($options['options'])) {
                return;
            }
            foreach ($options['options'] as $i => $o) {
                if (isset($o['label']) && stripos((string) $o['label'], 'Funding Eligibility') !== false) {
                    $options['options'][$i]['value'] = $type;
                    $options['options'][$i]['print_value'] = $type;
                }
            }
            $orderItem->setProductOptions($options);
        } catch (Exception $e) {
            Mage::logException($e);
        }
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
