<?php
/**
 * The SWDA Company Form and SWDA Personal Form (user request 2026-12-21): option lists, field checks and
 * the staff email. The lists, limits and messages are the LMS's (ai-lms-tms lib/orderIntake/orderIntakeRule.ts,
 * lib/forms/swdaFieldRules.ts, lib/learner/enrolmentDetailRules.ts); the NRIC/FIN, UEN, mobile and age checks
 * are the ones SG checkout step 2 already uses (MMD_FundedPayment_Helper_Registration). Keep them in step.
 */
class MMD_SwdaForm_Helper_Data extends Mage_Core_Helper_Abstract
{
    /** One form holds at most this many learners (the email carries them all). */
    const MAX_LEARNERS = 50;
    /** Supporting documents: they go to staff as email attachments, so the total stays under Gmail's 25 MB. */
    const MAX_FILES = 10;
    const MAX_FILE_BYTES = 8388608;   // 8 MB
    const MAX_TOTAL_BYTES = 15728640; // 15 MB
    /** Accepted supporting documents (user rule 2027-01-02): PDF, DOCX, XLSX and images. The LMS's supportingDocAllowed takes them all. */
    const IMAGE_TYPES = 'jpg,jpeg,png,webp,gif,bmp,tif,tiff,heic,heif';
    /** Where a company whose network blocks uploads emails its documents. */
    const DOCS_EMAIL = 'sales@tertiarycourses.com.sg';
    /** Used only when the site has no Finance team. */
    const FALLBACK_TO = 'enquiry@tertiaryinfotech.com';

    public function identityTypes()
    {
        return array('NRIC', 'FIN', 'Others');
    }

    public function idTypes()
    {
        return array('Singapore Pink Identification Card', 'Singapore Blue Identification Card', 'FIN/Work Permit', 'Foreign Passport', 'Others');
    }

    public function qualifications()
    {
        return array('Primary', 'Lower Secondary', "N' Level or equivalent", "O' Level or equivalent", "A' Level or equivalent",
            'NiTEC / Higher NiTEC', 'Diploma', 'Bachelor Degree', "Master's Degree", 'Doctorate');
    }

    public function designations()
    {
        return array('HR', 'Admin', 'Coordinator', 'Supervisor/Manager', 'Director');
    }

    /** Stored value (the LMS's) => label: Singapore Citizen, Singapore PR, Foreigner. */
    public function nationalities()
    {
        return array('Singapore Citizen' => 'Singapore Citizen', 'Singapore PR' => 'Singapore PR', 'Foreigner' => 'Foreigner');
    }

    /** The SkillsFuture Credit remark of the LMS's Personal Form (lib/proforma/proformaRule.ts SFC_REMARK). */
    public function sfcRemark()
    {
        return 'Make sure you have enough SkillsFuture Credit balance before you choose Yes. '
            . 'This course is not eligible for the $4,000 SkillsFuture Credit (Mid-Career) top-up: '
            . 'only your other SkillsFuture Credit balance can be used.';
    }

    /** Enabled funded (TGS-) courses, course code => name, by name. */
    public function courses()
    {
        $out = array();
        $c = Mage::getResourceModel('catalog/product_collection')
            ->addAttributeToSelect('name')
            ->addAttributeToFilter('sku', array('like' => 'TGS-%'))
            ->addAttributeToFilter('status', Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
            ->addAttributeToSort('name', 'ASC');
        foreach ($c as $p) {
            $out[(string) $p->getSku()] = trim((string) $p->getName());
        }
        return $out;
    }

    // ---- field checks (the LMS's swdaFieldRules) ---------------------------------------------------------

    protected function _reg()
    {
        return Mage::helper('mmd_fundedpayment/registration');
    }

    public function personNameValid($v)
    {
        $v = trim((string) $v);
        $n = mb_strlen($v, 'UTF-8');
        return $n >= 2 && $n <= 120 && (bool) preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M} .,'\x{2019}\\-\\/@()]*$/u", $v);
    }

