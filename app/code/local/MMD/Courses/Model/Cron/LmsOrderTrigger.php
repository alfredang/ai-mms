<?php
/**
 * Backend cron (every minute, Singapore only): tells the LMS-TMS that a new order for a
 * funded (TGS-) course was placed, so its Order Enrolment flow starts at once instead of
 * waiting for its own 10-minute read of the registration feed.
 *
 * The call carries no order data: it is POST /api/external/mms-order {dryRun:false, pull:true},
 * and the LMS then reads the new orders from the registration feed (TmsRegistrationFeed), the
 * one source it already trusts. If this cron is off, paused or failing, the LMS still picks
 * the order up on its next scheduled read; nothing is lost.
 *
 * Frontend invariant: only Magento's cron runs this. No storefront request (checkout, order
 * placement) ever calls the LMS. Sales tables are read only. The one value written is the
 * pointer core_config_data['mmd/lms_order_trigger/last_item_id'].
 *
 * Settings (core_config_data, default scope):
 *   mmd/lms_order_trigger/enabled   1 = on. Off unless set: each site opts in.
 *   mmd/lms_order_trigger/lms_url   LMS-TMS address (https). Falls back to mmd/trainer_import/lms_url.
 *   mmd/lms_order_trigger/api_key   LMS x-api-key. Falls back to mmd/trainer_import/api_key.
 */
class MMD_Courses_Model_Cron_LmsOrderTrigger
{
    const ENABLED_PATH = 'mmd/lms_order_trigger/enabled';
    const POINTER_PATH = 'mmd/lms_order_trigger/last_item_id';
    const URL_PATH     = 'mmd/lms_order_trigger/lms_url';
    const KEY_PATH     = 'mmd/lms_order_trigger/api_key';
    const ENDPOINT     = '/api/external/mms-order';
    const LOG_FILE     = 'lms-order-trigger.log';
    /** The LMS works on after the call ends, so a slow answer is not a failed call. */
    const TIMEOUT_SECS = 25;

    /** Cron entry point, wired from config.xml <crontab>. */
    public function run()
    {
        try {
            $this->tick(false);
        } catch (Exception $e) {
            $this->_log('ERROR ' . $e->getMessage());
        }
    }

    /**
     * One pass. $dryRun reports what would happen and neither calls the LMS nor moves the pointer.
     * Returns a one-line outcome (also for scripts/tests and manual checks).
     */
    public function tick($dryRun = false)
    {
        if (strtoupper((string) getenv('MMS_COUNTRY_CODE')) !== 'SG') return 'skipped: not the Singapore site';
        $resource = Mage::getSingleton('core/resource');
        $read     = $resource->getConnection('core_read');
        if (!$this->_setting($read, self::ENABLED_PATH)) return 'skipped: mmd/lms_order_trigger/enabled is not 1';

        $items = $resource->getTableName('sales/order_item');
        $max   = (int) $read->fetchOne("SELECT COALESCE(MAX(item_id),0) FROM `$items`");
        $saved = $this->_setting($read, self::POINTER_PATH);
        if ($saved === null || $saved === '') {
            // First run: start from now. Orders placed before the trigger existed are the LMS feed's to read.
            if (!$dryRun) $this->_savePointer($max);
            return "started: watching order items after $max";
        }
        $last = (int) $saved;
        if ($max <= $last) return 'nothing new';

        $new = $read->fetchCol(
            "SELECT item_id FROM `$items`
              WHERE item_id > ? AND item_id <= ? AND parent_item_id IS NULL AND sku LIKE 'TGS-%'
              ORDER BY item_id ASC",
            array($last, $max)
        );
        if (!$new) {
            if (!$dryRun) $this->_savePointer($max);
            return 'no funded order among the new items';
        }
        $what = count($new) . ' funded order item(s) ' . reset($new) . '..' . end($new);
        if ($dryRun) return "would call the LMS: $what";

        $call = $this->_callLms($read);
        if ($call['delivered']) {
            $this->_savePointer($max);
            $this->_log("SENT $what: " . $call['detail']);
            return "sent: $what (" . $call['detail'] . ')';
        }
        // Pointer stays: the next tick tries again. The LMS's own scheduled read is the fallback.
        $this->_log("RETRY $what: " . $call['detail']);
        return "not delivered, will retry: $what (" . $call['detail'] . ')';
    }

    /** The LMS address when it is a plain https URL, else ''. Anything else is never called. */
    public function lmsUrl($read = null)
    {
        $read = $read ?: Mage::getSingleton('core/resource')->getConnection('core_read');
        foreach (array(self::URL_PATH, 'mmd/trainer_import/lms_url') as $path) {
            $url = rtrim(trim((string) $this->_setting($read, $path)), '/');
            if ($url === '') continue;
            return self::isHttpsUrl($url) ? $url : '';
        }
        return '';
    }

    public static function isHttpsUrl($url)
    {
        $parts = parse_url((string) $url);
        return is_array($parts) && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && !empty($parts['host']) && empty($parts['user']) && empty($parts['pass'])
            && empty($parts['query']) && empty($parts['fragment']);
    }

    private function _callLms($read)
    {
        $url = $this->lmsUrl($read);
        $key = '';
        foreach (array(self::KEY_PATH, 'mmd/trainer_import/api_key') as $path) {
            $key = trim((string) $this->_setting($read, $path));
            if ($key !== '') break;
        }
        if ($url === '' || $key === '') return array('delivered' => false, 'detail' => 'LMS address (https) or API key is not set');

        $ch = curl_init($url . self::ENDPOINT);
        curl_setopt_array($ch, array(
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode(array('dryRun' => false, 'pull' => true)),
            CURLOPT_HTTPHEADER     => array('x-api-key: ' . $key, 'Content-Type: application/json', 'Accept: application/json'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => self::TIMEOUT_SECS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        ));
        $body   = curl_exec($ch);
        $errno  = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $sent   = (float) curl_getinfo($ch, CURLINFO_PRETRANSFER_TIME) > 0;
        curl_close($ch);

        // The request reached the LMS and it is still working: it finishes on its own.
        if ($errno === CURLE_OPERATION_TIMEDOUT && $sent) return array('delivered' => true, 'detail' => 'LMS still working after ' . self::TIMEOUT_SECS . 's');
        if ($errno) return array('delivered' => false, 'detail' => 'connection failed (curl ' . $errno . ')');
        $json = json_decode((string) $body, true);
        if ($status !== 200 || !is_array($json) || empty($json['success'])) return array('delivered' => false, 'detail' => 'LMS answered HTTP ' . $status);
        // Another run held the LMS flow for the whole wait, and may have read the feed before this order.
        if (!empty($json['busy'])) return array('delivered' => false, 'detail' => 'LMS flow busy');
        return array('delivered' => true, 'detail' => 'received ' . (int) ($json['received'] ?? 0) . ', new ' . (int) ($json['created'] ?? 0)
            . (isset($json['enabled']) && !$json['enabled'] ? ', LMS flow is off' : ''));
    }

    /** Read straight from the table: the config cache can be a tick behind the pointer. */
    private function _setting($read, $path)
    {
        $table = Mage::getSingleton('core/resource')->getTableName('core/config_data');
        $value = $read->fetchOne("SELECT value FROM `$table` WHERE scope = 'default' AND scope_id = 0 AND path = ?", array($path));
        return $value === false ? null : $value;
    }

    private function _savePointer($value)
    {
        Mage::getModel('core/config')->saveConfig(self::POINTER_PATH, (string) (int) $value, 'default', 0);
    }

    private function _log($msg)
    {
        Mage::log($msg, null, self::LOG_FILE, true);
    }
}
