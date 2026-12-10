<?php
/** Read Calendar references and Meet rooms into existing MMS classes, in every mode. */
class MMD_RoleManager_Model_Cron_GoogleCalendarRefresh extends MMD_RoleManager_Model_Cron_GoogleCalendarSync
{
    public function refresh($dryRun = false, $runId = null)
    {
        $gmail = Mage::helper('mmd_email/gmail');
        if (!$gmail->hasServiceAccount()) return array('skipped: no Calendar credentials');
        $this->_calendarId = $this->_calendarId();
        if ($this->_calendarId === '') return array('skipped: no class Calendar configured');
        $this->_tz = Mage::getStoreConfig('general/locale/timezone') ?: 'Asia/Singapore';
        // Reuse the already delegated Calendar scope; this client only makes GET requests.
        $this->_token = $gmail->getServiceAccountToken(self::SCOPE);
        return $this->refreshClasses($dryRun, $runId);
    }

    protected function refreshClasses($dryRun, $runId)
    {
        $res = Mage::getSingleton('core/resource');
        $read = $res->getConnection('core_read');
        $write = $res->getConnection('core_write');
        $lock = 'mmd-gcal-read-' . substr(hash('sha256', $this->_calendarId), 0, 40);
        if (!(int) $write->fetchOne('SELECT GET_LOCK(?,0)', array($lock))) return array('skipped: Calendar refresh already running');
        try {
            // No mode, date-window, empty-link or 25-row filter: revisit every class.
            $select = $read->select()->from($res->getTableName('course_runs'));
            // Keep the complete identity index even for a one-class preview.
            $rows = $read->fetchAll($select);
            $runs = $byClass = $bySchedule = $references = $candidates = $runCalendars = array();
            $calendars = array($this->_calendarId => true);
            $provider = trim((string) Mage::getStoreConfig('mmd/tms_handover/provider_id'));
            $handover = Mage::helper('mmd_rolemanager/handover');
            foreach ($rows as $row) {
                $id = (int) $row['run_id'];
                $owner = Mage::getModel('mmd_rolemanager/calendarRunSync');
                if ($owner->enabledForCode($row['course_sku']) || $owner->link($id)) continue;
                $link = $handover->link($id);
                if ($link && (!(int) $link['active'] || ($provider !== '' && $link['provider_id'] !== $provider))) continue;
                $refs = array();
                if ($link && $read->isTableExists($res->getTableName('mmd_tms_event_link'))) {
                    $refs = $read->fetchAll('SELECT calendar_id,event_id FROM ' . $res->getTableName('mmd_tms_event_link') . ' WHERE link_id=?', array($link['link_id']));
                }
                if (!$refs && !empty($row['gcal_event_id'])) $refs[] = array('calendar_id' => $this->_calendarId, 'event_id' => $row['gcal_event_id']);
                foreach ($refs as $ref) {
                    if ($ref['calendar_id'] === '' || $ref['calendar_id'] === 'masterlist' || $ref['event_id'] === '') continue;
                    $calendars[$ref['calendar_id']] = true;
                    $references[$ref['calendar_id']][$ref['event_id']][] = $id;
                    $runCalendars[$id][$ref['calendar_id']] = true;
                }
                if (empty($runCalendars[$id])) $runCalendars[$id][$this->_calendarId] = true;
                $runs[$id] = $row;
                $byClass[strtoupper($row['class_id'])][] = $id;
                $key = strtoupper($row['course_sku']) . '|' . $row['course_start_date'] . '|' . substr((string) $row['course_start_time'], 0, 5);
                $bySchedule[$key][] = $id;
            }
            foreach (array_keys($calendars) as $calendar) {
                $page = null;
                $seenPages = array();
                do {
                    $query = array('maxResults' => 2500, 'singleEvents' => 'false', 'showDeleted' => 'false',
                        'fields' => 'nextPageToken,items(id,status,summary,description,location,start,hangoutLink,conferenceData)');
                    if ($page !== null) $query['pageToken'] = $page;
                    $response = $this->_api('GET', '/calendars/' . rawurlencode($calendar) . '/events?' . http_build_query($query));
                    foreach ($response['items'] ?? array() as $event) {
                        if (empty($event['id']) || ($event['status'] ?? '') === 'cancelled') continue;
                        $text = html_entity_decode(strip_tags(preg_replace('#<br\s*/?>|</(?:p|div|li)>#i', "\n", ($event['description'] ?? '') . "\n" . ($event['summary'] ?? ''))), ENT_QUOTES, 'UTF-8');
                        preg_match_all('/\b(?:MMS\s+)?Class\s+ID\s*:\s*([A-Z0-9_-]+)/i', $text, $match);
                        $classIds = array_values(array_unique(array_map('strtoupper', $match[1])));
                        preg_match_all('/\bCourse\s+Code\s*:\s*(TGS-\d+|[CM]\d+)\b/i', $text, $match);
                        if (!$match[1]) preg_match_all('/\b(TGS-\d+|[CM]\d+)\b/i', $text, $match);
                        $codes = array_values(array_unique(array_map('strtoupper', $match[1])));
                        $ids = $references[$calendar][$event['id']] ?? array();
                        if (!$ids && count($classIds) === 1) $ids = $byClass[$classIds[0]] ?? array();
                        // Legacy course-code-only events need one exact course/day/time match.
                        if (!$ids && !$classIds && count($codes) === 1 && $calendar === $this->_calendarId) {
                            $when = $this->eventTime($event);
                            $ids = $bySchedule[$codes[0] . '|' . substr($when, 0, 10) . '|' . substr($when, 11, 5)] ?? array();
                        }
                        if (count($ids) !== 1) continue;
                        $id = reset($ids);
                        $row = $runs[$id];
                        if (empty($runCalendars[$id][$calendar])) continue;
                        if ($classIds && $classIds !== array(strtoupper($row['class_id']))) continue;
                        if ($codes && $codes !== array(strtoupper($row['course_sku']))) continue;
                        $candidates[$id][$calendar . '|' . $event['id']] = array('event' => $event, 'time' => $this->eventTime($event));
                    }
                    $page = $response['nextPageToken'] ?? null;
                    if ($page !== null && isset($seenPages[$page])) throw new RuntimeException('Calendar pagination did not advance.');
                    if ($page !== null) $seenPages[$page] = true;
                } while ($page !== null);
            }
            $out = array();
            foreach ($candidates as $id => $events) {
                if ($runId !== null && $id !== (int) $runId) continue;
                usort($events, function ($a, $b) { return strcmp($a['time'], $b['time']); });
                $first = reset($events);
                if ($first['time'] === '') continue;
                $room = $this->meetLink($first['event']);
                // Two different rooms at the same first session cannot identify one class room.
                foreach ($events as $other) {
                    if ($other['time'] === $first['time'] && $this->meetLink($other['event']) !== $room) continue 2;
                }
                $row = $runs[$id];
                $set = array('gcal_event_id' => $first['event']['id']);
                if ($room !== '') $set['virtual_link'] = $room;
                if ((string) $row['gcal_event_id'] === $set['gcal_event_id'] && ($room === '' || (string) $row['virtual_link'] === $room)) continue;
                if (!$dryRun) {
                    // Do not overwrite an administrator or importer that edited the row during the Google read.
                    $changed = $write->update($res->getTableName('course_runs'), $set, array(
                        'run_id = ?' => $id, 'product_id = ?' => $row['product_id'],
                        "COALESCE(gcal_event_id,'') = ?" => (string) $row['gcal_event_id'],
                        "COALESCE(virtual_link,'') = ?" => (string) $row['virtual_link']));
                    if (!$changed) continue;
                }
                $out[] = $row['class_id'] . ': ' . ($dryRun ? 'would refresh' : 'refreshed') . ' Calendar reference' . ($room !== '' ? ' and Meet link' : '');
            }
            if (!$dryRun) Mage::log('Calendar read-back: inspected ' . count($runs) . ' classes; updated ' . count($out), Zend_Log::INFO, self::LOG_FILE);
            return $out;
        } finally {
            $write->fetchOne('SELECT RELEASE_LOCK(?)', array($lock));
        }
    }

