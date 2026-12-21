<?php
/**
 * The SWDA forms' hand-off to the LMS (user request 2026-12-21): SWDA Personal Form Submission and
 * SWDA Company Form Submission (Agentic Workflows → WSQ Processes).
 *
 * One multipart POST to the LMS /api/external/swda-form-submission (ai-lms-tms
 * pages/api/external/swda-form-submission.ts, lib/orderIntake/swdaFormSubmission.ts) with the fields this
 * site already checked and, for a company, the supporting documents. The LMS then runs the form as its
 * Website Registration (Personal or Company) flow: class, TPGateway enrolment, trainer, proforma invoice
 * and Claim ID, supporting document check, Enhanced SFEC, the invoice for the net fee.
 *
 * Address and key: MMD_Courses_Model_LmsOrderPush::lmsConnection(). Switch: mmd_swdaform/lms/enabled
 * (1 by default; 0 = the form is only emailed to staff, as before). The call is made in the learner's own
 * request because the page shows its answer (proforma invoice, Claim ID box); it is never on checkout.
 * Keep the payload in step with the LMS contract.
 */
class MMD_SwdaForm_Helper_Lms extends Mage_Core_Helper_Abstract
{
    const ENDPOINT         = '/api/external/swda-form-submission';
    const TIMEOUT_PERSONAL = 30;
    const TIMEOUT_COMPANY  = 90;   // documents go to Google Drive and are read before the answer
    const TIMEOUT_CLAIM    = 30;
    const LOG              = 'swda-form-lms.log';

    public function enabled()
    {
        return Mage::getStoreConfigFlag('mmd_swdaform/lms/enabled');
    }

    /**
     * @param string $kind     personal | company | claim
     * @param array  $payload  the fields
     * @param array  $docs     list of array(bytes, name, mime) (company)
     * @return array ok (the LMS answered 200 or a 4xx with JSON), status, json, error
     */
    public function send($kind, array $payload, array $docs = array())
    {
        if (!$this->enabled()) {
            return array('ok' => false, 'status' => 0, 'json' => null, 'error' => 'The hand-off to the LMS is switched off on this site.');
        }
        $conn = Mage::getSingleton('courses/lmsOrderPush')->lmsConnection();
        if (!$conn) {
            return array('ok' => false, 'status' => 0, 'json' => null, 'error' => 'The LMS address (https) or API key is not set on this site.');
        }
        $fields = array('kind' => $kind, 'payload' => json_encode($payload));
        foreach (array_values($docs) as $i => $doc) {
            $fields['doc[' . $i . ']'] = new CURLStringFile($doc['bytes'], $doc['name'], $doc['mime']);
        }
        $ch = curl_init($conn['url'] . self::ENDPOINT);
        curl_setopt_array($ch, array(
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $fields,
            CURLOPT_HTTPHEADER     => array('x-api-key: ' . $conn['key'], 'Accept: application/json', 'Expect:'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => $kind === 'company' ? self::TIMEOUT_COMPANY : ($kind === 'claim' ? self::TIMEOUT_CLAIM : self::TIMEOUT_PERSONAL),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        ));
        $raw    = curl_exec($ch);
        $errno  = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode((string) $raw, true);
        if ($errno || !is_array($json) || !in_array($status, array(200, 400, 404, 503), true)) {
            $error = $errno ? 'The LMS could not be reached (curl ' . $errno . ').' : 'The LMS answered HTTP ' . $status . '.';
            Mage::log($kind . ': ' . $error, null, self::LOG);
            return array('ok' => false, 'status' => $status, 'json' => is_array($json) ? $json : null, 'error' => $error);
        }
        return array('ok' => true, 'status' => $status, 'json' => $json, 'error' => '');
    }

    /** The SWDA Personal Form as the LMS reads it. */
    public function personalPayload(array $d)
    {
        return array(
            'courseCode'            => $d['courseCode'],
            'courseTitle'           => $d['courseTitle'],
            'startDate'             => $d['startDate'],
            'orderNumber'           => $d['orderNumber'],
            'traineeName'           => $d['traineeName'],
            'nric'                  => $d['nric'],
            'dateOfBirth'           => $d['dateOfBirth'],
            'nationality'           => $d['nationality'],
            'email'                 => $d['email'],
            'contactNumber'         => $d['contactNumber'],
            'sponsorshipType'       => $d['sponsorship'],
            'usesSfc'               => (bool) $d['usesSfc'],
            'employerName'          => $d['employerName'],
            'employerUen'           => $d['employerUen'],
            'employerContactName'   => $d['employerContactName'],
            'employerContactEmail'  => $d['employerContactEmail'],
            'employerContactNumber' => $d['employerContactNumber'],
        );
    }

    /** The SWDA Company Form as the LMS reads it: this site's checked fields, under the same names. */
    public function companyPayload(array $d)
    {
        return $d;
    }

    /**
     * What staff read in the form's email when the LMS did not take it over (or took it with no class yet).
     * @return string
     */
    public function staffNote(array $result)
    {
        $j = is_array($result['json']) ? $result['json'] : array();
        if (!$result['ok']) {
            return 'Not sent to the LMS: ' . $result['error'] . ' Please process this form by hand.';
        }
        if (empty($j['accepted'])) {
            return 'Not taken by the LMS: ' . (isset($j['reason']) ? $j['reason'] : 'no reason given') . ' Please process this form by hand.';
        }
        $ref = isset($j['reference']) ? ' (' . $j['reference'] . ')' : '';
        return 'In the LMS' . $ref . ', waiting for its class: ' . (isset($j['detail']) ? $j['detail'] : 'the class is not in the LMS yet.')
            . ' See the LMS: Training Provider → Templates → Order Enrolment Emails → Recent orders.';
    }
}
