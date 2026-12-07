<?php
/**
 * Marketing > Affiliate Marketing (adminhtml/affiliate).
 *
 * Tabs: Affiliates (add / edit / activate, tracking link), Referrals (status per learner),
 * Payouts (record a payout of every attended, unpaid referral; history).
 * Marketing, Admin and Training Provider roles.
 */
class MMD_Affiliate_Adminhtml_AffiliateController extends Mage_Adminhtml_Controller_Action
{
    public function indexAction()
    {
        $this->loadLayout();
        $this->_title('Affiliate Marketing');
        $block = $this->getLayout()->createBlock('core/template')->setTemplate('affiliate/index.phtml');
        $this->getLayout()->getBlock('content')->append($block);
        $this->renderLayout();
    }

    public function saveAction()
    {
        $id = 0;
        if ($this->_postOk()) {
            try {
                $id = Mage::helper('mmd_affiliate')->saveAffiliate($this->getRequest()->getPost());
                $this->_session()->addSuccess('Affiliate saved.');
            } catch (Exception $e) {
                $this->_session()->addError($e->getMessage());
                $id = (int) $this->getRequest()->getPost('affiliate_id');
                return $this->_redirect('*/*/index', $id ? array('edit' => $id) : array('new' => 1));
            }
        }
        $this->_redirect('*/*/index');
    }

    public function toggleAction()
    {
        if ($this->_postOk()) {
            $id = (int) $this->getRequest()->getPost('affiliate_id');
            $on = (int) $this->getRequest()->getPost('active') === 1;
            Mage::helper('mmd_affiliate')->setActive($id, $on);
            $this->_session()->addSuccess($on ? 'Affiliate activated.' : 'Affiliate deactivated. Their link stops tracking; history is kept.');
        }
        $this->_redirect('*/*/index');
    }

    public function statusAction()
    {
        if ($this->_postOk()) {
            try {
                Mage::helper('mmd_affiliate')->setReferralStatus(
                    (int) $this->getRequest()->getPost('referral_id'),
                    (string) $this->getRequest()->getPost('status')
                );
                $this->_session()->addSuccess('Referral updated.');
            } catch (Exception $e) {
                $this->_session()->addError($e->getMessage());
            }
        }
        $this->_redirect('*/*/index', $this->_keep(array('tab' => 'referrals')));
    }

    public function payoutAction()
    {
        if ($this->_postOk()) {
            $p = $this->getRequest();
            try {
                $user = Mage::getSingleton('admin/session')->getUser();
                $res  = Mage::helper('mmd_affiliate')->recordPayout(
                    (int) $p->getPost('affiliate_id'), $p->getPost('paid_at'), $p->getPost('reference'),
                    $p->getPost('note'), $user ? $user->getId() : null
                );
                $this->_session()->addSuccess(sprintf('Payout of %s recorded for %d referral(s).',
                    Mage::helper('mmd_affiliate')->money($res['amount']), $res['count']));
            } catch (Exception $e) {
                $this->_session()->addError($e->getMessage());
            }
        }
        $this->_redirect('*/*/index', array('tab' => 'payouts'));
    }

    /** Run the 15-minute referral sync now. */
    public function syncAction()
    {
        if ($this->_postOk()) {
            $r = Mage::getModel('mmd_affiliate/cron')->run();
            $this->_session()->addSuccess(sprintf('Sync done: %d new referral(s), %d attended, %d cancelled.',
                $r['created'], $r['attended'], $r['cancelled']));
        }
        $this->_redirect('*/*/index', array('tab' => 'referrals'));
    }

    protected function _postOk()
    {
        if (!$this->getRequest()->isPost() || !$this->_validateFormKey()) {
            $this->_session()->addError('Invalid request. Please reload the page and try again.');
            return false;
        }
        return true;
    }

    /** Keep the Referrals filters across a status change. */
    protected function _keep(array $params)
    {
        foreach (array('affiliate', 'status') as $k) {
            $v = (string) $this->getRequest()->getPost('f_' . $k);
            if ($v !== '') {
                $params[$k] = $v;
            }
        }
        return $params;
    }

    protected function _session()
    {
        return Mage::getSingleton('adminhtml/session');
    }

    protected function _isAllowed()
    {
        return Mage::helper('mmd_rolemanager')->isRoleAllowed(Mage::helper('mmd_affiliate')->adminRoles());
    }
}
