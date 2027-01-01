<?php
/**
 * Class Withdrawal workflow (user request 2026-12-21; drawn on Agentic Workflows → Training →
 * Withdrawal, MMD_WorkflowGuides_Helper_Data::_withdrawalGuide; change both together). The twin of
 * the Class Reschedule workflow, whose service this one extends (LMS call, empty-class cancel,
 * Google Calendar job).
 *
 * Every request of the Withdrawal Form (/class-withdrawal.html) is a mmd_refund_lead row; its status
 * ends as success once the learner is off the class.
 *
 *   WSQ / CASL / IBF (TGS-): the request goes to the LMS (ai-lms-tms POST /api/external/withdrawal-request),
 *     which takes the learner off the class (so off its Admin Calendar) and its Google Calendar events,
 *     cancels the class and removes its calendar events when nobody is left in it, and keeps the
 *     record of the request (Admin → Reschedule & Cancel → Website requests). The row here is the
 *     copy that is sent, and sent again while the LMS has not answered.
 *   Non-WSQ (C code): done and recorded here. The learner's roster row is removed; a class with nobody
 *     left is removed (so it leaves the Admin Calendar) with its Google Calendar events.
 *   Both: an alert To the Finance team, Cc the Operations team, with whether a refund is needed, the
 *     refund amount, what the order says and the class details; one email to the learner once they are
 *     off the class. No money moves here: Finance makes the refund.
 *   The learner's email (user request 2027-01-02): for a WSQ class the LMS sends it when its answer says
 *     learnerEmail = tms, because only the LMS knows every number it cancelled (enrolment ID, invoices,
 *     grant, SkillsFuture Credit claim). Otherwise, and for every non-WSQ class, this site sends
 *     CONFIRM_TEMPLATE, so the learner gets exactly one email whichever system is deployed first.
 *
 * Google is never called from the learner's request: the calendar work is noted on the row
 * (gcal_cleanup) and the every-minute job does it, always with sendUpdates=none (Google emails nobody).
 */
class MMD_Refund_Model_Service extends MMD_Reschedule_Model_Service
{
    const WITHDRAW_ENDPOINT = '/api/external/withdrawal-request';
    const CONFIRM_TEMPLATE  = 'Class Withdrawal Confirmation';
    const LOG_FILE          = 'withdrawal.log';
    const WORKFLOW          = 'class-withdrawal';
    /** Who is alerted on a Singapore site with no Finance / Operations team set (Company Setting → Teams). */
    const FALLBACK_TO       = 'tansc@tertiaryinfotech.com,zulaikha@tertiaryinfotech.com';
    const FALLBACK_CC       = 'angch@tertiaryinfotech.com';

    protected $_leadModel = 'mmd_refund/lead';

    /* ------------------------------------------------------------------ what the form offers */

    /**
     * The learner's classes that have not started (non-WSQ from this site, WSQ from the LMS), each
     * with what its order says: order number, this learner's share of it and the payment option.
     */
    public function classes($email)
    {
        $out = array();
        try {
            $out = $this->nonWsqClasses($email);
        } catch (Exception $e) {
            Mage::logException($e);
        }
        try {
            $out = array_merge($out, $this->wsqClasses($email));
        } catch (Exception $e) {
            Mage::logException($e);
        }
        foreach ($out as &$c) {
            unset($c['targets']);
            $facts = $this->orderFacts($email, $c['course_sku'], $c['course_start_date']);
            $c['order_ref']    = $facts ? $facts['order_ref'] : '';
            $c['order_amount'] = $facts ? $facts['amount'] : '';
        }
        unset($c);
        return $out;
    }

