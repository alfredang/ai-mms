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
     * sales_quote_payment_import_data_before (frontend): keep the funding choices on the
     * payment (additional_information, copied to the order payment).
     *  - Funded-only SG cart, self- or company-sponsored (splitsFunding): the Funding Options choice
     *    is required (WSQ/CASL or IBF-STS); the Enhanced SFEC payment option (sfec, company carts
     *    only) is the SFEC claim.
     *  - Other SG carts with a funded course: the Enhanced SFEC checkbox.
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
        if ($helper->splitsFunding($quote)) {
            // Place Order posts the step again; a choice already saved stands if the post lacks it.
            $funding = (string) $input->getData(MMD_FundedPayment_Helper_Data::FUNDING_KEY);
            if ($funding === '') {
                $funding = $helper->fundingOption($payment);
            }
            if (!isset(MMD_FundedPayment_Helper_Data::FUNDING_OPTIONS[$funding])) {
                Mage::throwException($helper->__('Please choose a funding option.'));
            }
            $payment->setAdditionalInformation(MMD_FundedPayment_Helper_Data::FUNDING_KEY, $funding);
            if ((string) $input->getMethod() === 'sfec') {
                $payment->setAdditionalInformation(MMD_FundedPayment_Helper_Data::SFEC_KEY, 1);
            } else {
                $this->_dropInfo($payment, MMD_FundedPayment_Helper_Data::SFEC_KEY);
            }
            return;
        }
        $this->_dropInfo($payment, MMD_FundedPayment_Helper_Data::FUNDING_KEY);
        if ($input->getData(MMD_FundedPayment_Helper_Data::SFEC_KEY) && $helper->showsSfecCheckbox($quote)) {
            $payment->setAdditionalInformation(MMD_FundedPayment_Helper_Data::SFEC_KEY, 1);
        } else {
            $this->_dropInfo($payment, MMD_FundedPayment_Helper_Data::SFEC_KEY);
        }
    }

    /**
     * Drop one key from a payment's additional information. Magento's unsAdditionalInformation($key)
     * clears ALL of it when $key is not set, so calling it for the SFEC flag on an Invoice, PayNow or
     * bank-transfer payment erased the Funding Options choice (seen 2026-12-20: orders 100043045-48
     * reached the LMS with no fundingOption). Never call unsAdditionalInformation directly here.
     */
    private function _dropInfo($payment, $key)
    {
        if ($payment->hasAdditionalInformation($key)) {
            $payment->unsAdditionalInformation($key);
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
            $billing = $request->getPost('billing', []);
            $result = $reg->validate($mode, $posted, is_array($billing) && isset($billing['telephone']) ? $billing['telephone'] : null,
                $reg->needsLearner($mode) ? $reg->sfcClaimMax($quote) : null);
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
     * core_block_abstract_to_html_after:
     *  - SG checkout step 3 of a funded-only cart, self- or company-sponsored: the Funding Options
     *    section above the payment options, headed "Payment Options for the Nett Fee after Subsidy".
     *  - Wherever a payment info block is shown (admin order, invoice, order email): the funding
     *    option and "Enhanced SFEC: Yes" under the payment method (the second only when the
     *    method is not Enhanced SFEC itself).
     */
    public function appendSfecToPaymentInfo(Varien_Event_Observer $observer)
    {
        $block = $observer->getEvent()->getBlock();
        if ($block instanceof Mage_Checkout_Block_Onepage_Payment_Methods) {
            // Only the radios (methods.phtml, loaded into the step by AJAX); the page itself renders the
            // same block class as the empty <dl> they go into (payment/info.phtml).
            if (substr((string) $block->getTemplate(), -strlen('payment/methods.phtml')) === 'payment/methods.phtml') {
                $this->_prependFundingOptions($block, $observer->getEvent()->getTransport());
                $this->_appendDefaultMethod($block, $observer->getEvent()->getTransport());
            }
            return;
        }
        if (!$block instanceof Mage_Payment_Block_Info) {
            return;
        }
        try {
            $info = $block->getInfo();
        } catch (Exception $e) {
            return;
        }
        $helper = Mage::helper('mmd_fundedpayment');
        $html = '';
        $funding = $helper->fundingOption($info);
        if ($funding !== '') {
            $html .= '<div class="mmd-funding-option"><strong>' . $block->__('Funding') . ':</strong> '
                . $block->escapeHtml($block->__(MMD_FundedPayment_Helper_Data::FUNDING_LABELS[$funding])) . '</div>';
        }
        if ($helper->hasSfecClaim($info) && (string) $info->getMethod() !== 'sfec') {
            $html .= '<div class="mmd-enhanced-sfec"><strong>' . $block->__('Enhanced SFEC') . ':</strong> '
                . $block->__('Yes') . '</div>';
        }
        if ($html !== '') {
            $transport = $observer->getEvent()->getTransport();
            $transport->setHtml($transport->getHtml() . $html);
        }
    }

    /** The Funding Options section (mmd/fundedpayment/funding-options.phtml) before the payment radios. */
    protected function _prependFundingOptions(Mage_Core_Block_Abstract $block, Varien_Object $transport)
    {
        $quote = Mage::getSingleton('checkout/session')->getQuote();
        if (!Mage::helper('mmd_fundedpayment')->splitsFunding($quote)) {
            return;
        }
        // Read it first: Magento passes every block the same transport object, so rendering the
        // template below overwrites it.
        $methodsHtml = $transport->getHtml();
        $html = $block->getLayout()->createBlock('core/template')
            ->setTemplate('mmd/fundedpayment/funding-options.phtml')
            ->setQuote($quote)
            ->toHtml();
        $transport->setHtml($html . $methodsHtml);
    }

    /**
     * Carts with no funded course (SG, MY, GH): select the default payment option when none is chosen
     * yet (Helper_Data::defaultMethod, mmd/fundedpayment/default-method.phtml).
     */
    protected function _appendDefaultMethod(Mage_Core_Block_Abstract $block, Varien_Object $transport)
    {
        $code = Mage::helper('mmd_fundedpayment')->defaultMethod(Mage::getSingleton('checkout/session')->getQuote());
        if ($code === '') {
            return;
        }
        // Read it first: the transport object is shared (see _prependFundingOptions).
        $methodsHtml = $transport->getHtml();
        $html = $block->getLayout()->createBlock('core/template')
            ->setTemplate('mmd/fundedpayment/default-method.phtml')
            ->setMethodCode($code)
            ->toHtml();
        // Before the radios: methods.phtml ends with payment.init(), which runs the after-init functions.
        $transport->setHtml($html . $methodsHtml);
    }
}
