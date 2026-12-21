<?php
/**
 * SWDA Company Form (/swda-company-form/). The SWDA Personal Form (/swda-personal-form/,
 * MMD_SwdaForm_Personal_IndexController) extends this class with $_kind = 'personal'.
 *
 * SG only (SWDA is Singapore's). The page posts by AJAX and gets JSON back, so a field the server
 * refuses is shown beside the field and nothing the company typed (every learner) is lost.
 * Order of checks: same-origin referer, honeypot, the fields (and documents), then Turnstile, so a
 * correction does not use up the spam-check token. Then one email To the Finance team, Cc the
 * Operations team, with the documents attached (MMD_SwdaForm_Helper_Data). Nothing is stored.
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
        try {
            $check = $this->_kind === 'personal' ? $h->validatePersonal($post) : $h->validateCompany($post);
            $errors = $check['errors'];
            $docs = array();
            if ($this->_kind === 'company') {
                try {
                    $docs = $h->documents('documents');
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

            $sent = $this->_kind === 'personal' ? $h->notifyPersonal($check['data']) : $h->notifyCompany($check['data'], $docs);
            if (!$sent) {
                return $this->_json(array('success' => false, 'captcha' => true,
                    'error' => $this->__('We could not send your form. Please try again, or email it to enquiry@tertiaryinfotech.com.')));
            }
            return $this->_json(array('success' => true,
                'learners' => $this->_kind === 'company' ? count($check['data']['learners']) : 1,
                'documents' => count($docs)));
        } catch (Exception $e) {
            Mage::logException($e);
            return $this->_json(array('success' => false, 'captcha' => true,
                'error' => $this->__('Unable to submit the form. Please try again later.')));
        }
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
