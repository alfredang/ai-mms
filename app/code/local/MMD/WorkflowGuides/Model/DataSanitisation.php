<?php
/**
 * Agentic Workflows → Security → Data Sanitisation (user request 2026-12-26), the twin of ai-lms-tms
 * lib/security/dataSanitisation.ts: every Sunday 02:00 (site time) the personal data of every order older
 * than 6 months is masked, in the order and in the copies kept beside it (targets()).
 *
 *   NRIC / FIN / passport   S1234567D     → ****567D
 *   Phone                   +65 9123 4567 → ****4567
 *   Date of birth           1985-03-15    → the date is cleared, its year kept in <column>_year
 *
 * An order counts from the day it was placed. Left alone until a later run: an old order whose class has
 * not finished yet (_openOrders). A class date more than FAR_YEARS ahead is a typing mistake ("21 Dec 2916"),
 * not a class still to come, and holds nothing back. Never masked: trainers, staff.
 *
 * Every lead and enquiry follows the same rule (user request 2027-01-01): course enquiries, corporate,
 * customised, franchise, trainer and job applications, the other lead forms and the old waitlist. A lead counts
 * from the day it came in, or from our last reply to it when that is later. Names and emails stay.
 *
 * It cannot be undone and nothing is copied anywhere first: that is the point. A masked value is left as
 * it is, so a run can be repeated. Rows are written one by one with only the masked columns; a column
 * that MySQL sets by itself on update (created_at of order items) is written back to its own value.
 *
 * Settings: mmd/data_sanitisation/enabled (1), mmd/data_sanitisation/months (6).
 * By hand: php scripts/maintenance/data-sanitisation.php [--apply]. A new table or column that keeps a
 * learner's or a lead's NRIC, phone or date of birth is added to targets().
 */
class MMD_WorkflowGuides_Model_DataSanitisation
{
    const BATCH    = 1000;
    const LOG_FILE = 'data-sanitisation.log';
    const FRONT    = '****';
    const FAR_YEARS = 3;

    /** A Singapore NRIC / FIN, or a Malaysian IC with its dashes, standing alone in any text (not in an email address). */
    const ID_IN_TEXT = '/(?<![A-Za-z0-9_.@*])(?:[STFGM]\d{7}[A-Z]|\d{6}-\d{2}-\d{4})(?![A-Za-z0-9_@])/i';

    public function isEnabled()
    {
        return Mage::getStoreConfigFlag('mmd/data_sanitisation/enabled');
    }

    /** 6 when the setting cannot be read (a stale config cache): never a shorter time by accident. */
    public function months()
    {
        $months = (int) Mage::getStoreConfig('mmd/data_sanitisation/months');
        return $months > 0 ? $months : 6;
    }

    /* ------------------------------------------------------------------ the masks */

    /** One ID number: four stars and the last 4 characters. */
    public static function maskId($value)
    {
        $id = preg_replace('/[\s-]+/', '', (string) $value);
        return strlen($id) > 4 ? self::FRONT . strtoupper(substr($id, -4)) : (string) $value;
    }

    /** Text that may name an ID number: only the ID numbers in it change. */
    public static function maskText($value)
    {
        return preg_replace_callback(self::ID_IN_TEXT, function ($m) { return self::maskId($m[0]); }, (string) $value);
    }

    /** A field that holds ID numbers: every token with 3 or more digits, whatever its form; 4 characters or fewer stay. */
    public static function maskNric($value)
    {
        $value = preg_replace_callback('/(?<![A-Za-z0-9*])[STFGM][\s-]*\d{7}[\s-]*[A-Z](?![A-Za-z0-9])/i',
            function ($m) { return self::maskId($m[0]); }, (string) $value);
        return preg_replace_callback('/(?<![A-Za-z0-9*])[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*/', function ($m) {
            return preg_match('/\d\D*\d\D*\d/', $m[0]) ? self::maskId($m[0]) : $m[0];
        }, $value);
    }

