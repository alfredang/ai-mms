<?php
/**
 * Affiliate Marketing - shared reads/writes for the tracking route, the admin page, the
 * affiliate portal and the cron. Tables: see migrations/1979-affiliate-marketing.sql.
 *
 * Referral status: registered (booked, class not attended yet) -> attended (commission
 * earned, payable) -> paid (in a payout). cancelled = order cancelled or set by an admin.
 */
class MMD_Affiliate_Helper_Data extends Mage_Core_Helper_Abstract
{
    const COOKIE           = 'tc_aff';
    const COOKIE_DAYS      = 90;
    const LOGIN_CODE_TTL   = 600;   // seconds
    const LOGIN_MAX_GUESS  = 5;
    const LOGIN_RESEND_GAP = 60;    // seconds between codes for one affiliate
    const SESSION_KEY      = 'mmd_affiliate_id';
    const CODE_PATTERN     = '/^[a-z0-9][a-z0-9-]{1,62}[a-z0-9]$/';

    /** Roles that manage affiliates in the admin. */
    public function adminRoles()
    {
        return array('marketing', 'admin', 'training_provider');
    }

    public function statusLabels()
    {
        return array(
            'registered' => 'Registered',
            'attended'   => 'Attended',
            'paid'       => 'Paid',
            'cancelled'  => 'Cancelled',
        );
    }

    // ── DB ───────────────────────────────────────────────────────────────────

    public function table($name)
    {
        return Mage::getSingleton('core/resource')->getTableName($name);
    }

    public function read()
    {
        return Mage::getSingleton('core/resource')->getConnection('core_read');
    }

    public function write()
    {
        return Mage::getSingleton('core/resource')->getConnection('core_write');
    }

    // ── Codes / links / money ────────────────────────────────────────────────

    public function normalizeCode($code)
    {
        $code = strtolower(trim((string) $code));
        $code = preg_replace('/[^a-z0-9-]+/', '-', $code);
        return trim(preg_replace('/-+/', '-', $code), '-');
    }

    public function isValidCode($code)
    {
        return (bool) preg_match(self::CODE_PATTERN, (string) $code);
    }

    /** "Jane Tan" -> "jane-tan-k3x9": a random suffix so codes are not guessable from names. */
    public function generateCode($name)
    {
        $base = substr($this->normalizeCode($name), 0, 24);
        $base = trim($base, '-');
        if (strlen($base) < 2) {
            $base = 'aff';
        }
        for ($i = 0; $i < 5; $i++) {
            $code = $base . '-' . substr(base_convert(bin2hex(random_bytes(4)), 16, 36), 0, 4);
            if (!$this->loadByCode($code, false)) {
                return $code;
            }
        }
        return $base . '-' . bin2hex(random_bytes(4));
    }

    /** The site's own storefront (this install serves one store). */
    public function siteStore()
    {
        return Mage::app()->getDefaultStoreView();
    }

    public function trackingLink($code)
    {
        return $this->siteStore()->getBaseUrl(Mage_Core_Model_Store::URL_TYPE_WEB, true) . 'affiliate-' . $code;
    }

    public function portalUrl()
    {
        return $this->siteStore()->getBaseUrl(Mage_Core_Model_Store::URL_TYPE_LINK, true) . 'affiliate/account/';
    }

    public function currencyCode()
    {
        return (string) $this->siteStore()->getBaseCurrencyCode();
    }

    public function money($amount)
    {
        return $this->currencyCode() . ' ' . number_format((float) $amount, 2);
    }

    /** A UTC datetime/date from the DB, shown in the site's timezone. */
    public function formatDate($value, $withTime = false)
    {
        if (!$value || strpos((string) $value, '0000') === 0) {
            return '';
        }
        if (strlen((string) $value) === 10) {   // a plain DATE: no timezone shift
            return date('d M Y', strtotime($value));
        }
        return Mage::getModel('core/date')->date($withTime ? 'd M Y, H:i' : 'd M Y', strtotime($value));
    }

    // ── Affiliates ───────────────────────────────────────────────────────────

    public function loadById($id)
    {
        $row = $this->read()->fetchRow(
            'SELECT * FROM ' . $this->table('mmd_affiliate') . ' WHERE affiliate_id = ?', array((int) $id)
        );
        return $row ?: null;
    }

    public function loadByCode($code, $activeOnly = true)
    {
        $code = $this->normalizeCode($code);
        if ($code === '') {
            return null;
        }
        $row = $this->read()->fetchRow(
            'SELECT * FROM ' . $this->table('mmd_affiliate') . ' WHERE code = ?' . ($activeOnly ? ' AND is_active = 1' : ''),
            array($code)
        );
        return $row ?: null;
    }

