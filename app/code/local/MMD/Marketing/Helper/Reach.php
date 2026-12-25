<?php
/**
 * Hostinger Reach client (MailerLite -> Reach migration, Dec 2026).
 *
 * Reach's public API (developers.hostinger.com, /api/reach/v1) has no
 * scheduling, so MMD_Marketing_Model_Cron_Reach sends each campaign at its slot.
 *
 * Every setting is per site (core_config_data), and nothing runs until
 * mmd_marketing/reach/mode is set:
 *   mode           ''/off = inert; contacts = leads, orders and the API feed this
 *                  site's Reach list, blasts stay on MailerLite; mirror = also send each booked flyer through
 *                  Reach at the MailerLite slot (MailerLite is untouched);
 *                  primary = flyers are booked in Reach ONLY (MailerLite not used)
 *   api_token      Hostinger API token. It carries the WHOLE Hostinger account's
 *                  power, so it must come from an account with no VPS on it.
 *                  Never put it in a migration.
 *   profile_uuid   Reach profile (one sending domain per profile)
 *   segment_uuid   audience: one segment uuid or a comma-separated list (their
 *                  union is sent to); required, a send to all contacts is never made
 *   lead_tag_uuid  optional tag put on form leads mirrored into Reach
 *   sender_name / sender_email  optional; default = the MailerLite sender
 *                  (mmd_marketing/api/from_name, from_email)
 */
class MMD_Marketing_Helper_Reach extends Mage_Core_Helper_Abstract
{
    const API_BASE   = 'https://developers.hostinger.com/api/reach/v1';
    const CFG        = 'mmd_marketing/reach/';
    const UNSUB_TAG  = '{{unsubscribe-link}}';

    /**
     * Never on the newsletter list (user rule 2026-12-18): Singapore government
     * addresses (gov.sg and every *.gov.sg, e.g. swda.gov.sg) and role / system
     * mailboxes. Enforced on every way in (forms, orders, API, import) and by the
     * daily clean-up, which also catches contacts n8n adds straight into Reach.
     */
    public static $JUNK_LOCAL_PARTS = array('admin', 'administrator', 'hello', 'info', 'information',
        'newsletter', 'newsletters', 'contact', 'contactus', 'contact-us', 'contact_us', 'enquiry',
        'enquiries', 'inquiry', 'inquiries', 'inqury', 'postmaster', 'webmaster', 'hostmaster',
        'mailer-daemon', 'abuse', 'test');

    public function mode()
    {
        $m = strtolower(trim((string) Mage::getStoreConfig(self::CFG . 'mode')));
        return in_array($m, array('contacts', 'mirror', 'primary'), true) ? $m : 'off';
    }

    /** True when booked flyers go to Reach instead of MailerLite. */
    public function isPrimary()
    {
        return $this->isEnabled() && $this->mode() === 'primary';
    }

    protected function _cfg($key)
    {
        return trim((string) Mage::getStoreConfig(self::CFG . $key));
    }

    /** True when this site sends through Reach at all. */
    public function isEnabled()
    {
        return $this->mode() !== 'off' && $this->_cfg('api_token') !== '' && $this->_cfg('profile_uuid') !== '';
    }

    public function segmentUuid() { return $this->_cfg('segment_uuid'); }

    /** @return string[] audience segment uuids */
    public function segmentUuids()
    {
        return array_values(array_filter(array_map('trim', explode(',', $this->_cfg('segment_uuid')))));
    }

    public function senderName()
    {
        $v = $this->_cfg('sender_name');
        if ($v !== '') { return $v; }
        $cfg = Mage::helper('mmd_rolemanager')->getMarketingApiConfig();
        return (string) $cfg['from_name'];
    }

    public function senderEmail()
    {
        $v = $this->_cfg('sender_email');
        if ($v !== '') { return $v; }
        $cfg = Mage::helper('mmd_rolemanager')->getMarketingApiConfig();
        return (string) $cfg['from_email'];
    }

