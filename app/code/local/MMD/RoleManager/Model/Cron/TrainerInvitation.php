<?php
/**
 * Trainer Assignment for non-WSQ classes, as in ai-lms-tms (user rules 2026-12-17). Two triggers,
 * both gated by mmd/trainer_invitation/auto_enabled (absent = OFF):
 *  - Event: processDue(), called by the every-minute class formation worker, invites the next
 *    trainer for each class a learner joined (MMD_RoleManager_Model_TrainerInvitationTrigger).
 *  - Schedule: run(), Monday 10:00 (site time): every class starting in the window with learners
 *    and no trainer is invited. remind(), hourly (user rule 2026-12-18): reminder email and
 *    WhatsApp 3 days after an unanswered invitation; at 7 days the invitation expires and the
 *    next trainer is invited.
 *
 * Idempotent: skip-set in TrainerInvitationService prevents duplicate
 * sends to trainers who already have a pending/accepted invitation.
 */
class MMD_RoleManager_Model_Cron_TrainerInvitation
{
    const LOG_FILE          = 'trainer-invitations.log';
    const DAYS_IN_ADVANCE    = 30;
    const LOCK_CONFIG_PATH    = 'mmd/trainer_invitation_sweep/running';
    const ENABLED_CONFIG_PATH = 'mmd/trainer_invitation/auto_enabled';