    public function loadByEmail($email)
    {
        $email = strtolower(trim((string) $email));
        if ($email === '') {
            return null;
        }
        $row = $this->read()->fetchRow(
            'SELECT * FROM ' . $this->table('mmd_affiliate') . ' WHERE LOWER(email) = ?', array($email)
        );
        return $row ?: null;
    }

    /**
     * Create or update an affiliate. Returns the affiliate_id; throws a user-facing message
     * on bad input.
     */
    public function saveAffiliate(array $in)
    {
        $id    = isset($in['affiliate_id']) ? (int) $in['affiliate_id'] : 0;
        $name  = trim((string) (isset($in['name']) ? $in['name'] : ''));
        $email = strtolower(trim((string) (isset($in['email']) ? $in['email'] : '')));
        $code  = $this->normalizeCode(isset($in['code']) ? $in['code'] : '');
        $amt   = isset($in['commission_amount']) && $in['commission_amount'] !== '' ? (float) $in['commission_amount'] : 50.0;

        if ($name === '') {
            throw new Exception('Name is required.');
        }
        if (!Zend_Validate::is($email, 'EmailAddress')) {
            throw new Exception('A valid email is required (the affiliate signs in with it).');
        }
        if ($amt < 0 || $amt > 100000) {
            throw new Exception('Commission must be between 0 and 100,000.');
        }
        if ($code === '') {
            $existing = $id ? $this->loadById($id) : null;
            $code = $existing ? $existing['code'] : $this->generateCode($name);
        }
        if (!$this->isValidCode($code)) {
            throw new Exception('Referral code: 3-64 characters, lowercase letters, numbers and hyphens.');
        }
        $byCode = $this->loadByCode($code, false);
        if ($byCode && (int) $byCode['affiliate_id'] !== $id) {
            throw new Exception('That referral code is already in use. Pick another.');
        }
        $byEmail = $this->loadByEmail($email);
        if ($byEmail && (int) $byEmail['affiliate_id'] !== $id) {
            throw new Exception('Another affiliate already uses that email.');
        }

        $data = array(
            'name'              => substr($name, 0, 255),
            'email'             => substr($email, 0, 255),
            'phone'             => substr(trim((string) (isset($in['phone']) ? $in['phone'] : '')), 0, 50) ?: null,
            'notes'             => trim((string) (isset($in['notes']) ? $in['notes'] : '')) ?: null,
            'code'              => $code,
            'commission_amount' => round($amt, 2),
        );
        $tbl = $this->table('mmd_affiliate');
        if ($id) {
            $this->write()->update($tbl, $data, array('affiliate_id = ?' => $id));
            return $id;
        }
        $this->write()->insert($tbl, $data);
        return (int) $this->write()->lastInsertId($tbl);
    }

    public function setActive($id, $active)
    {
        $this->write()->update($this->table('mmd_affiliate'), array('is_active' => $active ? 1 : 0),
            array('affiliate_id = ?' => (int) $id));
    }

    public function countClick($id)
    {
        $this->write()->query('UPDATE ' . $this->table('mmd_affiliate') . ' SET clicks = clicks + 1 WHERE affiliate_id = ?',
            array((int) $id));
    }

    /** Every affiliate with its referral counts and money totals. */
    public function affiliatesWithStats()
    {
        $a = $this->table('mmd_affiliate');
        $r = $this->table('mmd_affiliate_referral');
        return $this->read()->fetchAll(
            "SELECT a.*,
                    COUNT(r.referral_id) AS referrals,
                    SUM(r.status IN ('attended','paid')) AS attended,
                    COALESCE(SUM(CASE WHEN r.status = 'attended' THEN r.commission_amount END), 0) AS balance,
                    COALESCE(SUM(CASE WHEN r.status = 'paid' THEN r.commission_amount END), 0) AS paid
               FROM `$a` a
               LEFT JOIN `$r` r ON r.affiliate_id = a.affiliate_id
              GROUP BY a.affiliate_id
              ORDER BY a.is_active DESC, a.created_at DESC"
        );
    }

    /** One affiliate's totals (portal header). */
    public function statsFor($affiliateId)
    {
        $r = $this->table('mmd_affiliate_referral');
        $row = $this->read()->fetchRow(
            "SELECT COUNT(*) AS referrals,
                    SUM(status IN ('attended','paid')) AS attended,
                    COALESCE(SUM(CASE WHEN status = 'attended' THEN commission_amount END), 0) AS balance,
                    COALESCE(SUM(CASE WHEN status = 'paid' THEN commission_amount END), 0) AS paid
               FROM `$r` WHERE affiliate_id = ? AND status <> 'cancelled'",
            array((int) $affiliateId)
        );
        return array(
            'referrals' => (int) $row['referrals'],
            'attended'  => (int) $row['attended'],
            'balance'   => (float) $row['balance'],
            'paid'      => (float) $row['paid'],
        );
    }

