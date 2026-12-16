<?php
/** Real MMS/MySQL records and synthetic paginated Google events. */
if (getenv('MMS_HANDOVER_ISOLATED_TEST')!=='1') throw new RuntimeException('Isolated fixture required.');
$root=dirname(__DIR__,2); $xml=simplexml_load_file($root.'/app/etc/local.xml'); $c=$xml->global->resources->default_setup->connection;
if ((string)$c->host!=='mms-nonfunded-test-mysql' || (string)$c->dbname!=='mms_handover_test') throw new RuntimeException('Wrong fixture database.');
require $root.'/app/Mage.php'; Mage::app('admin');
Mage::getSingleton('admin/session');
$w=Mage::getSingleton('core/resource')->getConnection('core_write'); $checks=0;
function checkCalendarRun($ok,$message) { global $checks; if (!$ok) throw new RuntimeException($message); $checks++; }
// The older fixture bootstrap marks unknown migrations applied. Ensure this
// migration executes through the deployment runner rather than a SQL client.
$w->delete('schema_migrations',array('filename = ?'=>'9999zzzzzzzzzz-calendar-run-sync.sql'));
$w->delete('schema_migrations',array('filename = ?'=>'9999zzzzzzzzzzzz-trainer-calendar-emails.sql'));
passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/migrations/apply.php'),$status);
if ($status) exit($status);
class FixtureCalendarRunSync extends MMD_RoleManager_Model_CalendarRunSync {
    public $pages=array(); public $calls=array(); public $onRead;
    public function inspect($pages,$dryRun=false,$runId=null) { $this->pages=$pages;$this->calls=array();$this->_calendarId='fixture-direct';$this->_tz='Asia/Singapore';return $this->refreshRuns($dryRun,$runId); }
    protected function _api($method,$path,array $body=null,$etag=null) {
        if ($method!=='GET' || $body!==null) throw new RuntimeException('Unexpected Google write.');
        $this->calls[]=$path; parse_str(parse_url($path,PHP_URL_QUERY),$q);
        $key=parse_url($path,PHP_URL_PATH).'|'.($q['pageToken']??'first');
        if ($this->onRead) ($this->onRead)();
        if (!isset($this->pages[$key])) throw new RuntimeException('Unexpected Google read '.$key);
        return $this->pages[$key];
    }
}
$suffix=strtoupper(bin2hex(random_bytes(4)));$code='C'.hexdec($suffix);
foreach (array('enabled'=>'1','apply_enabled'=>'1','website_id'=>'1','course_allowlist'=>$code) as $k=>$v) Mage::app()->getStore()->setConfig('mmd/gcal_import/'.$k,$v);
$w->insert('catalog_product_entity',array('entity_type_id'=>4,'attribute_set_id'=>4,'type_id'=>'simple','sku'=>$code));$product=(int)$w->lastInsertId();
$w->insert('catalog_product_website',array('product_id'=>$product,'website_id'=>1));
$trainerIds=array();
foreach (array(1,2) as $n) {
    $w->insert('admin_user',array('username'=>'direct'.$suffix.$n.'@example.com','email'=>'direct'.$suffix.$n.'@example.com','firstname'=>'Direct','lastname'=>'Trainer','password'=>'fixture','is_active'=>1));
    $trainerIds[]=(int)$w->lastInsertId();$w->insert('mmd_user_role_map',array('user_id'=>end($trainerIds),'role_code'=>'trainer','is_primary'=>1));
}
$calendarEmails=Mage::getModel('mmd_rolemanager/trainerCalendarEmails');
$primaryEmail=strtolower('direct'.$suffix.'1@example.com');
$aliasEmail=strtolower('calendar'.$suffix.'@example.com');
$otherAlias=strtolower('other'.$suffix.'@example.com');
$w->insert('admin_user',array('username'=>$aliasEmail,'email'=>$aliasEmail,'firstname'=>'Existing','lastname'=>'Learner','password'=>'fixture','is_active'=>0));
$learnerAccount=(int)$w->lastInsertId();
$w->insert('mmd_user_role_map',array('user_id'=>$learnerAccount,'role_code'=>'learner','is_primary'=>1));
checkCalendarRun($calendarEmails->replace($trainerIds[0],strtoupper($aliasEmail)."\n".$otherAlias.",".$primaryEmail,'')===array($aliasEmail,$otherAlias),
    'Save multiple normalized aliases without storing the primary as an alias.');
