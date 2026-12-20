<?php
class MMD_Reschedule_Model_Source_Nonwsqmode
{
    public function toOptionArray()
    {
        return array(
            array('value' => 'manual', 'label' => 'Manual: each request waits as New until staff click Reschedule Now'),
            array('value' => 'auto',   'label' => 'Auto: the learner is moved to the new class at once'),
        );
    }
}