    // ── Referrals / payouts ──────────────────────────────────────────────────

    public function referrals($affiliateId = 0, $status = '', $limit = 500)
    {
        $r = $this->table('mmd_affiliate_referral');
        $a = $this->table('mmd_affiliate');
        $where = array('1=1');
        $bind  = array();
        if ((int) $affiliateId) {
            $where[] = 'r.affiliate_id = ?';
            $bind[]  = (int) $affiliateId;
        }
        if ($status !== '' && isset($this->statusLabels()[$status])) {
            $where[] = 'r.status = ?';
            $bind[]  = $status;
        }
        return $this->read()->fetchAll(
            "SELECT r.*, a.name AS affiliate_name, a.code AS affiliate_code
               FROM `$r` r JOIN `$a` a ON a.affiliate_id = r.affiliate_id
              WHERE " . implode(' AND ', $where) . '
              ORDER BY r.created_at DESC, r.referral_id DESC
              LIMIT ' . (int) $limit,
            $bind
        );
    }

    /** Admin status change. A paid referral is locked (it belongs to a payout). */
    public function setReferralStatus($referralId, $status)
    {
        if (!in_array($status, array('registered', 'attended', 'cancelled'), true)) {
            throw new Exception('Unknown status.');
        }
        $r   = $this->table('mmd_affiliate_referral');
        $row = $this->read()->fetchRow("SELECT * FROM `$r` WHERE referral_id = ?", array((int) $referralId));
        if (!$row) {
            throw new Exception('Referral not found.');
        }
        if ($row['status'] === 'paid') {
            throw new Exception('This referral is already paid out and cannot be changed.');
        }
        $data = array('status' => $status);
        if ($status === 'attended' && !$row['attended_at']) {
            $data['attended_at'] = gmdate('Y-m-d H:i:s');
        }
        $this->write()->update($r, $data, array('referral_id = ?' => (int) $referralId));
    }

    public function payouts($affiliateId = 0)
    {
        $p = $this->table('mmd_affiliate_payout');
        $a = $this->table('mmd_affiliate');
        return $this->read()->fetchAll(
            "SELECT p.*, a.name AS affiliate_name
               FROM `$p` p JOIN `$a` a ON a.affiliate_id = p.affiliate_id"
            . ((int) $affiliateId ? ' WHERE p.affiliate_id = ' . (int) $affiliateId : '') .
            ' ORDER BY p.paid_at DESC, p.payout_id DESC'
        );
    }