$matches=Mage::getModel('courses/tmsImport')->matchTrainerEmails(array($aliasEmail,$primaryEmail,$otherAlias));
checkCalendarRun(count($matches)===1 && $matches[0]['user_id']===$trainerIds[0] && $matches[0]['email']===$primaryEmail
    && count($matches[0]['matched_emails'])===3,'Multiple addresses must identify the same active trainer.');
checkCalendarRun($calendarEmails->resolveAlias($aliasEmail,$w)===$trainerIds[0]
    && $w->fetchOne('SELECT role_code FROM mmd_user_role_map WHERE user_id=?',array($learnerAccount))==='learner',
    'Resolving the alias for trainer handover must preserve any learner account at that email.');
foreach (array($aliasEmail,strtolower('direct'.$suffix.'1@example.com'),'invalid address') as $badEmail) {
    $rejected=false;
    try { $calendarEmails->replace($trainerIds[1],$badEmail,''); }
    catch (InvalidArgumentException $e) { $rejected=true; }
    checkCalendarRun($rejected,'Reject invalid addresses and other trainer identities.');
}
$rejected=false;
try { $calendarEmails->replace($trainerIds[0],'',''); }
catch (InvalidArgumentException $e) { $rejected=true; }
checkCalendarRun($rejected && $calendarEmails->aliasesByTrainer()[$trainerIds[0]]===array($aliasEmail,$otherAlias),
    'A stale alias update must preserve changes saved by another operator.');
$event=function($id,$date,$key) use($code,$suffix) { return array('id'=>$id,'status'=>'confirmed','summary'=>'[VIRTUAL] Test course','description'=>'Course Code: '.$code."\nClass Key: ".$key,
    'start'=>array('dateTime'=>$date.'T09:00:00+08:00'),'end'=>array('dateTime'=>$date.'T17:00:00+08:00'),'hangoutLink'=>'https://meet.google.com/aaa-bbbb-ccc','location'=>'Room A',
    'attendees'=>array(array('email'=>'direct'.$suffix.'1@example.com'),array('email'=>'learner@example.com'))); };
