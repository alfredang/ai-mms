<?php
/**
 * Adds the "QuickBooks Invoice" button to the admin order view (same hook as the
 * Pro Forma Invoice button). Shown only when QuickBooks is switched on in Company Setting.
 */
class MMD_QuickBooks_Model_Observer
{
    public function addOrderViewButton(Varien_Event_Observer $observer)
    {
        $block = $observer->getEvent()->getBlock();
        if (!($block instanceof Mage_Adminhtml_Block_Sales_Order_View)) {
            return;
        }
        $order = $block->getOrder();
        if (!$order || !$order->getId() || !Mage::helper('mmd_quickbooks')->isEnabled()) {
            return;
        }
        if (!Mage::helper('mmd_rolemanager')->isRoleAllowed(array('training_provider', 'admin'))) {
            return;
        }
        $invoice = Mage::getSingleton('mmd_quickbooks/invoice');
        if ($invoice->refusal($order) !== '') {
            return;
        }
        $link = $invoice->linkFor($order->getId());
        if ($link) {
            $url = $block->getUrl('adminhtml/quickbooks/pdf', array('order_id' => $order->getId()));
            $block->addButton('mmd_quickbooks_invoice', array(
                'label'   => Mage::helper('mmd_quickbooks')->__('QuickBooks Invoice %s', $link['doc_number']),
                'onclick' => "setLocation('" . $url . "')",
                'class'   => 'go',
            ));
            return;
        }
        $url = $block->getUrl('adminhtml/quickbooks/create', array('order_id' => $order->getId()));
        $block->addButton('mmd_quickbooks_invoice', array(
            'label'   => Mage::helper('mmd_quickbooks')->__('Create QuickBooks Invoice'),
            'onclick' => "if (confirm('Create the tax invoice for this registration in QuickBooks?')) setLocation('" . $url . "')",
            'class'   => 'go',
        ));
    }
}
