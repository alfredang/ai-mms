<?php
/**
 * A funded (TGS-) order goes to the LMS-TMS the moment it is placed or cancelled, with all its
 * details (user rule 2026-12-17: "instead of scheduling to check, auto trigger from the ai-mms
 * ... send all the details"). No cron: this observer is the only trigger.
 *
 * What is sent: POST <lms>/api/external/mms-order {dryRun:false, pull:true, orders:[...]}, one
 * registration-feed receipt per TGS- item (MMD_Courses_Model_TmsRegistrationFeed::orderReceipts):
 * learner (name, email, phone, billing details), course (code, title), class dates and times,
 * course run ID, sponsorship, quantity, payment, order status, plus the sponsoring company (with
 * its UEN and contact) and the self-sponsored learner's TPG details (`learner`: NRIC/FIN, date of
 * birth, nationality, education) from SG checkout step 2, all built by the receipt itself
 * (TmsRegistrationFeed::orderParties), so the feed carries them too. `pull:true` makes the LMS also read the feed, so an order an earlier
 * call missed comes in with the next one.
 *
 * Receipt check (user rule 2026-12-17): the LMS answers with `savedItemIds`. Every pushed item
 * must be there; when the answer is slow or does not list an item, the LMS is asked again
 * (GET ?orderItemIds=) after RECHECK_SECS. An item it still does not hold is emailed as an
 * escalation alert, To mmd/lms_order_trigger/alert_to, Cc mmd/lms_order_trigger/alert_cc (the
 * Agentic Workflows page → WSQ Registration → Email Alerts). No To, or not the live site:
 * nothing is sent, the log says so.
 *
 * Storefront safety: the observer only notes the order. At the end of the request each noted
 * order is handed to its own background process (scripts/maintenance/lms-order-push.php
 * --checkout), so the buyer's page never waits for the LMS: Apache mod_php, which this image
 * runs, has no fastcgi_finish_request() and holds the page open until every shutdown function
 * has finished (measured 2026-12-18). Only when the process cannot be started is the call made
 * in the request itself. Every error is caught and logged, so checkout is never broken.
 *
 * Settings (core_config_data, default scope):
 *   mmd/lms_order_trigger/enabled    1 = on. Off unless set: each site opts in. Singapore only.
 *   mmd/lms_order_trigger/lms_url    LMS-TMS address (https). Falls back to mmd/trainer_import/lms_url.
 *   mmd/lms_order_trigger/api_key    LMS x-api-key. Falls back to mmd/trainer_import/api_key.
 *   mmd/lms_order_trigger/alert_to   Escalation To (comma separated).
 *   mmd/lms_order_trigger/alert_cc   Escalation Cc (comma separated).
 * Log: var/log/lms-order-push.log
 */
class MMD_Courses_Model_LmsOrderPush
{
    const ENABLED_PATH  = 'mmd/lms_order_trigger/enabled';
    const URL_PATH      = 'mmd/lms_order_trigger/lms_url';
    const KEY_PATH      = 'mmd/lms_order_trigger/api_key';
    const ALERT_TO_PATH = 'mmd/lms_order_trigger/alert_to';
    const ALERT_CC_PATH = 'mmd/lms_order_trigger/alert_cc';
    const ENDPOINT      = '/api/external/mms-order';
    /** The LMS's Execution tab of one of its workflows (read only). */
    const EXECUTIONS    = '/api/admin/workflow-executions?workflow=';
    const LOG_FILE      = 'lms-order-push.log';
    /** The LMS moves every open order on in the same call, so its answer can be slow. */
    const TIMEOUT_SECS  = 40;
    /** A slow or incomplete answer: look again after this many seconds, once. */
    const RECHECK_SECS  = 45;

    /** increment_id => 'placed' | 'cancelled', pushed at the end of this request. */
    private static $_queue = array();
    private static $_registered = false;

    /** Observer: sales_order_place_after (website checkout and admin-created orders). */
    public function onOrderPlaced(Varien_Event_Observer $observer)
    {
        $this->_note($observer->getEvent()->getOrder(), 'placed');
    }

    /** Observer: order_cancel_after (an order cancelled in the admin). */
    public function onOrderCancelled(Varien_Event_Observer $observer)
    {
        $this->_note($observer->getEvent()->getOrder(), 'cancelled');
    }

