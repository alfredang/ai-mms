<?php
/**
 * Class WhatsApp group — the invite link of one class's WhatsApp group
 * (course_runs.whatsapp_group_link, migration 1980). Port of ai-lms-tms
 * lib/class/whatsappGroup.ts.
 *
 *   set / remove — the trainer assigned to the class, or operations staff (same rule as Announcements)
 *   read         — the above, plus a learner enrolled in the class (class page card)
 *
 * Where learners meet it:
 *   - their class page (WhatsApp Group card, attendance/whatsapp-group.phtml);
 *   - the public check-in form, after checking in to the class's FIRST session (Day 1);
 *   - the trainer's Take Attendance QR, beside the check-in QR, during that first session.
 */
class MMD_Attendance_Helper_Whatsapp extends Mage_Core_Helper_Abstract
{
    /**
     * A WhatsApp group invite link in a stable form: https://chat.whatsapp.com/<code>.
     * '' clears. Accepts the link with or without https:// and drops WhatsApp's tracking
     * query (?mode=…), so the QR stays short and scannable. Throws on anything else.
     */
    public function normalise($raw)
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return '';
        }
        $parts = parse_url(preg_match('#^https?://#i', $raw) ? $raw : 'https://' . $raw);
        $host  = isset($parts['host']) ? strtolower($parts['host']) : '';
        $code  = isset($parts['path']) ? trim($parts['path'], '/') : '';
        if ($host !== 'chat.whatsapp.com' || !preg_match('/^[A-Za-z0-9]{10,40}$/', $code)) {
            Mage::throwException('This is not a WhatsApp group invite link. In WhatsApp open the group, tap Invite via link,'
                . ' then Copy link, and paste it here (https://chat.whatsapp.com/…).');
        }
        return 'https://chat.whatsapp.com/' . $code;
    }

    /** The class's WhatsApp group link, or ''. */
    public function getLink($runId)
    {
        $resource = Mage::getSingleton('core/resource');
        try {
            return trim((string) $resource->getConnection('core_read')->fetchOne(
                "SELECT whatsapp_group_link FROM " . $resource->getTableName('course_runs') . " WHERE run_id = ?",
                array((int) $runId)
            ));
        } catch (Exception $e) { // column not there yet (pre-1980)
            return '';
        }
    }

    /** Save (or with '' remove) the class's link. Returns the stored link. */
    public function setLink($runId, $raw)
    {
        $link = $this->normalise($raw);
        if (!Mage::helper('mmd_attendance')->getClassRow((int) $runId)) {
            Mage::throwException('Class not found.');
        }
        $resource = Mage::getSingleton('core/resource');
        $resource->getConnection('core_write')->update(
            $resource->getTableName('course_runs'),
            array('whatsapp_group_link' => $link !== '' ? $link : null),
            array('run_id = ?' => (int) $runId)
        );
        return $link;
    }

    public function canEdit($runId)
    {
        return Mage::helper('mmd_attendance/announcement')->canPost($runId);
    }

    public function canView($runId)
    {
        return Mage::helper('mmd_attendance/announcement')->canView($runId);
    }

    /** Is $sessionKey the class's first session (Day 1, first part)? */
    public function isFirstSession($run, $sessionKey)
    {
        $sessions = Mage::helper('mmd_attendance')->sessionsForRun($run);
        return $sessionKey !== '' && !empty($sessions) && (string) $sessions[0]['key'] === (string) $sessionKey;
    }

    /** QR image of $link (same QR service as the check-in QR). */
    public function qrSrc($link, $size)
    {
        return 'https://api.qrserver.com/v1/create-qr-code/?size=' . (int) $size . 'x' . (int) $size
            . '&margin=0&data=' . rawurlencode((string) $link);
    }
}
