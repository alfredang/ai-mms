<?php
/** Run against the isolated MMS integration fixture. */
if (getenv('MMS_HANDOVER_ISOLATED_TEST') !== '1') throw new RuntimeException('Isolated fixture required.');
$root = dirname(__DIR__, 2);
$connection = simplexml_load_file($root . '/app/etc/local.xml')->global->resources->default_setup->connection;
if ((string)$connection->host !== 'mms-nonfunded-test-mysql' || (string)$connection->dbname !== 'mms_handover_test') {
    throw new RuntimeException('Wrong fixture database.');
}
require $root . '/app/Mage.php';
Mage::app('admin');
Mage::getSingleton('admin/session');
$db = Mage::getSingleton('core/resource')->getConnection('core_write');
if ($db->fetchOne('SELECT DATABASE()') !== 'mms_handover_test') throw new RuntimeException('Wrong database.');
foreach (array('1938-checkin-learner-phone.sql', '1960-attendance-signature.sql', '1963-checkin-hrdc-trainee-details.sql',
    '787-mmd-agent-api-audit.sql', '9999zzzzzzzzzz-calendar-run-sync.sql', '2014-class-gcal-day-events.sql',
    '2056-admin-rescheduled-days.sql') as $schema) {
    $db->multiQuery(file_get_contents($root . '/migrations/' . $schema));
}
require $root . '/app/code/local/MMD/AgentApi/controllers/Api/ClassesController.php';

function checkSessionMove($condition, $message)
{
    if (!$condition) throw new RuntimeException($message);
}

function rejectSessionMove($expected, callable $action)
{
    try {
        $action();
    } catch (MMD_AgentApi_Model_Exception $error) {
        checkSessionMove($error->getErrorCode() === $expected, 'Expected ' . $expected . ', got ' . $error->getErrorCode());
        return;
    }
    throw new RuntimeException('Expected refusal ' . $expected);
}

