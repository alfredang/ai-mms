<?php
/**
 * SG checkout payment rules (user rules 2026-12-19). The cart decides which
 * payment options the Funding/Payment step offers:
 *
 *   funded (TGS-) courses only, all self-sponsored    -> two sections (user request 2026-12-20):
 *                                                        Funding Options: WSQ/CASL or IBF-STS Funding, picked
 *                                                        from the courses (fundingOption, splitsFunding());
 *                                                        Payment Options for the Nett Fee after Subsidy:
 *                                                        Invoice for Nett Fee, PSEA (offersPsea()), Bank
 *                                                        Transfer, PayNow, HitPay
 *   funded (TGS-) courses only, all company-sponsored -> two sections (user request 2026-12-19):
 *                                                        Funding Options: WSQ/CASL or IBF-STS Funding, picked
 *                                                        from the courses (fundingOption, splitsFunding());
 *                                                        Payment Options for the Nett Fee after Subsidy: Invoice
 *                                                        for Nett Fee, Enhanced SFEC (the sfec method), e-Invoice,
 *                                                        Bank Transfer, PayNow, HitPay
 *   (both: Invoice for Nett Fee = the invoicing method, first and selected by default,
 *   user request 2026-12-20; MMD_FundedPayment_Model_Invoicing)
 *   non-WSQ (C-) courses only, all self-sponsored     -> Invoice for Full Payment (first, selected), Bank
 *                                                        Transfer, PayNow, HitPay (user request 2026-12-20)
 *   non-WSQ (C-) courses only, any other sponsorship  -> e-Invoice, Invoice for Full Payment, Bank Transfer,
 *                                                        PayNow, HitPay
 *   (Invoice for Full Payment = the invoicing method on a cart with no funded course: fullInvoice())
 *   mixed or any other cart (self + company items,    -> every option (METHODS_ALL) plus the checkbox
 *   TGS- + C- items, no sponsorship chosen)
 *
 * Sponsorship is each item's "Sponsorship" custom option: Employer / Company /
 * Organisation = company, Self = self, anything else (none chosen) = other.
 *
 * MY and GH sell non-WSQ courses only (user request 2026-12-20):
 *   GH: the site's own options, unfiltered; invoicing is Invoice for Full Payment, first and selected
 *       for a self-sponsored cart.
 *   MY self-sponsored    -> Invoice for Full Payment (selected), DuitNow QR (bankpay), Bank Transfer, card
 *   MY company-sponsored -> HRD Corp Funding (hrdcorp, selected), Company Invoicing, Bank Transfer, card
 *   MY mixed / none chosen -> all of the above
 *   Only the options switched on in the MY site's own payment settings show; "Registration only"
 *   (registration) is never filtered, so MY is unchanged until its settings are switched over.
 *
 * The cheque method is titled "WSQ/CASL Funding"
 * (no SFC) only when every item is company-sponsored: see companyFundingTitle().
 * Where the company options show, WSQ/CASL and IBF-STS carry a company note:
 * see companyNote().
 */
class MMD_FundedPayment_Helper_Data extends Mage_Core_Helper_Abstract
{
    /** SG store code (store codes are full names). */
    const SG_STORE_CODE = 'singapore';
    const MY_STORE_CODE = 'malaysia';
    const GH_STORE_CODE = 'ghana';

    /**
     * Payment additional_information key for the Enhanced SFEC claim: the checkbox of a mixed
     * cart, or the Enhanced SFEC payment option (sfec) of a company-sponsored funded cart.
     */
    const SFEC_KEY = 'enhanced_sfec';

    /**
     * Funded-only cart, self- or company-sponsored (splitsFunding()): the Funding Options choice, kept
     * in payment additional_information. Each option names the funding payment code it stands for (the
     * code a mixed cart pays with), sent to the LMS as facts.fundingOption. The labels carry no
     * bracketed note (user request 2026-12-20).
     */
    const FUNDING_KEY = 'funding_option';
    const FUNDING_OPTIONS = ['wsq' => 'cheque', 'ibf' => 'citrep'];
    const FUNDING_LABELS = ['wsq' => 'WSQ/CASL Funding', 'ibf' => 'IBF-STS Funding'];

