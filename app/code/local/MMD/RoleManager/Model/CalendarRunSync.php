<?php
/** Direct Calendar reader. Integration metadata points at the existing MMS class and roster. */
class MMD_RoleManager_Model_CalendarRunSync extends MMD_RoleManager_Model_Cron_GoogleCalendarSync
{
    public function enabledForCode($code)
    {
        return Mage::getStoreConfigFlag('mmd/gcal_import/apply_enabled') && $this->scopedForCode($code);
    }

    protected function scopedForCode($code)
    {
        if (!Mage::getStoreConfigFlag('mmd/gcal_import/enabled') || strtoupper(getenv('MMS_COUNTRY_CODE') ?: 'SG') !== 'SG') return false;
        $code = strtoupper(trim((string)$code));
        $scope = array_filter(array_map('trim', explode(',', strtoupper((string)Mage::getStoreConfig('mmd/gcal_import/course_allowlist')))));
        return preg_match('/^C[0-9][A-Z0-9-]*$/D', $code) && (in_array('C*', $scope, true) || in_array($code, $scope, true));
    }

    protected function table($name) { return Mage::getSingleton('core/resource')->getTableName($name); }
    protected function db() { return Mage::getSingleton('core/resource')->getConnection('core_write'); }
    public function link($runId)
    {
        $db = $this->db();
        return $db->isTableExists($this->table('mmd_calendar_run_link'))
            ? ($db->fetchRow('SELECT * FROM '.$this->table('mmd_calendar_run_link').' WHERE run_id=?', array((int)$runId)) ?: null) : null;
    }

    public function refresh($dryRun = true, $runId = null)
    {
        if (!Mage::getStoreConfigFlag('mmd/gcal_import/enabled')) return array();
        if (strtoupper(getenv('MMS_COUNTRY_CODE') ?: 'SG')!=='SG') return array('skipped: direct Calendar import is scoped to SG');
        $gmail = Mage::helper('mmd_email/gmail');
        if (!$gmail->hasServiceAccount()) throw new RuntimeException('Calendar import has no credentials.');
        $this->_calendarId = $this->_calendarId();
        if ($this->_calendarId === '') throw new RuntimeException('Calendar import has no configured Calendar.');
        $this->_tz = 'Asia/Singapore';
        $this->_token = $gmail->getServiceAccountToken(self::SCOPE);
        return $this->refreshRuns($dryRun || !Mage::getStoreConfigFlag('mmd/gcal_import/apply_enabled'), $runId);
    }

    protected function pages($path, array $query)
    {
        $items = $seen = array();
        do {
            $page = $this->_api('GET', $path.'?'.http_build_query($query));
            if (!isset($page['items']) || !is_array($page['items'])) throw new RuntimeException('Incomplete Calendar response.');
            foreach ($page['items'] as $event) $items[] = $event;
            $token = $page['nextPageToken'] ?? null;
            if ($token !== null) {
                if (isset($seen[$token])) throw new RuntimeException('Calendar pagination did not advance.');
                $seen[$token] = true; $query['pageToken'] = $token;
            }
        } while ($token !== null);
        return $items;
    }

    protected function metadata(array $event)
    {
        $text = html_entity_decode(strip_tags(preg_replace('#<br\s*/?>|</(?:p|div|li)>#i', "\n", ($event['description'] ?? '')."\n".($event['summary'] ?? ''))), ENT_QUOTES, 'UTF-8');
        $values = array();
        foreach (array('code'=>'Course\s+Code', 'class'=>'(?:MMS\s+)?Class\s+ID', 'key'=>'(?:MMS\s+)?Class\s+Key') as $key=>$label) {
            preg_match_all('/\b'.$label.'\s*:\s*([A-Z0-9_-]+)/i', $text, $m);
            $found = array_values(array_unique(array_map('strtoupper', $m[1])));
            if (count($found)>1) throw new RuntimeException('Conflicting Calendar '.$key.' identifiers.');
            $values[$key] = $found[0] ?? '';
        }
        // Registered Add Orders source emits a bare code; the older MMS writer
        // emits Course: Title (C...). Neither is a Class ID.
        if (!$values['code']) {
            $description=trim(strip_tags($event['description']??''));
            if (preg_match('/^C[0-9][A-Z0-9-]*$/iD',$description)) $values['code']=strtoupper($description);
            elseif (preg_match('/^Course:\s*[^\r\n]+\((C[0-9][A-Z0-9-]*)\)\s*$/mi',$text,$m)) $values['code']=strtoupper($m[1]);
        }
        return $values;
    }

