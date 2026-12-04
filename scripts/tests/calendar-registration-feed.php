<?php
/** Real SQL against an isolated minimal MySQL schema; Magento configuration is synthetic.
 * Run only in the dedicated internal test network. No storefront boot, mail or Google access.
 */
if (getenv('MMS_CALENDAR_ISOLATED_TEST')!=='1' || getenv('MMS_CALENDAR_TEST_HOST')!=='codex-mms-calendar-mysql-20261202') throw new RuntimeException('Isolated fixture required.');
require '/var/www/html/vendor/autoload.php';
set_include_path('/var/www/html/lib'.PATH_SEPARATOR.get_include_path());
spl_autoload_register(function($name){$file=str_replace('_','/',$name).'.php';foreach(explode(PATH_SEPARATOR,get_include_path()) as $root)if(is_file($root.'/'.$file)){require_once $root.'/'.$file;return;}});
class CalendarFixtureAdapter extends Zend_Db_Adapter_Pdo_Mysql {
    public function isTableExists($name) {return (bool)$this->fetchOne('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',array($name));}
}
$db=new CalendarFixtureAdapter(array('host'=>getenv('MMS_CALENDAR_TEST_HOST'),'username'=>'root','password'=>'isolated-calendar-only','dbname'=>'calendar_fixture','charset'=>'utf8'));
if ($db->fetchOne('SELECT DATABASE()')!=='calendar_fixture')throw new RuntimeException('Wrong fixture database.');
class CalendarFixtureResource {
    public function getConnection($name){global $db;return $db;}
    public function getTableName($name){return array('sales/order'=>'sales_flat_order','sales/order_item'=>'sales_flat_order_item','sales/order_address'=>'sales_flat_order_address')[$name]??$name;}
}
class CalendarFixtureStore {public function getId(){return 1;}public function getIsActive(){return true;}}
class CalendarFixtureApp {public function getStore($id){return new CalendarFixtureStore();}}
class Mage {
    public static $config=array('mmd/tms_registration/feed_enabled'=>'0','mmd/tms_registration/feed_api_key'=>'fixture-key','mmd/tms_registration/provider_id'=>'fixture','mmd/tms_registration/site_key'=>'sg','mmd/tms_registration/store_id'=>'1');
    public static function getStoreConfig($key,$scope=null){return self::$config[$key]??'';}
    public static function getStoreConfigFlag($key,$scope=null){return (bool)(int)self::getStoreConfig($key,$scope);}
    public static function getSingleton($name){return new CalendarFixtureResource();}
    public static function app(){return new CalendarFixtureApp();}
    public static function getModel($name){return $name==='courses/tmsRegistrationFeed'?new MMD_Courses_Model_TmsRegistrationFeed():new MMD_RoleManager_Model_CourseRunEnrolmentService();}
    public static function log(){ }
}
class Mage_Core_Controller_Front_Action {
    public $request;public $response;
    public function getRequest(){return $this->request;}
    public function getResponse(){return $this->response;}
}
class CalendarFixtureRequest {
    public $post=true;public $key='fixture-key';public $body;
    public function isPost(){return $this->post;}
    public function getHeader($name){return $this->key;}
    public function getRawBody(){return $this->body;}
}
class CalendarFixtureResponse {
    public $status;public $body;
    public function setHttpResponseCode($code){$this->status=$code;return $this;}
    public function setHeader($name,$value,$replace=null){return $this;}
    public function setBody($body){$this->body=$body;return $this;}
}
$root=dirname(__DIR__,2);
$files=array('app/code/local/MMD/Courses/Model/TmsRegistrationFeed.php','app/code/local/MMD/Courses/Model/TmsRegistrationContract.php',
    'app/code/local/MMD/Courses/Model/TmsRegistrationException.php','app/code/local/MMD/RoleManager/Model/CourseRunEnrolmentService.php',
    'app/code/local/MMD/RoleManager/Model/Cron/GoogleCalendarSync.php','app/code/local/MMD/Courses/controllers/Api/Tms/Registration/FeedController.php');
