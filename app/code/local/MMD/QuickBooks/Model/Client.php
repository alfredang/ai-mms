<?php
/**
 * QuickBooks Online API client.
 *
 * Two transports, chosen by mmd_quickbooks/api/mode:
 *   direct  this site's own Intuit authorisation (client ID + secret + its own refresh token);
 *   lms     the LMS-TMS proxy (POST <lms>/api/quickbooks/proxy, x-api-key), which uses the
 *           LMS-TMS authorisation. For sites not yet connected themselves.
 *
 * Token rules (Intuit): the access token lasts 1 hour; a refresh returns a NEW refresh token
 * about once a day and the old one stops working; refresh one at a time. So the refresh runs
 * under a MySQL named lock and the new refresh token is saved before anything else.
 */
class MMD_QuickBooks_Model_Client
{
    const API_BASE  = 'https://quickbooks.api.intuit.com/v3/company/';
    const TOKEN_URL = 'https://oauth.platform.intuit.com/oauth2/v1/tokens/bearer';
    const AUTH_URL  = 'https://appcenter.intuit.com/connect/oauth2';
    const SCOPE     = 'com.intuit.quickbooks.accounting';
    const MINOR     = 75;
    const LOCK      = 'mmd_quickbooks_token';

    /** @return MMD_QuickBooks_Helper_Data */
    protected function _h()
    {
        return Mage::helper('mmd_quickbooks');
    }

    /** Run a QuickBooks query; returns the QueryResponse array. */
    public function query($sql)
    {
        if ($this->_h()->mode() === 'lms') {
            $data = $this->_lms(array('action' => 'query', 'entity' => 'query', 'query' => $sql));
        } else {
            $data = $this->_direct('GET', 'query?query=' . rawurlencode($sql));
        }
        return isset($data['QueryResponse']) && is_array($data['QueryResponse']) ? $data['QueryResponse'] : array();
    }

    /** Rows of one entity from a query, e.g. rows("select * from Item where ...", 'Item'). */
    public function rows($sql, $entity)
    {
        $resp = $this->query($sql);
        return isset($resp[$entity]) && is_array($resp[$entity]) ? $resp[$entity] : array();
    }

    /** Create an entity ('invoice', 'customer'); returns the created record. */
    public function create($entity, array $body)
    {
        if ($this->_h()->mode() === 'lms') {
            $data = $this->_lms(array('action' => 'create', 'entity' => $entity, 'body' => $body));
        } else {
            $data = $this->_direct('POST', $entity, $body);
        }
        $key = ucfirst($entity);
        if (empty($data[$key]['Id'])) {
            throw new Mage_Core_Exception('QuickBooks did not return the new ' . $entity . '.');
        }
        return $data[$key];
    }

    public function read($entity, $id)
    {
        if ($this->_h()->mode() === 'lms') {
            $data = $this->_lms(array('action' => 'read', 'entity' => $entity, 'id' => (string) $id));
        } else {
            $data = $this->_direct('GET', $entity . '/' . rawurlencode((string) $id));
        }
        $key = ucfirst($entity);
        return isset($data[$key]) ? $data[$key] : array();
    }

    /** The PDF of an invoice, as bytes. */
    public function pdf($entity, $id)
    {
        if ($this->_h()->mode() === 'lms') {
            $pdf = $this->_lms(array('action' => 'pdf', 'entity' => $entity, 'id' => (string) $id), true);
        } else {
            $pdf = $this->_direct('GET', $entity . '/' . rawurlencode((string) $id) . '/pdf', null, 'application/pdf');
        }
        if (strncmp((string) $pdf, '%PDF', 4) !== 0) {
            throw new Mage_Core_Exception('QuickBooks did not return a PDF.');
        }
        return $pdf;
    }

    /** Escape a value for a QuickBooks query string literal. */
    public static function quote($value)
    {
        return "'" . str_replace(array('\\', "'"), array('\\\\', "\\'"), (string) $value) . "'";
    }

    // ---- direct transport ---------------------------------------------------------------

