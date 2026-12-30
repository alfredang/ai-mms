<?php
// Isolated CLI integration test. Use a disposable MySQL 5.7 database named certfixture.
if (PHP_SAPI !== 'cli' || getenv('CERT_REQUEST_FIXTURE') !== '1' || ini_get('zend.assertions') != 1) exit(2);
chdir(dirname(__DIR__, 2));
$pdo = new PDO('mysql:host=mysql;dbname=certfixture;charset=utf8mb4','root',getenv('CERT_REQUEST_TEST_PASSWORD'));
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$schema='certfixture_'.bin2hex(random_bytes(6));
$pdo->exec("CREATE DATABASE `$schema` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `$schema`");
register_shutdown_function(function() use ($pdo,$schema) { $pdo->exec("DROP DATABASE `$schema`"); });
$pdo->exec("CREATE TABLE core_email_template(template_id int primary key auto_increment,template_code varchar(150) unique,template_text text,template_type int,template_subject varchar(200),added_at datetime,modified_at datetime)");
$migrations='migrations/';
$pdo->exec(file_get_contents($migrations.'2044-workflow-execution-log.sql'));
require 'app/code/local/MMD/WorkflowGuides/Model/Execution.php';
require 'app/code/local/MMD/WorkflowGuides/Model/DataSanitisation.php';
class Zend_Log { const ERR=3, WARN=4; }
$migrate = function($path)use($pdo){foreach(preg_split('/;\s*$/m',file_get_contents($path)) as $stmt)if(trim($stmt)!=='') $pdo->exec($stmt);};
$change=$migrations.'2053-sg-certificate-request-routing.sql';
$template=$migrations.'2051-sg-certificate-request-emails.sql';
$pdo->exec("SET @mms_instance='MY'");$migrate($template); $migrate($change);
assert($pdo->query('select count(*) from core_email_template')->fetchColumn()==0);
$pdo->exec("SET @mms_instance='SG'");$migrate($template);$migrate($template);
assert($pdo->query('select count(*) from core_email_template')->fetchColumn()==2);
$migrate($change); $migrate($change);
$tpl=$pdo->query("SELECT * FROM core_email_template WHERE template_code='Certificate Request - Non-funded Courses'")->fetch(PDO::FETCH_ASSOC);
assert($tpl['template_subject']==='Certificate Link (Non Funded; C-xxx)');
assert(substr_count($tpl['template_text'],'https://www.tertiarycourses.com.sg/learnerlogin/')===1);
$pdo->exec("CREATE TEMPORARY TABLE course_runs(run_id INT,course_sku VARCHAR(64),course_end_date DATE)");
$pdo->exec("CREATE TEMPORARY TABLE mmd_course_run_attendance(run_id INT,learner_email VARCHAR(120),learner_name VARCHAR(80),is_present INT,session_key VARCHAR(24),customer_id INT)");
foreach(['197-course-run-certificate.sql','043-create-course-run-enrolments.sql','198-certificate-pdf-blob.sql'] as $file){
 $sql=preg_replace('/^--.*$/m','',file_get_contents($migrations.$file));
 $pdo->exec(str_replace('CREATE TABLE','CREATE TEMPORARY TABLE',$sql));
}
$pdo->exec("insert into course_run_enrolments(product_id,run_id,learner_email,learner_name) values(1,1,'learner@example.test','Full Name'),(2,2,'test2@example.test','Other Name'),(3,3,'other@example.test','Other Name'),(4,4,'pending@example.test','Pending Learner')");
foreach(['C123','C124','TGS-123','C125','C126'] as $i=>$sku){
 $stmt=$pdo->prepare("insert into mmd_course_run_certificate(run_id,course_sku,learner_email,learner_name,token,status)values(?,?,?,?,?,?)");
 $stmt->execute([$i+1,$sku,'learner@example.test','Full  Name',$i===4?null:str_repeat((string)$i,48),$i===3?'error':'sent']);
}
class Mage_Core_Helper_Abstract{}
class Mage_Core_Model_Store{const URL_TYPE_WEB='web';}
require 'app/code/local/MMD/Certificate/Helper/Data.php';
class FixtureIssuer extends MMD_Certificate_Helper_Data {
 function loadRun($id){
    return ['run_id'=>$id,'course_sku'=>'C800','course_title'=>'Fixture','class_id'=>'C004000',
            'trainer_name'=>'Trainer','course_start_date'=>'2026-09-01','course_end_date'=>'2026-09-01'];
 }
 function isNonWsqRun(array $run){return true;}
 function attendanceThresholdPct(){return 60;}
 function formatDates($start,$end){return 'September';}
 function buildCertHtml($name,$course,$dates){return 'Sample';}
 function renderPdf($html){if(!empty($GLOBALS['failPdf']))throw new Exception('Fixture PDF error');return '%PDF-fixture';}
 protected function _emailCertificate($toEmail,$toName,array $run,$token,$pdfBytes){throw new Error('unexpected attachment');}
}
class Mage{
 static $messages=[];
 static function app(){return new self;}
 static function getModel($name){return $name==='mmd_workflowguides/dataSanitisation' ? new MMD_WorkflowGuides_Model_DataSanitisation : new self;}
 static function log(...$args){}
 static function getStoreConfig($key){return 'general';}
 static function helper($name){if($name==='mmd_certificate')return new FixtureIssuer;return $name==='mmd_certificate/request'? new MMD_Certificate_Helper_Request:new self;}
 static function getBaseUrl($type,$secure){return 'https://fixture.test/';}
 static function getSingleton($name){return new self;}
 function getTableName($name){return $name;}
 function getConnection($name){return $this;}
 function fetchAll($sql,$args){global $pdo;$stmt=$pdo->prepare($sql);$stmt->execute($args);return $stmt->fetchAll(PDO::FETCH_ASSOC);}
 function fetchCol($sql,$args){return array_map('current',$this->fetchAll($sql,$args));}
 function fetchPairs($sql,$args){return $this->query($sql,$args)->fetchAll(PDO::FETCH_KEY_PAIR);}
 function insertOnDuplicate($table,$values,$fields){
    assert($table==='mmd_workflow_execution');
    return $this->query("INSERT INTO $table (".implode(',',array_keys($values)).") VALUES (".implode(',',array_fill(0,count($values),'?')).")",array_values($values));
 }
 function query($sql,$args=[]){global $pdo;$stmt=$pdo->prepare($sql);$stmt->execute($args);return $stmt;}
 function fetchOne($sql,$args){return $this->query($sql,$args)->fetchColumn();}
 function fetchRow($sql,$args){return $this->query($sql,$args)->fetch(PDO::FETCH_ASSOC);}
 function update($table,$values,$where){
    return $this->query("UPDATE $table SET ".implode('=?,',array_keys($values))."=? WHERE ".implode(' AND ',array_keys($where)),
        array_merge(array_values($values),array_values($where)))->rowCount();
 }
 static function getConfig(){return new self;}
 function getNode($key){return 'sample-test-key';}
 function date($fmt){return '2026-12-30';}
 function isActive($id){return true;}
 function isManaged($id){return false;}
 function sessionsForRun($run){return ['am','pm'];}
 function getDefaultStoreView(){return $this;}
 function loadByCode($code){$this->id=$this->fetchAll('SELECT template_id FROM core_email_template WHERE template_code=?',[$code])[0]['template_id'];return $this;}
 public $id=1;
 function getId(){return $this->id;}
 function escapeHtml($text){return htmlspecialchars($text);}
 function getStore(){return $this;}
 function getWebsiteId(){return 1;}
 function setWebsiteId($id){return $this;}
 function loadByEmail($email){$this->id=$email==='account@example.test'?15:0;return $this;}
 function getEmail(){return 'account@example.test';}
 function getName(){return 'Account Learner';}
 function setDesignConfig($opts){}
 function setReplyTo($reply){}
 function sendTransactional($id,$sender,$email,$name,$vars){
   $text=$this->fetchAll('SELECT template_text FROM core_email_template WHERE template_id=?',[$id])[0]['template_text'];
   foreach($vars as $key=>$value)$text=str_replace('{{var '.$key.'}}',$value,$text);
   self::$messages[]=[$email,$text];
 }
 function getSentSuccess(){return empty($GLOBALS['failMail']);}
 function getCode(){return 'singapore';}
 function isConfigured(){return false;}
 function getRemoteIp(){return '127.0.0.1';}
 function lmsConnection(){return ['url'=>'https://fixture.test','key'=>'secret'];}
}
require 'app/code/local/MMD/Certificate/Helper/Request.php';
$h=new MMD_Certificate_Helper_Request;
$person=$h->lookup('Full Name','');
assert($person['status']==='links' && count($person['tokens'])===2);
assert($h->lookup('Learner@Example.test','c124')['tokens']===[str_repeat('1',48)]);
assert($h->lookup('Other Name','C124')['status']==='ambiguous');
assert($h->lookup('Nobody','')['status']==='none');
assert($h->lookup('Full Name','C125')['status']==='empty');
assert($h->send($person,'links')===true);
assert(Mage::$messages[0][0]==='learner@example.test' && substr_count(Mage::$messages[0][1],'<a href="https://fixture.test/certificate/download/index?token=')===2);
assert($h->send($h->lookup('Pending Learner',''),'no_record'));
assert(str_contains(Mage::$messages[1][1],'No competent record found yet.'));
assert(!$h->send($person,'no_record'));
echo "MMS migration, exact recipient, unknown/ambiguous, status, code filter and both template outputs passed.\n";
class Mage_Core_Controller_Front_Action{
 public $code=0, $result;
 function getRequest(){return $this;}
 function isPost(){return true;}
 function getPost($k,$d=''){return $_POST[$k]??$d;}
 function _validateFormKey(){return ($_POST['form_key']??'')==='test-key';}
 function getResponse(){return $this;}
 function setHttpResponseCode($s){$this->code=$s;return $this;}
 function setHeader(...$args){return $this;}
 function setBody($s){$this->result=$s;}
}
class Zend_Validate { static function is($s,$type){return filter_var($s,FILTER_VALIDATE_EMAIL);} }