    protected function identity($value) { return hash('sha256', $this->_calendarId."\n".$value); }

    /** Fetch the whole Calendar, including finite recurring instances, before any business write. */
    protected function refreshRuns($dryRun, $onlyRun)
    {
        $db=$this->db(); $lock='mmd-calendar-import-'.substr($this->identity('lock'),0,35);
        if (!(int)$db->fetchOne('SELECT GET_LOCK(?,0)', array($lock))) return array('skipped: Calendar import already running');
        try {
            $runs=$db->fetchAll('SELECT * FROM '.$this->table('course_runs'));
            $links=$db->fetchAll('SELECT * FROM '.$this->table('mmd_calendar_run_link').' WHERE calendar_id=?', array($this->_calendarId));
            $refs=$db->fetchAll('SELECT * FROM '.$this->table('mmd_calendar_event_link').' WHERE calendar_id=?', array($this->_calendarId));
            $byId=$byClass=$byIdentity=$byEvent=array();
            foreach ($runs as $r) { $byId[(int)$r['run_id']]=$r; $byClass[strtoupper($r['class_id'])][]=(int)$r['run_id']; }
            $links=array_values(array_filter($links,function($l) use($byId){return isset($byId[(int)$l['run_id']]) && $this->scopedForCode($byId[(int)$l['run_id']]['course_sku']);}));
            foreach ($links as $l) $byIdentity[$l['identity_hash']]=$l;
            foreach ($refs as $r) $byEvent[$r['event_id']][]=(int)$r['run_id'];
            // Legacy saved MMS references can adopt an exact event without a TMS UUID.
            foreach ($runs as $r) if (!empty($r['gcal_event_id'])) $byEvent[$r['gcal_event_id']][]=(int)$r['run_id'];
            $path='/calendars/'.rawurlencode($this->_calendarId).'/events';
            $roots=$this->pages($path, array('singleEvents'=>'false','showDeleted'=>'true','maxResults'=>2500));
            $rootIds=array_fill_keys(array_column($roots,'id'),true); $listedChildren=array();
            foreach ($roots as $event) if (!empty($event['recurringEventId'])) $listedChildren[$event['recurringEventId']][]=$event;
            $groups=$problems=$seenRuns=array();
            foreach ($roots as $root) {
                if (empty($root['id'])) continue;
                // events.list also returns modified instances. Expand their parent once.
                if (!empty($root['recurringEventId']) && isset($rootIds[$root['recurringEventId']])) continue;
                try {
                    if (strlen($root['id'])>255) throw new RuntimeException('Calendar event ID exceeds supported MMS reference length.');
                    $meta=$this->metadata($root);
                    $bound=$byEvent[$root['id']] ?? array();
                    foreach ($listedChildren[$root['id']]??array() as $child) $bound=array_merge($bound,$byEvent[$child['id']]??array());
                    $bound=array_values(array_unique($bound));
                    $id=$bound[0] ?? null;
                    $code=$meta['code'] ?: ($id ? $byId[$id]['course_sku'] : '');
                    $key=$meta['key'] ? 'key:'.$code.':'.$meta['key'] : 'event:'.$root['id'];
                    // A deleted, unlinked duplicate is not a new class candidate.
                    // Saved roots/instances and owned Class Keys still hold on cancellation.
                    if (($root['status']??'')==='cancelled' && !$bound && !isset($byIdentity[$this->identity($key)])) continue;
                    if ($code==='') {
                        $candidateCodes=array();
                        foreach (array_merge(array($root),$listedChildren[$root['id']]??array()) as $candidate) {
                            $candidateMeta=$this->metadata($candidate);
                            if ($candidateMeta['code']) $candidateCodes[]=$candidateMeta['code'];
                            $named=$byClass[$candidateMeta['class']]??array();
                            if (count($named)===1) $candidateCodes[]=strtoupper($byId[$named[0]]['course_sku']);
                        }
                        $candidateCodes=array_values(array_unique($candidateCodes));
                        if (count($candidateCodes)>1) throw new RuntimeException('Recurring instance has conflicting class identifiers.');
                        $code=$candidateCodes[0]??'';
                    }
                    if ($code==='') throw new RuntimeException('Calendar class needs an explicit Course Code.');
                    if (!$this->scopedForCode($code)) continue;
                    if (!empty($root['recurringEventId'])) throw new RuntimeException('Recurring parent was not returned; review the complete class before importing an isolated occurrence.');
                    $instances=array($root);
                    if (!empty($root['recurrence']) && ($root['status']??'')!=='cancelled') {
                        $rules=implode(';',$root['recurrence']);
                        if (!preg_match('/(?:COUNT=\d+|UNTIL=\d+)/', $rules)) throw new RuntimeException('Recurring class needs a finite COUNT or UNTIL.');
                        $instances=$this->pages($path.'/'.rawurlencode($root['id']).'/instances', array('showDeleted'=>'true','maxResults'=>2500));
                        if (count($instances)>366) throw new RuntimeException('Recurring class has more than 366 sessions; review its class grouping.');
                    }
                    // Resolve identity from every exact occurrence before grouping the series.
                    $codes=$meta['code']?array($meta['code']):array(); $keys=$meta['key']?array($meta['key']):array();
                    $evidence=array_merge(array($root),$instances);
                    foreach ($evidence as $event) {
                        $child=$this->metadata($event);
                        $bound=array_merge($bound,$byEvent[$event['id']]??array());
                        if ($child['class']) {
                            $named=$byClass[$child['class']]??array();
                            if (count($named)!==1) throw new RuntimeException('MMS Class ID is unknown or conflicts with the saved event.');
                            $bound[]=$named[0];
                        }
                        if ($child['code']) $codes[]=$child['code'];
                        if ($child['key']) $keys[]=$child['key'];
                    }
                    $bound=array_values(array_unique($bound)); $codes=array_values(array_unique($codes)); $keys=array_values(array_unique($keys));
                    if (count($bound)>1 || count($codes)>1 || count($keys)>1) throw new RuntimeException('Recurring instance has conflicting class identifiers.');
                    $id=$bound[0]??null; $code=$codes[0]??($id?$byId[$id]['course_sku']:''); $meta['key']=$keys[0]??'';
                    if ($code==='') throw new RuntimeException('Calendar class needs an explicit Course Code.');
                    if (!$this->scopedForCode($code)) continue;
                    if ($id && strtoupper($byId[$id]['course_sku'])!==$code) throw new RuntimeException('Calendar course code conflicts with the MMS class.');
                    if (!$id && preg_match('/\b(?:Day|Session|Part)\s*[2-9]/i', $root['summary']??'') && !$meta['key']) throw new RuntimeException('Later session needs the same Class Key or MMS Class ID as the first session.');
                    $key=$meta['key'] ? 'key:'.$code.':'.$meta['key'] : 'event:'.$root['id'];
                    if (strlen($key)>255) throw new RuntimeException('Calendar Class Key is too long.');
                    $known=$byIdentity[$this->identity($key)] ?? null;
                    if ($known) {
                        if ($id && $id!==(int)$known['run_id']) throw new RuntimeException('Class Key conflicts with the saved MMS class.');
                        $id=(int)$known['run_id'];
                    }
                    $groupKey=$id ? 'run:'.$id : $key;
                    if (isset($groups[$groupKey]) && $groups[$groupKey]['declared_key'] && $meta['key'] && $groups[$groupKey]['declared_key']!==$meta['key']) throw new RuntimeException('One MMS class has conflicting Calendar Class Keys.');
                    if (!isset($groups[$groupKey])) $groups[$groupKey]=array('id'=>$id,'code'=>$code,'key'=>$key,'declared_key'=>$meta['key'],'events'=>array(),'refs'=>array(),'errors'=>array());
                    $groups[$groupKey]['refs'][$root['id']]=true;
                    foreach ($instances as $event) {
                        $event=array_replace($root,$event); unset($event['recurrence']);
                        if (strlen($event['id'])>255) throw new RuntimeException('Calendar instance ID exceeds supported MMS reference length.');
                        $child=$this->metadata($event);
                        if (($child['code'] && $child['code']!==$code) || ($child['class'] && (!$id || $child['class']!==strtoupper($byId[$id]['class_id'])))
                            || ($child['key'] && $meta['key'] && $child['key']!==$meta['key'])) throw new RuntimeException('Recurring instance has conflicting class identifiers.');
                        $groups[$groupKey]['events'][$event['id']]=$event;
                        $groups[$groupKey]['refs'][$event['id']]=true;
                    }
                    if ($id) $seenRuns[$id]=true;
                } catch (RuntimeException $e) {
                    $problems[]=array('identity'=>$this->identity('event:'.$root['id']), 'run_id'=>$id ?? null, 'state'=>'needs_review','message'=>$e->getMessage());
                    if (isset($groupKey,$groups[$groupKey])) $groups[$groupKey]['errors'][]=$e->getMessage();
                }
                unset($id,$groupKey);
            }
            $out=array();
            foreach ($groups as $group) {
                if ($onlyRun!==null && (int)$group['id']!==(int)$onlyRun) continue;
                try {
                    foreach ($problems as $problem) if ($group['id'] && (int)$problem['run_id']===(int)$group['id']) $group['errors'][]=$problem['message'];
                    if ($group['errors']) throw new RuntimeException(implode(' ',array_unique($group['errors'])));
                    $result=$this->applyGroup($group,$byId,$dryRun);
                } catch (RuntimeException $e) { $result=array('identity'=>$this->identity($group['key']),'run_id'=>$group['id'],'state'=>'needs_review','message'=>$e->getMessage()); }
                $out[]=$result;
            }
            foreach ($links as $l) if (!isset($seenRuns[(int)$l['run_id']]) && ($onlyRun===null || (int)$onlyRun===(int)$l['run_id']))
                $problems[]=array('identity'=>$l['identity_hash'],'run_id'=>(int)$l['run_id'],'state'=>'needs_review','message'=>'Linked Calendar event is missing or no longer has a valid class identity.');
            foreach ($problems as $problem) if ($onlyRun===null || (int)$onlyRun===(int)$problem['run_id']) $out[]=$problem;
            if (!$dryRun) foreach ($out as $result) $this->receipt($result);
            return $out;
        } finally { $db->fetchOne('SELECT RELEASE_LOCK(?)',array($lock)); }
    }

