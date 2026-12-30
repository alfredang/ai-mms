<?php
/** Patch only the linked instances. Keep Meet, guests, venue, notes and other days intact. */
class MMD_RoleManager_Model_RescheduleCalendar extends MMD_RoleManager_Model_CalendarRunSync
{
    public function moveEvents(array $plan)
    {
        if (!$this->_ready() || ($plan['calendar'] && $plan['calendar'] !== $this->_calendarId)) {
            throw new RuntimeException('Calendar unavailable or changed.');
        }
        $zone = new DateTimeZone($plan['timezone'] ?: $this->_tz);
        $batch = array();
        foreach ($plan['events'] as $id) {
            $path = '/calendars/'.rawurlencode($this->_calendarId).'/events/'.rawurlencode($id);
            $event = $this->_getEvent($path);
            if (!$event || !empty($event['recurrence']) || ($event['status'] ?? '') === 'cancelled'
                || empty($event['etag']) || ($event['id'] ?? '') !== $id) {
                throw new RuntimeException('Missing event or unresolved series.');
            }
            $meta = $this->metadata($event);
            $linked = $event['extendedProperties']['private']['mmsClassId'] ?? '';
            if ((!$meta['class'] && !$linked && !$meta['code']) ||
                ($meta['class'] && $meta['class'] !== $plan['class']) || ($linked && $linked !== $plan['class'])
                || ($meta['code'] && $meta['code'] !== $plan['sku'])) {
                throw new RuntimeException('Event identity differs from this class.');
            }
            $patch = array();
            foreach (array('start', 'end') as $key) {
                if (empty($event[$key]['dateTime'])) throw new RuntimeException('Expected a timed class event.');
                $at = (new DateTimeImmutable($event[$key]['dateTime']))->setTimezone($zone);
                if ($at->format('Y-m-d') !== $plan['from_date']) throw new RuntimeException('Event already moved or spans multiple dates.');
                $when = new DateTimeImmutable($plan['to_date'].' '.$at->format('H:i:s'), $zone);
                $patch[$key] = array('dateTime' => $when->format(DATE_RFC3339), 'timeZone' => $zone->getName());
            }
            $batch[] = array($path, $event, $patch);
        }
        foreach ($batch as list($path, $event, $patch)) {
            $saved = $this->_patchEvent($path, $event, $patch);
            foreach (array('start', 'end') as $key) {
                if (empty($saved[$key]['dateTime']) || strtotime($saved[$key]['dateTime']) !== strtotime($patch[$key]['dateTime'])) {
                    throw new RuntimeException('Google did not confirm the new event time.');
                }
            }
        }
    }
}
