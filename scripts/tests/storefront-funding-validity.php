<?php
/** Run without Magento bootstrap: php scripts/tests/storefront-funding-validity.php */
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// Execute the actual funding-card section, with synthetic integration inputs.
// No production database, catalogue writes, or copy of the rendering logic.
$template = file_get_contents(__DIR__ . '/../../app/design/frontend/ultimo/default/template/catalog/product/view.phtml');
$start = strpos($template, '// (6b) Funding Validity');
$end = strpos($template, '//Rich snippets', $start);
if ($start === false || $end === false) throw new RuntimeException('Funding card section missing.');
$cardCode = substr($template, $start, $end - $start);

class FundingFixtureProduct
{
    private $sku;
    public function __construct($sku) { $this->sku = $sku; }
    public function getSku() { return $this->sku; }
    public function getData($key) {
        return array('news_from_date' => '2024-09-20', 'news_to_date' => '2026-09-19')[$key] ?? null;
    }
}
class Mage
{
    public static $period;
    public static $store = 'singapore';
    public static $reads = 0;
    public static function app() { return new self(); }
    public static function helper($alias) { return new self(); }
    public function getStore() { return $this; }
    public function getCode() { return self::$store; }
    public function getCourseAvailability($product) { self::$reads++; return self::$period; }
}
function renderFunding($period, $cms = '', $sku = 'TGS-2024049183', $store = 'singapore') {
    global $cardCode;
    Mage::$period = $period;
    Mage::$store = $store;
    Mage::$reads = 0;
    $_product = new FundingFixtureProduct($sku);
    $_courseSectionHtml = function ($section) use ($cms) { return $cms; };
    eval($cardCode);
    return $_fundingValidityHtml;
}
function expectFunding($ok, $name) {
    if (!$ok) throw new RuntimeException('FAIL: ' . $name);
    echo 'PASS: ' . $name . PHP_EOL;
}

$period = array('support_from' => '2024-09-20', 'support_to' => '2028-09-19');
$html = renderFunding($period);
expectFunding(strpos($html, '20 Sep 2024') !== false && strpos($html, '19 Sep 2028') !== false
    && strpos($html, '19 Sep 2026') === false, 'TGS-2024049183 follows TMS renewal');
$cms = '<p>Old CMS validity ends 19 Sep 2026.</p>';
expectFunding(strpos(renderFunding($period, $cms), '19 Sep 2028') !== false, 'TMS period overrides stale CMS');
$period['support_to'] = '2030-09-19';
expectFunding(strpos(renderFunding($period), '19 Sep 2030') !== false, 'next synchronized renewal renders without catalogue edit');
expectFunding(renderFunding(null, $cms) === $cms, 'legacy CMS retained without synchronized period');
expectFunding(strpos(renderFunding(null), '19 Sep 2026') !== false, 'catalogue fallback retained');
expectFunding(renderFunding(array('support_to' => null), $cms) === $cms, 'null TMS date keeps legacy fallback');
expectFunding(renderFunding(array('support_to' => '0000-00-00'), $cms) === $cms, 'zero TMS date keeps legacy fallback');
expectFunding(renderFunding(array('support_to' => 'invalid'), $cms) === $cms, 'malformed TMS date keeps legacy fallback');
expectFunding(strpos(renderFunding(array('support_to' => '2028-09-19'), $cms), 'valid until <strong>19 Sep 2028') !== false,
    'known end date renders without inventing a start date');
expectFunding(strpos(renderFunding(array('support_from' => '0000-00-00', 'support_to' => '2028-09-19')),
    'valid until <strong>19 Sep 2028') !== false, 'zero start date is not displayed');
expectFunding(renderFunding($period, $cms, 'C123') === $cms && Mage::$reads === 0, 'non-funded courses unchanged');
expectFunding(renderFunding($period, $cms, 'M123', 'malaysia') === $cms && Mage::$reads === 0, 'partner courses unchanged');
expectFunding(renderFunding($period, $cms, 'TGS-2024049183', 'malaysia') === $cms && Mage::$reads === 0,
    'legacy partner TGS course does not consume Singapore sync');
