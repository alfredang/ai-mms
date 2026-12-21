<?php
/**
 * SG checkout step 2 by cart (user request 2026-12-19): the details TPG enrolment and the
 * grant application need, asked for at registration.
 *
 *   funded (TGS-) items, all self-sponsored (or none chosen) -> "Learner Details for SWDA/IBF Funding
 *       Application": no Company field; NRIC/FIN, date of birth, nationality (default Singaporean),
 *       highest education level, Singapore mobile and "Will you use SkillsFuture Credit?" (No by
 *       default), all required: with them the LMS enrols the learner without the SWDA Personal Form
 *   funded (TGS-) items, all company-sponsored -> "Company Contact Person Info and Company Details":
 *       Company Name and UEN required, Address reads "Company Address"
 *   funded items with both sponsorships -> "Learner and Company Details": both sets
 *   any non-WSQ (C-) item, alone or with funded items -> "Learner Details", the standard fields
 *       (user rule 2026-12-19: a TGS- + C- cart is a non-WSQ cart in step 2 and keeps every
 *       payment option); with no funded item, step 3 reads "Payment Information"
 *
 * The sponsorship of a funded item is its "Sponsorship" custom option (see
 * MMD_FundedPayment_Helper_Data::itemSponsorship). The values are kept on the quote and copied to
 * the order (migration 2024), then sent to the LMS with the order. The checks match the LMS's
 * SWDA forms (ai-lms-tms lib/forms/swdaFieldRules.ts, lib/learner/enrolmentDetailRules.ts), and the
 * nationality values are the LMS's own. MY / GH are not touched (mode() is null there).
 *
 * Every cart, every site (user requests 2026-12-19): step 2 has one name box in place of First
 * Name / Last Name (contactKind(): "Learner Name as per NRIC", "Learner Name" or "Contact Person
 * Name").
 *
 * Non-WSQ (C-) courses, every site: a person registering only themself gives one name, which is
 * the certificate name (no learner rows: the buyer is enrolled). Otherwise (more than one pax, or
 * a company registering someone) step 2 asks for each learner's name and email, one row per pax
 * of each course (learnerItems()); learner 1 defaults to the contact person. The rows are kept on
 * the cart item (option mmd_learners), copied to the order item (product_options mmd_learners + a
 * "Learners" line), and class formation enrols each of them
 * (MMD_RoleManager_Model_CourseRunEnrolmentService); the certificate carries the roster name.
 *
 * Funded (TGS-) courses never have learner rows: the SWDA form collects the learner's details
 * and the LMS issues the certificate in the NRIC name. The course page no longer shows the
 * "Name(s) on Certificate" box, nor the "Additional Message / Emails" box of any course, nor the
 * trainee-names box of non-WSQ courses (isCheckoutOption()).
 */
class MMD_FundedPayment_Helper_Registration extends Mage_Core_Helper_Abstract
{
    const MODE_NON_WSQ        = 'non_wsq';
    const MODE_FUNDED_SELF    = 'funded_self';
    const MODE_FUNDED_COMPANY = 'funded_company';
    const MODE_FUNDED_MIXED   = 'funded_mixed';

    /** Posted as mmd_reg[...] next to billing[...]. */
    const POST_KEY = 'mmd_reg';

    /** Learners of a funded course are 13 to 100 years old (as the LMS). */
    const MIN_AGE = 13;
    const MAX_AGE = 100;

    /** Quote item option / order item product_options key: [{name, email}, ...], one per pax. */
    const LEARNERS_OPTION = 'mmd_learners';
    const MAX_LEARNERS = 50;

    /** contactKind(): what the one name box of step 2 holds. */
    const CONTACT_NRIC    = 'nric';    // "Learner Name as per NRIC"
    const CONTACT_LEARNER = 'learner'; // "Learner Name"
    const CONTACT_PERSON  = 'contact'; // "Contact Person Name"

    /** A non-WSQ course code (C + digit): the courses ai-mms forms classes for. */
    public function isNonWsqSku($sku)
    {
        return (bool) preg_match('/^C[0-9]/i', trim((string) $sku));
    }

    /**
     * A course-page option that step 2 of the checkout replaces: the "Name(s) on Certificate" box
     * and the "Additional Message / Emails" boxes of every course (user request 2026-12-20), and the
     * "Add your company trainee names" box of non-WSQ courses. Not shown and
     * never required there (catalog-product-view-options.phtml, Product_Option::getIsRequire).
     */
    public function isCheckoutOption($sku, $title)
    {
        if (preg_match('/^\s*(name\s*(\(s\))?\s+on\s+(the\s+)?certificate|additional\s+(message|emails))/i', (string) $title)) {
            return true;
        }
        return $this->isNonWsqSku($sku)
            && preg_match('/^\s*add your company trainee names/i', (string) $title);
    }