    /** A phone field: the last 4 digits of each number; "ext 123" and placeholders stay. */
    public static function maskPhone($value)
    {
        $value = (string) $value;
        if (strpos($value, "\xEF\xBC") !== false) $value = mb_convert_kana($value, 'as', 'UTF-8');   // typed in full-width digits
        $plain = preg_replace('/[\s().-]+/', '', $value);
        if (preg_match('/^\+?\d{5,}$/', $plain)) {
            return self::FRONT . substr($plain, -4);
        }
        return preg_replace_callback('/\+?\d(?:[\s().-]?\d){4,}/', function ($m) {
            return self::FRONT . substr(preg_replace('/\D+/', '', $m[0]), -4);
        }, $value);
    }

    /**
     * A message or names typed at registration: ID numbers, and Singapore phone numbers standing alone.
     * An 8-digit purchase order, invoice or reference number is not a phone number.
     */
    public static function maskMessage($value)
    {
        $value = self::maskText($value);
        return preg_replace_callback('/(?<![\w.@\/#*-])(?:\+?65[\s-]?)?[689]\d{3}[\s-]?\d{4}(?![\w@\/-]|\.\w)/', function ($m) use ($value) {
            $before = substr($value, max(0, $m[0][1] - 25), min(25, $m[0][1]));
            return preg_match('/\b(p\.?\s?o\.?|purchase|invoice|inv|ref(erence)?|order|quot\w*|uen|claim|acc\w*|vendor|voucher)\b[^,;\n]{0,12}$/i', $before)
                ? $m[0][0] : self::FRONT . substr($m[0][0], -4);
        }, $value, -1, $n, PREG_OFFSET_CAPTURE);
    }

