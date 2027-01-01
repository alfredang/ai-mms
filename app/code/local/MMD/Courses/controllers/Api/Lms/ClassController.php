<?php
/**
 * LMS -> storefront: staff changed or deleted a non-WSQ class on the LMS Admin Calendar
 * (user request 2026-12-28, Singapore only). Logic and rules: MMD_AgentApi_Model_LmsClassEdit.
 *
 * POST /courses/api_lms_class
 * Header: X-API-Key (the registration feed key, mmd/tms_registration/feed_api_key)
 * Body:   {"dryRun": false, "runId": 5261, "classId": "C004012", "actor": "name", "action": "update",
 *          "days": ["2027-01-18", "2027-01-19"], "startTime": "09:30", "endTime": "18:30", "mode": 1, "venue": ""}
 *         action "remove_learner" + learnerEmail, or "remove_class" + removeDate (default true)
 * dryRun defaults to true: the change is checked and rolled back.
 */
class MMD_Courses_Api_Lms_ClassController extends Mage_Core_Controller_Front_Action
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
        if (!is_array($input)) {
            return $this->_json(400, array('success' => false, 'error' => 'json_body_required'));
        }
        $dryRun = !array_key_exists('dryRun', $input) || $input['dryRun'] !== false;
        try {
            return $this->_json(200, Mage::getModel('mmd_agentapi/lmsClassEdit')->apply($input, $dryRun));
        } catch (MMD_AgentApi_Model_Exception $e) {
            return $this->_json($e->getHttpStatus(), array('success' => false, 'code' => $e->getErrorCode(), 'error' => $e->getMessage()));
        } catch (Throwable $e) {
            Mage::log('LMS class edit ERROR ' . $e->getMessage(), Zend_Log::ERR, 'lms-class-calendar.log');
            return $this->_json(500, array('success' => false, 'error' => 'The storefront could not save the change. Nothing was changed.'));
        }
    }

    private function _json($status, array $body)
    {
        $this->getResponse()
            ->setHttpResponseCode($status)
            ->setHeader('Content-Type', 'application/json; charset=utf-8', true)
            ->setHeader('Cache-Control', 'no-store', true)
            ->setBody(json_encode($body));
        return $this;
    }
}
