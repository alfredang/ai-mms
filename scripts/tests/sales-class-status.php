<?php
// CLI against a local SG development store only. The local HTTP server must
// set MMS_SALES_STATUS_SHA256 to the SHA-256 digest of "test-only-local".
if (PHP_SAPI !== 'cli' || getenv('MMS_SALES_STATUS_SHA256') !== hash('sha256', 'test-only-local')) exit(1);
ob_start();
require_once dirname(__DIR__, 2) . '/app/Mage.php';
Mage::app();
if (parse_url(Mage::getBaseUrl(), PHP_URL_HOST) !== 'localhost') exit(2);
function lookup($query, $status = 200, $method = 'GET', $auth = true)
{
    $ch = curl_init('http://localhost:8080/courses/api_classstatus?' . $query);
    curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 35,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $auth ? array('X-MMS-Class-Status: test-only-local') : array()));
    $body = json_decode(curl_exec($ch), true, 512, JSON_THROW_ON_ERROR);
    if (curl_getinfo($ch, CURLINFO_HTTP_CODE) !== $status) throw new RuntimeException('Unexpected HTTP status ' . $query);
    return $body['data'] ?? array();
}
lookup('sku=C814', 401, 'GET', false);
lookup('sku=C814', 405, 'POST');
lookup('sku=TGS-2023018990', 400);
lookup('sku=C814&date=2027-02-29', 400);
if (lookup('sku=C999999')) throw new RuntimeException('Unknown course must not imply a class');
$res = Mage::getSingleton('core/resource');
$db = $res->getConnection('core_read');
$cases = $db->fetchAll("SELECT course_sku, course_start_date FROM " . $res->getTableName('course_runs')
    . " WHERE course_sku REGEXP '^C[0-9]+$' AND course_start_date BETWEEN '2025-01-01' AND '2027-12-31'
        ORDER BY course_start_date DESC LIMIT 5");
$checked = 0;
foreach ($cases as $case) {
    foreach (lookup('sku=' . $case['course_sku'] . '&date=' . $case['course_start_date']) as $row) {
        if (array_keys($row) !== array('course_code','course_title','course_run_id','start_date','end_date','class_status')) {
            throw new RuntimeException('Unexpected fields');
        }
        $id = $db->fetchOne('SELECT run_id FROM ' . $res->getTableName('course_runs') . ' WHERE class_id = ?', array($row['course_run_id']));
        $details = Mage::getModel('mmd_rolemanager/classDetails')->loadDetails($id);
        if ($details['run']['class_status'] !== $row['class_status']) throw new RuntimeException('Status mismatch');
        $checked++;
    }
}
if (!$checked) throw new RuntimeException('No test classes');
echo "Passed HTTP access, input, empty, field and Class Details checks ($checked runs)\n";
