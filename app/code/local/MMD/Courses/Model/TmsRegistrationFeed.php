<?php
/** Read-only SG sales-item feed. Sales orders/items remain authoritative. */
class MMD_Courses_Model_TmsRegistrationFeed
{
    private function fail($code,$status=422) { MMD_Courses_Model_TmsRegistrationContract::fail($code,$status); }

    public function assertEnabled()
    {
        if (getenv('MMS_REGISTRATION_FEED_ENABLED')!=='1'
            || !Mage::getStoreConfigFlag('mmd/tms_registration/feed_enabled',0)
            || strtoupper((string)getenv('MMS_COUNTRY_CODE'))!=='SG') $this->fail('registration_feed_disabled',503);
        $storeId=(int)Mage::getStoreConfig('mmd/tms_registration/store_id',0);
        $store=Mage::app()->getStore($storeId);
        if (!$storeId || !$store->getId() || !$store->getIsActive()) $this->fail('registration_feed_unconfigured',503);
        $feedKey=(string)Mage::getStoreConfig('mmd/tms_registration/feed_api_key',0);
        $writeKey=(string)Mage::getStoreConfig('mmd/tms_registration/live_api_key',0);
        if ($feedKey!=='' && $writeKey!=='' && hash_equals($feedKey,$writeKey)) $this->fail('registration_credential_scope_conflict',503);
    }

    /** The same live EAV catalogue is used for read previews and final writes.
     * No quotes, accounts or orders are created by this method. */
    public function productCatalogue($storeId,$courseCode)
    {
        if (!is_int($storeId) || $storeId<1 || !is_string($courseCode) || !preg_match('/^TGS-[A-Z0-9-]+$/D',$courseCode)) $this->fail('invalid_catalogue_scope');
        $store=Mage::app()->getStore($storeId);
        $id=Mage::getModel('catalog/product')->getIdBySku($courseCode);
        $product=Mage::getModel('catalog/product')->setStoreId($storeId)->load($id);
        if (!$product->getId() || $product->getSku()!==$courseCode || (int)$product->getStatus()!==1
            || !in_array((int)$store->getWebsiteId(),array_map('intval',$product->getWebsiteIds()),true)) $this->fail('catalogue_course_unavailable',409);
        $options=array();
        foreach ($product->getOptions() as $option) {
            $values=array();
            foreach ((array)$option->getValues() as $value) $values[]=array('id'=>(string)$value->getId(),'label'=>(string)$value->getTitle(),
                'price'=>(string)$value->getPrice(),'priceType'=>(string)$value->getPriceType());
            usort($values,function($left,$right){return (int)$left['id']<=>(int)$right['id'];});
            $options[]=array('id'=>(string)$option->getId(),'label'=>(string)$option->getTitle(),'type'=>(string)$option->getType(),
                'required'=>(bool)$option->getIsRequire(),'maxCharacters'=>(int)$option->getMaxCharacters(),
                'price'=>(string)$option->getPrice(),'priceType'=>(string)$option->getPriceType(),'values'=>$values);
        }
        usort($options,function($left,$right){return (int)$left['id']<=>(int)$right['id'];});
        $countries=array();
        foreach (Mage::getResourceModel('directory/country_collection')->loadByStore($storeId) as $country)
            $countries[]=array('id'=>(string)$country->getId(),'label'=>(string)$country->getName('en_US'));
        usort($countries,function($left,$right){return strcmp($left['id'],$right['id']);});
        return array('product'=>array('id'=>(int)$product->getId(),'courseCode'=>(string)$product->getSku(),
            'title'=>(string)$product->getName(),'currency'=>(string)$store->getCurrentCurrencyCode(),
            'basePrice'=>(string)$product->getPrice(),'options'=>$options),'countries'=>$countries);
    }

    public function catalogue(array $input)
    {
        $this->assertEnabled();$target=$input['target']??array();
        if (($input['schemaVersion']??null)!==1 || ($input['mode']??null)!=='catalogue' || !is_array($target)
            || ($target['countryCode']??'')!=='SG' || !is_int($target['storeId']??null)) $this->fail('invalid_catalogue_scope');
        foreach (array('providerId'=>'provider_id','siteKey'=>'site_key','storeId'=>'store_id') as $field=>$setting)
            if ((string)($target[$field]??'')!==(string)Mage::getStoreConfig('mmd/tms_registration/'.$setting,0)) $this->fail('registration_scope_mismatch',403);
        $catalogue=$this->productCatalogue($target['storeId'],$input['courseCode']??null);
        $facts=array('target'=>$target)+$catalogue;
        $result=array('schemaVersion'=>1,'mode'=>'catalogue','complete'=>true,'capturedAt'=>gmdate('Y-m-d\TH:i:s\Z'),
            'fingerprint'=>MMD_Courses_Model_TmsRegistrationContract::contentHash($facts))+$facts;
        if (array_key_exists('options',$input)) {
            $selected=$input['options'];if (!is_array($selected)) $this->fail('invalid_catalogue_selections');
            $known=array();$dates=null;$times=null;$parser=Mage::getModel('mmd_rolemanager/courseRunEnrolmentService');
            foreach ($catalogue['product']['options'] as $option) {
                $id=$option['id'];$known[]=$id;$value=$selected[$id]??null;
                if ($value===null) {if ($option['required']) $this->fail('required_option_missing');continue;}
                if (!is_string($value) || trim($value)==='' || strlen($value)>2000) $this->fail('invalid_product_options');
                $label=$value;
                if (in_array($option['type'],array('drop_down','radio'),true)) {
                    $choices=array_column($option['values'],'label','id');if (!isset($choices[$value])) $this->fail('option_value_mismatch');$label=$choices[$value];
                } elseif ($option['type']!=='field' || $option['maxCharacters']>0 && strlen($value)>$option['maxCharacters']) $this->fail('unsupported_option_type');
                if ($option['label']==='Course Date') $dates=$this->dates($parser,$label);
                if ($option['label']==='Course Time') $times=$this->singleTimeSpan($label);
            }
            foreach ($selected as $id=>$value) if (!in_array((string)$id,$known,true)) $this->fail('unknown_product_option');
            if (!$dates || !$times) $this->fail('selected_schedule_requires_review');
            $result['selectedOptions']=(object)$selected;
            $result['selectedSchedule']=array('startDate'=>$dates[0],'endDate'=>$dates[1],'startTime'=>$times[0],'endTime'=>$times[1]);
        }
        return $result;
    }

