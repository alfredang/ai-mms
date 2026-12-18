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
$db = Mage::getSingleton('core/resource')->getConnection('core_write');
if ($db->fetchOne('SELECT DATABASE()') !== 'mms_handover_test') throw new RuntimeException('Wrong database.');
foreach (array('1938-checkin-learner-phone.sql', '1960-attendance-signature.sql', '1963-checkin-hrdc-trainee-details.sql',
    '787-mmd-agent-api-audit.sql', '9999zzzzzzzzzz-calendar-run-sync.sql') as $schema) {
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
} finally {
    $db->rollBack();
}
