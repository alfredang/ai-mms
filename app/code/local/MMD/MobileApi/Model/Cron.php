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
     * Attendance hook (user rule 2026-12-11), every minute: as soon as attendance or a
     * signature is taken digitally for a class (admin E-Attendance, QR check-in, TC LMS
     * app, API: they all write these tables), its run folder
     * "<course>/Course Runs/<start date>-<trainer>/Attendance" is created and the
     * attendance PDF + Excel (+ HRDF T3/01 on Malaysia) uploaded, whatever the class date.
     * A cron rather than a request-time observer, so check-in never waits on Google Drive.
     */
    public function classDriveOnAttendance()
    {
        $drive = Mage::helper('mmd_mobileapi/classDrive');
        if (!$drive->isActive()) {
            return;
        }
        $h  = Mage::helper('mmd_mobileapi');
        $r  = $h->_read();
        $d  = $h->_table('mmd_class_drive');
        $changed = 'SELECT a.run_id, MAX(a.updated_at) AS ts FROM ' . $h->_table('mmd_course_run_attendance') . ' a GROUP BY a.run_id';
        try {
            $r->fetchOne('SELECT 1 FROM ' . $h->_table('mmd_attendance_signature') . ' LIMIT 1');
            $changed .= ' UNION ALL SELECT s.run_id, MAX(s.signed_at) FROM ' . $h->_table('mmd_attendance_signature') . ' s GROUP BY s.run_id';
        } catch (Exception $e) {
            // signatures not migrated on this site
        }
        $ids = $r->fetchCol(
            'SELECT x.run_id FROM (' . $changed . ') x
               JOIN ' . $h->_table('course_runs') . ' cr ON cr.run_id = x.run_id
               LEFT JOIN ' . $d . ' dr ON dr.run_id = x.run_id
              GROUP BY x.run_id
             HAVING MAX(COALESCE(dr.pdf_file_id, \'\')) = \'\' OR MAX(x.ts) >= MAX(COALESCE(dr.synced_at, \'1970-01-01\'))
              ORDER BY x.run_id DESC LIMIT 25');
        $started = time();
        foreach ($ids as $runId) {
            if (time() - $started > 50) {
                break;   // the next minute carries on
            }
            try {
                $drive->syncAttendance((int) $runId);
            } catch (Exception $e) {
                $drive->saveError((int) $runId, $e->getMessage());
                Mage::log('class ' . $runId . ': ' . $e->getMessage(), Zend_Log::WARN, 'class-drive.log');
            }
        }
    }

    /**
     * Class folders on Google Drive (MMD_MobileApi_Helper_ClassDrive): the attendance PDF +
     * Excel re-uploaded (in place) while a class runs and for 3 days after, whenever its
     * attendance, signatures or roster change; existing folders renamed when the date or
     * trainer changes. Folders are never created ahead of the class: the attendance hook
     * below creates one once a confirmed class takes its first digital attendance. Off where the site has no Drive credential, and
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
                    $drive->syncAttendance((int) $r['run_id']);   // no folder before a confirmed class's first attendance
                } elseif ((string) $r['folder_id'] !== '') {
                    $drive->ensureClassFolder((int) $r['run_id']);   // renames when the date/trainer changed
                }
            } catch (Exception $e) {
                $drive->saveError((int) $r['run_id'], $e->getMessage());
                Mage::log('class ' . $r['run_id'] . ': ' . $e->getMessage(), Zend_Log::WARN, 'class-drive.log');
            }
        }
    }
}