    /** Complete immutable native operator events. Absence is never withdrawal. */
    public function nativeRoster(array $input)
    {
        $this->assertEnabled();$target=$input['target']??array();
        if (($input['schemaVersion']??null)!==1 || ($input['mode']??null)!=='native_roster' || !is_array($target)) $this->fail('unsupported_roster_contract');
        foreach (array('providerId'=>'provider_id','siteKey'=>'site_key','storeId'=>'store_id') as $field=>$setting)
            if ((string)($target[$field]??'')!==(string)Mage::getStoreConfig('mmd/tms_registration/'.$setting,0)) $this->fail('registration_feed_scope_mismatch',403);
        if (($target['countryCode']??'')!=='SG' || !is_int($target['storeId']??null)) $this->fail('registration_feed_scope_mismatch',403);
        $observation=$input['observationId']??null;
        if (!is_string($observation) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/Di',$observation)) $this->fail('invalid_feed_observation');
        $after=$input['afterEventId']??0;$limit=$input['limit']??25;
        if (!is_int($after) || $after<0 || !is_int($limit) || $limit<1 || $limit>100) $this->fail('invalid_roster_cursor');
        $resource=Mage::getSingleton('core/resource');$read=$resource->getConnection('core_write');
        $table=$resource->getTableName('mmd_tms_native_roster_event');$max=(int)$read->fetchOne('SELECT COALESCE(MAX(event_id),0) FROM '.$table);
        $through=$input['throughEventId']??$max;
        if (!is_int($through) || $through<$after || $through>$max) $this->fail('invalid_roster_cursor');
        $website=(int)Mage::app()->getStore($target['storeId'])->getWebsiteId();
        $select=$read->select()->from(array('e'=>$table))->join(array('w'=>$resource->getTableName('catalog/product_website')),
            'w.product_id=e.product_id',array())->where('w.website_id = ?',$website)
            ->where('e.event_id > ?',$after)->where('e.event_id <= ?',$through)->order('e.event_id ASC')->limit($limit+1);
        $rows=$read->fetchAll($select);$more=count($rows)>$limit;if ($more) array_pop($rows);
        $events=array();foreach ($rows as $row) {
            $snapshot=json_decode($row['run_snapshot'],true,32,JSON_THROW_ON_ERROR);
            $events[]=array('eventId'=>(int)$row['event_id'],'productId'=>(int)$row['product_id'],'runId'=>(int)$row['run_id'],
                'membershipState'=>$row['membership_state'],'person'=>array('email'=>$row['learner_email'],'name'=>$row['learner_name']),
                'classSnapshot'=>$snapshot,'recordedAt'=>str_replace(' ','T',$row['created_at']).'Z');
        }
        $last=$rows?end($rows):null;
        return array('schemaVersion'=>1,'mode'=>'native_roster','target'=>$target,'observationId'=>$observation,
            'complete'=>true,'hasMore'=>$more,'throughEventId'=>$through,'nextEventId'=>$last?(int)$last['event_id']:$after,
            'events'=>$events,'capturedAt'=>gmdate('Y-m-d\TH:i:s\Z'));
    }

    private function timestamp($value)
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$value)) $this->fail('invalid_feed_cursor');
        $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,new DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d H:i:s')!==$value) $this->fail('invalid_feed_cursor');
        return $value;
    }

    /** Bound the initial backfill and replay subsequent order/assignment changes on the primary. */
    public function refreshCalendarBookingIndex()
    {
        if (strtoupper((string)getenv('MMS_COUNTRY_CODE')) !== 'SG'
            || getenv('MMS_REGISTRATION_FEED_ENABLED') !== '1'
            || !Mage::getStoreConfigFlag('mmd/tms_registration/feed_enabled', 0)) return;

        $this->assertEnabled();
        $target = array(
            'providerId' => (string)Mage::getStoreConfig('mmd/tms_registration/provider_id', 0),
            'siteKey' => (string)Mage::getStoreConfig('mmd/tms_registration/site_key', 0),
            'storeId' => (int)Mage::getStoreConfig('mmd/tms_registration/store_id', 0),
        );
        if ($target['providerId'] === '' || $target['siteKey'] === '') $this->fail('registration_feed_unconfigured', 503);

        $scope = $this->calendarIndexScope($target);
        $resource = Mage::getSingleton('core/resource');
        $db = $resource->getConnection('core_write');
        $index = $resource->getTableName('mmd_tms_calendar_booking_date');
        $progress = $resource->getTableName('mmd_tms_calendar_booking_index_progress');
        $limit = 1000;
        $clock = gmdate('Y-m-d H:i:s', time() - 2);
        $db->beginTransaction();
        try {
            // The unique scope locks concurrent refreshes and fixes both backfill boundaries.
            $maxItemId = $db->fetchOne($db->select()->from($resource->getTableName('sales/order_item'),
                new Zend_Db_Expr('COALESCE(MAX(item_id), 0)')));
            $db->insertOnDuplicate($progress, array(
                'scope' => $scope,
                'backfill_through_item_id' => (int)$maxItemId,
                'changes_after_at' => $clock,
            ), array('scope'));
            $where = $db->quoteInto('scope = ?', $scope);
            $position = $db->fetchRow($db->select()->from($progress)->where($where)->forUpdate(true));
            $backfill = (int)$position['backfill_after_item_id'] < (int)$position['backfill_through_item_id'];
            $candidates = $backfill ? null : array('candidate' =>
                $this->calendarIndexChangeCandidates($db, $resource, $position['changes_after_at'], $clock));
            list($select, $changed) = $this->salesItemSelect($db, $resource, $target['storeId'], true, true, $candidates);
            if ($backfill) {
                $select->where('i.item_id > ?', (int)$position['backfill_after_item_id'])
                    ->where('i.item_id <= ?', (int)$position['backfill_through_item_id'])->order('i.item_id ASC');
            } else {
                $this->selectChangedItems($db, $select, $changed, $position['changes_after_at'], (int)$position['changes_after_item_id'], $clock);
            }

            $rows = $db->fetchAll($select->limit($limit + 1));
            $hasMore = count($rows) > $limit;
            if ($hasMore) array_pop($rows);
            $parser = Mage::getModel('mmd_rolemanager/courseRunEnrolmentService');
            foreach ($rows as $row) {
                $db->insertOnDuplicate($index, array(
                    'scope' => $scope,
                    'item_id' => (int)$row['item_id'],
                    'class_start_date' => $this->effectiveClassStartDate($row, $target, $parser),
                    'source_modified_at' => $row['modified_at'],
                ), array('class_start_date', 'source_modified_at'));
            }

            $last = end($rows);
            $next = $backfill
                ? array('backfill_after_item_id' => $hasMore ? (int)$last['item_id'] : (int)$position['backfill_through_item_id'])
                : array('changes_after_at' => $hasMore ? $last['modified_at'] : max($clock, $position['changes_after_at']),
                    'changes_after_item_id' => $hasMore ? (int)$last['item_id'] : 0,
                    'ready' => ((int)$position['ready'] || !$hasMore) ? 1 : 0);
            $db->update($progress, $next, $where);
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    private function calendarIndexScope(array $target)
    {
        return hash('sha256', json_encode(array($target['providerId'], $target['siteKey'], $target['storeId'])));
    }

    private function validClassDate($value)
    {
        if (!is_string($value) || !preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/D', $value)) return false;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Singapore'));
        return $date && $date->format('Y-m-d') === $value;
    }

    private function effectiveClassStartDate(array $row, array $target, $parser)
    {
        if ($this->hasScopedAssignment($row, $target)) {
            $schedule = json_decode($row['current_assignment_json'], true);
            $start = $schedule['startDate'] ?? null;
            if ($this->validClassDate($start)) return $start;
        }
        $issues = array();
        $labels = $this->bookingOptionLabels($row['product_options'], $issues);
        $dates = $this->dates($parser, $labels['Course Date'] ?? '');
        return $this->validClassDate($dates[0] ?? null) ? $dates[0] : null;
    }

    private function hasScopedAssignment(array $row, array $target)
    {
        return !empty($row['current_assignment_json']) && $row['assignment_provider_id'] === $target['providerId']
            && $row['assignment_site_key'] === $target['siteKey'];
    }

    private function salesItemSelect($db, $resource, $storeId, $calendarPurpose, $indexOnly = false, $calendarCandidates = null)
    {
        $assignments = $resource->getTableName('mmd_tms_registration_assignment');
        $hasAssignment = $db->isTableExists($assignments);
        $changed = $hasAssignment
            ? 'GREATEST(COALESCE(o.updated_at,o.created_at),COALESCE(i.updated_at,i.created_at),COALESCE(a.updated_at,i.updated_at,i.created_at))'
            : 'GREATEST(COALESCE(o.updated_at,o.created_at),COALESCE(i.updated_at,i.created_at))';

        $itemFields = array('item_id', 'product_options', 'modified_at' => new Zend_Db_Expr($changed));
        $orderFields = array();
        if (!$indexOnly) {
            $itemFields = array_merge($itemFields, array('order_id', 'product_id', 'sku', 'name', 'qty_ordered', 'qty_canceled'));
            $orderFields = array('increment_id', 'store_id', 'status', 'state', 'customer_email', 'customer_firstname',
                'customer_lastname', 'grand_total', 'total_paid', 'total_due', 'total_refunded', 'email_sent');
        }
        $items = $resource->getTableName('sales/order_item');
        $select = $db->select();
        if ($calendarCandidates !== null) {
            // Start with the date range or recent changes, then load only the matching sales rows.
            $candidateAlias = key($calendarCandidates);
            $select->useStraightJoin()->from($calendarCandidates, array())
                ->join(array('i' => $items), 'i.item_id='.$candidateAlias.'.item_id', $itemFields);
        } else {
            $select->from(array('i' => $items), $itemFields);
        }
        $select->join(array('o' => $resource->getTableName('sales/order')), 'o.entity_id=i.order_id', $orderFields);

        if ($hasAssignment) {
            $assignmentFields = array('current_assignment_json' => 'assignment_json', 'assignment_provider_id' => 'provider_id',
                'assignment_site_key' => 'site_key');
            if (!$indexOnly) {
                $assignmentFields += array('assignment_registration_id' => 'registration_id', 'assignment_class_id' => 'operational_class_id',
                    'assignment_transfer_id' => 'transfer_id', 'assignment_native_run_id' => 'native_run_id');
            }
            $select->joinLeft(array('a' => $assignments), 'a.item_id=i.item_id', $assignmentFields);
        }
        // Funded (TGS-) registrations only, for every purpose (user rule 2026-12-19): a non-WSQ (C-)
        // or any other registration never leaves the storefront for the LMS.
        $select->where('o.store_id = ?', $storeId)->where('i.parent_item_id IS NULL')
            ->where('i.sku REGEXP ?', '^TGS-[A-Za-z0-9-]+$');
        return array($select, $changed);
    }

    private function calendarIndexChangeCandidates($db, $resource, $after, $through)
    {
        $items = $resource->getTableName('sales/order_item');
        $orders = $resource->getTableName('sales/order');
        $assignments = $resource->getTableName('mmd_tms_registration_assignment');
        $itemChanges = $db->select()->from(array('changed_item' => $items), array('item_id'));
        $orderChanges = $db->select()->useStraightJoin()->from(array('changed_order' => $orders), array())
            ->join(array('order_item' => $items), 'order_item.order_id=changed_order.entity_id', array('item_id'));
        $streams = array();
        foreach (array('changed_item' => $itemChanges, 'changed_order' => $orderChanges) as $alias => $source) {
            $streams[] = (clone $source)->where($alias.'.updated_at >= ?', $after)->where($alias.'.updated_at <= ?', $through);
            $streams[] = (clone $source)->where($alias.'.updated_at IS NULL')
                ->where($alias.'.created_at >= ?', $after)->where($alias.'.created_at <= ?', $through);
        }
        if ($db->isTableExists($assignments)) {
            $streams[] = $db->select()->from($assignments, array('item_id'))
                ->where('updated_at >= ?', $after)->where('updated_at <= ?', $through);
        }
        return $db->select()->union($streams);
    }

    private function selectChangedItems($db, $select, $changed, $afterAt, $afterItemId, $through)
    {
        $after = $db->quote($afterAt);
        $select->where('('.$changed.' > '.$after.' OR ('.$changed.' = '.$after.' AND i.item_id > '.$afterItemId.'))')
            ->where($changed.' <= ?', $through)->order(new Zend_Db_Expr($changed.' ASC'))->order('i.item_id ASC');
    }

    public function page(array $input)
    {
        $this->assertEnabled();
        if (($input['schemaVersion']??null)!==1 || ($input['mode']??'')!=='feed') $this->fail('unsupported_feed_contract');
        $target=$input['target']??array();
        foreach (array('providerId'=>'provider_id','siteKey'=>'site_key','storeId'=>'store_id') as $field=>$setting) {
            $configured=(string)Mage::getStoreConfig('mmd/tms_registration/'.$setting,0);
            if ($configured==='' || (string)($target[$field]??'')!==$configured) $this->fail('registration_feed_scope_mismatch',403);
        }
        if (($target['countryCode']??'')!=='SG' || !is_int($target['storeId']??null)) $this->fail('registration_feed_scope_mismatch',403);
        $scan=$input['scan']??'changes';$limit=$input['limit']??25;
        if (!in_array($scan,array('changes','snapshot','upcoming'),true) || !is_int($limit) || $limit<1 || $limit>100) $this->fail('invalid_feed_page');
        $calendarPurpose = ($input['purpose'] ?? '') === 'calendar';
        $includePlacementDates = $scan === 'upcoming' && $calendarPurpose && ($input['includePlacementDates'] ?? false) === true;
        $classStartFrom = $input['classStartFrom'] ?? null;
        if ($scan === 'upcoming' && (!$calendarPurpose || !$this->validClassDate($classStartFrom))) {
            $this->fail('invalid_upcoming_feed_scope');
        }
        $after=$input['after']??array('modifiedAt'=>'1970-01-01 00:00:00','itemId'=>0);
        if (!is_array($after) || !is_int($after['itemId']??null) || $after['itemId']<0) $this->fail('invalid_feed_cursor');
        $modified=$this->timestamp($after['modifiedAt']??'1970-01-01 00:00:00');
        $observation=$input['observationId']??null;
        if ($observation!==null && (!is_string($observation) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/Di',$observation))) $this->fail('invalid_feed_observation');
        // SELECT from the authoritative sales connection; a lagging read replica
        // must not replay an old participation state after a newer withdrawal.
        $read=Mage::getSingleton('core/resource')->getConnection('core_write');
        $resource=Mage::getSingleton('core/resource');
        $items=$resource->getTableName('sales/order_item');
        $clock=gmdate('Y-m-d H:i:s',time()-2);
        $through=$this->timestamp($input['through']??$clock);
        if ($through>$clock || $scan==='changes' && $modified>$through) $this->fail('invalid_feed_window');
        $throughItem=$input['throughItemId']??(int)$read->fetchOne('SELECT COALESCE(MAX(item_id),0) FROM '.$items);
        if (!is_int($throughItem) || $throughItem<0 || $after['itemId']>$throughItem && $scan!=='changes') $this->fail('invalid_feed_cursor');
        $index = null;
        if ($scan === 'upcoming') {
            $scope = $this->calendarIndexScope($target);
            $index = $resource->getTableName('mmd_tms_calendar_booking_date');
            $progress = $resource->getTableName('mmd_tms_calendar_booking_index_progress');
            if (!$read->isTableExists($index) || !$read->isTableExists($progress)
                || !(int)$read->fetchOne($read->select()->from($progress, array('ready'))->where('scope = ?', $scope))) {
                $this->fail('upcoming_calendar_index_not_ready', 503);
            }
        }
        list($select, $changed) = $this->salesItemSelect($read, $resource, $target['storeId'], $calendarPurpose, false, $index === null ? null : array('d' => $index));
        if ($includePlacementDates) {
            $select->columns(array('item_created_at' => 'created_at'), 'i');
            $select->columns(array('order_created_at' => 'created_at'), 'o');
        }
        if ($scan === 'upcoming') {
            $select->where('d.scope = ?', $scope)->where('d.class_start_date >= ?', $classStartFrom)
                ->where('d.source_modified_at = '.$changed)->where($changed.' <= ?', $through);
        }
        if ($scan !== 'changes') {
            $select->where('i.item_id > ?', $after['itemId'])->where('i.item_id <= ?', $throughItem)->order('i.item_id ASC');
        } else {
            $this->selectChangedItems($read, $select, $changed, $modified, $after['itemId'], $through);
        }
        $select->limit($limit+1);$rows=$read->fetchAll($select);$more=count($rows)>$limit;if ($more) array_pop($rows);
        $receipts=array();foreach ($rows as $row) $receipts[]=$this->receipt($read,$row,$target,$calendarPurpose);
        $placements = array();
        if ($includePlacementDates) {
            foreach ($rows as $row) {
                $itemDate = substr((string)$row['item_created_at'], 0, 10);
                if (!$this->validClassDate($itemDate)) continue;
                $created = max($row['item_created_at'], $row['order_created_at']);
                if ($created <= $row['modified_at']) $placements[(string)$row['item_id']] = $created;
            }
        }
        $last=$rows?end($rows):null;
        return array('schemaVersion'=>1,'mode'=>'feed','target'=>$target,'scan'=>$scan,'through'=>$through,'throughItemId'=>$throughItem,
            'complete'=>true,'hasMore'=>$more,'next'=>$last?array('modifiedAt'=>$last['modified_at'],'itemId'=>(int)$last['item_id']):$after,
            'receipts'=>$receipts,'capturedAt'=>gmdate('Y-m-d\TH:i:s\Z'))
            + ($scan === 'upcoming' ? array('classStartFrom' => $classStartFrom) : array())
            + ($includePlacementDates ? array('placedAtByItem' => (object)$placements) : array())
            + ($observation!==null?array('observationId'=>$observation):array());
    }

    private function receipt($read,array $row,array $target,$calendarPurpose=false)
    {
        $resource=Mage::getSingleton('core/resource');$issues=array();
        $currentAssignment=null;
        if (!empty($row['current_assignment_json'])) {
            if (!$this->hasScopedAssignment($row, $target)) $issues[]='current_assignment_scope_requires_review';
            else $currentAssignment=array('registrationId'=>$row['assignment_registration_id'],'operationalClassId'=>$row['assignment_class_id'],
                'transferId'=>$row['assignment_transfer_id'],'nativeRunId'=>$row['assignment_native_run_id']?(int)$row['assignment_native_run_id']:null,
                'schedule'=>json_decode($row['current_assignment_json'],true,32,JSON_THROW_ON_ERROR));
        }
        $labels = $this->bookingOptionLabels($row['product_options'], $issues);
        $parser=Mage::getModel('mmd_rolemanager/courseRunEnrolmentService');
        $delivery=$this->delivery($labels);$issues=array_merge($issues,$delivery['issues']);
        $dates=$this->dates($parser,$labels['Course Date']??'');$times=$this->singleTimeSpan($labels['Course Time']??'');
        if (!$dates) $issues[]='course_dates_missing_or_unreadable';
        if (!$times) $issues[]='course_times_missing_or_unreadable';
        $quantity=(float)$row['qty_ordered'];if ($quantity!==1.0) $issues[]=$calendarPurpose?'group_booking_address_used':'individual_learner_identity_required';
        $email=strtolower(trim((string)$row['customer_email']));
        $nativeProof=null;
        if (preg_match('/^C[A-Z0-9-]+$/D',$row['sku']) && $quantity===1.0 && $dates && $times
            && $read->isTableExists($resource->getTableName('mmd_tms_native_roster_event'))
            && $read->isTableExists($resource->getTableName('mmd_tms_member_link'))
            && $read->isTableExists($resource->getTableName('mmd_tms_run_link'))) {
            // Both values come from one primary-connection statement/read view:
            // the watermark cannot claim a membership observed before removal.
            $native=$read->fetchRow('SELECT (SELECT GROUP_CONCAT(DISTINCT r.run_id ORDER BY r.run_id) FROM '.$resource->getTableName('course_runs').' r
                JOIN '.$resource->getTableName('course_run_enrolments').' e ON e.run_id=r.run_id WHERE r.product_id=?
                AND r.course_start_date=? AND r.course_end_date=? AND r.course_start_time=? AND r.course_end_time=?
                AND LOWER(TRIM(e.learner_email))=? AND NOT EXISTS(SELECT 1 FROM '.$resource->getTableName('mmd_tms_member_link').' m
                  JOIN '.$resource->getTableName('mmd_tms_run_link').' l ON l.link_id=m.link_id WHERE l.run_id=r.run_id
                  AND m.email=LOWER(TRIM(e.learner_email)) AND m.role_code=\'learner\' AND m.import_owned=1 AND m.independent_membership=0)) AS active_run_ids,
                (SELECT COALESCE(MAX(event_id),0) FROM '.$resource->getTableName('mmd_tms_native_roster_event').') AS observed_through',
                array($row['product_id'],$dates[0],$dates[1],$times[0],$times[1],$email));
            $ids=$native['active_run_ids']?explode(',',$native['active_run_ids']):array();
            if (count($ids)>100 || array_filter($ids,function($id){return !preg_match('/^[1-9][0-9]*$/D',$id);})) $issues[]='native_roster_scope_requires_review';
            else $nativeProof=array('activeRunIds'=>array_map('intval',$ids),'observedThroughEventId'=>(int)$native['observed_through']);
        }
        if ($currentAssignment && $currentAssignment['nativeRunId'] && $quantity===1.0) {
            // Current-class evidence is separate from original booking evidence.
            // One primary statement binds exact membership and its audit watermark.
            $s=$currentAssignment['schedule'];
            $observation=$read->fetchRow('SELECT (SELECT COUNT(*) FROM '.$resource->getTableName('course_runs').' r
                JOIN '.$resource->getTableName('course_run_enrolments').' e ON e.run_id=r.run_id
                WHERE r.run_id=? AND r.product_id=? AND r.course_sku=? AND r.course_start_date=? AND r.course_end_date=?
                AND r.course_start_time=? AND r.course_end_time=? AND LOWER(TRIM(e.learner_email))=?) AS member_count,
                (SELECT COALESCE(MAX(event_id),0) FROM '.$resource->getTableName('mmd_tms_native_roster_event').') AS observed_through',
                array($currentAssignment['nativeRunId'],$row['product_id'],$row['sku'],$s['startDate'],$s['endDate'],$s['startTime'],$s['endTime'],$email));
            $currentAssignment['nativeRosterObservation']=array('activeRunIds'=>(int)$observation['member_count']?array($currentAssignment['nativeRunId']):array(),
                'observedThroughEventId'=>(int)$observation['observed_through']);
        }
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)) $issues[]='valid_learner_email_required';
        $billing=$read->fetchRow($read->select()->from($resource->getTableName('sales/order_address'),
            array('firstname','lastname','telephone','street','city','region','postcode','country_id','company'))
            ->where('parent_id = ?',$row['order_id'])->where('address_type = ?','billing')->order('entity_id ASC')->limit(1));
        list($company,$learner)=$this->orderParties($read,$resource,$row,$billing?:array());
        $runIds=array();foreach (array('Course Run ID','SSG Course Run ID','TPG Course Run ID') as $label)
            if (!empty($labels[$label])) $runIds[]=$labels[$label];
        $runIds=array_values(array_unique($runIds));
        if (count($runIds)>1) $issues[]='conflicting_authoritative_run_ids';
        $runId=count($runIds)===1 && preg_match('/^[A-Za-z0-9_-]{1,100}$/D',$runIds[0])?$runIds[0]:null;
        $sessions=array();
        // A date range is not evidence that teaching occurs on every day.
        // Multi-day options retain their bounds and wait for actual sessions.
        if ($dates && $dates[0]===$dates[1] && $times && !in_array('conflicting_option_labels',$issues,true)) {
            $zone=new DateTimeZone('Asia/Singapore');$start=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$dates[0].' '.$times[0],$zone);
            $end=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$dates[1].' '.$times[1],$zone);
            if ($start && $end && $end>$start && $start->format('Y-m-d H:i:s')===$dates[0].' '.$times[0]
                && $end->format('Y-m-d H:i:s')===$dates[1].' '.$times[1]) $sessions[]=array(
                'sourceSessionId'=>null,'startAt'=>$start->format('c'),'endAt'=>$end->format('c'),
                'deliveryMode'=>$delivery['mode'],'venue'=>$delivery['venue']);
        }
        $excluded=$quantity===1.0 && (bool)$read->fetchOne($read->select()->from($resource->getTableName('course_learner_excludes'),array('product_id'))
            ->where('product_id = ?',$row['product_id'])->where('LOWER(TRIM(learner_email)) = ?',$email)->limit(1));
        $cancelled=$excluded || strtolower((string)$row['state'])==='canceled' || preg_match('/^(?:cancelled|canceled|withdrawn|rejected)$/iD',(string)$row['status'])
            || $quantity>0 && (float)$row['qty_canceled']>=$quantity;
        $total=(float)$row['grand_total'];$paid=(float)$row['total_paid'];$refund=(float)$row['total_refunded'];
        $payment=$refund>0 && $refund>=$paid && $paid>0?'refunded':($paid>0?($paid>=$total?'paid':'partially_paid'):'unpaid');
        $hints=$read->isTableExists($resource->getTableName('mmd_tms_registration_request'))?$read->fetchAll($read->select()->from($resource->getTableName('mmd_tms_registration_request'),array('registration_id','operational_class_id','request_hash','idempotency_key'))
            ->where('provider_id = ?',$target['providerId'])->where('site_key = ?',$target['siteKey'])->where('store_id = ?',$target['storeId'])
            ->where('order_id = ?',$row['order_id'])->where('product_id = ?',$row['product_id'])->where('idempotency_key LIKE ?','mms-registration:%')->limit(2)):array();
        if (count($hints)>1) $issues[]='multiple_tms_registration_hints';
        $selected=array();$buy=is_array($options['info_buyRequest']??null)?$options['info_buyRequest']:array();
        foreach (is_array($buy['options']??null)?$buy['options']:array() as $key=>$value) {
            if (!preg_match('/^[1-9][0-9]*$/D',(string)$key) || !is_scalar($value) || strlen((string)$value)>2000) {
                $issues[]='unsupported_product_option_values';continue;
            }
            $selected[(string)$key]=(string)$value;
        }
        if (!$selected) {$selected=(object)array();$issues[]='catalogue_mapping_missing';}
        $nativeClass=null;
        if (preg_match('/^C[0-9]/',$row['sku']) && $dates && $times) {
            $classes=$read->fetchAll($read->select()->from($resource->getTableName('course_runs'),array('run_id','class_id','gcal_event_id'))
                ->where('product_id = ?',$row['product_id'])->where('course_start_date = ?',$dates[0])->where('course_end_date = ?',$dates[1])
                ->where('course_start_time = ?',$times[0])->where('course_end_time = ?',$times[1])->limit(2));
            if (count($classes)>1) $issues[]='native_class_ambiguous';
            elseif ($classes) $nativeClass=array('runId'=>(int)$classes[0]['run_id'],'classId'=>(string)$classes[0]['class_id'],'eventId'=>$classes[0]['gcal_event_id']?:null);
        }
        return array('orderId'=>(int)$row['order_id'],'orderItemId'=>(int)$row['item_id'],'registrationNumber'=>(string)$row['increment_id'],
            'modifiedAt'=>$row['modified_at'],
            'productId'=>(int)$row['product_id'],'courseCode'=>(string)$row['sku'],'courseTitle'=>(string)$row['name'],
            'sourceStatus'=>$cancelled?'Cancelled':'Received','paymentStatus'=>$payment,'emailSent'=>(bool)$row['email_sent'],
            'startDate'=>$dates?$dates[0]:null,'endDate'=>$dates?$dates[1]:null,'externalRunId'=>$runId,'sessions'=>$sessions,
            'person'=>array('email'=>$quantity===1.0 || $calendarPurpose?$email:null,'name'=>trim(preg_replace('/\s+\.$/','',trim($row['customer_firstname'].' '.$row['customer_lastname']))),
                'phone'=>$billing?(string)$billing['telephone']:null),
            'orderDetails'=>$billing?array('firstname'=>(string)$billing['firstname'],'lastname'=>(string)$billing['lastname'],
                'telephone'=>(string)$billing['telephone'],'billing_street'=>(string)$billing['street'],'billing_city'=>(string)$billing['city'],
                'billing_region'=>(string)$billing['region'],'billing_postcode'=>(string)$billing['postcode'],'billing_country_id'=>(string)$billing['country_id']):null,
            'productMapping'=>array('siteKey'=>$target['siteKey'],'storeId'=>$target['storeId'],'productId'=>(int)$row['product_id'],
                'courseCode'=>(string)$row['sku'],'options'=>$selected,'reference'=>'mms-order-item:'.$row['item_id']),
            'registrationIdHint'=>count($hints)===1?$hints[0]['registration_id']:null,
            'operationalClassIdHint'=>count($hints)===1?$hints[0]['operational_class_id']:null,
            'requestHashHint'=>count($hints)===1?$hints[0]['request_hash']:null,'idempotencyKeyHint'=>count($hints)===1?$hints[0]['idempotency_key']:null,
            'facts'=>array('orderStatus'=>(string)$row['status'],'orderState'=>(string)$row['state'],'nativeProductExclusion'=>$excluded,'quantity'=>(string)$row['qty_ordered'],'quantityCancelled'=>(string)$row['qty_canceled'],
                'orderGrandTotal'=>$row['grand_total'],'orderPaid'=>$row['total_paid'],'orderDue'=>$row['total_due'],'orderRefunded'=>$row['total_refunded'],
                'courseDateLabel'=>$labels['Course Date']??null,'courseTimeLabel'=>$labels['Course Time']??null,
                'courseStartTime'=>$times?$times[0]:null,'courseEndTime'=>$times?$times[1]:null,'nativeRosterObservation'=>$nativeProof,'currentAssignment'=>$currentAssignment,
                'deliveryLabels'=>array_intersect_key($labels,array_flip(array('Mode','Training Mode','Mode of Training','Delivery Mode','Class Type','Venue','Training Venue','Location'))),
                // "Self-Sponsored" / "Employer-Sponsored" as chosen at checkout; null when the product has no such option.
                // The LMS order enrolment flow sends the SWDA form or the company form by it.
                'sponsorship'=>$this->sponsorshipLabel($labels),
                // The order's Enhanced SFEC tick at checkout (SG funded company or mixed carts), for the LMS invoice.
                'enhancedSfec'=>$this->enhancedSfec($read,$resource,(int)$row['order_id']),
                // The funding the learner chose (user request 2026-12-19, for the grant application): the item's
                // "Funding Eligibility" option and the order's payment option code (cheque = WSQ/CASL/SFC
                // Funding, citrep = IBF-STS, purchaseorder, invoicing, bankpayment, cash = PayNow, hitpay).
                'fundingEligibility'=>$this->optionLabel($labels,'Funding Eligibility'),
                'paymentMethod'=>$this->paymentMethod($read,$resource,(int)$row['order_id']),
                // Funded-only cart, self- or company-sponsored (user requests 2026-12-19, self 2026-12-20): the
                // funding chosen apart from the payment, as the funding payment code it stands for (cheque =
                // WSQ/CASL, citrep = IBF-STS); null for a mixed cart, whose paymentMethod may be the funding
                // itself. paymentMethod is then the (net) fee payment (sfec = Enhanced SFEC, with enhancedSfec true).
                'fundingOption'=>$this->fundingOption($read,$resource,(int)$row['order_id'])),
            // TPG enrolment details from SG checkout step 2 (user request 2026-12-19): the sponsoring
            // company (with UEN and contact) and a self-sponsored learner's NRIC/FIN, date of birth,
            // nationality and education. In every receipt, pushed or pulled, so a later feed copy
            // never replaces the LMS's stored payload with one that lacks them.
            'company'=>$company,'learner'=>$learner,
            'nativeClass'=>$nativeClass,'issues'=>array_values(array_unique($issues)));
    }

    /**
     * The order's sponsoring company and self-sponsored learner, as the LMS forms name them:
     * company {name, uen, contactName, contactEmail, contactPhone} from the registration-only
     * payment fields, else SG checkout step 2 (billing company, mmd_company_uen, the person who
     * filled it in); learner {nric, dateOfBirth, nationality, educationLevel, usesSfc, sfcAmount}. Null when absent.
     */
    private function orderParties($read,$resource,array $row,array $billing)
    {
        static $hasColumns=null,$hasSfc=null,$hasSfcAmount=null;
        $orders=$resource->getTableName('sales/order');
        if ($hasColumns===null) {$cols=$read->describeTable($orders);$hasColumns=array_key_exists('mmd_learner_nric',$cols);$hasSfc=array_key_exists('mmd_learner_uses_sfc',$cols);$hasSfcAmount=array_key_exists('mmd_learner_sfc_amount',$cols);}
        $tpg=$hasColumns?$read->fetchRow($read->select()->from($orders,array_merge(array('mmd_learner_nric','mmd_learner_dob',
            'mmd_learner_nationality','mmd_learner_education','mmd_company_uen'),$hasSfc?array('mmd_learner_uses_sfc'):array(),$hasSfcAmount?array('mmd_learner_sfc_amount'):array()))->where('entity_id = ?',(int)$row['order_id'])):array();
        $tpg=$tpg?:array();
        $raw=(string)$read->fetchOne($read->select()->from($resource->getTableName('sales_flat_order_payment'),array('additional_information'))
            ->where('parent_id = ?',(int)$row['order_id'])->limit(1));
        $info=$raw!==''?@unserialize($raw,array('allowed_classes'=>false)):array();
        $info=is_array($info)?$info:array();

        $company=array();
        foreach (array('company_name'=>'name','company_reg_no'=>'uen','contact_name'=>'contactName',
            'contact_email'=>'contactEmail','contact_phone'=>'contactPhone') as $key=>$field) {
            $value=isset($info[$key]) && is_scalar($info[$key])?trim((string)$info[$key]):'';
            if ($value!=='') $company[$field]=mb_substr($value,0,200);
        }
        if (empty($company['name']) && trim((string)($billing['company']??''))!=='') $company['name']=mb_substr(trim((string)$billing['company']),0,200);
        $uen=trim((string)($tpg['mmd_company_uen']??''));
        if ($uen!=='') {
            if (empty($company['uen'])) $company['uen']=$uen;
            $contact=array('contactName'=>trim(($billing['firstname']??'').' '.($billing['lastname']??'')),
                'contactEmail'=>strtolower(trim((string)$row['customer_email'])),'contactPhone'=>trim((string)($billing['telephone']??'')));
            foreach ($contact as $field=>$value) if (empty($company[$field]) && $value!=='') $company[$field]=mb_substr($value,0,200);
        }
        $learner=null;
        if (trim((string)($tpg['mmd_learner_nric']??''))!=='' && strpos($tpg['mmd_learner_nric'],'*')===false) $learner=array(   // not a masked one (Data Sanitisation)
            'nric'=>(string)$tpg['mmd_learner_nric'],'dateOfBirth'=>(string)$tpg['mmd_learner_dob'],
            'nationality'=>(string)$tpg['mmd_learner_nationality'],'educationLevel'=>(string)$tpg['mmd_learner_education']);
        // "Will you use SkillsFuture Credit?" at step 2 (2026-12-20): No lets the LMS enrol at once; Yes
        // sends the SWDA Personal Form for the claim step. Left out for orders placed before the question.
        if ($learner && isset($tpg['mmd_learner_uses_sfc']) && $tpg['mmd_learner_uses_sfc']!==null) $learner['usesSfc']=(bool)(int)$tpg['mmd_learner_uses_sfc'];
        // Yes: the SkillsFuture Credit amount the learner said they will claim (2026-12-20), in SGD.
        if ($learner && !empty($learner['usesSfc']) && (float)($tpg['mmd_learner_sfc_amount']??0)>0) $learner['sfcAmount']=round((float)$tpg['mmd_learner_sfc_amount'],2);
        return array($company?:null,$learner);
    }

    /**
     * The receipts of one order's funded (TGS-) items: the same receipt the feed gives the LMS
     * (purpose 'calendar'), for the push at order time (MMD_Courses_Model_LmsOrderPush, user rule
     * 2026-12-17). Read from the primary connection, the order's own store only. Empty when the
     * feed scope (mmd/tms_registration/provider_id, site_key, store_id) is not set.
     */
    public function orderReceipts($orderId)
    {
        $target=$this->configuredTarget();
        if (!$target || (int)$orderId<1) return array();
        $resource=Mage::getSingleton('core/resource');
        $read=$resource->getConnection('core_write');
        list($select)=$this->salesItemSelect($read,$resource,$target['storeId'],true);
        $select->where('i.order_id = ?',(int)$orderId)->where('i.sku LIKE ?','TGS-%')->order('i.item_id ASC');
        $receipts=array();
        foreach ($read->fetchAll($select) as $row) $receipts[]=$this->receipt($read,$row,$target,true);
        return $receipts;
    }

    /** The feed scope this site serves, as the LMS sends it in a feed request. */
    public function configuredTarget()
    {
        $provider=(string)Mage::getStoreConfig('mmd/tms_registration/provider_id',0);
        $site=(string)Mage::getStoreConfig('mmd/tms_registration/site_key',0);
        $store=(int)Mage::getStoreConfig('mmd/tms_registration/store_id',0);
        if ($provider==='' || $site==='' || $store<1) return null;
        return array('providerId'=>$provider,'siteKey'=>$site,'storeId'=>$store,'countryCode'=>'SG');
    }

    public function bookingBounds($rawDate,$rawTime)
    {
        $dates=$this->dates(Mage::getModel('mmd_rolemanager/courseRunEnrolmentService'),$rawDate);$times=$this->singleTimeSpan($rawTime);
        return $dates && $times?array('startDate'=>$dates[0],'endDate'=>$dates[1],'startTime'=>$times[0],'endTime'=>$times[1]):null;
    }

    /**
     * Did the buyer tick Enhanced SFEC at checkout? Payment additional_information
     * 'enhanced_sfec' (MMD_FundedPayment, user rule 2026-12-19).
     */
    private function enhancedSfec($read,$resource,$orderId)
    {
        $raw=(string)$read->fetchOne($read->select()->from($resource->getTableName('sales_flat_order_payment'),array('additional_information'))
            ->where('parent_id = ?',$orderId)->limit(1));
        $info=$raw!==''?@unserialize($raw,array('allowed_classes'=>false)):array();
        return is_array($info) && !empty($info[MMD_FundedPayment_Helper_Data::SFEC_KEY]);
    }

    /** The order's Funding Options choice as a funding payment code ('cheque' / 'citrep'), or null. */
    private function fundingOption($read,$resource,$orderId)
    {
        $raw=(string)$read->fetchOne($read->select()->from($resource->getTableName('sales_flat_order_payment'),array('additional_information'))
            ->where('parent_id = ?',$orderId)->limit(1));
        $info=$raw!==''?@unserialize($raw,array('allowed_classes'=>false)):array();
        $key=is_array($info) && isset($info[MMD_FundedPayment_Helper_Data::FUNDING_KEY])?(string)$info[MMD_FundedPayment_Helper_Data::FUNDING_KEY]:'';
        return MMD_FundedPayment_Helper_Data::FUNDING_OPTIONS[$key]??null;
    }

    /** The order's payment option code, or null. */
    private function paymentMethod($read,$resource,$orderId)
    {
        $code=(string)$read->fetchOne($read->select()->from($resource->getTableName('sales_flat_order_payment'),array('method'))
            ->where('parent_id = ?',$orderId)->limit(1));
        return $code!==''?$code:null;
    }

    /** The value of the order item's "Sponsorship" option (same match as MMD_Proforma_Helper_Data). */
    private function sponsorshipLabel(array $labels)
    {
        return $this->optionLabel($labels,'Sponsorship');
    }

    /** The value of the order item's option whose title contains $title, or null. */
    private function optionLabel(array $labels,$title)
    {
        foreach ($labels as $label=>$value) {
            if (stripos((string)$label,$title)!==false && trim((string)$value)!=='') return mb_substr(trim((string)$value),0,100);
        }
        return null;
    }
    private function bookingOptionLabels($raw, array &$issues)
    {
        $raw=(string)$raw;
        $options=$raw!==''?@unserialize($raw,array('allowed_classes'=>false)):array();
        if (!is_array($options)) $options=json_decode($raw,true);
        if (!is_array($options)) {$options=array();$issues[]='unreadable_product_options';}
        $labels=array();
        foreach (is_array($options['options']??null)?$options['options']:array() as $option) {
            if (!is_array($option)) continue;
            $print=$option['print_value']??null;$rawValue=$print!==null && $print!==''?$print:($option['value']??'');
            if (!is_string($option['label']??null) || !is_scalar($rawValue)) {$issues[]='unsupported_option_label_value';continue;}
            $key=trim($option['label']);$value=trim((string)$rawValue);
            if (isset($labels[$key]) && $labels[$key]!==$value) $issues[]='conflicting_option_labels';
            $labels[$key]=mb_substr($value,0,2000);
        }
        return $labels;
    }

    private function dates($parser,$raw)
    {
        $raw=trim($raw);$weekday=null;
        $raw=trim(preg_replace('/\s*\[(?:zoom\s*only|zoom|online|virtual|physical|classroom|hybrid)\]\s*$/i','',$raw));
        if (preg_match('/(?:\s+|,\s*|\s*[\(\[])(Mon(?:day)?|Tue(?:s(?:day)?)?|Wed(?:nesday)?|Thu(?:r(?:s(?:day)?)?)?|Fri(?:day)?|Sat(?:urday)?|Sun(?:day)?)\s*[\)\]]?$/iD',$raw,$suffix)) {
            $weekday=ucfirst(strtolower(substr($suffix[1],0,3)));$raw=trim(substr($raw,0,-strlen($suffix[0])));
        }
        // The legacy parser trims text after the first year. Guard explicit ISO
        // ranges and unrecognized multi-date text before treating it as one day.
        if (preg_match('/^(\d{4}-\d{2}-\d{2})\s+(?:-|to)\s+(\d{4}-\d{2}-\d{2})$/iD',$raw,$match)) $dates=array($match[1],$match[2]);
        else {
            $dates=$parser->_parseDate($raw);
            if ($dates && $dates[0]===$dates[1] && !preg_match('/^(?:\d{4}-\d{2}-\d{2}|\d{1,2}[\/-]\d{1,2}[\/-]\d{4}|\d{1,2}\s+[A-Za-z]{3,9}\s+\d{4}|[A-Za-z]{3,9}\s+\d{1,2},?\s+\d{4})$/D',$raw)) return null;
        }
        if (!$dates || $dates[1]<$dates[0]) return null;
        foreach ($dates as $value) {
            $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value,new DateTimeZone('Asia/Singapore'));
            if (!$date || $date->format('Y-m-d')!==$value) return null;
        }
        if ($weekday && $dates[0]===$dates[1] && $date->format('D')!==$weekday) return null;
        return $dates;
    }

    private function singleTimeSpan($raw)
    {
        $raw=strtolower(preg_replace('/\s+/','',str_replace('.',':',trim($raw))));
        if (!preg_match('/^(\d{1,2})(?::(\d{2}))?(am|pm)?(?:-|to|–|—)(\d{1,2})(?::(\d{2}))?(am|pm)?$/uD',$raw,$match)) return null;
        $result=array();foreach (array(1,4) as $offset) {
            $hour=(int)$match[$offset];$minute=(int)($match[$offset+1]??0);$meridiem=$match[$offset+2]??'';
            if ($minute>59 || ($meridiem!==''?($hour<1 || $hour>12):$hour>23)) return null;
            if ($meridiem!=='') $hour=$hour%12+($meridiem==='pm'?12:0);
            $result[]=sprintf('%02d:%02d:00',$hour,$minute);
        }
        return $result[1]>$result[0]?$result:null;
    }

    private function delivery(array $labels)
    {
        $modes=array();$venues=array();$issues=array();$values=array();
        foreach (array('Mode','Training Mode','Mode of Training','Delivery Mode','Class Type') as $label)
            if (!empty($labels[$label])) $values[]=$labels[$label];
        if (preg_match('/\[([^\]]+)\]\s*$/',$labels['Course Date']??'',$annotation)) $values[]=$annotation[1];
        foreach ($values as $value) {
            if (preg_match('/\bhybrid\b/i',$value)) {$modes[]='Hybrid';continue;}
            if (preg_match('/\b(?:virtual|online|zoom)\b/i',$value)) $modes[]='Virtual';
            if (preg_match('/\b(?:physical|classroom|in.person|face.to.face)\b/i',$value)) $modes[]='Physical';
        }
        $modes=array_values(array_unique($modes));if (count($modes)>1) $issues[]='conflicting_delivery_modes';
        foreach (array('Venue','Training Venue','Location') as $label) if (!empty($labels[$label])) $venues[]=$labels[$label];
        $venues=array_values(array_unique($venues));if (count($venues)>1) $issues[]='conflicting_venue_labels';
        return array('mode'=>count($modes)===1?$modes[0]:'Unknown','venue'=>count($venues)===1?$venues[0]:null,'issues'=>$issues);
    }
}
