<?php
/**
 * Non-WSQ class emails to learners (the 10:00 cron, run by hand).
 *
 *   php scripts/maintenance/class-learner-mail.php --dry-run [--run=RUN_ID] [--today=YYYY-MM-DD]
 *       report the calendar guests it would register and the emails it would send; changes nothing
 *   php scripts/maintenance/class-learner-mail.php --preview-to=you@example.com [--run=RUN_ID]
 *       send every email of the selected classes to that one address with a "[PREVIEW]" subject;
 *       no learner is registered or mailed, nothing is recorded
 *   php scripts/maintenance/class-learner-mail.php --send [--run=RUN_ID]
 *       what the cron does (SG production only); run as www-data on prod
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/app/Mage.php';
Mage::app('admin');
$opts = array();
$dry = in_array('--dry-run', $argv, true);
$send = in_array('--send', $argv, true);
foreach ($argv as $arg) {
    if (preg_match('/^--run=(\d+)$/D', $arg, $m)) $opts['run_id'] = (int) $m[1];
    if (preg_match('/^--today=(\d{4}-\d{2}-\d{2})$/D', $arg, $m)) $opts['today'] = $m[1];
    if (preg_match('/^--preview-to=(.+)$/D', $arg, $m)) $opts['preview_to'] = filter_var(trim($m[1]), FILTER_VALIDATE_EMAIL) ?: '';
}
if (isset($opts['preview_to']) && $opts['preview_to'] === '') { fwrite(STDERR, "--preview-to needs a valid email.\n"); exit(2); }
if (!$dry && !$send && empty($opts['preview_to'])) { fwrite(STDERR, "Choose --dry-run, --preview-to=EMAIL or --send.\n"); exit(2); }
try {
    foreach (Mage::getModel('mmd_rolemanager/classLearnerMail')->run(!$send && empty($opts['preview_to']), $opts) as $line) {
        echo $line, PHP_EOL;
    }
} catch (Exception $e) {
    fwrite(STDERR, 'Failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