$path='/calendars/fixture-direct/events';$svc=new FixtureCalendarRunSync();
Mage::app()->getStore()->setConfig('mmd/gcal_import/apply_enabled','0');
checkCalendarRun(!$svc->enabledForCode($code),'Preview configuration must not fence the existing TMS/Calendar writers.');
Mage::app()->getStore()->setConfig('mmd/gcal_import/apply_enabled','1');
checkCalendarRun($svc->enabledForCode($code),'Apply mode must enforce the configured course scope.');
$day1=$event('a-'.$suffix,'2098-01-10','multi-'.$suffix);$day2=$event('b-'.$suffix,'2098-01-11','multi-'.$suffix);
$pages=array($path.'|first'=>array('items'=>array($day1),'nextPageToken'=>'second'),$path.'|second'=>array('items'=>array($day2)));
$before=(int)$w->fetchOne('SELECT COUNT(*) FROM course_runs');
$preview=$svc->inspect($pages,true);
checkCalendarRun(count($preview)===1 && ($preview[0]['session_count']??0)===2,'Two session events must preview as one class. '.json_encode($preview));
checkCalendarRun($preview[0]['course_code']===$code && $preview[0]['class_start_date']==='2098-01-10' && $preview[0]['class_end_time']==='17:00','Preview must identify the course and proposed schedule for cutover review.');
checkCalendarRun((int)$w->fetchOne('SELECT COUNT(*) FROM course_runs')===$before,'Preview must not create a class.');
$result=$svc->inspect($pages); $runId=$result[0]['run_id'];
checkCalendarRun($result[0]['state']==='ready' && $runId>0,'Valid class should import. '.json_encode($result));
$run=$w->fetchRow('SELECT * FROM course_runs WHERE run_id=?',array($runId));
$writer=new ReflectionMethod('MMD_RoleManager_Model_Cron_GoogleCalendarSync','_syncRun');$writer->setAccessible(true);
checkCalendarRun(strpos($writer->invoke($svc,$run,false),'schedule owned by Google Calendar')!==false,'Enabled scope must prevent the legacy Calendar writer from sending a request.');
checkCalendarRun(preg_match('/^C\d{6,}$/',$run['class_id']) && $run['course_end_date']==='2098-01-11','MMS must allocate its own class ID and full range.');
checkCalendarRun((int)$run['trainer_user_id']===$trainerIds[0],'Unique active trainer attendee must be assigned.');
checkCalendarRun(count(Mage::helper('mmd_rolemanager/handover')->sessions($runId))===2,'Class views must receive the individual Calendar sessions.');
$w->insert('course_run_enrolments',array('product_id'=>$product,'run_id'=>$runId,'learner_email'=>'native-'.$suffix.'@example.com','learner_name'=>'Applicant'));
$svc->inspect($pages);checkCalendarRun((int)$w->fetchOne('SELECT COUNT(*) FROM course_runs')===$before+1,'Replay must not duplicate a class.');
checkCalendarRun((int)$w->fetchOne('SELECT COUNT(*) FROM course_run_enrolments WHERE run_id=?',array($runId))===1,'Calendar guests must not modify applicant membership.');
// Google lists overrides beside the parent. Class IDs may exist only on those overrides.
$parent=$day1;$parent['id']='parent-'.$suffix;$parent['description']=$code;$parent['recurrence']=array('RRULE:FREQ=DAILY;COUNT=2');
$overrides=array($day1,$day2);
foreach($overrides as &$override){$override['recurringEventId']=$parent['id'];$override['description']='Course Code: '.$code."\nMMS Class ID: ".$run['class_id'];}unset($override);
$obsolete=$parent;$obsolete['id']='obsolete-'.$suffix;$obsolete['status']='cancelled';$obsolete['description']=$overrides[0]['description'];
$overridesPages=array($path.'|first'=>array('items'=>array_merge(array($parent,$obsolete),$overrides)),$path.'/'.$parent['id'].'/instances|first'=>array('items'=>$overrides));
$overrideResult=$svc->inspect($overridesPages,true);
checkCalendarRun(count($overrideResult)===1 && $overrideResult[0]['run_id']===$runId && $overrideResult[0]['session_count']===2 && $overrideResult[0]['state']==='ready','Parent and listed overrides must resolve one exact MMS class, ignoring an unlinked cancelled duplicate. '.json_encode($overrideResult));
checkCalendarRun((int)$w->fetchOne('SELECT COUNT(*) FROM course_run_enrolments WHERE run_id=?',array($runId))===1,'Override preview must preserve the existing applicant.');
$cancelledInstance=$overridesPages;$cancelledInstance[$path.'/'.$parent['id'].'/instances|first']['items'][1]['status']='cancelled';
checkCalendarRun($svc->inspect($cancelledInstance,true)[0]['state']==='needs_review','A cancelled instance in the current series must still hold the complete class.');
$conflicting=$overridesPages;$conflicting[$path.'/'.$parent['id'].'/instances|first']['items'][1]['description']='Course Code: C999999999';
checkCalendarRun($svc->inspect($conflicting,true)[0]['state']==='needs_review','Conflicting occurrence course codes must not be adopted.');
$cancelledParent=$parent;$cancelledParent['status']='cancelled';
checkCalendarRun($svc->inspect(array($path.'|first'=>array('items'=>array_merge(array($cancelledParent),$overrides))),true)[0]['state']==='needs_review','A cancelled parent with a saved instance reference must still hold.');
$method=new ReflectionMethod('MMD_RoleManager_Model_CourseRunEnrolmentService','_findOrCreateRun');$method->setAccessible(true);
checkCalendarRun($method->invoke(Mage::getModel('mmd_rolemanager/courseRunEnrolmentService'),$product,$code,'2098-01-10','2098-01-11','10:00','18:00',Mage::getModel('sales/order_item'))===$runId,'Later booking must reuse Calendar run.');
$day1['attendees'][]=array('email'=>'direct'.$suffix.'2@example.com');
$svc->inspect(array($path.'|first'=>array('items'=>array($day1,$day2))));
checkCalendarRun((int)$w->fetchOne('SELECT trainer_user_id FROM course_runs WHERE run_id=?',array($runId))===$trainerIds[0],'Existing trainer must win over changed guests.');
$w->update('course_runs',array('trainer_user_id'=>null),array('run_id = ?'=>$runId));
$ambiguous=$svc->inspect(array($path.'|first'=>array('items'=>array($day1,$day2))));
checkCalendarRun($ambiguous[0]['state']==='needs_review' && !$w->fetchOne('SELECT trainer_user_id FROM course_runs WHERE run_id=?',array($runId)),'Two trainer attendees must remain unassigned.');
$day1['attendees']=array(array('email'=>'direct'.$suffix.'2@example.com','responseStatus'=>'declined'),array('email'=>'owner@example.com','organizer'=>true));$day2['attendees']=array();
$none=$svc->inspect(array($path.'|first'=>array('items'=>array($day1,$day2))));
checkCalendarRun($none[0]['state']==='needs_review','Declined and organizer attendees must not assign a trainer.');
$day1['attendees']=array(array('email'=>'direct'.$suffix.'1@example.com'));$day2['attendees']=array();
$day1['start']['dateTime']='2098-02-10T10:00:00+08:00';$day1['end']['dateTime']='2098-02-10T18:00:00+08:00';
$day2['start']['dateTime']='2098-02-11T09:00:00+08:00';$day2['end']['dateTime']='2098-02-11T17:00:00+08:00';
$moved=$svc->inspect(array($path.'|first'=>array('items'=>array($day1,$day2))));
checkCalendarRun($moved[0]['run_id']===$runId && $w->fetchOne('SELECT course_start_date FROM course_runs WHERE run_id=?',array($runId))==='2098-02-10','Reschedule must retain its run ID and applicant.');
$missing=$svc->inspect(array($path.'|first'=>array('items'=>array())));
checkCalendarRun($svc->link($runId)['state']==='needs_review' && $missing,'Missing event must be visible without deleting the run.');
$cancelled=$day1;$cancelled['status']='cancelled';$cancel=$svc->inspect(array($path.'|first'=>array('items'=>array($cancelled,$day2))));
checkCalendarRun($cancel[0]['state']==='needs_review' && $w->fetchOne('SELECT course_start_date FROM course_runs WHERE run_id=?',array($runId))==='2098-02-10','Cancellation must hold existing schedule for review.');
$invalid=$day1;$invalid['start']=array('date'=>'2098-02-10');$invalid['end']=array('date'=>'2098-02-11');
checkCalendarRun($svc->inspect(array($path.'|first'=>array('items'=>array($invalid,$day2))))[0]['state']==='needs_review','All-day events must not invent session times.');
$series=$event('series-'.$suffix,'2098-03-10','series-'.$suffix);$series['recurrence']=array('RRULE:FREQ=DAILY;COUNT=2');
$instances=array();foreach(array('2098-03-10','2098-03-12') as $i=>$date){$e=$event('instance-'.$suffix.$i,$date,'series-'.$suffix);$e['recurringEventId']=$series['id'];$instances[]=$e;}
$seriesPages=array($path.'|first'=>array('items'=>array($series)),$path.'/'.$series['id'].'/instances|first'=>array('items'=>$instances));
$recurring=$svc->inspect($seriesPages);checkCalendarRun(($recurring[0]['session_count']??0)===2 && $recurring[0]['run_id']!==$runId,'Finite recurrence must retain actual nonconsecutive occurrences. '.json_encode($recurring));
$series['recurrence']=array('RRULE:FREQ=WEEKLY');
checkCalendarRun($svc->inspect(array($path.'|first'=>array('items'=>array($series))))[0]['state']==='needs_review','Unbounded recurrence must be held.');
$funded=$event('funded-'.$suffix,'2098-04-10','funded');$funded['description']='Course Code: TGS-123';
$fundedCount=(int)$w->fetchOne('SELECT COUNT(*) FROM course_runs');
$svc->inspect(array($path.'|first'=>array('items'=>array($funded))));
checkCalendarRun((int)$w->fetchOne('SELECT COUNT(*) FROM course_runs')===$fundedCount,'Funded course must not create a run.');
$badPages=$pages;$badPages[$path.'|second']['nextPageToken']='second';
try{$svc->inspect($badPages);throw new LogicException('Repeated page accepted.');}catch(RuntimeException $e){checkCalendarRun($e->getMessage()==='Calendar pagination did not advance.','Page failure must prevent partial imports.');}
$svc->onRead=function()use($w,$runId){$w->update('course_runs',array('room'=>'Concurrent edit'),array('run_id = ?'=>$runId));};
$race=$svc->inspect(array($path.'|first'=>array('items'=>array($day1,$day2))));$svc->onRead=null;
checkCalendarRun($race[0]['state']==='needs_review' && $w->fetchOne('SELECT room FROM course_runs WHERE run_id=?',array($runId))==='Concurrent edit','Concurrent admin edit must win.');
// Adopt a native class with its existing applicant and human ID.
$nativeClass='N'.$suffix;$w->insert('course_runs',array('class_id'=>$nativeClass,'product_id'=>$product,'course_sku'=>$code,'course_start_date'=>'2098-05-10','course_end_date'=>'2098-05-10','course_start_time'=>'09:00','course_end_time'=>'17:00'));
$nativeId=(int)$w->lastInsertId();$adoptEvent=$event('native-'.$suffix,'2098-05-10','adopt-'.$suffix);
$adopt=$svc->inspect(array($path.'|first'=>array('items'=>array($adoptEvent))));
checkCalendarRun($adopt[0]['run_id']===$nativeId && $w->fetchOne('SELECT class_id FROM course_runs WHERE run_id=?',array($nativeId))===$nativeClass,'Existing native class must be adopted without allocating another ID.');
// Losing only day two is also a missing-session review, not a shorter class.
$partial=$svc->inspect(array($path.'|first'=>array('items'=>array($day1))));
checkCalendarRun($partial[0]['state']==='needs_review' && $w->fetchOne('SELECT course_end_date FROM course_runs WHERE run_id=?',array($runId))==='2098-02-11','Partial disappearance must preserve the complete saved schedule.');
// A changed schedule with recorded attendance cannot be remapped automatically.
$w->insert('mmd_course_run_attendance',array('run_id'=>$nativeId,'learner_email'=>'attendance@example.com','session_key'=>'d1am'));
$changed=$adoptEvent;$changed['start']['dateTime']='2098-05-10T10:00:00+08:00';
$held=$svc->inspect(array($path.'|first'=>array('items'=>array($changed))));
checkCalendarRun($held[0]['state']==='needs_review' && strpos($held[0]['message'],'attendance')!==false,'Schedule change with attendance must require review.');
checkCalendarRun($w->fetchOne('SELECT course_start_time FROM course_runs WHERE run_id=?',array($nativeId))==='09:00:00','Attendance hold must preserve saved time.');
// Legacy raw-code descriptions from the registered Google owner remain readable.
$legacy=$event('legacy-'.$suffix,'2098-06-10','unused');$legacy['description']=$code;
$raw=$svc->inspect(array($path.'|first'=>array('items'=>array($legacy))));
checkCalendarRun($raw[0]['run_id']>0 && $raw[0]['state']==='ready','Registered Google owner raw-code format must import.');
$noCode=$event('nocode-'.$suffix,'2098-07-10','unused');$noCode['description']='Class without code';
$noCodeResult=$svc->inspect(array($path.'|first'=>array('items'=>array($noCode))));
checkCalendarRun(end($noCodeResult)['state']==='needs_review','Missing course code must produce a review receipt.');
// Existing and future TMS sources cannot write this scope.
$nativeSeriesClass='R'.$suffix;
$w->insert('course_runs',array('class_id'=>$nativeSeriesClass,'product_id'=>$product,'course_sku'=>$code,'course_start_date'=>'2098-08-10','course_end_date'=>'2098-08-11','gcal_event_id'=>'adopt-instance-'.$suffix.'0','trainer_user_id'=>$trainerIds[0]));
$nativeSeriesId=(int)$w->lastInsertId();
$w->insert('course_run_enrolments',array('product_id'=>$product,'run_id'=>$nativeSeriesId,'learner_email'=>'series-applicant@example.com'));
$adoptParent=$event('adopt-parent-'.$suffix,'2098-08-10','unused');$adoptParent['description']=$code;$adoptParent['recurrence']=array('RRULE:FREQ=DAILY;COUNT=2');
$adoptChildren=array();foreach(array('2098-08-10','2098-08-11') as $i=>$date){$e=$event('adopt-instance-'.$suffix.$i,$date,'unused');$e['recurringEventId']=$adoptParent['id'];$e['description']='Course Code: '.$code."\nMMS Class ID: ".$nativeSeriesClass;$adoptChildren[]=$e;}
$oldDuplicate=$adoptParent;$oldDuplicate['id']='old-duplicate-'.$suffix;$oldDuplicate['status']='cancelled';$oldDuplicate['description']=$adoptChildren[0]['description'];
$nativeSeries=$svc->inspect(array($path.'|first'=>array('items'=>array($oldDuplicate,$adoptParent)),$path.'/'.$adoptParent['id'].'/instances|first'=>array('items'=>$adoptChildren)),false,$nativeSeriesId);
checkCalendarRun(count($nativeSeries)===1 && $nativeSeries[0]['state']==='ready' && $nativeSeries[0]['run_id']===$nativeSeriesId,'First adoption must resolve the saved occurrence and child-only MMS ID without adopting its cancelled duplicate. '.json_encode($nativeSeries));
checkCalendarRun((int)$w->fetchOne('SELECT COUNT(*) FROM course_run_enrolments WHERE run_id=?',array($nativeSeriesId))===1 && $w->fetchOne('SELECT class_id FROM course_runs WHERE run_id=?',array($nativeSeriesId))===$nativeSeriesClass,'First series adoption must preserve the human class ID and applicants.');