    /**
     * The learner's order for a course: the newest live order of that course code placed with this
     * email or naming it as a learner; the one whose Course Date is the class's start date when there
     * are several. Read only.
     * @return array|null order_ref, amount (this learner's share), paid (paid on record), method
     */
    public function orderFacts($email, $sku, $startDate)
    {
        $email = strtolower(trim((string) $email));
        $sku   = trim((string) $sku);
        if ($email === '' || $sku === '') {
            return null;
        }
        try {
            $res  = Mage::getSingleton('core/resource');
            $rows = $res->getConnection('core_read')->fetchAll(
                'SELECT o.increment_id, o.grand_total, o.total_paid, o.order_currency_code, o.total_item_count,
                        i.qty_ordered, i.row_total_incl_tax, i.discount_amount, i.product_options, p.method
                   FROM `' . $res->getTableName('sales_flat_order_item') . '` i
                   JOIN `' . $res->getTableName('sales_flat_order') . '` o ON o.entity_id = i.order_id
                   LEFT JOIN `' . $res->getTableName('sales_flat_order_payment') . "` p ON p.parent_id = o.entity_id
                  WHERE i.parent_item_id IS NULL AND (i.sku = ? OR i.sku LIKE ?)
                    AND o.state NOT IN ('canceled', 'closed')
                    AND (LOWER(o.customer_email) = ? OR LOWER(i.product_options) LIKE ?)
                  ORDER BY o.entity_id DESC LIMIT 10",
                array($sku, $sku . '-%', $email, '%' . str_replace(array('%', '_'), array('\%', '\_'), $email) . '%')
            );
            if (!$rows) {
                return null;
            }
            $pick   = $rows[0];
            $parser = Mage::getModel('mmd_rolemanager/courseRunEnrolmentService');
            $start  = substr((string) $startDate, 0, 10);
            foreach (count($rows) > 1 ? $rows : array() as $r) {
                $opts = @unserialize((string) $r['product_options']);
                foreach (is_array($opts) && !empty($opts['options']) ? (array) $opts['options'] : array() as $o) {
                    $range = isset($o['value']) ? $parser->_parseDate((string) $o['value']) : null;
                    if (is_array($range) && !empty($range[0]) && $range[0] === $start) {
                        $pick = $r;
                        break 2;
                    }
                }
            }
            $qty   = max(1, (int) round((float) $pick['qty_ordered']));
            $share = (int) $pick['total_item_count'] === 1
                ? (float) $pick['grand_total'] / $qty
                : ((float) $pick['row_total_incl_tax'] - (float) $pick['discount_amount']) / $qty;
            $cur   = (string) $pick['order_currency_code'];
            $title = (string) Mage::getStoreConfig('payment/' . $pick['method'] . '/title');
            return array(
                'order_ref' => (string) $pick['increment_id'],
                'amount'    => trim($cur . ' ' . number_format(max(0, $share), 2)),
                'paid'      => trim($cur . ' ' . number_format((float) $pick['total_paid'], 2)),
                'method'    => $title !== '' ? $title : (string) $pick['method'],
            );
        } catch (Exception $e) {
            Mage::logException($e);
            return null;
        }
    }

    /** Is an amount the learner typed ("S$500.00", "500") more than nothing? */
    public function refundNeeded($amount)
    {
        return (float) preg_replace('/[^0-9.]/', '', (string) $amount) > 0;
    }

    /* ------------------------------------------------------------------ carrying out a request */

    /**
     * Carry out one request and record the outcome on its row. Never throws.
     * @return string the row's status: success, pending (the LMS did not answer: sent again every hour),
     *                failed or new (left for staff)
     */
    public function process(Mage_Core_Model_Abstract $lead)
    {
        if ($lead->getStatus() === 'success') {
            return 'success';
        }
        $t0 = microtime(true);
        try {
            $status = $lead->getIsWsq() ? $this->_withdrawWsq($lead) : $this->_withdrawNonWsq($lead);
        } catch (Exception $e) {
            Mage::logException($e);
            $this->_record($lead, 'failed', 'Could not be completed: ' . $e->getMessage());
            $status = 'failed';
        }
        Mage::log('request ' . $lead->getId() . ' ' . $lead->getCourseCode() . ' ' . $lead->getEmail() . ': '
            . $status . ' - ' . $lead->getResultNote(), null, self::LOG_FILE);
        $byLms     = $status === 'success' && $lead->getEmailedByLms();
        $confirmed = $status === 'success' && !$byLms ? (bool) $this->sendConfirmation($lead) : null;
        $steps     = $this->_outcomeSteps($lead, $confirmed);
        if ($byLms) {
            $steps['confirm'] = array('ok', 'Sent by the LMS, with everything that was cancelled and its number');
        }
        $this->_execution($lead, $steps, $t0);
        return $status;
    }

