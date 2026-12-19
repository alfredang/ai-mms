<?php
/**
 * Event trigger (every 5 minutes): tells the TMS about each non-WSQ (C-code) class as
 * soon as it ends, once, so payroll can create payouts. A class has ended once its last
 * day is over; the first run after that sends it (the rule is `end date < CURDATE()`).
 * Setup: scripts/maintenance/configure-class-completed-push.php.
 *
 *   POST {tms}/api/external/ai-mms-class-completed
 *   Header: x-api-key: <mmd/class_completed_push/api_key>
 *   Body:   { dryRun: false, class: { class_code, course_code, course_title,
 *             start_date, end_date, trainer_name, learners_attended } }
 *
 * Off until mmd/class_completed_push/enabled = 1 and mmd/class_completed_push/api_key
 * is set. The key lives in core_config_data only, never in a migration or in git.
 *
 * Send record: mmd_class_completed_push. A class is marked 'sent' only when the TMS
 * accepts it; a failed call is marked 'failed' and retried on the next run.
 * Classes with 0 learners attended are not sent (logged as skipped) until a person
 * decides that a class with no attendance should be paid.
 */
class MMD_RoleManager_Model_Cron_ClassCompletedPush
{
    const ENABLED_PATH = 'mmd/class_completed_push/enabled';
    const URL_PATH     = 'mmd/class_completed_push/url';
    const KEY_PATH     = 'mmd/class_completed_push/api_key';
    const DEFAULT_URL  = 'https://lms-tms.tertiaryinfotech.com';
    const ENDPOINT     = '/api/external/ai-mms-class-completed';
    const BATCH_SIZE   = 50;
    const LOG_FILE     = 'class-completed-push.log';

    public function run()
    {
        if (!Mage::getStoreConfigFlag(self::ENABLED_PATH)) {
            return;
        }
        $key = trim((string) Mage::getStoreConfig(self::KEY_PATH));
        if ($key === '') {
            $this->_log('ERROR: ' . self::KEY_PATH . ' is not set; nothing sent.');
            return;
        }
        $base = rtrim(trim((string) Mage::getStoreConfig(self::URL_PATH)), '/');
        if ($base === '') {
            $base = self::DEFAULT_URL;
        }
        if (stripos($base, 'https://') !== 0) {
            $this->_log('ERROR: TMS address must be https; nothing sent.');
            return;
        }

        $res      = Mage::getSingleton('core/resource');
        $read     = $res->getConnection('core_read');
        $write    = $res->getConnection('core_write');
        $ledger   = $res->getTableName('mmd_class_completed_push');
        $runsTbl  = $res->getTableName('course_runs');
        $nameAttr = (int) $read->fetchOne(
            'SELECT attribute_id FROM ' . $res->getTableName('eav_attribute')
            . " WHERE entity_type_id = 4 AND attribute_code = 'name' LIMIT 1"
        );
        $done = Mage::getModel('mmd_rolemanager/completedClasses');

        $rows = $read->fetchAll(
            "SELECT r.run_id, r.product_id, r.class_id AS class_code, r.course_sku AS course_code,
                    COALESCE(pv.value, '') AS course_title,
                    r.course_start_date AS start_date,
                    COALESCE(r.course_end_date, r.course_start_date) AS end_date,
                    TRIM(CONCAT(COALESCE(u.firstname,''), ' ', COALESCE(u.lastname,''))) AS trainer_name
               FROM `$runsTbl` r
          LEFT JOIN admin_user u ON u.user_id = r.trainer_user_id
          LEFT JOIN `$ledger` l ON l.run_id = r.run_id
          LEFT JOIN catalog_product_entity_varchar pv
                 ON pv.entity_id = r.product_id AND pv.attribute_id = $nameAttr AND pv.store_id = 0
              WHERE " . $done->whereSql() . "
                AND r.course_sku REGEXP '^C[0-9]'
                AND (l.run_id IS NULL OR l.status <> 'sent')
           ORDER BY COALESCE(r.course_end_date, r.course_start_date), r.run_id
              LIMIT " . (int) self::BATCH_SIZE
        );

        foreach ($rows as $row) {
            try {
                $count = $done->attendedCount($row['run_id'], $row['product_id'], $row['start_date'], $row['end_date']);
                if ($count < 1) {
                    $this->_log('SKIP ' . $row['class_code'] . ': 0 learners attended (not sent).');
                    continue;
                }
                $payload = array(
                    'dryRun' => false,
                    'class'  => array(
                        'class_code'        => (string) $row['class_code'],
                        'course_code'       => (string) $row['course_code'],
                        'course_title'      => (string) $row['course_title'],
                        'start_date'        => (string) $row['start_date'],
                        'end_date'          => (string) $row['end_date'],
                        'trainer_name'      => (string) $row['trainer_name'],
                        'learners_attended' => $count,
                    ),
                );
                list($ok, $msg) = $this->_post($base . self::ENDPOINT, $key, $payload);
                $this->_record($write, $ledger, $row, $ok, $msg);
                $this->_log(($ok ? 'SENT ' : 'FAILED ') . $row['class_code'] . ' (' . $count . ' attended): ' . $msg);
            } catch (Exception $e) {
                $this->_log('ERROR ' . $row['class_code'] . ': ' . $e->getMessage());
            }
        }
    }

    /**
     * @return array [bool ok, string message]  The message never contains the key.
     */
    protected function _post($url, $key, array $payload)
    {
        try {
            $client = new Varien_Http_Client($url);
            $client->setMethod(Zend_Http_Client::POST)
                ->setHeaders(array('x-api-key' => $key))
                ->setRawData(json_encode($payload), 'application/json')
                ->setConfig(array('timeout' => 30));
            $resp = $client->request();
            $raw  = (string) $resp->getBody();
            $body = json_decode($raw, true);
            $ok   = $resp->isSuccessful() && !(is_array($body) && isset($body['success']) && $body['success'] === false);
            return array($ok, 'HTTP ' . $resp->getStatus() . ' ' . substr(strip_tags($raw), 0, 200));
        } catch (Exception $e) {
            return array(false, $e->getMessage());
        }
    }

    protected function _record($write, $ledger, array $row, $ok, $msg)
    {
        $write->query(
            "INSERT INTO `$ledger` (run_id, class_id, status, attempts, last_error, sent_at)
             VALUES (?, ?, ?, 1, ?, ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status), attempts = attempts + 1,
                                     last_error = VALUES(last_error), sent_at = VALUES(sent_at)",
            array(
                (int) $row['run_id'],
                (string) $row['class_code'],
                $ok ? 'sent' : 'failed',
                $ok ? null : substr((string) $msg, 0, 500),
                $ok ? Varien_Date::now() : null,
            )
        );
    }

    protected function _log($line)
    {
        Mage::log('[' . date('Y-m-d H:i:s') . '] ' . $line, null, self::LOG_FILE, true);
    }
}
