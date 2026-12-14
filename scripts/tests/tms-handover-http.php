<?php
/** HTTP route/auth smoke test against the isolated API container only. */
if(getenv('MMS_HANDOVER_ISOLATED_TEST')!=='1')throw new RuntimeException('Isolated test flag required.');
$root=dirname(__DIR__,2);$xml=simplexml_load_file($root.'/app/etc/local.xml');$c=$xml->global->resources->default_setup->connection;
if((string)$c->host!=='mms-nonfunded-test-mysql'||(string)$c->dbname!=='mms_handover_test')throw new RuntimeException('Fixture DB identity mismatch.');
$pdo=new PDO('mysql:host='.$c->host.';dbname='.$c->dbname.';charset=utf8',(string)$c->username,(string)$c->password,array(PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION));
$config=$pdo->prepare("INSERT INTO core_config_data(scope,scope_id,path,value) VALUES('default',0,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)");
foreach(array('enabled'=>'1','api_key'=>'isolated-http-test-key','course_allowlist'=>'C916','provider_id'=>'tertiary-sg','calendar_id'=>'sales@tertiarycourses.com.sg','website_id'=>'1') as $key=>$value)$config->execute(array('mmd/tms_handover/'.$key,$value));
$pdo->exec("UPDATE core_config_data SET value='http://mms-nonfunded-test-api:8080/' WHERE path IN ('web/unsecure/base_url','web/secure/base_url')");
if(in_array('--prepare',$argv,true)){require $root.'/app/Mage.php';Mage::app('admin')->cleanCache();echo "Isolated HTTP fixture configured.\n";exit(0);}
require $root.'/app/code/local/MMD/Courses/Model/TmsContract.php';
function request($body,$key='isolated-http-test-key',$method='POST'){
    $curl=curl_init('http://mms-nonfunded-test-api:8080/courses/api_tms_import');
    curl_setopt_array($curl,array(CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>array('Content-Type: application/json','X-API-Key: '.$key),CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30));
    $raw=curl_exec($curl);$code=curl_getinfo($curl,CURLINFO_HTTP_CODE);$error=curl_error($curl);curl_close($curl);
    return array($code,json_decode((string)$raw,true),$error,substr((string)$raw,0,300));
}
$checks=0;
foreach(array(array('{}','',401),array('{}','wrong',401),array('{','isolated-http-test-key',400),array('{"course_code":" tgs-123 "}','isolated-http-test-key',422)) as $test){
    $result=request($test[0],$test[1]);if($result[0]!==$test[2])throw new RuntimeException('Unexpected route status '.json_encode($result));$checks++;
}
$result=request(json_encode(array('operation'=>'match_trainers','emails'=>array('mirrora@example.com','mirrorb@example.com','unknown@example.com'))));
if($result[0]!==200||count($result[1]['trainers']??array())!==2)throw new RuntimeException('Trainer-list lookup failed: '.json_encode($result));
$checks++;
$result=request(json_encode(array('operation'=>'match_trainers','emails'=>array('blockedmirror@example.com'))));
$trainer=$result[1]['trainers'][0]??array();
if($result[0]!==200||($trainer['email']??'')!=='blockedmirror@example.com'||($trainer['account_email']??'')!=='mirrora@example.com')throw new RuntimeException('Trainer alias lookup failed: '.json_encode($result));
$checks++;
$data=array('schema_version'=>1,'course_code'=>'C916','course_title'=>'Pilot','source_provider_id'=>'tertiary-sg','source_run_key'=>'calendar:test:http-preview','calendar_id'=>'sales@tertiarycourses.com.sg','website_id'=>1,'revision'=>1,'cancelled'=>false,'roster_complete'=>true,'event_occurrences'=>array('http-event'),'sessions'=>array(array('key'=>'s1234567','date'=>'2027-01-10','start_time'=>'09:30','end_time'=>'17:30','mode'=>1,'virtual_link'=>'')),'learners'=>array(),'trainers'=>array(),'courseware'=>array(),'feedback_url'=>'','dry_run'=>true);
$data['snapshot_hash']=MMD_Courses_Model_TmsContract::contentHash($data);
$before=(int)$pdo->query('SELECT COUNT(*) FROM course_runs')->fetchColumn();$result=request(json_encode($data));
if($result[0]!==200||empty($result[1]['dry_run'])||(int)$pdo->query('SELECT COUNT(*) FROM course_runs')->fetchColumn()!==$before)throw new RuntimeException('HTTP dry run failed: '.json_encode($result));
$checks++;
$data['schema_version']=2;$data['source_run_key']='masterlist:http:pending';$data['calendar_id']='masterlist';$data['event_occurrences']=array();$data['sessions']=array();$data['roster_complete']=false;$data['class_start_date']='2098-01-10';$data['class_end_date']='2098-01-10';$data['dry_run']=false;$data['course_title']='Independent LMS title';
$data['snapshot_hash']=MMD_Courses_Model_TmsContract::contentHash($data);
$result=request(json_encode($data));
if($result[0]!==200||empty($result[1]['success'])||$result[1]['readiness']!=='incomplete'||(int)$pdo->query('SELECT COUNT(*) FROM course_runs')->fetchColumn()!==$before+1)throw new RuntimeException('Pending Master List HTTP import failed: '.json_encode($result));
$checks++;$runId=$result[1]['run_id'];$result=request(json_encode($data));
if($result[0]!==200||$result[1]['run_id']!==$runId||(int)$pdo->query('SELECT COUNT(*) FROM course_runs')->fetchColumn()!==$before+1)throw new RuntimeException('Pending Master List HTTP retry duplicated class.');
$checks++;
echo 'PASS: '.$checks." MMS HTTP route/auth/dry-run/pending/retry checks\n";