foreach($files as $file){if(getenv('MMS_CALENDAR_HTTP_FIXTURE')!=='1'){passthru(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($root.'/'.$file),$status);if($status)exit($status);}require_once $root.'/'.$file;}
if(getenv('MMS_CALENDAR_HTTP_FIXTURE')==='1'){
    Mage::$config['mmd/tms_registration/feed_enabled']='1';putenv('MMS_COUNTRY_CODE=SG');putenv('MMS_REGISTRATION_FEED_ENABLED=1');return;
}
$checks=0;function check($condition,$label){global $checks;if(!$condition)throw new RuntimeException($label);$checks++;}
$db->query('CREATE TABLE IF NOT EXISTS sales_flat_order(entity_id int PRIMARY KEY,increment_id varchar(50),store_id int,status varchar(50),state varchar(50),customer_email varchar(255),customer_firstname varchar(100),customer_lastname varchar(100),grand_total decimal(12,2),total_paid decimal(12,2),total_due decimal(12,2),total_refunded decimal(12,2),email_sent int,created_at datetime,updated_at datetime)');
$db->query('CREATE TABLE IF NOT EXISTS sales_flat_order_item(item_id int PRIMARY KEY,order_id int,product_id int,sku varchar(100),name varchar(255),qty_ordered decimal(12,2),qty_canceled decimal(12,2),product_options text,parent_item_id int NULL,created_at datetime,updated_at datetime)');
$db->query('CREATE TABLE IF NOT EXISTS sales_flat_order_address(entity_id int PRIMARY KEY,parent_id int,address_type varchar(30),firstname varchar(100),lastname varchar(100),telephone varchar(50),street text,city varchar(100),region varchar(100),postcode varchar(50),country_id varchar(3))');
$db->query('CREATE TABLE IF NOT EXISTS course_runs(run_id int PRIMARY KEY,class_id varchar(50),product_id int,course_start_date date,course_end_date date,course_start_time time,course_end_time time,gcal_event_id varchar(100))');
$db->query('CREATE TABLE IF NOT EXISTS course_learner_excludes(product_id int,learner_email varchar(255))');
foreach(array('sales_flat_order_item','sales_flat_order_address','sales_flat_order','course_runs','course_learner_excludes') as $table)$db->query('DELETE FROM '.$table);
$db->insert('sales_flat_order',array('entity_id'=>1,'increment_id'=>'SG-FIXTURE-1','store_id'=>1,'status'=>'pending','state'=>'new','customer_email'=>'synthetic@example.test','customer_firstname'=>'Synthetic','customer_lastname'=>'Learner','grand_total'=>100,'total_paid'=>0,'total_due'=>100,'total_refunded'=>0,'email_sent'=>1,'created_at'=>'2026-12-01 00:00:00','updated_at'=>'2026-12-01 00:00:00'));
$options=array('options'=>array(array('label'=>'Course Date','value'=>'9 Dec 2026'),array('label'=>'Course Time','value'=>'10am - 4:30pm'),array('label'=>'Mode of Training','value'=>'Physical'),array('label'=>'Venue','value'=>'Fixture Room')));
foreach(array(1=>'C1097',2=>'TGS-2023036653',3=>'P123',4=>'K456') as $id=>$sku)$db->insert('sales_flat_order_item',array('item_id'=>$id,'order_id'=>1,'product_id'=>100+$id,'sku'=>$sku,'name'=>$id===1?'Power Query':($id===2?'Synthetic Funded Course':'Synthetic Course '.$id),'qty_ordered'=>1,'qty_canceled'=>0,'product_options'=>serialize($options),'parent_item_id'=>null,'created_at'=>'2026-12-01 00:00:00','updated_at'=>'2026-12-01 00:00:00'));
$db->insert('course_runs',array('run_id'=>11,'class_id'=>'C004124','product_id'=>101,'course_start_date'=>'2026-12-09','course_end_date'=>'2026-12-09','course_start_time'=>'10:00:00','course_end_time'=>'16:30:00','gcal_event_id'=>'existing-fixture-event'));
putenv('MMS_COUNTRY_CODE=SG');putenv('MMS_REGISTRATION_FEED_ENABLED=1');
$service=new MMD_Courses_Model_TmsRegistrationFeed();
try{$service->assertEnabled();throw new RuntimeException('Feed default enabled');}catch(MMD_Courses_Model_TmsRegistrationException $error){check($error->getCode()===503,'Default-off gate');}
Mage::$config['mmd/tms_registration/feed_enabled']='1';
$request=array('schemaVersion'=>1,'mode'=>'feed','purpose'=>'calendar','target'=>array('providerId'=>'fixture','siteKey'=>'sg','storeId'=>1,'countryCode'=>'SG'),'scan'=>'snapshot','limit'=>2);
$first=$service->page($request);check(count($first['receipts'])===2 && $first['hasMore'],'Bounded first page');
check($first['receipts'][0]['nativeClass']['classId']==='C004124','Native MMS identity');
check($first['receipts'][0]['nativeClass']['eventId']==='existing-fixture-event','Existing event reference');
check($first['receipts'][0]['sessions'][0]['startAt']==='2026-12-09T10:00:00+08:00','Actual time retained');
check($first['receipts'][0]['sourceStatus']==='Received' && $first['receipts'][0]['paymentStatus']==='unpaid','Receipt is not payment/enrolment confirmation');
$request['after']=$first['next'];$request['through']=$first['through'];$request['throughItemId']=$first['throughItemId'];
$last=$service->page($request);check(array_column($last['receipts'],'courseCode')===array('P123','K456') && !$last['hasMore'],'Unsupported old codes remain visible to Calendar review');
unset($request['purpose'],$request['after'],$request['through'],$request['throughItemId']);$request['limit']=100;
check(count($service->page($request)['receipts'])===2,'Existing TGS/C feed contract unchanged');
$wrong=$request;$wrong['target']['storeId']=2;
try{$service->page($wrong);throw new RuntimeException('Cross-store read allowed');}catch(MMD_Courses_Model_TmsRegistrationException $error){check($error->getCode()===403,'Store scope gate');}
$db->update('sales_flat_order_item',array('qty_ordered'=>3),'item_id=1');$group=$service->page($request)['receipts'][0];
check($group['person']['email']===null && in_array('individual_learner_identity_required',$group['issues'],true),'Group identity held');
$calendarRequest=$request;$calendarRequest['purpose']='calendar';$calendarGroup=$service->page($calendarRequest)['receipts'][0];
check($calendarGroup['person']['email']==='synthetic@example.test' && in_array('group_booking_address_used',$calendarGroup['issues'],true),'Calendar invites the supplied booking email for group quantities');
$db->update('sales_flat_order_item',array('qty_ordered'=>1,'qty_canceled'=>1),'item_id=1');
check($service->page($request)['receipts'][0]['sourceStatus']==='Cancelled','Explicit cancellation');
$controller=new MMD_Courses_Api_Tms_Registration_FeedController();$controller->request=new CalendarFixtureRequest();$controller->response=new CalendarFixtureResponse();$controller->request->body=json_encode($request);
$controller->request->key='wrong';$controller->indexAction();check($controller->response->status===401,'HTTP credential gate');
$controller->request->key='fixture-key';$controller->indexAction();check($controller->response->status===200 && json_decode($controller->response->body,true)['complete']===true,'Authenticated HTTP controller');
$controller->request->post=false;$controller->indexAction();check($controller->response->status===405,'HTTP method gate');
Mage::$config['mmd/gcal_sync/lms_owns_calendar']='1';
check((new MMD_RoleManager_Model_Cron_GoogleCalendarSync())->sync()===array('held: LMS ownership calendar ID is missing'),'Ownership requires explicit Calendar scope');
Mage::$config['mmd/gcal_sync/lms_owned_calendar_id']='fixture-calendar';Mage::$config['mmd_email/google/user']='fixture-calendar';
check((new MMD_RoleManager_Model_Cron_GoogleCalendarSync())->sync()===array('skipped: Singapore Calendar is managed by LMS'),'Manual and cron writer ownership fence');
check((int)$db->fetchOne('SELECT COUNT(*) FROM sales_flat_order')===1 && (int)$db->fetchOne('SELECT COUNT(*) FROM sales_flat_order_item')===4,'Feed created no sales records');
$db->update('sales_flat_order_item',array('qty_canceled'=>0),'item_id=1');
echo 'PASS: '.$checks." isolated MySQL/feed/controller checks; no Google or mail access\n";
