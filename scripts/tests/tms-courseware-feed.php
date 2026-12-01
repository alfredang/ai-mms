<?php
if (getenv('MMS_HANDOVER_ISOLATED_TEST') !== '1') throw new RuntimeException('Isolated test flag required.');
$root=dirname(__DIR__,2);$xml=simplexml_load_file($root.'/app/etc/local.xml');$c=$xml->global->resources->default_setup->connection;
if ((string)$c->host!=='mms-nonfunded-test-mysql'||(string)$c->dbname!=='mms_handover_test') throw new RuntimeException('Fixture DB identity mismatch.');
require $root.'/app/Mage.php';Mage::app('admin');
$r=Mage::getSingleton('core/resource');$w=$r->getConnection('core_write');
foreach (array('mmd/tms_handover/enabled'=>'1','mmd/tms_handover/api_key'=>'isolated-courseware-key',
    'mmd/tms_handover/provider_id'=>'tertiary-sg','mmd/tms_handover/website_id'=>'1',
    'mmd/tms_handover/public_origin'=>'http://localhost:18091','web/unsecure/base_url'=>'http://localhost:18091/',
    'web/secure/base_url'=>'http://localhost:18091/','web/secure/use_in_adminhtml'=>'0','web/secure/use_in_frontend'=>'0',
    'general/country/default'=>'SG','general/locale/timezone'=>'Asia/Singapore') as $key=>$value) {
    Mage::getConfig()->saveConfig($key,$value);Mage::app()->getStore()->setConfig($key,$value);
}
Mage::getConfig()->reinit();Mage::app('admin')->cleanCache();
function check($value,$message) { if (!$value) throw new RuntimeException($message); }
$model=Mage::getModel('courses/tmsCourseware');check($model instanceof MMD_Courses_Model_TmsCourseware,'Model autoload failed.');
foreach (array('2026-02-30','2026-13-01','tomorrow','',array('2026-12-01')) as $bad) {
    try { $model::parameters(array('start_date'=>$bad));throw new RuntimeException('Invalid date accepted.'); } catch (InvalidArgumentException $e) {}
}
foreach (array(array('limit'=>101),array('cursor'=>-1),array('run_id'=>'1 OR 1=1')) as $bad) {
    try { $model::parameters(array_merge(array('start_date'=>'2098-12-01'),$bad));throw new RuntimeException('Invalid pagination accepted.'); } catch (InvalidArgumentException $e) {}
}
$pid=(int)$w->fetchOne("SELECT entity_id FROM catalog_product_entity WHERE sku='C926'");
if (!$pid) { $w->insert('catalog_product_entity',array('entity_type_id'=>4,'attribute_set_id'=>4,'type_id'=>'simple','sku'=>'C926','has_options'=>0,'required_options'=>0)); $pid=(int)$w->lastInsertId(); }
$nameId=(int)$w->fetchOne("SELECT attribute_id FROM eav_attribute WHERE entity_type_id=4 AND attribute_code='name'");
$w->insertOnDuplicate('catalog_product_entity_varchar',array('entity_type_id'=>4,'attribute_id'=>$nameId,'store_id'=>0,'entity_id'=>$pid,'value'=>'Native Pending fixture'),array('value'));
$w->insertOnDuplicate('catalog_product_website',array('product_id'=>$pid,'website_id'=>1),array('website_id'));
$oldIds=$w->fetchCol('SELECT run_id FROM course_runs WHERE course_start_date=?',array('2098-12-01'));
if($oldIds)$w->delete('course_run_enrolments',array('run_id IN (?)'=>$oldIds));
$w->delete('course_runs',array('course_start_date = ?'=>'2098-12-01'));
$ids=array();
for($i=0;$i<103;$i++) {
    $w->insert('course_runs',array('product_id'=>$pid,'course_sku'=>'stale-code','class_id'=>'C'.sprintf('%06d',980000+$i),
        'course_start_date'=>'2098-12-01','course_end_date'=>'2098-12-03','trainer_user_id'=>null,'trainer_option_id'=>null));
    $ids[]=(int)$w->lastInsertId();
}
$w->insert('course_run_enrolments',array('product_id'=>$pid,'run_id'=>$ids[0],
    'learner_name'=>'Native learner','learner_email'=>'Learner@Example.test'));
$first=$model->page(array('start_date'=>'2098-12-01','limit'=>100));
check(count($first['classes'])===100 && $first['next_cursor']===$ids[99],'Pagination skipped or truncated classes.');
$last=$model->page(array('start_date'=>'2098-12-01','limit'=>100,'cursor'=>$first['next_cursor']));
check(count($last['classes'])===3 && $last['next_cursor']===null,'Final page did not terminate.');
$row=$first['classes'][0];check($row['learners'][0]['email']==='learner@example.test','Native roster email not returned.');
check($row['course_code']!=='STALE-CODE' && $row['class_id']==='C980000','Course and class identities were confused.');
check($row['class_url']===null && $row['login_url']==='http://localhost:18091/learnerlogin','Unsupported native deep link returned.');
check(count($model->page(array('start_date'=>'2098-12-01','run_id'=>$ids[0]))['classes'])===1,'Exact-run refresh failed.');
check(count($model->page(array('start_date'=>'2098-12-02'))['classes'])===0,'Later class day selected.');
$before=(int)$w->fetchOne('SELECT COUNT(*) FROM course_run_enrolments');
$model->page(array('start_date'=>'2098-12-01'));check($before===(int)$w->fetchOne('SELECT COUNT(*) FROM course_run_enrolments'),'Feed mutated the roster.');
// Check the real Magento route and credential gate from a separate CLI process.
foreach(array(array('',401),array('wrong',401),array('isolated-courseware-key',200)) as $case) {
    $curl=curl_init('http://127.0.0.1:8080/courses/api_tms_courseware?start_date=2098-12-01');
    curl_setopt_array($curl,array(CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30,CURLOPT_HTTPHEADER=>array('Host: localhost:18091','X-API-Key: '.$case[0])));
    $raw=curl_exec($curl);$status=curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);
    check($status===$case[1],'HTTP credential/route check failed: '.$status.' '.substr($raw,0,150));
    if($status===200)check(json_decode($raw,true)['source']==='mms','HTTP feed response invalid.');
}
echo "PASS: native Pending classes, exact dates, 103-class pagination, roster emails, identities, read-only behaviour, real HTTP route and authentication.\n";
