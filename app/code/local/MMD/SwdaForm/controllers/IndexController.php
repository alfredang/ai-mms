<?php
/**
 * SWDA Company Form (/swda-company-form/). The SWDA Personal Form (/swda-personal-form/,
 * MMD_SwdaForm_Personal_IndexController) extends this class with $_kind = 'personal'.
 *
 * SG only (SWDA is Singapore's). The page posts by AJAX and gets JSON back, so a field the server
 * refuses is shown beside the field and nothing the company typed (every learner) is lost.
 * Order of checks: same-origin referer, honeypot, the fields (and documents), then Turnstile, so a
 * correction does not use up the spam-check token. Then the form goes to the LMS (MMD_SwdaForm_Helper_Lms:
 * SWDA Personal / Company Form Submission, Agentic Workflows -> WSQ Processes), which enrols and invoices;
 * a form the LMS does not take is emailed To the Finance team, Cc the Operations team, with the documents
 * attached (MMD_SwdaForm_Helper_Data). Nothing is stored on this site.
 */
class MMD_SwdaForm_IndexController extends Mage_Core_Controller_Front_Action
{
    /** company | personal */
    protected $_kind = 'company';

    public function preDispatch()
    {
        parent::preDispatch();
        if (Mage::app()->getStore()->getCode() !== 'singapore') {
            $this->norouteAction();
            $this->setFlag('', self::FLAG_NO_DISPATCH, true);
        }
        return $this;
    }

    public function indexAction()
    {
        $this->loadLayout();
        $head = $this->getLayout()->getBlock('head');
        if ($head) {
            $head->setTitle($this->_kind === 'personal' ? $this->__('SWDA Personal Form') : $this->__('SWDA Company Form'));
            $head->setRobots('NOINDEX,FOLLOW');
        }
        $this->renderLayout();
    }

    public function postAction()
    {
        $req = $this->getRequest();
        $referer = isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '';
        if (!$req->isPost() || $referer === '' || strpos($referer, (string) $_SERVER['HTTP_HOST']) === false) {
            return $this->_json(array('success' => false, 'error' => $this->__('Please submit the form from its page.')));
        }
        $post = $req->getPost();
        if (!empty($post['hideit'])) {
            return $this->_json(array('success' => false, 'error' => $this->__('Unable to submit the form. Please try again later.')));
        }
        $h = Mage::helper('mmd_swdaform');
        $t0 = microtime(true);
        $sending = null;    // the checked form, once it is on its way (execution log)
        try {
            $check = $this->_kind === 'personal' ? $h->validatePersonal($post) : $h->validateCompany($post);
            $errors = $check['errors'];
            $docs = array();
            if ($this->_kind === 'company') {
                try {
                    $docs = $h->documents('documents', $check['data']['documentsByEmail']);
                    $check['data']['documentsByEmail'] = !$docs;
                } catch (Mage_Core_Exception $e) {
                    $errors['documents'] = $e->getMessage();
                }
            }
            if ($errors) {
                return $this->_json(array('success' => false, 'fieldErrors' => $errors,
                    'error' => $this->__('Please correct the fields marked in red.')));
            }

            $turnstile = Mage::helper('magentocaptcha/turnstile');
            if ($turnstile->isConfigured()) {
                $r = $turnstile->verify((string) (isset($post[MMD_MagentoCaptcha_Helper_Turnstile::TOKEN_FIELD]) ? $post[MMD_MagentoCaptcha_Helper_Turnstile::TOKEN_FIELD] : ''),
                    $turnstile->getRemoteIp());
                if (empty($r['ok'])) {
                    return $this->_json(array('success' => false, 'captcha' => true,
                        'error' => $this->__('Spam check failed. Please press Submit again.')));
                }
            }

            // SWDA Personal / Company Form Submission (Agentic Workflows -> WSQ Processes): the LMS takes the
            // form and runs it as its Website Registration flow. When it does not (switched off, not
            // reachable, no class yet), the form is emailed to staff with the reason, as before.
            $sending = $check['data'];
            $lmsHelper = Mage::helper('mmd_swdaform/lms');
            $lms = $this->_kind === 'personal'
                ? $lmsHelper->send('personal', $lmsHelper->personalPayload($check['data']))
                : $lmsHelper->send('company', $lmsHelper->companyPayload($check['data']), $docs);
            $answer = is_array($lms['json']) ? $lms['json'] : array();
            if ($lms['ok'] && $lms['status'] === 400 && !empty($answer['fieldErrors']) && is_array($answer['fieldErrors'])) {
                return $this->_json(array('success' => false, 'captcha' => true, 'fieldErrors' => $answer['fieldErrors'],
                    'error' => $this->__('Please correct the fields marked in red.')));
            }
            $taken = $lms['ok'] && $lms['status'] === 200 && !empty($answer['accepted']);
            $classFound = $taken && (!isset($answer['classFound']) || $answer['classFound']);
            $sent = null;
            if (!$taken || !$classFound) {
                $note = $lmsHelper->staffNote($lms);
                $sent = $this->_kind === 'personal' ? $h->notifyPersonal($check['data'], $note) : $h->notifyCompany($check['data'], $docs, $note);
                if (!$sent && !$taken) {
                    $this->_execution($sending, $t0, $lms, $answer, false, false);
                    return $this->_json(array('success' => false, 'captcha' => true,
                        'error' => $this->__('We could not send your form. Please try again, or email it to enquiry@tertiaryinfotech.com.')));
                }
            }
            $this->_execution($sending, $t0, $lms, $answer, $classFound, $sent);
            $out = array('success' => true,
                'learners' => $this->_kind === 'company' ? count($check['data']['learners']) : 1,
                'documents' => count($docs),
                'documentsByEmail' => $this->_kind === 'company' && !$docs,
                'reference' => $taken && !empty($answer['reference']) ? (string) $answer['reference'] : '',
                'alreadyEnrolled' => $taken && !empty($answer['alreadyEnrolled']));
            $folder = $taken && $classFound && isset($answer['uploadFolder']) && is_array($answer['uploadFolder']) ? $answer['uploadFolder'] : null;
            if ($folder) {
                // The company's own folder on Google Drive. No url: an earlier form made it, so the LMS only emails the link.
                $url = isset($folder['url']) ? (string) $folder['url'] : '';
                $out['uploadFolder'] = array(
                    'name'    => isset($folder['name']) ? (string) $folder['name'] : '',
                    'url'     => strpos($url, 'https://drive.google.com/') === 0 ? $url : '',
                    'emailed' => !empty($folder['emailed']),
                );
            }
            return $this->_json($out + $this->_afterLms($check['data'], $taken && $classFound ? $answer : array()));
        } catch (Exception $e) {
            Mage::logException($e);
            if ($sending) {
                $this->_execution($sending, $t0, array('ok' => false, 'error' => $e->getMessage()), array(), false, null);
            }
            return $this->_json(array('success' => false, 'captcha' => true,
                'error' => $this->__('Unable to submit the form. Please try again later.')));
        }
    }

