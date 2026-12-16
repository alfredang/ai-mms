<?php
/** Real isolated MMS records, fake paginated Google responses; no Google or mail calls. */
if (getenv('MMS_HANDOVER_ISOLATED_TEST') !== '1') throw new RuntimeException('Isolated fixture required.');
$root = dirname(__DIR__, 2);
$xml = simplexml_load_file($root . '/app/etc/local.xml');
$connection = $xml->global->resources->default_setup->connection;
if ((string) $connection->host !== 'mms-nonfunded-test-mysql' || (string) $connection->dbname !== 'mms_handover_test') throw new RuntimeException('Isolated database required.');
require $root . '/app/Mage.php';
Mage::app('admin');
$write = Mage::getSingleton('core/resource')->getConnection('core_write');
$checks = 0;
function calendarCheck($ok, $message) { global $checks; if (!$ok) throw new RuntimeException($message); $checks++; }
class FixtureCalendarRefresh extends MMD_RoleManager_Model_Cron_GoogleCalendarRefresh
{
    public $pages = array();
    public $calls = array();
    public $onRead;
    public function inspect($pages, $dryRun = false, $runId = null) {
        $this->pages = $pages; $this->calls = array(); $this->_calendarId = 'fixture-calendar'; $this->_tz = 'Asia/Singapore';
        return $this->refreshClasses($dryRun, $runId);
    }
    protected function _api($method, $path, array $body = null, $etag = null) {
        if ($method !== 'GET' || $body !== null) throw new RuntimeException('Unexpected Calendar write.');
        $this->calls[] = $path;
        preg_match('#^/calendars/([^/]+)/events\?#', $path, $match);
        parse_str(parse_url($path, PHP_URL_QUERY), $query);
        $key = rawurldecode($match[1]) . '|' . ($query['pageToken'] ?? 'first');
        if ($this->onRead) ($this->onRead)();
        if (rawurldecode($match[1]) !== 'fixture-calendar' && !isset($this->pages[$key])) return array('items' => array());
        if (!isset($this->pages[$key])) throw new RuntimeException('Unexpected Calendar page.');
        return $this->pages[$key];
    }
}
$suffix = strtoupper(bin2hex(random_bytes(4)));
$courseCode = 'C' . hexdec($suffix);
$write->insert('catalog_product_entity', array('entity_type_id' => 4, 'attribute_set_id' => 4, 'type_id' => 'virtual',
    'sku' => 'C-REFRESH-' . $suffix, 'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')));
$productId = (int) $write->lastInsertId();
$ids = $events = array();
$before = array();
for ($i = 0; $i < 33; $i++) {
    $mode = ($i % 3) + 1;
    $start = date('Y-m-d', strtotime(($i % 2 ? '2020-04-03' : '2031-05-06') . ' +' . $i . ' days'));
    $row = array('product_id' => $productId, 'class_id' => 'R' . $suffix . $i, 'course_sku' => $courseCode,
        'course_start_date' => $start, 'course_end_date' => date('Y-m-d', strtotime($start . ' +1 day')),
        'course_start_time' => '09:00:00', 'course_end_time' => '17:00:00', 'mode_of_training' => $mode,
        'room' => 'Keep this room', 'venue_building' => 'Keep this venue', 'virtual_link' => $i % 2 ? 'https://meet.google.com/old-room-aaa' : null,
        'gcal_event_id' => $i < 30 ? 'event-' . $suffix . '-' . $i : null);
    $write->insert('course_runs', $row);
    $id = (int) $write->lastInsertId(); $ids[$i] = $id;
    $before[$id] = $write->fetchRow('SELECT * FROM course_runs WHERE run_id=?', array($id));
    $events[] = array('id' => 'event-' . $suffix . '-' . $i, 'summary' => 'Class ID: ' . $row['class_id'],
        'description' => 'Course Code: ' . $courseCode, 'start' => array('dateTime' => $row['course_start_date'] . 'T10:30:00+08:00'),
        'location' => 'Different Calendar venue', 'hangoutLink' => 'https://meet.google.com/aaa-bbbb-ccc');
}
$service = new FixtureCalendarRefresh();
$pages = array('fixture-calendar|first' => array('items' => array_slice($events, 0, 12), 'nextPageToken' => 'page2'),
    'fixture-calendar|page2' => array('items' => array_slice($events, 12)));
