<?php
/**
 * Data for the class calendars (adminhtml/calendar): Admin, Trainer and Learner
 * Calendar. The page is a FullCalendar grid (port of ai-lms-tms MyCalendarView /
 * components/calendar/ClassCalendarKit); it asks adminhtml/calendar/events for
 * each visible range and this model answers.
 *
 *   events   one chip per (class, class day), coloured by status
 *   classes  run_id => what the class popup shows (course + class facts,
 *            sessions, learners for trainer / admin, Go to Class URL)
 *   holidays the site's public holidays in the range
 *
 * Scope per mode:
 *   trainer  the signed-in trainer's own CONFIRMED and CANCELLED classes
 *   learner  the CONFIRMED classes the learner is enrolled in (no roster)
 *   admin    CONFIRMED and CANCELLED classes, plus PENDING ones that have not
 *            started yet (no trainer assigned), with the roster
 * A class with no registered learner is left out of every calendar (user rule 2026-12-14).
 * A class that has started or ended is Confirmed or Cancelled, never Pending: one
 * still without a trainer is left out (user rule 2026-12-15).
 *
 * Status (same rule as MMD_RoleManager_Model_ClassDetails): Cancelled = its TMS
 * handover link is inactive; Confirmed = a trainer is assigned; Pending = no
 * trainer yet. C-prefix course codes only.
 */
class MMD_RoleManager_Model_ClassCalendar
{
    const MODE_LABELS = array(1 => 'Classroom', 2 => 'Live Online', 3 => 'Hybrid');
    const STATUS_LABELS = array('confirmed' => 'Confirmed', 'pending' => 'Pending', 'cancelled' => 'Cancelled');

