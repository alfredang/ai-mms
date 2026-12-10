<?php
/** Run without Magento bootstrap: php scripts/tests/dashboard-funding-validity.php */
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

class Mage
{
    public static $availability;
    public static $productIds = array();

    public static function helper($alias)
    {
        if ($alias !== 'courses') {
            throw new RuntimeException('Unexpected funding helper: ' . $alias);
        }
        return new self();
    }

    public function getCourseAvailability($productId)
    {
        self::$productIds[] = $productId;
        return self::$availability;
    }
}

$template = file_get_contents(__DIR__ . '/../../app/design/adminhtml/default/default/template/dashboard/index.phtml');
$label = strpos($template, '<span class="dev-card-lbl">Funding End Date:</span>');
if ($label === false) {
    throw new RuntimeException('Dashboard funding end date row is missing.');
}
$start = strrpos(substr($template, 0, $label), '<?php');
$end = strpos($template, '</div>', $label);
$fundingRow = substr($template, $start, $end + strlen('</div>') - $start);

function expectFundingRow($expected, $availability, $catalogueEnd, $sku = 'TGS-2024049183', $singapore = true)
{
    global $fundingRow;
    Mage::$availability = $availability;
    Mage::$productIds = array();
    $_dc = array('id' => 42, 'funding_end' => $catalogueEnd);
    $_dcRef = $sku;
    $_devKpiIsSg = $singapore;

    ob_start();
    try {
        eval('?>' . $fundingRow);
        $html = ob_get_contents();
    } finally {
        ob_end_clean();
    }

    $expectedProductIds = $singapore && stripos($sku, 'TGS-') === 0 ? array(42) : array();
    if (strpos($html, '>' . $expected . '</span>') === false || Mage::$productIds !== $expectedProductIds) {
        throw new RuntimeException('Unexpected dashboard funding row for ' . $sku . ': ' . $html);
    }
}

$catalogueEnd = '2026-09-19 00:00:00';
$renewed = array('support_to' => '2028-09-19');
expectFundingRow('Sep 19, 2028', $renewed, $catalogueEnd);
expectFundingRow('Sep 19, 2028', $renewed, null);
expectFundingRow('Sep 19, 2026', null, $catalogueEnd);
expectFundingRow('Sep 19, 2026', array('support_to' => null), $catalogueEnd);
expectFundingRow('Sep 19, 2026', array('support_to' => '0000-00-00'), $catalogueEnd);
expectFundingRow('Sep 19, 2026', array('support_to' => 'invalid'), $catalogueEnd);
expectFundingRow('&mdash;', null, null);
expectFundingRow('NA', $renewed, $catalogueEnd, 'C013');
expectFundingRow('Sep 19, 2026', $renewed, $catalogueEnd, 'TGS-2024049183', false);
echo 'PASS: dashboard funding precedence, fallbacks, and scope' . PHP_EOL;