$service->inspect($pages, true);
calendarCheck($write->fetchRow('SELECT * FROM course_runs WHERE run_id=?', array($ids[1])) === $before[$ids[1]], 'Dry run wrote a record.');
$out = $service->inspect($pages);
calendarCheck(count($out) === 33 && count(array_filter($service->calls, function ($path) { return strpos($path, '/calendars/fixture-calendar/') === 0; })) === 2, 'The refresh retained a date, mode, link or 25-row limit, or missed pagination.');
foreach ($ids as $id) {
    $after = $write->fetchRow('SELECT * FROM course_runs WHERE run_id=?', array($id));
    calendarCheck($after['virtual_link'] === 'https://meet.google.com/aaa-bbbb-ccc', 'Meet not copied for a delivery mode or stale link.');
    foreach ($after as $key => $value) if (!in_array($key, array('virtual_link', 'gcal_event_id'), true)) {
        calendarCheck($value === $before[$id][$key], 'Calendar changed protected MMS information: ' . $key);
    }
}
calendarCheck(count($service->inspect($pages)) === 0, 'Replay should be unchanged.');
$write->update('course_runs', array('virtual_link' => 'keep-manual'), array('run_id = ?' => $ids[0]));
$single = $events[0]; $single['hangoutLink'] = ''; $single['description'] = 'https://meet.google.com/ddd-eeee-fff https://meet.google.com/ggg-hhhh-iii';
$service->inspect(array('fixture-calendar|first' => array('items' => array($single))), false, $ids[0]);
calendarCheck($write->fetchOne('SELECT virtual_link FROM course_runs WHERE run_id=?', array($ids[0])) === 'keep-manual', 'Ambiguous pasted links replaced the stored link.');
$single['conferenceData'] = array('entryPoints' => array(array('entryPointType' => 'video', 'uri' => 'https://meet.google.com/ddd-eeee-fff')));
$service->inspect(array('fixture-calendar|first' => array('items' => array($single))), false, $ids[0]);
calendarCheck($write->fetchOne('SELECT virtual_link FROM course_runs WHERE run_id=?', array($ids[0])) === 'https://meet.google.com/ddd-eeee-fff', 'Native conference video URI should win over old pasted links.');
$single['conferenceData']['createRequest']['status']['statusCode'] = 'pending';
$service->inspect(array('fixture-calendar|first' => array('items' => array($single))), false, $ids[0]);
calendarCheck($write->fetchOne('SELECT virtual_link FROM course_runs WHERE run_id=?', array($ids[0])) === 'https://meet.google.com/ddd-eeee-fff', 'Pending room cleared a usable link.');
$single = $events[0]; $single['summary'] = 'Class ID: NOT-THIS-CLASS';
$service->inspect(array('fixture-calendar|first' => array('items' => array($single))), false, $ids[0]);
calendarCheck($write->fetchOne('SELECT virtual_link FROM course_runs WHERE run_id=?', array($ids[0])) === 'https://meet.google.com/ddd-eeee-fff', 'Contradictory class identity was accepted.');
$single = $events[0]; $single['status'] = 'cancelled';
$service->inspect(array('fixture-calendar|first' => array('items' => array($single))), false, $ids[0]);
calendarCheck($write->fetchOne('SELECT virtual_link FROM course_runs WHERE run_id=?', array($ids[0])) === 'https://meet.google.com/ddd-eeee-fff', 'Cancelled event replaced a saved link.');
$service->onRead = function () use ($write, $ids) { $write->update('course_runs', array('virtual_link' => 'new-admin-edit'), array('run_id = ?' => $ids[0])); };
$service->inspect(array('fixture-calendar|first' => array('items' => array($events[0]))), false, $ids[0]);
$service->onRead = null;
calendarCheck($write->fetchOne('SELECT virtual_link FROM course_runs WHERE run_id=?', array($ids[0])) === 'new-admin-edit', 'Concurrent administrator edit was overwritten.');
$brokenPages = $pages; $brokenPages['fixture-calendar|page2']['nextPageToken'] = 'page2';
try { $service->inspect($brokenPages); throw new LogicException('Repeated Google page was accepted.'); }
catch (RuntimeException $e) { calendarCheck($e->getMessage() === 'Calendar pagination did not advance.', 'Unexpected pagination failure.'); }
calendarCheck($write->fetchOne('SELECT virtual_link FROM course_runs WHERE run_id=?', array($ids[0])) === 'new-admin-edit', 'Incomplete Google read partially wrote a record.');
$legacy = $events[31];
$legacy['summary'] = 'Course session';
$legacy['start']['dateTime'] = $before[$ids[31]]['course_start_date'] . 'T09:00:00+08:00';
$write->update('course_runs', array('gcal_event_id' => null, 'virtual_link' => null), array('run_id = ?' => $ids[31]));
$service->inspect(array('fixture-calendar|first' => array('items' => array($legacy))), false, $ids[31]);
calendarCheck($write->fetchOne('SELECT gcal_event_id FROM course_runs WHERE run_id=?', array($ids[31])) === $legacy['id'], 'Unique legacy course/day/time match was not linked.');
$write->update('course_runs', array('gcal_event_id' => $events[0]['id'], 'virtual_link' => 'hold-shared'), array('run_id = ?' => $ids[1]));
$service->inspect(array('fixture-calendar|first' => array('items' => array($events[0]))), false, $ids[0]);
calendarCheck($write->fetchOne('SELECT virtual_link FROM course_runs WHERE run_id=?', array($ids[0])) === 'new-admin-edit', 'An event bound to two classes was accepted in one-class mode.');
$provider = (string) Mage::getStoreConfig('mmd/tms_handover/provider_id');
$write->insert('mmd_tms_run_link', array('provider_id' => $provider ?: 'fixture-provider', 'source_run_key' => 'refresh:' . $suffix,
    'run_id' => $ids[6], 'course_code' => $courseCode, 'revision' => 1, 'snapshot_hash' => hash('sha256', $suffix),
    'active' => 1, 'sessions_json' => '[]', 'feedback_url' => '', 'synced_at' => gmdate('Y-m-d H:i:s')));
