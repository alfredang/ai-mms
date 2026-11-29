<?php
/**
 * Rebuild the learner apps' catalog cache before it expires, so no app user
 * waits on the ~10 s cold build (products load one at a time), and prune
 * spent OTPs and long-dead sessions.
 */
class MMD_MobileApi_Model_Cron
{
    public function warmCatalog()
    {
        $courses = Mage::helper('mmd_mobileapi/catalog')->build();
        if ($courses) {
            Mage::app()->getCache()->save(
                json_encode(array('built_at' => gmdate('c'), 'courses' => $courses)),
                MMD_MobileApi_Helper_Catalog::CACHE_ID,
                array('MMD_MOBILEAPI'),
                MMD_MobileApi_Helper_Catalog::CACHE_LIFETIME
            );
        }

        $h = Mage::helper('mmd_mobileapi');
        $w = $h->_write();
        $w->delete($h->_table('mmd_mobile_otp'), array('created_at < ?' => $h->utcNow(-86400)));
        $w->delete($h->_table('mmd_mobile_session'), array('expires_at < ?' => $h->utcNow(-30 * 86400)));
    }

    /**
     * Class folders on Google Drive (MMD_MobileApi_Helper_ClassDrive): a folder for every
     * class starting in the next 14 days or running now, and the attendance PDF + Excel
     * uploaded (in place) while the class runs and for 3 days after, whenever its
     * attendance or signatures change. Off where the site has no Drive credential, and
     * on any host but the production sites.
     */
    public function classDrive()
    {
        $drive = Mage::helper('mmd_mobileapi/classDrive');
        if (!$drive->isActive()) {
            return;
        }
        $h     = Mage::helper('mmd_mobileapi');
        $today = $h->today();
        $rows  = $h->_read()->fetchAll(
            'SELECT cr.run_id, cr.course_start_date, COALESCE(cr.course_end_date, cr.course_start_date) AS end_date, d.folder_id
               FROM ' . $h->_table('course_runs') . ' cr
               LEFT JOIN ' . $h->_table('mmd_class_drive') . ' d ON d.run_id = cr.run_id
              WHERE cr.course_start_date IS NOT NULL
                AND cr.course_start_date <= ?
                AND COALESCE(cr.course_end_date, cr.course_start_date) >= ?
              ORDER BY cr.course_start_date',
            array(date('Y-m-d', strtotime($today . ' +14 days')), date('Y-m-d', strtotime($today . ' -3 days')))
        );
        $started = time();
        foreach ($rows as $r) {
            if (time() - $started > 240) {
                break;   // the next run carries on
            }
            try {
                if ($r['course_start_date'] <= $today) {
                    $drive->syncAttendance((int) $r['run_id']);
                } elseif ((string) $r['folder_id'] === '') {
                    $drive->ensureClassFolder((int) $r['run_id']);
                }
            } catch (Exception $e) {
                $drive->saveError((int) $r['run_id'], $e->getMessage());
                Mage::log('class ' . $r['run_id'] . ': ' . $e->getMessage(), Zend_Log::WARN, 'class-drive.log');
            }
        }
    }
}
