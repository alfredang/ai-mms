<?php
/**
 * The course registration (New Order) email: the parts the editable template cannot build itself
 * (user request 2026-12-18: a clean email like the class emails, one format per funding route).
 *
 * The template (core_email_template, one per site, migration 2019) reads these through the order
 * (MMD_Proforma_Model_Order getters):
 *   {{var order.getRegistrationDetailsHtml()}}  the "Your registration" card: courses, options, fees, buyer
 *   {{var order.getRegistrationFormsHtml()}}    the QR code + button of each funded course's form (SG)
 *   {{var order.getRegistrationPaynowQrUrl()}}  the PayNow QR picture (SG)
 *   {{if order.getIsSwdaPersonal()}} / getIsSwdaCompany() / getIsIbfPersonal() / getIsIbfCompany()
 *   {{if order.getIsGrantOrder()}} / getIsPaymentDue()
 *
 * Form links: the storefront writes this email the moment the order is placed, before the LMS has
 * the order, so each link names the order item, signed with the API key both systems hold. The LMS
 * checks the signature and opens the right form (SWDA / IBF, Personal / Company). Twin of ai-lms-tms
 * lib/orderIntake/storefrontLinkRule.ts: change both together.
 */
class MMD_Email_Helper_Registration extends Mage_Core_Helper_Abstract
{
    const SG_STORE = 'singapore';

    /** 32 hex characters of HMAC-SHA256 over "storefront-link:<kind>:<subject>" (kind: form | change | paynow). */
    public function signature($kind, $subject, $key = null)
    {
        $key = $key === null ? $this->apiKey() : (string) $key;
        if ($key === '') return '';
        return substr(hash_hmac('sha256', 'storefront-link:' . $kind . ':' . $subject, $key), 0, 32);
    }

    /** The LMS x-api-key this site sends orders with (same lookup as MMD_Courses_Model_LmsOrderPush). */
    public function apiKey()
    {
        foreach (array('mmd/lms_order_trigger/api_key', 'mmd/trainer_import/api_key') as $path) {
            $key = trim((string) Mage::getStoreConfig($path, 0));
            if ($key !== '') return $key;
        }
        return '';
    }

    public function lmsUrl()
    {
        return Mage::getSingleton('courses/lmsOrderPush')->lmsUrl();
    }

    /** True for the Singapore store, the only site with WSQ / IBF funded (TGS-) courses. */
    public function isSingapore($order)
    {
        return (string) Mage::app()->getStore($order->getStoreId())->getCode() === self::SG_STORE;
    }

    /** The funded (TGS-) course items of an SG order. */
    public function fundedItems($order)
    {
        if (!$this->isSingapore($order)) return array();
        $items = array();
        foreach ($order->getAllVisibleItems() as $item) {
            if (stripos((string) $item->getSku(), 'TGS-') === 0) $items[] = $item;
        }
        return $items;
    }

    /** swda_personal | swda_company | ibf_personal | ibf_company, or '' when the order has no funded course. */
    public function scheme($order)
    {
        if ($order->hasData('_mmd_registration_scheme')) return $order->getData('_mmd_registration_scheme');
        $scheme = '';
        $items = $this->fundedItems($order);
        if ($items) {
            $item = $items[0];
            $sponsorship = Mage::helper('proforma')->getItemSponsorship($item);
            $company = stripos($sponsorship, 'employer') !== false || stripos($sponsorship, 'company') !== false;
            $scheme = ($this->isIbf($item) ? 'ibf' : 'swda') . ($company ? '_company' : '_personal');
        }
        $order->setData('_mmd_registration_scheme', $scheme);
        return $scheme;
    }

    /** An IBF course carries the IBF badge; every other funded course is SWDA (WSQ, CASL). */
    public function isIbf($item)
    {
        return in_array('IBF', $this->itemBadges($item), true);
    }

    /** The funding badges (tags) of an order item's course: WSQ, IBF, SFEC, PSEA, UTAP, ... */
    public function itemBadges($item)
    {
        try {
            $product = Mage::getModel('catalog/product')->setId((int) $item->getProductId())->setSku((string) $item->getSku());
            return Mage::helper('mmd_courseimage')->getProductBadges($product);
        } catch (Throwable $e) {
            return array();
        }
    }