// Disable the native curl functions in this CLI process so no real service can be contacted.
if (function_exists('curl_init')) exit(2);
else {
function curl_init($url){assert($url==='https://fixture.test/api/external/certificates/request');return true;}
function curl_setopt_array($ch,$opts){global $payload;$payload=json_decode($opts[CURLOPT_POSTFIELDS],true);assert(strlen($payload['source'])===64);assert(!isset($payload['to']));assert($opts[CURLOPT_HTTPHEADER][0]==='x-api-key: secret');}
function curl_exec($ch){global $action;return json_encode(['accepted'=>true,'mmsDelivery'=>$action]);}
function curl_getinfo(...$args){return $GLOBALS['tmsStatus']??202;}
function curl_close(...$args){}
}
require 'app/code/local/MMD/Courses/controllers/CertificateController.php';

putenv('MMS_COUNTRY_CODE=SG');
$pdo->exec("INSERT INTO course_runs VALUES (8,'C800','2026-09-01'),(9,'TGS-123','2026-09-01'),(10,'C800','2027-01-01')");
foreach ([8,9,10] as $runId) {
    foreach (['am','pm'] as $session) {
        $pdo->exec("INSERT INTO mmd_course_run_attendance VALUES ($runId,'graduate@example.test','Graduate',1,'$session',1)");
    }
}
$pdo->exec("INSERT INTO mmd_course_run_attendance VALUES (8,'short@example.test','Short',1,'am',2)");
assert($h->lookup('Short','C800')['status']==='empty');
$both=['funded'=>'1','nonFunded'=>'1'];
foreach ([
 [[],null,400,false,0],
 [['funded'=>'1','courseCode'=>'C123'],null,400,false,0],
 [['funded'=>'1'],null,202,true,0],
 [$both+['courseCode'=>'TGS-123'],null,202,true,0],
 [['nonFunded'=>'1','identity'=>'graduate@example.test'],null,202,false,1],
 [['nonFunded'=>'1','identity'=>'graduate@example.test'],null,202,false,0],
 [$both+['courseCode'=>'C-123'],null,202,false,1],
 [$both,'links',202,true,1],
 [['nonFunded'=>'1','identity'=>'account@example.test'],null,202,false,1],
 [['nonFunded'=>'1','identity'=>'unknown@example.test'],null,202,false,0],
 [['nonFunded'=>'1','identity'=>'Other Name'],null,202,false,0],
] as [$fields,$action,$expected,$tms,$emails]) {
    $_POST=$fields+['form_key'=>'test-key','identity'=>'Full Name','to'=>'someone@example.test'];
    $payload=null; $before=count(Mage::$messages);
    $c=new MMD_Courses_CertificateController(); $c->requestAction();
    assert($c->code===$expected);
    assert(($payload!==null)===$tms);
    if ($expected===202) assert(json_decode($c->result,true)===['accepted'=>true]);
    assert(count(Mage::$messages)===$before+$emails);
    if ($tms) assert($payload['funded']===true && $payload['nonFunded']===($action==='links'));
}
$issued=$pdo->query("SELECT * FROM mmd_course_run_certificate WHERE run_id>=8")->fetchAll(PDO::FETCH_ASSOC);
assert(count($issued)===1 && $issued[0]['run_id']==8 && $issued[0]['pdf_blob']==='%PDF-fixture');
assert(Mage::$messages[2][0]==='graduate@example.test' && str_contains(Mage::$messages[2][1],$issued[0]['token']));
assert($h->withinLimit('sample',1) && !$h->withinLimit('sample',1));

