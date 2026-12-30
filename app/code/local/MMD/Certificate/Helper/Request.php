<?php
/** Singapore storefront. Resolve recipients locally and only issue for eligible MMS runs. */
class MMD_Certificate_Helper_Request extends Mage_Core_Helper_Abstract
{
    public function withinLimit($key, $limit)
    {
        $res = Mage::getSingleton('core/resource');
        $db = $res->getConnection('core_write');
        $table = $res->getTableName('mmd_certificate_request_limit');
        $bucket = hash_hmac('sha256', $key, (string) Mage::getConfig()->getNode('global/crypt/key'));
        $db->query("DELETE FROM `$table` WHERE expires_at <= UTC_TIMESTAMP() LIMIT 100");
        $db->query("INSERT INTO `$table` (bucket,expires_at,hits) VALUES (?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 10 MINUTE),0)
                    ON DUPLICATE KEY UPDATE hits=IF(expires_at<=UTC_TIMESTAMP(),0,hits),
                    expires_at=IF(expires_at<=UTC_TIMESTAMP(),VALUES(expires_at),expires_at)", array($bucket));
        // The conditional increment is atomic across all storefront workers.
        return $db->query("UPDATE `$table` SET hits=hits+1 WHERE bucket=? AND hits<?",
            array($bucket,(int)$limit))->rowCount() === 1;
    }

    public function lookup($identity, $courseCode)
    {
        $resource = Mage::getSingleton('core/resource');
        $read = $resource->getConnection('core_read');
        $cert = $resource->getTableName('mmd_course_run_certificate');
        $roster = $resource->getTableName('course_run_enrolments');
        $attendance = $resource->getTableName('mmd_course_run_attendance');
        $byName = strpos($identity, '@') === false;
        // MySQL 5.7 has no REGEXP_REPLACE. Collapse repeated spaces on stored names too.
        $field = $byName ? "TRIM(REPLACE(learner_name, CHAR(9), ' '))" : 'TRIM(learner_email)';
        if ($byName) {
            for ($i = 0; $i < 4; $i++) $field = "REPLACE($field, '  ', ' ')";
        }
        $value = trim(preg_replace('/\s+/u', ' ', $identity));

        // Resolve before filtering by course. An ambiguous name cannot select a recipient.
        // The three legacy tables can use different default collations.
        $person = "CONVERT(LOWER(TRIM(learner_email)) USING utf8mb4) COLLATE utf8mb4_bin AS email,
                   CONVERT(TRIM(learner_name) USING utf8mb4) COLLATE utf8mb4_bin AS name";
        $rows = $read->fetchAll(
            "SELECT email, MAX(name) AS name FROM (
                SELECT $person FROM `$cert`
                 WHERE BINARY LOWER($field) = BINARY LOWER(?)
                UNION ALL
                SELECT $person FROM `$roster`
                 WHERE BINARY LOWER($field) = BINARY LOWER(?)
                UNION ALL
                SELECT $person FROM `$attendance`
                 WHERE is_present=1 AND BINARY LOWER($field) = BINARY LOWER(?)
             ) people GROUP BY BINARY email, email LIMIT 2", array($value, $value, $value)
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
        // Include walk-ins, but never infer attendance from a booking. Reuse the normal
        // MMS eligibility gate. Defer writes until identity and rate checks have passed.
        $runs = $resource->getTableName('course_runs');
        $pending = $read->fetchCol(
            "SELECT DISTINCT r.run_id FROM `$runs` r
              JOIN `$attendance` a ON a.run_id=r.run_id AND a.is_present=1
              WHERE BINARY LOWER(TRIM(a.learner_email)) = BINARY ?
                AND r.course_end_date <= ? AND UPPER(TRIM(r.course_sku)) REGEXP '^C[0-9]'
                AND (? = '' OR LOWER(TRIM(r.course_sku)) = LOWER(?))
                AND NOT EXISTS (SELECT 1 FROM `$cert` c WHERE c.run_id=r.run_id
                  AND LOWER(TRIM(c.learner_email))=? AND c.status IN ('sent','issued'))",
            array($email, Mage::getModel('core/date')->date('Y-m-d'), $courseCode, $courseCode, $email)
        );
        $eligible = array();
        foreach ($pending as $id) {
            if ($this->eligible($id, $email, $courseCode)) $eligible[] = (int)$id;
        }
        return array('status' => ($tokens || $eligible) ? 'links' : 'empty', 'email' => $email,
            'name' => $rows[0]['name'] ?: 'Learner', 'tokens' => array_unique($tokens),
            'pending' => $eligible, 'courseCode' => $courseCode);
    }

    private function eligible($id, $email, $code)
    {
        $issuer = Mage::helper('mmd_certificate');
        $run = $issuer->loadRun($id);
        if (!$run || !$issuer->isNonWsqRun($run) || !preg_match('/^C[0-9]/i', trim($run['course_sku']))
            || ($code !== '' && strcasecmp(trim($run['course_sku']), $code) !== 0)
            || empty($run['course_end_date']) || $run['course_end_date'] > Mage::getModel('core/date')->date('Y-m-d')) return null;
        foreach ($issuer->getEligibleLearners($id, $run) as $learner) {
            if (strtolower(trim($learner['learner_email'])) === $email) return array($run, $learner);
        }
        return null;
    }

    public function send(array $learner, $action, &$prepared = null)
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
        if ($action === 'links') {
            $prepared = array('existing' => count($learner['tokens']), 'issued' => 0, 'pending' => count($learner['pending']));
            foreach ($learner['pending'] as $runId) {
                try {
                    $pair = $this->eligible($runId, $learner['email'], $learner['courseCode']);
                    if (!$pair) continue;
                    $token = Mage::helper('mmd_certificate')->issueForRequest($pair[0], $pair[1]);
                    if ($token && preg_match('/^[a-f0-9]{16,64}$/iD', $token)) {
                        $learner['tokens'][] = $token;
                        $prepared['issued']++;
                    }
                } catch (Throwable $e) {
                    Mage::log('Certificate request generation failed for run ' . (int)$runId, Zend_Log::ERR, 'certificates.log');
                }
            }
            if (!$learner['tokens']) return false;
        }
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
