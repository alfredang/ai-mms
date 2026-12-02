<?php
class MMD_Courses_Model_TmsRegistrationContract
{
    public static function canonical($value)
    {
        if (is_array($value)) {
            if (array_keys($value) !== range(0, count($value) - 1)) ksort($value, SORT_STRING);
            foreach ($value as $key => $item) $value[$key] = self::canonical($item);
        }
        return $value;
    }

    public static function contentHash(array $data)
    {
        return hash('sha256', json_encode(self::canonical($data), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR));
    }

    public static function fail($code, $status = 422)
    {
        throw new MMD_Courses_Model_TmsRegistrationException($code, $status);
    }

    public static function validate(array $data, $hash, $mode = 'test')
    {
        if (!in_array($mode,array('test','live'),true)) self::fail('unsupported_registration_mode');
        foreach (array('schemaVersion'=>1, 'mode'=>$mode, 'applicationStage'=>'received', 'emailPolicy'=>'suppress',
            'paymentAction'=>'none', 'fundingDisposition'=>$mode==='live'?'pending_unpaid':'unresolved', 'orderStatus'=>$mode==='live'?'pending':'unresolved') as $key=>$value) {
            if (!array_key_exists($key,$data) || $data[$key] !== $value) self::fail('unsupported_registration_contract');
        }
        if (!in_array($data['action']??'',array($mode==='live'?'create_pending':'simulate_create','verify_existing'),true)) self::fail('unsupported_action');
        foreach (array('registrationId','operationalClassId') as $key) {
            if (!is_string($data[$key]??null) || !preg_match('/^[a-z0-9-]{1,64}$/D',$data[$key])) self::fail('invalid_identity');
        }
        if (!is_string($data['classRevision']??null) || !preg_match('/^[1-9][0-9]{0,19}$/D',$data['classRevision'])) self::fail('invalid_class_revision');
        $target=$data['target']??array();
        if (!is_array($target) || ($target['countryCode']??'')!=='SG' || !is_int($target['storeId']??null)
            || $target['storeId']<1 || !preg_match('/^[a-z0-9_-]{1,64}$/D',$target['providerId']??'')
            || !preg_match('/^[a-z0-9_-]{1,100}$/D',$target['siteKey']??'')) self::fail('invalid_target');
        $key=($mode==='live'?'mms-registration:':'mms-registration-test:').hash('sha256',json_encode(array($target['providerId'],$target['siteKey'],$data['registrationId']),JSON_UNESCAPED_SLASHES));
        if (($data['idempotencyKey']??'')!==$key || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D',$hash)
            || !hash_equals(self::contentHash($data),$hash)) self::fail('request_identity_mismatch',409);
        if (!preg_match('/^TGS-[A-Z0-9-]+$/D',$data['courseCode']??'')) self::fail('funded_registration_scope_required');
        if (!is_string($data['startDate']??null) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$data['startDate'])) self::fail('explicit_schedule_required');
        $mapping=$data['productMapping']??null;
        if (!is_array($mapping) || !is_int($mapping['productId']??null) || $mapping['productId']<1
            || ($mapping['courseCode']??'')!==$data['courseCode'] || ($mapping['siteKey']??'')!==$target['siteKey']
            || ($mapping['storeId']??null)!==$target['storeId'] || !is_string($mapping['reference']??null)
            || trim($mapping['reference'])==='' || !is_array($mapping['options']??null) || !$mapping['options']) self::fail('explicit_product_mapping_required');
        foreach ($mapping['options'] as $id=>$value) {
            if (!preg_match('/^[1-9][0-9]*$/D',(string)$id) || !is_string($value) || $value==='' || strlen($value)>2000) self::fail('invalid_product_options');
        }
        $person=$data['person']??array();
        if (!is_array($person) || !is_string($person['email']??null) || strlen($person['email'])>128 || !filter_var($person['email'],FILTER_VALIDATE_EMAIL)
            || $person['email']!==strtolower(trim($person['email']))) self::fail('valid_email_required');
        $order=$data[$mode==='live'?'orderDetails':'_isolatedOrder']??array();
        foreach (array('firstname','lastname','telephone','billing_street','billing_city','billing_region','billing_postcode','billing_country_id') as $field) {
            if (!is_string($order[$field]??null) || trim($order[$field])==='' || strlen($order[$field])>255) self::fail('explicit_isolated_order_details_required');
        }
        if (($mode==='test' && $order['billing_country_id']!=='SG')
            || !preg_match('/^[A-Z]{2}$/D',$order['billing_country_id']) || ($person['phone']??null)!==$order['telephone']) self::fail('isolated_person_details_mismatch');
        foreach (array('payment_method','price','qty','paid','status','total_paid') as $field) {
            if (array_key_exists($field,$order) || array_key_exists($field,$data)) self::fail('financial_override_not_supported');
        }
        if ($data['action']==='verify_existing' && (!is_string($data['existingRegistrationNumber']??null)
            || trim($data['existingRegistrationNumber'])==='')) self::fail('existing_registration_number_required');
        $sources=$data['sourceReferences']??array();$active=false;
        if (!is_array($sources) || !$sources) self::fail('active_source_required');
        foreach ($sources as $source) {
            if (!is_array($source) || !is_string($source['system']??null) || !is_string($source['reference']??null)
                || trim($source['system'])==='' || trim($source['reference'])==='') self::fail('invalid_source_reference');
            if (!preg_match('/cancel+ed|withdrawn|rejected|declined|unsuccessful|deleted/i',(string)($source['status']??''))) $active=true;
        }
        if (!$active) self::fail('active_source_required');
        if ($mode==='live') {
            $proof=$data['singpassEnrolment']??null;
            if ($proof!==null) {
                if (!is_array($proof) || ($proof['verified']??null)!==true
                    || !is_string($proof['reference']??null) || trim($proof['reference'])===''
                    || ($data['sourceFormalEnrolmentStatus']??'')!=='enrolled') self::fail('verified_singpass_enrolment_required');
                $verifiedSource=false;
                foreach ($sources as $source) if ($source['system']==='tpg_direct_application'
                    && in_array(strtolower((string)($source['status']??'')),array('confirmed','enrolled'),true)) $verifiedSource=true;
                if (!$verifiedSource) self::fail('verified_singpass_enrolment_required');
            }
        }
        return $data;
    }
}
