<?php
/** SG learner support. A C-only request works without any TMS connection. */
class MMD_Courses_CertificateController extends Mage_Core_Controller_Front_Action
{
    private function reply($status)
    {
        $this->getResponse()->setHttpResponseCode($status)
            ->setHeader('Content-Type', 'application/json', true)
            ->setHeader('Cache-Control', 'no-store', true)
            ->setBody(json_encode(array('accepted' => $status === 202)));
    }

    public function requestAction()
    {
        $request = $this->getRequest();
        if (strtoupper((string) getenv('MMS_COUNTRY_CODE')) !== 'SG'
            || Mage::app()->getStore()->getCode() !== 'singapore') {
            return $this->reply(404);
        }
        if (!$request->isPost()) return $this->reply(405);
        if (!$this->_validateFormKey()) return $this->reply(403);

        $identity = $request->getPost('identity');
        $course = $request->getPost('courseCode', '');
        $funded = $request->getPost('funded') === '1';
        $nonFunded = $request->getPost('nonFunded') === '1';
        if ((!$funded && !$nonFunded) || !is_string($identity) || !is_string($course) || trim($identity) === ''
            || mb_strlen($identity) > 254 || mb_strlen($course) > 80
            || preg_match('/[[:cntrl:]]/', $identity . $course)
            || preg_match('/^[STFGM][0-9]{7}[A-Z]$/i', trim($identity))
            || (strpos($identity, '@') !== false && !Zend_Validate::is(trim($identity), 'EmailAddress'))) {
            return $this->reply(400);
        }

        $captcha = Mage::helper('magentocaptcha/turnstile');
        $ip = $captcha->getRemoteIp();
        if ($captcha->isConfigured()) {
            $check = $captcha->verify($request->getPost(MMD_MagentoCaptcha_Helper_Turnstile::TOKEN_FIELD), $ip);
            if (empty($check['ok'])) return $this->reply(403);
        }
        $identity = trim($identity);
        $course = preg_replace('/^C-(?=\d)/i', 'C', trim($course));
        if (preg_match('/^C\d/i', $course)) $funded = false;
        if (preg_match('/^TGS-/i', $course)) $nonFunded = false;
        if (!$funded && !$nonFunded) return $this->reply(400);
        $local = array('status' => 'none');
        if ($nonFunded) {
            try {
                $helper = Mage::helper('mmd_certificate/request');
                if (!$helper->withinLimit('source:' . $ip, 10)) return $this->reply(429);
                $local = $helper->lookup($identity, $course);
            } catch (Throwable $e) {
                Mage::log('Certificate request lookup failed', Zend_Log::ERR, 'certificates.log');
                $local = array('status' => 'unavailable');
            }
        }
        if (!$funded) {
            if ($local['status'] === 'unavailable') return $this->reply(503);
            if ($local['status'] === 'links' || $local['status'] === 'empty') {
                $this->deliverLocal($local, $local['status'] === 'links' ? 'links' : 'no_record', $course);
            }
            return $this->reply(202);
        }

        // For both types, TMS coordinates ambiguous identities and the single no-record reply.
        $conn = Mage::getSingleton('courses/lmsOrderPush')->lmsConnection();
        if (!$conn) return $this->reply(503);
        $ch = curl_init($conn['url'] . '/api/external/certificates/request');
        curl_setopt_array($ch, array(
            CURLOPT_HTTPHEADER => array('x-api-key: ' . $conn['key'], 'Content-Type: application/json'),
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(array(
                'identity' => trim($identity),
                'courseCode' => trim($course),
                'funded' => $funded,
                'nonFunded' => $nonFunded,
                'mmsStatus' => $local['status'],
                'mmsRecipient' => isset($local['email']) ? hash('sha256', $local['email']) : null,
                'source' => hash_hmac('sha256', (string) $ip, $conn['key']),
            )),
        ));
        $body = json_decode((string) curl_exec($ch), true);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($status === 202 && !empty($body['accepted'])) {
            if ($nonFunded && !empty($body['mmsDelivery'])) {
                $this->deliverLocal($local, $body['mmsDelivery'], $course);
            }
            return $this->reply($local['status'] === 'unavailable' ? 503 : 202);
        }
        return $this->reply(in_array($status, array(400, 429), true) ? $status : 503);
    }

    private function deliverLocal(array $local, $action, $course)
    {
        if (empty($local['email'])) return;
        try {
            $helper = Mage::helper('mmd_certificate/request');
            $selection = $local['email'] . ':' . strtoupper($course) . ':' . $action;
            if (!$helper->withinLimit('selection:' . $selection, 1)
                || !$helper->withinLimit('learner:' . $local['email'], 3)) return;
            if (!$helper->send($local, $action)) {
                Mage::log('Certificate request template or delivery failed', Zend_Log::ERR, 'certificates.log');
            }
        } catch (Throwable $e) {
            Mage::log('Certificate request email failed', Zend_Log::ERR, 'certificates.log');
        }
    }
}
