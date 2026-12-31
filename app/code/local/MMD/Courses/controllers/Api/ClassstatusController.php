<?php
/** GET /courses/api_classstatus?sku=C814[&date=2027-01-07]. Singapore Sales only. */
class MMD_Courses_Api_ClassstatusController extends Mage_Core_Controller_Front_Action
{
    // SHA-256 fingerprint only. The random 256-bit key is held by n8n.
    // Override the verifier in the environment to rotate, or set it to "disabled" to revoke.
    private const SALES_VERIFIER = 'fbc1ea915cd6f1b4449b01608f9a2961edf348499fe31c5f50a8057d4b86c76e';

    public function indexAction()
    {
        $request = $this->getRequest();
        if ($request->getMethod() !== 'GET') return $this->reply(405, array('error' => 'get_only'));
        $expected = getenv('MMS_SALES_STATUS_SHA256');
        $key = (string) $request->getHeader('X-MMS-Class-Status');
        if ($key === '' || !hash_equals($expected === false ? self::SALES_VERIFIER : $expected, hash('sha256', $key))) {
            return $this->reply(401, array('error' => 'unauthorized'));
        }
        if (getenv('MMS_MODE') === 'country' || (int) Mage::app()->getStore()->getWebsiteId() !== 1) {
            return $this->reply(404, array('error' => 'site_unavailable'));
        }
        $code = $request->getQuery('sku', '');
        $date = $request->getQuery('date', '');
        if (!is_string($code) || !preg_match('/^C[0-9]{1,6}$/D', $code)
            || !is_string($date) || ($date !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $m)
                || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])))) {
            return $this->reply(400, array('error' => 'invalid_course_or_date'));
        }
        try {
            return $this->reply(200, array('success' => true, 'data' => $this->classes($code, $date)));
        } catch (Throwable $e) {
            Mage::logException($e);
            return $this->reply(503, array('error' => 'lookup_unavailable'));
        }
    }

    private function classes($code, $date)
    {
        $res = Mage::getSingleton('core/resource');
        $db = $res->getConnection('core_read');
        $product = Mage::getModel('catalog/product');
        $id = (int) $product->getIdBySku($code);
        if (!$id || !$db->fetchOne('SELECT 1 FROM ' . $res->getTableName('catalog/product_website')
            . ' WHERE website_id = 1 AND product_id = ?', array($id))) return array();
        $product->setStoreId(1)->load($id);
        if ((string) $product->getSku() !== $code || (int) $product->getStatus() !== 1) return array();

        $learners = $res->getTableName('course_run_enrolments');
        $query = $db->select()->from(array('cr' => $res->getTableName('course_runs')), array(
            'run_id', 'class_id', 'course_start_date', 'course_end_date', 'trainer_user_id', 'trainer_option_id',
            'has_learner' => new Zend_Db_Expr("EXISTS (SELECT 1 FROM $learners e
                WHERE e.run_id = cr.run_id AND e.product_id = cr.product_id)")
        ))->where('cr.product_id = ?', $id)->order(array('cr.course_start_date ASC', 'cr.run_id ASC'))->limit(51);
        if ($date !== '') {
            $query->where('cr.course_start_date <= ?', $date)
                ->where('COALESCE(cr.course_end_date, cr.course_start_date) >= ?', $date);
        } else {
            $query->where('cr.course_start_date >= ?', Mage::getModel('core/date')->date('Y-m-d'));
        }
        $runs = $db->fetchAll($query);
        // Never silently select a single run from a truncated date match.
        if (count($runs) > 50 && $date !== '') throw new RuntimeException('Too many matching classes');
        $provider = trim((string) Mage::getStoreConfig('mmd/tms_handover/provider_id'));
        $handover = Mage::helper('mmd_rolemanager/handover');
        $out = array();
        foreach (array_slice($runs, 0, 50) as $run) {
            $link = $handover->link($run['run_id']);
            if ($link && $provider !== '' && $link['provider_id'] !== $provider) continue;
            // Same assignment and cancellation checks as ClassDetails, without loading any names or contacts.
            $assigned = !empty($run['trainer_user_id']) || !empty($run['trainer_option_id']);
            if (!$assigned && $link) {
                $result = json_decode((string) $link['result_json'], true);
                $ids = array_filter(array_map('intval', (array) ($result['trainer_user_ids'] ?? array())));
                if ($ids) $assigned = (bool) $db->fetchOne($db->select()->from($res->getTableName('admin/user'), 'user_id')
                    ->where('user_id IN (?)', $ids)->limit(1));
            }
            $out[] = array(
                'course_code' => $code, 'course_title' => (string) $product->getName(),
                'course_run_id' => (string) $run['class_id'],
                'start_date' => $run['course_start_date'], 'end_date' => $run['course_end_date'],
                'class_status' => Mage::helper('mmd_rolemanager')->classStatus(
                    $assigned, (int) $run['has_learner'], $run['course_start_date'], $link && !(int) $link['active'])
            );
        }
        return $out;
    }

    private function reply($status, array $body)
    {
        $this->getResponse()->setHttpResponseCode($status)
            ->setHeader('Content-Type', 'application/json; charset=utf-8', true)
            ->setHeader('Cache-Control', 'private, no-store', true)
            ->setBody(json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