    /** The course is paid for by an employer / company / organisation (its "Sponsorship" option). */
    public function isCompanySponsored($item)
    {
        return (bool) preg_match('/employer|company|organi[sz]ation/i', Mage::helper('mmd_fundedpayment')->itemSponsorship($item));
    }

    /**
     * What the one name box of step 2 holds (user request 2026-12-19):
     *   SG funded, self-sponsored             -> the learner, as per NRIC
     *   any company-sponsored course, or more
     *   than one learner registered           -> the contact person
     *   otherwise                             -> the learner
     */
    public function contactKind($quote)
    {
        if ($this->mode($quote) === self::MODE_FUNDED_SELF) {
            return self::CONTACT_NRIC;
        }
        $pax = 0;
        foreach ($quote->getAllVisibleItems() as $item) {
            if ($this->isCompanySponsored($item)) {
                return self::CONTACT_PERSON;
            }
            $pax += max(1, (int) $item->getQty());
        }
        return $pax > 1 ? self::CONTACT_PERSON : self::CONTACT_LEARNER;
    }

    public function contactLabel($kind)
    {
        switch ($kind) {
            case self::CONTACT_NRIC:
                return $this->__('Learner Name as per NRIC');
            case self::CONTACT_PERSON:
                return $this->__('Contact Person Name');
            default:
                return $this->__('Learner Name');
        }
    }

    /**
     * The non-WSQ courses of the cart, which can have learner rows (one per pax).
     *
     * @return array[] each {id: quote item id, name, qty: rows to ask for, learners: saved rows}
     */
    public function learnerItems($quote)
    {
        $out = [];
        foreach ($quote->getAllVisibleItems() as $item) {
            if (!$this->isNonWsqSku($item->getSku())) {
                continue;
            }
            $out[] = [
                'id'       => (int) $item->getId(),
                'name'     => (string) $item->getName(),
                'qty'      => max(1, min(self::MAX_LEARNERS, (int) $item->getQty())),
                'learners' => $this->quoteItemLearners($item),
            ];
        }
        return $out;
    }

    /** The learner rows saved on a cart item: [{name, email}, ...]. */
    public function quoteItemLearners($item)
    {
        $option = $item->getOptionByCode(self::LEARNERS_OPTION);
        return $option ? $this->cleanLearners(json_decode((string) $option->getValue(), true)) : [];
    }

