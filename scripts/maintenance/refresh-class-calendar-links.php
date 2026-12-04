<?php
/** Server-only maintenance/status command. Google credentials never leave MMS. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/app/Mage.php';
Mage::app('admin');
$resource = Mage::getSingleton('core/resource');
$read = $resource->getConnection('core_read');
$enabled = Mage::getStoreConfig('mmd/gcal_sync/enabled');
$refresh = Mage::getModel('mmd_rolemanager/cron_googleCalendarRefresh');
$result = array('observedAt' => gmdate('c'), 'enabled' => $enabled === null || $enabled === '' || (bool) (int) $enabled,
    'schedule' => (string) Mage::getConfig()->getNode('crontab/jobs/mmd_rolemanager_gcal_sync/schedule/cron_expr'),
    'credentialsPresent' => Mage::helper('mmd_email/gmail')->hasServiceAccount(),
    'classes' => (int) $read->fetchOne('SELECT COUNT(*) FROM ' . $resource->getTableName('course_runs')),
    'implementation' => get_class($refresh));
$result['recentRuns'] = $read->fetchAll('SELECT status,scheduled_at,executed_at,finished_at FROM ' . $resource->getTableName('cron_schedule')
    . ' WHERE job_code=? AND executed_at IS NOT NULL ORDER BY executed_at DESC,schedule_id DESC LIMIT 3', array('mmd_rolemanager_gcal_sync'));
try {
    if (in_array('--refresh', $argv, true)) {
        if (!$result['enabled']) $result['refresh'] = 'disabled';
        elseif (!$result['credentialsPresent']) $result['refresh'] = 'missing_credentials';
        else {
            $changes = $refresh->refresh();
            $result['refresh'] = isset($changes[0]) && strpos($changes[0], 'skipped:') === 0 ? 'skipped' : 'complete';
            $result['classesUpdated'] = count(array_filter($changes, function ($line) { return strpos($line, ': refreshed ') !== false; }));
        }
    } else $result['refresh'] = 'status_only';
} catch (Exception $e) {
    Mage::log('Calendar read-back verification failed: ' . $e->getMessage(), Zend_Log::ERR, MMD_RoleManager_Model_Cron_GoogleCalendarSync::LOG_FILE);
    $result['refresh'] = 'error';
}
echo 'MMS_CLASS_CALENDAR_REFRESH:' . json_encode($result) . PHP_EOL;