    public function run()
    {
        // Master kill-switch for the automated sweep. Absent config = disabled,
        // so the sweep ships fail-safe OFF and stays inert even if Magento cron
        // is (re)enabled — until an admin explicitly turns it on in the UI.
        // Manual "Send Invitation" actions are NOT gated by this flag.
        if (!Mage::getStoreConfigFlag(self::ENABLED_CONFIG_PATH)) {
            Mage::log('TrainerInvitation sweep skipped — automated invitations disabled.', Zend_Log::INFO, self::LOG_FILE);
            return;
        }

        // Global in-flight lock — prevent overlapping runs.
        $running = Mage::getStoreConfig(self::LOCK_CONFIG_PATH);
        if ($running) {
            Mage::log('TrainerInvitation sweep skipped — previous run still in progress.', Zend_Log::WARN, self::LOG_FILE);
            return;
        }

        try {
            Mage::getConfig()->saveConfig(self::LOCK_CONFIG_PATH, 1, 'default', 0);
            Mage::getConfig()->reinit();
            $r = Mage::getModel('mmd_rolemanager/trainerInvitationService')->expireUnanswered();
            Mage::log(sprintf('Unanswered invitations expired:%d next trainer invited:%d', $r['expired'], $r['invited']), Zend_Log::INFO, self::LOG_FILE);
            $this->_sweep();
        } catch (Exception $e) {
            Mage::log('TrainerInvitation sweep error: ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            $this->_failed('Trainer invitations (Monday 10:00)', $e);
        } finally {
            Mage::getConfig()->saveConfig(self::LOCK_CONFIG_PATH, 0, 'default', 0);
            Mage::getConfig()->reinit();
        }
    }

    /** Hourly: reminders at 3 days, then expiry and the next trainer at 7 days. */
    public function remind()
    {
        if (!Mage::getStoreConfigFlag(self::ENABLED_CONFIG_PATH)) {
            Mage::log('Trainer reminders skipped — automated invitations disabled.', Zend_Log::INFO, self::LOG_FILE);
            return;
        }
        try {
            $n = Mage::getModel('mmd_rolemanager/trainerInvitationService')->sendReminders();
            if ($n) Mage::log('Trainer reminders sent: ' . $n, Zend_Log::INFO, self::LOG_FILE);
            $r = Mage::getModel('mmd_rolemanager/trainerInvitationService')->expireUnanswered();
            if ($r['expired']) Mage::log(sprintf('Unanswered invitations expired:%d next trainer invited:%d', $r['expired'], $r['invited']), Zend_Log::INFO, self::LOG_FILE);
        } catch (Exception $e) {
            Mage::log('Trainer reminders error: ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            $this->_failed('Reminders and expiry (hourly)', $e);
        }
    }

    /**
     * Event trigger: invite the next trainer for each class marked by a learner joining
     * (course_runs.trainer_invite_due). The mark is cleared first, so a failure is not retried
     * every minute: the Monday run and the Send Invitation button are the fallback.
     */
    public function processDue()
    {
        try {
            $res   = Mage::getSingleton('core/resource');
            $write = $res->getConnection('core_write');
            $runs  = $res->getTableName('course_runs');
            $due   = $write->fetchCol("SELECT run_id FROM `$runs` WHERE trainer_invite_due = 1 LIMIT 50");
            if (!$due) return;
            $on  = Mage::getStoreConfigFlag(self::ENABLED_CONFIG_PATH);
            $svc = Mage::getModel('mmd_rolemanager/trainerInvitationService');
            foreach ($due as $runId) {
                if (!$write->update($runs, array('trainer_invite_due' => 0),
                    array('run_id = ?' => (int) $runId, 'trainer_invite_due = ?' => 1))) continue;
                if (!$on) continue;
                $why = $svc->notReadyReason((int) $runId);
                if ($why !== '') {
                    Mage::log('Event trigger run_id=' . $runId . ': not invited, ' . $why, Zend_Log::DEBUG, self::LOG_FILE);
                    continue;
                }
                $r = $svc->sendNextInvitation((int) $runId);
                Mage::log('Event trigger run_id=' . $runId . ': ' . $r['message'], Zend_Log::INFO, self::LOG_FILE);
            }
        } catch (Exception $e) {
            Mage::log('Event trigger error: ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            $this->_failed('Invite for a class a learner joined (every minute)', $e);
        }
    }

    /** A failed job in the execution log (Agentic Workflows → Trainer Assignment → Execution). */
    private function _failed($job, $e)
    {
        MMD_WorkflowGuides_Model_Execution::log('trainer-invitation', array('subject' => $job, 'trigger' => 'Scheduled job'),
            array('job' => array('error', $e->getMessage())));
    }

    protected function _sweep()
    {
        $resource  = Mage::getSingleton('core/resource');
        $read      = $resource->getConnection('core_read');
        $invTbl    = $resource->getTableName('course_run_trainer_invitations');
        $runsTbl   = $resource->getTableName('course_runs');
        $enrolTbl  = $resource->getTableName('course_run_enrolments');

        // Look-ahead window is admin-configurable (Assign Trainer / All
        // Classes pill). Falls back to DAYS_IN_ADVANCE when unset. Clamped.
        $windowDays = (int) Mage::getStoreConfig('mmd/trainer_invitation/window_days');
        if ($windowDays < 1)   $windowDays = self::DAYS_IN_ADVANCE;
        if ($windowDays > 365) $windowDays = 365;

        $today     = date('Y-m-d');
        $cutoff    = date('Y-m-d', strtotime('+' . $windowDays . ' days'));

        // Eligible runs: upcoming within window, no trainer, not paused, at least 1 enrolment,
        // TGS- SKUs excluded (handled externally).
        $runs = $read->fetchAll(
            "SELECT cr.run_id
               FROM `$runsTbl` cr
               JOIN (SELECT run_id FROM `$enrolTbl` GROUP BY run_id HAVING COUNT(*) >= 1) en
                    ON en.run_id = cr.run_id
              WHERE cr.course_start_date > ?
                AND cr.course_start_date <= ?
                AND (cr.trainer_option_id IS NULL OR cr.trainer_option_id = 0)
                AND cr.trainer_user_id IS NULL
                AND cr.invitation_paused = 0
                AND cr.course_sku NOT LIKE 'TGS%'
                AND NOT EXISTS (
                    SELECT 1 FROM `$invTbl` i
                     WHERE i.run_id = cr.run_id
                       AND i.status IN ('pending','accepted')
                )",
            array($today, $cutoff)
        );

        $sent = 0; $skipped = 0; $errors = 0;

        /** @var MMD_RoleManager_Model_TrainerInvitationService $svc */
        $svc = Mage::getModel('mmd_rolemanager/trainerInvitationService');

        foreach ($runs as $row) {
            try {
                if ($svc->notReadyReason((int) $row['run_id']) !== '') { $skipped++; continue; }
                $result = $svc->sendNextInvitation((int) $row['run_id']);
                if ($result['success']) {
                    $sent++;
                } else {
                    $skipped++;
                    Mage::log('Sweep skipped run_id=' . $row['run_id'] . ': ' . $result['message'], Zend_Log::DEBUG, self::LOG_FILE);
                }
            } catch (Exception $e) {
                $errors++;
                Mage::log('Sweep error on run_id=' . $row['run_id'] . ': ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            }
        }

        Mage::log(
            sprintf('TrainerInvitation sweep complete — sent:%d skipped:%d errors:%d (window: %s to %s)', $sent, $skipped, $errors, $today, $cutoff),
            Zend_Log::INFO, self::LOG_FILE
        );
    }
}