    /**
     * @param string $mode  trainer | learner | admin
     * @param string $start YYYY-MM-DD, inclusive
     * @param string $end   YYYY-MM-DD, inclusive
     * @param Mage_Admin_Model_User|null $user the signed-in account
     */
    public function build($mode, $start, $end, $user)
    {
        $out = array('events' => array(), 'classes' => new stdClass(), 'holidays' => $this->holidays($start, $end));
        $rows = $this->_rows($mode, $start, $end, $user);
        if (!$rows) return $out;

        $handover  = Mage::helper('mmd_rolemanager/handover');
        $classPage = Mage::helper('mmd_mobileapi/classPage');
        $classes   = array();
        $days      = array(); // [run_id, date, start, end]

        $today = Mage::getModel('core/date')->date('Y-m-d'); // site-local, not UTC
        foreach ($rows as $r) {
            $runId = (int) $r['run_id'];
            $link  = $handover->link($runId);
            if ($link && !(int) $link['active']) {
                $status = 'cancelled';
            } else {
                $linkTrainers = $link ? (array) ((json_decode((string) ($link['result_json'] ?? ''), true) ?: array())['trainer_user_ids'] ?? array()) : array();
                $status = ((int) $r['trainer_user_id'] > 0 || (int) $r['trainer_option_id'] > 0 || array_filter($linkTrainers))
                    ? 'confirmed' : 'pending';
            }
            // Who sees what (user rule 2026-12-15): learner = Confirmed; trainer = Confirmed
            // and Cancelled; admin = those two, plus Pending for classes that have not started.
            if ($status === 'cancelled' && $mode === 'learner') continue;
            if ($status === 'pending'
                && ($mode !== 'admin' || substr((string) $r['course_start_date'], 0, 10) <= $today)) continue;
            // A class nobody is registered for is not on any calendar (user rule 2026-12-14).
            if ((int) $r['enrolled'] === 0) continue;

            $m     = (int) $r['mode_of_training'];
            $venue = '';
            if ($m !== 2) {
                $venue = (string) $classPage->venue($r, $m);
                // The room can hold a pasted address with a "Map https://..." link: drop the link.
                $room  = trim((string) preg_replace('~\s*(?:\bMap\b\s*)?https?://\S+~i', '', (string) $r['room']), " ,\t\n");
                if ($room !== '' && preg_match('/\b\d{5,6}\b/', $room)) {
                    $venue = $room;   // a full address (has a postal code) is the venue; add no second address
                } elseif ($room !== '' && stripos($venue, $room) === false) {
                    $venue = $room . ($venue !== '' ? ', ' . $venue : '');
                }
            }
            $meet = trim((string) $r['virtual_link']) !== '' ? trim((string) $r['virtual_link']) : trim((string) $r['google_meet_url']);

            // Sessions: the TMS / Google Calendar sessions when the class has
            // them, else one per day from start to end at the class times.
            $sessions = array();
            foreach ((array) $handover->sessions($runId) as $s) {
                if (empty($s['date'])) continue;
                $sessions[] = array('date' => (string) $s['date'], 'start' => $this->_hm($s['start_time'] ?? ''), 'end' => $this->_hm($s['end_time'] ?? ''));
            }
            if (!$sessions) {
                $ts = strtotime((string) $r['course_start_date']);
                $te = strtotime((string) ($r['course_end_date'] ?: $r['course_start_date']));
                for ($t = $ts; $ts !== false && $te !== false && $t <= $te; $t += 86400) {
                    $sessions[] = array('date' => date('Y-m-d', $t), 'start' => $this->_hm($r['course_start_time']), 'end' => $this->_hm($r['course_end_time']));
                }
            }
            usort($sessions, function ($a, $b) { return strcmp($a['date'] . $a['start'], $b['date'] . $b['start']); });
            $classDays = array_values(array_unique(array_map(function ($s) { return $s['date']; }, $sessions)));

            $dates = date('d M Y', strtotime($r['course_start_date']));
            if (!empty($r['course_end_date']) && $r['course_end_date'] !== $r['course_start_date']) {
                $dates .= ' – ' . date('d M Y', strtotime($r['course_end_date']));
            }

            $classes[$runId] = array(
                'class_id'   => (string) $r['class_id'],
                'title'      => (string) $r['course_title'],
                'sku'        => (string) $r['course_sku'],
                'dates'      => $dates,
                'total_days' => count($classDays),
                'mode'       => isset(self::MODE_LABELS[$m]) ? self::MODE_LABELS[$m] : 'Classroom',
                'venue'      => $m === 2 ? 'Online' : $venue,
                'meet'       => preg_match('#^https?://#i', $meet) ? $meet : '',
                'trainer'    => (string) $r['trainer_name'],
                'status'     => self::STATUS_LABELS[$status],
                'status_key' => $status,
                'enrolled'   => (int) $r['enrolled'],
                'sessions'   => $sessions,
                'learners'   => array(),
                'url'        => (int) $r['product_id'] > 0
                    ? Mage::helper('adminhtml')->getUrl('adminhtml/dashboard', array('course_id' => (int) $r['product_id'], '_query' => array('run' => $runId)))
                    : '',
            );
            // One chip per class day in the range (first session's times).
            $seen = array();
            foreach ($sessions as $s) {
                if ($s['date'] < $start || $s['date'] > $end || isset($seen[$s['date']])) continue;
                $seen[$s['date']] = true;
                $endHm = $s['end'];
                foreach ($sessions as $o) {
                    if ($o['date'] === $s['date'] && $o['end'] > $endHm) $endHm = $o['end'];
                }
                $days[] = array($runId, $s['date'], $s['start'], $endHm, array_search($s['date'], $classDays, true) + 1);
            }
        }

        if ($mode !== 'learner' && $classes) $this->_attachLearners($classes);

        // Trainer clash: two of the trainer's own classes meeting at the same time.
        $clash = array();
        if ($mode === 'trainer') {
            foreach ($days as $i => $a) {
                foreach ($days as $j => $b) {
                    if ($j <= $i || $a[0] === $b[0] || $a[1] !== $b[1]) continue;
                    $overlap = ($a[2] === '' || $b[2] === '')
                        || ($a[2] < ($b[3] ?: '24:00') && $b[2] < ($a[3] ?: '24:00'));
                    if ($overlap) {
                        $clash[$i][] = $classes[$b[0]]['class_id'];
                        $clash[$j][] = $classes[$a[0]]['class_id'];
                    }
                }
            }
        }

        foreach ($days as $i => $d) {
            list($runId, $date, $hs, $he, $dayNo) = $d;
            $c   = $classes[$runId];
            $cls = array('tms-ev', 'tms-ev-' . $c['status_key']);
            if (!empty($clash[$i])) $cls[] = 'tms-ev-clash';
            $ev = array(
                'id'         => $runId . '|' . $date,
                'title'      => $c['class_id'] . ' · ' . $c['title'],
                'start'      => $hs !== '' ? $date . 'T' . $hs : $date,
                'allDay'     => $hs === '',
                'classNames' => $cls,
                'extendedProps' => array(
                    'run'      => $runId,
                    'date'     => $date,
                    'dayLabel' => $c['total_days'] > 1 ? 'Day ' . $dayNo . '/' . $c['total_days'] : '',
                    'clash'    => !empty($clash[$i]) ? 'Clash: you also teach ' . implode(', ', array_unique($clash[$i])) . ' at this time' : '',
                ),
            );
            if ($hs !== '' && $he !== '' && $he > $hs) $ev['end'] = $date . 'T' . $he;
            $out['events'][] = $ev;
        }
        $out['classes'] = (object) $classes;
        return $out;
    }