    /**
     * Pay every attended, unpaid referral of one affiliate in a single payout.
     * Returns the payout row; throws when there is nothing to pay.
     */
    public function recordPayout($affiliateId, $paidAt, $reference, $note, $adminId)
    {
        $affiliateId = (int) $affiliateId;
        if (!$this->loadById($affiliateId)) {
            throw new Exception('Affiliate not found.');
        }
        $paidAt = trim((string) $paidAt);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidAt)) {
            $paidAt = Mage::getModel('core/date')->date('Y-m-d');
        }
        $r = $this->table('mmd_affiliate_referral');
        $w = $this->write();
        $w->beginTransaction();
        try {
            $rows = $w->fetchAll(
                "SELECT referral_id, commission_amount FROM `$r`
                  WHERE affiliate_id = ? AND status = 'attended' AND payout_id IS NULL FOR UPDATE",
                array($affiliateId)
            );
            if (!$rows) {
                throw new Exception('Nothing to pay: this affiliate has no attended, unpaid referrals.');
            }
            $amount = 0.0;
            $ids = array();
            foreach ($rows as $row) {
                $amount += (float) $row['commission_amount'];
                $ids[] = (int) $row['referral_id'];
            }
            $w->insert($this->table('mmd_affiliate_payout'), array(
                'affiliate_id'        => $affiliateId,
                'amount'              => round($amount, 2),
                'referral_count'      => count($ids),
                'paid_at'             => $paidAt,
                'reference'           => substr(trim((string) $reference), 0, 128) ?: null,
                'note'                => substr(trim((string) $note), 0, 255) ?: null,
                'created_by_admin_id' => $adminId ? (int) $adminId : null,
            ));
            $payoutId = (int) $w->lastInsertId($this->table('mmd_affiliate_payout'));
            $w->update($r, array('status' => 'paid', 'payout_id' => $payoutId),
                array('referral_id IN (?)' => $ids));
            $w->commit();
        } catch (Exception $e) {
            $w->rollBack();
            throw $e;
        }
        return array('payout_id' => $payoutId, 'amount' => $amount, 'count' => count($ids));
    }

    // ── Portal sign-in: emailed one-time code ────────────────────────────────

    protected function _codeHash($affiliateId, $code)
    {
        return hash('sha256', (int) $affiliateId . '|' . $code . '|' . (string) Mage::getConfig()->getNode('global/crypt/key'));
    }

    /**
     * Email a 6-digit code to an active affiliate. Silently does nothing for an unknown or
     * inactive email, so the form never reveals who is an affiliate.
     */
    public function sendLoginCode($email)
    {
        $email = strtolower(trim((string) $email));
        if (!Zend_Validate::is($email, 'EmailAddress')) {
            throw new Exception('Please enter a valid email address.');
        }
        $aff = $this->loadByEmail($email);
        if (!$aff || !(int) $aff['is_active']) {
            return;
        }
        if ($aff['login_code_sent_at'] && strtotime($aff['login_code_sent_at'] . ' UTC') > time() - self::LOGIN_RESEND_GAP) {
            throw new Exception('A code was sent less than a minute ago. Please check your inbox, or try again shortly.');
        }
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->write()->update($this->table('mmd_affiliate'), array(
            'login_code_hash'       => $this->_codeHash($aff['affiliate_id'], $code),
            'login_code_expires_at' => gmdate('Y-m-d H:i:s', time() + self::LOGIN_CODE_TTL),
            'login_code_attempts'   => 0,
            'login_code_sent_at'    => gmdate('Y-m-d H:i:s'),
        ), array('affiliate_id = ?' => (int) $aff['affiliate_id']));

        $site     = (string) Mage::getStoreConfig('general/store_information/name', $this->siteStore()) ?: 'Tertiary Courses';
        $subject  = 'Your affiliate login code - ' . $site;
        $fromName = (string) Mage::getStoreConfig('trans_email/ident_general/name', $this->siteStore());
        $fromMail = (string) Mage::getStoreConfig('trans_email/ident_general/email', $this->siteStore());
        $bodyHtml =
            '<p>Hi ' . htmlspecialchars($aff['name']) . ',</p>' .
            '<p>Your one-time code for the ' . htmlspecialchars($site) . ' affiliate portal is: '
            . '<strong style="font-size:18px;letter-spacing:2px;">' . $code . '</strong></p>' .
            '<p>This code expires in 10 minutes.<br>If you did not request it, please ignore this email.</p>';
        try {
            $gmail = Mage::helper('mmd_email/gmail');
            if ($gmail && $gmail->isConfigured()) {
                $gmail->send($aff['email'], $subject, $bodyHtml, $fromName);
            } else {
                Mage::getModel('core/email')
                    ->setToEmail($aff['email'])->setToName($aff['name'])
                    ->setSubject($subject)
                    ->setBody(strip_tags(str_replace('<br>', "\n", $bodyHtml)))
                    ->setFromEmail($fromMail)->setFromName($fromName)->setType('text')
                    ->send();
            }
        } catch (Exception $e) {
            Mage::logException($e);
        }
    }

    /** Check a code; returns the affiliate row (single use). Throws a user-facing message. */
    public function verifyLoginCode($email, $code)
    {
        $code = preg_replace('/\D/', '', (string) $code);
        $aff  = $this->loadByEmail($email);
        if (strlen($code) !== 6) {
            throw new Exception('Please enter the 6-digit code from your email.');
        }
        if (!$aff || !(int) $aff['is_active'] || !$aff['login_code_hash']
            || strtotime($aff['login_code_expires_at'] . ' UTC') < time()
            || (int) $aff['login_code_attempts'] >= self::LOGIN_MAX_GUESS) {
            throw new Exception('This code has expired. Please request a new one.');
        }
        $tbl = $this->table('mmd_affiliate');
        if (!hash_equals((string) $aff['login_code_hash'], $this->_codeHash($aff['affiliate_id'], $code))) {
            $this->write()->query("UPDATE `$tbl` SET login_code_attempts = login_code_attempts + 1 WHERE affiliate_id = ?",
                array((int) $aff['affiliate_id']));
            throw new Exception('That code is incorrect. Please check your email and try again.');
        }
        // Single use: only one request can clear the hash.
        $n = $this->write()->update($tbl,
            array('login_code_hash' => null, 'login_code_expires_at' => null, 'last_login_at' => gmdate('Y-m-d H:i:s')),
            array('affiliate_id = ?' => (int) $aff['affiliate_id'], 'login_code_hash = ?' => $aff['login_code_hash']));
        if (!$n) {
            throw new Exception('This code has already been used. Please request a new one.');
        }
        return $aff;
    }
}