    /**
     * True when the order's funding route is $route ('personal' | 'company') and a funded course of
     * the order carries $badge. Gates the SFEC (company), PSEA and UTAP (personal) steps.
     */
    public function offers($order, $route, $badge)
    {
        if (substr($this->scheme($order), -strlen($route)) !== $route) return false;
        foreach ($this->fundedItems($order) as $item) {
            if (in_array($badge, $this->itemBadges($item), true)) return true;
        }
        return false;
    }

    /** The OurWorkforce course page (SFEC application) of the order's first funded course. */
    public function sfecCourseUrl($order)
    {
        $items = $this->fundedItems($order);
        return $items ? 'https://www.ourworkforce.gov.sg/course-directory/courses/' . rawurlencode((string) $items[0]->getSku()) : '';
    }

    /** False when the order was paid online at checkout (HitPay, Stripe, PayPal); the email then skips "how to pay". */
    public function isPaymentDue($order)
    {
        $method = (string) ($order->getPayment() ? $order->getPayment()->getMethod() : '');
        if (preg_match('/^(hitpay|stripe|paypal)/i', $method)) return false;
        return (float) $order->getGrandTotal() > 0 && (float) $order->getTotalPaid() < (float) $order->getGrandTotal();
    }

    /** The order total as text, e.g. "$763.00". */
    public function totalText($order)
    {
        return $order->formatPriceTxt($order->getGrandTotal());
    }

    /** Signed link to the LMS page that opens the order item's form, or ''. */
    public function formUrl($item)
    {
        $lms = $this->lmsUrl();
        $sig = $this->signature('form', (string) $item->getId());
        return $lms !== '' && $sig !== '' ? $lms . '/order-form/' . (int) $item->getId() . '?k=' . $sig : '';
    }

    public function formQrUrl($item)
    {
        $lms = $this->lmsUrl();
        $sig = $this->signature('form', (string) $item->getId());
        return $lms !== '' && $sig !== '' ? $lms . '/api/public/storefront-link?t=form&i=' . (int) $item->getId() . '&k=' . $sig . '&format=png' : '';
    }

    /** PayNow QR to the company UEN with the order number as reference (amount typed by the payer); static code otherwise. */
    public function payNowQrUrl($order)
    {
        $lms = $this->lmsUrl();
        $no  = (string) $order->getIncrementId();
        $sig = $this->signature('paynow', $no . ':0');
        if ($lms !== '' && $sig !== '' && preg_match('/^[A-Za-z0-9-]{1,25}$/', $no)) {
            return $lms . '/api/public/storefront-link?t=paynow&o=' . rawurlencode($no) . '&k=' . $sig . '&format=png';
        }
        return Mage::getBaseUrl(Mage_Core_Model_Store::URL_TYPE_MEDIA) . 'wysiwyg/paynow-tertiary-blue.png';
    }

    // ── HTML ────────────────────────────────────────────────────────────────

