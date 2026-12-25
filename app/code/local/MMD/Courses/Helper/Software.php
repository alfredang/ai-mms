<?php
/**
 * Software Download: the software a course uses, with one installer link per kind of computer
 * (course_courseware.software_downloads, migration 2045). Kept on the course, so every class of
 * the course shows it to its learners and trainers after WhatsApp Group (template
 * courses/software-download.phtml); staff edit it in Edit Course > Lesson Details > Course
 * Settings (courses/software-setting.phtml).
 *
 * Stored as JSON: [{name, website, installers: [{platform, url, note}]}]. Same shape and same
 * checks as ai-lms-tms lib/course/softwareDownloadRule.ts: keep the two in step.
 */
class MMD_Courses_Helper_Software extends Mage_Core_Helper_Abstract
{
    const MAX_SOFTWARE   = 20;
    const MAX_INSTALLERS = 10;
    const MAX_TEXT       = 200;
    const MAX_URL        = 1000;

    /** Roles that may change the list. */
    public function staffRoles()
    {
        return array('developer', 'admin', 'training_provider', 'franchise_admin');
    }

    protected function _text($v)
    {
        return is_string($v) ? trim((string) preg_replace('/\s+/u', ' ', $v)) : '';
    }

    protected function _tooLong($text)
    {
        return mb_strlen($text, 'UTF-8') > self::MAX_TEXT;
    }

    /** An https:// link, or ''. Learners click it, so nothing else is accepted. */
    public function httpsLink($raw)
    {
        $url = is_string($raw) ? trim($raw) : '';
        if ($url === '' || strlen($url) > self::MAX_URL || !filter_var($url, FILTER_VALIDATE_URL)) {
            return '';
        }
        $parts = parse_url($url);
        return strtolower($parts['scheme']) === 'https' && !isset($parts['user']) && !isset($parts['pass']) ? $url : '';
    }

    /** The file a link downloads ("LahLahVideo_x64.dmg"), or the site's name when it names no file. */
    public function fileName($url)
    {
        $last = basename((string) parse_url($url, PHP_URL_PATH));
        return preg_match('/\.[a-z0-9]{1,10}$/i', $last)
            ? rawurldecode($last)
            : preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST));
    }

    /** Checks what staff typed. Empty download rows are dropped; anything half filled throws. */
    public function validate($raw)
    {
        if (!is_array($raw)) {
            Mage::throwException('The software list is missing');
        }
        if (count($raw) > self::MAX_SOFTWARE) {
            Mage::throwException('A course can list at most ' . self::MAX_SOFTWARE . ' software');
        }
        $software = array();
        foreach (array_values($raw) as $i => $entry) {
            $entry = is_array($entry) ? $entry : array();
            $name  = $this->_text($entry['name'] ?? '');
            if ($name === '') {
                Mage::throwException('Software ' . ($i + 1) . ': enter its name');
            }
            if ($this->_tooLong($name)) {
                Mage::throwException('Software ' . ($i + 1) . ': the name is too long');
            }
            $website = '';
            if ($this->_text($entry['website'] ?? '') !== '') {
                $website = $this->httpsLink($entry['website']);
                if ($website === '') {
                    Mage::throwException($name . ': the website must be a link that starts with https://');
                }
            }
            $rows = isset($entry['installers']) && is_array($entry['installers']) ? $entry['installers'] : array();
            if (count($rows) > self::MAX_INSTALLERS) {
                Mage::throwException($name . ': at most ' . self::MAX_INSTALLERS . ' downloads');
            }
            $installers = array();
            foreach ($rows as $row) {
                $row      = is_array($row) ? $row : array();
                $platform = $this->_text($row['platform'] ?? '');
                $note     = $this->_text($row['note'] ?? '');
                if ($platform === '' && $note === '' && $this->_text($row['url'] ?? '') === '') {
                    continue;
                }
                if ($platform === '') {
                    Mage::throwException($name . ': say which computer each download is for');
                }
                $url = $this->httpsLink($row['url'] ?? '');
                if ($url === '') {
                    Mage::throwException($name . ', ' . $platform . ': the download must be a link that starts with https://');
                }
                if ($this->_tooLong($platform) || $this->_tooLong($note)) {
                    Mage::throwException($name . ', ' . $platform . ': the text is too long');
                }
                $installers[] = array('platform' => $platform, 'url' => $url, 'note' => $note);
            }
            if (!$installers && $website === '') {
                Mage::throwException($name . ': add at least one download link or the website');
            }
            $software[] = array('name' => $name, 'website' => $website, 'installers' => $installers);
        }
        return $software;
    }

    protected function _table()
    {
        return Mage::getSingleton('core/resource')->getTableName('course_courseware');
    }

    /** The course's software. A missing or bad value is an empty list. */
    public function getForCourse($productId)
    {
        try {
            $json = Mage::getSingleton('core/resource')->getConnection('core_read')->fetchOne(
                'SELECT software_downloads FROM ' . $this->_table() . ' WHERE product_id = ?',
                array((int) $productId)
            );
            return $json ? $this->validate(json_decode($json, true)) : array();
        } catch (Exception $e) { // bad value, or column not there yet (pre-2045)
            return array();
        }
    }

    /** Checks and saves the list (an empty one clears it). Returns the stored list. */
    public function setForCourse($productId, $raw)
    {
        $software = $this->validate($raw);
        $value    = $software ? json_encode($software) : null;
        Mage::getSingleton('core/resource')->getConnection('core_write')->insertOnDuplicate(
            $this->_table(),
            array('product_id' => (int) $productId, 'software_downloads' => $value),
            array('software_downloads')
        );
        return $software;
    }
}
