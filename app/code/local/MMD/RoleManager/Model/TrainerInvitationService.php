<?php
/**
 * Trainer invitation service — ported from AI-LMS-TMS trainerInvitationSender.ts.
 *
 * Flow:
 *   1. Admin calls sendNextInvitation($runId) from the Assign Trainer panel.
 *   2. Service resolves the product's trainers list (EAV multiselect option_ids,
 *      in sort_order ASC), looks up each trainer's email from courses_trainers,
 *      and builds a skip-set of already-invited trainers for this run.
 *   3. First eligible trainer (not in skip-set, has email) receives the invitation
 *      email with Accept and Decline button links (token-based, no login required).
 *   4. On accept: course_runs.trainer_option_id is set and a confirmation email
 *      is sent. On decline: a decline email is sent and the next trainer is tried.
 *
 * Email transport: reuses MMD_Email_Helper_Gmail (Gmail OAuth2) — same mechanism
 * as the course registration email. Falls back to Zend_Mail default if Gmail
 * credentials are not configured.
 */
class MMD_RoleManager_Model_TrainerInvitationService
{
    const TABLE_INVITATIONS = 'course_run_trainer_invitations';
    const TABLE_RUNS        = 'course_runs';
    const TABLE_TRAINERS    = 'courses_trainers';
    const LOG_FILE          = 'trainer-invitations.log';
    /** Reminder after 3 days without an answer; the invitation expires after 7 (user rule 2026-12-18). */
    const REMIND_AFTER_DAYS = 3;
    const EXPIRE_AFTER_DAYS = 7;
    const COMPANY_SHORT_NAME = 'Tertiary Infotech';

    /** @var Varien_Db_Adapter_Interface */
    protected $_read;
    /** @var Varien_Db_Adapter_Interface */
    protected $_write;
    /** @var Mage_Core_Model_Resource */
    protected $_resource;

    protected function _init()
    {
        if ($this->_resource) return;
        $this->_resource = Mage::getSingleton('core/resource');
        $this->_read     = $this->_resource->getConnection('core_read');
        $this->_write    = $this->_resource->getConnection('core_write');
    }