$linkId = (int) $write->lastInsertId();
$write->insert('mmd_tms_event_link', array('link_id' => $linkId, 'calendar_id' => 'managed-calendar',
    'event_id' => 'managed-' . $suffix, 'identity_hash' => hash('sha256', 'managed:' . $suffix)));
$managed = $events[6]; $managed['id'] = 'managed-' . $suffix; $managed['hangoutLink'] = 'https://meet.google.com/mmm-nnnn-ooo';
$pages = array('fixture-calendar|first' => array('items' => array($events[6])), 'managed-calendar|first' => array('items' => array($managed)));
$service->inspect($pages, false, $ids[6]);
calendarCheck($write->fetchOne('SELECT virtual_link FROM course_runs WHERE run_id=?', array($ids[6])) === $managed['hangoutLink'], 'Imported Physical class did not use its mapped Calendar.');
$write->update('mmd_tms_run_link', array('active' => 0), array('link_id = ?' => $linkId));
$managed['hangoutLink'] = 'https://meet.google.com/ppp-qqqq-rrr';
$pages['managed-calendar|first']['items'] = array($managed);
$service->inspect($pages, false, $ids[6]);
calendarCheck($write->fetchOne('SELECT virtual_link FROM course_runs WHERE run_id=?', array($ids[6])) === 'https://meet.google.com/mmm-nnnn-ooo', 'Inactive imported class was changed.');
echo 'PASS: ' . $checks . ' checks; all delivery modes, 33 classes, old/future dates, replaced links, pagination, dry run, protected fields and races.' . PHP_EOL;