    public function companyNameValid($v)
    {
        $v = trim((string) $v);
        $n = mb_strlen($v, 'UTF-8');
        return $n >= 2 && $n <= 200 && (bool) preg_match('/\p{L}/u', $v);
    }

    public function emailValid($v)
    {
        $v = trim((string) $v);
        return strlen($v) <= 254 && (bool) preg_match('/^[^\s@]+@[^\s@.]+(\.[^\s@.]+)+$/', $v) && strpos($v, '..') === false;
    }

    /** Digits only, a typed +65 dropped. */
    public function cleanPhone($v)
    {
        $d = preg_replace('/\D/', '', (string) $v);
        if (strlen($d) === 10 && strpos($d, '65') === 0) {
            $d = substr($d, 2);
        }
        return substr($d, 0, 15);
    }

    /** A Singapore phone number: 8 digits starting 3, 6, 8 or 9. */
    public function sgPhoneValid($digits)
    {
        return (bool) preg_match('/^[3689]\d{7}$/', (string) $digits);
    }

    /** A learner of a funded course is 13 to 100 years old (the LMS's learnerDobValid). */
    public function dobValid($dob)
    {
        $age = $this->_reg()->ageOn((string) $dob);
        return $age !== null && $age >= 13 && $age <= 100;
    }

    protected function _text($in, $key, $max)
    {
        $v = isset($in[$key]) && is_scalar($in[$key]) ? trim(preg_replace('/\s+/u', ' ', (string) $in[$key])) : '';
        return mb_substr($v, 0, $max, 'UTF-8');
    }

    /** Course code (an enabled TGS- course), start date and an optional order number. */
    protected function _course(array $in, array &$errors)
    {
        $courses = $this->courses();
        $code = $this->_text($in, 'courseCode', 40);
        $start = $this->_text($in, 'startDate', 10);
        $order = $this->_text($in, 'orderNumber', 30);
        if (!isset($courses[$code])) {
            $errors['courseCode'] = $this->__('Choose the course.');
        }
        $d = DateTime::createFromFormat('!Y-m-d', $start);
        if (!$d || $d->format('Y-m-d') !== $start) {
            $errors['startDate'] = $this->__('Enter the course start date.');
        }
        if ($order !== '' && !preg_match('/^[A-Za-z0-9-]{3,30}$/', $order)) {
            $errors['orderNumber'] = $this->__('Enter the order number as in your registration email, or leave it blank.');
        }
        return array(
            'courseCode'  => $code,
            'courseTitle' => isset($courses[$code]) ? $courses[$code] : '',
            'startDate'   => $start,
            'orderNumber' => $order,
        );
    }

    /** The NRIC/FIN against its format, check letter and the identity type or nationality (null = no type). */
    protected function _nricError($nric, $identityType = null, $nationality = null)
    {
        $reg = $this->_reg();
        if ($identityType === 'Others') {
            return preg_match('/^[A-Z0-9]{5,20}$/', $nric) ? null : $this->__('Enter the ID number (letters and digits).');
        }
        if (!preg_match('/^[STFGM]\d{7}[A-Z]$/', $nric)) {
            return $this->__('Enter the NRIC/FIN in full, e.g. S1234567D.');
        }
        if (!$reg->nricValid($nric)) {
            return $this->__('This NRIC/FIN is not valid: check the letters and digits.');
        }
        $p = substr($nric, 0, 1);
        $isFin = in_array($p, array('F', 'G', 'M'), true);
        if ($identityType === 'FIN' && !$isFin) {
            return $this->__('A FIN starts with F, G or M.');
        }
        if ($identityType === 'NRIC' && $isFin) {
            return $this->__('An NRIC starts with S or T.');
        }
        if ($nationality !== null && isset($this->nationalities()[$nationality]) && !$reg->nricFitsNationality($nric, $nationality)) {
            return $nationality === 'Foreigner' ? $this->__("A foreigner's FIN starts with F, G or M.")
                : $this->__("A Singapore Citizen's or PR's NRIC starts with S or T.");
        }
        return null;
    }

