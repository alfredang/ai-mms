<?php
/**
 * SG checkout payment rules (user rule 2026-12-19). The cart decides which
 * payment options the Funding/Payment step offers:
 *
 *   funded (TGS-) course, self-sponsored     -> WSQ/CASL/SFC, IBF-STS, Bank Transfer, PayNow, HitPay
 *   funded (TGS-) course, company-sponsored  -> the above + e-Invoice + Company Invoicing,
 *                                               plus the "Enhanced SFEC" checkbox
 *   non-WSQ (C-) courses only                -> e-Invoice, Company Invoicing, Bank Transfer, PayNow, HitPay
 *
 * Sponsorship is the course's "Sponsorship" custom option, read with the same
 * rule as MMD_Proforma_Helper_Data::isOrderSelfSponsored: self-sponsored when an
 * item says Self and none says Employer / Company / Organisation. A funded cart
 * with no sponsorship chosen gets the company list (every funded option open).
 * A mixed cart (TGS- + C-) follows the funded rules. MY / GH are not touched.
 * For a company-sponsored funded cart the cheque method is titled
 * "WSQ/CASL Funding" (no SFC): see companyFundingTitle().
 */
class MMD_FundedPayment_Helper_Data extends Mage_Core_Helper_Abstract
{
    /** SG store code (store codes are full names). */
    const SG_STORE_CODE = 'singapore';

    /** Payment additional_information key for the Enhanced SFEC checkbox. */
    const SFEC_KEY = 'enhanced_sfec';

    const METHODS_FUNDED_SELF    = ['cheque', 'citrep', 'bankpayment', 'cash', 'hitpay'];
    const METHODS_FUNDED_COMPANY = ['cheque', 'citrep', 'purchaseorder', 'invoicing', 'bankpayment', 'cash', 'hitpay'];
    const METHODS_NON_WSQ        = ['purchaseorder', 'invoicing', 'bankpayment', 'cash', 'hitpay'];

    /** Methods never filtered: Magento's zero-total method must stay usable. */
    const METHODS_UNFILTERED = ['free'];

    public function isSgQuote($quote)
    {
        return $quote && Mage::app()->getStore($quote->getStoreId())->getCode() === self::SG_STORE_CODE;
    }

    /**
     * @return array{funded: bool, sponsor: string} sponsor = 'self' | 'company' | ''
     */
    public function cartProfile($quote)
    {
        $funded = false;
        $self = false;
        $company = false;
        foreach ($quote->getAllVisibleItems() as $item) {
            if (stripos((string) $item->getSku(), 'TGS-') === 0) {
                $funded = true;
            }
            $sponsorship = $this->itemSponsorship($item);
            if (preg_match('/employer|company|organi[sz]ation/i', $sponsorship)) {
                $company = true;
            } elseif (stripos($sponsorship, 'self') !== false) {
                $self = true;
            }
        }
        $sponsor = $company ? 'company' : ($self ? 'self' : '');
        return ['funded' => $funded, 'sponsor' => $sponsor];
    }

    /**
     * Payment codes the SG checkout offers for this cart, or null when the
     * quote is not on SG (no filtering).
     */
    public function allowedMethods($quote)
    {
        if (!$this->isSgQuote($quote)) {
            return null;
        }
        $profile = $this->cartProfile($quote);
        if (!$profile['funded']) {
            return self::METHODS_NON_WSQ;
        }
        return $profile['sponsor'] === 'self' ? self::METHODS_FUNDED_SELF : self::METHODS_FUNDED_COMPANY;
    }

    /** The Enhanced SFEC checkbox is offered for a company-sponsored funded cart on SG. */
    public function canClaimSfec($quote)
    {
        if (!$this->isSgQuote($quote)) {
            return false;
        }
        $profile = $this->cartProfile($quote);
        return $profile['funded'] && $profile['sponsor'] === 'company';
    }

    /**
     * Title of the WSQ/CASL/SFC funding method (cheque) for a quote or order:
     * a company-sponsored funded SG registration cannot use SkillsFuture Credit
     * (individuals only), so it reads payment/cheque/title_company
     * ("WSQ/CASL Funding (Only for SWDA funded courses)", user rule 2026-12-19).
     * Returns null when the default title applies.
     */
    public function companyFundingTitle($holder)
    {
        if (!$holder || !$this->isSgQuote($holder)) {
            return null;
        }
        $profile = $this->cartProfile($holder);
        if (!$profile['funded'] || $profile['sponsor'] !== 'company') {
            return null;
        }
        $title = trim((string) Mage::getStoreConfig('payment/cheque/title_company', $holder->getStoreId()));
        return $title !== '' ? $title : null;
    }

    /** Did the learner tick Enhanced SFEC? Works on a quote or order payment. */
    public function hasSfecClaim($payment)
    {
        return $payment && (bool) $payment->getAdditionalInformation(self::SFEC_KEY);
    }

    /**
     * The "Sponsorship" custom-option value of a quote or order item, or ''.
     * cartProfile() therefore also works on an order (admin views, emails).
     */
    public function itemSponsorship($item)
    {
        if ($item instanceof Mage_Sales_Model_Order_Item) {
            return Mage::helper('proforma')->getItemSponsorship($item);
        }
        try {
            $options = Mage::helper('catalog/product_configuration')->getCustomOptions($item);
        } catch (Exception $e) {
            return '';
        }
        foreach ((array) $options as $o) {
            if (isset($o['label']) && stripos((string) $o['label'], 'Sponsorship') !== false) {
                $value = isset($o['print_value']) ? $o['print_value'] : (isset($o['value']) ? $o['value'] : '');
                return trim(strip_tags((string) $value));
            }
        }
        return '';
    }
}
