<?php
/**
 * The completed-class rule, shared by the payroll pull (Courses/api_completed_classes)
 * and the completion push (Cron_ClassCompletedPush) so the two can never disagree.
 *
 * A class is completed when it has a trainer (trainer_user_id or trainer_option_id)
 * and its end date (start date for one-day runs) is before today.
 *
 * learners_attended = learners on the class roster with at least one present mark
 * in a session that is still on the class timetable. Marks for removed sessions and
 * learners who are no longer on the roster are not counted.
 */
class MMD_RoleManager_Model_CompletedClasses
{
    /** WHERE clause over course_runs r (no leading AND). */
    public function whereSql()
    {
        return "r.class_id IS NOT NULL
                  AND (r.trainer_user_id IS NOT NULL OR r.trainer_option_id IS NOT NULL)
                  AND COALESCE(r.course_end_date, r.course_start_date) IS NOT NULL
                  AND COALESCE(r.course_end_date, r.course_start_date) < CURDATE()";
    }

    /**
     * Distinct roster learners with a present mark in a current session of the class.
     *
     * @param int|string $runId
     * @param int|string $productId
     * @param string|null $startDate  'Y-m-d'
     * @param string|null $endDate    'Y-m-d' (COALESCEd with the start date by the caller)
     * @return int
     */
    public function attendedCount($runId, $productId, $startDate, $endDate)
    {
        $res  = Mage::getSingleton('core/resource');
        $read = $res->getConnection('core_read');
        $run  = array(
            'run_id'            => (int) $runId,
            'product_id'        => (int) $productId,
            'course_start_date' => $startDate,
            'course_end_date'   => $endDate,
        );

        $keys = array();
        foreach (Mage::helper('mmd_attendance')->sessionsForRun($run) as $s) {
            $keys[$s['key']] = true;
        }
        if (!$keys) {
            return 0;
        }

        $roster = $read->fetchCol(
            'SELECT DISTINCT LOWER(learner_email) FROM ' . $res->getTableName('course_run_enrolments')
            . ' WHERE run_id = ? AND product_id = ?',
            array((int) $runId, (int) $productId)
        );
        if (!$roster) {
            return 0;
        }
        $onRoster = array_flip($roster);

        $seen = array();
        $present = $read->fetchAll(
            'SELECT LOWER(learner_email) AS email, session_key FROM ' . $res->getTableName('mmd_course_run_attendance')
            . ' WHERE run_id = ? AND is_present = 1',
            array((int) $runId)
        );
        foreach ($present as $a) {
            if (isset($keys[$a['session_key']], $onRoster[$a['email']])) {
                $seen[$a['email']] = true;
            }
        }
        return count($seen);
    }
}