    private function _note($order, $why)
    {
        try {
            if (!$order || !$this->isOn()) return;
            $funded = false;
            foreach ($order->getAllItems() as $item) {
                if (!$item->getParentItemId() && stripos((string) $item->getSku(), 'TGS-') === 0) { $funded = true; break; }
            }
            // The order has no entity id yet at sales_order_place_after: it is saved after the event.
            $increment = (string) $order->getIncrementId();
            if (!$funded || $increment === '') return;
            if (!isset(self::$_queue[$increment]) || $why === 'cancelled') self::$_queue[$increment] = $why;
            if (!self::$_registered) {
                self::$_registered = true;
                register_shutdown_function(array(__CLASS__, 'flushQueue'));
            }
        } catch (Throwable $e) {
            $this->_log('ERROR noting order: ' . $e->getMessage());
        }
    }

    /** Shutdown: each order goes to the LMS from a background process, so the buyer's page is not held. */
    public static function flushQueue()
    {
        if (!self::$_queue) return;
        foreach (self::$_queue as $increment => $why) {
            if (self::_spawn($increment, $why)) unset(self::$_queue[$increment]);
        }
        if (!self::$_queue) return;
        try {
            if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) session_write_close();
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            ignore_user_abort(true);
            @set_time_limit(self::TIMEOUT_SECS + self::RECHECK_SECS + 60);
        } catch (Throwable $e) {
            // The page has gone or is going: carry on.
        }
        $self  = new self();
        $queue = self::$_queue;
        self::$_queue = array();
        foreach ($queue as $increment => $why) {
            try {
                $self->_log($self->push($increment, $why));
            } catch (Throwable $e) {
                $self->_log("ERROR order $increment ($why): " . $e->getMessage());
                $alert = $self->escalate($increment, array(), 'The storefront could not send the order: ' . $e->getMessage());
                $self->_execution($increment, $why, microtime(true), null, array('send' => array('error', $e->getMessage()), 'alert' => $self->_alertStep($alert)));
            }
        }
    }

    /**
     * Start `php scripts/maintenance/lms-order-push.php <order> --checkout [--cancelled]` detached from
     * this request. False when it cannot be started (exec off, no php binary): the caller sends inline.
     * MMS_COUNTRY_CODE is passed on because isOn() was already true here and the script checks it again.
     */
    private static function _spawn($increment, $why)
    {
        try {
            if (PHP_SAPI === 'cli' || !function_exists('exec') || !preg_match('/^[A-Za-z0-9-]+$/', (string) $increment)) return false;
            $php    = PHP_BINDIR . '/php';
            $script = Mage::getBaseDir() . '/scripts/maintenance/lms-order-push.php';
            if (!is_executable($php) || !is_file($script)) return false;
            $cmd = 'MMS_COUNTRY_CODE=SG ' . escapeshellarg($php) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg((string) $increment)
                . ' --checkout' . ($why === 'cancelled' ? ' --cancelled' : '') . ' < /dev/null > /dev/null 2>&1 &';
            $out = array();
            $rc  = 1;
            exec($cmd, $out, $rc);
            return $rc === 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function isOn()
    {
        if (strtoupper((string) getenv('MMS_COUNTRY_CODE')) !== 'SG') return false;
        return (string) $this->_setting(self::ENABLED_PATH) === '1';
    }

    /**
     * Send one order to the LMS and check it arrived. $dryRun builds the payload and calls nothing.
     * Returns a one-line outcome (also for scripts and manual checks).
     */
    public function push($incrementId, $why = 'placed', $dryRun = false)
    {
        $t0    = microtime(true);
        $order = Mage::getModel('sales/order')->loadByIncrementId((string) $incrementId);
        if (!$order->getId()) return "SKIP order $incrementId ($why): not saved (checkout did not complete)";
        $receipts = Mage::getModel('courses/tmsRegistrationFeed')->orderReceipts($order->getId());
        if (!$receipts) {
            // The order has a TGS- course (that is why it was noted), but the registration feed does not
            // carry it (feed scope not configured, another store, an unusual course code): the LMS will
            // never get it, so this is the "LMS has the order? No" escalation of the WSQ Registration Subflow.
            $line = "NOT SENT order $incrementId ($why): no funded item in the registration feed scope";
            if ($dryRun) return $line;
            $alert = $this->escalate($incrementId, array(), 'The order is not in the registration feed the LMS reads (check mmd/tms_registration/* and the course code), so it was not sent.', $order);
            $this->_execution($incrementId, $why, $t0, $order, array('send' => array('error', 'The order is not in the registrations the LMS reads: check the course code'),
                'alert' => $this->_alertStep($alert)));
            return $line . '. Alert: ' . $alert;
        }
        $itemIds = array();
        foreach ($receipts as $receipt) $itemIds[] = (int) $receipt['orderItemId'];
        $what = "order $incrementId ($why), item(s) " . implode(',', $itemIds);
        if ($dryRun) return "would send $what: " . json_encode(array('dryRun' => false, 'pull' => true, 'orders' => $receipts));

        $call = $this->_post(array('dryRun' => false, 'pull' => true, 'orders' => $receipts));
        $missing = $itemIds;
        if ($call['saved'] !== null) $missing = array_values(array_diff($itemIds, $call['saved']));
        if (!$missing) {
            $this->_execution($incrementId, $why, $t0, $order, array('send' => array('ok', count($itemIds) . ' course(s) sent'),
                'held' => array('ok', 'The LMS confirmed it has the order')));
            return "SENT $what: " . $call['detail'];
        }

        // A slow or incomplete answer: the LMS may still be working. Look again once.
        sleep(self::RECHECK_SECS);
        $held = $this->_held($missing);
        if ($held !== null) $missing = array_values(array_diff($missing, $held));
        if (!$missing) {
            $this->_execution($incrementId, $why, $t0, $order, array('send' => array('ok', count($itemIds) . ' course(s) sent'),
                'held' => array('ok', 'The LMS confirmed it has the order on the second look')));
            return "SENT $what (confirmed on the second look): " . $call['detail'];
        }

        $reason = $call['detail'] . ($held === null ? '; the second look also failed' : '; still not in the LMS ' . self::RECHECK_SECS . 's later');
        $alert = $this->escalate($incrementId, $missing, $reason, $order, $receipts);
        $this->_execution($incrementId, $why, $t0, $order, array('send' => array($call['saved'] === null ? 'error' : 'ok', $call['detail']),
            'held' => array('error', 'The LMS has not confirmed the order: ' . $reason), 'alert' => $this->_alertStep($alert)));
        return "NOT RECEIVED $what, missing " . implode(',', $missing) . ": $reason. Alert: $alert";
    }

    /** Execution log (Agentic Workflows → WSQ Registration and Web Registration → Execution). Never throws. */
    private function _execution($incrementId, $why, $t0, $order, array $steps)
    {
        $cancelled = $why === 'cancelled';
        $ok        = !in_array('error', array_column($steps, 0), true);
        $wait      = array('wait', 'Waiting for the LMS to enrol the learner');
        $steps     = array('order' => array('ok', ($cancelled ? 'Cancelled order ' : 'Order ') . $incrementId)) + $steps;
        if ($ok) {
            $steps += $cancelled
                ? array('enrol' => array('skip', 'The order was cancelled'), 'end' => array('skip', 'The order was cancelled'))
                : array('enrol' => $wait, 'end' => array('wait', 'Set by the LMS when every WSQ course of the order is enrolled'));
        }
        $subject = 'Order ' . $incrementId . ($order && $order->getId() ? ' · ' . $order->getCustomerName() : '');
        MMD_WorkflowGuides_Model_Execution::log('wsq-registration',
            array('ref' => 'order:' . $incrementId . ($cancelled ? ':cancelled' : ''), 'subject' => $subject,
                'trigger' => $cancelled ? 'Order cancelled' : 'Website order', 'started' => $t0, 'attempt' => true), $steps);
        if ($cancelled) return;
        MMD_WorkflowGuides_Model_Execution::log('registration',
            array('ref' => 'order:' . $incrementId, 'subject' => $subject, 'trigger' => 'Website order', 'started' => $t0),
            array('order' => array('ok', 'Order ' . $incrementId), 'type' => array('ok', 'Each course goes to its own subflow'),
                'wsq' => $ok ? $wait : array('error', 'The order did not reach the LMS: see WSQ Registration'))
            + ($ok ? array('end' => $wait) : array()));
    }

    /** escalate()'s outcome as a step of the execution log. */
    private function _alertStep($outcome)
    {
        return array(strpos($outcome, 'sent to ') === 0 ? 'ok' : 'error', ucfirst($outcome));
    }

    /** POST the orders. saved = the item ids the LMS says it holds, null when the answer did not say. */
    private function _post(array $payload)
    {
        $conn = $this->_connection();
        if (!$conn) return array('saved' => null, 'detail' => 'LMS address (https) or API key is not set on the storefront');
        $res = $this->_request('POST', $conn['url'] . self::ENDPOINT, $conn['key'], json_encode($payload), self::TIMEOUT_SECS);
        if ($res['error'] !== '') return array('saved' => null, 'detail' => $res['error']);
        $json = $res['json'];
        if ($res['status'] !== 200 || !is_array($json) || empty($json['success'])) {
            return array('saved' => null, 'detail' => 'LMS answered HTTP ' . $res['status']
                . (is_array($json) && !empty($json['error']) ? ': ' . mb_substr((string) $json['error'], 0, 200) : ''));
        }
        $detail = 'received ' . (int) ($json['received'] ?? 0) . ', new ' . (int) ($json['created'] ?? 0);
        if (isset($json['enabled']) && !$json['enabled']) $detail .= ', the LMS order enrolment flow is OFF';
        if (!empty($json['busy'])) $detail .= ', the LMS flow was busy with another run';
        $saved = isset($json['savedItemIds']) && is_array($json['savedItemIds']) ? array_map('intval', $json['savedItemIds']) : null;
        return array('saved' => $saved, 'detail' => $detail);
    }

    /** Which of these items the LMS holds, or null when it could not be asked. */
    private function _held(array $itemIds)
    {
        $conn = $this->_connection();
        if (!$conn || !$itemIds) return null;
        $res = $this->_request('GET', $conn['url'] . self::ENDPOINT . '?orderItemIds=' . implode(',', array_map('intval', $itemIds)), $conn['key'], null, 15);
        if ($res['error'] !== '' || $res['status'] !== 200 || !is_array($res['json']) || empty($res['json']['success'])) return null;
        $held = array();
        foreach ((array) ($res['json']['orders'] ?? array()) as $row) {
            if (isset($row['orderItemId'])) $held[] = (int) $row['orderItemId'];
        }
        return $held;
    }

    /**
     * The executions of one LMS workflow as its own Execution tab lists them (newest 200, with their steps),
     * for the Execution tab here. null = this site does not use the LMS (Singapore only), false = no answer.
     */
    public function executions($workflow)
    {
        $conn = strtoupper((string) getenv('MMS_COUNTRY_CODE')) === 'SG' ? $this->_connection() : null;
        if (!$conn) return null;
        $res = $this->_request('GET', $conn['url'] . self::EXECUTIONS . rawurlencode($workflow), $conn['key'], null, 10);
        $ok  = $res['error'] === '' && $res['status'] === 200 && isset($res['json']['executions'])
            && is_array($res['json']['executions']) && empty($res['json']['unread']);
        if (!$ok) $this->_log('Execution list ' . $workflow . ' not read from the LMS: ' . ($res['error'] !== '' ? $res['error'] : 'HTTP ' . $res['status']));
        return $ok ? $res['json']['executions'] : false;
    }

    private function _request($method, $url, $key, $body, $timeout)
    {
        $ch = curl_init($url);
        $opts = array(
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => array('x-api-key: ' . $key, 'Content-Type: application/json', 'Accept: application/json'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        );
        if ($body !== null) $opts[CURLOPT_POSTFIELDS] = $body;
        curl_setopt_array($ch, $opts);
        $raw    = curl_exec($ch);
        $errno  = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($errno === CURLE_OPERATION_TIMEDOUT) return array('status' => 0, 'json' => null, 'error' => "no answer within {$timeout}s");
        if ($errno) return array('status' => 0, 'json' => null, 'error' => 'connection failed (curl ' . $errno . ')');
        return array('status' => $status, 'json' => json_decode((string) $raw, true), 'error' => '');
    }

    /** The LMS address and key for other storefront-to-LMS calls (MMD_Appeal), or null. */
    public function lmsConnection()
    {
        return $this->_connection();
    }

    /** The LMS address (plain https only) and key, or null. */
    private function _connection()
    {
        $url = $this->lmsUrl();
        $key = '';
        foreach (array(self::KEY_PATH, 'mmd/trainer_import/api_key') as $path) {
            $key = trim((string) $this->_setting($path));
            if ($key !== '') break;
        }
        return $url !== '' && $key !== '' ? array('url' => $url, 'key' => $key) : null;
    }

    /** The LMS address when it is a plain https URL, else ''. Anything else is never called. */
    public function lmsUrl()
    {
        foreach (array(self::URL_PATH, 'mmd/trainer_import/lms_url') as $path) {
            $url = rtrim(trim((string) $this->_setting($path)), '/');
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

    /**
     * Email the "order not received by the TMS" escalation. Returns what happened, for the log.
     * $order / $receipts may be empty when the order could not be read.
     */
    public function escalate($incrementId, array $missing, $reason, $order = null, array $receipts = array())
    {
        $status = Mage::helper('mmd_workflowguides/status');
        $to = $status->addresses(self::ALERT_TO_PATH);
        $cc = array_values(array_diff($status->addresses(self::ALERT_CC_PATH), $to));
        if (!$to) return 'not sent: no To address saved (Agentic Workflows → WSQ Registration → Email alerts)';
        // Local copies of the database hold the live Gmail account: only the live site sends.
        if (!Mage::getModel('mmd_rolemanager/classLearnerMail')->isProductionSite()) return 'not sent: this is not the live site';

        $h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
        $rows = '';
        foreach ($receipts as $r) {
            if ($missing && !in_array((int) $r['orderItemId'], $missing, true)) continue;
            $p = is_array($r['person'] ?? null) ? $r['person'] : array();
            $f = is_array($r['facts'] ?? null) ? $r['facts'] : array();
            $rows .= '<tr><td>' . $h($r['orderItemId']) . '</td><td>' . $h($r['courseCode']) . ' ' . $h($r['courseTitle']) . '</td><td>'
                . $h($r['startDate']) . ($r['endDate'] && $r['endDate'] !== $r['startDate'] ? ' to ' . $h($r['endDate']) : '') . '</td><td>'
                . $h($p['name'] ?? '') . '<br>' . $h($p['email'] ?? '') . '<br>' . $h($p['phone'] ?? '') . '</td><td>'
                . $h($f['sponsorship'] ?? 'not chosen') . '</td></tr>';
        }
        $orderUrl = $order && $order->getId()
            ? Mage::helper('adminhtml')->getUrl('adminhtml/sales_order/view', array('order_id' => $order->getId(), '_nosid' => true)) : '';
        $subject = 'Escalation: website order ' . $incrementId . ' did not reach the LMS';
        $html = '<p>Please check: website order <b>' . $h($incrementId) . '</b> for a funded course was sent to the LMS, '
            . 'but the LMS has not confirmed it received the order, so its SWDA or company form has not gone out.</p>'
            . '<p><b>Reason:</b> ' . $h($reason) . '</p>'
            . ($rows !== '' ? '<table border="1" cellpadding="6" cellspacing="0" style="border-collapse:collapse">'
                . '<tr><th>Order item</th><th>Course</th><th>Class dates</th><th>Learner</th><th>Sponsorship</th></tr>' . $rows . '</table>' : '')
            . '<p><b>What to do:</b> open LMS → Training Provider → Templates → Order Enrolment Emails and check the order is listed '
            . 'and the flow is switched on. If it is not there, it comes in with the next website order, or post it again from the '
            . 'storefront server: <code>php scripts/maintenance/lms-order-push.php ' . $h($incrementId) . '</code>.</p>'
            . ($orderUrl !== '' ? '<p>Order on the storefront: <a href="' . $h($orderUrl) . '">' . $h($incrementId) . '</a></p>' : '');
        try {
            $first = array_shift($to);
            Mage::helper('mmd_email/gmail')->send($first, $subject, $html, '', array_merge($to, $cc));
            return 'sent to ' . $first . ($to || $cc ? ' cc ' . implode(', ', array_merge($to, $cc)) : '');
        } catch (Throwable $e) {
            return 'FAILED to send: ' . $e->getMessage();
        }
    }

    /** Read straight from the table: the config cache can be behind. */
    private function _setting($path)
    {
        $resource = Mage::getSingleton('core/resource');
        $value = $resource->getConnection('core_read')->fetchOne(
            'SELECT value FROM `' . $resource->getTableName('core/config_data') . '` WHERE scope = ? AND scope_id = 0 AND path = ?',
            array('default', $path));
        return $value === false ? null : $value;
    }

    public function _log($msg)
    {
        Mage::log($msg, null, self::LOG_FILE, true);
    }
}
