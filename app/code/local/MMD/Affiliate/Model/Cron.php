<?php
/**
 * Affiliate referrals, every 15 minutes (backend only; reads sales tables, never writes them).
 *
 *  1. Orders placed from an affiliate's cart (mmd_affiliate_quote) become referrals, one per
 *     course on the order. Learner = the order's customer (name, email, billing phone), as in
 *     class formation. The affiliate's own bookings are not referrals.
 *  2. A registered referral whose order is cancelled or fully refunded becomes cancelled.
 *  3. A registered referral becomes attended (commission earned) when, for the class the
 *     learner booked (same course + start date in course_runs), the learner has a
 *     certificate, or the class has ended and the learner's attendance is over the
 *     certificate threshold. Classes exist only for C-prefix courses; for a TGS- course the
 *     admin marks the referral attended on the Affiliate Marketing page.
 */
class MMD_Affiliate_Model_Cron
{
    const LOG = 'affiliate.log';

    /** @var MMD_Affiliate_Helper_Data */
    protected $_h;

    public function run()
    {
        $this->_h = Mage::helper('mmd_affiliate');
        $out = array('created' => 0, 'cancelled' => 0, 'attended' => 0);
        try {
            $out['created']   = $this->_createReferrals();
            $out['cancelled'] = $this->_cancelReferrals();
            $out['attended']  = $this->_markAttended();
        } catch (Exception $e) {
            Mage::logException($e);
            Mage::log('affiliate sync failed: ' . $e->getMessage(), null, self::LOG);
        }
        if (array_sum($out)) {
            Mage::log('affiliate sync: ' . json_encode($out), null, self::LOG);
        }
        return $out;
    }

