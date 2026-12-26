<?php
/**
 * Data Sanitisation by hand (Agentic Workflows → Security; MMD_WorkflowGuides_Model_DataSanitisation).
 *
 *   php scripts/maintenance/data-sanitisation.php            count what would be masked, change nothing
 *   php scripts/maintenance/data-sanitisation.php --apply    mask it now (cannot be undone)
 *
 * Run as www-data in the web container.
 */
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__, 2) . '/app/Mage.php';
Mage::app('admin');
$apply  = in_array('--apply', $argv, true);
$model  = Mage::getModel('mmd_workflowguides/dataSanitisation');
$result = $model->sanitise(!$apply);
if ($apply && !$model->isEnabled()) {
    echo "Switched off on this site: nothing was masked.\n";
    exit(0);
}
echo ($apply ? 'APPLIED' : 'DRY RUN (nothing changed)') . ' · orders placed before ' . $result['cutoff']
    . ' · ' . $result['open'] . " old orders left alone, their class has not finished\n";
foreach ($result['tables'] as $row) {
    printf("%8d masked of %8d checked  %s\n", $row['masked'], $row['checked'], $row['label']);
}
printf("%8d masked of %8d checked  Total\n", $result['masked'], $result['checked']);
foreach ($result['errors'] as $error) fwrite(STDERR, 'ERROR ' . $error . "\n");
exit($result['errors'] ? 1 : 0);
