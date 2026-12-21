<?php
/** One Withdrawal Form request (mmd_refund_lead): the record of the Class Withdrawal workflow. */
class MMD_Refund_Model_Lead extends Mage_Core_Model_Abstract
{
    protected function _construct() { $this->_init('mmd_refund/lead'); }

    /** status => label. success = the learner is off the class; reviewed = handled by hand before 2026-12-21. */
    public static function statuses()
    {
        return array('new' => 'New', 'pending' => 'Pending', 'success' => 'Success', 'failed' => 'Failed',
            'reviewed' => 'Reviewed', 'closed' => 'Closed');
    }
}
