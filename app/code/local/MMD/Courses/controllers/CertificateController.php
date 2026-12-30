<?php
/** SG learner support. A C-only request works without any TMS connection. */
class MMD_Courses_CertificateController extends Mage_Core_Controller_Front_Action
{
    private $execution = array();
    private $steps = array();

    // Store only the selected route, a recognised course code and controlled outcome text.
    // Never copy the form, recipient, IP, TMS response, PDF links or exceptions into the log.
    private function record($outcome, $state = 'wait')
    {
        if (!$this->execution) return;
        $this->steps['result'] = array($state, $outcome);
        $meta = $this->execution;
        $meta['subject'] .= ' · ' . $outcome;
        if (class_exists('MMD_WorkflowGuides_Model_Execution')) {
            MMD_WorkflowGuides_Model_Execution::log('cert-request', $meta, $this->steps);
        }
    }

    private function finish($status, $outcome, $state = 'ok')
    {
        $this->record($outcome, $state);
        return $this->reply($status);
    }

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

        $route = $funded ? ($nonFunded ? 'MMS + TMS' : 'TMS · WSQ funded') : 'MMS · Non-funded';
        $code = preg_match('/^(C\d{1,12}|TGS-\d{1,12})$/iD', $course) ? strtoupper($course) : '';
        $this->execution = array('ref' => uniqid('cert:', true), 'started' => microtime(true), 'trigger' => 'Storefront certificate form',
            'subject' => $route . ($code !== '' ? ' · ' . $code : ''));
        $this->steps = array('route' => array('ok', $route));
        try {
            return $this->processRequest($identity, $course, $funded, $nonFunded, $ip);
        } catch (Throwable $e) {
            Mage::log('Certificate request processing failed', Zend_Log::ERR, 'certificates.log');
            return $this->finish(503, 'Request interrupted. Check the certificate log.', 'error');
        }
    }

    private function processRequest($identity, $course, $funded, $nonFunded, $ip)
    {
        $local = array('status' => 'none');
        if ($nonFunded) {
            try {
                $helper = Mage::helper('mmd_certificate/request');
                if (!$helper->withinLimit('source:' . $ip, 10)) return $this->reply(429);
                $this->record('Checking MMS records');
                $local = $helper->lookup($identity, $course);
            } catch (Throwable $e) {
                Mage::log('Certificate request lookup failed', Zend_Log::ERR, 'certificates.log');
                $local = array('status' => 'unavailable');
            }
            $lookup = array(
                'none' => array('skip', 'No matching learner'),
                'ambiguous' => array('skip', 'No unique registered address'),
                'empty' => array('ok', 'Learner matched. No eligible certificate.'),
                'links' => array('ok', 'Learner matched with eligible certificates.'),
                'unavailable' => array('error', 'MMS lookup failed. Check the certificate log.'),
            );
            $this->steps['lookup'] = $lookup[$local['status']];
        }
        if (!$funded) {
            if ($local['status'] === 'unavailable') return $this->finish(503, 'MMS lookup failed', 'error');
            if ($local['status'] === 'links' || $local['status'] === 'empty') {
                return $this->deliverLocal($local, $local['status'] === 'links' ? 'links' : 'no_record', $course);
            }
            return $this->finish(202, $lookup[$local['status']][1] . '. No email sent.', 'skip');
        }

        // For both types, TMS coordinates ambiguous identities and the single no-record reply.
        $this->record('Contacting TMS');
        $conn = Mage::getSingleton('courses/lmsOrderPush')->lmsConnection();
        if (!$conn) {
            $this->steps['tms'] = array('error', 'Check the TMS connection settings.');
            return $this->finish(503, 'TMS connection missing', 'error');
        }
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
            $this->steps['tms'] = array('ok', 'TMS accepted the request. Funded email delivery is not confirmed here.');
            if ($local['status'] === 'unavailable') return $this->finish(503, 'TMS accepted. MMS lookup failed.', 'error');
            if ($nonFunded && !empty($body['mmsDelivery'])) {
                return $this->deliverLocal($local, $body['mmsDelivery'], $course);
            }
            if ($nonFunded) $this->steps['email'] = array('skip', 'TMS did not request an MMS email.');
            return $this->finish(202, $nonFunded ? 'TMS accepted. No MMS email requested.' : 'TMS accepted');
        }
        $reason = $status === 429 ? 'TMS request limit reached' : ($status === 400 ? 'TMS rejected the request' : 'TMS did not confirm acceptance');
        $this->steps['tms'] = array('error', $reason);
        return $this->finish(in_array($status, array(400, 429), true) ? $status : 503, $reason, 'error');
    }

    private function deliverLocal(array $local, $action, $course)
    {
        if (empty($local['email'])) return $this->finish(202, 'No registered address. No MMS email sent.', 'skip');
        $this->record('Preparing MMS reply');
        $sent = false;
        $prepared = null;
        try {
            $helper = Mage::helper('mmd_certificate/request');
            $selection = $local['email'] . ':' . strtoupper($course) . ':' . $action;
            if (!$helper->withinLimit('selection:' . $selection, 1)
                || !$helper->withinLimit('learner:' . $local['email'], 3)) {
                $this->steps['email'] = array('skip', 'Repeat request or learner email limit reached.');
                return $this->finish(202, 'MMS email skipped by request limit', 'skip');
            }
            $sent = $helper->send($local, $action, $prepared);
            if (!$sent) {
                Mage::log('Certificate request template or delivery failed', Zend_Log::ERR, 'certificates.log');
            }
        } catch (Throwable $e) {
            Mage::log('Certificate request email failed', Zend_Log::ERR, 'certificates.log');
        }
        $partial = $prepared && $prepared['issued'] < $prepared['pending'];
        if ($prepared) {
            $this->steps['issue'] = array($partial ? 'error' : 'ok',
                sprintf('%d existing links. %d of %d pending certificates prepared.',
                    $prepared['existing'], $prepared['issued'], $prepared['pending']));
        }
        // Public receipts remain identical even when an internal email step fails.
        $result = $sent ? ($action === 'links' ? 'MMS links sent' : 'MMS no-record reply sent') : 'MMS reply failed. Check generation, template and mail logs.';
        $this->steps['email'] = array($sent ? 'ok' : 'error', $result);
        return $this->finish(202, $partial && $sent ? 'MMS links sent with missing certificates' : $result,
            $partial || !$sent ? 'error' : 'ok');
    }
}