    protected function eventTime(array $event)
    {
        $value = $event['start']['dateTime'] ?? $event['start']['date'] ?? '';
        if ($value === '') return '';
        try { return (new DateTime($value, new DateTimeZone($this->_tz)))->setTimezone(new DateTimeZone($this->_tz))->format('Y-m-d H:i'); }
        catch (Exception $e) { return ''; }
    }

    public function calendarMeetLink(array $event) { return $this->meetLink($event); }

    protected function meetLink(array $event)
    {
        $state = $event['conferenceData']['createRequest']['status']['statusCode'] ?? '';
        if ($state === 'pending' || $state === 'failure') return '';
        $links = array($event['hangoutLink'] ?? '');
        foreach ($event['conferenceData']['entryPoints'] ?? array() as $point) {
            if (($point['entryPointType'] ?? '') === 'video') $links[] = $point['uri'] ?? '';
        }
        foreach ($links as $link) if (preg_match('~^https://meet\.google\.com/[a-z]{3}-[a-z]{4}-[a-z]{3}(?:[?/#].*)?$~iD', $link)) return $link;
        preg_match_all('#https://meet\.google\.com/[a-z]{3}-[a-z]{4}-[a-z]{3}\b#i', html_entity_decode(($event['description'] ?? '') . ' ' . ($event['location'] ?? ''), ENT_QUOTES, 'UTF-8'), $matches);
        $links = array_values(array_unique($matches[0]));
        return count($links) === 1 ? $links[0] : '';
    }
}
