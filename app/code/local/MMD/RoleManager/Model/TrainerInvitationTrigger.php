<?php
/**
 * Event trigger of the non-WSQ Trainer Assignment (as ai-lms-tms inviteTrainerForClassSoon):
 * every path that adds a learner to a class fires mmd_class_changed; a class with no trainer is
 * marked here, and the every-minute class formation worker sends the invitation
 * (MMD_RoleManager_Model_Cron_TrainerInvitation::processDue). One cheap UPDATE, so it is safe in a
 * storefront request (checkout, QR check-in): no email is sent from here.
 */
class MMD_RoleManager_Model_TrainerInvitationTrigger
{
    public function onClassChanged($observer)
    {
        $runId = (int) $observer->getEvent()->getRunId();
        if (!$runId) return;
        try {
            $res = Mage::getSingleton('core/resource');
            $res->getConnection('core_write')->update($res->getTableName('course_runs'),
                array('trainer_invite_due' => 1),
                array('run_id = ?' => $runId,
                      '(trainer_user_id IS NULL OR trainer_user_id = 0)',
                      '(trainer_option_id IS NULL OR trainer_option_id = 0)',
                      'invitation_paused = 0'));
        } catch (Exception $e) {
            Mage::log('run ' . $runId . ' invite trigger ERROR ' . $e->getMessage(), Zend_Log::ERR, 'trainer-invitations.log');
        }
    }
}
