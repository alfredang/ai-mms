<?php
/**
 * TMS -> storefront: a funded order's learner is enrolled (user rule 2026-12-17).
 *
 * POST /courses/api_tms_order_enrolled
 * Header: X-API-Key (the TMS registration feed key, mmd/tms_registration/feed_api_key)
 * Body:   {"dryRun": false, "orders": [{"orderNumber": "100012345", "orderItemIds": [67890], "courseRunId": "1234567"}]}
 *
 * ai-lms-tms calls it once the learner is enrolled on TPGateway and on the class of the TMS Admin
 * Calendar. When every funded item of the order is reported, the order status becomes "Enrolled";
 * otherwise the order keeps Pending / Processing. dryRun defaults to true. Logic:
 * MMD_Courses_Model_TmsOrderEnrolled.
 */
class MMD_Courses_Api_Tms_Order_EnrolledController extends Mage_Core_Controller_Front_Action
{
    public function indexAction()
    {
        if (!$this->getRequest()->isPost()) {
            return $this->_json(405, array('success' => false, 'error' => 'method_not_allowed'));
        }
        $key = (string) Mage::getStoreConfig('mmd/tms_registration/feed_api_key', 0);
        if ($key === '') {
            return $this->_json(503, array('success' => false, 'error' => 'api_disabled'));
        }
        if (!hash_equals($key, (string) $this->getRequest()->getHeader('X-API-Key'))) {
            return $this->_json(401, array('success' => false, 'error' => 'unauthorized'));
        }
        $raw = (string) $this->getRequest()->getRawBody();
        if (strlen($raw) > 65536) {
            return $this->_json(413, array('success' => false, 'error' => 'request_too_large'));
        }
        $input = json_decode($raw, true);
        if (!is_array($input) || !isset($input['orders']) || !is_array($input['orders']) || count($input['orders']) > 100) {
            return $this->_json(400, array('success' => false, 'error' => 'orders_array_required'));
        }
        $dryRun = !array_key_exists('dryRun', $input) || $input['dryRun'] !== false;
        try {
            $results = Mage::getModel('courses/tmsOrderEnrolled')->apply($input['orders'], $dryRun);
        } catch (Exception $e) {
            Mage::logException($e);
            return $this->_json(500, array('success' => false, 'error' => 'update_failed'));
        }
        return $this->_json(200, array('success' => true, 'dryRun' => $dryRun, 'results' => $results));
    }

    private function _json($status, array $body)
    {
        $this->getResponse()
            ->setHttpResponseCode($status)
            ->setHeader('Content-Type', 'application/json; charset=utf-8', true)
            ->setHeader('Cache-Control', 'no-store', true)
            ->setBody(Mage::helper('core')->jsonEncode($body));
        return $this;
    }
}
