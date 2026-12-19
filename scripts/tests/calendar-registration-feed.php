<?php
/** Real SQL against an isolated minimal MySQL schema; Magento configuration is synthetic.
 * Run only in the dedicated internal test network. No storefront boot, mail or Google access.
 */
if (getenv('MMS_CALENDAR_ISOLATED_TEST')!=='1' || getenv('MMS_CALENDAR_TEST_HOST')!=='codex-mms-calendar-mysql-20261202') throw new RuntimeException('Isolated fixture required.');
require '/var/www/html/vendor/autoload.php';
set_include_path('/var/www/html/lib'.PATH_SEPARATOR.'/var/www/html/app/code/local'.PATH_SEPARATOR.'/var/www/html/app/code/core'.PATH_SEPARATOR.get_include_path());
spl_autoload_register(function($name){$file=str_replace('_','/',$name).'.php';foreach(explode(PATH_SEPARATOR,get_include_path()) as $root)if(is_file($root.'/'.$file)){require_once $root.'/'.$file;return;}});
$db=new Varien_Db_Adapter_Pdo_Mysql(array('host'=>getenv('MMS_CALENDAR_TEST_HOST'),'username'=>'root','password'=>'isolated-calendar-only','dbname'=>'calendar_fixture','charset'=>'utf8'));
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
    public static function helper($name){
        if ($name !== 'mmd_email/gmail') throw new RuntimeException('Unexpected helper: ' . $name);
        return new class { public function hasServiceAccount(){return false;} };
    }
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
$db->query('CREATE TABLE IF NOT EXISTS sales_flat_order(entity_id int PRIMARY KEY,increment_id varchar(50),store_id int,status varchar(50),state varchar(50),customer_email varchar(255),customer_firstname varchar(100),customer_lastname varchar(100),grand_total decimal(12,2),total_paid decimal(12,2),total_due decimal(12,2),total_refunded decimal(12,2),email_sent int,created_at datetime,updated_at datetime,KEY idx_updated_at (updated_at))');
$db->query('CREATE TABLE IF NOT EXISTS sales_flat_order_item(item_id int PRIMARY KEY,order_id int,product_id int,sku varchar(100),name varchar(255),qty_ordered decimal(12,2),qty_canceled decimal(12,2),product_options text,parent_item_id int NULL,created_at datetime,updated_at datetime,KEY idx_order (order_id))');
$db->query('CREATE TABLE IF NOT EXISTS sales_flat_order_address(entity_id int PRIMARY KEY,parent_id int,address_type varchar(30),firstname varchar(100),lastname varchar(100),telephone varchar(50),street text,city varchar(100),region varchar(100),postcode varchar(50),country_id varchar(3),company varchar(255))');
$db->query('CREATE TABLE IF NOT EXISTS sales_flat_order_payment(entity_id int PRIMARY KEY,parent_id int,method varchar(100),additional_information text)');
$db->query('CREATE TABLE IF NOT EXISTS course_runs(run_id int PRIMARY KEY,class_id varchar(50),product_id int,course_start_date date,course_end_date date,course_start_time time,course_end_time time,gcal_event_id varchar(100))');
$db->query('CREATE TABLE IF NOT EXISTS course_learner_excludes(product_id int,learner_email varchar(255))');
foreach(array('sales_flat_order_item','sales_flat_order_address','sales_flat_order','course_runs','course_learner_excludes') as $table)$db->query('DELETE FROM '.$table);
$db->insert('sales_flat_order',array('entity_id'=>1,'increment_id'=>'SG-FIXTURE-1','store_id'=>1,'status'=>'pending','state'=>'new','customer_email'=>'synthetic@example.test','customer_firstname'=>'Synthetic','customer_lastname'=>'Learner','grand_total'=>100,'total_paid'=>0,'total_due'=>100,'total_refunded'=>0,'email_sent'=>1,'created_at'=>'2026-12-01 00:00:00','updated_at'=>'2026-12-01 00:00:00'));
$options=array('options'=>array(array('label'=>'Course Date','value'=>'9 Dec 2026'),array('label'=>'Course Time','value'=>'10am - 4:30pm'),array('label'=>'Mode of Training','value'=>'Physical'),array('label'=>'Venue','value'=>'Fixture Room')));
// Only funded (TGS-) registrations ever leave for the LMS (user rule 2026-12-19); C-, P and K stay here.
foreach(array(1=>'TGS-2023099999',2=>'TGS-2023036653',3=>'C1097',4=>'P123',10=>'K456') as $id=>$sku)$db->insert('sales_flat_order_item',array('item_id'=>$id,'order_id'=>1,'product_id'=>100+$id,'sku'=>$sku,'name'=>$id===1?'Synthetic Funded Course A':($id===2?'Synthetic Funded Course':'Synthetic Course '.$id),'qty_ordered'=>1,'qty_canceled'=>0,'product_options'=>serialize($options),'parent_item_id'=>null,'created_at'=>'2026-12-01 00:00:00','updated_at'=>'2026-12-01 00:00:00'));
$db->insert('course_runs',array('run_id'=>11,'class_id'=>'C004124','product_id'=>101,'course_start_date'=>'2026-12-09','course_end_date'=>'2026-12-09','course_start_time'=>'10:00:00','course_end_time'=>'16:30:00','gcal_event_id'=>'existing-fixture-event'));
putenv('MMS_COUNTRY_CODE=SG');putenv('MMS_REGISTRATION_FEED_ENABLED=1');
$service=new MMD_Courses_Model_TmsRegistrationFeed();
try{$service->assertEnabled();throw new RuntimeException('Feed default enabled');}catch(MMD_Courses_Model_TmsRegistrationException $error){check($error->getCode()===503,'Default-off gate');}
Mage::$config['mmd/tms_registration/feed_enabled']='1';
$request=array('schemaVersion'=>1,'mode'=>'feed','purpose'=>'calendar','target'=>array('providerId'=>'fixture','siteKey'=>'sg','storeId'=>1,'countryCode'=>'SG'),'scan'=>'snapshot','limit'=>2);
$first=$service->page($request);check(array_column($first['receipts'],'courseCode')===array('TGS-2023099999','TGS-2023036653') && !$first['hasMore'],'Calendar feed carries funded registrations only');
check(!isset($first['receipts'][0]['nativeClass']),'No non-WSQ class identity leaves the storefront');
check($first['receipts'][0]['sessions'][0]['startAt']==='2026-12-09T10:00:00+08:00','Actual time retained');
check($first['receipts'][0]['sourceStatus']==='Received' && $first['receipts'][0]['paymentStatus']==='unpaid','Receipt is not payment/enrolment confirmation');
unset($request['purpose']);$request['limit']=100;
check(array_column($service->page($request)['receipts'],'courseCode')===array('TGS-2023099999','TGS-2023036653'),'Registration feed carries funded registrations only');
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
check((new MMD_RoleManager_Model_Cron_GoogleCalendarSync())->sync()===array('skipped: no service-account key (mmd_email/google/sa_key) or no calendar'),
    'Fixture must have no access to the Google Calendar writer');
