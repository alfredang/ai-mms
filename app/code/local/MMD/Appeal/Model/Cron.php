<?php
/**
 * Hourly (:17): send again every appeal of the last 7 days the LMS has not confirmed (lms_status pending or
 * failed), at most MMD_Appeal_Helper_Data::LMS_MAX_ATTEMPTS tries each. Does nothing on a site with no LMS
 * connection (those appeals are 'off').
 */
class MMD_Appeal_Model_Cron
{
    public function retry()
    {
        $helper = Mage::helper('mmd_appeal');
        $leads = Mage::getModel('mmd_appeal/lead')->getCollection()
            ->addFieldToFilter('lms_status', array('in' => array('pending', 'failed')))
            ->addFieldToFilter('lms_attempts', array('lt' => MMD_Appeal_Helper_Data::LMS_MAX_ATTEMPTS))
            ->addFieldToFilter('created_at', array('gt' => gmdate('Y-m-d H:i:s', time() - 7 * 86400)))
            ->setOrder('lead_id', 'ASC')
            ->setPageSize(20);
        $out = array();
        foreach ($leads as $lead) {
            try {
                $out[] = $lead->getId() . ':' . $helper->pushToLms($lead);
            } catch (Exception $e) {
                Mage::logException($e);
            }
        }
        return $out ? 'appeals ' . implode(' ', $out) : 'no appeals to send';
    }
}