    /**
     * Send an invitation to the next eligible trainer for the given run.
     *
     * @param int    $runId
     * @param string $overrideTrainerName  Force a specific trainer by name (admin override).
     * @return array { success:bool, message:string, trainer_name?:string, trainer_email?:string }
     */
    public function sendNextInvitation($runId, $overrideTrainerName = '')
    {
        $this->_init();
        $runId = (int) $runId;
        $t0    = microtime(true);
        $run   = null;

        try {
            $run = $this->_loadRun($runId);
            if (!$run) {
                return array('success' => false, 'message' => 'Class run not found.');
            }
            if (Mage::helper('mmd_rolemanager/handover')->isManaged($runId)) {
                return array('success' => false, 'message' => 'The LMS owns invitations and trainer assignments for this class.');
            }
            if (!empty($run['invitation_paused'])) {
                return array('success' => false, 'message' => 'Invitations are paused for this class.');
            }

            // Already has an accepted trainer — don't send another invitation.
            $accepted = $this->_read->fetchOne(
                "SELECT id FROM " . $this->_resource->getTableName(self::TABLE_INVITATIONS)
              . " WHERE run_id = ? AND status = 'accepted' LIMIT 1",
                array($runId)
            );
            if ($accepted) {
                return array('success' => false, 'message' => 'This class already has an accepted trainer.');
            }

            $queue   = $this->_buildQueue($run['product_id']);
            $skipSet = $this->_buildSkipSet($runId);
            $this->_rankingExecution($run, $queue, $t0);

            $trainer = null;
            if ($overrideTrainerName !== '') {
                foreach ($queue as $t) {
                    if (strcasecmp(trim($t['name']), trim($overrideTrainerName)) === 0
                        && !empty($t['email'])) {
                        $trainer = $t;
                        break;
                    }
                }
                if (!$trainer) {
                    return array('success' => false, 'message' => 'Trainer "' . $overrideTrainerName . '" not found or has no email.');
                }
            } else {
                // Assignment Subflow (as ai-lms-tms): walk the ranked list from the top and take the
                // first trainer never invited for this class (an expired invitation counts as
                // invited), with an email, and not teaching another class at the same time.
                foreach ($queue as $t) {
                    if (isset($skipSet[$t['name']]) || empty($t['email'])) continue;
                    if ($this->_hasClash($run, empty($t['user_id']) ? 0 : (int) $t['user_id'], (string) $t['email'])) {
                        Mage::log(sprintf('run_id=%d: %s skipped, teaching another class at the same time', $runId, $t['name']), Zend_Log::INFO, self::LOG_FILE);
                        continue;
                    }
                    $trainer = $t;
                    break;
                }
            }

            if (!$trainer) {
                $alert = $this->_alertExhausted($run);
                $this->_execution($run, null, 0, $t0, array('pick' => array('error', $queue
                    ? 'No trainer left to invite: every approved trainer was invited, has no email address or teaches another class at that time'
                    : 'The course has no approved trainer')) + ($alert ? array('alert' => $alert) : array()));
                return array('success' => false, 'message' => 'No eligible trainer found. All trainers on this course have already been invited.');
            }

            return $this->_dispatchInvitation($run, $trainer, $t0);

        } catch (Exception $e) {
            Mage::log('TrainerInvitationService::sendNextInvitation error: ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            if ($run) $this->_execution($run, null, 0, $t0, array('invite' => array('error', $e->getMessage())));
            return array('success' => false, 'message' => 'Error: ' . $e->getMessage());
        }
    }

    /**
     * Handle trainer accepting an invitation (via token-based public URL).
     *
     * @param  string $token
     * @return array  { success:bool, message:string, html:string }
     */
    public function handleAccept($token)
    {
        $this->_init();
        $token = (string) $token;

        $inv = $this->_loadInvitationByToken($token);
        if (!$inv) {
            return array('success' => false, 'message' => 'Invalid or expired invitation link.', 'html' => 'invalid');
        }
        if (Mage::helper('mmd_rolemanager/handover')->isManaged($inv['run_id'])) {
            return array('success' => false, 'message' => 'Manage this assignment in the LMS.', 'html' => 'inactive');
        }
        if ($inv['status'] === 'accepted') {
            return array('success' => true, 'message' => 'You have already accepted this invitation.', 'html' => 'already_accepted');
        }
        if (!in_array($inv['status'], array('pending', 'resent'), true)) {
            return array('success' => false, 'message' => 'This invitation is no longer active.', 'html' => 'inactive');
        }

        // The class already has a trainer (e.g. assigned by hand in All Classes): the link no longer
        // takes the class. Replaces the manual Block Reply switch (removed 2026-12-18).
        $run = $this->_loadRun((int)$inv['run_id']);
        if ($run && ((int) $run['trainer_user_id'] > 0 || (int) $run['trainer_option_id'] > 0)) {
            $this->_write->update(
                $this->_resource->getTableName(self::TABLE_INVITATIONS),
                array('status' => 'blocked', 'responded_at' => now()),
                array('id = ?' => (int)$inv['id'])
            );
            return array('success' => false, 'message' => 'Another trainer has already been assigned to this class.', 'html' => 'blocked');
        }

        // Check if another trainer has already accepted for this run.
        $otherAccepted = $this->_read->fetchOne(
            "SELECT id FROM " . $this->_resource->getTableName(self::TABLE_INVITATIONS)
          . " WHERE run_id = ? AND status = 'accepted' AND id != ? LIMIT 1",
            array((int)$inv['run_id'], (int)$inv['id'])
        );
        if ($otherAccepted) {
            $this->_write->update(
                $this->_resource->getTableName(self::TABLE_INVITATIONS),
                array('status' => 'blocked', 'responded_at' => now()),
                array('id = ?' => (int)$inv['id'])
            );
            return array('success' => false, 'message' => 'Another trainer has already been assigned to this class.', 'html' => 'blocked');
        }

        // Accept: update invitation, set trainer on course_run.
        $this->_write->update(
            $this->_resource->getTableName(self::TABLE_INVITATIONS),
            array('status' => 'accepted', 'responded_at' => now()),
            array('id = ?' => (int)$inv['id'])
        );
        // Set the account-based pointer (Phase 2) or the legacy EAV pointer.
        if (!empty($inv['trainer_user_id'])) {
            $this->_write->update(
                $this->_resource->getTableName(self::TABLE_RUNS),
                array('trainer_user_id' => (int)$inv['trainer_user_id']),
                array('run_id = ?' => (int)$inv['run_id'])
            );
        } elseif (!empty($inv['trainer_option_id'])) {
            $this->_write->update(
                $this->_resource->getTableName(self::TABLE_RUNS),
                array('trainer_option_id' => (int)$inv['trainer_option_id']),
                array('run_id = ?' => (int)$inv['run_id'])
            );
        }
        // The confirmed trainer gets the Trainer role on their account (user rule 2026-12-18), and
        // the class points at that account so it shows in their LMS and they co-host the Meet.
        $uid = $this->_ensureTrainerAccount($inv);
        if ($uid) {
            $this->_write->update($this->_resource->getTableName(self::TABLE_RUNS), array('trainer_user_id' => $uid),
                array('run_id = ?' => (int) $inv['run_id'], '(trainer_user_id IS NULL OR trainer_user_id = 0)'));
        }
        // Trainer confirmed, so the class is Confirmed: the event's Trainer line and the Meet
        // co-host follow now (no cron), and the class shows its trainer on the Admin Calendar.
        Mage::dispatchEvent('mmd_class_changed', array('run_id' => (int) $inv['run_id'], 'details' => true));

        Mage::log(
            sprintf('Trainer "%s" <%s> accepted invitation for run_id=%d', $inv['trainer_name'], $inv['trainer_email'], $inv['run_id']),
            Zend_Log::INFO, self::LOG_FILE
        );

        $this->_sendConfirmationEmail($inv, 'accept');
        return array('success' => true, 'message' => 'Invitation accepted.', 'html' => 'accepted');
    }

    /**
     * The confirmed trainer's dashboard account, with the Trainer role (user rule 2026-12-18): the
     * invitation's account, else the account with the trainer's email, else a new active account
     * (username = email; they sign in at /lmslogin with an emailed one-time code). An inactive
     * account is switched on, and a learner-only account gets Trainer as its main role.
     * Never throws: a failure is logged and the accept still stands. Returns the user id or 0.
     */
    protected function _ensureTrainerAccount(array $inv)
    {
        try {
            $email = strtolower(trim((string) $inv['trainer_email']));
            $au    = $this->_resource->getTableName('admin_user');
            $map   = $this->_resource->getTableName('mmd_user_role_map');
            $uid   = (int) $inv['trainer_user_id'];
            if (!$uid && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $uid = (int) $this->_read->fetchOne("SELECT user_id FROM `$au` WHERE LOWER(email) = ? ORDER BY is_active DESC, user_id LIMIT 1", array($email));
            }
            if (!$uid) {
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return 0;
                $name  = trim((string) $inv['trainer_name']) ?: $email;
                $parts = preg_split('/\s+/', $name, 2);
                $user  = Mage::getModel('admin/user')->setData(array(
                    'username' => $email, 'email' => $email, 'is_active' => 1,
                    'firstname' => $parts[0], 'lastname' => isset($parts[1]) ? $parts[1] : '-',
                    'password' => Mage::helper('core')->getRandomString(24),
                ));
                $user->save();
                $uid = (int) $user->getId();
                Mage::log(sprintf('Trainer account %d created for "%s" <%s> on accepting run_id=%d', $uid, $name, $email, $inv['run_id']), Zend_Log::INFO, self::LOG_FILE);
            }
            $roles = $this->_read->fetchCol("SELECT role_code FROM `$map` WHERE user_id = ?", array($uid));
            if (!in_array('trainer', $roles, true)) {
                $onlyLearner = !array_diff($roles, array('learner'));
                if ($onlyLearner) $this->_write->update($map, array('is_primary' => 0), array('user_id = ?' => $uid));
                $this->_write->insertOnDuplicate($map, array('user_id' => $uid, 'role_code' => 'trainer',
                    'is_primary' => $onlyLearner ? 1 : 0, 'created_at' => now()), array('is_primary'));
                Mage::log(sprintf('Trainer role given to account %d <%s> on accepting run_id=%d', $uid, $email, $inv['run_id']), Zend_Log::INFO, self::LOG_FILE);
            }
            // admin_user.created is ON UPDATE CURRENT_TIMESTAMP: keep it.
            $this->_write->update($au, array('is_active' => 1, 'created' => new Zend_Db_Expr('created')),
                array('user_id = ?' => $uid, 'is_active = 0'));
            return $uid;
        } catch (Exception $e) {
            Mage::log('Trainer account/role on accept failed for run_id=' . $inv['run_id'] . ': ' . $e->getMessage(), Zend_Log::WARN, self::LOG_FILE);
            return 0;
        }
    }

    /**
     * Handle trainer declining an invitation (via token-based public URL).
     *
     * @param  string $token
     * @return array  { success:bool, message:string, html:string }
     */
    public function handleDecline($token)
    {
        $this->_init();
        $token = (string) $token;

        $inv = $this->_loadInvitationByToken($token);
        if (!$inv) {
            return array('success' => false, 'message' => 'Invalid or expired invitation link.', 'html' => 'invalid');
        }
        if (Mage::helper('mmd_rolemanager/handover')->isManaged($inv['run_id'])) {
            return array('success'=>false,'message'=>'Manage this assignment in the LMS.','html'=>'inactive');
        }
        if ($inv['status'] === 'declined') {
            return array('success' => true, 'message' => 'You have already declined this invitation.', 'html' => 'already_declined');
        }
        if (!in_array($inv['status'], array('pending', 'resent'), true)) {
            return array('success' => false, 'message' => 'This invitation is no longer active.', 'html' => 'inactive');
        }

        $this->_write->update(
            $this->_resource->getTableName(self::TABLE_INVITATIONS),
            array('status' => 'declined', 'responded_at' => now()),
            array('id = ?' => (int)$inv['id'])
        );

        Mage::log(
            sprintf('Trainer "%s" <%s> declined invitation for run_id=%d', $inv['trainer_name'], $inv['trainer_email'], $inv['run_id']),
            Zend_Log::INFO, self::LOG_FILE
        );

        $this->_sendConfirmationEmail($inv, 'decline');

        // Auto-escalate to next trainer — non-fatal if it fails. Only while the class is still
        // "Ready to invite?" (2026-12-18): a trainer assigned by hand while this invitation was out,
        // a paused class, an ended class or an LMS-run class gets no further invitation.
        try {
            $why = $this->notReadyReason((int)$inv['run_id']);
            if ($why !== '') {
                Mage::log(sprintf('No next invitation after the decline for run_id=%d: %s', $inv['run_id'], $why), Zend_Log::INFO, self::LOG_FILE);
                return array('success' => true, 'message' => 'Invitation declined.', 'html' => 'declined');
            }
            $this->sendNextInvitation((int)$inv['run_id']);
        } catch (Exception $e) {
            Mage::log('Auto-escalation failed after decline: ' . $e->getMessage(), Zend_Log::WARN, self::LOG_FILE);
        }

        return array('success' => true, 'message' => 'Invitation declined.', 'html' => 'declined');
    }

    /**
     * "Ready to invite?" of the Assignment Subflow (as ai-lms-tms inviteDecision): a non-WSQ (C code)
     * class not run by the TMS, not ended, invitations not paused, no trainer, at least one learner,
     * and no invitation pending or accepted. Returns '' when ready, otherwise the reason.
     */
    public function notReadyReason($runId)
    {
        $this->_init();
        $runId = (int) $runId;
        $run = $this->_loadRun($runId);
        if (!$run) return 'class not found';
        if (!preg_match('/^C\d/i', (string) $run['course_sku'])) return 'not a non-WSQ (C code) class';
        if (Mage::helper('mmd_rolemanager/handover')->isManaged($runId)) return 'run by the LMS';
        $end = (string) ($run['course_end_date'] ?: $run['course_start_date']);
        if ($end !== '' && substr($end, 0, 10) < Mage::getModel('core/date')->date('Y-m-d')) return 'class has ended';
        if (!empty($run['invitation_paused'])) return 'invitations paused';
        if ((int) $run['trainer_user_id'] > 0 || (int) $run['trainer_option_id'] > 0) return 'class has a trainer';
        $learners = (int) $this->_read->fetchOne('SELECT COUNT(*) FROM '
            . $this->_resource->getTableName('course_run_enrolments') . ' WHERE run_id = ?', array($runId));
        if ($learners === 0) return 'no learners';
        $out = $this->_read->fetchOne('SELECT id FROM ' . $this->_resource->getTableName(self::TABLE_INVITATIONS)
            . " WHERE run_id = ? AND status IN ('pending','accepted') LIMIT 1", array($runId));
        return $out ? 'invitation already out' : '';
    }

    /**
     * Hourly: one reminder, by email and WhatsApp, for each invitation still pending
     * REMIND_AFTER_DAYS (3) days after it was sent, for a class that has not started (user rule
     * 2026-12-18). The email is the invitation again, same Accept and Decline links, with
     * "Reminder:" before the subject. Returns the number of reminders sent.
     */
    public function sendReminders()
    {
        $this->_init();
        $date  = Mage::getModel('core/date');
        $today = $date->date('Y-m-d');
        // sent_at is stored in UTC.
        $cut   = gmdate('Y-m-d H:i:s', time() - self::REMIND_AFTER_DAYS * 86400);
        $rows  = $this->_read->fetchAll(
            'SELECT i.* FROM ' . $this->_resource->getTableName(self::TABLE_INVITATIONS) . ' i
               JOIN ' . $this->_resource->getTableName(self::TABLE_RUNS) . " cr ON cr.run_id = i.run_id
              WHERE i.status = 'pending' AND i.reminded_at IS NULL AND i.sent_at < ?
                AND cr.course_start_date > ?
                AND (cr.trainer_user_id IS NULL OR cr.trainer_user_id = 0)
                AND (cr.trainer_option_id IS NULL OR cr.trainer_option_id = 0)
                AND cr.invitation_paused = 0",
            array($cut, $today)
        );
        $sent = 0;
        foreach ($rows as $inv) {
            if (Mage::helper('mmd_rolemanager/handover')->isManaged((int) $inv['run_id'])) continue;
            $this->_write->update($this->_resource->getTableName(self::TABLE_INVITATIONS),
                array('reminded_at' => now()), array('id = ?' => (int) $inv['id'], 'reminded_at IS NULL'));
            $this->_sendRawEmail($inv['trainer_email'], $inv['trainer_name'],
                'Reminder: ' . $inv['email_subject'], (string) $inv['email_body']);
            $run = $this->_loadRun((int) $inv['run_id']);
            if ($run) {
                $this->_queueWhatsApp((int) $inv['id'], $run, array('user_id' => (int) $inv['trainer_user_id'],
                    'option_id' => (int) $inv['trainer_option_id'], 'name' => $inv['trainer_name'], 'email' => $inv['trainer_email']), 'reminder');
            }
            Mage::log(sprintf('Reminder sent to "%s" <%s> for run_id=%d', $inv['trainer_name'], $inv['trainer_email'], $inv['run_id']), Zend_Log::INFO, self::LOG_FILE);
            $sent++;
        }
        return $sent;
    }

    /**
     * Hourly: an invitation still pending EXPIRE_AFTER_DAYS (7) days after it was sent expires,
     * and the next trainer of that class is invited at once, whatever the class date (user rule
     * 2026-12-18). Returns array('expired' => n, 'invited' => n).
     */
    public function expireUnanswered()
    {
        $this->_init();
        $rows = $this->_read->fetchAll('SELECT id, run_id, trainer_name FROM '
            . $this->_resource->getTableName(self::TABLE_INVITATIONS)
            . " WHERE status = 'pending' AND sent_at < ?", array(gmdate('Y-m-d H:i:s', time() - self::EXPIRE_AFTER_DAYS * 86400)));
        $expired = 0; $invited = 0;
        foreach ($rows as $inv) {
            $n = $this->_write->update($this->_resource->getTableName(self::TABLE_INVITATIONS),
                array('status' => 'expired'), array('id = ?' => (int) $inv['id'], 'status = ?' => 'pending'));
            if (!$n) continue;
            $expired++;
            Mage::log(sprintf('Invitation of "%s" for run_id=%d expired: no reply in ' . self::EXPIRE_AFTER_DAYS . ' days', $inv['trainer_name'], $inv['run_id']), Zend_Log::INFO, self::LOG_FILE);
            if ($this->notReadyReason((int) $inv['run_id']) === '') {
                $r = $this->sendNextInvitation((int) $inv['run_id']);
                if (!empty($r['success'])) $invited++;
            }
        }
        return array('expired' => $expired, 'invited' => $invited);
    }

    /**
     * Does the trainer teach another class whose dates and times overlap this one? (ai-lms-tms
     * findTrainerClashes.) A class with no times counts as the whole day. The trainer is matched by
     * account (trainer_user_id, or any account with the same email) and by the legacy trainer list
     * (trainer_option_id whose courses_trainers row has the same email).
     */
    protected function _hasClash(array $run, $userId, $email = '')
    {
        $start = (string) $run['course_start_date'];
        if ($start === '') return false;
        $end = (string) ($run['course_end_date'] ?: $start);
        $email = strtolower(trim((string) $email));
        $userIds = $userId ? array((int) $userId) : array();
        $optIds  = array();
        if ($email !== '') {
            foreach ($this->_read->fetchCol('SELECT user_id FROM ' . $this->_resource->getTableName('admin/user')
                . ' WHERE LOWER(email) = ?', array($email)) as $u) $userIds[] = (int) $u;
            $optIds = array_map('intval', $this->_read->fetchCol('SELECT relation_id FROM '
                . $this->_resource->getTableName(self::TABLE_TRAINERS) . ' WHERE LOWER(email) = ? AND relation_id > 0', array($email)));
        }
        $who = array();
        if ($userIds) $who[] = 'trainer_user_id IN (' . implode(',', array_unique($userIds)) . ')';
        if ($optIds)  $who[] = '(COALESCE(trainer_user_id, 0) = 0 AND trainer_option_id IN (' . implode(',', array_unique($optIds)) . '))';
        if (!$who) return false;
        $sql = 'SELECT run_id FROM ' . $this->_resource->getTableName(self::TABLE_RUNS)
            . ' WHERE (' . implode(' OR ', $who) . ') AND run_id <> ?
                 AND course_start_date <= ? AND COALESCE(course_end_date, course_start_date) >= ?';
        $bind = array((int) $run['run_id'], substr($end, 0, 10), substr($start, 0, 10));
        if (!empty($run['course_start_time']) && !empty($run['course_end_time'])) {
            $sql .= ' AND (course_start_time IS NULL OR course_end_time IS NULL
                           OR (course_start_time < ? AND course_end_time > ?))';
            $bind[] = $run['course_end_time'];
            $bind[] = $run['course_start_time'];
        }
        $links = Mage::helper('mmd_rolemanager/handover');
        foreach ($this->_read->fetchCol($sql, $bind) as $other) {
            $link = $links->link((int) $other);
            if (!$link || (int) $link['active']) return true;   // a cancelled LMS class is no clash
        }
        return false;
    }

