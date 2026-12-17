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
        // Late class emails (user rule 2026-12-18): a class in the 7-day email window that changed
        // (trainer accepted or assigned late, learner added) is marked; the worker sends at once.
        try {
            $res   = Mage::getSingleton('core/resource');
            $today = Mage::getModel('core/date')->date('Y-m-d');
            $res->getConnection('core_write')->update($res->getTableName('course_runs'),
                array('class_mail_due' => 1),
                array('run_id = ?' => $runId,
                      'course_start_date >= ?' => $today,
                      'course_start_date <= ?' => date('Y-m-d', strtotime($today . ' +' . MMD_RoleManager_Model_ClassLearnerMail::FINAL_DAYS . ' days'))));
        } catch (Exception $e) {
            Mage::log('run ' . $runId . ' class mail trigger ERROR ' . $e->getMessage(), Zend_Log::ERR, MMD_RoleManager_Model_ClassLearnerMail::LOG_FILE);
        }
    }
}