$db->beginTransaction();
try {
    $sku = 'C' . random_int(800000000, 899999999);
    $email = strtolower($sku) . '@example.com';
    $db->insert('catalog_product_entity', array('entity_type_id' => 4, 'attribute_set_id' => 4, 'type_id' => 'simple', 'sku' => $sku));
    $product = (int)$db->lastInsertId();
    $db->insert('catalog_product_website', array('product_id' => $product, 'website_id' => 1));
    $classId = MMD_RoleManager_Helper_Data::nextClassId($db, 'course_runs', MMD_RoleManager_Helper_Data::CLASS_ID_PREFIX);
    $db->insert('course_runs', array('product_id' => $product, 'class_id' => $classId, 'course_sku' => $sku,
        'course_start_date' => '2098-12-12', 'course_end_date' => '2098-12-13', 'course_start_time' => '09:30:00',
        'course_end_time' => '17:30:00', 'trainer_option_id' => 1, 'num_sessions' => 2, 'gcal_event_id' => 'fixture-series'));
    $run = (int)$db->lastInsertId();
    $sessions = array(
        array('key' => 'sdayone1', 'date' => '2098-12-12', 'start_time' => '09:30', 'end_time' => '17:30', 'source_id' => 'fixture-day-1'),
        array('key' => 'sdaytwo2', 'date' => '2098-12-13', 'start_time' => '09:30', 'end_time' => '17:30', 'source_id' => 'fixture-day-2'),
    );
    $db->insert('mmd_calendar_run_link', array('run_id' => $run, 'calendar_id' => 'fixture', 'class_key' => $sku,
        'identity_hash' => hash('sha256', $sku), 'sessions_json' => json_encode($sessions), 'state' => 'ready',
        'warnings_json' => '[]', 'synced_at' => '2098-12-12 01:00:00'));
    $db->insert('course_run_enrolments', array('run_id' => $run, 'product_id' => $product, 'learner_email' => $email));
    $dayOne = array('run_id' => $run, 'learner_email' => $email, 'session_key' => $sessions[0]['key'], 'is_present' => 1);
    $db->insert('mmd_course_run_attendance', $dayOne);
    $signature = array('run_id' => $run, 'signer_email' => $email, 'session_key' => $sessions[0]['key'],
        'signer_role' => 'learner', 'image_png' => 'fixture-signature');
    $db->insert('mmd_attendance_signature', $signature);

    $model = Mage::getModel('mmd_agentapi/schedule');
    checkSessionMove($model instanceof MMD_AgentApi_Model_Schedule, 'Schedule alias did not instantiate.');
    $op = 'move_session_day';
    $body = array('class_id' => $classId, 'course_sku' => $sku, 'from_date' => '2098-12-13', 'to_date' => '2098-12-19');
    $apiKey = bin2hex(random_bytes(16));
    Mage::app()->getStore()->setConfig(MMD_AgentApi_Helper_Data::CONFIG_PATH_API_KEY, $apiKey);
    $call = function (array $fields, $key) use ($op, $body) {
        $request = new class extends Mage_Core_Controller_Request_Http {
            public $payload;
            public $apiKey;
            public function getRawBody() { return $this->payload; }
            public function isPost() { return true; }
            public function getHeader($header) { return $header === 'X-API-Key' ? $this->apiKey : parent::getHeader($header); }
        };
        $request->payload = json_encode($fields + $body + array('op' => $op, 'actor' => array('id' => 'fixture', 'name' => 'Synthetic operator')));
        $request->apiKey = $key;
        $response = new Mage_Core_Controller_Response_Http();
        (new MMD_AgentApi_Api_ClassesController($request, $response))->indexAction();
        return json_decode($response->getBody(), true);
    };
    rejectSessionMove('not_found', function () use ($model, $op, $body) {
        $model->preview($op, array_replace($body, array('course_sku' => 'C9999999')));
    });
    rejectSessionMove('session_date_conflict', function () use ($model, $op, $body) {
        $model->preview($op, array_replace($body, array('from_date' => '2098-12-12')));
    });
    checkSessionMove(($call(array('dry_run' => true), 'wrong')['error'] ?? '') === 'unauthorized', 'Class route accepted an unauthorised preview.');
    $preview = $call(array('dry_run' => true), $apiKey);
    checkSessionMove($preview['diff'] === array(array('field' => 'session_date', 'from' => '2098-12-13', 'to' => '2098-12-19')), 'Unexpected preview.');
    checkSessionMove($db->fetchOne('SELECT course_end_date FROM course_runs WHERE run_id=?', array($run)) === '2098-12-13', 'Preview wrote a date.');
    $updated = $sessions;
    $updated[1]['start_time'] = '10:00';
    $db->update('mmd_calendar_run_link', array('sessions_json' => json_encode($updated)), array('run_id = ?' => $run));
    checkSessionMove(($call(array('dry_run' => false, 'change_token' => $preview['change_token']), $apiKey)['error'] ?? '') === 'stale_preview',
        'Class route accepted a preview after a session changed.');
    $db->update('mmd_calendar_run_link', array('sessions_json' => json_encode($sessions)), array('run_id = ?' => $run));
    $db->insert('mmd_attendance_signature', array_replace($signature, array('session_key' => $sessions[1]['key'])));
    rejectSessionMove('session_attendance_exists', function () use ($model, $op, $body) {
        $model->preview($op, $body);
    });
    $db->delete('mmd_attendance_signature', array('run_id = ?' => $run, 'session_key = ?' => $sessions[1]['key']));
    checkSessionMove(($call(array('dry_run' => false), $apiKey)['error'] ?? '') === 'change_token_required', 'Class route accepted a write without preview.');
    $applied = $call(array('dry_run' => false, 'change_token' => $preview['change_token']), $apiKey);
    checkSessionMove(!empty($applied['applied']) && !empty($applied['audit_id']), 'Class route did not apply and audit the approved preview.');

    $link = Mage::getModel('mmd_rolemanager/calendarRunSync')->link($run);
    $sessions[1]['date'] = '2098-12-19';
    checkSessionMove(json_decode($link['sessions_json'], true) === $sessions && $link['state'] === 'needs_review'
        && $link['synced_at'] === '2098-12-12 01:00:00', 'Saved sessions or Google readback metadata changed unexpectedly.');
    $calendar = Mage::getModel('mmd_rolemanager/classCalendar')->build('admin', '2098-12-12', '2098-12-19', null);
    $events = array_values(array_filter($calendar['events'], function ($event) use ($run) { return $event['extendedProps']['run'] === $run; }));
    checkSessionMove(array_column($events, 'start') === array('2098-12-12T09:30', '2098-12-19T09:30')
        && array_column($events, 'end') === array('2098-12-12T17:30', '2098-12-19T17:30'), 'Admin Calendar dates or hours are wrong.');
    $runRow = $db->fetchRow('SELECT * FROM course_runs WHERE run_id=?', array($run));
    $attendance = Mage::helper('mmd_attendance')->sessionsForRun($runRow);
    checkSessionMove(array_column($attendance, 'key') === array_column($sessions, 'key') && array_column($attendance, 'date') === array_column($sessions, 'date'), 'Attendance session keys or dates are wrong.');
    checkSessionMove($runRow['course_end_date'] === '2098-12-19' && $runRow['gcal_event_id'] === 'fixture-series'
        && (int)$db->fetchOne('SELECT is_present FROM mmd_course_run_attendance WHERE run_id=? AND session_key=?', array($run, $dayOne['session_key'])) === 1
        && $db->fetchOne('SELECT image_png FROM mmd_attendance_signature WHERE run_id=? AND session_key=?', array($run, $signature['session_key'])) === $signature['image_png'],
        'Run identity, Day 1 attendance, or Day 1 signature changed.');
    echo "PASS explicit Day 2 move, write-free preview, attendance protection, session identifiers and Admin Calendar readback.\n";

    $admin = Mage::getModel('mmd_rolemanager/rescheduleDay');
    $details = Mage::getModel('mmd_rolemanager/classDetails');
    $load = function () use ($details, $run) { return $details->loadDetails($run); };
    $day1 = array('from_date' => '2098-12-12', 'to_date' => '2098-12-11');
    rejectSessionMove('session_attendance_exists', function () use ($admin, $load, $day1) {
        $admin->plan($load(), $day1);
    });
    $day2 = array('from_date' => '2098-12-19', 'to_date' => '2098-12-21');
    $db->insert('mmd_class_gcal_day', array('run_id' => $run, 'event_date' => $day2['from_date'], 'event_id' => 'second'));
    $local = $admin->plan($load(), $day2);
    checkSessionMove(!$local['sync'] && !$local['learners'] && !$local['trainers'], 'Manual options must default off.');
    $online = $admin->plan($load(), $day2 + array('sync' => 1, 'learners' => 1));
    checkSessionMove($online['learners'] === array($email) && count($online['events']) === 2, 'Wrong recipient or linked events.');
    $db->update('course_runs', array('course_start_time' => '10:00:00'), array('run_id = ?' => $run));
    try {
        $admin->saveDay($local);
        throw new RuntimeException('Accepted stale confirmation.');
    } catch (Mage_Core_Exception $e) {
        checkSessionMove(strpos($e->getMessage(), 'class changed') !== false, 'Unexpected stale error.');
    }
    $db->update('course_runs', array('course_start_time' => '09:30:00'), array('run_id = ?' => $run));
    checkSessionMove($admin->saveDay($local) === array(), 'Failed local day change.');
    checkSessionMove($load()['sessions'][1]['date'] === $day2['to_date'] &&
        $db->fetchOne('SELECT event_date FROM mmd_class_gcal_day WHERE run_id=?', array($run)) === $day2['to_date'],
        'Stale event mapping or session date.');
    $fake = new class extends MMD_RoleManager_Model_RescheduleCalendar {
        public $writes = array();
        public $sku;
        protected function _ready() { $this->_calendarId = 'fixture'; $this->_tz = 'Asia/Singapore'; return true; }
        protected function _api($method, $path, array $body = null, $etag = null) {
            if ($method === 'GET') return array('id' => basename($path), 'etag' => 'version', 'description' => 'Course Code: '.$this->sku,
                'start' => array('dateTime' => '2098-12-19T01:30:00Z'), 'end' => array('dateTime' => '2098-12-19T09:30:00Z'));
            checkSessionMove($method === 'PATCH' && strpos($path, 'sendUpdates=none') !== false && $etag === 'version'
                && array_keys($body) === array('start', 'end'), 'Unsafe Google event write.');
            $this->writes[] = $body;
            return $body;
        }
    };
    $fake->sku = $sku;
    $online['timezone'] = 'Asia/Singapore';
    $fake->moveEvents($online);
    checkSessionMove(count($fake->writes) === 2 && $fake->writes[0]['start']['dateTime'] === '2098-12-21T09:30:00+08:00',
        'Expected targeted Google updates at the same time.');
    $mail = new class extends MMD_RoleManager_Model_ClassLearnerMail {
        public $sent = array();
        public function isEnabled() { return true; }
        public function isProductionSite() { return true; }
        protected function _send($to, $subject, $html, array $cc, array $bcc) { $this->sent[] = array($to, $html, $cc, $bcc); }
    };
    $mail->sendDayChange($online, $email);
    checkSessionMove($mail->sent[0][0] === $email && strpos($mail->sent[0][1], '21 Dec 2098') !== false &&
        !$mail->sent[0][2] && !$mail->sent[0][3], 'Bad notification.');
    echo "PASS admin preview, stale confirmation, saved sessions, linked events and private mail.\n";

    // A manual move must not be reverted by the next read of the old Google dates.
    Mage::app()->getStore()->setConfig('mmd/gcal_import/website_id', '1');
    $reader = new class extends MMD_RoleManager_Model_CalendarRunSync {
        public function staleRead($row, $sessions) {
            $this->_tz = 'Asia/Singapore';
            $this->_calendarId = 'fixture';
            $events = array();
            foreach ($sessions as $s) {
                $events[$s['source_id']] = array('id' => $s['source_id'],
                    'start' => array('dateTime' => $s['date'].'T09:30:00+08:00'),
                    'end' => array('dateTime' => $s['date'].'T17:30:00+08:00'));
            }
            $id = (int)$row['run_id'];
            $this->applyGroup(array('id' => $id, 'events' => $events, 'code' => $row['course_sku'],
                'refs' => array_fill_keys(array_keys($events), true)), array($id => $row), true);
        }
    };
    try {
        $reader->staleRead($db->fetchRow('SELECT * FROM course_runs WHERE run_id=?', array($run)), $sessions);
        throw new RuntimeException('Old Calendar dates accepted.');
    } catch (RuntimeException $e) {
        checkSessionMove(strpos($e->getMessage(), 'rescheduled MMS days') !== false, $e->getMessage());
    }
    $nativeId = MMD_RoleManager_Helper_Data::nextClassId($db, 'course_runs', MMD_RoleManager_Helper_Data::CLASS_ID_PREFIX);
    $db->insert('course_runs', array('product_id' => $product, 'class_id' => $nativeId, 'course_sku' => $sku,
        'course_start_date' => '2099-01-05', 'course_end_date' => '2099-01-06', 'course_start_time' => '09:30:00',
        'course_end_time' => '17:30:00', 'num_sessions' => 2));
    $native = (int)$db->lastInsertId();
    $db->insert('course_run_enrolments', array('run_id' => $native, 'product_id' => $product, 'learner_email' => $email));
    $db->insert('catalog_product_option', array('product_id' => $product, 'type' => 'drop_down', 'is_require' => 1, 'sort_order' => 1));
    $option = (int)$db->lastInsertId();
    $db->insert('catalog_product_option_title', array('option_id' => $option, 'store_id' => 0, 'title' => 'Course Date'));
    $db->insert('catalog_product_option_type_value', array('option_id' => $option, 'sort_order' => 1));
    $value = (int)$db->lastInsertId();
    $db->insert('catalog_product_option_type_title', array('option_type_id' => $value, 'store_id' => 0, 'title' => '5/6 Jan 2099'));
    $first = array('from_date' => '2099-01-05', 'to_date' => '2099-01-04');
    $forTrainer = $details->loadDetails($native);
    $forTrainer['trainers'] = array(array('email' => 'trainer@example.com'));
    $trainerOnly = $admin->plan($forTrainer, $first + array('trainers' => 1));
    checkSessionMove($trainerOnly['trainers'] === array('trainer@example.com') && !$trainerOnly['learners'], 'Trainer-only notice selected learners.');
    $moveFirst = $admin->plan($details->loadDetails($native), $first);
    $admin->saveDay($moveFirst);
    $nativeRun = $details->loadDetails($native)['run'];
    $actual = Mage::helper('mmd_attendance')->classDaysForRun($nativeRun);
    checkSessionMove($actual === array('2099-01-04', '2099-01-06'), 'Native attendance invented an intervening day.');
    $cal = Mage::getModel('mmd_rolemanager/classCalendar')->build('admin', '2099-01-04', '2099-01-06', null);
    checkSessionMove(array_column(((array)$cal['classes'])[$native]['sessions'], 'date') === $actual, 'Admin Calendar differs.');
    $admin->saveDay($admin->plan($details->loadDetails($native), array('from_date' => '2099-01-06', 'to_date' => '2099-01-05')));
    checkSessionMove($admin->days($details->loadDetails($native)) === array('2099-01-04','2099-01-05'), 'Two successive moves failed.');
    checkSessionMove($db->fetchCol('SELECT tt.title FROM catalog_product_option_type_title tt JOIN catalog_product_option_type_value tv USING(option_type_id) WHERE tv.option_id=?',
        array($option)) === array('5/6 Jan 2099'), 'Storefront dropdown changed.');
    echo "PASS Calendar import guard, trainer-only option, Day 1 and Day 2, Admin Calendar, attendance, unchanged storefront.\n";
} finally {
    $db->rollBack();
}