    /**
     * No approved trainer is left to invite for the class (all invited and none accepted, none on the
     * course, or the rest have no email or a clashing class): one email to the
     * staff alert lists (Agentic Workflows → Trainer Assignment → Email Alerts), once until a new
     * invitation goes out for the class (as ai-lms-tms sendExhaustedListAlert).
     * @return array|null the outcome as a step of the execution log; null = already alerted
     */
    protected function _alertExhausted(array $run)
    {
        $runs = $this->_resource->getTableName(self::TABLE_RUNS);
        $claimed = $this->_write->update($runs, array('trainer_invite_exhausted_at' => now()),
            array('run_id = ?' => (int) $run['run_id'], 'trainer_invite_exhausted_at IS NULL'));
        if (!$claimed) return null;
        $status = Mage::helper('mmd_workflowguides/status');
        list($to, $ccList) = $status->noTrainerAddresses();
        // Local copies of the database hold the live Gmail account: only the live site sends.
        if (!$to || !Mage::getModel('mmd_rolemanager/classLearnerMail')->isProductionSite()) {
            Mage::log('run_id=' . $run['run_id'] . ': no trainer left to invite; staff alert not sent (no list, or not the live site)', Zend_Log::WARN, self::LOG_FILE);
            return array('error', 'Not sent: ' . ($to ? 'this is not the live site' : 'no address is saved under Email alerts'));
        }
        $e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
        $classId = $run['class_id'] ?: $run['course_sku'];
        $subject = 'No trainer for ' . $run['course_title'] . ' (' . $classId . ')';
        $body = $this->_emailWrap('<p style="margin:0 0 12px;">No approved trainer of <strong>' . $e($run['course_title'])
            . '</strong> is left to invite for class <strong>' . $e($classId) . '</strong> (starts '
            . $e($run['course_start_date'] ? date('d M Y', strtotime($run['course_start_date'])) : '-')
            . '): every one on the course\'s list has been invited without accepting, has no email address or is teaching another class at that time, or the course has no approved trainers.</p>'
            . '<p style="margin:0 0 12px;">Add trainers to the course (Edit Course → Approved Trainers) and click Send Invitation for the class, or assign a trainer by hand in Class Management → All Classes.</p>');
        try {
            $cc = array_values(array_diff($ccList, $to));
            Mage::helper('mmd_email/gmail')->send(implode(',', $to), $subject, $body, '', $cc);
            return array('ok', 'Sent to ' . implode(', ', $to));
        } catch (Exception $ex) {
            Mage::log('Exhausted-list alert failed for run_id=' . $run['run_id'] . ': ' . $ex->getMessage(), Zend_Log::WARN, self::LOG_FILE);
            return array('error', 'Not sent: ' . $ex->getMessage());
        }
    }