// Two active series point at the same run. Only the trainer can be updated.
$duplicateClass='D'.$suffix;
$w->insert('course_runs',array('class_id'=>$duplicateClass,'product_id'=>$product,'course_sku'=>$code,
    'course_start_date'=>'2098-09-10','course_end_date'=>'2098-09-11','course_start_time'=>'09:30','course_end_time'=>'17:30',
    'gcal_event_id'=>'guest-series-'.$suffix));
$duplicateRun=(int)$w->lastInsertId();
$w->insert('course_run_enrolments',array('product_id'=>$product,'run_id'=>$duplicateRun,'learner_email'=>'duplicate-applicant@example.com'));
$overlapPages=array($path.'|first'=>array('items'=>array()));
foreach (array('guest-series-','empty-series-') as $seriesName) {
    $root=$event($seriesName.$suffix,'2098-09-10','unused');
    $root['description']=$seriesName==='guest-series-'?$code:"Course: Test course ($code)\nClass ID: ".$duplicateClass;
    $root['recurrence']=array('RRULE:FREQ=DAILY;COUNT=2');
    $overlapPages[$path.'|first']['items'][]=$root;
    $children=array();
    foreach (array('2098-09-10','2098-09-11') as $day=>$date) {
        $child=$event($root['id'].'-'.$day,$date,'unused');
        $child['recurringEventId']=$root['id'];
        $child['description']="Course Code: $code\nMMS Class ID: ".$duplicateClass;
        if ($seriesName==='empty-series-') $child['attendees']=array();
        elseif ($day===0) $child['attendees']=array(array('email'=>$aliasEmail));
        $children[]=$child;
    }
    $overlapPages[$path.'/'.$root['id'].'/instances|first']=array('items'=>$children);
}
$savedDuplicate=$w->fetchRow('SELECT * FROM course_runs WHERE run_id=?',array($duplicateRun));
$preview=$svc->inspect($overlapPages,true,$duplicateRun)[0];
checkCalendarRun($preview['action']==='assign_trainer' && $preview['trainer_user_id']===$trainerIds[0]
    && count($preview['trainer_event_ids'])===2 && $preview['state']==='needs_review','Overlap must use evidence from both emails while counting the trainer once.');
