<?php
/**
 * SWDA Personal Form (/swda-personal-form/, route mmd_swdapersonal; user request 2026-12-21): the learner's
 * details, sponsorship and "Will you use SkillsFuture Credit?", as the LMS's /enrol/<class> form. Same flow
 * as the SWDA Company Form (MMD_SwdaForm_IndexController); the fields are in MMD_SwdaForm_Helper_Data.
 *
 * SkillsFuture Credit = Yes: the LMS makes the proforma invoice when the form is submitted and the page
 * shows it for download with a Claim ID box; claimAction sends the Claim ID to the LMS, which checks it
 * with SSG and then sends the invoice for the net fee. The LMS's reference for the claim and the NRIC
 * stay in the learner's session, never on the page.
 */
require_once Mage::getModuleDir('controllers', 'MMD_SwdaForm') . DS . 'IndexController.php';

class MMD_SwdaForm_Personal_IndexController extends MMD_SwdaForm_IndexController
{
    const CLAIM_MAX_TRIES = 10;
    const CLAIM_OPEN_SECS = 86400;

    protected $_kind = 'personal';

    protected function _afterLms(array $data, array $answer)
    {
        $session = Mage::getSingleton('core/session');
        $session->unsSwdaClaim();
        if (empty($answer['usesSfc']) || empty($answer['claimRef'])) {
            return array('formEmailed' => !empty($answer['formEmailed']));
        }
        $session->setSwdaClaim(array('ref' => (string) $answer['claimRef'], 'nric' => $data['nric'], 'tries' => 0,
            'until' => time() + self::CLAIM_OPEN_SECS));
        $p = isset($answer['proforma']) && is_array($answer['proforma']) ? $answer['proforma'] : null;
        $url = $p && isset($p['url']) ? (string) $p['url'] : '';
        $money = function ($v) { return number_format((float) $v, 2); };
        return array('sfc' => array(
            'proforma' => $p && MMD_Courses_Model_LmsOrderPush::isHttpsUrl($url) ? array(
                'number'     => (string) $p['number'],
                'url'        => $url,
                'fee'        => $money($p['fee']),
                'grant'      => $money($p['grant']),
                'grantLabel' => isset($p['grantLabel']) ? (string) $p['grantLabel'] : '',
                'gst'        => $money($p['gst']),
                'netFee'     => $money($p['netFee']),
            ) : null,
            'mySkillsFutureUrl' => isset($answer['mySkillsFutureUrl']) && MMD_Courses_Model_LmsOrderPush::isHttpsUrl($answer['mySkillsFutureUrl'])
                ? (string) $answer['mySkillsFutureUrl'] : '',
        ));
    }

    /** The Claim ID from MySkillsFuture, for the form this visitor has just submitted. */
    public function claimAction()
    {
        $req = $this->getRequest();
        $referer = isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '';
        if (!$req->isPost() || $referer === '' || strpos($referer, (string) $_SERVER['HTTP_HOST']) === false) {
            return $this->_json(array('success' => false, 'error' => $this->__('Please submit the form from its page.')));
        }
        $session = Mage::getSingleton('core/session');
        $claim = $session->getSwdaClaim();
        $late = $this->__('This page is no longer open for a Claim ID. Reply to the proforma invoice email with your Claim ID.');
        if (!is_array($claim) || empty($claim['ref']) || (int) $claim['until'] < time() || (int) $claim['tries'] >= self::CLAIM_MAX_TRIES) {
            return $this->_json(array('success' => false, 'closed' => true, 'error' => $late));
        }
        $claimId = strtoupper(preg_replace('/\s+/', '', (string) $req->getPost('claimId')));
        if (!preg_match('/^[A-Z0-9-]{6,20}$/', $claimId)) {
            return $this->_json(array('success' => false,
                'error' => $this->__('Enter the Claim ID shown on MySkillsFuture after you submitted the claim.')));
        }
        $claim['tries'] = (int) $claim['tries'] + 1;
        $session->setSwdaClaim($claim);
        try {
            $lms = Mage::helper('mmd_swdaform/lms')->send('claim', array('claimRef' => $claim['ref'], 'nric' => $claim['nric'], 'claimId' => $claimId));
            $answer = is_array($lms['json']) ? $lms['json'] : array();
            if ($lms['ok'] && $lms['status'] === 200 && !empty($answer['success'])) {
                $session->unsSwdaClaim();
                $c = isset($answer['claim']) && is_array($answer['claim']) ? $answer['claim'] : array();
                return $this->_json(array('success' => true, 'verified' => !empty($c['verified']),
                    'amount' => isset($c['amount']) && $c['amount'] !== null ? number_format((float) $c['amount'], 2) : ''));
            }
            if ($lms['ok'] && $lms['status'] === 404) {
                $session->unsSwdaClaim();
                return $this->_json(array('success' => false, 'closed' => true, 'error' => $late));
            }
            return $this->_json(array('success' => false, 'error' => $lms['ok'] && !empty($answer['error'])
                ? (string) $answer['error']
                : $this->__('We could not check your Claim ID just now. Please try again in a few minutes, or reply to the proforma invoice email with it.')));
        } catch (Exception $e) {
            Mage::logException($e);
            return $this->_json(array('success' => false, 'error' => $this->__('Unable to check the Claim ID. Please try again later.')));
        }
    }
}