    /**
     * Non-WSQ: the learner's roster row is removed here (off the Admin Calendar); a class with nobody
     * left is cancelled, and the every-minute job removes its Google Calendar events and emails its
     * trainer (user rule 2026-12-21).
     */
    protected function _withdrawNonWsq(Mage_Core_Model_Abstract $lead)
    {
        $res   = Mage::getSingleton('core/resource');
        $write = $res->getConnection('core_write');
        $runs  = $res->getTableName('course_runs');
        $enrol = $res->getTableName('course_run_enrolments');
        $email = strtolower(trim((string) $lead->getEmail()));

        $run = $write->fetchRow("SELECT * FROM `$runs` WHERE run_id = ?", array((int) $lead->getRunId()));
        if (!$run || !preg_match('/^C\d/i', (string) $run['course_sku'])) {
            return $this->_record($lead, 'new', 'No class to take the learner off: staff to withdraw by hand');
        }
        if ($run['course_start_date'] <= $this->_today()) {
            return $this->_record($lead, 'new', 'The class has already started: staff to decide the withdrawal');
        }
        $row = $write->fetchRow("SELECT * FROM `$enrol` WHERE run_id = ? AND learner_email = ?", array((int) $run['run_id'], $email));
        if (!$row) {
            return $this->_record($lead, 'failed', 'The learner is not in class ' . $run['class_id']);
        }
        $write->delete($enrol, array('enrolment_id = ?' => (int) $row['enrolment_id']));

        $note    = 'Removed from class ' . $run['class_id'] . ' (off the Admin Calendar).';
        $cleanup = array('guest' => array('run_id' => (int) $run['run_id'], 'email' => $email));
        $left    = (int) $write->fetchOne("SELECT COUNT(*) FROM `$enrol` WHERE run_id = ?", array((int) $run['run_id']));
        if ($left === 0) {
            $notice = $this->_trainerNotice($run);   // read before the class row goes
            if ($this->_cancelClass($run)) {
                $note   .= ' Class ' . $run['class_id'] . ' had no learner left and was cancelled'
                    . $this->_trainerNoticeNote($notice) . '.';
                $cleanup = array('events' => array('run_id' => (int) $run['run_id'], 'event_id' => (string) $run['gcal_event_id'], 'class_id' => (string) $run['class_id']),
                    'trainer' => $notice);
            } else {
                $note .= ' Class ' . $run['class_id'] . ' has no learner left; it is kept because it is linked to the LMS or the calendar import.';
            }
        }
        $lead->setClassRef((string) $run['class_id'])
            ->setCourseStartDate((string) $run['course_start_date'])
            ->setCourseEndDate((string) $run['course_end_date'])
            ->setGcalCleanup(json_encode($cleanup));
        return $this->_record($lead, 'success', $note);
    }