    /**
     * The SWDA Company Form (the LMS's validateCompanySubmission).
     * @return array array('data' => ..., 'errors' => field key => message); learner keys are learners.<i>.<field>
     */
    /**
     * The supporting document for the grant application (user rule 2026-12-21; the LMS's
     * SUPPORTING_DOC_TYPES / SUPPORTING_DOC_MUST_SHOW in lib/orderIntake/orderIntakeRule.ts): the company
     * ticks which it is uploading (at least one) and that the three facts stay visible after masking.
     */
    public function supportingDocTypes()
    {
        return array(
            'cpf90'             => 'Latest company CPF90 report',
            'cpf_contribution'  => "Trainee's latest CPF contribution report",
            'payslip'           => "Trainee's payslip",
            'employment_letter' => "Letter of employment indicating the trainee's employer UEN, company / organisation name, employment start date, current job role, and department",
            'other'             => 'Another document that shows the trainee is employed by the company',
        );
    }

    public function supportingDocMustShow()
    {
        return array('Company / organisation name', "Trainee's name (as per NRIC)", "The last 4 characters of the trainee's NRIC");
    }

    public function validateCompany(array $in)
    {
        $errors = array();
        $data = $this->_course($in, $errors);
        $data += array(
            'companyName'        => $this->_text($in, 'companyName', 200),
            'uen'                => strtoupper(str_replace(' ', '', $this->_text($in, 'uen', 20))),
            'contactName'        => $this->_text($in, 'contactName', 200),
            'contactDesignation' => $this->_text($in, 'contactDesignation', 60),
            'contactPhone'       => $this->cleanPhone(isset($in['contactPhone']) ? $in['contactPhone'] : ''),
            'contactEmail'       => strtolower($this->_text($in, 'contactEmail', 254)),
            'plansSfec'          => !empty($in['plansSfec']),
            'consentTerms'       => !empty($in['consentTerms']),
            'declarationTrue'    => !empty($in['declarationTrue']),
            'declarationDocuments' => !empty($in['declarationDocuments']),
            'documentTypes'      => array_values(array_intersect(array_keys($this->supportingDocTypes()),
                isset($in['documentTypes']) && is_array($in['documentTypes']) ? array_map('strval', $in['documentTypes']) : array())),
            'declarationVisible' => !empty($in['declarationVisible']),
            'documentsByEmail'   => !empty($in['documentsByEmail']),
            'consentMarketing'   => !empty($in['consentMarketing']),
            'learners'           => array(),
        );
        if (!$this->companyNameValid($data['companyName'])) $errors['companyName'] = $this->__('Enter the company name.');
        if (!$this->_reg()->uenValid($data['uen'])) $errors['uen'] = $this->__('Enter the company UEN as registered with ACRA, e.g. 201200696W.');
        if (!$this->personNameValid($data['contactName'])) $errors['contactName'] = $this->__('Enter the contact person (letters only).');
        if (!in_array($data['contactDesignation'], $this->designations(), true)) $errors['contactDesignation'] = $this->__('Choose a designation.');
        if (!$this->sgPhoneValid($data['contactPhone'])) $errors['contactPhone'] = $this->__('Enter an 8-digit Singapore number.');
        if (!$this->emailValid($data['contactEmail'])) $errors['contactEmail'] = $this->__('Enter a valid email.');
        if (!$data['consentTerms']) $errors['consentTerms'] = $this->__('Consent is needed to apply for the training grant.');
        if (!$data['declarationTrue']) $errors['declarationTrue'] = $this->__('Please confirm the declaration.');
        if (!$data['declarationDocuments']) $errors['declarationDocuments'] = $this->__('Please confirm the supporting documents cover every learner.');
        if (!$data['documentTypes']) $errors['documentTypes'] = $this->__('Tick the supporting document(s) you are sending.');
        if (!$data['declarationVisible']) $errors['declarationVisible'] = $this->__("Please confirm the company name, the trainee's name and the last 4 characters of the NRIC are clearly visible.");

        $rows = isset($in['learners']) && is_array($in['learners']) ? array_values($in['learners']) : array();
        if (!$rows) {
            $errors['learners'] = $this->__('Add at least one learner.');
        } elseif (count($rows) > self::MAX_LEARNERS) {
            $errors['learners'] = $this->__('At most %d learners in one form.', self::MAX_LEARNERS);
        }
        $seen = array();
        $seenEmail = array();
        foreach (array_slice($rows, 0, self::MAX_LEARNERS) as $i => $row) {
            $row = is_array($row) ? $row : array();
            $k = function ($f) use ($i) { return 'learners.' . $i . '.' . $f; };
            $l = array(
                'fullName'      => $this->_text($row, 'fullName', 200),
                'identityType'  => $this->_text($row, 'identityType', 20),
                'idType'        => $this->_text($row, 'idType', 60),
                'nric'          => strtoupper(str_replace(' ', '', $this->_text($row, 'nric', 20))),
                'dateOfBirth'   => $this->_text($row, 'dateOfBirth', 10),
                'email'         => strtolower($this->_text($row, 'email', 254)),
                'mobile'        => $this->cleanPhone(isset($row['mobile']) ? $row['mobile'] : ''),
                'qualification' => $this->_text($row, 'qualification', 60),
                'fundedBefore'  => $this->_text($row, 'fundedBefore', 3) === 'Yes' ? 'Yes' : 'No',
            );
            if (!$this->personNameValid($l['fullName'])) $errors[$k('fullName')] = $this->__('Enter the full name as on the ID (letters only).');
            if (!in_array($l['identityType'], $this->identityTypes(), true)) $errors[$k('identityType')] = $this->__('Choose NRIC, FIN or Others.');
            if (!in_array($l['idType'], $this->idTypes(), true)) $errors[$k('idType')] = $this->__('Choose the ID type.');
            $nricError = $this->_nricError($l['nric'], $l['identityType']);
            if ($nricError === null && isset($seen[$l['nric']])) {
                $nricError = $this->__('This NRIC/FIN is on the form twice.');
            }
            if ($nricError !== null) $errors[$k('nric')] = $nricError;
            $seen[$l['nric']] = true;
            if (!$this->dobValid($l['dateOfBirth'])) $errors[$k('dateOfBirth')] = $this->__('Enter the date of birth.');
            if (!$this->emailValid($l['email'])) {
                $errors[$k('email')] = $this->__('Enter a valid email.');
            } elseif (isset($seenEmail[$l['email']])) {
                $errors[$k('email')] = $this->__('Each learner needs their own email.');
            }
            $seenEmail[$l['email']] = true;
            if (!$this->_reg()->sgMobileValid($l['mobile'])) $errors[$k('mobile')] = $this->__('Enter an 8-digit Singapore mobile number starting with 8 or 9.');
            if (!in_array($l['qualification'], $this->qualifications(), true)) $errors[$k('qualification')] = $this->__('Choose the highest qualification.');
            $data['learners'][] = $l;
        }
        return array('data' => $data, 'errors' => $errors);
    }