check((int)$db->fetchOne('SELECT COUNT(*) FROM sales_flat_order')===1 && (int)$db->fetchOne('SELECT COUNT(*) FROM sales_flat_order_item')===5,'Feed created no sales records');
$db->update('sales_flat_order_item',array('qty_canceled'=>0),'item_id=1');
// The upcoming feed must filter by effective start date before applying its page limit.
$db->query('CREATE TABLE IF NOT EXISTS mmd_tms_registration_assignment (
    item_id int PRIMARY KEY, assignment_json text, provider_id varchar(100), site_key varchar(100),
    registration_id varchar(100), operational_class_id varchar(100), transfer_id varchar(100), native_run_id int,
    updated_at datetime
)');
$migration = file_get_contents($root.'/migrations/9999zzzzzzzzzzz-calendar-booking-date-index.sql');
foreach (explode(';', $migration) as $sql) if (trim($sql) !== '') $db->query($sql);
$db->query('DELETE FROM mmd_tms_calendar_booking_date');
$db->query('DELETE FROM mmd_tms_calendar_booking_index_progress');
$db->query('DELETE FROM mmd_tms_registration_assignment');
foreach (array(5=>'24 Jan 2015', 6=>'2026-12-09 to 2026-12-12', 7=>'10 Dec 2026',
    8=>'24 Jan 2015', 9=>'11 Dec 2026') as $id => $date) {
    $dated = $options;
    $dated['options'][0]['value'] = $date;
    $db->insert('sales_flat_order_item', array('item_id'=>$id, 'order_id'=>1, 'product_id'=>200+$id,
        'sku'=>'TGS-2023036653', 'name'=>'Synthetic Upcoming Course', 'qty_ordered'=>1, 'qty_canceled'=>0,
        'product_options'=>serialize($dated), 'parent_item_id'=>null, 'created_at'=>'2026-12-01 00:00:00',
        'updated_at'=>'2026-12-01 00:00:00'));
}
foreach (array(8=>'2026-12-11', 9=>'2026-12-08') as $id => $assignedDate) {
    $db->insert('mmd_tms_registration_assignment', array('item_id'=>$id, 'provider_id'=>'fixture',
        'site_key'=>'sg', 'assignment_json'=>json_encode(array('startDate'=>$assignedDate, 'endDate'=>$assignedDate)),
        'updated_at'=>'2026-12-02 00:00:00'));
}
$upcoming = array_replace($calendarRequest, array('scan'=>'upcoming', 'classStartFrom'=>'2026-12-10', 'limit'=>1));
try {
    $service->page($upcoming);
    throw new RuntimeException('Unready index returned an incomplete upcoming page');
} catch (MMD_Courses_Model_TmsRegistrationException $error) {
    check($error->getCode() === 503, 'Unready index preserves the catch-up cursor');
}
$wrongPurpose = $upcoming;
unset($wrongPurpose['purpose']);
try {
    $service->page($wrongPurpose);
    throw new RuntimeException('Upcoming feed accepted a non-Calendar purpose');
} catch (MMD_Courses_Model_TmsRegistrationException $error) {
    check($error->getCode() === 422, 'Upcoming mode is scoped to Calendar');
}
$service->refreshCalendarBookingIndex();
$service->refreshCalendarBookingIndex();
$page1 = $service->page($upcoming);
check(array_column($page1['receipts'], 'orderItemId') === array(7) && $page1['hasMore'],
    'Today qualifies and expired or already-started bookings are filtered before LIMIT');
