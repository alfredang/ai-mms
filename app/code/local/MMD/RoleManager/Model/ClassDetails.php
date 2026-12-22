<?php
/** Read existing MMS records for one class. No Calendar requests or writes. */
class MMD_RoleManager_Model_ClassDetails
{
    public function loadDetails($runId)
    {
        $resource = Mage::getSingleton('core/resource');
        $read = $resource->getConnection('core_read');
        $table = function ($name) use ($resource) { return $resource->getTableName($name); };
        $run = $read->fetchRow('SELECT * FROM ' . $table('course_runs') . ' WHERE run_id = ?', array((int) $runId));
        if (!$run) return null;
        $websiteId = (int) Mage::helper('mmd_rolemanager')->getActiveWebsiteId();
        if (!$read->fetchOne('SELECT product_id FROM ' . $table('catalog/product_website')
            . ' WHERE product_id = ? AND website_id = ?', array($run['product_id'], $websiteId))) return null;
        $handover = Mage::helper('mmd_rolemanager/handover');
        $link = $handover->link($runId);
        $provider = trim((string) Mage::getStoreConfig('mmd/tms_handover/provider_id'));
        if ($link && $provider !== '' && $link['provider_id'] !== $provider) return null;
        $product = Mage::getResourceModel('catalog/product')->getAttributeRawValue(
            (int) $run['product_id'], array('name', 'sku'), 0);
        $run['course_title'] = is_array($product) ? ($product['name'] ?? '') : '';
        $run['course_code'] = is_array($product) ? ($product['sku'] ?? $run['course_sku']) : $run['course_sku'];
        $trainers = array();
        $trainerIds = array_filter(array((int) ($run['trainer_user_id'] ?? 0)));
        if ($link) {
            $result = json_decode($link['result_json'] ?? '', true);
            $trainerIds = array_merge($trainerIds, array_map('intval', (array) ($result['trainer_user_ids'] ?? array())));
        }
        $trainerIds = array_values(array_unique(array_filter($trainerIds)));
        if ($trainerIds) {
            $trainers = $read->fetchAll($read->select()->from($table('admin/user'), array(
                'name' => new Zend_Db_Expr("TRIM(CONCAT(COALESCE(firstname,''),' ',COALESCE(lastname,'')))"), 'email', 'tel'
            ))->where('user_id IN (?)', $trainerIds));
        }
        if (!$trainers) {
            $trainer = Mage::helper('mmd_rolemanager/trainer')->resolveRunTrainer($run);
            if ($trainer) $trainers[] = $trainer + array('tel' => '');
        }
        $learners = $read->fetchAll('SELECT learner_name, learner_email, created_at, UNIX_TIMESTAMP(created_at) AS added_timestamp FROM '
            . $table('course_run_enrolments') . ' WHERE run_id = ? AND product_id = ? ORDER BY learner_name, learner_email',
            array((int) $runId, $run['product_id']));
        $run['class_status'] = Mage::helper('mmd_rolemanager')->classStatus(
            !empty($run['trainer_user_id']) || !empty($run['trainer_option_id']) || $trainers,
            count($learners), $run['course_start_date'], $link && !(int) $link['active']);
        $invitations = $read->fetchAll('SELECT trainer_name, trainer_email, status, sent_at, responded_at FROM '
            . $table('course_run_trainer_invitations') . ' WHERE run_id = ? ORDER BY id DESC', array((int) $runId));
        // Read saved imported sessions; native schedule fields remain on the run.
        $sessions = $handover->sessions($runId);
        $sessions = is_array($sessions) ? array_values(array_filter($sessions, function ($session) {
            return is_array($session) && isset($session['date'], $session['start_time'], $session['end_time']);
        })) : array();
        $resources = array();
        $courseware = $read->fetchRow('SELECT * FROM ' . $table('course_courseware') . ' WHERE product_id = ?', array($run['product_id']));
        foreach (array('courseware_link' => 'Courseware', 'lesson_plan_url' => 'Lesson Plan',
            'learner_guide_url' => 'Learner Guide', 'facilitator_guide_url' => 'Facilitator Guide',
            'learner_slides_url' => 'Learner Slides', 'trainer_slides_url' => 'Trainer Slides',
            'assessment_plan_url' => 'Assessment Plan', 'lab_url' => 'Activities', 'brochure_link' => 'Brochure',
            'assessment_record_link' => 'Assessment Record', 'assessment_summary_url' => 'Assessment Summary') as $field => $label) {
            if (!empty($courseware[$field])) $resources[] = array('label' => $label, 'url' => $courseware[$field]);
        }
        $calendar = array();
        $calendarSync = Mage::getModel('mmd_rolemanager/calendarRunSync')->link($runId);
        if ($calendarSync) $calendar = $read->fetchAll('SELECT calendar_id,event_id FROM '.$table('mmd_calendar_event_link').' WHERE run_id=? ORDER BY event_id', array((int)$runId));
        if ($link && $read->isTableExists($table('mmd_tms_event_link'))) {
            $calendar = $read->fetchAll('SELECT calendar_id, event_id FROM ' . $table('mmd_tms_event_link')
                . ' WHERE link_id = ? ORDER BY event_id', array($link['link_id']));
        }
        if (!empty($run['gcal_event_id']) && !in_array($run['gcal_event_id'], array_column($calendar, 'event_id'), true)) {
            $calendarId = '';
            parse_str((string) parse_url((string) Mage::getStoreConfig('mmd_company/google/calendar_url'), PHP_URL_QUERY), $query);
            if (!empty($query['src']) && is_string($query['src'])) $calendarId = $query['src'];
            if ($calendarId === '') $calendarId = trim((string) Mage::getStoreConfig('mmd_email/google/user'));
            $calendar[] = array('calendar_id' => $calendarId, 'event_id' => $run['gcal_event_id']);
        }
        $website = Mage::app()->getWebsite($websiteId);
        return array('run' => $run, 'trainers' => $trainers, 'learners' => $learners,
            'invitations' => $invitations, 'sessions' => $sessions,
            'resources' => $resources, 'calendar' => $calendar, 'calendar_sync' => $calendarSync,
            'country' => Mage::helper('mmd_rolemanager')->getActiveCountryName(),
            'website' => $website->getName(),
            'timezone' => $website->getDefaultStore()->getConfig('general/locale/timezone'));
    }
}