    /** Text about one person: their own phone number (as kept in the phone column beside it), however it is written. */
    public static function maskOwnPhone($value, $phone)
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (strlen($digits) < 7 || strpos((string) $phone, '*') !== false) return (string) $value;
        $tail = implode('[\s().-]*', str_split(substr($digits, -8)));
        return preg_replace('/(?<![\d*])(?:\+\d{1,3}[\s().-]*)?(?:\d{1,4}-?)?' . $tail . '(?!\d)/', self::FRONT . substr($digits, -4), (string) $value);
    }

    /** What a course option asks for, by its label. */
    protected static function _optionKind($label)
    {
        if (preg_match('/birth|\bdob\b/i', $label)) return 'dob';
        if (preg_match('/phone|mobile|contact (no|number)/i', $label)) return 'phone';
        if (preg_match('/message|instruction|name|email|trainee|learner/i', $label)) return 'message';   // "Name as per NRIC" is a name
        return preg_match('/nric|\buin\b|\bfin\b|passport/i', $label) ? 'nric' : 'text';
    }

    /** A date of birth written as text: its year. */
    protected static function _dobYear($value)
    {
        return preg_match('/(?<!\d)(19|20)\d{2}(?!\d)/', (string) $value, $m) ? $m[0] : (string) $value;
    }

    protected static function _maskAs($kind, $value)
    {
        switch ($kind) {
            case 'nric':    return self::maskNric($value);
            case 'phone':   return self::maskPhone($value);
            case 'message': return self::maskMessage($value);
            case 'dob':     return self::_dobYear($value);
            default:        return self::maskText($value);
        }
    }

    /**
     * The saved options of an order item (a PHP-serialised array): each answer by its question's label, the
     * same answer again in the buy request, and any ID number elsewhere. Null when it cannot be read.
     */
    public static function maskOptions($raw)
    {
        $data = @unserialize($raw, array('allowed_classes' => false));
        if (!is_array($data)) {
            return preg_match('/^[aOs]:\d+:/', $raw) ? null : self::maskText($raw);
        }
        $kinds = array();
        foreach (array('options', 'additional_options') as $list) {
            foreach (isset($data[$list]) && is_array($data[$list]) ? $data[$list] : array() as $i => $option) {
                if (!is_array($option)) continue;
                $kind = self::_optionKind(isset($option['label']) ? (string) $option['label'] : '');
                if (isset($option['option_id'])) $kinds[$option['option_id']] = $kind;
                foreach (array('value', 'print_value', 'option_value') as $field) {
                    if (isset($option[$field]) && is_string($option[$field])) {
                        $data[$list][$i][$field] = self::_maskAs($kind, $option[$field]);
                    }
                }
            }
        }
        if (isset($data['info_buyRequest']['options']) && is_array($data['info_buyRequest']['options'])) {
            foreach ($data['info_buyRequest']['options'] as $id => $answer) {
                if (is_string($answer) && isset($kinds[$id])) {
                    $data['info_buyRequest']['options'][$id] = self::_maskAs($kinds[$id], $answer);
                }
            }
        }
        array_walk_recursive($data, function (&$v) { if (is_string($v)) $v = self::maskText($v); });
        return serialize($data);
    }

    /* ------------------------------------------------------------------ where the data is */

    /**
     * Every copy to mask: table, key, label, columns (name => nric | phone | text | message | reply | options |
     * dob; message = typed by the person, reply = written by us: only the person's own number in it), and which
     * rows are old enough. In 'where': :cut = the cutoff as a UTC time, :day = as a date, :far = a class date
     * after it is a typing mistake, {open} = the old orders whose class has not finished. t is the table itself.
     */
    public function targets()
    {
        $oldOrder = 'o.created_at < :cut AND o.entity_id NOT IN ({open})';
        // A person's own record: nothing of theirs is newer than the cutoff.
        $idle = function ($email) {
            return "NOT EXISTS (SELECT 1 FROM {{sales_flat_order}} o WHERE o.customer_email = $email AND (o.created_at >= :cut OR o.entity_id IN ({open})))"
                . " AND NOT EXISTS (SELECT 1 FROM {{course_run_enrolments}} e JOIN {{course_runs}} r ON r.run_id = e.run_id"
                . " WHERE e.learner_email = $email AND COALESCE(r.course_end_date, r.course_start_date) BETWEEN :day AND :far)";
        };
        // An address book entry or a customer's name: neither the account nor anything ordered with its email is newer.
        $idleCustomer = 'c.created_at < :cut AND NOT EXISTS (SELECT 1 FROM {{sales_flat_order}} o'
            . ' WHERE o.customer_id = c.entity_id AND (o.created_at >= :cut OR o.entity_id IN ({open}))) AND ' . $idle('c.email');
        $lead    = 't.created_at < :cut';
        $replied = 't.created_at < :cut AND COALESCE(t.replied_at, t.created_at) < :cut';   // still being answered: wait
        $typed   = array('telephone' => 'phone', 'name' => 'text', 'message' => 'message');
        $sales   = $typed + array('company' => 'text', 'replied_message' => 'reply', 'draft_html' => 'reply');
        return array(
            'items' => array('sales_flat_order_item', 'item_id', 'Course details of old orders', array('product_options' => 'options'),
                'JOIN {{sales_flat_order}} o ON o.entity_id = t.order_id', $oldOrder),
            'address' => array('sales_flat_order_address', 'entity_id', 'Phone numbers of old orders',
                array('telephone' => 'phone', 'fax' => 'phone', 'firstname' => 'text', 'lastname' => 'text', 'company' => 'text', 'postcode' => 'text'),
                'JOIN {{sales_flat_order}} o ON o.entity_id = t.parent_id', $oldOrder),
            'orders' => array('sales_flat_order', 'entity_id', 'Learner details of old orders',
                array('mmd_learner_nric' => 'nric', 'mmd_learner_dob' => 'dob', 'customer_firstname' => 'text', 'customer_lastname' => 'text',
                    'remote_ip' => 'text'),   // one order of Apr 2026 holds an NRIC there
                '', str_replace('o.', 't.', $oldOrder)),
            'grid' => array('sales_flat_order_grid', 'entity_id', 'Order list', array('billing_name' => 'text', 'shipping_name' => 'text'),
                'JOIN {{sales_flat_order}} o ON o.entity_id = t.entity_id', $oldOrder),
            'roster' => array('course_run_enrolments', 'enrolment_id', 'Class rosters',
                array('learner_nric' => 'nric', 'learner_phone' => 'phone', 'learner_name' => 'text'),
                'LEFT JOIN {{course_runs}} r ON r.run_id = t.run_id',
                't.created_at < :cut AND (COALESCE(r.course_end_date, r.course_start_date, DATE(t.created_at)) < :day'
                    . ' OR COALESCE(r.course_end_date, r.course_start_date) > :far)'),
            'customers' => array('customer_address_entity_varchar', 'value_id', 'Address book of learners with no newer order',
                array('value' => 'phone'),
                "JOIN {{eav_attribute}} ea ON ea.attribute_id = t.attribute_id AND ea.attribute_code IN ('telephone', 'fax')"
                    . ' JOIN {{customer_address_entity}} a ON a.entity_id = t.entity_id JOIN {{customer_entity}} c ON c.entity_id = a.parent_id',
                'a.updated_at < :cut AND ' . $idleCustomer),
            'address_names' => array('customer_address_entity_varchar', 'value_id', 'NRICs typed as a name in the address book',
                array('value' => 'text'),
                "JOIN {{eav_attribute}} ea ON ea.attribute_id = t.attribute_id AND ea.attribute_code IN ('firstname', 'lastname', 'company', 'postcode')"
                    . ' JOIN {{customer_address_entity}} a ON a.entity_id = t.entity_id JOIN {{customer_entity}} c ON c.entity_id = a.parent_id',
                'a.updated_at < :cut AND ' . $idleCustomer),
            'customer_names' => array('customer_entity_varchar', 'value_id', 'NRICs typed as a customer name',
                array('value' => 'text'),
                "JOIN {{eav_attribute}} ea ON ea.attribute_id = t.attribute_id AND ea.attribute_code IN ('firstname', 'middlename', 'lastname')"
                    . ' JOIN {{customer_entity}} c ON c.entity_id = t.entity_id', $idleCustomer),
            'accounts' => array('admin_user', 'user_id', 'LMS accounts of learners with no newer order (never trainers or staff)',
                array('nric_fin' => 'nric', 'tel' => 'phone', 'dob' => 'dob'), '',
                "t.created < :cut AND EXISTS (SELECT 1 FROM {{mmd_user_role_map}} m WHERE m.user_id = t.user_id AND m.role_code = 'learner')"
                    . " AND NOT EXISTS (SELECT 1 FROM {{mmd_user_role_map}} m WHERE m.user_id = t.user_id AND m.role_code <> 'learner') AND " . $idle('t.email')),
            'app' => array('mmd_mobile_profile', 'email', 'Mobile app profiles of learners with no newer order', array('phone' => 'phone'), '',
                't.updated_at < :cut AND ' . $idle('t.email')),
            'reschedule' => array('mmd_reschedule_lead', 'lead_id', 'Reschedule requests', array('nric' => 'nric', 'telephone' => 'phone', 'message' => 'message'), '', 't.created_at < :cut'),
            'withdrawal' => array('mmd_refund_lead', 'lead_id', 'Withdrawal and refund requests', array('nric' => 'nric', 'telephone' => 'phone', 'message' => 'message'), '', 't.created_at < :cut'),
            'appeal' => array('mmd_appeal_lead', 'lead_id', 'Assessment appeals', array('nric' => 'nric', 'telephone' => 'phone', 'message' => 'message'), '', 't.created_at < :cut'),
            'affiliate' => array('mmd_affiliate_referral', 'referral_id', 'Affiliate referrals', array('learner_phone' => 'phone'), '', 't.created_at < :cut'),
            'wishlist' => array('wishlist_item_option', 'option_id', 'Course details in old wish lists', array('value' => 'options'),
                'JOIN {{wishlist_item}} w ON w.wishlist_item_id = t.wishlist_item_id', 'w.added_at < :cut'),
            // Leads and enquiries.
            'enquiry' => array('mmd_lead', 'lead_id', 'Course enquiries',
                array('telephone' => 'phone', 'name' => 'text', 'company' => 'text', 'comment' => 'message', 'replied_message' => 'reply', 'draft_html' => 'reply'), '', $replied),
            'corporate' => array('mmd_corporate_lead', 'lead_id', 'Corporate training enquiries', $sales, '', $replied),
            'customised' => array('mmd_customised_lead', 'lead_id', 'Customised training enquiries', $sales, '', $replied),
            'franchise' => array('mmd_franchise_lead', 'lead_id', 'Franchise enquiries', $sales, '', $replied),
            'coursedev' => array('mmd_coursedev_lead', 'lead_id', 'Course developer enquiries', $typed, '', $lead),
            'trainer_lead' => array('mmd_trainer_lead', 'lead_id', 'Trainer applications (not our trainers)', $typed, '', $lead),
            'hiring' => array('mmd_hiring_lead', 'lead_id', 'Job applications', $typed, '', $lead),
            'sctp' => array('mmd_sctp_lead', 'lead_id', 'SCTP enquiries', $typed, '', $lead),
            'wpl' => array('mmd_wpl_lead', 'lead_id', 'Workplace learning enquiries', $typed, '', $lead),
            'feedback' => array('mmd_coursefeedback_lead', 'lead_id', 'Course feedback forms', $typed, '', $lead),
            'waitlist' => array('outofstocknotification', 'outofstocknotification_id', 'Course waitlist', array('phone' => 'phone', 'name' => 'text'), '',
                't.created_time < :cut'),
        );
    }

    /* ------------------------------------------------------------------ the run */

    /** The Sunday job. Throws when a table failed, so the workflow shows Stopped. */
    public function run()
    {
        $result = $this->sanitise(false, 'Sunday 02:00');
        if ($result['errors']) {
            Mage::throwException('Data Sanitisation: ' . implode('; ', $result['errors']));
        }
    }

    /**
     * @param bool $dryRun count what would change, write nothing
     * @return array cutoff, open (old orders left for later), tables (key => label, checked, masked), masked, checked, errors
     */
    public function sanitise($dryRun = true, $trigger = 'By hand')
    {
        $started = microtime(true);
        $out     = array('cutoff' => '', 'open' => 0, 'tables' => array(), 'masked' => 0, 'checked' => 0, 'errors' => array());
        $meta    = array('subject' => 'Data sanitisation', 'trigger' => $trigger, 'started' => $started);
        if (!$dryRun && !$this->isEnabled()) {
            MMD_WorkflowGuides_Model_Execution::log('data-sanitisation', $meta, array('switch' => array('skip', 'Switched off on this site: nothing was masked')));
            return $out;
        }
        $date  = Mage::getModel('core/date');
        $today = $date->date('Y-m-d');
        $out['cutoff'] = $this->_db()->fetchOne('SELECT DATE_SUB(?, INTERVAL ' . $this->months() . ' MONTH)', array($today));
        $cutUtc = $date->gmtDate('Y-m-d H:i:s', $out['cutoff'] . ' 00:00:00');
        $steps  = array('switch' => array('ok', 'On'));
        try {
            $open = $this->_openOrders($cutUtc, $today);
        } catch (Exception $e) {
            // Without this list a class still to come could be masked: stop here.
            Mage::log('open orders: ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
            $out['errors'][] = 'Finding the old orders failed: ' . $e->getMessage();
            if (!$dryRun) MMD_WorkflowGuides_Model_Execution::log('data-sanitisation', $meta, $steps + array('cutoff' => array('error', $e->getMessage())));
            return $out;
        }
        $out['open'] = count($open);
        $steps['cutoff'] = array('ok', 'Orders and enquiries made before ' . $date->date('j M Y', $cutUtc)
            . ($open ? ' · ' . count($open) . ' left for a later run: their class has not finished' : ''));

        $map = array(':cut' => $this->_db()->quote($cutUtc), ':day' => $this->_db()->quote($out['cutoff']),
            ':far' => $this->_db()->quote(self::farDate($today)), '{open}' => implode(',', $open ?: array(0)));
        foreach ($this->targets() as $key => $target) {
            $row = array('label' => $target[2], 'checked' => 0, 'masked' => 0);
            try {
                $note = $this->_sweep($target, $map, $dryRun, $row);
                $steps[$key] = $note !== '' ? array('skip', $note) : array('ok', $this->_count($row));
            } catch (Exception $e) {
                Mage::log($target[0] . ': ' . $e->getMessage(), Zend_Log::ERR, self::LOG_FILE);
                $out['errors'][] = $target[2] . ': ' . $e->getMessage();
                $steps[$key] = array('error', $this->_count($row) . ' · ' . $e->getMessage());
            }
            $out['tables'][$key] = $row;
            $out['masked']  += $row['masked'];
            $out['checked'] += $row['checked'];
        }
        $total = number_format($out['masked']) . ' records sanitised of ' . number_format($out['checked']) . ' checked';
        $steps['end'] = array('ok', $total);
        if (!$dryRun) {
            MMD_WorkflowGuides_Model_Execution::log('data-sanitisation', array('subject' => $total) + $meta, $steps);
            Mage::log($total . ', orders before ' . $out['cutoff'], Zend_Log::INFO, self::LOG_FILE);
        }
        return $out;
    }

    protected function _count(array $row)
    {
        return number_format($row['masked']) . ' masked of ' . number_format($row['checked']) . ' checked';
    }

    /**
     * Old orders that must wait: the last Course Date of an item is today or later (or cannot be read and names
     * this year or a later one), or the learner is on the roster of a class of that course that has not finished
     * (a rescheduled class).
     * @return int[] order ids
     */
    protected function _openOrders($cutUtc, $today)
    {
        $open = array();
        $last = 0;
        do {
            $rows = $this->_db()->fetchAll('SELECT t.item_id, t.order_id, t.product_options FROM ' . $this->_t('sales_flat_order_item')
                . ' t JOIN ' . $this->_t('sales_flat_order') . ' o ON o.entity_id = t.order_id WHERE o.created_at < ? AND t.item_id > ? ORDER BY t.item_id LIMIT ' . self::BATCH,
                array($cutUtc, $last));
            foreach ($rows as $row) {
                $last = $row['item_id'];
                $data = @unserialize((string) $row['product_options'], array('allowed_classes' => false));
                foreach (is_array($data) && isset($data['options']) && is_array($data['options']) ? $data['options'] : array() as $option) {
                    if (stripos(isset($option['label']) ? $option['label'] : '', 'course date') === false) continue;
                    $end = self::classEnd(isset($option['value']) ? $option['value'] : '');
                    if ($end >= $today && $end <= self::farDate($today)) {
                        $open[(int) $row['order_id']] = (int) $row['order_id'];
                    }
                }
            }
        } while (count($rows) === self::BATCH);
        $moved = $this->_db()->fetchCol('SELECT DISTINCT o.entity_id FROM ' . $this->_t('course_runs') . ' r JOIN ' . $this->_t('course_run_enrolments')
            . ' e ON e.run_id = r.run_id JOIN ' . $this->_t('sales_flat_order') . ' o ON o.customer_email = e.learner_email JOIN ' . $this->_t('sales_flat_order_item')
            . ' i ON i.order_id = o.entity_id AND i.product_id = r.product_id WHERE COALESCE(r.course_end_date, r.course_start_date) BETWEEN ? AND ? AND o.created_at < ?',
            array($today, self::farDate($today), $cutUtc));
        foreach ($moved as $id) $open[(int) $id] = (int) $id;
        return array_values($open);
    }

    /** The latest date a real class can have; a later one is a mistyped year. */
    public static function farDate($today)
    {
        return ((int) substr($today, 0, 4) + self::FAR_YEARS) . '-12-31';
    }

    /** The last day named in a Course Date ("28 Jul 2026 - 4 Aug 2026 …") as Y-m-d; the end of its year when only a year can be read; '' when none. */
    public static function classEnd($text)
    {
        $end = '';
        if (preg_match_all('/(\d{1,2})\s*([A-Za-z]{3})[a-z]*\.?,?\s*(20\d{2})/', (string) $text, $all, PREG_SET_ORDER)) {
            foreach ($all as $m) {
                $t = strtotime($m[1] . ' ' . $m[2] . ' ' . $m[3]);
                if ($t) $end = max($end, date('Y-m-d', $t));
            }
        }
        if (preg_match_all('/(?<!\d)20\d{2}(?!\d)/', (string) $text, $years) && max($years[0]) > (int) substr($end, 0, 4)) {
            $end = max($years[0]) . '-12-31';
        }
        return $end;
    }

    /** Mask one target. Returns why it was skipped, or ''. Counts go to $row as they happen. */
    protected function _sweep(array $target, array $map, $dryRun, array &$row)
    {
        list($name, $key, , $cols, $join, $where) = $target;
        $db    = $this->_db();
        $table = Mage::getSingleton('core/resource')->getTableName($name);
        if (!$db->isTableExists($table)) return 'Not used on this site';
        $have = $db->describeTable($table);
        $cols = array_filter($cols, function ($kind, $col) use ($have) {
            return isset($have[$col]) && ($kind !== 'dob' || isset($have[$col . '_year']));
        }, ARRAY_FILTER_USE_BOTH);
        if (!$cols) return 'Not used on this site';

        // created_at of some tables is reset by MySQL on every update: keep it as it is.
        $keep = '';
        foreach ($db->fetchCol("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND EXTRA LIKE '%on update%'", array($table)) as $c) {
            $keep .= ", `$c` = `$c`";
        }
        $filled = array();
        foreach ($cols as $col => $kind) $filled[] = $kind === 'dob' ? "t.`$col` IS NOT NULL" : "t.`$col` <> ''";
        $select = "SELECT t.`$key` AS k, t.`" . implode('`, t.`', array_keys($cols)) . "` FROM `$table` t " . $this->_sql($join, $map)
            . ' WHERE (' . $this->_sql($where, $map) . ') AND (' . implode(' OR ', $filled) . ')';
        $last = null;
        do {
            $rows = $db->fetchAll($select . ($last === null ? '' : " AND t.`$key` > " . $db->quote($last)) . " ORDER BY t.`$key` LIMIT " . self::BATCH);
            $masked = 0;
            if (!$dryRun) $db->beginTransaction();
            try {
                foreach ($rows as $r) {
                    $last = $r['k'];
                    $set  = array();
                    $own  = array_intersect_key($r, array_filter($cols, function ($kind) { return $kind === 'phone'; }));
                    foreach ($cols as $col => $kind) {
                        $old = (string) $r[$col];
                        if ($old === '') continue;
                        if ($kind === 'dob') {
                            $set[$col] = null;
                            $set[$col . '_year'] = substr($old, 0, 4);
                            continue;
                        }
                        $new = $kind === 'options' ? self::maskOptions($old) : self::_maskAs($kind, $old);
                        if ($kind === 'message' || $kind === 'reply') {
                            foreach ($own as $phone) $new = self::maskOwnPhone($new, $phone);
                        }
                        if ($new !== null && $new !== $old) $set[$col] = $new;
                    }
                    if (!$set) continue;
                    if (!$dryRun) {
                        $db->query("UPDATE `$table` SET `" . implode('` = ?, `', array_keys($set)) . "` = ?$keep WHERE `$key` = ?",
                            array_merge(array_values($set), array($r['k'])));
                    }
                    $masked++;
                }
                if (!$dryRun) $db->commit();
            } catch (Exception $e) {
                if (!$dryRun) $db->rollBack();
                throw $e;
            }
            $row['checked'] += count($rows);
            $row['masked']  += $masked;
        } while (count($rows) === self::BATCH);
        return '';
    }

    protected function _sql($sql, array $map)
    {
        $sql = preg_replace_callback('/\{\{(\w+)\}\}/', function ($m) { return $this->_t($m[1]); }, $sql);
        return strtr($sql, $map);
    }

    protected function _db() { return Mage::getSingleton('core/resource')->getConnection('core_write'); }
    protected function _t($name) { return '`' . Mage::getSingleton('core/resource')->getTableName($name) . '`'; }

    /* ------------------------------------------------------------------ a returning learner */

    /**
     * Frontend, eav_collection_abstract_load_before: checkout does not offer a saved address whose phone
     * number is masked, so a returning learner types their number again instead of ordering with ****4567.
     */
    public function hideMaskedAddresses(Varien_Event_Observer $observer)
    {
        $collection = $observer->getEvent()->getCollection();
        if ($collection instanceof Mage_Customer_Model_Resource_Address_Collection
            && Mage::app()->getRequest()->getModuleName() === 'checkout') {
            $collection->addAttributeToFilter('telephone', array('nlike' => '%*%'));
        }
    }
}