    /** The SWDA Personal Form (the LMS's enrolmentDetailRules). */
    public function validatePersonal(array $in)
    {
        $errors = array();
        $data = $this->_course($in, $errors);
        $employer = $this->_text($in, 'sponsorshipType', 12) === 'Employer';
        $data += array(
            'traineeName'   => $this->_text($in, 'traineeName', 200),
            'nric'          => strtoupper(str_replace(' ', '', $this->_text($in, 'nric', 20))),
            'dateOfBirth'   => $this->_text($in, 'dateOfBirth', 10),
            'nationality'   => $this->_text($in, 'nationality', 30),
            'email'         => strtolower($this->_text($in, 'email', 254)),
            'contactNumber' => $this->cleanPhone(isset($in['contactNumber']) ? $in['contactNumber'] : ''),
            'sponsorship'   => $employer ? 'Employer' : 'Individual',
            'usesSfc'       => !$employer && !empty($in['usesSfc']),
            'employerName'  => $employer ? $this->_text($in, 'employerName', 200) : '',
            'employerUen'   => $employer ? strtoupper(str_replace(' ', '', $this->_text($in, 'employerUen', 20))) : '',
            'employerContactName'   => $employer ? $this->_text($in, 'employerContactName', 200) : '',
            'employerContactEmail'  => $employer ? strtolower($this->_text($in, 'employerContactEmail', 254)) : '',
            'employerContactNumber' => $employer ? $this->cleanPhone(isset($in['employerContactNumber']) ? $in['employerContactNumber'] : '') : '',
            'consentTerms'  => !empty($in['consentTerms']),
        );
        if (!$this->personNameValid($data['traineeName'])) $errors['traineeName'] = $this->__('Enter your full name as in your NRIC/FIN (letters only, no numbers).');
        if (!isset($this->nationalities()[$data['nationality']])) $errors['nationality'] = $this->__('Select Singapore Citizen, Singapore PR or Foreigner.');
        $nricError = $this->_nricError($data['nric'], null, $data['nationality']);
        if ($nricError !== null) $errors['nric'] = $nricError;
        if (!$this->dobValid($data['dateOfBirth'])) $errors['dateOfBirth'] = $this->__('Check your date of birth.');
        if (!$this->emailValid($data['email'])) $errors['email'] = $this->__('Enter a valid email address.');
        if (!$this->_reg()->sgMobileValid($data['contactNumber'])) $errors['contactNumber'] = $this->__('Enter an 8-digit Singapore mobile number starting with 8 or 9.');
        if ($employer) {
            // As the LMS form: only the company name is needed; the rest is checked when given.
            if (!$this->companyNameValid($data['employerName'])) $errors['employerName'] = $this->__('Enter the company name.');
            if ($data['employerUen'] !== '' && !$this->_reg()->uenValid($data['employerUen'])) $errors['employerUen'] = $this->__('Enter the company UEN, e.g. 201200696W.');
            if ($data['employerContactName'] !== '' && !$this->personNameValid($data['employerContactName'])) $errors['employerContactName'] = $this->__('Enter the company contact person (e.g. HR).');
            if ($data['employerContactEmail'] !== '' && !$this->emailValid($data['employerContactEmail'])) $errors['employerContactEmail'] = $this->__('Enter a valid email address.');
            if ($data['employerContactNumber'] !== '' && !$this->sgPhoneValid($data['employerContactNumber'])) $errors['employerContactNumber'] = $this->__('Enter an 8-digit Singapore number.');
        }
        if (!$data['consentTerms']) $errors['consentTerms'] = $this->__('Consent is needed to apply for the training grant.');
        return array('data' => $data, 'errors' => $errors);
    }