    /** The "Your registration" card: number, date, each course with its options and fee, totals, buyer, payment method. */
    public function detailsHtml($order)
    {
        $e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
        $row = function ($label, $value, $strong = false) use ($e) {
            return '<tr><td width="130" style="width:130px;padding:0 14px 4px 0;color:#6B7280;vertical-align:top;">' . $e($label) . '</td>'
                . '<td style="padding:0 0 4px;vertical-align:top;">' . ($strong ? '<strong>' . $value . '</strong>' : $value) . '</td></tr>';
        };
        $table = '<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="font-size:14px;line-height:22px;">';
        $label = '<p style="margin:0 0 6px;font-size:12px;font-weight:bold;letter-spacing:.5px;color:#6B7280;text-transform:uppercase;">';

        $funded = 0;
        $html  = '<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="background:#F7F9FC;border:1px solid #E3E8EF;border-radius:8px;">'
            . '<tr><td style="padding:14px 18px;font-size:14px;line-height:22px;">' . $label . 'Your registration</p>' . $table
            . $row('Registration No', $e($order->getIncrementId()), true)
            . $row('Registered on', $e($order->getCreatedAtStoreDate()->toString('d MMM yyyy, h:mm a')))
            . '</table>';

        foreach ($order->getAllVisibleItems() as $item) {
            $html .= '<div style="margin:12px 0 0;padding:12px 0 0;border-top:1px solid #E3E8EF;">' . $table
                . $row('Course', $e($item->getName()), true)
                . $row('Course Code', $e($item->getSku()));
            $opts = $item->getProductOptions();
            foreach ((is_array($opts) && !empty($opts['options']) ? $opts['options'] : array()) as $o) {
                $value = trim((string) ($o['print_value'] ?? ($o['value'] ?? '')));
                if ($value === '' || !isset($o['label'])) continue;
                $name = preg_replace('/\s*\(.*\)\s*$/', '', (string) $o['label']);
                $html .= $row(strlen($name) > 28 ? 'Message' : $name, nl2br($e($value)));
            }
            if ((float) $item->getQtyOrdered() > 1) $html .= $row('Learners', $e((float) $item->getQtyOrdered()));
            $fee = $this->itemFee($order, $item);
            if ($fee) {
                $html .= $row('Original course fee', $order->formatPriceTxt($fee['original']))
                    . $row('Course fee after ' . $fee['rate'] . '% subsidy', $order->formatPriceTxt($fee['net']))
                    . $row('GST (9%)', $order->formatPriceTxt($fee['gst']))
                    . $row('Final amount', $order->formatPriceTxt($fee['final']), true) . '</table></div>';
                $funded++;
            } else {
                $html .= $row('Course Fee', $order->formatPriceTxt($item->getRowTotal())) . '</table></div>';
            }
        }

        // One funded course: its Final amount is the order total, so the totals block would only repeat it.
        if (!($funded === 1 && count($order->getAllVisibleItems()) === 1)) {
            $html .= '<div style="margin:12px 0 0;padding:12px 0 0;border-top:1px solid #E3E8EF;">' . $table;
            if (!$funded) {
                $html .= $row('Subtotal', $order->formatPriceTxt($order->getSubtotal()));
                if (abs((float) $order->getDiscountAmount()) > 0.004) {
                    $html .= $row($order->getDiscountDescription() ? 'Discount (' . $order->getDiscountDescription() . ')' : 'Discount', $order->formatPriceTxt($order->getDiscountAmount()));
                }
            }
            if ((float) $order->getTaxAmount() > 0.004) {
                $html .= $row($this->isSingapore($order) ? 'GST' : 'Tax', $order->formatPriceTxt($order->getTaxAmount()));
            }
            $html .= $row('Total', $order->formatPriceTxt($order->getGrandTotal()), true) . '</table></div>';
        }

        $billing = $order->getBillingAddress();
        $html .= '<div style="margin:12px 0 0;padding:12px 0 0;border-top:1px solid #E3E8EF;">' . $table
            . $row('Name', $e($order->getCustomerName()));
        if ($billing && trim((string) $billing->getCompany()) !== '') $html .= $row('Company', $e($billing->getCompany()));
        $html .= $row('Email', $e($order->getCustomerEmail()));
        if ($billing && trim((string) $billing->getTelephone()) !== '') $html .= $row('Phone', $e($billing->getTelephone()));
        if ($order->getPayment()) {
            try {
                $html .= $row('Payment', $e($order->getPayment()->getMethodInstance()->getTitle()));
            } catch (Exception $ex) {}
            // Company-sponsored funded SG cart: the Funding Options choice; Enhanced SFEC is then a payment
            // option, so the Payment row already says it (user request 2026-12-19).
            $fp = Mage::helper('mmd_fundedpayment');
            $funding = $fp->fundingOption($order->getPayment());
            if ($funding !== '') {
                $html .= $row('Funding', $e(MMD_FundedPayment_Helper_Data::FUNDING_LABELS[$funding]));
            }
            // Enhanced SFEC, wherever checkout offered the box (SG mixed carts with a funded course; user rule 2026-12-19).
            $sfec = $fp->hasSfecClaim($order->getPayment());
            if ($funding === '' && ($sfec || $fp->canClaimSfec($order))) {
                $html .= $row('Enhanced SFEC', $sfec ? 'Yes, the company will claim the SkillsFuture Enterprise Credit (SFEC)' : 'No');
            }
        }
        // Self-sponsored funded learner (SG checkout step 2, user request 2026-12-20): the SkillsFuture Credit
        // answer, with the amount to claim on a Yes. No row for an order placed before the question.
        $usesSfc = $order->getData('mmd_learner_uses_sfc');
        if ($usesSfc !== null && $usesSfc !== '') {
            $sfcAmount = (float) $order->getData('mmd_learner_sfc_amount');
            $html .= $row('SkillsFuture Credit (SFC)', !(int) $usesSfc ? 'No'
                : ($sfcAmount > 0 ? 'Yes, ' . $order->formatPriceTxt($sfcAmount) . ' to claim' : 'Yes'));
        }
        $note = trim((string) $order->getCustomerNote());
        if ($note !== '') $html .= $row('Your message', nl2br($e($note)));
        $html .= '</table></div></td></tr></table>';
        return $html;
    }

