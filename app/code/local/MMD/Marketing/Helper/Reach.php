<?php
/**
 * Hostinger Reach client (MailerLite -> Reach migration, Dec 2026).
 *
 * Reach's public API (developers.hostinger.com, /api/reach/v1) has no
 * scheduling, so MMD_Marketing_Model_Cron_Reach sends each campaign at its slot.
 *
 * Every setting is per site (core_config_data), and nothing runs until
 * mmd_marketing/reach/mode is set:
 *   mode           ''/off = inert; mirror = also send each booked flyer through
 *                  Reach at the MailerLite slot (MailerLite is untouched)
 *   api_token      Hostinger API token. It carries the WHOLE Hostinger account's
 *                  power, so it must come from an account with no VPS on it.
 *                  Never put it in a migration.
 *   profile_uuid   Reach profile (one sending domain per profile)
 *   segment_uuid   audience; required, a send to all contacts is never made
 *   lead_tag_uuid  optional tag put on form leads mirrored into Reach
 *   sender_name / sender_email  optional; default = the MailerLite sender
 *                  (mmd_marketing/api/from_name, from_email)
 */
class MMD_Marketing_Helper_Reach extends Mage_Core_Helper_Abstract
{
    const API_BASE   = 'https://developers.hostinger.com/api/reach/v1';
    const CFG        = 'mmd_marketing/reach/';
    const UNSUB_TAG  = '{{unsubscribe-link}}';

    public function mode()
    {
        $m = strtolower(trim((string) Mage::getStoreConfig(self::CFG . 'mode')));
        return in_array($m, array('mirror'), true) ? $m : 'off';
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
        $segment = $this->segmentUuid();
        if ($segment === '') {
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
            array('all_contacts' => false, 'segment_uuids' => array($segment)));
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
    public function addContact($email, $name = '')
    {
        $email = strtolower(trim((string) $email));
        if ($email === '') { return false; }
        $body = array('email' => $email);
        if (trim((string) $name) !== '') { $body['name'] = mb_substr(trim((string) $name), 0, 100); }
        $tag = $this->_cfg('lead_tag_uuid');
        if ($tag !== '') { $body['tag_uuids'] = array($tag); }
        $this->_request('POST', $this->_p('/contacts'), $body);
        return true;
    }

    /** Copy a form lead to Reach. Never throws; logs the outcome. */
    public function mirrorLead($email, $name = '')
    {
        if (!$this->isEnabled()) { return; }
        try {
            $this->addContact($email, $name);
            $this->_log('lead mirrored: ' . strtolower(trim((string) $email)));
        } catch (Exception $e) {
            $this->_log('lead mirror FAILED for ' . strtolower(trim((string) $email)) . ': ' . $e->getMessage());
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