    // ---- Execution log (Agentic Workflows → Trainer Assignment and its subflows → Execution); never throws

    /** What started this: a job, a member of staff, or a trainer's reply to the last invitation. */
    private function _triggerLabel()
    {
        return PHP_SAPI === 'cli' ? 'Automatic' : (Mage::app()->getStore()->isAdmin() ? 'Staff' : 'A trainer replied');
    }

    /** One invitation ($trainer null = none went out), on the Assignment Subflow and on the class's own run. */
    private function _execution(array $run, $trainer, $invitationId, $t0, array $steps)
    {
        $class = ($run['class_id'] ?: $run['course_sku']) . ' ' . $run['course_title'];
        $meta  = array('trigger' => $this->_triggerLabel(), 'started' => $t0, 'run_id' => (int) $run['run_id'], 'attempt' => true);
        $error = array_values(array_filter($steps, function ($s) { return $s[0] === 'error'; }));
        MMD_WorkflowGuides_Model_Execution::log('trainer-assignment-subflow',
            array('ref' => $trainer ? 'inv:' . $invitationId : 'none:' . (int) $run['run_id'], 'subject' => ($trainer ? $trainer['name'] . ' · ' : '') . $class) + $meta,
            array('ready' => array('ok', 'Class ' . $run['class_id'] . ' starts on ' . $run['course_start_date'])) + $steps);
        MMD_WorkflowGuides_Model_Execution::log('trainer-invitation',
            array('ref' => 'run:' . (int) $run['run_id'], 'subject' => $class) + $meta,
            array('trigger' => array('ok', 'Starts on ' . $run['course_start_date'])) + ($trainer && !$error
                ? array('subflow' => array('wait', $trainer['name'] . ' is invited: waiting for the answer'), 'end' => array('wait', 'No trainer has accepted yet'))
                : array('subflow' => $error[0]) + (isset($steps['alert']) ? array('alert' => $steps['alert']) : array())));
    }