    /**
     * Employer-Sponsored funded course, company type Multinational Corporation / Public
     * Institution (course page, user request 2026-12-19): priced at 50% for now by ticking the
     * course's own "Singaporean below 40" Funding Eligibility value (key in funding-company-type.phtml).
     * "Government Agency" was the first label of Public Institution; a cart item saved with it reads
     * as Public Institution.
     */
    const COMPANY_TYPE_VALUE = 'below40';
    const COMPANY_TYPES = ['Multinational Corporation', 'Public Institution'];
    const COMPANY_TYPE_RENAMED = ['Government Agency' => 'Public Institution'];

    /** Payment for the fee; the funding is chosen apart (FUNDING_OPTIONS). */
    const METHODS_FUNDED_SELF    = ['invoicing', 'psea', 'bankpayment', 'cash', 'hitpay'];
    /** Payment for the net fee; the funding is chosen apart (FUNDING_OPTIONS). */
    const METHODS_FUNDED_COMPANY = ['sfec', 'purchaseorder', 'invoicing', 'bankpayment', 'cash', 'hitpay'];
    const METHODS_NON_WSQ        = ['purchaseorder', 'invoicing', 'bankpayment', 'cash', 'hitpay'];
    const METHODS_NON_WSQ_SELF   = ['invoicing', 'bankpayment', 'cash', 'hitpay'];
    /** MY: the card option is whichever gateway the site has switched on. */
    const METHODS_MY_SELF        = ['invoicing', 'bankpay', 'bankpayment', 'hitpay', 'stripe_payments'];
    const METHODS_MY_COMPANY     = ['hrdcorp', 'invoicing', 'bankpayment', 'hitpay', 'stripe_payments'];
    /** Mixed or any other cart: every SG payment option. */
    const METHODS_ALL            = ['cheque', 'citrep', 'purchaseorder', 'invoicing', 'bankpayment', 'cash', 'hitpay'];

    /** Methods never filtered: Magento's zero-total method must stay usable. */
    /** MY's "Registration only" (registration) too: it shows for as long as the MY site keeps it switched on. */
    const METHODS_UNFILTERED = ['free', 'registration'];

    /** Store code of a quote or order ('singapore', 'malaysia', 'ghana'), or ''. */
    public function storeCode($holder)
    {
        return $holder ? (string) Mage::app()->getStore($holder->getStoreId())->getCode() : '';
    }

    public function isSgQuote($quote)
    {
        return $this->storeCode($quote) === self::SG_STORE_CODE;
    }

    /**
     * @return array{funded: bool, nonFunded: bool, sponsor: string}
     *         sponsor = 'self' | 'company' when every item says so, else 'mixed'
     */
    public function cartProfile($quote)
    {
        $funded = false;
        $nonFunded = false;
        $kinds = [];
        foreach ($quote->getAllVisibleItems() as $item) {
            if (stripos((string) $item->getSku(), 'TGS-') === 0) {
                $funded = true;
            } else {
                $nonFunded = true;
            }
            $sponsorship = $this->itemSponsorship($item);
            if (preg_match('/employer|company|organi[sz]ation/i', $sponsorship)) {
                $kinds['company'] = true;
            } elseif (stripos($sponsorship, 'self') !== false) {
                $kinds['self'] = true;
            } else {
                $kinds['other'] = true;
            }
        }
        $sponsor = count($kinds) === 1 && !isset($kinds['other']) ? key($kinds) : 'mixed';
        return ['funded' => $funded, 'nonFunded' => $nonFunded, 'sponsor' => $sponsor];
    }

    /**
     * Payment codes the checkout offers for this cart, or null when the site does not filter (GH).
     */
    public function allowedMethods($quote)
    {
        $store = $this->storeCode($quote);
        if ($store === self::MY_STORE_CODE) {
            $sponsor = $this->cartProfile($quote)['sponsor'];
            if ($sponsor === 'self') {
                return self::METHODS_MY_SELF;
            }
            if ($sponsor === 'company') {
                return self::METHODS_MY_COMPANY;
            }
            return array_values(array_unique(array_merge(self::METHODS_MY_COMPANY, self::METHODS_MY_SELF)));
        }
        if ($store !== self::SG_STORE_CODE) {
            return null;
        }
        $profile = $this->cartProfile($quote);
        if (!$profile['funded']) {
            return $profile['sponsor'] === 'self' ? self::METHODS_NON_WSQ_SELF : self::METHODS_NON_WSQ;
        }
        if (!$profile['nonFunded'] && $profile['sponsor'] === 'self') {
            return self::METHODS_FUNDED_SELF;
        }
        if (!$profile['nonFunded'] && $profile['sponsor'] === 'company') {
            return self::METHODS_FUNDED_COMPANY;
        }
        return self::METHODS_ALL;
    }

