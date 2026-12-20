<?php
/** One class reschedule request (mmd_reschedule_lead): the record of the Class Reschedule workflow. */
class MMD_Reschedule_Model_Lead extends Mage_Core_Model_Abstract
{
    protected function _construct() { $this->_init('mmd_reschedule/lead'); }

    /** status => label. success = the learner is in the new class; confirmed = approved by hand before 2026-12-20. */
    public static function statuses()
    {
        return array('new' => 'New', 'pending' => 'Pending', 'success' => 'Success', 'failed' => 'Failed',
            'confirmed' => 'Confirmed', 'closed' => 'Closed');
    }
}