    /**
     * The site's public holidays between two dates (inclusive), from
     * MMD_RoleManager_Helper_PublicHolidays for the site's default country.
     */
    public function holidays($start, $end)
    {
        $country = (string) Mage::getStoreConfig('general/country/default');
        $out = array();
        foreach (Mage::helper('mmd_rolemanager/publicHolidays')->forCountry($country) as $h) {
            if ($h['date'] < $start || $h['date'] > $end) continue;
            $out[] = array('date' => $h['date'], 'name' => $h['name'] . (!empty($h['observed']) ? ' (observed)' : ''));
        }
        return $out;
    }

    /** "9:30 am" / "09:30:00" -> "09:30"; '' when empty or unreadable. */
    protected function _hm($t)
    {
        $t = trim((string) $t);
        if ($t === '') return '';
        $ts = strtotime($t);
        return $ts === false ? '' : date('H:i', $ts);
    }

    protected function _rows($mode, $start, $end, $user)
    {
        $resource = Mage::getSingleton('core/resource');
        $read     = $resource->getConnection('core_read');
        $runsTbl  = $resource->getTableName('course_runs');
        $enrolTbl = $resource->getTableName('course_run_enrolments');

        $nameAttrId = (int) $read->fetchOne("
            SELECT a.attribute_id
              FROM " . $resource->getTableName('eav_attribute') . " a
              INNER JOIN " . $resource->getTableName('eav_entity_type') . " t ON t.entity_type_id = a.entity_type_id
             WHERE t.entity_type_code = 'catalog_product' AND a.attribute_code = 'name'
        ");
        if (!$nameAttrId) return array();

        $learnerWhere = '';
        if ($mode === 'learner') {
            $email = $user ? strtolower(trim((string) $user->getEmail())) : '';
            $learnerWhere = "AND EXISTS (
                SELECT 1 FROM `$enrolTbl` le
                 WHERE le.run_id = cr.run_id
                   AND LOWER(TRIM(le.learner_email)) = " . $read->quote($email) . "
            )";
        }
        $confirmedWhere = ($mode === 'admin') ? '' : 'AND (cr.trainer_user_id > 0 OR cr.trainer_option_id > 0)';

        $rows = $read->fetchAll("
            SELECT cr.run_id, cr.class_id, cr.product_id,
                   COALESCE(NULLIF(TRIM(pe.sku), ''), cr.course_sku) AS course_sku,
                   cr.course_start_date, cr.course_end_date,
                   cr.course_start_time, cr.course_end_time,
                   cr.trainer_option_id, cr.trainer_user_id,
                   cr.mode_of_training, cr.virtual_link, cr.room,
                   cr.venue_block, cr.venue_street, cr.venue_floor, cr.venue_unit,
                   cr.venue_building, cr.postal_code,
                   (SELECT cw.google_meet_url FROM `" . $resource->getTableName('course_courseware') . "` cw
                     WHERE cw.product_id = cr.product_id LIMIT 1) AS google_meet_url,
                   COALESCE(pn.value, '(deleted product)') AS course_title,
                   COALESCE(en.enrolled, 0) AS enrolled,
                   COALESCE(
                       NULLIF(TRIM(CONCAT(COALESCE(au.firstname,''),' ',COALESCE(au.lastname,''))), ''),
                       tov.value, ''
                   ) AS trainer_name
              FROM `$runsTbl` cr
              LEFT JOIN `" . $resource->getTableName('catalog_product_entity') . "` pe ON pe.entity_id = cr.product_id
              LEFT JOIN `" . $resource->getTableName('catalog_product_entity_varchar') . "` pn
                   ON pn.entity_id = cr.product_id AND pn.attribute_id = $nameAttrId AND pn.store_id = 0
              LEFT JOIN (
                  SELECT run_id, COUNT(*) AS enrolled FROM `$enrolTbl` GROUP BY run_id
              ) en ON en.run_id = cr.run_id
              LEFT JOIN `" . $resource->getTableName('admin_user') . "` au ON au.user_id = cr.trainer_user_id
              LEFT JOIN `" . $resource->getTableName('eav_attribute_option_value') . "` tov
                   ON tov.option_id = cr.trainer_option_id AND tov.store_id = 0
             WHERE cr.course_start_date IS NOT NULL
               AND cr.course_start_date <= " . $read->quote($end) . "
               AND COALESCE(cr.course_end_date, cr.course_start_date) >= " . $read->quote($start) . "
               $confirmedWhere
               AND COALESCE(NULLIF(TRIM(pe.sku), ''), cr.course_sku) REGEXP '^C[0-9]'
               $learnerWhere
             ORDER BY cr.course_start_date ASC, cr.course_start_time ASC
        ");

        // Trainer scope: runs assigned to the signed-in trainer — account pointer,
        // then legacy EAV email match (courses_trainers), then full name.
        // Mirrors MMD_Attendance_Helper_Data::_filterToTrainer.
        if ($mode === 'trainer' && $rows) {
            $uid   = $user ? (int) $user->getId() : 0;
            $email = $user ? strtolower(trim((string) $user->getEmail())) : '';
            $name  = $user ? strtolower(trim($user->getFirstname() . ' ' . $user->getLastname())) : '';
            $myOptionIds = array();
            try {
                foreach ($read->fetchCol(
                    "SELECT relation_id FROM " . $resource->getTableName('courses_trainers') . " WHERE LOWER(TRIM(email)) = ?",
                    array($email)
                ) as $id) {
                    $myOptionIds[(int) $id] = true;
                }
            } catch (Exception $e) { /* non-fatal */ }
            $rows = array_values(array_filter($rows, function ($r) use ($uid, $myOptionIds, $name) {
                return ($uid > 0 && (int) $r['trainer_user_id'] === $uid)
                    || ((int) $r['trainer_option_id'] > 0 && isset($myOptionIds[(int) $r['trainer_option_id']]))
                    || ($name !== '' && strtolower(trim((string) $r['trainer_name'])) === $name);
            }));
        }
        return $rows;
    }

    protected function _attachLearners(array &$classes)
    {
        $resource = Mage::getSingleton('core/resource');
        $read     = $resource->getConnection('core_read');
        foreach ($read->fetchAll(
            "SELECT enrolment_id, run_id, learner_name, learner_email, learner_phone, learner_employer
               FROM `" . $resource->getTableName('course_run_enrolments') . "` WHERE "
            . $read->quoteInto('run_id IN (?)', array_keys($classes))
            . " ORDER BY learner_name, learner_email"
        ) as $e) {
            $classes[(int) $e['run_id']]['learners'][] = array(
                'id'      => (int) $e['enrolment_id'],
                'name'    => (string) $e['learner_name'],
                'email'   => (string) $e['learner_email'],
                'phone'   => (string) $e['learner_phone'],
                'company' => (string) $e['learner_employer'],
            );
        }
    }
}