    /** Execution log (Agentic Workflows → SWDA Personal / Company Form → Execution). $sent: null = no staff email needed. */
    private function _execution(array $data, $t0, array $lms, array $answer, $classFound, $sent)
    {
        $personal = $this->_kind === 'personal';
        $taken    = $lms['ok'] && !empty($answer['accepted']);
        $off      = !Mage::helper('mmd_swdaform/lms')->enabled();
        $steps    = array('submit' => array('ok', trim($data['courseTitle'] . ' ' . $data['startDate'])));
        $steps['send'] = $lms['ok'] ? array('ok', 'Sent') : array($off ? 'skip' : 'error', $lms['error']);
        if ($lms['ok']) {
            $steps['class'] = $classFound ? array('ok', 'The LMS took the form and found the class')
                : array('error', $taken ? 'No class yet: ' . (isset($answer['detail']) ? $answer['detail'] : 'the class is not in the LMS')
                    : 'The LMS did not take the form: ' . (isset($answer['reason']) ? $answer['reason'] : 'no reason given'));
        }
        if ($sent !== null) {
            $steps['alert'] = $sent ? array('ok', 'The form was emailed to Finance and Operations to process by hand') : array('error', 'The form could not be emailed');
        }
        if ($classFound) {
            if ($personal && !empty($answer['usesSfc'])) {
                $steps['proforma'] = empty($answer['proforma']) ? array('error', 'The proforma invoice was not made') : array('ok', 'Shown to the learner and emailed');
                $steps['claim']    = array('skip', 'The learner is asked for the Claim ID');
            }
            $steps['end'] = array('ok', !empty($answer['alreadyEnrolled']) ? 'Already enrolled' : 'Handed to the LMS');
        }
        MMD_WorkflowGuides_Model_Execution::log($personal ? 'swda-personal-form' : 'swda-company-form', array(
            'ref'     => $taken && !empty($answer['reference']) ? 'form:' . $answer['reference'] : '',
            'subject' => ($personal ? $data['traineeName'] : $data['companyName'] . ' (' . count($data['learners']) . ' learner(s))') . ' · ' . $data['courseTitle'],
            'trigger' => 'Website form', 'started' => $t0, 'attempt' => true,
        ), $steps);
    }

    /** More for the page from the LMS's answer (the Personal Form: proforma invoice and Claim ID step). */
    protected function _afterLms(array $data, array $answer)
    {
        return array();
    }

    protected function _json(array $data)
    {
        $this->getResponse()
            ->setHeader('Content-Type', 'application/json', true)
            ->setHeader('Cache-Control', 'no-store', true)
            ->setBody(json_encode($data));
        return $this;
    }
}
