<?php
/** Explicit CLI preview/apply. No web route, mail, Google writes or credential output. */
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require dirname(__DIR__,2).'/app/Mage.php';
Mage::app('admin');
$apply=in_array('--apply',$argv,true); $runId=null;
foreach ($argv as $arg) if (preg_match('/^--run=(\d+)$/D',$arg,$m)) $runId=(int)$m[1];
try {
    if ($apply && !Mage::getStoreConfigFlag('mmd/gcal_import/apply_enabled')) throw new RuntimeException('Calendar import is in preview mode.');
    $service=Mage::getModel('mmd_rolemanager/calendarRunSync');
    $result=$service->refresh(!$apply,$runId);
    echo json_encode(array('observedAt'=>gmdate('c'),'dry_run'=>!$apply,'enabled'=>Mage::getStoreConfigFlag('mmd/gcal_import/enabled'),'results'=>$result),JSON_PRETTY_PRINT).PHP_EOL;
} catch (Exception $e) {
    fwrite(STDERR,"Calendar import failed; inspect the server log. No retry was submitted.\n");
    Mage::logException($e); exit(1);
}