    /**
     * The invoicing method is "Invoice for Full Payment" (user request 2026-12-20): a cart or order
     * with no funded (TGS-) course on SG, MY or GH. On MY a company-sponsored one keeps
     * "Company Invoicing", next to HRD Corp Funding.
     */
    public function fullInvoice($holder)
    {
        $store = $this->storeCode($holder);
        if (!in_array($store, [self::SG_STORE_CODE, self::MY_STORE_CODE, self::GH_STORE_CODE], true)) {
            return false;
        }
        $profile = $this->cartProfile($holder);
        return !$profile['funded'] && !($store === self::MY_STORE_CODE && $profile['sponsor'] === 'company');
    }

    /**
     * The payment option step 3 selects when none is chosen yet, or '': Invoice for Full Payment for a
     * self-sponsored cart with no funded course (SG, MY, GH), HRD Corp Funding for a company-sponsored
     * MY cart (user request 2026-12-20). The funded-only SG carts set theirs in funding-options.phtml.
     */
    public function defaultMethod($quote)
    {
        $store = $this->storeCode($quote);
        if (!in_array($store, [self::SG_STORE_CODE, self::MY_STORE_CODE, self::GH_STORE_CODE], true)) {
            return '';
        }
        $profile = $this->cartProfile($quote);
        if ($profile['funded']) {
            return '';
        }
        if ($profile['sponsor'] === 'self') {
            return 'invoicing';
        }
        return $store === self::MY_STORE_CODE && $profile['sponsor'] === 'company' ? 'hrdcorp' : '';
    }

    /**
     * Enhanced SFEC can be claimed: on SG, any cart with a funded course except an
     * all-self-sponsored funded-only cart. A company-sponsored funded cart claims it with the
     * Enhanced SFEC payment option (splitsFunding()); any other such cart with the checkbox
     * (showsSfecCheckbox()).
     */
    public function canClaimSfec($quote)
    {
        if (!$this->isSgQuote($quote)) {
            return false;
        }
        $profile = $this->cartProfile($quote);
        return $profile['funded'] && ($profile['nonFunded'] || $profile['sponsor'] !== 'self');
    }

    /** The Enhanced SFEC checkbox under the payment options (mixed SG carts with a funded course). */
    public function showsSfecCheckbox($quote)
    {
        return $this->canClaimSfec($quote) && !$this->splitsFunding($quote);
    }

    /**
     * SG cart (or order) of funded (TGS-) courses only, all self-sponsored or all company-sponsored:
     * step 3 has two sections, Funding Options and "Payment Options for the Nett Fee after Subsidy"
     * (user requests 2026-12-19, self and heading 2026-12-20).
     */
    public function splitsFunding($holder)
    {
        if (!$holder || !$this->isSgQuote($holder)) {
            return false;
        }
        $profile = $this->cartProfile($holder);
        return $profile['funded'] && !$profile['nonFunded'] && in_array($profile['sponsor'], ['self', 'company'], true);
    }

    /**
     * The funding option the step selects, from the course type (user request 2026-12-20): IBF-STS
     * when every course carries the IBF badge, else WSQ/CASL. The learner can still change it.
     */
    public function defaultFundingOption($quote)
    {
        $badges = Mage::helper('mmd_courseimage');
        foreach ($quote->getAllVisibleItems() as $item) {
            $product = $item->getProduct();
            if (!$product || !in_array('IBF', $badges->getProductBadges($product), true)) {
                return 'wsq';
            }
        }
        return 'ibf';
    }

    /**
     * PSEA is a payment option (MMD_FundedPayment_Model_Psea, user request 2026-12-20): SG funded-only cart,
     * all self-sponsored, and every course carries the PSEA badge (WSQ and CASL courses do; IBF courses do not).
     */
    public function offersPsea($quote)
    {
        if (!$this->splitsFunding($quote) || $this->cartProfile($quote)['sponsor'] !== 'self') {
            return false;
        }
        $badges = Mage::helper('mmd_courseimage');
        foreach ($quote->getAllVisibleItems() as $item) {
            $product = $item->getProduct();
            if (!$product || !in_array('PSEA', $badges->getProductBadges($product), true)) {
                return false;
            }
        }
        return true;
    }

