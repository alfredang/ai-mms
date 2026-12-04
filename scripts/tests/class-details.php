<?php
/** Synthetic read-only class-details acceptance. Only the isolated handover DB. */
if (getenv('MMS_HANDOVER_ISOLATED_TEST') !== '1') throw new RuntimeException('Isolated fixture required.');
$root = dirname(__DIR__, 2);
$xml = simplexml_load_file($root . '/app/etc/local.xml');
$connection = $xml->global->resources->default_setup->connection;
if ((string) $connection->host !== 'mms-nonfunded-test-mysql' || (string) $connection->dbname !== 'mms_handover_test') {
    throw new RuntimeException('Isolated database identity required.');
}
require $root . '/app/Mage.php';
Mage::app('admin');
Mage::getDesign()->setArea('adminhtml')->setPackageName('default')->setTheme('default');
$w = Mage::getSingleton('core/resource')->getConnection('core_write');
$checks = 0;
function detailsCheck($ok, $message) {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    $checks++;
}
// This fixture has no internet route. Keep all login/asset destinations internal.
foreach (array('web/unsecure/base_url' => 'http://mms-nonfunded-test-api:8080/',
    'web/secure/base_url' => 'http://mms-nonfunded-test-api:8080/', 'web/unsecure/base_skin_url' => '{{unsecure_base_url}}skin/',
    'web/secure/base_skin_url' => '{{secure_base_url}}skin/', 'web/unsecure/base_js_url' => '{{unsecure_base_url}}js/',
    'web/secure/base_js_url' => '{{secure_base_url}}js/', 'web/secure/use_in_adminhtml' => '0',
    'web/cookie/cookie_domain' => '', 'web/cookie/cookie_path' => '/', 'admin/security/use_form_key' => '0',
    'dev/css/merge_css_files' => '0', 'dev/js/merge_files' => '0', 'dev/log/active' => '1',
    'mmd/tms_handover/provider_id' => 'class-details-fixture', 'mmd_company/google/calendar_url' => 'https://calendar.google.com/calendar/embed?src=fixture%40example.com') as $key => $value) {
    Mage::getConfig()->saveConfig($key, $value);
    Mage::app()->getStore(0)->setConfig($key, $value);
    Mage::app()->getStore(1)->setConfig($key, $value);
}
Mage::app()->cleanCache();
$suffix = bin2hex(random_bytes(4));
$sku = 'C-DETAILS-' . $suffix;
$now = gmdate('Y-m-d H:i:s');
$w->insert('catalog_product_entity', array('entity_type_id' => 4, 'attribute_set_id' => 4, 'type_id' => 'virtual',
    'sku' => $sku, 'created_at' => $now, 'updated_at' => $now));
$productId = (int) $w->lastInsertId();
$nameId = (int) $w->fetchOne("SELECT attribute_id FROM eav_attribute WHERE entity_type_id=4 AND attribute_code='name'");
$w->insert('catalog_product_entity_varchar', array('entity_type_id' => 4, 'attribute_id' => $nameId, 'store_id' => 0,
    'entity_id' => $productId, 'value' => 'Class details <fixture> & course'));
$w->insert('catalog_product_website', array('product_id' => $productId, 'website_id' => 1));
$password = 'Isolated-Class-Details-2026!';
$users = array();
foreach (array('admin', 'training_provider', 'trainer') as $role) {
    $email = 'details-' . $role . '-' . $suffix . '@example.com';
    $user = Mage::getModel('admin/user')->setUsername($email)->setEmail($email)->setFirstname('Details')->setLastname($role)
        ->setPassword($password)->setIsActive(1)->setMmdForcePasswordChange(0)->save();
    $w->insertOnDuplicate('mmd_user_role_map', array('user_id' => $user->getId(), 'role_code' => $role, 'is_primary' => 1), array('is_primary'));
    Mage::helper('mmd_rolemanager')->applyRoleAcl($user->getId(), $role);
    $users[$role] = $email;
    if ($role === 'trainer') $trainerId = (int) $user->getId();
}
$runs = array();
foreach (array('physical', 'virtual', 'empty') as $i => $kind) {
    $data = array('class_id' => 'D' . $suffix . $i, 'product_id' => $productId, 'course_sku' => $sku,
        'course_start_date' => '2028-03-' . (11 + $i), 'course_end_date' => '2028-03-' . (11 + $i),
        'course_start_time' => '09:30:00', 'course_end_time' => '17:30:00', 'mode_of_training' => $kind === 'physical' ? 1 : 2,
        'virtual_link' => $kind === 'empty' ? null : 'https://meet.google.com/' . ($kind === 'physical' ? 'aaa-bbbb-ccc' : 'ddd-eeee-fff'),
        'gcal_event_id' => $kind === 'empty' ? null : 'fixture-' . $kind . '-' . $suffix,
        'trainer_user_id' => $kind === 'empty' ? null : $trainerId, 'room' => 'Room <A> & B', 'num_sessions' => 1);
    $w->insert('course_runs', $data);
    $runs[$kind] = (int) $w->lastInsertId();
}
$w->insert('course_run_enrolments', array('product_id' => $productId, 'run_id' => $runs['physical'],
    'learner_email' => 'one-' . $suffix . '@example.com', 'learner_name' => 'Learner <one>'));
