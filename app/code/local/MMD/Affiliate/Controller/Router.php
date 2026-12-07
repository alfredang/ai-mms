<?php
/**
 * /affiliate-<code>  ->  affiliate/track/index, param code=<code>.
 *
 * Same mechanism as MMD_Blog_Controller_Router: runs after the standard router, so it only
 * sees paths nothing else dispatched. A dot is not allowed in a code, so CMS pages such as
 * affiliate-application-malaysia.html are never caught here.
 */
class MMD_Affiliate_Controller_Router extends Mage_Core_Controller_Varien_Router_Abstract
{
    public function initControllerRouters($observer)
    {
        $observer->getEvent()->getFront()->addRouter('mmd_affiliate_link', $this);
    }

    public function match(Zend_Controller_Request_Http $request)
    {
        $path = trim($request->getPathInfo(), '/');
        if (!preg_match('#^affiliate-([A-Za-z0-9-]{3,64})$#', $path, $m)) {
            return false;
        }
        $request->setModuleName('affiliate')
            ->setControllerName('track')
            ->setActionName('index')
            ->setParam('code', $m[1]);
        $request->setAlias(Mage_Core_Model_Url_Rewrite::REWRITE_REQUEST_PATH_ALIAS, $path);
        return true;
    }
}
