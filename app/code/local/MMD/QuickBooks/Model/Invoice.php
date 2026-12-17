<?php
/**
 * The QuickBooks tax invoice of a non-WSQ (C-prefix) registration.
 *
 * One invoice per order, in the format finance uses for hand-made non-WSQ invoices:
 * one line per course ("<course> (<code>)", participant, course date), GST 9% SR on top,
 * the order number in the "Purchase Order #" field, 30 Days Term. Funded (TGS-) courses are
 * invoiced by the LMS-TMS and are refused here.
 *
 * The order <-> invoice link lives in mmd_quickbooks_invoice (migration 2011), and QuickBooks
 * is searched for the document number before creating, so a repeat never makes a second invoice.
 */
class MMD_QuickBooks_Model_Invoice
{
    const TABLE = 'mmd_quickbooks_invoice';

    /** @return MMD_QuickBooks_Model_Client */
    protected function _client()
    {
        return Mage::getSingleton('mmd_quickbooks/client');
    }

    /** @return MMD_QuickBooks_Helper_Data */
    protected function _h()
    {
        return Mage::helper('mmd_quickbooks');
    }

    /** The saved link row of an order, or null. */
    public function linkFor($orderId)
    {
        $db  = Mage::getSingleton('core/resource')->getConnection('core_read');
        $row = $db->fetchRow('SELECT * FROM ' . self::TABLE . ' WHERE order_id = ?', array((int) $orderId));
        return $row ?: null;
    }

    /** The course lines of an order that this invoice covers. */
    public function courseItems(Mage_Sales_Model_Order $order)
    {
        $items = array();
        foreach ($order->getAllVisibleItems() as $item) {
            $items[] = $item;
        }
        return $items;
    }

    /** Why this order cannot get a QuickBooks invoice here, or '' when it can. */
    public function refusal(Mage_Sales_Model_Order $order)
    {
        if (!$order->getId()) {
            return 'Order not found.';
        }
        if ($order->isCanceled()) {
            return 'The registration is cancelled.';
        }
        $items = $this->courseItems($order);
        if (!$items) {
            return 'The registration has no course.';
        }
        foreach ($items as $item) {
            if (stripos((string) $item->getSku(), 'TGS-') === 0) {
                return 'Funded (TGS-) courses are invoiced by the LMS-TMS.';
            }
        }
        return '';
    }

    public function docNumber(Mage_Sales_Model_Order $order)
    {
        $date = Mage::getModel('core/date')->date('y-md');
        return 'TC' . $date . '-M' . substr((string) $order->getIncrementId(), -4);
    }