    /** The ranked list an invitation is picked from. */
    private function _rankingExecution(array $run, array $queue, $t0)
    {
        $n = 0;
        $top = array_slice($queue, 0, 10);
        $list = function ($fn) use ($top) { return implode(', ', array_filter(array_map($fn, $top), 'strlen')); };
        $scored = $queue && array_key_exists('classes_conducted', $queue[0]);
        $first = $list(function ($t) { return !empty($t['is_default']) ? $t['name'] . ' (default)' : (!empty($t['is_starred']) ? $t['name'] . ' (starred)' : ''); });
        MMD_WorkflowGuides_Model_Execution::log('trainer-ranking-subflow',
            array('subject' => ($run['class_id'] ?: $run['course_sku']) . ' ' . $run['course_title'], 'trigger' => 'Trainer Assignment Subflow', 'started' => $t0, 'run_id' => (int) $run['run_id']),
            !$queue ? array('list' => array('error', 'The course has no approved trainer')) : array(
                'list'    => array('ok', count($queue) . ' approved trainer(s)'),
                'classes' => $scored ? array('ok', $list(function ($t) { return $t['name'] . ' ' . (int) $t['classes_conducted']; })) : array('skip', 'Not used for this course'),
                'score'   => $scored ? array('ok', $list(function ($t) { return $t['name'] . ' ' . ($t['average_score'] === null ? 'no score yet' : round((float) $t['average_score'], 2)); })) : array('skip', 'Not used for this course'),
                'order'   => array('ok', $first !== '' ? $first : 'No default or starred trainer: by rank'),
                'end'     => array('ok', $list(function ($t) use (&$n) { return ++$n . '. ' . $t['name']; })),
            ));
    }

    /**
     * Queue the WhatsApp nudge of an invitation or reminder for the WhatsApp agent, which reads
     * GET /courses/api_trainer_whatsapp (as ai-lms-tms queueTrainerWhatsAppNotification). The
     * message only points to the email: the trainer still accepts or declines from there.
     */
    protected function _queueWhatsApp($invitationId, array $run, array $trainer, $kind)
    {
        try {
            $tel = '';
            if (!empty($trainer['user_id'])) {
                $tel = (string) $this->_read->fetchOne('SELECT tel FROM ' . $this->_resource->getTableName('admin_user')
                    . ' WHERE user_id = ?', array((int) $trainer['user_id']));
            }
            $phone = $this->_whatsappNumber($tel);
            if ($phone === '' || !$invitationId) return;
            $classId = $run['class_id'] ?: $run['course_sku'];
            $dates = $run['course_start_date'] ? date('d M Y', strtotime($run['course_start_date'])) : '';
            if ($run['course_end_date'] && $run['course_end_date'] !== $run['course_start_date']) {
                $dates .= ' to ' . date('d M Y', strtotime($run['course_end_date']));
            }
            $first = trim(strtok((string) $trainer['name'], ' ')) ?: (string) $trainer['name'];
            $message = $kind === 'reminder'
                ? sprintf('Hi %s, a reminder from %s: we are still waiting for your reply to the invitation to teach %s (%s), %s. Please check your email (%s) and click Accept or Decline. Thank you!',
                    $first, self::COMPANY_SHORT_NAME, $run['course_title'], $classId, $dates, $trainer['email'])
                : sprintf('Hi %s, %s has invited you to teach %s (%s), %s. Please check your email (%s) and click Accept or Decline. Thank you!',
                    $first, self::COMPANY_SHORT_NAME, $run['course_title'], $classId, $dates, $trainer['email']);
            $this->_write->insertIgnore($this->_resource->getTableName('mmd_trainer_whatsapp_notification'), array(
                'invitation_id' => (int) $invitationId, 'run_id' => (int) $run['run_id'], 'kind' => $kind,
                'phone' => $phone, 'trainer_name' => (string) $trainer['name'], 'message' => $message,
                'status' => 'pending', 'created_at' => now(),
            ));
        } catch (Exception $e) {
            Mage::log('WhatsApp queue failed for invitation ' . $invitationId . ': ' . $e->getMessage(), Zend_Log::WARN, self::LOG_FILE);
        }
    }

    /**
     * International number for WhatsApp, digits only, or '' when it cannot be one. A local number
     * gets this site's country code: Singapore 8 digits, Malaysia and Ghana a leading 0.
     */
    protected function _whatsappNumber($tel)
    {
        $digits = preg_replace('/\D+/', '', (string) $tel);
        $site   = Mage::helper('mmd_mobileapi')->countryCode();
        if ($site === 'SG' && strlen($digits) === 8 && preg_match('/^[3689]/', $digits)) return '65' . $digits;
        if ($digits !== '' && $digits[0] === '0') {
            $codes = array('MY' => '60', 'GH' => '233');
            return isset($codes[$site]) ? $codes[$site] . substr($digits, 1) : '';
        }
        return strlen($digits) >= 10 ? $digits : '';
    }

    // ------------------------------------------------------------------ //
    // Private helpers
    // ------------------------------------------------------------------ //

    protected function _loadRun($runId)
    {
        return $this->_read->fetchRow(
            "SELECT cr.run_id, cr.product_id, cr.course_sku, cr.class_id,
                    cr.course_start_date, cr.course_end_date,
                    cr.course_start_time, cr.course_end_time,
                    cr.trainer_option_id, cr.trainer_user_id, cr.invitation_paused, cr.invitation_replies_blocked,
                    COALESCE(pv.value, cr.course_sku) AS course_title
               FROM " . $this->_resource->getTableName(self::TABLE_RUNS) . " cr
               LEFT JOIN " . $this->_resource->getTableName('catalog_product_entity_varchar') . " pv
                    ON pv.entity_id = cr.product_id AND pv.store_id = 0
                   AND pv.attribute_id = (
                       SELECT a.attribute_id FROM " . $this->_resource->getTableName('eav_attribute') . " a
                        JOIN " . $this->_resource->getTableName('eav_entity_type') . " t ON t.entity_type_id = a.entity_type_id
                       WHERE t.entity_type_code = 'catalog_product' AND a.attribute_code = 'name'
                   )
              WHERE cr.run_id = ?",
            array($runId)
        ) ?: null;
    }

