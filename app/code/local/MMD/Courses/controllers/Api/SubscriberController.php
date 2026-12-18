<?php
/**
 * Add a newsletter subscriber to this site's Hostinger Reach list.
 *
 * POST /courses/api_subscriber
 *   Header: X-API-Key: <mmd_marketing/reach/subscriber_api_key>
 *   Body (JSON or form): email (required), name (optional),
 *         source (optional, one word: enquiry, lms, order, lead, ...; default "api")
 *   200 {"ok":true,"email":"…","status":"added"}       accepted by Reach
 *   200 {"ok":true,"email":"…","status":"skipped","reason":"…"}   gov.sg, role/no-reply mailbox, invalid
 *   400 missing email, 401 bad key, 405 not POST, 502 Reach error, 503 not configured
 *
 * Used by n8n (enquiry emails) and ai-lms-tms (WSQ learners) so neither holds the
 * Hostinger token, which can also stop or rebuild the VPSs. The contact gets this
 * site's tag (mmd_marketing/reach/lead_tag_uuid) plus "src-<source>". Reach never
 * overwrites an existing contact, so someone who unsubscribed stays unsubscribed.
 */
class MMD_Courses_Api_SubscriberController extends Mage_Core_Controller_Front_Action
{
    const CONFIG_PATH_API_KEY = 'mmd_marketing/reach/subscriber_api_key';

    public function indexAction()
    {
        $key = trim((string) Mage::getStoreConfig(self::CONFIG_PATH_API_KEY));
        if ($key === '') {
            return $this->_json(503, array('ok' => false, 'error' => 'api_disabled', 'message' => 'No subscriber API key configured.'));
        }
        if (!hash_equals($key, trim((string) $this->getRequest()->getHeader('X-API-Key')))) {
            return $this->_json(401, array('ok' => false, 'error' => 'unauthorized', 'message' => 'Invalid or missing X-API-Key.'));
        }
        if (!$this->getRequest()->isPost()) {
            return $this->_json(405, array('ok' => false, 'error' => 'method_not_allowed', 'message' => 'POST only.'));
        }
        $reach = Mage::helper('mmd_marketing/reach');
        if (!$reach->isEnabled()) {
            return $this->_json(503, array('ok' => false, 'error' => 'reach_disabled', 'message' => 'Hostinger Reach is not enabled on this site.'));
        }

        $in = json_decode((string) $this->getRequest()->getRawBody(), true);
        if (!is_array($in)) { $in = $this->getRequest()->getPost(); }
        $email  = strtolower(trim((string) (isset($in['email']) ? $in['email'] : '')));
        $name   = trim((string) (isset($in['name']) ? $in['name'] : ''));
        $source = strtolower(trim((string) (isset($in['source']) ? $in['source'] : 'api')));
        $source = preg_replace('/[^a-z0-9-]/', '', $source) ?: 'api';

        if ($email === '') {
            return $this->_json(400, array('ok' => false, 'error' => 'missing_email', 'message' => 'email is required.'));
        }
        $junk = MMD_Marketing_Helper_Reach::junkReason($email);
        if ($junk !== null) {
            $why = array('invalid' => 'invalid email', 'gov.sg' => 'government address', 'role' => 'role or no-reply mailbox');
            return $this->_json(200, array('ok' => true, 'email' => $email, 'status' => 'skipped', 'reason' => $why[$junk]));
        }
        if (!$reach->mirrorLead($email, $name, $source)) {
            return $this->_json(502, array('ok' => false, 'error' => 'reach_error', 'message' => 'Reach did not accept the contact; retry later.'));
        }
        return $this->_json(200, array('ok' => true, 'email' => $email, 'status' => 'added', 'source' => 'src-' . $source));
    }

    private function _json($status, array $body)
    {
        $this->getResponse()
            ->setHttpResponseCode($status)
            ->setHeader('Content-Type', 'application/json; charset=utf-8', true)
            ->setHeader('Cache-Control', 'no-store', true)
            ->setBody(json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        return $this;
    }
}
