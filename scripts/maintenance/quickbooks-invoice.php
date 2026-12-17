<?php
/**
 * The QuickBooks tax invoice of one non-WSQ registration, by hand (MMD_QuickBooks).
 *
 *   php scripts/maintenance/quickbooks-invoice.php <order number>            show what would be sent
 *   php scripts/maintenance/quickbooks-invoice.php <order number> --create   create it in QuickBooks
 *   php scripts/maintenance/quickbooks-invoice.php <order number> --pdf=/path/invoice.pdf   save its PDF
 *
 * Options: --customer-id=N --item-id=N (QuickBooks IDs, to skip the look-up),
 *          --bill-email=a@b.c, --memo="text printed on the invoice".
 * Run as www-data in the web container.
 */
if (PHP_SAPI !== 'cli') exit(1);
$number = isset($argv[1]) ? trim($argv[1]) : '';
if ($number === '' || $number[0] === '-') {
    fwrite(STDERR, "Usage: php scripts/maintenance/quickbooks-invoice.php <order number> [--create] [--pdf=FILE] [--customer-id=N] [--item-id=N] [--bill-email=E] [--memo=TEXT]\n");
    exit(1);
}
$opts = array();
$pdf  = '';
foreach (array_slice($argv, 2) as $arg) {
    if (preg_match('/^--(customer-id|item-id|bill-email|memo|pdf)=(.*)$/s', $arg, $m)) {
        if ($m[1] === 'pdf') { $pdf = $m[2]; } else { $opts[str_replace('-', '_', $m[1])] = $m[2]; }
    }
}
require dirname(__DIR__, 2) . '/app/Mage.php';
Mage::app('admin');
$helper = Mage::helper('mmd_quickbooks');
if (!$helper->isReady()) {
    fwrite(STDERR, "QuickBooks is not set up (Company Setting > Integrations > QuickBooks).\n");
    exit(1);
}
$order   = Mage::getModel('sales/order')->loadByIncrementId($number);
$invoice = Mage::getSingleton('mmd_quickbooks/invoice');
try {
    if (in_array('--create', $argv, true)) {
        $row = $invoice->createForOrder($order, $opts);
        echo ($row['created'] ? 'Created ' : 'Already exists: ') . $row['doc_number'] . ' (QuickBooks #' . $row['qb_invoice_id']
            . ', total ' . number_format((float) $row['total'], 2) . ', via ' . $row['mode'] . ")\n";
        if ($row['warning'] !== '') echo 'WARNING: ' . $row['warning'] . "\n";
    } elseif ($pdf === '') {
        $built = $invoice->build($order, $opts);
        echo 'Connection: ' . $helper->mode() . "\nCustomer: " . $built['customer'] . "\nRegistration total: "
            . number_format($built['expected_total'], 2) . "\n"
            . json_encode($built['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    }
    if ($pdf !== '') {
        file_put_contents($pdf, $invoice->pdfForOrder($order->getId()));
        echo 'PDF saved: ' . $pdf . "\n";
    }
} catch (Exception $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