    protected function sessions(array $events, $previous)
    {
        $sessions=$emails=$warnings=array();
        foreach ($events as $event) {
            if (($event['status']??'')==='cancelled') throw new RuntimeException('Calendar session was cancelled; review the class and its applicants before changing its schedule.');
            if (empty($event['start']['dateTime']) || empty($event['end']['dateTime'])) throw new RuntimeException('Calendar session needs explicit start and end times.');
            $tz=new DateTimeZone($this->_tz);
            $start=(new DateTimeImmutable($event['start']['dateTime']))->setTimezone($tz);
            $end=(new DateTimeImmutable($event['end']['dateTime']))->setTimezone($tz);
            if ($end<=$start || $start->format('Y-m-d')!==$end->format('Y-m-d')) throw new RuntimeException('Use one timed event per class day or a finite recurring series.');
            $summary=$event['summary']??''; $location=trim($event['location']??'');
            $mode=preg_match('/\bHYBRID\b/i',$summary)?3:(preg_match('/\b(VIRTUAL|ONLINE|ZOOM)\b/i',$summary)?2:(preg_match('/\b(PHYSICAL|CLASSROOM)\b/i',$summary)?1:(int)($previous['mode_of_training']??1)));
            $room=$this->meetLinkForEvent($event);
            if (!$room && preg_match('#^https://[^\s]+$#iD',$location)) $room=$location;
            if ((!filter_var($location,FILTER_VALIDATE_URL) && strlen($location)>255) || strlen($room)>512) throw new RuntimeException('Calendar venue or meeting link exceeds the supported MMS field length.');
            $key='s'.substr(hash('sha256',$this->_calendarId."\n".$event['id']),0,7);
            $sessions[]=array('key'=>$key,'source_id'=>$event['id'],'date'=>$start->format('Y-m-d'),'start_time'=>$start->format('H:i'),
                'end_time'=>$end->format('H:i'),'venue'=>filter_var($location,FILTER_VALIDATE_URL)?'':$location,'virtual_link'=>$room,'mode'=>$mode);
            if (!empty($event['attendeesOmitted'])) $warnings[]='Calendar attendee list is incomplete; trainer lookup requires review.';
            else foreach ($event['attendees']??array() as $a) {
                if (!empty($a['self']) || !empty($a['organizer']) || !empty($a['resource']) || ($a['responseStatus']??'')==='declined') continue;
                $email=strtolower(trim($a['email']??''));
                if ($email===strtolower($event['organizer']['email']??'') || $email===strtolower($this->_calendarId)) continue;
                if (filter_var($email,FILTER_VALIDATE_EMAIL) && strlen($email)<=128) $emails[$email][]=$event['id'];
            }
        }
        usort($sessions,function($a,$b){ return strcmp($a['date'].$a['start_time'],$b['date'].$b['start_time']); });
        if (!$sessions) throw new RuntimeException('Calendar class has no timed sessions.');
        $overlap=false;
        for ($i=1;$i<count($sessions);$i++) {
            if ($sessions[$i]['date']===$sessions[$i-1]['date'] && $sessions[$i]['start_time']<$sessions[$i-1]['end_time']) {
                $overlap=true;
                break;
            }
        }
        return array($sessions,$emails,array_values(array_unique($warnings)),$overlap);
    }

