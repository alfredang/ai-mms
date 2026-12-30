<?php
/**
 * Class evaluation email — daily 18:30 (site time), on the class's last day; a class still running
 * then (evening classes end 21:00 to 22:00) waits for the 22:30 run (user request 2026-12-18).
 *
 * For every class that ended today or earlier (within a 7-day lookback) and
 * has at least one QR feedback response, emails every response to the class's
 * trainer, cc this site's staff. Learners are listed as "Learner 1, 2, …" —
 * the trainer never sees who gave which rating. Each franchise site runs its
 * own DB, so the cc list is picked from MMS_COUNTRY_CODE (unset = SG, as in
 * apply.php). User rule 2026-11-27: always to the trainer, cc SG angch@ + tansc@,
 * MY angch@ + saeid@, GH angch@ + siraj@. At-most-once per class via mmd_feedback_digest_sent; responses
 * that arrive after the email stay visible on the class reviews page
 * (adminhtml/feedbackresponses/class).
 *
 * The same job publishes the reviews: a QR / app submission is saved PENDING
 * and goes live on the course page at 18:30 on the class's last day (a late
 * response goes live at the next 18:30) when it is 3 stars or more on average
 * (user rule 2026-12-30). See publishReviews().
 */
class MMD_FeedbackForm_Model_Cron_Digest
{
    const LOG_FILE  = 'feedback_digest.log';
    const DAYS_BACK = 7;

    /**
     * SQL condition: the class has ended (its last day is past, or it is today and its end time
     * has passed, site time). Both runs (18:30 and 22:30) skip a class still in session.
     */
    protected function _endedSql($today)
    {
        $read = Mage::getSingleton('core/resource')->getConnection('core_read');
        $now  = Mage::getModel('core/date')->date('H:i:s');
        return $read->quoteInto('NOT (DATE(COALESCE(cr.course_end_date, cr.course_start_date)) = ?', $today)
            . $read->quoteInto(' AND COALESCE(cr.course_end_time, \'00:00:00\') > ?)', $now);
    }

    /** Site => cc list, subject prefix, sender name, sign-off. */
    protected $_sites = array(
        'SG' => array(
            'cc'     => array('angch@tertiaryinfotech.com', 'tansc@tertiaryinfotech.com'),
            'prefix' => '[TIA] ',
            'from'   => 'Tertiary Infotech Academy',
            'sign'   => 'Kael | Tertiary Infotech Academy',
        ),
        'MY' => array(
            'cc'     => array('angch@tertiaryinfotech.com', 'saeid@tertiarycourses.com.my'),
            'prefix' => '',
            'from'   => 'Tertiary Courses Malaysia',
            'sign'   => 'Tertiary Courses Malaysia',
        ),
        'GH' => array(
            'cc'     => array('angch@tertiaryinfotech.com', 'siraj@tertiarycourses.com.gh'),
            'prefix' => '',
            'from'   => 'Tertiary Courses Ghana',
            'sign'   => 'Tertiary Courses Ghana',
        ),
    );

    /**
     * This site's country, as every other per-site rule reads it (store code first, then
     * MMS_COUNTRY_CODE): a partner site whose env variable is missing still gets its own list.
     */
    public function siteCode()
    {
        return Mage::helper('mmd_mobileapi')->countryCode();
    }

    /** The Cc list of the Class Evaluation email on this site (shown on the Agentic Workflows page). */
    public function siteCc()
    {
        $code = $this->siteCode();
        return isset($this->_sites[$code]) ? $this->_sites[$code]['cc'] : array();
    }

    /** Email wording per rating (same layout as the lms-tms "[TIA] Class Evaluation" email). */
    protected $_ratingLabels = array(
        1 => 'The course effectively met its learning objectives',
        2 => 'The trainer demonstrated strong knowledge of the subject matter',
        5 => 'The training environment was conducive to learning',
    );