    /**
     * The invoice as it would be sent to QuickBooks.
     *
     * $opts: customer_id, item_id (QuickBooks IDs, to skip the look-up), bill_email, memo.
     * @return array ['payload' => array, 'customer' => string, 'expected_total' => float]
     */
    public function build(Mage_Sales_Model_Order $order, array $opts = array())
    {
        if ($why = $this->refusal($order)) {
            throw new Mage_Core_Exception($why);
        }
        $h       = $this->_h();
        $billing = $order->getBillingAddress();
        $company = trim((string) ($billing ? $billing->getCompany() : ''));
        $person  = trim($order->getCustomerFirstname() . ' ' . $order->getCustomerLastname());
        $email   = !empty($opts['bill_email']) ? trim($opts['bill_email']) : (string) $order->getCustomerEmail();

        $customer = $this->_customer($company !== '' ? $company : $person, $company, $email, $billing, $opts);

        $taxCode  = $h->setting('invoice/tax_code_id');
        $zeroCode = $h->setting('invoice/zero_tax_code_id');
        $lines    = array();
        foreach ($this->courseItems($order) as $item) {
            $qty    = max(1, (float) $item->getQtyOrdered());
            $amount = round((float) $item->getRowTotal() - (float) $item->getDiscountAmount(), 2);
            $code   = (float) $item->getTaxAmount() > 0 ? $taxCode : $zeroCode;
            if ($code === '') {
                throw new Mage_Core_Exception('No QuickBooks tax code is set for ' . $item->getSku() . ' (Company Setting > QuickBooks).');
            }
            $lines[] = array(
                'DetailType'  => 'SalesItemLineDetail',
                'Amount'      => $amount,
                'Description' => $this->_description($item, $person),
                'SalesItemLineDetail' => array(
                    'ItemRef'    => array('value' => $this->_item($item, $opts)),
                    'Qty'        => $qty,
                    'UnitPrice'  => round($amount / $qty, 4),
                    'TaxCodeRef' => array('value' => $code),
                ),
            );
        }

        $today   = Mage::getModel('core/date')->date('Y-m-d');
        $payload = array(
            'CustomerRef'          => array('value' => $customer['Id']),
            'DocNumber'            => $this->docNumber($order),
            'TxnDate'              => $today,
            'GlobalTaxCalculation' => 'TaxExcluded',
            'Line'                 => $lines,
            'BillEmail'            => array('Address' => $email),
        );
        if ($addr = $this->_billAddr($company, $billing)) {
            $payload['BillAddr'] = $addr;
        }
        if (($term = $h->setting('invoice/term_id')) !== '') {
            $payload['SalesTermRef'] = array('value' => $term);
            $days = (int) $h->setting('invoice/term_days');
            if ($days > 0) {
                $payload['DueDate'] = date('Y-m-d', strtotime($today . ' +' . $days . ' days'));
            }
        }
        if (($field = $h->setting('invoice/po_field_id')) !== '') {
            $payload['CustomField'] = array(array(
                'DefinitionId' => $field,
                'Type'         => 'StringType',
                'StringValue'  => (string) $order->getIncrementId(),
            ));
        }
        if (!empty($opts['memo'])) {
            $payload['CustomerMemo'] = array('value' => (string) $opts['memo']);
        }
        return array(
            'payload'        => $payload,
            'customer'       => (isset($customer['DisplayName']) ? $customer['DisplayName'] : '') . ' (#' . $customer['Id'] . ')'
                                . (empty($customer['_new']) ? '' : ' - will be created'),
            'expected_total' => round((float) $order->getGrandTotal(), 2),
        );
    }

    /**
     * Create the invoice in QuickBooks (or return the one already made).
     * @return array link row + 'created' (bool) + 'warning' (string)
     */
    public function createForOrder(Mage_Sales_Model_Order $order, array $opts = array())
    {
        if ($link = $this->linkFor($order->getId())) {
            return $link + array('created' => false, 'warning' => '');
        }
        $client = $this->_client();
        $built  = $this->build($order, $opts + array('_create_customer' => true));
        $doc    = $built['payload']['DocNumber'];

        $found   = $this->_client()->rows('select Id, DocNumber, TotalAmt from Invoice where DocNumber = ' . MMD_QuickBooks_Model_Client::quote($doc), 'Invoice');
        $invoice = $found ? $found[0] : $client->create('invoice', $built['payload']);

        $total   = round((float) (isset($invoice['TotalAmt']) ? $invoice['TotalAmt'] : 0), 2);
        $warning = abs($total - $built['expected_total']) > 0.009
            ? 'QuickBooks total ' . number_format($total, 2) . ' differs from the registration total '
              . number_format($built['expected_total'], 2) . '. Check the invoice in QuickBooks.'
            : '';

        $row = array(
            'order_id'      => (int) $order->getId(),
            'increment_id'  => (string) $order->getIncrementId(),
            'qb_invoice_id' => (string) $invoice['Id'],
            'doc_number'    => (string) $invoice['DocNumber'],
            'total'         => $total,
            'mode'          => $this->_h()->mode(),
            'created_at'    => gmdate('Y-m-d H:i:s'),
        );
        Mage::getSingleton('core/resource')->getConnection('core_write')
            ->insertOnDuplicate(self::TABLE, $row, array('qb_invoice_id', 'doc_number', 'total', 'mode'));
        $order->addStatusHistoryComment('QuickBooks tax invoice ' . $row['doc_number'] . ' created (S$' . number_format($total, 2) . ').')
            ->setIsCustomerNotified(false)->save();
        $this->_h()->log('order ' . $row['increment_id'] . ' -> invoice ' . $row['doc_number'] . ' (#' . $row['qb_invoice_id'] . ') via ' . $row['mode']);
        return $row + array('created' => !$found, 'warning' => $warning);
    }

    /** The invoice PDF of an order that has one. */
    public function pdfForOrder($orderId)
    {
        $link = $this->linkFor($orderId);
        if (!$link) {
            throw new Mage_Core_Exception('This registration has no QuickBooks invoice yet.');
        }
        return $this->_client()->pdf('invoice', $link['qb_invoice_id']);
    }