// A run is a valid request, not each log write, each certificate or each system.
$monitor=new MMD_WorkflowGuides_Model_Execution();
$page=$monitor->page('cert-request');
assert($page['counts']===[''=>9,'success'=>9,'waiting'=>0,'error'=>0]);
$runs=array_reverse($page['runs']);
assert(str_contains($runs[0]['subject'],'TMS accepted') && count($runs[0]['steps'])===3);
assert(str_contains($runs[1]['subject'],'TGS-123'));
assert(str_contains($runs[2]['steps'][2]['message'],'1 of 1 pending'));
assert(str_contains($runs[3]['subject'],'skipped by request limit'));
assert(str_contains($runs[4]['subject'],'C123') && !str_contains($runs[4]['subject'],'TMS'));
assert(str_contains($runs[5]['subject'],'MMS + TMS') && count($runs[5]['steps'])===6);
assert(str_contains($runs[6]['subject'],'no-record reply sent'));
assert(str_contains($runs[7]['subject'],'No matching learner'));
assert(str_contains($runs[8]['subject'],'No unique registered address'));
assert($monitor->page('cert-request','success','',50,'C123')['total']===1);
assert($monitor->page('cert-request','','',2)['more']);
assert(!preg_match('/example\.test|Full Name|Other Name|127\.0\.0\.1|[a-f0-9]{32}|token=|secret/i',json_encode($page)));