    /** Why an address must not be on the list ('gov.sg', 'role', 'invalid'), or null when it may. */
    public static function junkReason($email)
    {
        $email = strtolower(trim((string) $email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { return 'invalid'; }
        list($local, $domain) = explode('@', $email, 2);
        if ($domain === 'gov.sg' || substr($domain, -7) === '.gov.sg') { return 'gov.sg'; }
        if (in_array($local, self::$JUNK_LOCAL_PARTS, true)
            || preg_match('/^(no[-_.]?reply|do[-_.]?not[-_.]?reply)/', $local)) { return 'role'; }
        return null;
    }

    /** One page of profile contacts. @return array(rows, total) */
    public function listContacts(array $query)
    {
        $res = $this->_request('GET', $this->_p('/contacts?' . http_build_query($query)));
        $rows = $this->_data($res);
        return array(is_array($rows) ? $rows : array(), isset($res['meta']['total']) ? (int) $res['meta']['total'] : 0);
    }

    /** Contacts a send segment would reach now. */
    public function segmentCount($uuid)
    {
        $res = $this->_request('GET', $this->_p('/segmentation/segments/' . rawurlencode($uuid) . '/count'));
        return isset($res['count']) ? (int) $res['count'] : (isset($res['data']['count']) ? (int) $res['data']['count'] : null);
    }

    /**
     * Still-subscribed contacts that bounced in one campaign. Reach's "bounced"
     * filter is a preview: it stores nothing. @return array(uuid => email)
     */
    public function bouncedSubscribers($campaignUuid)
    {
        $out  = array();
        $body = array('logic' => 'AND', 'conditions' => array(
            array('attribute' => 'campaigns', 'operator' => 'bounced', 'value' => (string) $campaignUuid),
            array('attribute' => 'subscription_status', 'operator' => 'equals', 'value' => 'subscribed'),
        ));
        for ($page = 1; $page <= 50; $page++) {
            $res  = $this->_request('POST', $this->_p('/segmentation/filters/contacts?per_page=100&page=' . $page), $body);
            $rows = $this->_data($res);
            foreach ($rows as $c) {
                if ((string) $c['subscription_status'] === 'subscribed') { $out[(string) $c['uuid']] = (string) $c['email']; }
            }
            if (count($rows) < 100) { break; }
        }
        return $out;
    }

    public function updateContact($uuid, array $body)
    {
        return $this->_request('PATCH', $this->_p('/contacts/' . rawurlencode($uuid)), $body);
    }

    public function tagContacts($tagUuid, array $contactUuids)
    {
        if (!$contactUuids) { return null; }
        return $this->_request('POST', $this->_p('/tags/' . rawurlencode($tagUuid) . '/contacts'),
            array('contact_uuids' => array_values($contactUuids)));
    }

    /** Bulk-create up to 1,000 contacts with the given tags (Reach queues them). */
    public function bulkAdd(array $emails, array $tagUuids, $note = '')
    {
        if (!$emails) { return null; }
        $body = array('contacts' => array_map(function ($e) { return array('email' => $e); }, array_values($emails)),
            'tag_uuids' => array_values($tagUuids));
        if ($note !== '') { $body['note'] = mb_substr($note, 0, 75); }
        return $this->_request('POST', $this->_p('/contacts/bulk'), $body);
    }

    // ---------- campaigns ----------

    /**
     * Full email document for Reach. Same body as MailerLite gets, with
     * MailerLite's {$unsubscribe} swapped for Reach's tag. Reach appends its own
     * unsubscribe link when the tag is missing; refusing here keeps it to one.
     */
    public function wrapHtml($subject, $fragment)
    {
        $fragment = (string) $fragment;
        if (strpos($fragment, '{$unsubscribe}') === false) {
            $fragment .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f7;">'
                . '<tr><td align="center" style="padding:18px 14px;font:400 11px -apple-system,Segoe UI,Arial,sans-serif;color:#8593ad;line-height:1.6;">'
                . 'You are receiving this because you subscribed to Tertiary Courses updates.<br>'
                . '<a href="{$unsubscribe}" style="color:#2563eb;">Unsubscribe</a></td></tr></table>';
        }
        $doc = '<!doctype html><html><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . htmlspecialchars((string) $subject, ENT_QUOTES, 'UTF-8') . '</title></head>'
            . '<body style="margin:0;padding:0;background:#eef2f7;">' . $fragment . '</body></html>';
        $doc = str_replace('{$unsubscribe}', self::UNSUB_TAG, $doc);
        if (strpos($doc, self::UNSUB_TAG) === false) {
            throw new Exception('Reach email has no unsubscribe link - refusing to create the campaign.');
        }
        return $doc;
    }

    /**
     * Create a Reach DRAFT campaign (template + campaign + audience) and return
     * array(campaign_uuid, template_uuid). Nothing is sent.
     */
    public function createCampaign($subject, $html, $preheader = '', $title = '')
    {
        $segments = $this->segmentUuids();
        if (!$segments) {
            throw new Exception('Reach segment_uuid is not set: refusing to create a campaign without an audience.');
        }
        $tpl = $this->_data($this->_request('POST', $this->_p('/templates'), array(
            'title'            => $title !== '' ? mb_substr($title, 0, 255) : mb_substr($subject, 0, 255),
            'template_content' => $this->wrapHtml($subject, $html),
        )));
        if (empty($tpl['uuid'])) { throw new Exception('Reach template create returned no uuid.'); }

        $body = array(
            'sender_name'   => $this->senderName(),
            'sender_email'  => $this->senderEmail(),
            'title'         => $title !== '' ? mb_substr($title, 0, 255) : mb_substr($subject, 0, 255),
            'subject'       => $subject,
            'template_uuid' => $tpl['uuid'],
        );
        if (trim((string) $preheader) !== '') { $body['metadata'] = array('preheader' => (string) $preheader); }
        $camp = $this->_data($this->_request('POST', $this->_p('/campaigns'), $body));
        if (empty($camp['uuid'])) { throw new Exception('Reach campaign create returned no uuid.'); }

        $this->_request('PATCH', $this->_p('/campaigns/' . rawurlencode($camp['uuid'])),
            array('all_contacts' => false, 'segment_uuids' => $segments));
        $back = $this->getCampaign($camp['uuid']);
        if (!isset($back['is_all_contacts']) || $back['is_all_contacts'] !== false) {
            throw new Exception('Reach campaign ' . $camp['uuid'] . ' audience could not be confirmed as the segment.');
        }
        return array((string) $camp['uuid'], (string) $tpl['uuid']);
    }

    public function getCampaign($uuid)
    {
        return $this->_data($this->_request('GET', $this->_p('/campaigns/' . rawurlencode($uuid))));
    }

    public function getStatistics($uuid)
    {
        return $this->_data($this->_request('GET', $this->_p('/campaigns/' . rawurlencode($uuid) . '/statistics')));
    }

    /** Send now. Irreversible: callers must have confirmed the campaign is a draft. */
    public function sendCampaign($uuid)
    {
        return $this->_request('POST', $this->_p('/campaigns/' . rawurlencode($uuid) . '/send'));
    }

    public function getLimits()
    {
        return $this->_data($this->_request('GET', $this->_p('/limits')));
    }

    // ---------- contacts ----------

    /**
     * Add one contact. Reach never overwrites an existing contact (only empty
     * fields are filled), so an unsubscribed person stays unsubscribed.
     */
    public function addContact($email, $name = '', array $extraTagUuids = array())
    {
        $email = strtolower(trim((string) $email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { return false; }
        $body = array('email' => $email);
        if (trim((string) $name) !== '') { $body['name'] = mb_substr(trim((string) $name), 0, 100); }
        $tags = $extraTagUuids;
        $tag = $this->_cfg('lead_tag_uuid');
        if ($tag !== '') { $tags[] = $tag; }
        if ($tags) { $body['tag_uuids'] = array_values(array_unique($tags)); }
        $this->_request('POST', $this->_p('/contacts'), $body);
        return true;
    }

    /**
     * Tag uuids by name, created when missing (Reach returns existing tags
     * instead of duplicating). Cached for a day.
     * @return array name => uuid
     */
    public function tagUuids(array $names)
    {
        $cache = Mage::app()->getCache();
        $key   = 'MMD_REACH_TAGS_' . md5($this->_cfg('profile_uuid') . '|' . implode('|', $names));
        $hit   = $cache ? $cache->load($key) : false;
        if ($hit) { return json_decode($hit, true); }
        $out = array();
        foreach ((array) $this->_data($this->_request('POST', $this->_p('/tags'), array('names' => $names))) as $t) {
            $out[isset($t['value']) ? $t['value'] : $t['name']] = $t['uuid'];
        }
        if ($cache && count($out) === count($names)) { $cache->save(json_encode($out), $key, array(), 86400); }
        return $out;
    }

    /**
     * Copy a contact to Reach with this site's tag plus a source tag (src-lead,
     * src-order, src-enquiry, ...). gov.sg addresses are never added. Never
     * throws; logs the outcome. Returns true when Reach accepted it.
     */
    public function mirrorLead($email, $name = '', $source = 'lead')
    {
        if (!$this->isEnabled()) { return false; }
        $email = strtolower(trim((string) $email));
        $t0 = microtime(true);
        // Execution log (Agentic Workflows → Reach Subscriber → Execution).
        $log = function (array $steps) use ($email, $source, $t0) {
            MMD_WorkflowGuides_Model_Execution::log('reach-subscriber',
                array('subject' => $email, 'trigger' => 'Website form or email', 'started' => $t0),
                array('arrive' => array('ok', ucfirst(str_replace('-', ' ', (string) $source)))) + $steps);
        };
        if (self::junkReason($email) !== null) {
            $log(array('allow' => array('skip', 'No: a government or role mailbox, or not a valid address'),
                'send' => array('skip', 'Not sent'), 'end' => array('skip', 'Not added')));
            return false;
        }
        try {
            $src = 'src-' . preg_replace('/[^a-z0-9-]/', '', strtolower((string) $source));
            $ids = $this->tagUuids(array($src));
            $ok  = $this->addContact($email, $name, isset($ids[$src]) ? array($ids[$src]) : array());
            $this->_log(($ok ? 'contact added' : 'contact skipped (invalid)') . ' [' . $src . ']: ' . $email);
            $log(array('allow' => array('ok', 'Yes')) + ($ok
                ? array('send' => array('ok', 'Accepted'), 'end' => array('ok', 'On the list'))
                : array('send' => array('skip', 'Hostinger Reach did not take the address as valid'), 'end' => array('skip', 'Not added'))));
            return (bool) $ok;
        } catch (Exception $e) {
            $this->_log('contact add FAILED for ' . $email . ': ' . $e->getMessage());
            $log(array('allow' => array('ok', 'Yes'), 'send' => array('error', $e->getMessage())));
            return false;
        }
    }

    // ---------- internal ----------

    protected function _p($path)
    {
        return '/profiles/' . rawurlencode($this->_cfg('profile_uuid')) . $path;
    }

    /** Unwrap {"data": ...} responses; Reach returns both shapes. */
    protected function _data($res)
    {
        return (is_array($res) && array_key_exists('data', $res) && is_array($res['data'])) ? $res['data'] : $res;
    }

    public function _log($msg)
    {
        try {
            $dir = Mage::getBaseDir('log');
            if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
            @file_put_contents($dir . '/reach.log', '[' . gmdate('Y-m-d H:i:s') . ' UTC] ' . $msg . "\n", FILE_APPEND);
        } catch (Exception $e) {}
    }

    /** JSON request to the Reach API. Returns the decoded body or throws. */
    protected function _request($method, $path, array $body = null)
    {
        $token = $this->_cfg('api_token');
        if ($token === '') { throw new Exception('Reach api_token is not set.'); }
        for ($try = 1; $try <= 2; $try++) {
            $ch = curl_init(self::API_BASE . $path);
            $opts = array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST  => $method,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_HTTPHEADER     => array(
                    'Authorization: Bearer ' . $token,
                    'Accept: application/json',
                    'Content-Type: application/json',
                ),
            );
            if ($body !== null) { $opts[CURLOPT_POSTFIELDS] = json_encode($body); }
            curl_setopt_array($ch, $opts);
            $raw  = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err  = curl_error($ch);
            curl_close($ch);
            $this->_log($method . ' ' . $path . ' http=' . $code . ($err !== '' ? ' err=' . $err : '')
                . ($code >= 300 || $code === 0 ? ' body=' . substr((string) $raw, 0, 400) : ''));
            if ($code === 429 && $try === 1) { sleep(20); continue; }
            $data = json_decode((string) $raw, true);
            if ($code < 200 || $code >= 300) {
                throw new Exception('Reach ' . $method . ' ' . $path . ' HTTP ' . $code . ': '
                    . (isset($data['message']) ? $data['message'] : substr((string) $raw, 0, 200)));
            }
            return is_array($data) ? $data : array();
        }
        throw new Exception('Reach ' . $method . ' ' . $path . ': rate limited');
    }
}