    /**
     * Ordered list of trainers attached to this product via the `trainers`
     * EAV multiselect attribute.  Each entry: { option_id, name, email }.
     * Order follows EAV sort_order ASC (same order the admin sees in the
     * Assign Trainer dropdown).
     */
    protected function _buildQueue($productId)
    {
        $productId = (int) $productId;

        // Phase 2: prefer the account-based approved list (mmd_product_trainer →
        // admin_user). Each entry carries user_id; option_id is 0. Emails come
        // straight from the account. Only if a product has no account-based
        // trainers do we fall back to the legacy EAV path below.
        // Ranked: default trainer, starred trainers, then by review score and classes conducted.
        $accounts = Mage::helper('mmd_rolemanager/trainer')->rankedProductTrainerAccounts($productId);
        if (!empty($accounts)) {
            $queue = array();
            foreach ($accounts as $a) {
                $queue[] = array(
                    'user_id'   => (int) $a['user_id'],
                    'option_id' => 0,
                    'name'      => (string) $a['name'],
                    'email'     => (string) $a['email'],
                ) + array_intersect_key($a, array_flip(array('is_default', 'is_starred', 'average_score', 'classes_conducted')));
            }
            return $queue;
        }

        // ---- Legacy EAV fallback ----
        // 1. Get trainer option_ids for this product (CSV from EAV text attribute).
        $attrId = (int) $this->_read->fetchOne(
            "SELECT attribute_id FROM " . $this->_resource->getTableName('eav_attribute')
          . " WHERE attribute_code = 'trainers' AND entity_type_id = 4"
        );
        if (!$attrId) return array();

        $csv = (string) $this->_read->fetchOne(
            "SELECT value FROM " . $this->_resource->getTableName('catalog_product_entity_text')
          . " WHERE entity_id = ? AND attribute_id = ? AND store_id = 0",
            array($productId, $attrId)
        );
        if (trim($csv) === '') return array();

        $oids = array_filter(array_map('intval', explode(',', $csv)));
        if (empty($oids)) return array();

        // 2. Load option names ordered by sort_order, then resolve emails.
        $oidsCsv = implode(',', $oids);
        $options = $this->_read->fetchAll(
            "SELECT eao.option_id, eaov.value AS name, eao.sort_order
               FROM " . $this->_resource->getTableName('eav_attribute_option') . " eao
               JOIN " . $this->_resource->getTableName('eav_attribute_option_value') . " eaov
                    ON eaov.option_id = eao.option_id AND eaov.store_id = 0
              WHERE eao.option_id IN ($oidsCsv)
              ORDER BY eao.sort_order ASC, eaov.value ASC"
        );

        // 3. Resolve emails from courses_trainers.relation_id = option_id.
        $emailByOid = array();
        if (!empty($options)) {
            $rows = $this->_read->fetchAll(
                "SELECT relation_id, email FROM " . $this->_resource->getTableName(self::TABLE_TRAINERS)
              . " WHERE relation_id IN ($oidsCsv) AND email IS NOT NULL AND email <> '' AND status = 1"
            );
            foreach ($rows as $r) {
                $emailByOid[(int)$r['relation_id']] = $r['email'];
            }
        }

        $queue = array();
        foreach ($options as $opt) {
            $queue[] = array(
                'user_id'   => 0,
                'option_id' => (int) $opt['option_id'],
                'name'      => (string) $opt['name'],
                'email'     => isset($emailByOid[(int)$opt['option_id']]) ? $emailByOid[(int)$opt['option_id']] : '',
            );
        }
        return $queue;
    }

    /**
     * Names of trainers already invited for this run who should be skipped
     * (pending = outstanding invite, accepted = done, declined/blocked/expired = tried).
     * Returns [ trainer_name => true ] for O(1) lookup.
     */
    protected function _buildSkipSet($runId)
    {
        $rows = $this->_read->fetchCol(
            "SELECT trainer_name FROM " . $this->_resource->getTableName(self::TABLE_INVITATIONS)
          . " WHERE run_id = ? AND status IN ('pending','accepted','declined','blocked','expired')",
            array((int) $runId)
        );
        $set = array();
        foreach ($rows as $name) {
            $set[$name] = true;
        }
        return $set;
    }

    protected function _loadInvitationByToken($token)
    {
        return $this->_read->fetchRow(
            "SELECT * FROM " . $this->_resource->getTableName(self::TABLE_INVITATIONS)
          . " WHERE token = ? LIMIT 1",
            array($token)
        ) ?: null;
    }

    protected function _generateToken()
    {
        return bin2hex(random_bytes(32));
    }

    protected function _dispatchInvitation(array $run, array $trainer, $t0 = 0)
    {
        if (Mage::helper('mmd_rolemanager/handover')->isManaged($run['run_id'])) {
            return array('success'=>false,'message'=>'The LMS owns invitations for this class.');
        }
        $token   = $this->_generateToken();
        $baseUrl = Mage::getBaseUrl(Mage_Core_Model_Store::URL_TYPE_WEB);
        $acceptUrl  = rtrim($baseUrl, '/') . '/trainer_invite/respond?token=' . $token . '&action=accept';
        $declineUrl = rtrim($baseUrl, '/') . '/trainer_invite/respond?token=' . $token . '&action=decline';

        // Dates as DD Mon YYYY (mirrors LMS en-GB DD-MMM-YYYY).
        $startDate = $run['course_start_date'] ? date('d M Y', strtotime($run['course_start_date'])) : '—';
        $endDate   = $run['course_end_date']   ? date('d M Y', strtotime($run['course_end_date']))   : $startDate;
        // Duration = inclusive day span (LMS shows "X day(s)").
        $duration  = '';
        if ($run['course_start_date'] && $run['course_end_date']) {
            $days = (int) floor((strtotime($run['course_end_date']) - strtotime($run['course_start_date'])) / 86400) + 1;
            $duration = $days . ' day' . ($days === 1 ? '' : 's');
        }
        // Respond-by = when the invitation expires: sent + EXPIRE_AFTER_DAYS, site time.
        $confirmBy = Mage::getModel('core/date')->date('d-m-Y, h:i A', time() + self::EXPIRE_AFTER_DAYS * 86400);

        // Subject mirrors LMS: "<Short Name> LMS - Trainer Invitation for <Title> (<RunId>)".
        $runId   = $run['class_id'] ?: $run['course_sku'];
        $subject = $this->_subjectFromTemplate(self::TPL_INVITE, array('company' => self::COMPANY_SHORT_NAME, 'course_title' => $run['course_title'], 'class_id' => $runId),
            self::COMPANY_SHORT_NAME . ' LMS - Trainer Invitation for ' . $run['course_title'] . ' (' . $runId . ')');

        $body = $this->_buildInvitationHtml(
            $trainer['name'], $run['course_title'], $run['course_sku'], $runId,
            $startDate, $endDate, $duration, $confirmBy, $acceptUrl, $declineUrl
        );

        // Mark any previous pending invitation for this trainer on this run as resent.
        $this->_write->update(
            $this->_resource->getTableName(self::TABLE_INVITATIONS),
            array('status' => 'resent'),
            array(
                'run_id = ?'       => (int) $run['run_id'],
                'trainer_name = ?' => $trainer['name'],
                'status = ?'       => 'pending',
            )
        );

        $this->_write->insert(
            $this->_resource->getTableName(self::TABLE_INVITATIONS),
            array(
                'run_id'            => (int) $run['run_id'],
                'trainer_option_id' => !empty($trainer['option_id']) ? (int)$trainer['option_id'] : null,
                'trainer_user_id'   => !empty($trainer['user_id'])   ? (int)$trainer['user_id']   : null,
                'trainer_name'      => $trainer['name'],
                'trainer_email'     => $trainer['email'],
                'token'             => $token,
                'status'            => 'pending',
                'email_subject'     => $subject,
                'email_body'        => $body,
                'sent_at'           => now(),
            )
        );

        $invitationId = (int) $this->_write->lastInsertId();
        // A new invitation ends an "everyone invited" episode: the staff alert can go again later.
        $this->_write->update($this->_resource->getTableName(self::TABLE_RUNS),
            array('trainer_invite_exhausted_at' => null, 'trainer_invite_due' => 0),
            array('run_id = ?' => (int) $run['run_id']));

        $sent = $this->_sendRawEmail($trainer['email'], $trainer['name'], $subject, $body);
        if (!$sent) {
            Mage::log('TrainerInvitationService: email send failed for ' . $trainer['email'], Zend_Log::WARN, self::LOG_FILE);
        }
        $this->_queueWhatsApp($invitationId, $run, $trainer, 'invitation');
        $this->_execution($run, $trainer, $invitationId, $t0 ?: microtime(true), array('pick' => array('ok', $trainer['name'])) + ($sent
            ? array('invite' => array('ok', 'Sent to ' . $trainer['email']), 'answer' => array('wait', 'Waiting for the trainer to accept or decline'), 'end' => array('wait', 'No answer yet'))
            : array('invite' => array('error', 'The invitation email to ' . $trainer['email'] . ' could not be sent'))));

        Mage::log(
            sprintf('Invitation sent to "%s" <%s> for run_id=%d (token=%s)', $trainer['name'], $trainer['email'], $run['run_id'], substr($token, 0, 8) . '...'),
            Zend_Log::INFO, self::LOG_FILE
        );

        return array(
            'success'       => true,
            'message'       => 'Invitation sent to ' . $trainer['name'] . ' (' . $trainer['email'] . ').',
            'trainer_name'  => $trainer['name'],
            'trainer_email' => $trainer['email'],
        );
    }