    public function run()
    {
        $t0 = microtime(true);
        try {
            list($n, $held) = $this->publishReviews();
            $published = array($n ? 'ok' : 'skip', ($n ? $n . ' review(s) added' : 'No new review')
                . ($held ? '; ' . $held . ' under ' . MMD_Reviews_Helper_Data::COURSE_PAGE_MIN_STARS . ' stars wait for staff in Course Reviews' : ''));
        } catch (Exception $e) {
            Mage::log('Class review publish error: ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            $published = array('error', $e->getMessage());
        }

        $code = $this->siteCode();
        if (!isset($this->_sites[$code])) {
            Mage::log('Class evaluation email skipped — no recipients for site ' . $code, Zend_Log::WARN, self::LOG_FILE);
            return;
        }
        $site = $this->_sites[$code];

        $resource = Mage::getSingleton('core/resource');
        $read     = $resource->getConnection('core_read');
        $write    = $resource->getConnection('core_write');
        $linkTbl  = $resource->getTableName('mmd_feedback_review_run');
        $sentTbl  = $resource->getTableName('mmd_feedback_digest_sent');
        $runsTbl  = $resource->getTableName('course_runs');

        // Site-local "today": the sweep fires after the last session of the final day.
        $today = Mage::getModel('core/date')->date('Y-m-d');
        $from  = date('Y-m-d', strtotime($today . ' -' . self::DAYS_BACK . ' days'));
        $runIds = $read->fetchCol(
            "SELECT DISTINCT cr.run_id
               FROM `$runsTbl` cr
               JOIN `$linkTbl` l ON l.run_id = cr.run_id
               LEFT JOIN `$sentTbl` s ON s.run_id = cr.run_id
              WHERE s.run_id IS NULL
                AND DATE(COALESCE(cr.course_end_date, cr.course_start_date)) >= ?
                AND DATE(COALESCE(cr.course_end_date, cr.course_start_date)) <= ?
                AND " . $this->_endedSql($today),
            array($from, $today)
        );

        /** @var MMD_FeedbackForm_Helper_Data $h */
        $h    = Mage::helper('mmd_feedbackform');
        $sent = 0;
        $told = $bad = array();
        foreach ($runIds as $runId) {
            $run = null;
            try {
                $run       = $h->loadRun((int)$runId);
                $responses = $h->responsesForRun((int)$runId);
                if (!$run || !$responses) continue;

                $mail = $this->buildMail($run, $responses, $site);
                $this->_send($mail['to'], $mail['cc'], $mail['subject'], $mail['body'], $site['from']);

                $write->insert($sentTbl, array(
                    'run_id'         => (int)$runId,
                    'response_count' => count($responses),
                    'recipients'     => implode(', ', array_merge($mail['to'], $mail['cc'])),
                ));
                $sent++;
                $told[] = $run['class_id'];
            } catch (Exception $e) {
                $bad[] = (!empty($run['class_id']) ? $run['class_id'] : 'class ' . $runId) . ' (' . $e->getMessage() . ')';
                Mage::log('Class evaluation email error run=' . $runId . ': ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            }
        }

        // Execution log (Agentic Workflows → Class Evaluation → Execution).
        MMD_WorkflowGuides_Model_Execution::log('class-evaluation-subflow', array(
            'subject' => $told ? 'Class Evaluation for ' . implode(', ', $told) : ($bad ? 'Class Evaluation not sent' : 'No Class Evaluation due'),
            'trigger' => 'Scheduled job (18:30 and 22:30)', 'started' => $t0,
        ), array(
            'publish' => $published,
            'check'   => $runIds ? array('ok', count($runIds) . ' ended class(es) with feedback') : array('skip', 'No ended class has new feedback'),
            'email'   => $bad ? array('error', 'Not sent for ' . implode(', ', $bad) . ($told ? '; sent for ' . implode(', ', $told) : ''))
                : ($told ? array('ok', 'Sent for ' . implode(', ', $told)) : array('skip', 'None due')),
        ));
        Mage::log(sprintf('Class evaluation emails complete — sent:%d (classes:%d)', $sent, count($runIds)), Zend_Log::INFO, self::LOG_FILE);
    }

    /**
     * Approve every pending class-feedback review of 3 stars or more on average
     * whose class has reached its last day (site-local date), then refresh the
     * product rating summaries and the course page cache. A lower one stays
     * Pending for staff (it is still in the trainer's email). Reviews from the
     * storefront "Write Your Own Review" form are not linked to a class and are
     * left for moderation.
     *
     * @return int[] reviews published, reviews waiting for staff
     */
    public function publishReviews()
    {
        $resource = Mage::getSingleton('core/resource');
        $read     = $resource->getConnection('core_read');
        $write    = $resource->getConnection('core_write');
        $today    = Mage::getModel('core/date')->date('Y-m-d');

        $rows = $read->fetchAll(
            "SELECT r.review_id, r.entity_pk_value AS product_id,
                    (SELECT AVG(v.value) FROM `" . $resource->getTableName('rating_option_vote') . "` v WHERE v.review_id = r.review_id) AS average
               FROM `" . $resource->getTableName('mmd_feedback_review_run') . "` l
               JOIN `" . $resource->getTableName('review') . "` r ON r.review_id = l.review_id
               JOIN `" . $resource->getTableName('course_runs') . "` cr ON cr.run_id = l.run_id
              WHERE r.status_id = ?
                AND DATE(COALESCE(cr.course_end_date, cr.course_start_date)) <= ?
                AND " . $this->_endedSql($today),
            array(Mage_Review_Model_Review::STATUS_PENDING, $today)
        );
        $waiting = count($rows);
        $rows    = array_filter($rows, function ($r) { return (float) $r['average'] >= MMD_Reviews_Helper_Data::COURSE_PAGE_MIN_STARS; });
        $waiting -= count($rows);
        if (!$rows) return array(0, $waiting);

        $ids = array_map('intval', array_column($rows, 'review_id'));
        $write->update(
            $resource->getTableName('review'),
            array('status_id' => Mage_Review_Model_Review::STATUS_APPROVED),
            array('review_id IN (?)' => $ids, 'status_id = ?' => Mage_Review_Model_Review::STATUS_PENDING)
        );

        $byProduct = array();
        foreach ($rows as $r) $byProduct[(int)$r['product_id']] = (int)$r['review_id'];
        foreach ($byProduct as $productId => $reviewId) {
            Mage::getModel('review/review')->load($reviewId)->aggregate();
            Mage::app()->cleanCache(array(Mage_Catalog_Model_Product::CACHE_TAG . '_' . $productId));
        }

        Mage::log(sprintf('Class reviews published — reviews:%d courses:%d', count($ids), count($byProduct)), Zend_Log::INFO, self::LOG_FILE);
        return array(count($ids), $waiting);
    }

    /**
     * Recipients, subject and HTML body for one class. The trainer is the
     * To; with no trainer email on file the site's staff receive it directly.
     *
     * @param array $run       MMD_FeedbackForm_Helper_Data::loadRun()
     * @param array $responses MMD_FeedbackForm_Helper_Data::responsesForRun()
     * @param array $site      one entry of $_sites
     * @return array { to: string[], cc: string[], subject: string, body: string }
     */
    public function buildMail(array $run, array $responses, array $site)
    {
        $trainer = Mage::helper('mmd_rolemanager/trainer')->resolveRunTrainer($run);
        $email   = $trainer ? strtolower(trim((string)$trainer['email'])) : '';
        $name    = $trainer ? trim((string)$trainer['name']) : '';
        if ($email !== '' && Zend_Validate::is($email, 'EmailAddress')) {
            $to = array($email);
            $cc = array_values(array_diff($site['cc'], $to));
        } else {
            $to   = $site['cc'];
            $cc   = array();
            $name = $name !== '' ? $name . ' (no email on file)' : '';
        }

        $e  = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
        $q  = Mage::helper('mmd_feedbackform')->questions();
        $p  = '<p style="margin:0 0 18px;">';
        $body = $p . 'Hello ' . $e($name !== '' ? $name : 'Team') . ',</p>'
              . $p . 'You have received evaluation feedback for the ' . $e($run['course_title'])
              . ' course (Code: ' . $e($run['course_sku']) . ').</p>';

        $n = 0;
        foreach ($q['ratings'] as $ratingId => $label) {
            if (isset($this->_ratingLabels[$ratingId])) $label = $this->_ratingLabels[$ratingId];
            $lines = '';
            foreach ($responses as $i => $r) {
                if (isset($r['stars'][$ratingId])) {
                    $lines .= '<br>&nbsp;Learner ' . ($i + 1) . ': ' . (int)$r['stars'][$ratingId] . '/5';
                }
            }
            $body .= $p . (++$n) . '. ' . $e($label) . ':' . ($lines !== '' ? $lines : '<br>&nbsp;No ratings') . '</p>';
        }

        $lines = '';
        foreach ($responses as $i => $r) {
            if ($r['detail'] !== '') {
                $lines .= '<br>&nbsp;' . ($i + 1) . '. ' . nl2br($e($r['detail']));
            }
        }
        $body .= $p . 'Feedback from learners:' . ($lines !== '' ? $lines : '<br>&nbsp;No comments') . '</p>'
               . '<p style="margin:0;">Best regards,<br>' . $e($site['sign']) . '</p>';

        return array(
            'to'      => $to,
            'cc'      => $cc,
            'subject' => $site['prefix'] . 'Class Evaluation - ' . $run['course_title'] . ' (' . $run['class_id'] . ')',
            'body'    => '<div style="font-family:Arial,sans-serif;font-size:14px;line-height:1.5;color:#1f2937;">' . $body . '</div>',
        );
    }

    protected function _send(array $to, array $cc, $subject, $body, $fromName)
    {
        $gmail = Mage::helper('mmd_email/gmail');
        if ($gmail->isConfigured()) {
            $gmail->send(implode(', ', $to), $subject, $body, $fromName, $cc);
            return;
        }

        $mail = new Zend_Mail('UTF-8');
        foreach ($to as $addr) $mail->addTo($addr);
        foreach ($cc as $addr) $mail->addCc($addr);
        $mail->setFrom(Mage::getStoreConfig('trans_email/ident_general/email') ?: 'noreply@tertiarycourses.com.sg', $fromName)
             ->setSubject($subject)
             ->setBodyHtml($body)
             ->send();
    }
}