checkCalendarRun($w->fetchRow('SELECT * FROM course_runs WHERE run_id=?',array($duplicateRun))===$savedDuplicate,'Overlap preview must preserve the class.');
$conflictingGuests=$overlapPages;
$conflictingGuests[$path.'/empty-series-'.$suffix.'/instances|first']['items'][0]['attendees']=array(array('email'=>'direct'.$suffix.'2@example.com'));
$conflictResult=$svc->inspect($conflictingGuests,false,$duplicateRun)[0];
checkCalendarRun($conflictResult['action']==='review' && empty($w->fetchOne('SELECT trainer_user_id FROM course_runs WHERE run_id=?',array($duplicateRun))),'Different active trainers across overlapping series must require review.');
$result=$svc->inspect($overlapPages,false,$duplicateRun)[0];
$assignedDuplicate=$w->fetchRow('SELECT * FROM course_runs WHERE run_id=?',array($duplicateRun));
checkCalendarRun($result['action']==='assign_trainer' && (int)$assignedDuplicate['trainer_user_id']===$trainerIds[0],'An existing run with overlapping sessions must receive its unique trainer.');
$assignedDuplicate['trainer_user_id']=$savedDuplicate['trainer_user_id'];
checkCalendarRun($assignedDuplicate===$savedDuplicate && !$svc->link($duplicateRun)
    && (int)$w->fetchOne('SELECT COUNT(*) FROM course_run_enrolments WHERE run_id=?',array($duplicateRun))===1,'Trainer assignment must preserve schedule, event ownership and roster.');
