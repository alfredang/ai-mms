<?php
/**
 * QuickBooks admin actions: Connect (OAuth), connection test, and the order's tax invoice.
 */
class MMD_QuickBooks_Adminhtml_QuickbooksController extends Mage_Adminhtml_Controller_Action
{
    /** Intuit sends the browser back to a fixed address, so the callback carries no secret key. */
    protected function _validateSecretKey()
    {
        if ($this->getRequest()->getActionName() === 'callback') {
            return true;
        }
        return parent::_validateSecretKey();
    }

    protected function _isAllowed()
    {
        return Mage::helper('mmd_rolemanager')->isRoleAllowed(array('training_provider', 'admin'));
    }

    /** Send the admin to Intuit to authorise this site. */
    public function connectAction()
    {
        $h = Mage::helper('mmd_quickbooks');
        if ($h->setting('api/client_id') === '' || $h->setting('api/client_secret') === '') {
            $this->_getSession()->addError('Save the QuickBooks Client ID and Client Secret first.');
            return $this->_back();
        }
        $state = bin2hex(random_bytes(16));
        Mage::getSingleton('admin/session')->setMmdQuickbooksState($state);
        $this->getResponse()->setRedirect(Mage::getSingleton('mmd_quickbooks/client')->authorizeUrl($state));
    }

    /** Intuit returns here with ?code=&state=&realmId=. */
    public function callbackAction()
    {
        $req     = $this->getRequest();
        $session = Mage::getSingleton('admin/session');
        $state   = (string) $session->getMmdQuickbooksState();
        $session->unsMmdQuickbooksState();
        try {
            if ($state === '' || !hash_equals($state, (string) $req->getParam('state'))) {
                throw new Mage_Core_Exception('The QuickBooks sign-in did not start from this page. Try Connect again.');
            }
            if ((string) $req->getParam('code') === '') {
                throw new Mage_Core_Exception('QuickBooks did not authorise the connection (' . $req->getParam('error', 'no code') . ').');
            }
            Mage::getSingleton('mmd_quickbooks/client')->exchangeCode($req->getParam('code'), $req->getParam('realmId'));
            Mage::helper('mmd_quickbooks')->saveSetting('api/mode', 'direct');
            Mage::app()->cleanCache(array(Mage_Core_Model_Config::CACHE_TAG));
            $this->_getSession()->addSuccess('QuickBooks is connected.');
        } catch (Exception $e) {
            $this->_getSession()->addError($e->getMessage());
        }
        $this->_back();
    }

    /** JSON: does the current mode reach QuickBooks, and which company. */
    public function testAction()
    {
        $h   = Mage::helper('mmd_quickbooks');
        $out = array('success' => false, 'mode' => $h->mode());
        try {
            // QuickBooks refuses a field list on CompanyInfo: select *.
            $rows = Mage::getSingleton('mmd_quickbooks/client')->rows('select * from CompanyInfo', 'CompanyInfo');
            $out['success'] = true;
            $out['company'] = $rows ? (string) $rows[0]['CompanyName'] : '';
        } catch (Exception $e) {
            $out['message'] = $e->getMessage();
        }
        $this->getResponse()->setHeader('Content-Type', 'application/json', true)->setBody(json_encode($out));
    }

    /** Create the order's tax invoice in QuickBooks. */
    public function createAction()
    {
        $order = Mage::getModel('sales/order')->load((int) $this->getRequest()->getParam('order_id'));
        // Execution log (Agentic Workflows → Invoice Request → Execution): one run per click.
        $meta  = array('subject' => 'Order ' . $order->getIncrementId() . ' · ' . (trim((string) ($order->getBillingAddress() ? $order->getBillingAddress()->getCompany() : '')) ?: $order->getCustomerName()),
            'trigger' => 'Staff', 'started' => microtime(true));
        $steps = array('request' => array('ok', 'Create QuickBooks Invoice clicked'),
            'order' => $order->getId() ? array('ok', 'Order ' . $order->getIncrementId()) : array('error', 'The order was not found'));
        try {
            if (!Mage::helper('mmd_quickbooks')->isReady()) {
                throw new Mage_Core_Exception('QuickBooks is not set up. See Company Setting > Integrations > QuickBooks.');
            }
            $row = Mage::getSingleton('mmd_quickbooks/invoice')->createForOrder($order);
            $this->_getSession()->addSuccess('QuickBooks invoice ' . $row['doc_number'] . ($row['created'] ? ' created.' : ' already exists.'));
            if ($row['warning'] !== '') {
                $this->_getSession()->addWarning($row['warning']);
            }
            $steps += array('create' => array('ok', 'Invoice ' . $row['doc_number'] . ($row['created'] ? ' created' : ' already exists')
                . ($row['warning'] !== '' ? '. ' . $row['warning'] : '')), 'end' => array('ok', 'Download the PDF from the order page'));
            MMD_WorkflowGuides_Model_Execution::log('invoice-request', $meta, $steps);
        } catch (Exception $e) {
            MMD_WorkflowGuides_Model_Execution::log('invoice-request', $meta, $steps + array('create' => array('error', $e->getMessage())));
            $this->_getSession()->addError($e->getMessage());
        }
        $this->_redirect('adminhtml/sales_order/view', array('order_id' => $order->getId()));
    }

    /** Download the invoice PDF from QuickBooks. */
    public function pdfAction()
    {
        $orderId = (int) $this->getRequest()->getParam('order_id');
        try {
            $invoice = Mage::getSingleton('mmd_quickbooks/invoice');
            $link    = $invoice->linkFor($orderId);
            $pdf     = $invoice->pdfForOrder($orderId);
            return $this->_prepareDownloadResponse('Invoice-' . $link['doc_number'] . '.pdf', $pdf, 'application/pdf');
        } catch (Exception $e) {
            $this->_getSession()->addError($e->getMessage());
            $this->_redirect('adminhtml/sales_order/view', array('order_id' => $orderId));
        }
    }

    protected function _back()
    {
        $this->_redirect('adminhtml/dashboard/index', array('_query' => array('panel' => 'companysetting')));
    }
}