$w->insert('course_run_enrolments', array('product_id' => $productId, 'run_id' => $runs['virtual'],
    'learner_email' => 'two-' . $suffix . '@example.com', 'learner_name' => 'Learner two'));
$w->insert('course_courseware', array('product_id' => $productId, 'google_meet_url' => 'https://meet.google.com/xxx-yyyy-zzz',
    'learner_guide_url' => 'https://example.com/guide?one=1&two=2'));
$w->insert('course_run_trainer_invitations', array('run_id' => $runs['physical'], 'trainer_name' => 'Details trainer',
    'trainer_email' => $users['trainer'], 'token' => bin2hex(random_bytes(32)), 'status' => 'accepted', 'sent_at' => $now));
$sessions = array(array('date' => '2028-03-12', 'start_time' => '09:30', 'end_time' => '17:30', 'mode' => 2,
    'venue' => 'Imported <venue>', 'virtual_link' => 'https://meet.google.com/ddd-eeee-fff'));
$w->insert('mmd_tms_run_link', array('provider_id' => 'class-details-fixture', 'source_run_key' => 'details:' . $suffix,
    'run_id' => $runs['virtual'], 'course_code' => $sku, 'revision' => 1, 'snapshot_hash' => hash('sha256', $suffix),
    'active' => 1, 'sessions_json' => json_encode($sessions), 'feedback_url' => '', 'synced_at' => $now));
$linkId = (int) $w->lastInsertId();
$w->insert('mmd_tms_event_link', array('link_id' => $linkId, 'calendar_id' => 'fixture@example.com',
    'event_id' => 'fixture-virtual-' . $suffix, 'identity_hash' => hash('sha256', 'event-' . $suffix)));
$model = Mage::getModel('mmd_rolemanager/classDetails');
$before = array();
foreach (array('course_runs', 'course_run_enrolments', 'course_run_trainer_invitations', 'mmd_tms_run_link', 'mmd_tms_event_link') as $table) {
    $before[$table] = $w->fetchAll('SELECT * FROM ' . $table);
}
$physical = $model->loadDetails($runs['physical']);
$virtual = $model->loadDetails($runs['virtual']);
$empty = $model->loadDetails($runs['empty']);
detailsCheck($physical && $physical['run']['course_title'] === 'Class details <fixture> & course', 'Raw course title missing.');
detailsCheck($physical['run']['virtual_link'] !== $virtual['run']['virtual_link'], 'Two runs of one course share the wrong room.');
detailsCheck(count($physical['learners']) === 1 && $physical['learners'][0]['learner_name'] === 'Learner <one>', 'Roster leaked across classes.');
detailsCheck(count($virtual['sessions']) === 1 && $virtual['sessions'][0]['venue'] === 'Imported <venue>', 'Imported session detail missing.');
detailsCheck(count($virtual['calendar']) === 1, 'Calendar references duplicated or missing.');
detailsCheck(empty($empty['run']['virtual_link']), 'Empty class inherited the course-wide room.');
$block = Mage::app()->getLayout()->createBlock('mmd_rolemanager/adminhtml_classDetails')->setDetails($physical);
$html = $block->toHtml();
detailsCheck(strpos($html, 'aaa-bbbb-ccc') !== false, 'Physical class hides its recorded meeting.');
detailsCheck(strpos($html, 'xxx-yyyy-zzz') === false && strpos($html, 'ddd-eeee-fff') === false, 'Course/other-class room leaked.');
detailsCheck(strpos($html, 'Learner &lt;one&gt;') !== false && strpos($html, '<fixture>') === false, 'Stored HTML not escaped.');
detailsCheck(strpos($html, 'Open in Google Calendar') !== false && strpos($html, 'Recorded Invitations') !== false, 'Recorded references not rendered.');
detailsCheck($block->safeUrl('javascript:alert(1)') === '', 'Unsafe link rendered.');
$w->update('mmd_tms_run_link', array('provider_id' => 'another-provider'), array('link_id = ?' => $linkId));
detailsCheck($model->loadDetails($runs['virtual']) === null, 'Foreign provider was visible.');
$w->update('mmd_tms_run_link', array('provider_id' => 'class-details-fixture'), array('link_id = ?' => $linkId));
$w->update('catalog_product_website', array('website_id' => 2), array('product_id = ?' => $productId));
detailsCheck($model->loadDetails($runs['physical']) === null, 'Foreign website was visible.');
$w->update('catalog_product_website', array('website_id' => 1), array('product_id = ?' => $productId));
detailsCheck($model->loadDetails(2147483647) === null, 'Missing run did not return not-found.');
foreach ($before as $table => $rows) detailsCheck($w->fetchAll('SELECT * FROM ' . $table) === $rows, 'Inspection changed ' . $table);
echo 'PASS: ' . $checks . ' class-specific data, escaping, provider/site scope, block rendering and read-only checks' . PHP_EOL;
file_put_contents('/tmp/class-details-fixture.json', json_encode(array('runs' => $runs, 'users' => $users,
    'password' => $password, 'productId' => $productId, 'sku' => $sku)));