    /** WSQ: the LMS takes the learner off the class, cancels an emptied class and keeps the record. */
    protected function _withdrawWsq(Mage_Core_Model_Abstract $lead)
    {
        $answer = $this->_lms('POST', array('dryRun' => false, 'tmsEmailsLearner' => true, 'request' => array(
            'sourceSite'          => (string) $lead->getStoreCode(),
            'sourceId'            => (int) $lead->getId(),
            'learnerName'         => (string) $lead->getName(),
            'learnerEmail'        => (string) $lead->getEmail(),
            'learnerPhone'        => (string) $lead->getTelephone(),
            'nric'                => (string) $lead->getNric(),
            'courseCode'          => (string) $lead->getCourseCode(),
            'courseTitle'         => (string) $lead->getCourse(),
            'currentRunId'        => (string) $lead->getRunId(),
            'orderRef'            => (string) $lead->getOrderRef(),
            'netAmountPaid'       => (string) $lead->getNetAmountPaid(),
            'skillsfutureClaimed' => (string) $lead->getSkillsfutureClaimed(),
            'refundAmount'        => (string) $lead->getRefundAmount(),
            'reason'              => (string) $lead->getMessage(),
            'submittedAt'         => (string) $lead->getCreatedAt(),
        )), self::LMS_TIMEOUT_SECS, self::WITHDRAW_ENDPOINT);
        $json = $answer['json'];
        $lead->setLmsAttempts((int) $lead->getLmsAttempts() + 1)->setLmsResponse(mb_substr((string) $answer['raw'], 0, 4000));

        if ($answer['off']) {
            $lead->setLmsStatus('pending_push');
            return $this->_record($lead, 'new', 'This site has no LMS connection: staff to withdraw the learner in the LMS');
        }
        if ($answer['status'] === 200 && is_array($json) && !empty($json['success'])) {
            $lead->setLmsStatus('pushed');
            $summary = isset($json['summary']) ? (string) $json['summary'] : '';
            if (!empty($json['removed'])) {
                // Not a column: read by process() in this same request.
                $lead->setEmailedByLms(isset($json['learnerEmail']) && $json['learnerEmail'] === 'tms');
                return $this->_record($lead, 'success', $summary !== '' ? $summary : 'Removed from the class in the LMS.');
            }
            // Recorded in the LMS, nobody taken off a class (the learner typed the course details).
            return $this->_record($lead, 'new', 'Recorded in the LMS. ' . ($summary !== '' ? $summary : 'Staff to withdraw the learner in the LMS.'));
        }
        // The LMS answered and refused (class started, learner attended, not in the class): a person has to look.
        if ($answer['status'] >= 400 && $answer['status'] < 500 && is_array($json)) {
            $lead->setLmsStatus('failed');
            $why = !empty($json['blockers']) ? implode('; ', (array) $json['blockers']) : (isset($json['error']) ? (string) $json['error'] : 'HTTP ' . $answer['status']);
            return $this->_record($lead, 'failed', 'The LMS did not take the learner off the class: ' . $why);
        }
        // No answer (connection, timeout, 5xx): the LMS's step is safe to ask for again, so it is sent again every hour.
        $lead->setLmsStatus('pending_push');
        $gaveUp = (int) $lead->getLmsAttempts() >= self::LMS_MAX_ATTEMPTS;
        return $this->_record($lead, $gaveUp ? 'failed' : 'pending',
            'The LMS did not answer (' . ($answer['error'] ?: 'HTTP ' . $answer['status']) . ')' . ($gaveUp ? '' : ': sent again every hour'));
    }

    /* ------------------------------------------------------------------ emails */

    /** The course's page on this site, for a learner who wants another date; '' when it is not on sale. */
    protected function _courseUrl($sku)
    {
        try {
            $store = Mage::app()->getDefaultStoreView();
            $id    = (int) Mage::getModel('catalog/product')->getIdBySku(trim((string) $sku));
            if (!$id || !$store) return '';
            $product = Mage::getModel('catalog/product')->setStoreId($store->getId())->load($id);
            if ((int) $product->getStatus() !== Mage_Catalog_Model_Product_Status::STATUS_ENABLED || !$product->getUrlKey()) return '';
            // The request path, not getProductUrl(): this also runs from the admin and from cron.
            $path = Mage::getResourceModel('core/url_rewrite')->getRequestPathByIdPath('product/' . $id, $store);
            return $path ? $store->getBaseUrl(Mage_Core_Model_Store::URL_TYPE_LINK) . ltrim($path, '/') : '';
        } catch (Exception $e) {
            Mage::logException($e);
            return '';
        }
    }