    /**
     * Fee of one funded (TGS-) SG course, as the proforma: SG GST is 9% of the ORIGINAL list price,
     * so original = item GST / 0.09; the learner pays the subsidised fee (row total less discount)
     * plus that GST. Null when the course carries no subsidy (the plain Course Fee row is shown).
     */
    public function itemFee($order, $item)
    {
        if (!$this->isSingapore($order) || strncasecmp((string) $item->getSku(), 'TGS-', 4) !== 0) return null;
        $gst = round((float) $item->getTaxAmount(), 2);
        $net = round((float) $item->getRowTotal() - (float) $item->getDiscountAmount(), 2);
        if ($gst < 0.01) return null;
        $original = round($gst / 0.09, 2);
        if ($original - $net < 0.01) return null;
        return array('original' => $original, 'net' => $net, 'gst' => $gst, 'final' => round($net + $gst, 2),
            'rate' => (int) round((1 - $net / $original) * 100));
    }

    /** One card per funded course: the QR code of its form and a button that opens it. */
    public function formsHtml($order)
    {
        $e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
        $name = $this->formName($order);
        $items = $this->fundedItems($order);
        $html = '';
        foreach ($items as $item) {
            $url = $this->formUrl($item);
            if ($url === '') continue;
            $html .= '<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:10px 0 0;background:#F7F9FC;border:1px solid #E3E8EF;border-radius:8px;">'
                . '<tr><td width="150" style="padding:14px 0 14px 16px;vertical-align:middle;">'
                . '<img src="' . $e($this->formQrUrl($item)) . '" width="140" height="140" alt="QR code of the ' . $e($name) . '" style="display:block;border:0;width:140px;height:140px;"></td>'
                . '<td style="padding:14px 18px;font-size:14px;line-height:22px;vertical-align:middle;">'
                . '<p style="margin:0 0 4px;font-size:12px;font-weight:bold;letter-spacing:.5px;color:#6B7280;text-transform:uppercase;">' . $e($name) . '</p>'
                . (count($items) > 1 ? '<p style="margin:0 0 8px;"><strong>' . $e($item->getName()) . '</strong></p>' : '')
                . '<p style="margin:0 0 12px;">Scan the QR code with your phone, or open the form here:</p>'
                . '<table role="presentation" cellspacing="0" cellpadding="0" border="0"><tr><td align="center" bgcolor="#0B4F9C" style="border-radius:6px;">'
                . '<a href="' . $e($url) . '" style="display:inline-block;padding:10px 22px;font-size:14px;font-weight:bold;color:#FFFFFF;text-decoration:none;border-radius:6px;">Open the ' . $e($name) . '</a>'
                . '</td></tr></table></td></tr></table>';
        }
        return $html !== '' ? $html
            : '<p style="margin:10px 0 0;">We will email you the link to the ' . $e($name) . ' shortly.</p>';
    }

    public function formName($order)
    {
        $names = array('swda_personal' => 'SWDA Personal Form', 'swda_company' => 'SWDA Company Form',
            'ibf_personal' => 'IBF Personal Form', 'ibf_company' => 'IBF Company Form');
        return $names[$this->scheme($order)] ?? 'Enrolment Form';
    }
}