// An internal email failure must still produce the same privacy-safe receipt.
$failMail=true;
$_POST=['identity'=>'Pending Learner','form_key'=>'test-key','nonFunded'=>'1'];
$c=new MMD_Courses_CertificateController(); $c->requestAction();
assert($c->code===202 && json_decode($c->result,true)===['accepted'=>true]);
assert(str_contains($monitor->page('cert-request','error')['runs'][0]['subject'],'MMS reply failed'));
$failMail=false;
$_POST=['identity'=>'Full Name','form_key'=>'test-key','funded'=>'1'];
foreach ([429=>429,500=>503] as $tmsStatus=>$expected) {
    $c=new MMD_Courses_CertificateController(); $c->requestAction();
    assert($c->code===$expected);
}
assert($monitor->page('cert-request','error')['total']===3);
assert($monitor->page('certificate')['total']===0);
MMD_WorkflowGuides_Model_Execution::log('cert-request',['ref'=>'stale','started'=>microtime(true)-650,'subject'=>'TMS · Contacting TMS'],['result'=>['wait','Contacting TMS']]);
assert($monitor->page('cert-request','waiting')['total']===1);
$monitor->refresh('cert-request');
assert($monitor->page('cert-request','error','',50,'Outcome unknown')['total']===1);
// Existing links can still go out when one pending PDF cannot be made.
$pdo->exec("INSERT INTO mmd_course_run_attendance VALUES (8,'partial@example.test','Sample',1,'am',3),(8,'partial@example.test','Sample',1,'pm',3)");
$pdo->exec("INSERT INTO mmd_course_run_certificate(run_id,course_sku,learner_email,learner_name,token,status)
    VALUES(7,'C777','partial@example.test','Sample',REPEAT('a',48),'sent')");
$failPdf=true;
$_POST=['identity'=>'partial@example.test','form_key'=>'test-key','nonFunded'=>'1'];
$before=count(Mage::$messages);
$c=new MMD_Courses_CertificateController(); $c->requestAction();
assert($c->code===202 && count(Mage::$messages)===$before+1);
$partial=$monitor->page('cert-request','error')['runs'][0];
assert(str_contains($partial['subject'],'missing certificates'));
assert($partial['steps'][2]['state']==='error' && $partial['steps'][3]['state']==='ok');
$pdo->exec('DROP TABLE mmd_workflow_execution');
$_POST=['identity'=>'Full Name','form_key'=>'test-key','funded'=>'1'];
$tmsStatus=202;
$c=new MMD_Courses_CertificateController(); $c->requestAction();
assert($c->code===202);
echo "Certificate workflow steps, filters, privacy, timeouts and monitor outage passed.\n";
echo "Funded, C-only, mixed, restricted issuance, rate limit and generic receipt passed.\n";