check($page1['classStartFrom'] === '2026-12-10', 'Upcoming page echoes its start-date boundary');
$nextPage = $upcoming + array('after'=>$page1['next'], 'through'=>$page1['through'], 'throughItemId'=>$page1['throughItemId']);
$page2 = $service->page($nextPage);
check(array_column($page2['receipts'], 'orderItemId') === array(8) && !$page2['hasMore'],
    'Old booking transferred into the future qualifies and a transfer into the past is excluded');
$updatedOptions = $options;
$updatedOptions['options'][0]['value'] = '12 Dec 2026';
$editTime = gmdate('Y-m-d H:i:s', time() - 10);
$db->update('sales_flat_order_item', array('product_options'=>serialize($updatedOptions), 'updated_at'=>$editTime), 'item_id=6');
$db->update('mmd_tms_registration_assignment', array('assignment_json'=>'{"startDate":"2026-12-08"}', 'updated_at'=>$editTime), 'item_id=8');
$ud = array_replace($upcoming, array('limit'=>100));
check(array_column($service->page($ud)['receipts'], 'orderItemId') === array(7),
    'Stale index entries cannot be used after the order or current assignment changes');
// Rewind only the isolated fixture clock, to represent updates after the last refresh.
$db->update('mmd_tms_calendar_booking_index_progress', array('changes_after_at'=>gmdate('Y-m-d H:i:s', time()-60), 'changes_after_item_id'=>0));
$service->refreshCalendarBookingIndex();
check(array_column($service->page($ud)['receipts'], 'orderItemId') === array(6,7),
    'Incremental index refresh honors amended booking dates and transfers');
$regularPage = $service->page($ud);
$placementPage = $service->page($ud + array('includePlacementDates'=>true));
check(!array_key_exists('placedAtByItem', $regularPage) && json_encode($regularPage['receipts']) === json_encode($placementPage['receipts']),
    'Placement dates are opt-in and preserve normal receipt hashes');
check((array)$placementPage['placedAtByItem'] === array(6=>'2026-12-01 00:00:00',7=>'2026-12-01 00:00:00')
    && $placementPage['receipts'][0]['modifiedAt'] === $editTime,
    'An edited registration retains its original placement timestamp');
$db->query('DELETE FROM mmd_tms_registration_assignment');
$db->query('DELETE FROM sales_flat_order_item WHERE item_id >= 5');
$db->query('DELETE FROM mmd_tms_calendar_booking_date WHERE item_id >= 5');
echo 'PASS: '.$checks." isolated MySQL/feed/controller checks; no Google or mail access\n";