    // ---- supporting documents ---------------------------------------------------------------------------

    /**
     * The uploaded documents ($_FILES[$field], multiple), checked by extension and content. None is fine
     * when the company ticked that it sends them after the form ($byEmail: its network blocks file uploads).
     * @return array list of array(bytes, name, mime); throws Mage_Core_Exception with the message to show
     */
    public function documents($field, $byEmail = false)
    {
        $f = isset($_FILES[$field]) ? $_FILES[$field] : null;
        $list = array();
        if ($f && isset($f['name']) && is_array($f['name'])) {
            foreach ($f['name'] as $i => $name) {
                if ((int) $f['error'][$i] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $list[] = array('name' => (string) $name, 'tmp' => (string) $f['tmp_name'][$i],
                    'error' => (int) $f['error'][$i], 'size' => (int) $f['size'][$i]);
            }
        }
        if (!$list) {
            if ($byEmail) {
                return array();
            }
            Mage::throwException($this->__('Upload at least one supporting document, or tick that you will send the documents after this form.'));
        }
        if (count($list) > self::MAX_FILES) {
            Mage::throwException($this->__('Upload at most %d files: put several pages in one PDF.', self::MAX_FILES));
        }
        $out = array();
        $total = 0;
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        foreach ($list as $file) {
            $label = $file['name'];
            if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > self::MAX_FILE_BYTES) {
                Mage::throwException($this->__('%s is larger than 8 MB.', $label));
            }
            if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp'])) {
                Mage::throwException($this->__('%s could not be uploaded. Please try again.', $label));
            }
            $ext = strtolower(pathinfo($label, PATHINFO_EXTENSION));
            $mime = (string) $finfo->file($file['tmp']);
            $head = (string) file_get_contents($file['tmp'], false, null, 0, 1024);
            if (in_array($ext, array('docx', 'xlsx'), true) && strpos($head, "\xD0\xCF\x11\xE0") === 0) {
                Mage::throwException($this->__('%s is password protected or encrypted. Please save a copy without the protection, or as a PDF, and upload that.', $label));
            }
            if (!$this->_documentContentOk($ext, $mime, $head)) {
                Mage::throwException($this->__('%s: upload a PDF, Word (.docx), Excel (.xlsx) or image file.', $label));
            }
            $total += $file['size'];
            if ($total > self::MAX_TOTAL_BYTES) {
                Mage::throwException($this->__('The documents come to more than 15 MB in all. Please compress them or send fewer pages.'));
            }
            $safe = preg_replace('/[^A-Za-z0-9._ -]/', '', $label);
            if (trim(str_replace('.', '', (string) $safe)) === '') {
                $safe = 'document-' . (count($out) + 1) . '.' . $ext;
            }
            $out[] = array('bytes' => file_get_contents($file['tmp']), 'name' => $safe, 'mime' => $mime);
        }
        return $out;
    }

    /**
     * The file is what its name says. Read from the first bytes, because the sniffed type of a real file
     * varies (a .docx or .pdf may come out as octet-stream); an image may carry another image's extension.
     */
    protected function _documentContentOk($ext, $mime, $head)
    {
        if ($ext === 'pdf') {
            return strpos($head, '%PDF-') !== false;
        }
        if ($ext === 'docx' || $ext === 'xlsx') {
            return strpos($head, "PK\x03\x04") === 0;
        }
        if (!in_array($ext, explode(',', self::IMAGE_TYPES), true)) {
            return false;
        }
        return (strpos($mime, 'image/') === 0 && strpos($mime, 'svg') === false)
            || (bool) preg_match('/^.{4}ftyp(heic|heix|hevc|heim|heis|mif1|msf1)/s', $head);
    }

    // ---- staff email ------------------------------------------------------------------------------------

    protected function _date($ymd)
    {
        $t = strtotime((string) $ymd);
        return $t ? date('j M Y', $t) : (string) $ymd;
    }

    /** To the Finance team, Cc the Operations team (as every Learner Support form). */
    protected function _notify($type, $name, $email, $phone, array $rows, array $attachments = array())
    {
        $teams = Mage::helper('mmd_email/teams');
        return Mage::helper('mmd_leadmail')->notify($type, $name, $email, $phone, $rows, '',
            $teams->emails('finance') ?: array(self::FALLBACK_TO),
            $teams->emails('operations') ?: null,
            $attachments);
    }

    protected function _courseRows(array $d)
    {
        return array(
            array('Course Title', $d['courseTitle']),
            array('Course Code', $d['courseCode']),
            array('Course Start Date', $this->_date($d['startDate'])),
            array('Order Number', $d['orderNumber']),
        );
    }

    /** $lmsNote: why the LMS did not take the form over (MMD_SwdaForm_Helper_Lms::staffNote), shown first. */
    public function notifyCompany(array $d, array $docs, $lmsNote = '')
    {
        $yn = function ($b) { return $b ? 'Yes' : 'No'; };
        $rows = array_merge(array(array('Form', 'SWDA Company Form (company-sponsored)')),
            $lmsNote !== '' ? array(array('LMS', $lmsNote)) : array(), $this->_courseRows($d), array(
            array('Company Name', $d['companyName']),
            array('UEN', $d['uen']),
            array('Contact Person', $d['contactName'] . ' (' . $d['contactDesignation'] . ')'),
            array('Contact Number', $d['contactPhone']),
            array('Contact Email', $d['contactEmail']),
            array('Enhanced SFEC', $d['plansSfec'] ? 'Yes, the company will claim its Enhanced SFEC' : 'No'),
            array('Learners', (string) count($d['learners'])),
        ));
        foreach ($d['learners'] as $i => $l) {
            $rows[] = array('Learner ' . ($i + 1), implode("\n", array(
                $l['fullName'],
                $l['identityType'] . ' ' . $l['nric'] . ' (' . $l['idType'] . ')',
                'Date of birth: ' . $this->_date($l['dateOfBirth']),
                'Email: ' . $l['email'],
                'Mobile: ' . $l['mobile'],
                'Highest qualification: ' . $l['qualification'],
                'Received SSG funding before: ' . $l['fundedBefore'],
            )));
        }
        $rows[] = array('Supporting Documents', $docs
            ? implode("\n", array_map(function ($f) { return $f['name']; }, $docs)) . "\n(attached)"
            : "To come by email to " . self::DOCS_EMAIL . ": the company's network blocks file uploads. Check them before the learners are enrolled.");
        $types = $this->supportingDocTypes();
        $rows[] = array('Kind of Supporting Document (ticked)', implode("\n", array_map(function ($k) use ($types) { return $types[$k]; }, $d['documentTypes'])));
        $rows[] = array('Declarations', implode("\n", array(
            'Consent to SSG enrolment and terms: ' . $yn($d['consentTerms']),
            'Information true, learners are employees: ' . $yn($d['declarationTrue']),
            'Documents cover every learner: ' . $yn($d['declarationDocuments']),
            'Company name, trainee name and last 4 of NRIC clearly visible: ' . $yn($d['declarationVisible']),
            'Course updates and promotions: ' . $yn($d['consentMarketing']),
        )));
        return $this->_notify('SWDA Company Form', $d['contactName'] . ', ' . $d['companyName'],
            $d['contactEmail'], $d['contactPhone'], $rows, $docs);
    }

    public function notifyPersonal(array $d, $lmsNote = '')
    {
        $rows = array_merge(array(array('Form', 'SWDA Personal Form')),
            $lmsNote !== '' ? array(array('LMS', $lmsNote)) : array(), $this->_courseRows($d), array(
            array('NRIC/FIN', $d['nric']),
            array('Date of Birth', $this->_date($d['dateOfBirth'])),
            array('Nationality', $d['nationality']),
            array('Sponsorship', $d['sponsorship'] === 'Employer' ? 'Company sponsored' : 'Self sponsored'),
        ));
        if ($d['sponsorship'] === 'Employer') {
            $rows[] = array('Company Name', $d['employerName']);
            $rows[] = array('Company UEN', $d['employerUen']);
            $rows[] = array('Company Contact', $d['employerContactName']);
            $rows[] = array('Company Contact Email', $d['employerContactEmail']);
            $rows[] = array('Company Contact Number', $d['employerContactNumber']);
        } else {
            $rows[] = array('SkillsFuture Credit', $d['usesSfc']
                ? 'Yes: send the learner a proforma invoice to claim SFC on MySkillsFuture'
                : 'No');
        }
        $rows[] = array('Consent', $d['consentTerms'] ? 'Consents to SSG enrolment and terms' : 'No');
        return $this->_notify('SWDA Personal Form', $d['traineeName'], $d['email'], $d['contactNumber'], $rows);
    }
}
