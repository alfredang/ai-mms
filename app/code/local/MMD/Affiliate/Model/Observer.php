<?php
/**
 * Ties a cart to the affiliate whose link the visitor opened (tc_aff cookie).
 *
 * frontend controller_action_postdispatch: costs nothing for visitors without the cookie.
 * Writes only mmd_affiliate_quote (never the quote or the order) and swallows every error,
 * so it can never break a storefront page. The cron later matches orders by quote_id.
 */
class MMD_Affiliate_Model_Observer
{
    public function captureQuote(Varien_Event_Observer $observer)
    {
        try {
            $code = (string) Mage::getModel('core/cookie')->get(MMD_Affiliate_Helper_Data::COOKIE);
            if ($code === '') {
                return;
            }
            $quoteId = (int) Mage::getSingleton('checkout/session')->getQuoteId();
            if (!$quoteId) {
                return;
            }
            $session = Mage::getSingleton('core/session');
            $key = $quoteId . '|' . $code;
            if ($session->getData('mmd_affiliate_quote') === $key) {
                return;   // already recorded for this cart + code
            }
            $helper = Mage::helper('mmd_affiliate');
            $aff = $helper->loadByCode($code);
            if ($aff) {
                $helper->write()->query(
                    'INSERT INTO ' . $helper->table('mmd_affiliate_quote') . ' (quote_id, affiliate_id) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE affiliate_id = VALUES(affiliate_id)',
                    array($quoteId, (int) $aff['affiliate_id'])
                );
            }
            $session->setData('mmd_affiliate_quote', $key);
        } catch (Exception $e) {
            Mage::logException($e);
        }
    }
}
