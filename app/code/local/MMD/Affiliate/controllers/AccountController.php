<?php
/**
 * Affiliate portal: /affiliate/account.
 *
 * Sign-in with a 6-digit code emailed to the affiliate's address (no password to manage).
 * The signed-in affiliate sees their tracking link, referred learners (name, email, contact,
 * course, class, status, commission) and payout history. Never cached (not an FPC page type).
 */
class MMD_Affiliate_AccountController extends Mage_Core_Controller_Front_Action
{
    const LOGIN_EMAIL_KEY = 'mmd_affiliate_login_email';

    public function indexAction()
    {
        $aff = $this->_affiliate();
        if (!$aff) {
            return $this->_redirect('affiliate/account/login');
        }
        $this->_render('mmd_affiliate/dashboard.phtml', 'Affiliate Dashboard', array('affiliate' => $aff));
    }

    public function loginAction()
    {
        if ($this->_affiliate()) {
            return $this->_redirect('affiliate/account');
        }
        $session = $this->_session();
        $req     = $this->getRequest();
        if ($req->isPost()) {
            if (!$this->_validateFormKey()) {
                $session->addError('Your session expired. Please try again.');
                return $this->_redirect('affiliate/account/login');
            }
            $helper = Mage::helper('mmd_affiliate');
            try {
                if ($req->getPost('step') === 'code') {
                    $aff = $helper->verifyLoginCode($session->getData(self::LOGIN_EMAIL_KEY), $req->getPost('code'));
                    if (method_exists($session, 'renewSession')) {
                        $session->renewSession();
                    }
                    $session->unsetData(self::LOGIN_EMAIL_KEY);
                    $session->setData(MMD_Affiliate_Helper_Data::SESSION_KEY, (int) $aff['affiliate_id']);
                    return $this->_redirect('affiliate/account');
                }
                $email = strtolower(trim((string) $req->getPost('email')));
                $helper->sendLoginCode($email);
                $session->setData(self::LOGIN_EMAIL_KEY, $email);
                $session->addSuccess('If ' . $email . ' belongs to an active affiliate, a 6-digit code is on its way. It expires in 10 minutes.');
                return $this->_redirect('affiliate/account/login', array('_query' => array('step' => 'code')));
            } catch (Exception $e) {
                $session->addError($e->getMessage());
                $step = $req->getPost('step') === 'code' ? array('_query' => array('step' => 'code')) : array();
                return $this->_redirect('affiliate/account/login', $step);
            }
        }
        $step = $req->getParam('step') === 'code' && $session->getData(self::LOGIN_EMAIL_KEY) ? 'code' : 'email';
        $this->_render('mmd_affiliate/login.phtml', 'Affiliate Sign In',
            array('step' => $step, 'email' => (string) $session->getData(self::LOGIN_EMAIL_KEY)));
    }

    public function logoutAction()
    {
        $this->_session()->unsetData(MMD_Affiliate_Helper_Data::SESSION_KEY);
        $this->_redirect('affiliate/account/login');
    }

    /** The signed-in affiliate, or null (also when the affiliate was deactivated). */
    protected function _affiliate()
    {
        $id = (int) $this->_session()->getData(MMD_Affiliate_Helper_Data::SESSION_KEY);
        if (!$id) {
            return null;
        }
        $aff = Mage::helper('mmd_affiliate')->loadById($id);
        if (!$aff || !(int) $aff['is_active']) {
            $this->_session()->unsetData(MMD_Affiliate_Helper_Data::SESSION_KEY);
            return null;
        }
        return $aff;
    }

    protected function _render($template, $title, array $data)
    {
        $this->loadLayout();
        $layout = $this->getLayout();
        if ($root = $layout->getBlock('root')) {
            $root->setTemplate('page/1column.phtml');
        }
        if ($head = $layout->getBlock('head')) {
            $head->setTitle($title);
            $head->setRobots('NOINDEX,NOFOLLOW');
        }
        $block = $layout->createBlock('core/template')->setTemplate($template)->addData($data);
        $layout->getBlock('content')->append($block);
        $this->_initLayoutMessages('core/session');
        $this->getResponse()->setHeader('Cache-Control', 'no-store, private', true);
        $this->renderLayout();
    }

    protected function _session()
    {
        return Mage::getSingleton('core/session');
    }
}