    protected function _sendConfirmationEmail(array $inv, $type)
    {
        $run = $this->_loadRun((int)$inv['run_id']);
        if (!$run) return;

        $startDate = $run['course_start_date'] ? date('d M Y', strtotime($run['course_start_date'])) : '—';
        $endDate   = $run['course_end_date']   ? date('d M Y', strtotime($run['course_end_date']))   : $startDate;
        $runId     = $run['class_id'] ?: $run['course_sku'];

        if ($type === 'accept') {
            $subject = $this->_subjectFromTemplate(self::TPL_ACCEPT, array('course_title' => $run['course_title'], 'class_id' => $runId),
                'Thank You for Accepting - ' . $run['course_title'] . ' (' . $runId . ')');
            $body    = $this->_buildAcceptHtml($inv['trainer_name'], $run['course_title'], $run['course_sku'], $runId, $startDate, $endDate);
        } else {
            $subject = $this->_subjectFromTemplate(self::TPL_DECLINE, array('course_title' => $run['course_title'], 'class_id' => $runId),
                'Thank You for Your Response - ' . $run['course_title'] . ' (' . $runId . ')');
            $body    = $this->_buildDeclineHtml($inv['trainer_name']);
        }

        $this->_sendRawEmail($inv['trainer_email'], $inv['trainer_name'], $subject, $body);
    }

    /**
     * Cc of every trainer invitation email (invitation, accept and decline thank-you): the list saved on
     * Agentic Workflows → Trainer Assignment → Email Alerts (mmd/trainer_invitation/cc). Empty = no Cc.
     */
    protected function _ccList($toEmail)
    {
        $out = array();
        foreach (preg_split('/[,;\s]+/', strtolower((string) Mage::getStoreConfig('mmd/trainer_invitation/cc'))) as $a) {
            if ($a !== '' && filter_var($a, FILTER_VALIDATE_EMAIL) && strcasecmp($a, trim((string) $toEmail)) !== 0 && !in_array($a, $out, true)) {
                $out[] = $a;
            }
        }
        return $out;
    }