    /** The learner's confirmation once they are off the class, when the LMS does not send it. */
    public function sendConfirmation(Mage_Core_Model_Abstract $lead)
    {
        try {
            $id = Mage::getModel('core/email_template')->loadByCode(self::CONFIRM_TEMPLATE)->getId();
            if (!$id) {
                Mage::log('template "' . self::CONFIRM_TEMPLATE . '" not found', null, self::LOG_FILE);
                return false;
            }
            $tpl = Mage::getModel('core/email_template');
            $tpl->setDesignConfig(array('area' => 'frontend', 'store' => Mage::app()->getDefaultStoreView()->getId()));
            $esc = Mage::helper('core');
            // NOTE: never name these vars 'name' / 'email': core send() overwrites them (see MMD_LeadMail).
            $tpl->sendTransactional($id, Mage::getStoreConfig('contacts/email/sender_email_identity') ?: 'general',
                (string) $lead->getEmail(), (string) $lead->getName(), array(
                    'learner_name' => $esc->escapeHtml((string) $lead->getName()),
                    'course_title' => $esc->escapeHtml((string) $lead->getCourse()),
                    'course_code'  => $esc->escapeHtml((string) $lead->getCourseCode()),
                    'class_date'   => $esc->escapeHtml($this->dateRange($lead->getCourseStartDate(), $lead->getCourseEndDate())),
                    'class_id'     => $esc->escapeHtml((string) ($lead->getClassRef() ?: $lead->getRunId())),
                    'order_ref'    => $esc->escapeHtml((string) $lead->getOrderRef()),
                    'paid_text'    => $esc->escapeHtml((string) $lead->getNetAmountPaid()),
                    'course_url'   => $esc->escapeHtml($this->_courseUrl($lead->getCourseCode())),
                    'refund_text'  => $esc->escapeHtml($this->refundNeeded($lead->getRefundAmount()) ? (string) $lead->getRefundAmount() : 'None'),
                    'store_name'   => $esc->escapeHtml((string) Mage::getStoreConfig('general/store_information/name')),
                ));
            return (bool) $tpl->getSentSuccess();
        } catch (Exception $e) {
            Mage::logException($e);
            return false;
        }
    }

    /**
     * The alert for every withdrawal: To the Finance team, Cc the Operations team. It says whether a
     * refund is needed, the refund amount, what the order says and the class details.
     */
    public function notifyStaff(Mage_Core_Model_Abstract $lead)
    {
        $teams  = Mage::helper('mmd_email/teams');
        $labels = array('new' => 'Received: staff to withdraw the learner', 'pending' => 'Waiting for the LMS',
            'failed' => 'Failed: the learner is still in the class', 'success' => 'Done: the learner is off the class');
        $status = (string) $lead->getStatus();
        $refund = $this->refundNeeded($lead->getRefundAmount());
        return $this->_alerted($lead, Mage::helper('mmd_leadmail')->notify(
            $refund ? 'Class Withdrawal: refund of ' . $lead->getRefundAmount() . ' requested' : 'Class Withdrawal: no refund requested',
            $lead->getName(), $lead->getEmail(), $lead->getTelephone(), array(
                array('Refund needed', $refund ? 'Yes' : 'No refund requested'),
                array('Amount to Refund', $lead->getRefundAmount()),
                array('Net Amount Paid (learner)', $lead->getNetAmountPaid()),
                array('SkillsFuture Claimed Amount', $lead->getSkillsfutureClaimed()),
                array('Order / Invoice No.', $lead->getOrderRef()),
                array('Order amount for this learner', $lead->getOrderAmount()),
                array('Paid on record for the order', $lead->getOrderPaid()),
                array('Payment option', $lead->getPaymentMethod()),
                array('Course Title', $lead->getCourse()),
                array('Course Code', $lead->getCourseCode()),
                array('Class', $lead->getClassRef() ?: $lead->getRunId()),
                array('Class dates', $this->dateRange($lead->getCourseStartDate(), $lead->getCourseEndDate())),
                array('NRIC', $lead->getNric()),
                array('Status', isset($labels[$status]) ? $labels[$status] : $status),
                array('What happened', $lead->getResultNote()),
            ), $lead->getMessage(),
            $teams->emails('finance') ?: explode(',', self::FALLBACK_TO),
            $teams->emails('operations') ?: explode(',', self::FALLBACK_CC)));
    }

    /* ------------------------------------------------------------------ jobs */

    /** Every hour: WSQ requests the LMS has not answered yet (status pending), the last 7 days. */
    public function retryLms()
    {
        $leads = Mage::getModel($this->_leadModel)->getCollection()
            ->addFieldToFilter('status', 'pending')
            ->addFieldToFilter('is_wsq', 1)
            ->addFieldToFilter('created_at', array('gt' => gmdate('Y-m-d H:i:s', time() - 7 * 86400)))
            ->setPageSize(20);
        $out = array();
        foreach ($leads as $lead) {
            $status = $this->process($lead);
            if ($status !== 'pending') $this->notifyStaff($lead);   // the outcome, to Finance and Operations
            $out[]  = $lead->getId() . ':' . $status;
        }
        return $out ? 'withdrawals ' . implode(' ', $out) : 'no withdrawal to send';
    }
}