$replayed=$svc->inspect($conflictingGuests,false,$duplicateRun)[0];
checkCalendarRun($replayed['action']==='review' && (int)$w->fetchOne('SELECT trainer_user_id FROM course_runs WHERE run_id=?',array($duplicateRun))===$trainerIds[0],'Replaying a schedule conflict must preserve the assigned trainer.');
$singleDayPages=$overlapPages;
foreach ($singleDayPages[$path.'|first']['items'] as &$singleDayRoot) {
    $singleDayRoot['recurrence']=array('RRULE:FREQ=DAILY;COUNT=1');
    $instancesKey=$path.'/'.$singleDayRoot['id'].'/instances|first';
    $singleDayPages[$instancesKey]['items']=array_slice($singleDayPages[$instancesKey]['items'],0,1);
}
unset($singleDayRoot);
$incomplete=$svc->inspect($singleDayPages,true,$duplicateRun)[0];
checkCalendarRun(strpos($incomplete['message'],'full date range')!==false,'Incomplete dates must hold a multi-day class for review.');
$w->update('course_runs',array('course_end_date'=>null,'trainer_user_id'=>null),array('run_id = ?'=>$duplicateRun));
$singleDay=$svc->inspect($singleDayPages,false,$duplicateRun)[0];
checkCalendarRun($singleDay['action']==='assign_trainer' && (int)$w->fetchOne('SELECT trainer_user_id FROM course_runs WHERE run_id=?',array($duplicateRun))===$trainerIds[0],'An existing single-day class can use its start date when the end is unset.');

