<?php
/** Read existing C-course certificates. The manual and scheduled issuers are separate. */
class MMD_Certificate_Helper_Request extends Mage_Core_Helper_Abstract
{
    public function lookup($identity, $courseCode)
    {
        $resource = Mage::getSingleton('core/resource');
        $read = $resource->getConnection('core_read');
        $cert = $resource->getTableName('mmd_course_run_certificate');
        $roster = $resource->getTableName('course_run_enrolments');
        $byName = strpos($identity, '@') === false;
        // MySQL 5.7 has no REGEXP_REPLACE. Collapse repeated spaces on stored names too.
        $field = $byName ? "TRIM(REPLACE(learner_name, CHAR(9), ' '))" : 'TRIM(learner_email)';
        if ($byName) {
            for ($i = 0; $i < 4; $i++) $field = "REPLACE($field, '  ', ' ')";
        }
        $value = trim(preg_replace('/\s+/u', ' ', $identity));

        // Resolve before filtering by course. An ambiguous name cannot select a recipient.
        $rows = $read->fetchAll(
            "SELECT email, MAX(name) AS name FROM (
                SELECT LOWER(TRIM(learner_email)) AS email, TRIM(learner_name) AS name FROM `$cert`
                 WHERE BINARY LOWER($field) = BINARY LOWER(?)
                UNION ALL
                SELECT LOWER(TRIM(learner_email)), TRIM(learner_name) FROM `$roster`
                 WHERE BINARY LOWER($field) = BINARY LOWER(?)
             ) people GROUP BY BINARY email, email LIMIT 2", array($value, $value)
        );
        if (!$rows && !$byName) {
            $customer = Mage::getModel('customer/customer')->setWebsiteId(Mage::app()->getStore()->getWebsiteId())
                ->loadByEmail($value);
            if ($customer->getId() && strcasecmp($customer->getEmail(), $value) === 0) {
                $rows[] = array('email' => strtolower($customer->getEmail()), 'name' => $customer->getName());
            }
        }
        if (!$rows) return array('status' => 'none');
        if (count($rows) !== 1 || !filter_var($rows[0]['email'], FILTER_VALIDATE_EMAIL)
            || preg_match('/\.invalid$/i', $rows[0]['email'])) return array('status' => 'ambiguous');
        $email = $rows[0]['email'];
        $tokens = $read->fetchCol(
            "SELECT token FROM `$cert`
              WHERE BINARY LOWER(TRIM(learner_email)) = BINARY ?
                AND status IN ('sent','issued') AND UPPER(TRIM(course_sku)) REGEXP '^C[0-9]'
                AND (? = '' OR LOWER(TRIM(course_sku)) = LOWER(?))
                AND token REGEXP '^[a-fA-F0-9]{16,64}$'
              ORDER BY end_date DESC, certificate_id DESC",
            array($email, $courseCode, $courseCode)
        );
        return array('status' => $tokens ? 'links' : 'empty', 'email' => $email,
            'name' => $rows[0]['name'] ?: 'Learner', 'tokens' => array_unique($tokens));
    }

    public function send(array $learner, $action)
    {
        if ($action === 'links' && $learner['status'] === 'links') {
            $code = 'Certificate Request - Non-funded Courses';
        } elseif ($action === 'no_record' && $learner['status'] === 'empty') {
            $code = 'Certificate Request - No Competent Record';
        } else {
            return false;
        }
        $id = Mage::getModel('core/email_template')->loadByCode($code)->getId();
        if (!$id) return false;
        $links = array();
        $base = rtrim(Mage::getBaseUrl(Mage_Core_Model_Store::URL_TYPE_WEB, true), '/');
        foreach ($learner['tokens'] as $token) {
            $url = Mage::helper('core')->escapeHtml($base . '/certificate/download/index?token=' . rawurlencode($token));
            $links[] = '<a href="' . $url . '">' . $url . '</a>';
        }
        $tpl = Mage::getModel('core/email_template');
        $tpl->setDesignConfig(array('area' => 'frontend', 'store' => Mage::app()->getStore()->getId()));
        $tpl->setReplyTo('support@tertiaryinfotech.com');
        $tpl->sendTransactional($id, Mage::getStoreConfig('contacts/email/sender_email_identity') ?: 'general',
            $learner['email'], $learner['name'], array(
                'learner_name' => Mage::helper('core')->escapeHtml(mb_strtoupper($learner['name'], 'UTF-8')),
                'certificate_links' => implode('<br>', $links),
            ));
        return (bool) $tpl->getSentSuccess();
    }
}