    protected function meetLinkForEvent(array $event)
    {
        // Reuse the current reader's validated native/pasted Meet extraction.
        return Mage::getModel('mmd_rolemanager/cron_googleCalendarRefresh')->calendarMeetLink($event);
    }

    protected function applyGroup(array $group, array $before, $dryRun)
    {
        $db=$this->db(); $website=(int)Mage::getStoreConfig('mmd/gcal_import/website_id');
        if (!$website || (int)Mage::app()->getWebsite($website)->getId()!==$website || strtoupper(getenv('MMS_COUNTRY_CODE') ?: 'SG')!=='SG') throw new RuntimeException('Calendar import requires an explicitly configured Singapore website.');
        $products=$db->fetchCol('SELECT p.entity_id FROM '.$this->table('catalog/product').' p JOIN '.$this->table('catalog/product_website').' pw ON pw.product_id=p.entity_id WHERE UPPER(TRIM(p.sku))=? AND pw.website_id=?',array($group['code'],$website));
        if (count($products)!==1) throw new RuntimeException('Resolve one existing MMS course in the configured website.');
        $product=(int)$products[0]; $id=$group['id'];
        list($sessions,$emails,$warnings,$overlap)=$this->sessions(array_values($group['events']),$id?($before[$id]??null):null);
        $first=reset($sessions); $last=end($sessions);
        $overlapMessage='Calendar class contains overlapping or duplicate sessions.';
        if ($overlap && !$id) throw new RuntimeException($overlapMessage.' An exact MMS class is required for trainer lookup.');
        if (!$id) {
            $matches=$db->fetchAll('SELECT * FROM '.$this->table('course_runs').' WHERE product_id=? AND course_start_date=? AND course_end_date=?',array($product,$first['date'],$last['date']));
            if (count($matches)>1) throw new RuntimeException('Multiple MMS runs match this course and date range; specify MMS Class ID.');
            if ($matches) {
                $id=(int)$matches[0]['run_id'];
                if (!isset($before[$id])) throw new RuntimeException('A matching run appeared during the Calendar read; retry for adoption.');
            }
            elseif ($last['date']<date('Y-m-d')) throw new RuntimeException('Historical Calendar class needs an existing MMS run for adoption.');
        }
        $prior=$id?($before[$id]??null):null;
        if ($prior && (int)$prior['product_id']!==$product) throw new RuntimeException('Class identity conflicts with the course.');
        if ($overlap && (!$prior || $first['date']!==$prior['course_start_date'] || $last['date']!==($prior['course_end_date'] ?: $prior['course_start_date'])
            || $last['date']<(new DateTimeImmutable('today',new DateTimeZone($this->_tz)))->format('Y-m-d'))) {
            throw new RuntimeException($overlapMessage.' Trainer lookup requires the full date range of a current or upcoming MMS class.');
        }
        if (!empty($prior['trainer_user_id']) || !empty($prior['trainer_option_id'])) $warnings=array();
        $set=array('course_start_date'=>$first['date'],'course_end_date'=>$last['date'],'course_start_time'=>$first['start_time'],'course_end_time'=>$last['end_time'],
            'num_sessions'=>count($sessions),'room'=>$first['venue'],'mode_of_training'=>$first['mode'],'gcal_event_id'=>$first['source_id']);
        if ($first['virtual_link']!=='') $set['virtual_link']=$first['virtual_link'];
        $trainerEvents=array();
        if (empty($prior['trainer_user_id']) && empty($prior['trainer_option_id'])) {
            $trainers=count($emails)<=100 && !$warnings ? Mage::getModel('courses/tmsImport')->matchTrainerEmails(array_keys($emails)) : array();
            if (count($trainers)===1) {
                $set['trainer_user_id']=$trainers[0]['user_id'];
                foreach ($trainers[0]['matched_emails'] as $email) {
                    $trainerEvents=array_merge($trainerEvents,$emails[$email]);
                }
                $trainerEvents=array_values(array_unique($trainerEvents));
            } else $warnings[]=count($trainers)>1?'Multiple active trainers are Calendar attendees; assign a trainer in MMS.':'No unique active MMS trainer matches the Calendar attendees.';
        }
        if ($overlap) $warnings[]=$overlapMessage;
        $existingLink=$id?$this->link($id):null;
        $identity=$existingLink['identity_hash']??$this->identity($group['key']);
        if ($existingLink) $group['key']=$existingLink['class_key'];
        $result=array('identity'=>$identity,'run_id'=>$id,'course_code'=>$group['code'],'class_id'=>$prior['class_id']??null,
            'class_start_date'=>$first['date'],'class_end_date'=>$last['date'],'class_start_time'=>$first['start_time'],'class_end_time'=>$last['end_time'],
            'state'=>$warnings?'needs_review':'ready','action'=>$id?'update':'create','warnings'=>$warnings,'session_count'=>count($sessions),'trainer_user_id'=>$set['trainer_user_id']??($prior['trainer_user_id']??null),'dry_run'=>$dryRun);
        if ($overlap) {
            $result['action']=isset($set['trainer_user_id'])?'assign_trainer':'review';
            $result['message']=$overlapMessage;
            $result['trainer_event_ids']=$trainerEvents;
        }
        $lock='mmd-class-product-'.$product;
        if (!(int)$db->fetchOne('SELECT GET_LOCK(?,15)',array($lock))) throw new RuntimeException('MMS class is busy.');
        $idLock=false;
        try {
            $db->beginTransaction();
            if ($id) {
                $fresh=$db->fetchRow('SELECT * FROM '.$this->table('course_runs').' WHERE run_id=? FOR UPDATE',array($id));
                if (!$fresh || $fresh!=$prior) throw new RuntimeException('MMS class changed during Calendar read; retry on the next sync.');
                $owned=$this->link($id);
                if (!$owned && $db->isTableExists($this->table('mmd_tms_run_link'))) {
                    $legacy=$db->fetchRow('SELECT result_json,active,provider_id FROM '.$this->table('mmd_tms_run_link').' WHERE run_id=?',array($id));
                    if ($legacy) {
                        $provider=(string)Mage::getStoreConfig('mmd/tms_handover/provider_id');
                        $oldResult=json_decode($legacy['result_json']??'',true)?:array();
                        if (!(int)$legacy['active'] || ($provider!=='' && $legacy['provider_id']!==$provider) || count(array_unique($oldResult['trainer_user_ids']??array()))>1) throw new RuntimeException('Legacy class has inactive, foreign-owner or multiple-trainer assignments; review the ownership cutover.');
                    }
                }
                if ($owned && $owned['calendar_id']!==$this->_calendarId) throw new RuntimeException('MMS class belongs to another Calendar.');
                if (!$owned && !empty($fresh['gcal_event_id']) && !isset($group['refs'][$fresh['gcal_event_id']])) throw new RuntimeException('MMS class is linked to a different event; identify its full class explicitly.');
                if (!$overlap) {
                    // A silent Admin edit must survive subsequent reads of the old Google dates.
                    if (!empty($fresh['rescheduled_days']) && json_decode($fresh['rescheduled_days'], true)
                        !== array_values(array_unique(array_column($sessions, 'date')))) {
                        throw new RuntimeException('Google Calendar dates differ from the rescheduled MMS days. Review the linked events.');
                    }
                    $old=$owned?json_decode($owned['sessions_json'],true):Mage::helper('mmd_rolemanager/handover')->sessions($id);
                    if ($owned) foreach ($old?:array() as $saved) if (!isset($group['events'][$saved['source_id']])) throw new RuntimeException('A previously linked Calendar session is missing; review before removing it from this class.');
                    // Attendance refers to session keys. Preserve keys on adoption
                    // when the exact session tuple has not changed.
                    foreach ($sessions as &$session) foreach ($old?:array() as $saved) {
                        if ($saved['date']===$session['date'] && $saved['start_time']===$session['start_time'] && $saved['end_time']===$session['end_time'] && !empty($saved['key'])) $session['key']=$saved['key'];
                    }
                    unset($session);
                    $scheduleChanged=$old ? $this->scheduleSignature($old)!==$this->scheduleSignature($sessions)
                        : array_intersect_key($set,array_flip(array('course_start_date','course_end_date','course_start_time','course_end_time')))!=array_intersect_key($fresh,array_flip(array('course_start_date','course_end_date','course_start_time','course_end_time')));
                    $attendance=$this->table('mmd_course_run_attendance');
                    $hasAttendance=$db->isTableExists($attendance) && $db->fetchOne('SELECT 1 FROM '.$attendance.' WHERE run_id=? LIMIT 1',array($id));
                    if ($hasAttendance && ($scheduleChanged || (!$owned && !$old))) throw new RuntimeException('Schedule change or first adoption affects recorded attendance; review required.');
                }
            } else {
                // Recheck after taking the same product lock as order materialisation.
                if ($db->fetchOne('SELECT 1 FROM '.$this->table('course_runs').' WHERE product_id=? AND course_start_date=? AND course_end_date=?',array($product,$first['date'],$last['date']))) throw new RuntimeException('A matching MMS run appeared during sync; retry for adoption.');
            }
            foreach ($group['refs'] as $event=>$unused) {
                $other=$db->fetchOne('SELECT run_id FROM '.$this->table('mmd_calendar_event_link').' WHERE identity_hash=?',array($this->identity($event)));
                if ($other && (!$id || (int)$other!==$id)) throw new RuntimeException('Calendar event already belongs to another MMS run.');
            }
            if (!empty($set['trainer_user_id']) && empty($prior['trainer_user_id'])) {
                $active=$db->fetchOne('SELECT u.user_id FROM '.$this->table('admin/user').' u JOIN '.$this->table('mmd_user_role_map')." r ON r.user_id=u.user_id AND r.role_code='trainer' WHERE u.user_id=? AND u.is_active=1 FOR UPDATE",array($set['trainer_user_id']));
                if (!$active) throw new RuntimeException('Trainer account changed during Calendar lookup; review required.');
            }
            if ($dryRun) { $db->rollBack(); return $result; }
            if ($overlap) {
                if (isset($set['trainer_user_id'])) $db->update($this->table('course_runs'),array('trainer_user_id'=>$set['trainer_user_id']),array('run_id = ?'=>$id));
                $db->commit();
                if ($trainerEvents) Mage::log(sprintf('Assigned trainer %d to run %d from Calendar events %s; overlapping sessions held for review.',
                    $set['trainer_user_id'],$id,implode(', ',$trainerEvents)),Zend_Log::INFO,self::LOG_FILE);
                return $result;
            }
            if (!$id) {
                $idLock=(bool)$db->fetchOne('SELECT GET_LOCK(?,15)',array('mmd-class-id'));
                if (!$idLock) throw new RuntimeException('Class ID allocator is busy.');
                $db->insert($this->table('course_runs'),$set+array('product_id'=>$product,'course_sku'=>$group['code'],
                    'class_id'=>MMD_RoleManager_Helper_Data::nextClassId($db,$this->table('course_runs'),MMD_RoleManager_Helper_Data::CLASS_ID_PREFIX),'vacancy'=>'A','created_by'=>'Google Calendar sync','created_at'=>gmdate('Y-m-d H:i:s')));
                $id=(int)$db->lastInsertId();
            } else {
                if (!empty($fresh['rescheduled_days'])) $set['rescheduled_days'] = null;
                $db->update($this->table('course_runs'),$set,array('run_id = ?'=>$id));
            }
            $db->insertOnDuplicate($this->table('mmd_calendar_run_link'),array('run_id'=>$id,'identity_hash'=>$identity,'calendar_id'=>$this->_calendarId,'class_key'=>$group['key'],
                'sessions_json'=>json_encode($sessions),'state'=>$result['state'],'warnings_json'=>json_encode($warnings),'synced_at'=>gmdate('Y-m-d H:i:s')));
            foreach ($group['refs'] as $event=>$unused) $db->insertOnDuplicate($this->table('mmd_calendar_event_link'),array('identity_hash'=>$this->identity($event),'run_id'=>$id,'calendar_id'=>$this->_calendarId,'event_id'=>$event),array('event_id'));
            $db->commit(); $result['run_id']=$id;
            return $result;
        } catch (Exception $e) { $db->rollBack(); throw $e; }
        finally { if ($idLock) $db->fetchOne('SELECT RELEASE_LOCK(?)',array('mmd-class-id')); $db->fetchOne('SELECT RELEASE_LOCK(?)',array($lock)); }
    }

    protected function scheduleSignature(array $sessions)
    {
        return array_map(function($s){return array($s['date'],$s['start_time'],$s['end_time']);},$sessions);
    }

    protected function receipt(array $result)
    {
        $db=$this->db();
        $db->insertOnDuplicate($this->table('mmd_calendar_sync_receipt'),array('identity_hash'=>$result['identity'],'run_id'=>$result['run_id'],'state'=>$result['state'],'detail_json'=>json_encode($result),'checked_at'=>gmdate('Y-m-d H:i:s')));
        if ($result['state']==='needs_review' && $result['run_id']) $db->update($this->table('mmd_calendar_run_link'),array('state'=>'needs_review','warnings_json'=>json_encode($result['warnings']??array($result['message']))),array('run_id = ?'=>$result['run_id']));
    }
}