    /**
     * Send via Gmail OAuth2 (MMD_Email_Helper_Gmail). Falls back to
     * Zend_Mail default transport if Gmail is not configured.
     */
    protected function _sendRawEmail($toEmail, $toName, $subject, $bodyHtml)
    {
        try {
            /** @var MMD_Email_Helper_Gmail $gmail */
            $gmail = Mage::helper('mmd_email/gmail');
            $gmail->send($toEmail, $subject, $bodyHtml, $toName, $this->_ccList($toEmail));
            return true;
        } catch (Exception $e) {
            Mage::log('Gmail send failed, trying Zend_Mail: ' . $e->getMessage(), Zend_Log::WARN, self::LOG_FILE);
        }

        // Fallback: Zend_Mail (uses whatever transport is installed at boot).
        try {
            $mail = new Zend_Mail('UTF-8');
            $mail->addTo($toEmail, $toName);
            $from = Mage::getStoreConfig('trans_email/ident_sales/email');
            $fromName = Mage::getStoreConfig('trans_email/ident_sales/name');
            $mail->setFrom($from ?: 'noreply@tertiarycourses.com.sg', $fromName ?: 'Tertiary Courses');
            foreach ($this->_ccList($toEmail) as $cc) {
                $mail->addCc($cc);
            }
            $mail->setSubject($subject);
            $mail->setBodyHtml($bodyHtml);
            $mail->send();
            return true;
        } catch (Exception $e) {
            Mage::log('Zend_Mail fallback also failed: ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            return false;
        }
    }

    // ------------------------------------------------------------------ //
    // HTML email builders
    // ------------------------------------------------------------------ //

    /** Company contact line for email signatures (mirrors LMS). */
    /** Email Templates rows (System > Email Templates) that hold the wording; migration 2002 seeds them. */
    const TPL_INVITE  = 'Trainer Invitation';
    const TPL_ACCEPT  = 'Trainer Invitation Accepted (thank you)';
    const TPL_DECLINE = 'Trainer Invitation Declined (thank you)';

    /** The saved template row, or null when the site has none (the built-in wording is used). */
    protected function _templateRow($code)
    {
        $tpl = Mage::getModel('core/email_template')->loadByCode($code);
        return ($tpl->getId() && trim((string) $tpl->getTemplateText()) !== '') ? $tpl : null;
    }

    /** Body paragraphs from the template row. $vars are already HTML-escaped (or are HTML blocks). */
    protected function _fromTemplate($code, array $vars)
    {
        $tpl = $this->_templateRow($code);
        return $tpl ? $tpl->getProcessedTemplate($vars) : null;
    }

    protected function _subjectFromTemplate($code, array $vars, $fallback)
    {
        $tpl = $this->_templateRow($code);
        $subject = $tpl ? trim(preg_replace('/\s+/', ' ', (string) $tpl->getProcessedTemplateSubject($vars))) : '';
        return $subject !== '' ? $subject : $fallback;
    }

    protected function _companyContacts()
    {
        $email = Mage::getStoreConfig('trans_email/ident_support/email') ?: 'enquiry@tertiaryinfotech.com';
        $tel   = '+65 6266 4475';
        $wa    = '6588708198';
        return array('email' => $email, 'tel' => $tel, 'whatsapp' => $wa);
    }

    /** Shared light-theme email signature block (mirrors LMS). */
    protected function _signatureHtml()
    {
        $c = $this->_companyContacts();
        return '<p style="margin:24px 0 0;">Best regards,<br>Support Team<br><strong>' . self::COMPANY_SHORT_NAME . '</strong><br>'
            . 'Tel: ' . htmlspecialchars($c['tel']) . ' | Email: <a href="mailto:' . htmlspecialchars($c['email']) . '" style="color:#2563eb;">' . htmlspecialchars($c['email']) . '</a>'
            . ' | WhatsApp: <a href="https://wa.me/' . htmlspecialchars($c['whatsapp']) . '" style="color:#2563eb;">https://wa.me/' . htmlspecialchars($c['whatsapp']) . '</a></p>';
    }

    /** Light-theme email wrapper (white bg, Arial, automated-email footer) — mirrors LMS. */
    protected function _emailWrap($innerHtml)
    {
        return '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
            . '<body style="margin:0;padding:0;background:#ffffff;">'
            . '<div style="font-family:Arial,sans-serif;font-size:14px;color:#1f2937;line-height:1.55;background-color:#ffffff;max-width:640px;margin:0 auto;padding:24px;">'
            . $innerHtml
            . '<div style="border-top:1px solid #e5e7eb;padding-top:14px;margin-top:28px;">'
            . '<p style="margin:0;font-size:12px;color:#94a3b8;font-style:italic;">This is an automated email. Please do not reply directly to this message.</p>'
            . '</div></div></body></html>';
    }

    protected function _buildInvitationHtml($trainerName, $courseTitle, $courseSku, $runId, $startDate, $endDate, $duration, $confirmBy, $acceptUrl, $declineUrl)
    {
        $e = function($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
        $rows = '<p style="margin:18px 0 4px;"><strong>Course Schedule</strong></p>'
            . '<p style="margin:0;"><strong>Course Title:</strong> ' . $e($courseTitle) . '</p>'
            . '<p style="margin:0;"><strong>Course Code:</strong> ' . $e($courseSku) . '</p>'
            . '<p style="margin:0;"><strong>Course Run ID:</strong> ' . $e($runId) . '</p>'
            . '<p style="margin:0;"><strong>Start Date:</strong> ' . $e($startDate) . '</p>'
            . '<p style="margin:0;"><strong>End Date:</strong> ' . $e($endDate) . '</p>'
            . ($duration !== '' ? '<p style="margin:0;"><strong>Total Class Duration:</strong> ' . $e($duration) . '</p>' : '');

        $buttons = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:20px 0;"><tr>'
            . '<td style="padding-right:12px;"><a href="' . $e($acceptUrl) . '" style="display:inline-block;background:#16a34a;color:#ffffff;padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:700;font-size:15px;text-align:center;font-family:Arial,sans-serif;">&#10003; Accept Invitation</a></td>'
            . '<td><a href="' . $e($declineUrl) . '" style="display:inline-block;background:#dc2626;color:#ffffff;padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:700;font-size:15px;text-align:center;font-family:Arial,sans-serif;">&#10007; Decline Invitation</a></td>'
            . '</tr></table>';

        $inner = $this->_fromTemplate(self::TPL_INVITE, array(
            'trainer_name' => $e($trainerName), 'course_title' => $e($courseTitle), 'course_code' => $e($courseSku),
            'class_id' => $e($runId), 'start_date' => $e($startDate), 'end_date' => $e($endDate), 'duration' => $e($duration),
            'confirm_by' => $e($confirmBy), 'schedule' => $rows, 'buttons' => $buttons,
            'accept_url' => $e($acceptUrl), 'decline_url' => $e($declineUrl),
        ));
        if ($inner === null) {
            $inner = '<p style="margin:0 0 12px;">Hi ' . $e($trainerName) . ',</p>'
                . '<p style="margin:0 0 12px;">We hope this message finds you well. As one of our valued trainers, we are pleased to invite you to conduct the upcoming session of the <strong>' . $e($courseTitle) . '</strong> course.</p>'
                . $rows
                . '<p style="margin:14px 0;"><strong>Note:</strong> Each day represents 8 hours of training (evening classes are around 3 hours each). Detailed timing and dates will be sent upon acceptance.</p>'
                . '<p style="margin:0 0 12px;">To help us finalize the schedule, we kindly ask that you confirm your availability to teach this session by <strong>' . $e($confirmBy) . '</strong>.</p>'
                . '<p style="margin:0 0 12px;">You can confirm simply by clicking the Accept or Decline button below. If you have any questions regarding the course details, logistics, or terms, please do not hesitate to reach out to us.</p>'
                . $buttons
                . '<p style="margin:0 0 12px;">Thank you very much for your time and support. We look forward to your response and hope to work with you on this session.</p>';
        }
        $inner .= $this->_signatureHtml();
        return $this->_emailWrap($inner);
    }

    protected function _buildAcceptHtml($trainerName, $courseTitle, $courseSku, $runId, $startDate, $endDate)
    {
        $e = function($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
        $inner = $this->_fromTemplate(self::TPL_ACCEPT, array(
            'trainer_name' => $e($trainerName), 'course_title' => $e($courseTitle), 'course_code' => $e($courseSku),
            'class_id' => $e($runId), 'start_date' => $e($startDate), 'end_date' => $e($endDate),
        ));
        if ($inner === null) {
            $inner = '<p style="margin:0 0 12px;">Hi ' . $e($trainerName) . ',</p>'
                . '<p style="margin:0 0 12px;">Thank you for confirming your availability for the upcoming training session. We appreciate your commitment and support.</p>'
                . '<p style="margin:18px 0 4px;"><strong>Course Schedule Confirmation</strong></p>'
                . '<p style="margin:0;"><strong>Course Title:</strong> ' . $e($courseTitle) . '</p>'
                . '<p style="margin:0;"><strong>Course Code:</strong> ' . $e($courseSku) . '</p>'
                . '<p style="margin:0;"><strong>Course Run ID:</strong> ' . $e($runId) . '</p>'
                . '<p style="margin:0;"><strong>Start Date:</strong> ' . $e($startDate) . '</p>'
                . '<p style="margin:0;"><strong>End Date:</strong> ' . $e($endDate) . '</p>'
                . '<p style="margin:14px 0 12px;">Our team will be in touch with the confirmed training details shortly. A reminder will be sent closer to the course date to keep you updated.</p>'
                . '<p style="margin:0 0 12px;">Thank you once again for partnering with us. We look forward to working with you to make this class a success!</p>';
        }
        $inner .= $this->_signatureHtml();
        return $this->_emailWrap($inner);
    }

    protected function _buildDeclineHtml($trainerName)
    {
        $e = function($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
        $inner = $this->_fromTemplate(self::TPL_DECLINE, array('trainer_name' => $e($trainerName)));
        if ($inner === null) {
            $inner = '<p style="margin:0 0 12px;">Hi ' . $e($trainerName) . ',</p>'
                . '<p style="margin:0 0 12px;">Thank you for letting us know. We completely understand and truly appreciate your response.</p>'
                . '<p style="margin:0 0 12px;">While we&rsquo;re sorry to miss you for this session, we sincerely look forward to working with you on future training opportunities.</p>'
                . '<p style="margin:0 0 12px;">Thank you once again for your support and collaboration. We value your partnership and hope to connect again soon.</p>';
        }
        $inner .= $this->_signatureHtml();
        return $this->_emailWrap($inner);
    }
}
