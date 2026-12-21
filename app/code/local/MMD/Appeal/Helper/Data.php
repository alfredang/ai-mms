<?php
/**
 * Assessment Appeal Form helpers. Since user request 2026-12-20 each appeal (mmd_appeal_lead) is:
 *  - sent to the LMS: POST <lms>/api/external/assessment-appeal with the MMD_Courses_Model_LmsOrderPush
 *    address and key. A site without them (MY, GH today) records lms_status 'off'; a failed call is
 *    'failed' and the hourly cron (MMD_Appeal_Model_Cron) sends it again;
 *  - emailed To the Finance team, Cc the Operations team (MMD_Email_Helper_Teams, as the Reschedule and
 *    Withdrawal forms) through MMD_LeadMail. On a site with no teams it goes to that site's own lead
 *    mailbox (MMD_LeadMail drops SG staff on partner sites).
 */
class MMD_Appeal_Helper_Data extends Mage_Core_Helper_Abstract
{
    const LMS_ENDPOINT     = '/api/external/assessment-appeal';
    const LMS_TIMEOUT_SECS = 10;
    const LMS_MAX_ATTEMPTS = 24;
    const EXTRA_TO         = 'angss@tertiaryinfotech.com'; // used only when the site has no Finance team

    public function getRecipients()
    {
        $raw = (string) Mage::getStoreConfig('mmd_appeal/lead/recipient_email');
        $list = array_values(array_filter(array_map('trim', preg_split('/[,;]+/', $raw) ?: array())));
        return $list ?: array('angch@tertiaryinfotech.com');
    }

    /** Send one appeal to the LMS and record the result on the lead. Returns the lead's lms_status. */
    public function pushToLms(MMD_Appeal_Model_Lead $lead)
    {
        $conn = Mage::getSingleton('courses/lmsOrderPush')->lmsConnection();
        if (!$conn) {
            $lead->setLmsStatus('off')->setLmsError('LMS address (https) or API key is not set on this site')->save();
            return 'off';
        }
        $ch = curl_init($conn['url'] . self::LMS_ENDPOINT);
        curl_setopt_array($ch, array(
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($this->lmsPayload($lead)),
            CURLOPT_HTTPHEADER     => array('x-api-key: ' . $conn['key'], 'Content-Type: application/json', 'Accept: application/json'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => self::LMS_TIMEOUT_SECS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        ));
        $raw    = curl_exec($ch);
        $errno  = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode((string) $raw, true);

        $lead->setLmsAttempts((int) $lead->getLmsAttempts() + 1);
        if (!$errno && $status === 200 && is_array($json) && !empty($json['success']) && !empty($json['id'])) {
            $lead->setLmsStatus('sent')->setLmsAppealId((string) $json['id'])->setLmsError('')->save();
            return 'sent';
        }
        $error = $errno ? 'connection failed (curl ' . $errno . ')'
            : 'LMS answered HTTP ' . $status . (is_array($json) && !empty($json['error']) ? ': ' . $json['error'] : '');
        $lead->setLmsStatus('failed')->setLmsError(mb_substr($error, 0, 255))->save();
        Mage::log('appeal ' . $lead->getId() . ': ' . $error, null, 'appeal-lms.log');
        return 'failed';
    }

    /** What the LMS is sent for one appeal (ai-lms-tms lib/appeals/assessmentAppealRule.ts reads it). */
    public function lmsPayload(MMD_Appeal_Model_Lead $lead)
    {
        return array('dryRun' => false, 'appeal' => array(
            'sourceSite'     => (string) $lead->getStoreCode(),
            'sourceId'       => (int) $lead->getId(),
            'candidateName'  => (string) $lead->getName(),
            'nric'           => (string) $lead->getNric(),
            'email'          => (string) $lead->getEmail(),
            'phone'          => (string) $lead->getTelephone(),
            'courseCode'     => (string) $lead->getCourseCode(),
            'courseTitle'    => (string) $lead->getCourse(),
            'classStartDate' => (string) $lead->getCourseStartDate(),
            'classEndDate'   => (string) $lead->getCourseEndDate(),
            'assessmentDate' => (string) $lead->getAssessmentDate(),
            'assessmentTime' => (string) $lead->getAssessmentTime(),
            'assessorName'   => (string) $lead->getAssessorName(),
            'reasons'        => (string) $lead->getMessage(),
            'submittedAt'    => $lead->getCreatedAt() ? gmdate('c', strtotime($lead->getCreatedAt() . ' UTC')) : null,
        ));
    }

    /** Email the appeal To the Finance team, Cc the Operations team. */
    public function notifyStaff(MMD_Appeal_Model_Lead $lead)
    {
        $teams = Mage::helper('mmd_email/teams');
        $lms = array(
            'sent'   => 'Saved in the LMS',
            'failed' => 'Not yet in the LMS (' . $lead->getLmsError() . '); sent again every hour',
            'off'    => 'Not sent: this site has no LMS connection',
        );
        $date = strtotime((string) $lead->getAssessmentDate());
        return Mage::helper('mmd_leadmail')->notify('Assessment Appeal', $lead->getName(), $lead->getEmail(), $lead->getTelephone(), array(
            array('NRIC', $lead->getNric()),
            array('Course Title', $lead->getCourse()),
            array('Course Code', $lead->getCourseCode()),
            array('Course Start Date', $lead->getCourseStartDate()),
            array('Course End Date', $lead->getCourseEndDate()),
            array('Assessment Date', $date ? date('j M Y', $date) : $lead->getAssessmentDate()),
            array('Assessment Time', $lead->getAssessmentTime()),
            array('Assessor', $lead->getAssessorName()),
            array('LMS', isset($lms[$lead->getLmsStatus()]) ? $lms[$lead->getLmsStatus()] : ''),
        ), $lead->getMessage(),
            $teams->emails('finance') ?: array(self::EXTRA_TO),
            $teams->emails('operations') ?: null);
    }
}