$snapshot=array('schema_version'=>2,'source_provider_id'=>'tertiary-sg','source_run_key'=>'masterlist:direct-'.$suffix,'website_id'=>1,'course_code'=>$code,'course_title'=>'Test','calendar_id'=>'masterlist','event_occurrences'=>array(),'revision'=>1,'request_id'=>'fixture','snapshot_hash'=>'','roster_complete'=>true,'cancelled'=>false,'class_start_date'=>'2098-05-10','class_end_date'=>'2098-05-10','sessions'=>array(),'learners'=>array(),'trainers'=>array(),'courseware'=>array(),'feedback_url'=>'');
Mage::app()->getStore()->setConfig('mmd/tms_handover/provider_id','tertiary-sg');Mage::app()->getStore()->setConfig('mmd/tms_handover/website_id','1');
$snapshot['snapshot_hash']=MMD_Courses_Model_TmsContract::contentHash($snapshot);
try{Mage::getModel('courses/tmsImport')->apply($snapshot);throw new LogicException('TMS write accepted.');}catch(InvalidArgumentException $e){checkCalendarRun(strpos($e->getMessage(),'Google Calendar')!==false,'Enabled course scope must fence TMS writes.');}
// Use the actual details block to verify the warning reaches operations.
Mage::getDesign()->setArea('adminhtml')->setPackageName('default')->setTheme('default');
$details=Mage::getModel('mmd_rolemanager/classDetails')->loadDetails($nativeId);
$html=Mage::app()->getLayout()->createBlock('mmd_rolemanager/adminhtml_classDetails')->setDetails($details)->toHtml();
$visibleWarnings=json_decode($details['calendar_sync']['warnings_json'],true);
checkCalendarRun(strpos($html,'Needs review')!==false && strpos($html,htmlspecialchars($visibleWarnings[0],ENT_QUOTES,'UTF-8'))!==false,'Class details must show the current Calendar review reason.');
// Inactive trainer cannot be assigned.
$w->update('admin_user',array('is_active'=>0),array('user_id = ?'=>$trainerIds[0]));$w->update('course_runs',array('trainer_user_id'=>null),array('run_id = ?'=>$nativeId));
checkCalendarRun(!$calendarEmails->match(array($aliasEmail)),'The alias of a disabled account must not match.');
$rejected=false;
try { $calendarEmails->resolveAlias($aliasEmail,$w); }
catch (InvalidArgumentException $e) { $rejected=true; }
checkCalendarRun($rejected,'A disabled trainer alias must not fall through to account provisioning.');
$blocked=$svc->inspect(array($path.'|first'=>array('items'=>array($adoptEvent))));
checkCalendarRun($blocked[0]['state']==='needs_review' && !$w->fetchOne('SELECT trainer_user_id FROM course_runs WHERE run_id=?',array($nativeId)),'Inactive trainer must remain unassigned.');
Mage::app()->getStore()->setConfig('mmd/gcal_import/enabled','0');
checkCalendarRun(strpos($writer->invoke($svc,$run,false),'schedule owned by Google Calendar')!==false,'Persisted ownership must fence a stale writer after the importer is paused.');
try{Mage::getModel('courses/tmsImport')->apply($snapshot);throw new LogicException('Paused TMS write accepted.');}catch(InvalidArgumentException $e){checkCalendarRun(strpos($e->getMessage(),'Google Calendar')!==false,'Persistent ownership must fence a new TMS source while reader is paused.');}
checkCalendarRun((bool)$svc->link($runId),'Ownership must persist when import is paused.');
checkCalendarRun(!Mage::helper('mmd_rolemanager/handover')->isManaged($runId),'Calendar ownership must leave legacy TMS management.');
echo 'PASS: '.$checks." direct Calendar/MMS checks; Google writes and mail forbidden by fixture.\n";