    /** Keep only well-formed rows. */
    public function cleanLearners($rows)
    {
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row) && isset($row['name'], $row['email']) && is_string($row['name'])
                && is_string($row['email']) && $row['email'] !== ''
            ) {
                $out[] = ['name' => $row['name'], 'email' => $row['email']];
            }
        }
        return $out;
    }

    /**
     * Clean and check the posted mmd_reg[learners][<quote item id>][<n>][name|email] rows.
     *
     * @return array{data: array, errors: string[]}  data = quote item id => rows
     */
    public function validateLearners($quote, array $in)
    {
        $errors = [];
        $data = [];
        foreach ($this->learnerItems($quote) as $it) {
            $rows = isset($in[$it['id']]) && is_array($in[$it['id']]) ? array_values($in[$it['id']]) : [];
            $seen = [];
            $data[$it['id']] = [];
            for ($i = 0; $i < $it['qty']; $i++) {
                $row = isset($rows[$i]) && is_array($rows[$i]) ? $rows[$i] : [];
                $name = isset($row['name']) && is_scalar($row['name']) ? trim(preg_replace('/\s+/', ' ', (string) $row['name'])) : '';
                $email = isset($row['email']) && is_scalar($row['email']) ? strtolower(trim((string) $row['email'])) : '';
                if (mb_strlen($name) < 2 || !preg_match('/\p{L}/u', $name)) {
                    $errors[] = $this->__('Enter the name of every learner.');
                }
                if (!Zend_Validate::is($email, 'EmailAddress')) {
                    $errors[] = $this->__('Enter a valid email address for every learner.');
                } elseif (isset($seen[$email])) {
                    $errors[] = $this->__('Each learner of a course needs their own email address.');
                }
                $seen[$email] = true;
                $data[$it['id']][] = ['name' => mb_substr($name, 0, 255), 'email' => mb_substr($email, 0, 255)];
            }
        }
        return ['data' => $data, 'errors' => array_values(array_unique($errors))];
    }

    /** Keep the checked learner rows on their cart items. */
    public function storeLearners($quote, array $data)
    {
        foreach ($quote->getAllVisibleItems() as $item) {
            if (!isset($data[$item->getId()])) {
                continue;
            }
            $json = json_encode($data[$item->getId()]);
            $option = $item->getOptionByCode(self::LEARNERS_OPTION);
            if ($option) {
                $option->setValue($json);
            } else {
                $item->addOption(['code' => self::LEARNERS_OPTION, 'value' => $json, 'product_id' => $item->getProductId()]);
            }
            // Saved here: the quote save of saveBilling skips its items when nothing else changed.
            $item->getOptionByCode(self::LEARNERS_OPTION)->save();
        }
    }

    /** No rows were asked for (a person registering only themself): drop rows left from an earlier visit. */
    public function clearLearners($quote)
    {
        foreach ($quote->getAllVisibleItems() as $item) {
            $option = $item->getOptionByCode(self::LEARNERS_OPTION);
            if ($option) {
                $item->removeOption(self::LEARNERS_OPTION);
                if ($option->getId()) {
                    $option->delete();
                }
            }
        }
    }

    /** Stored value (the LMS's) => label. */
    public function nationalityOptions()
    {
        return [
            'Singapore Citizen' => $this->__('Singaporean'),
            'Singapore PR'      => $this->__('Singapore PR'),
            'Foreigner'         => $this->__('Foreigner'),
        ];
    }

    public function educationOptions()
    {
        return [
            'Primary (PSLE) or below',
            'Lower Secondary',
            'Secondary (GCE N/O Level)',
            'ITE (Nitec / Higher Nitec)',
            'GCE A Level / IB',
            'Diploma',
            'Professional Qualification',
            "Bachelor's Degree",
            'Postgraduate Diploma / Certificate',
            "Master's Degree",
            'Doctorate (PhD)',
        ];
    }

    /** The step-2 layout for this quote, or null when the quote is not on SG. */
    public function mode($quote)
    {
        $data = Mage::helper('mmd_fundedpayment');
        if (!$data->isSgQuote($quote)) {
            return null;
        }
        $funded = false;
        $company = false;
        $self = false;
        foreach ($quote->getAllVisibleItems() as $item) {
            if (stripos((string) $item->getSku(), 'TGS-') !== 0) {
                return self::MODE_NON_WSQ; // a cart with any non-WSQ course is a non-WSQ cart (user rule 2026-12-19)
            }
            $funded = true;
            if ($this->isCompanySponsored($item)) {
                $company = true;
            } else {
                $self = true; // Self, or no sponsorship chosen: the learner registers as an individual
            }
        }
        if (!$funded) {
            return self::MODE_NON_WSQ;
        }
        if ($company && $self) {
            return self::MODE_FUNDED_MIXED;
        }
        return $company ? self::MODE_FUNDED_COMPANY : self::MODE_FUNDED_SELF;
    }

    /**
     * The most SkillsFuture Credit the self-sponsored learner can claim on this cart, which is also
     * what the amount box starts with: the nett fee with GST of the self-sponsored funded (TGS-)
     * courses (fee after subsidy and discount, plus the GST Singapore charges on the full fee).
     */
    public function sfcClaimMax($quote)
    {
        $total = 0.0;
        foreach ($quote->getAllVisibleItems() as $item) {
            if (stripos((string) $item->getSku(), 'TGS-') !== 0 || $this->isCompanySponsored($item)) {
                continue;
            }
            $total += (float) $item->getRowTotal() - (float) $item->getDiscountAmount() + (float) $item->getTaxAmount();
        }
        return round(max(0.0, $total), 2);
    }

    public function needsLearner($mode)
    {
        return $mode === self::MODE_FUNDED_SELF || $mode === self::MODE_FUNDED_MIXED;
    }

    public function needsCompany($mode)
    {
        return $mode === self::MODE_FUNDED_COMPANY || $mode === self::MODE_FUNDED_MIXED;
    }

    /**
     * The checkout step titles for this quote: the accordion (full) and the sidebar (short).
     * Returns $default when the step keeps its usual title.
     */
    public function stepLabel($quote, $step, $default, $short = false)
    {
        $mode = $this->mode($quote);
        if ($mode === null) {
            // MY / GH (user request 2026-12-19): never "Billing Information" (en_GB, MY) nor its en_US
            // translation "Contact Person Information" (GH).
            return $step === 'billing' && !$short ? $this->__('Contact and Company Information') : $default;
        }
        if ($step === 'billing') {
            switch ($mode) {
                case self::MODE_FUNDED_SELF:
                    return $short ? $this->__('Learner Details') : $this->__('Learner Details for SWDA/IBF Funding Application');
                case self::MODE_FUNDED_COMPANY:
                    return $short ? $this->__('Company Details') : $this->__('Company Contact Person Info and Company Details');
                case self::MODE_FUNDED_MIXED:
                    return $this->__('Learner and Company Details');
                default:
                    return $this->__('Learner Details');
            }
        }
        $profile = Mage::helper('mmd_fundedpayment')->cartProfile($quote);
        if ($step === 'payment' && $mode === self::MODE_NON_WSQ && !$profile['funded']) {
            // No funding for non-WSQ courses (a TGS- + C- cart keeps every payment option and
            // the usual title). Not through __(): Mage_Checkout.csv turns every
            // "Payment Information" into "Funding/Payment Information".
            return 'Payment Information';
        }
        return $default;
    }

    /**
     * Clean and check the posted mmd_reg[] values for this mode. A self-sponsored learner also gives
     * an 8-digit Singapore mobile ($telephone, the billing Telephone) and says whether they will use
     * SkillsFuture Credit (user request 2026-12-20): with every detail valid the LMS enrols the
     * learner on TPGateway at once, without the SWDA Personal Form; Yes to SkillsFuture Credit still
     * sends that form, whose claim step gives the proforma invoice for the claim. A Yes also gives
     * the SkillsFuture Credit amount to claim (user request 2026-12-20): more than 0 and no more
     * than $sfcMax, the nett fee with GST (sfcClaimMax()).
     *
     * @return array{data: array, errors: string[]}  data = quote column => value (null clears it)
     */
    public function validate($mode, array $in, $telephone = null, $sfcMax = null)
    {
        $errors = [];
        $data = [
            'mmd_learner_nric' => null, 'mmd_learner_dob' => null, 'mmd_learner_nationality' => null,
            'mmd_learner_education' => null, 'mmd_learner_uses_sfc' => null, 'mmd_learner_sfc_amount' => null,
            'mmd_company_uen' => null,
        ];
        $clean = function ($key) use ($in) {
            return isset($in[$key]) && is_scalar($in[$key]) ? trim((string) $in[$key]) : '';
        };

        if ($this->needsLearner($mode)) {
            $nric = strtoupper(preg_replace('/\s+/', '', $clean('nric')));
            $nationality = $clean('nationality');
            $dob = $clean('dob');
            $education = $clean('education');

            if (!array_key_exists($nationality, $this->nationalityOptions())) {
                $errors[] = $this->__('Select your nationality.');
            }
            if (!preg_match('/^[STFGM]\d{7}[A-Z]$/', $nric)) {
                $errors[] = $this->__('Enter your NRIC/FIN in full, e.g. S1234567D.');
            } elseif (!$this->nricValid($nric)) {
                $errors[] = $this->__('This NRIC/FIN is not valid: check the letters and digits.');
            } elseif (!$this->nricFitsNationality($nric, $nationality)) {
                $errors[] = $nationality === 'Foreigner'
                    ? $this->__("A foreigner's FIN starts with F, G or M.")
                    : $this->__("A Singapore Citizen's or PR's NRIC starts with S or T.");
            }
            $age = $this->ageOn($dob);
            if ($age === null) {
                $errors[] = $this->__('Enter your date of birth.');
            } elseif ($age < self::MIN_AGE || $age > self::MAX_AGE) {
                $errors[] = $this->__('Check your date of birth.');
            }
            if (!in_array($education, $this->educationOptions(), true)) {
                $errors[] = $this->__('Select your highest education level.');
            }
            if (!$this->sgMobileValid($telephone)) {
                $errors[] = $this->__('Enter your 8-digit Singapore mobile number, e.g. 91234567.');
            }
            $usesSfc = $clean('uses_sfc');
            if (!in_array($usesSfc, ['0', '1'], true)) {
                $errors[] = $this->__('Say whether you will use SkillsFuture Credit.');
            }
            $data['mmd_learner_uses_sfc'] = $usesSfc === '1' ? 1 : 0;
            if ($usesSfc === '1') {
                $amount = str_replace([',', '$', ' '], '', $clean('sfc_amount'));
                $max = $sfcMax === null ? 0.0 : round((float) $sfcMax, 2);
                if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $amount) || (float) $amount <= 0) {
                    $errors[] = $this->__('Enter the SkillsFuture Credit amount you will claim.');
                } elseif ($max > 0 && round((float) $amount, 2) > $max) {
                    $errors[] = $this->__('The SkillsFuture Credit amount cannot be more than the nett fee with GST, $%s.', number_format($max, 2));
                } else {
                    $data['mmd_learner_sfc_amount'] = round((float) $amount, 2);
                }
            }
            $data['mmd_learner_nric'] = $nric;
            $data['mmd_learner_dob'] = $dob;
            $data['mmd_learner_nationality'] = $nationality;
            $data['mmd_learner_education'] = $education;
        }

        if ($this->needsCompany($mode)) {
            $name = preg_replace('/\s+/', ' ', $clean('company_name'));
            $uen = strtoupper(preg_replace('/\s+/', '', $clean('uen')));
            if (mb_strlen($name) < 2 || !preg_match('/\p{L}/u', $name)) {
                $errors[] = $this->__('Enter the company name.');
            }
            if (!$this->uenValid($uen)) {
                $errors[] = $this->__('Enter the company UEN, e.g. 201200696W.');
            }
            $data['mmd_company_uen'] = $uen;
            $data['company_name'] = mb_substr($name, 0, 255); // goes on the billing address, not a quote column
        }

        return ['data' => $data, 'errors' => $errors];
    }

    /** A Singapore NRIC/FIN with the right check letter; M-series FINs are checked for format only. */
    public function nricValid($v)
    {
        if (!preg_match('/^([STFGM])(\d{7})([A-Z])$/', $v, $m)) {
            return false;
        }
        if ($m[1] === 'M') {
            return true;
        }
        $weights = [2, 7, 6, 5, 4, 3, 2];
        $sum = 0;
        foreach ($weights as $i => $w) {
            $sum += $w * (int) $m[2][$i];
        }
        if ($m[1] === 'T' || $m[1] === 'G') {
            $sum += 4;
        }
        $letters = ($m[1] === 'S' || $m[1] === 'T') ? 'JZIHGFEDCBA' : 'XWUTRQPNMLK';
        return $letters[$sum % 11] === $m[3];
    }

    /** An 8-digit Singapore mobile number (8 or 9 first), spaces, dashes and +65 allowed (as the LMS forms). */
    public function sgMobileValid($v)
    {
        $d = preg_replace('/\D/', '', (string) $v);
        if (strlen($d) === 10 && strpos($d, '65') === 0) {
            $d = substr($d, 2);
        }
        return (bool) preg_match('/^[89]\d{7}$/', $d);
    }

    /** Citizens and PRs hold an NRIC (S/T); foreigners a FIN (F/G/M). */
    public function nricFitsNationality($nric, $nationality)
    {
        $p = substr($nric, 0, 1);
        if ($nationality === 'Foreigner') {
            return in_array($p, ['F', 'G', 'M'], true);
        }
        return in_array($p, ['S', 'T'], true);
    }

    /** A Singapore UEN: business (8 digits + letter), local company (year + 5 digits + letter) or other entity. */
    public function uenValid($v)
    {
        if (preg_match('/^\d{8}[A-Z]$/', $v)) {
            return true;
        }
        if (preg_match('/^(\d{4})\d{5}[A-Z]$/', $v, $m)) {
            return (int) $m[1] >= 1800 && (int) $m[1] <= (int) date('Y') + 1;
        }
        return (bool) preg_match('/^[TSR]\d{2}[A-Z]{2}\d{4}[A-Z]$/', $v);
    }

    /** Whole years from a YYYY-MM-DD date of birth to today (site time), or null. */
    public function ageOn($dob)
    {
        $d = DateTime::createFromFormat('!Y-m-d', (string) $dob);
        if (!$d || $d->format('Y-m-d') !== $dob) {
            return null;
        }
        $today = new DateTime(Mage::getModel('core/date')->date('Y-m-d'));
        return $d > $today ? -1 : $d->diff($today)->y;
    }

    /** Latest / earliest date of birth the date picker allows (site time). */
    public function dobBounds()
    {
        $today = Mage::getModel('core/date')->date('Y-m-d');
        return [
            'max' => date('Y-m-d', strtotime($today . ' -' . self::MIN_AGE . ' years')),
            'min' => date('Y-m-d', strtotime($today . ' -' . (self::MAX_AGE + 1) . ' years +1 day')),
        ];
    }
}
