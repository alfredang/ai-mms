<?php
/**
 * Set up (or switch off) the completed-class push to the TMS for payroll.
 * CLI only. Reads JSON from stdin so the API key never goes on the command line
 * (shell history) or into a file. Never prints the key.
 *
 *   stdin: {"api_key":"<TMS service key>","enabled":true}
 *          "enabled" defaults to true. "api_key" may be omitted when only switching off.
 *          "url" is optional (defaults to https://lms-tms.tertiaryinfotech.com).
 *
 * Run from the host (see docs in the chat guide), e.g. on SG:
 *   docker exec -i ai-mms-web-1 php /var/www/html/scripts/maintenance/configure-class-completed-push.php
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

$input = json_decode((string) stream_get_contents(STDIN), true);
if (!is_array($input)) {
    fwrite(STDERR, "Expected JSON on stdin, e.g. {\"api_key\":\"...\",\"enabled\":true}\n");
    exit(1);
}

$enabled = array_key_exists('enabled', $input) ? (bool) $input['enabled'] : true;
$key     = isset($input['api_key']) ? trim((string) $input['api_key']) : null;
$url     = isset($input['url']) ? trim((string) $input['url']) : null;

if ($enabled && ($key === null || $key === '')) {
    fwrite(STDERR, "api_key is required to enable the push.\n");
    exit(1);
}
if ($key !== null && preg_match('/[\r\n\s]/', $key)) {
    fwrite(STDERR, "api_key must be one line with no spaces.\n");
    exit(1);
}
if ($url !== null && $url !== '' && stripos($url, 'https://') !== 0) {
    fwrite(STDERR, "url must start with https://\n");
    exit(1);
}

require dirname(__DIR__, 2) . '/app/Mage.php';
Mage::app('admin');

$config = Mage::getConfig();
$config->saveConfig('mmd/class_completed_push/enabled', $enabled ? '1' : '0', 'default', 0);
if ($key !== null && $key !== '') {
    $config->saveConfig('mmd/class_completed_push/api_key', $key, 'default', 0);
}
if ($url !== null && $url !== '') {
    $config->saveConfig('mmd/class_completed_push/url', rtrim($url, '/'), 'default', 0);
}
Mage::app()->getCacheInstance()->cleanType('config');

echo 'Completed-class push: ' . ($enabled ? 'ON' : 'OFF') . "\n";
echo 'API key: ' . ($key !== null && $key !== '' ? 'saved (not shown)' : 'unchanged') . "\n";