    protected function _direct($method, $path, $body = null, $accept = 'application/json', $retry = true)
    {
        $h     = $this->_h();
        $realm = $h->setting('api/realm_id');
        if ($realm === '') {
            throw new Mage_Core_Exception('QuickBooks company ID is not set.');
        }
        $url = self::API_BASE . rawurlencode($realm) . '/' . $path
            . (strpos($path, '?') === false ? '?' : '&') . 'minorversion=' . self::MINOR;
        $headers = array('Authorization: Bearer ' . $this->accessToken(), 'Accept: ' . $accept);
        $payload = null;
        if ($body !== null) {
            $payload   = json_encode($body);
            $headers[] = 'Content-Type: application/json';
        }
        list($code, $raw) = $this->_http($method, $url, $headers, $payload);
        if ($code === 401 && $retry) {
            $this->accessToken(true);
            return $this->_direct($method, $path, $body, $accept, false);
        }
        if ($code < 200 || $code >= 300) {
            throw new Mage_Core_Exception('QuickBooks error ' . $code . ': ' . $this->_fault($raw));
        }
        if ($accept !== 'application/json') {
            return $raw;
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : array();
    }

    /** A valid access token, refreshed under a lock when the cached one has run out. */
    public function accessToken($force = false)
    {
        $h = $this->_h();
        if (!$force && ($token = $this->_cachedToken())) {
            return $token;
        }
        $db = Mage::getSingleton('core/resource')->getConnection('core_write');
        if (!$db->fetchOne('SELECT GET_LOCK(?, 20)', array(self::LOCK))) {
            throw new Mage_Core_Exception('QuickBooks is busy refreshing its sign-in. Try again in a moment.');
        }
        try {
            // Another request may have refreshed while this one waited for the lock.
            if (!$force && ($token = $this->_cachedToken())) {
                $db->fetchOne('SELECT RELEASE_LOCK(?)', array(self::LOCK));
                return $token;
            }
            $refresh = $h->setting('api/refresh_token');
            if ($refresh === '') {
                throw new Mage_Core_Exception('QuickBooks is not connected. Use Connect to QuickBooks in Company Setting.');
            }
            $tokens = $this->_tokenRequest(array('grant_type' => 'refresh_token', 'refresh_token' => $refresh));
            $this->storeTokens($tokens);
            $db->fetchOne('SELECT RELEASE_LOCK(?)', array(self::LOCK));
            return (string) $tokens['access_token'];
        } catch (Exception $e) {
            $db->fetchOne('SELECT RELEASE_LOCK(?)', array(self::LOCK));
            throw $e;
        }
    }

    protected function _cachedToken()
    {
        $h = $this->_h();
        $token = $h->setting('api/access_token');
        return $token !== '' && (int) $h->setting('api/access_token_expires') > time() + 60 ? $token : '';
    }

    /** Exchange the code Intuit sent to the callback for this site's own tokens. */
    public function exchangeCode($code, $realmId)
    {
        $tokens = $this->_tokenRequest(array(
            'grant_type'   => 'authorization_code',
            'code'         => (string) $code,
            'redirect_uri' => $this->_h()->redirectUri(),
        ));
        $this->storeTokens($tokens);
        if ((string) $realmId !== '') {
            $this->_h()->saveSetting('api/realm_id', (string) $realmId);
        }
    }

    /** The Intuit sign-in address for Connect. */
    public function authorizeUrl($state)
    {
        return self::AUTH_URL . '?' . http_build_query(array(
            'client_id'     => $this->_h()->setting('api/client_id'),
            'response_type' => 'code',
            'scope'         => self::SCOPE,
            'redirect_uri'  => $this->_h()->redirectUri(),
            'state'         => $state,
        ));
    }

    /** The refresh token first: it is the one value that cannot be recovered if lost. */
    public function storeTokens(array $tokens)
    {
        $h = $this->_h();
        if (!empty($tokens['refresh_token'])) {
            $h->saveSetting('api/refresh_token', $tokens['refresh_token']);
        }
        $h->saveSetting('api/access_token', $tokens['access_token']);
        $h->saveSetting('api/access_token_expires', (string) (time() + (int) (isset($tokens['expires_in']) ? $tokens['expires_in'] : 3600)));
    }

    protected function _tokenRequest(array $fields)
    {
        $h  = $this->_h();
        $id = $h->setting('api/client_id');
        $secret = $h->setting('api/client_secret');
        if ($id === '' || $secret === '') {
            throw new Mage_Core_Exception('QuickBooks Client ID and Client Secret are not set.');
        }
        list($code, $raw) = $this->_http('POST', self::TOKEN_URL, array(
            'Authorization: Basic ' . base64_encode($id . ':' . $secret),
            'Accept: application/json',
            'Content-Type: application/x-www-form-urlencoded',
        ), http_build_query($fields));
        $data = json_decode($raw, true);
        if ($code !== 200 || empty($data['access_token'])) {
            $why = is_array($data) && isset($data['error']) ? $data['error'] : 'HTTP ' . $code;
            $h->log('token request failed: ' . $why);
            throw new Mage_Core_Exception('QuickBooks sign-in failed (' . $why . '). Connect to QuickBooks again in Company Setting.');
        }
        return $data;
    }

    // ---- LMS-TMS transport --------------------------------------------------------------

    protected function _lms(array $body, $binary = false)
    {
        $conn = $this->_h()->lmsConnection();
        if (!$conn) {
            throw new Mage_Core_Exception('The LMS-TMS address (https) or API key is not set on this site.');
        }
        list($code, $raw) = $this->_http('POST', $conn['url'] . '/api/quickbooks/proxy', array(
            'Content-Type: application/json',
            'x-api-key: ' . $conn['key'],
        ), json_encode($body));
        if ($binary && $code === 200) {
            return $raw;
        }
        $data = json_decode($raw, true);
        if ($code < 200 || $code >= 300 || !is_array($data) || empty($data['success'])) {
            $why = is_array($data) && isset($data['error']) ? $data['error'] : 'HTTP ' . $code;
            if (is_array($data) && isset($data['details'])) {
                $why .= ': ' . $this->_fault(is_string($data['details']) ? $data['details'] : json_encode($data['details']));
            }
            throw new Mage_Core_Exception('QuickBooks (through LMS-TMS): ' . $why);
        }
        return isset($data['data']) && is_array($data['data']) ? $data['data'] : array();
    }

    // ---- shared -------------------------------------------------------------------------

    /** @return array [httpCode, body] */
    protected function _http($method, $url, array $headers, $payload = null)
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 45,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        ));
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new Mage_Core_Exception('QuickBooks could not be reached: ' . $err);
        }
        return array($code, (string) $raw);
    }

    /** The readable part of a QuickBooks error body. */
    protected function _fault($raw)
    {
        $data = json_decode((string) $raw, true);
        $out  = array();
        $errors = isset($data['Fault']['Error']) ? $data['Fault']['Error'] : (isset($data['fault']['error']) ? $data['fault']['error'] : array());
        foreach ((array) $errors as $e) {
            $out[] = trim((isset($e['Message']) ? $e['Message'] : (isset($e['message']) ? $e['message'] : ''))
                . ' ' . (isset($e['Detail']) ? $e['Detail'] : (isset($e['detail']) ? $e['detail'] : '')));
        }
        return $out ? implode('; ', $out) : substr(trim((string) $raw), 0, 300);
    }
}
