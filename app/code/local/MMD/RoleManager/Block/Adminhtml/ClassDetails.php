<?php
class MMD_RoleManager_Block_Adminhtml_ClassDetails extends Mage_Adminhtml_Block_Widget_Container
{
    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('rolemanager/class-details.phtml');
        $this->_addButton('back', array('label' => $this->__('Back to List'),
            'onclick' => "setLocation('" . $this->jsQuoteEscape($this->getBackUrl()) . "')", 'class' => 'back'));
    }

    public function getBackUrl()
    {
        $bucket = (string) $this->getRequest()->getParam('bucket', 'all');
        if (!in_array($bucket, array('all', 'ongoing', 'upcoming', 'completed'), true)) $bucket = 'all';
        return $this->getUrl('adminhtml/classes/index', array('bucket' => $bucket, '_query' => array(
            'page' => max(1, (int) $this->getRequest()->getParam('page', 1)),
            'class_search' => substr((string) $this->getRequest()->getParam('class_search', ''), 0, 255),
            'class_state' => (string) $this->getRequest()->getParam('class_state', '')
        )));
    }

    public function displayValue($value)
    {
        return trim((string) $value) === '' ? '&mdash;' : $this->escapeHtml($value);
    }

    public function displayDate($value)
    {
        return $value && strtotime($value) !== false ? $this->escapeHtml(date('d M Y', strtotime($value))) : '&mdash;';
    }

    public function displayTimestamp($value, $timezone)
    {
        if (!$value || $value === '0000-00-00 00:00:00') {
            return '&mdash;';
        }
        $date = is_numeric($value)
            ? new DateTimeImmutable('@' . $value)
            : DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
        return $date
            ? $this->displayValue($date->setTimezone(new DateTimeZone($timezone ?: 'UTC'))->format('Y-m-d H:i:s P'))
            : '&mdash;';
    }

    public function modeLabel($mode)
    {
        $labels = array(1 => 'Physical', 2 => 'Virtual', 3 => 'Hybrid', 4 => 'Other');
        return $labels[(int) $mode] ?? '';
    }

    public function safeUrl($url)
    {
        return preg_match('#^https?://#i', (string) $url) && filter_var($url, FILTER_VALIDATE_URL) ? (string) $url : '';
    }

    /** The class on the LMS Admin Calendar, null where this site writes Google Calendar itself. */
    public function lmsClass(array $run)
    {
        $lms = Mage::getSingleton('mmd_rolemanager/lmsClassCalendar');
        if (!$lms->manages($run['run_id'])) return null;
        $state = $lms->state($run['run_id']) ?: array();
        $error = trim((string) ($state['last_error'] ?? ''));
        return array(
            'url'       => $lms->lmsCalendarUrl(array('course_start_date' => $run['course_start_date'], 'class_id' => $run['class_id'])),
            'status'    => $error !== '' ? 'Needs attention' : (!empty($state['next_try_at']) ? 'Being sent' : (!empty($state['synced_at']) ? 'Up to date' : 'Not sent yet')),
            'error'     => $error,
            'synced_at' => $state['synced_at'] ?? '',
        );
    }

    public function calendarUrl(array $event)
    {
        if (empty($event['calendar_id']) || $event['calendar_id'] === 'masterlist' || empty($event['event_id'])) return '';
        return 'https://calendar.google.com/calendar/event?eid=' . rawurlencode(rtrim(base64_encode($event['event_id'] . ' ' . $event['calendar_id']), '='));
    }
}