    protected function _createReferrals()
    {
        $h = $this->_h;
        $read = $h->read();
        $orders = $read->fetchAll(
            "SELECT o.entity_id, o.increment_id, o.customer_email, o.customer_firstname, o.customer_lastname,
                    a.affiliate_id, a.email AS affiliate_email, a.commission_amount,
                    (SELECT ba.telephone FROM `{$h->table('sales_flat_order_address')}` ba
                      WHERE ba.parent_id = o.entity_id AND ba.address_type = 'billing' LIMIT 1) AS telephone
               FROM `{$h->table('mmd_affiliate_quote')}` q
               JOIN `{$h->table('mmd_affiliate')}` a ON a.affiliate_id = q.affiliate_id
               JOIN `{$h->table('sales_flat_order')}` o ON o.quote_id = q.quote_id
              WHERE q.created_at > UTC_TIMESTAMP() - INTERVAL 180 DAY
                AND o.state NOT IN ('canceled', 'closed')
                AND NOT EXISTS (SELECT 1 FROM `{$h->table('mmd_affiliate_referral')}` r WHERE r.order_id = o.entity_id)"
        );
        $service = Mage::getModel('mmd_rolemanager/courseRunEnrolmentService');
        $created = 0;
        foreach ($orders as $o) {
            $email = strtolower(trim((string) $o['customer_email']));
            if ($email === '' || $email === strtolower(trim((string) $o['affiliate_email']))) {
                continue;   // no learner, or the affiliate booking for themselves
            }
            $name  = trim($o['customer_firstname'] . ' ' . $o['customer_lastname']);
            $items = $read->fetchAll(
                "SELECT item_id, product_id, sku, name, product_options FROM `{$h->table('sales_flat_order_item')}`
                  WHERE order_id = ? AND parent_item_id IS NULL",
                array((int) $o['entity_id'])
            );
            foreach ($items as $it) {
                $courseDate = $this->_courseDate($it['product_options']);
                $start = null;
                if ($courseDate !== '' && $service) {
                    $dates = $service->_parseDate($courseDate);
                    $start = $dates ? $dates[0] : null;
                }
                $created += $h->write()->query(
                    "INSERT IGNORE INTO `{$h->table('mmd_affiliate_referral')}`
                        (affiliate_id, order_id, order_item_id, order_increment_id, learner_name, learner_email,
                         learner_phone, product_id, course_sku, course_name, course_date, class_start_date,
                         status, commission_amount)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'registered', ?)",
                    array(
                        (int) $o['affiliate_id'], (int) $o['entity_id'], (int) $it['item_id'], $o['increment_id'],
                        substr($name, 0, 255), substr($email, 0, 255), substr((string) $o['telephone'], 0, 50) ?: null,
                        (int) $it['product_id'] ?: null, substr((string) $it['sku'], 0, 64), substr((string) $it['name'], 0, 255),
                        substr($courseDate, 0, 255) ?: null, $start, (float) $o['commission_amount'],
                    )
                )->rowCount();
            }
        }
        return $created;
    }

    /** The "Course Date" custom option value booked on an order item. */
    protected function _courseDate($productOptions)
    {
        $opts = @unserialize((string) $productOptions, array('allowed_classes' => false));
        if (!is_array($opts) || empty($opts['options'])) {
            return '';
        }
        foreach ($opts['options'] as $o) {
            if (isset($o['label']) && trim((string) $o['label']) === 'Course Date') {
                $v = isset($o['print_value']) && (string) $o['print_value'] !== '' ? $o['print_value']
                    : (isset($o['value']) ? $o['value'] : '');
                return trim((string) $v);
            }
        }
        return '';
    }

    protected function _cancelReferrals()
    {
        $h = $this->_h;
        return $h->write()->query(
            "UPDATE `{$h->table('mmd_affiliate_referral')}` r
               JOIN `{$h->table('sales_flat_order')}` o ON o.entity_id = r.order_id
                SET r.status = 'cancelled'
              WHERE r.status = 'registered' AND o.state IN ('canceled', 'closed')"
        )->rowCount();
    }

    protected function _markAttended()
    {
        $h     = $this->_h;
        $read  = $h->read();
        $today = Mage::getModel('core/date')->date('Y-m-d');   // site timezone
        $refs  = $read->fetchAll(
            "SELECT referral_id, product_id, learner_email, class_start_date
               FROM `{$h->table('mmd_affiliate_referral')}`
              WHERE status = 'registered' AND product_id IS NOT NULL
                AND class_start_date IS NOT NULL AND class_start_date <= ?",
            array($today)
        );
        $n = 0;
        foreach ($refs as $ref) {
            $runs = $read->fetchAll(
                "SELECT run_id, course_end_date FROM `{$h->table('course_runs')}` WHERE product_id = ? AND course_start_date = ?",
                array((int) $ref['product_id'], $ref['class_start_date'])
            );
            foreach ($runs as $run) {
                if ($this->_attended((int) $run['run_id'], $run['course_end_date'], $ref['learner_email'], $today)) {
                    $n += $h->write()->update($h->table('mmd_affiliate_referral'),
                        array('status' => 'attended', 'attended_at' => gmdate('Y-m-d H:i:s')),
                        array('referral_id = ?' => (int) $ref['referral_id'], 'status = ?' => 'registered'));
                    break;
                }
            }
        }
        return $n;
    }

    /** Certificate issued, or (class over) attendance above the certificate threshold. */
    protected function _attended($runId, $endDate, $email, $today)
    {
        $h = $this->_h;
        $email = strtolower((string) $email);
        $hasCert = $h->read()->fetchOne(
            "SELECT 1 FROM `{$h->table('mmd_course_run_certificate')}`
              WHERE run_id = ? AND LOWER(learner_email) = ? AND status IN ('issued', 'sent') LIMIT 1",
            array($runId, $email)
        );
        if ($hasCert) {
            return true;
        }
        $cert = Mage::helper('mmd_certificate');
        // Malaysia measures attendance in training minutes; there the certificate is the signal.
        if (!$endDate || $endDate >= $today || Mage::app()->getDefaultStoreView()->getCode() === 'malaysia') {
            return false;
        }
        $present = (int) $h->read()->fetchOne(
            "SELECT COUNT(DISTINCT session_key) FROM `{$h->table('mmd_course_run_attendance')}`
              WHERE run_id = ? AND LOWER(learner_email) = ? AND is_present = 1",
            array($runId, $email)
        );
        if (!$present) {
            return false;
        }
        $run = $cert->loadRun($runId);
        $total = $run ? count(Mage::helper('mmd_attendance')->sessionsForRun($run)) : 0;
        return $cert->meetsAttendance($present, max(1, $total));
    }
}
