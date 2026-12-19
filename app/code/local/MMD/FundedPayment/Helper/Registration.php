<?php
/**
 * SG checkout step 2 by cart (user request 2026-12-19): the details TPG enrolment and the
 * grant application need, asked for at registration.
 *
 *   funded (TGS-) items, all self-sponsored (or none chosen) -> "Learner Details for SWDA/IBF Funding
 *       Application": no Company field; NRIC/FIN, date of birth, nationality (default Singaporean),
 *       highest education level, all required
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
            if (preg_match('/employer|company|organi[sz]ation/i', $data->itemSponsorship($item))) {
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
            return $default;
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
     * Clean and check the posted mmd_reg[] values for this mode.
     *
     * @return array{data: array, errors: string[]}  data = quote column => value (null clears it)
     */
    public function validate($mode, array $in)
    {
        $errors = [];
        $data = [
            'mmd_learner_nric' => null, 'mmd_learner_dob' => null, 'mmd_learner_nationality' => null,
            'mmd_learner_education' => null, 'mmd_company_uen' => null,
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