    /** The funded (TGS-) course codes of a quote or order, in cart order, without repeats. */
    public function fundedSkus($holder)
    {
        $out = array();
        foreach ($holder->getAllVisibleItems() as $item) {
            $sku = trim((string) $item->getSku());
            if (stripos($sku, 'TGS-') === 0 && !in_array($sku, $out, true)) {
                $out[] = $sku;
            }
        }
        return $out;
    }

    /** The Funding Options choice on a quote or order payment ('wsq' / 'ibf'), or ''. */
    public function fundingOption($payment)
    {
        $key = $payment ? (string) $payment->getAdditionalInformation(self::FUNDING_KEY) : '';
        return isset(self::FUNDING_OPTIONS[$key]) ? $key : '';
    }

    /**
     * Title of the WSQ/CASL/SFC funding method (cheque) for a quote or order:
     * when every item is company-sponsored, SkillsFuture Credit (individuals
     * only) cannot apply, so it reads payment/cheque/title_company
     * ("WSQ/CASL Funding (Only for SWDA funded courses)", user rule 2026-12-19).
     * A mixed cart keeps the default title. Returns null when the default applies.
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

    /**
     * The quote or order behind a payment method instance (quote at checkout,
     * order afterwards: admin order view, invoices, emails), or null.
     */
    public function holderOf(Mage_Payment_Model_Method_Abstract $method)
    {
        try {
            $info = $method->getInfoInstance();
        } catch (Exception $e) {
            return null;
        }
        if ($info instanceof Mage_Sales_Model_Order_Payment) {
            return $info->getOrder();
        }
        if ($info instanceof Mage_Sales_Model_Quote_Payment) {
            return $info->getQuote();
        }
        return null;
    }

    /**
     * SG cart (or order) of non-WSQ (C-) courses only: it shows no funding information
     * (user rule 2026-12-20), e.g. no Company Invoicing note (MMD_FundedPayment_Model_Invoicing).
     */
    public function isNonWsqOnly($holder)
    {
        if (!$holder || !$this->isSgQuote($holder)) {
            return false;
        }
        $profile = $this->cartProfile($holder);
        return $profile['nonFunded'] && !$profile['funded'];
    }

    /**
     * Company note under the WSQ/CASL (cheque) or IBF-STS (citrep) option:
     * payment/<code>/customtext_company, shown where the company options are
     * offered (any funded SG cart except an all-self-sponsored funded-only one;
     * user rule 2026-12-19). Returns null when the method's own text applies.
     */
    public function companyNote($holder, $code)
    {
        if (!$holder || !$this->canClaimSfec($holder)) {
            return null;
        }
        $text = trim((string) Mage::getStoreConfig('payment/' . $code . '/customtext_company', $holder->getStoreId()));
        return $text !== '' ? $text : null;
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

    /**
     * "Multinational Corporation" / "Public Institution" when this funded (TGS-) cart item was
     * registered Employer-Sponsored under that company type on the course page
     * (mmd_funding[company_type] in its buy request), else ''. The cart, the order and the LMS
     * feed then show it as the item's Funding Eligibility. Pass $sponsorship when the caller is
     * building the item's option list (itemSponsorship() reads that list).
     */
    public function fundingCompanyType($item, $sponsorship = null)
    {
        if (!$item instanceof Mage_Sales_Model_Quote_Item_Abstract || stripos((string) $item->getSku(), 'TGS-') !== 0) {
            return '';
        }
        $funding = $item->getBuyRequest()->getData('mmd_funding');
        $type = is_array($funding) && isset($funding['company_type']) ? (string) $funding['company_type'] : '';
        if (isset(self::COMPANY_TYPE_RENAMED[$type])) {
            $type = self::COMPANY_TYPE_RENAMED[$type];
        }
        if (!in_array($type, self::COMPANY_TYPES, true)
            || !preg_match('/employer|company|organi[sz]ation/i', $sponsorship !== null ? (string) $sponsorship : $this->itemSponsorship($item))) {
            return '';
        }
        return $type;
    }
}