    // ---- parts --------------------------------------------------------------------------

    /** "<course> (<code>)" / participant / course date, as on finance's own invoices. */
    protected function _description(Mage_Sales_Model_Order_Item $item, $fallbackName)
    {
        $name = $fallbackName;
        $date = '';
        $opts = $item->getProductOptions();
        foreach ((isset($opts['options']) && is_array($opts['options']) ? $opts['options'] : array()) as $o) {
            $label = strtolower((string) (isset($o['label']) ? $o['label'] : ''));
            $value = trim((string) (isset($o['value']) ? $o['value'] : ''));
            if ($value === '') continue;
            if (strpos($label, 'course date') !== false) {
                $date = $value;
            } elseif (strpos($label, 'name') !== false) {
                $name = $value;
            }
        }
        $out = $item->getName() . ' (' . $item->getSku() . ")\nParticipant Name: " . $name;
        return $date !== '' ? $out . "\nCourse Date: " . $date : $out;
    }

    /** The QuickBooks customer: given ID, else by company name, else by display name, else new. */
    protected function _customer($display, $company, $email, $billing, array $opts)
    {
        $client = $this->_client();
        if (!empty($opts['customer_id'])) {
            $c = $client->read('customer', $opts['customer_id']);
            if (empty($c['Id'])) {
                throw new Mage_Core_Exception('QuickBooks customer ' . $opts['customer_id'] . ' not found.');
            }
            return $c;
        }
        if ($display === '') {
            throw new Mage_Core_Exception('The registration has no billing name.');
        }
        $q = MMD_QuickBooks_Model_Client::quote($display);
        foreach (array('CompanyName = ' . $q, 'DisplayName = ' . $q, 'DisplayName LIKE ' . MMD_QuickBooks_Model_Client::quote($display . '%')) as $where) {
            if ($company === '' && strpos($where, 'CompanyName') === 0) continue;
            $rows = $client->rows('select Id, DisplayName, CompanyName from Customer where Active = true and ' . $where . ' maxresults 5', 'Customer');
            if (count($rows) === 1 || ($rows && strpos($where, 'LIKE') === false)) {
                return $rows[0];
            }
        }
        $new = array('DisplayName' => $display, 'PrimaryEmailAddr' => array('Address' => $email));
        if ($company !== '') {
            $new['CompanyName'] = $company;
        }
        if ($addr = $this->_billAddr('', $billing)) {
            $new['BillAddr'] = $addr;
        }
        if (empty($opts['_create_customer'])) {
            return array('Id' => 'new', 'DisplayName' => $display, '_new' => true);
        }
        return $client->create('customer', $new);
    }

    /** The QuickBooks item: given ID, else the item named like the course, else the default item. */
    protected function _item(Mage_Sales_Model_Order_Item $item, array $opts)
    {
        if (!empty($opts['item_id'])) {
            return (string) $opts['item_id'];
        }
        $rows = $this->_client()->rows(
            'select Id, Name from Item where Active = true and Name = ' . MMD_QuickBooks_Model_Client::quote($item->getName()), 'Item'
        );
        if ($rows) {
            return (string) $rows[0]['Id'];
        }
        $default = $this->_h()->setting('invoice/default_item_id');
        if ($default === '') {
            throw new Mage_Core_Exception('QuickBooks has no product named "' . $item->getName()
                . '". Add it in QuickBooks, or set a default product in Company Setting > QuickBooks.');
        }
        return $default;
    }

    protected function _billAddr($company, $billing)
    {
        if (!$billing) {
            return null;
        }
        $street  = implode(', ', array_filter(array_map('trim', (array) $billing->getStreet())));
        $country = $billing->getCountryId() ? Mage::app()->getLocale()->getCountryTranslation($billing->getCountryId()) : '';
        $city    = trim((string) $billing->getCity());
        $last    = trim(($city !== '' && strcasecmp($city, (string) $country) !== 0 ? $city . ', ' : '') . $country . ' ' . $billing->getPostcode());
        $parts   = array_values(array_filter(array($company, $street, $last)));
        $addr    = array();
        foreach ($parts as $i => $line) {
            $addr['Line' . ($i + 1)] = $line;
        }
        return $addr ?: null;
    }
}
