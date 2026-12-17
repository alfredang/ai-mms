<?php
/**
 * QuickBooks settings (Company Setting > Integrations > QuickBooks).
 *
 * Paths, all at default scope:
 *   mmd_quickbooks/api/enabled         1 = on. Off by default, so partner sites are untouched.
 *   mmd_quickbooks/api/mode            direct = this site's own QuickBooks authorisation;
 *                                      lms    = through the LMS-TMS QuickBooks proxy.
 *   mmd_quickbooks/api/client_id       Intuit app Client ID.
 *   mmd_quickbooks/api/client_secret   Intuit app Client Secret (encrypted).
 *   mmd_quickbooks/api/realm_id        QuickBooks company ID.
 *   mmd_quickbooks/api/refresh_token   Refresh token (encrypted). Written by Connect, or pasted.
 *   mmd_quickbooks/api/access_token    Cached access token (encrypted) + access_token_expires.
 *   mmd_quickbooks/invoice/*           tax_code_id, zero_tax_code_id, term_id, term_days,
 *                                      po_field_id, default_item_id.
 *
 * A refresh token belongs to ONE system. Intuit replaces it about once a day and the old
 * value stops working, so this site must hold its own authorisation: never paste the token
 * the LMS-TMS uses, or one of the two systems loses QuickBooks.
 */
class MMD_QuickBooks_Helper_Data extends Mage_Core_Helper_Abstract
{
    const PREFIX = 'mmd_quickbooks/';

    /** Settings stored encrypted. */
    public static $secretPaths = array(
        'mmd_quickbooks/api/client_secret',
        'mmd_quickbooks/api/refresh_token',
        'mmd_quickbooks/api/access_token',
    );

    /** A setting read straight from the table: tokens change between requests, the config cache lags. */
    public function setting($key)
    {
        $path = self::PREFIX . $key;
        $res  = Mage::getSingleton('core/resource');
        $val  = $res->getConnection('core_read')->fetchOne(
            'SELECT value FROM ' . $res->getTableName('core/config_data')
            . " WHERE path = ? AND scope = 'default' AND scope_id = 0",
            array($path)
        );
        if ($val === false || $val === null) {
            return trim((string) Mage::getStoreConfig($path, 0));   // config.xml default
        }
        $val = (string) $val;
        if ($val !== '' && in_array($path, self::$secretPaths, true)) {
            $val = (string) Mage::helper('core')->decrypt($val);
        }
        return trim($val);
    }

    public function saveSetting($key, $value)
    {
        $path  = self::PREFIX . $key;
        $value = (string) $value;
        if ($value !== '' && in_array($path, self::$secretPaths, true)) {
            $value = Mage::helper('core')->encrypt($value);
        }
        Mage::getConfig()->saveConfig($path, $value, 'default', 0);
    }

    public function isEnabled()
    {
        return $this->setting('api/enabled') === '1';
    }

    /** direct | lms */
    public function mode()
    {
        return $this->setting('api/mode') === 'lms' ? 'lms' : 'direct';
    }

    /** True when the chosen mode has what it needs to call QuickBooks. */
    public function isReady()
    {
        if (!$this->isEnabled()) {
            return false;
        }
        if ($this->mode() === 'lms') {
            return $this->lmsConnection() !== null;
        }
        return $this->setting('api/client_id') !== '' && $this->setting('api/client_secret') !== ''
            && $this->setting('api/realm_id') !== '' && $this->setting('api/refresh_token') !== '';
    }

    /** The LMS-TMS address and key (same ones the order hand-off uses), or null. */
    public function lmsConnection()
    {
        $url = Mage::getSingleton('courses/lmsOrderPush')->lmsUrl();
        $res = Mage::getSingleton('core/resource');
        $key = '';
        foreach (array('mmd/lms_order_trigger/api_key', 'mmd/trainer_import/api_key') as $path) {
            $key = trim((string) $res->getConnection('core_read')->fetchOne(
                'SELECT value FROM ' . $res->getTableName('core/config_data')
                . " WHERE path = ? AND scope = 'default' AND scope_id = 0",
                array($path)
            ));
            if ($key !== '') break;
        }
        return $url !== '' && $key !== '' ? array('url' => $url, 'key' => $key) : null;
    }

    /** The redirect URI to register on the Intuit app. */
    public function redirectUri()
    {
        return Mage::helper('adminhtml')->getUrl('adminhtml/quickbooks/callback', array('_nosecret' => true));
    }

    public function log($message)
    {
        Mage::log($message, null, 'quickbooks.log', true);
    }
}
