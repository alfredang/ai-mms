<?php
/**
 * The affiliate's tracking link. Stores the code in the tc_aff cookie for 90 days (the latest
 * affiliate link a visitor opened wins) and sends the visitor on to the homepage, or to
 * ?to=/some-course.html on this site. An unknown or inactive code just goes to the homepage.
 */
class MMD_Affiliate_TrackController extends Mage_Core_Controller_Front_Action
{
    public function indexAction()
    {
        $helper = Mage::helper('mmd_affiliate');
        $aff    = $helper->loadByCode($this->getRequest()->getParam('code'));
        if ($aff) {
            Mage::getModel('core/cookie')->set(
                MMD_Affiliate_Helper_Data::COOKIE, $aff['code'],
                MMD_Affiliate_Helper_Data::COOKIE_DAYS * 86400, '/', null, null, true
            );
            try {
                $helper->countClick($aff['affiliate_id']);
            } catch (Exception $e) {
                Mage::logException($e);
            }
        }
        $to = (string) $this->getRequest()->getParam('to');
        // Same-site paths only: "/x" but never "//host" or "/\host".
        $target = preg_match('#^/(?![/\\\\])[^\s]*$#', $to) ? Mage::getBaseUrl() . ltrim($to, '/') : Mage::getBaseUrl();
        $this->getResponse()->setHeader('Cache-Control', 'no-store', true);
        $this->getResponse()->setRedirect($target, 302);
    }
}
