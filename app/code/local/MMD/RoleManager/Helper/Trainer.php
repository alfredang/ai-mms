<?php
/**
 * Account-based trainer helpers (Phase 2).
 *
 * Trainer assignment moved from EAV options to real operator accounts
 * (admin_user with the 'trainer' role). These helpers expose the account pool,
 * the per-course approved list (mmd_product_trainer), and a single resolver
 * that reads a run's assigned trainer from the account pointer first, falling
 * back to the legacy EAV pointer so previously-assigned trainers still resolve.
 */
class MMD_RoleManager_Helper_Trainer extends Mage_Core_Helper_Abstract
{
    /** All active trainer-role accounts, for the Assign Trainer picker. */
    public function getTrainerAccounts()
    {
        $res  = Mage::getSingleton('core/resource');
        $read = $res->getConnection('core_read');
        $au   = $res->getTableName('admin_user');
        $rm   = $res->getTableName('mmd_user_role_map');
        $rows = $read->fetchAll(
            "SELECT u.user_id,
                    TRIM(CONCAT(COALESCE(u.firstname,''),' ',COALESCE(u.lastname,''))) AS name,
                    u.email, u.tel
               FROM `$au` u
               JOIN `$rm` r ON r.user_id = u.user_id AND r.role_code = 'trainer'
              WHERE u.is_active = 1 AND u.email IS NOT NULL AND u.email <> ''
              GROUP BY u.user_id
              ORDER BY name ASC"
        );
        foreach ($rows as &$r) {
            $r['user_id'] = (int)$r['user_id'];
            $r['name'] = trim($r['name']) ?: $r['email'];
            $r['tel']  = (string)$r['tel'];
        }
        return $rows;
    }

    /** Account-based approved trainer list for a product, in sort order. */
    public function getProductTrainerAccounts($productId)
    {
        $res  = Mage::getSingleton('core/resource');
        $read = $res->getConnection('core_read');
        $pt   = $res->getTableName('mmd_product_trainer');
        $au   = $res->getTableName('admin_user');
        $rows = $read->fetchAll(
            "SELECT pt.user_id,
                    TRIM(CONCAT(COALESCE(u.firstname,''),' ',COALESCE(u.lastname,''))) AS name,
                    u.email, u.tel, pt.sort_order, pt.show_on_storefront, pt.is_default, pt.is_starred
               FROM `$pt` pt
               JOIN `$au` u ON u.user_id = pt.user_id
              WHERE pt.product_id = ?
              ORDER BY pt.sort_order ASC, name ASC",
            array((int)$productId)
        );
        foreach ($rows as &$r) {
            $r['user_id'] = (int)$r['user_id'];
            $r['name'] = trim($r['name']) ?: $r['email'];
            $r['tel']  = (string)$r['tel'];
            $r['show_on_storefront'] = $r['show_on_storefront'] === null
                ? null : (int)$r['show_on_storefront'];
            $r['is_default'] = (int)$r['is_default'];
            $r['is_starred'] = (int)$r['is_starred'];
        }
        return $rows;
    }

    /** Starred trainers per course, not counting the default trainer (as ai-lms-tms MAX_STARRED_TRAINERS). */
    const MAX_STARRED = 3;

    /**
     * Trainer Ranking Subflow (port of ai-lms-tms rankApprovedTrainers): the course's approved
     * trainers in invitation order. The default trainer first, then the starred trainers, then the
     * rest; within each group the higher average review score, then more classes conducted, then
     * the course's list order. Nothing is stored: the rank is worked out each time it is read.
     * Each row adds classes_conducted, average_score (null = no ratings yet) and rank (1-based).
     */
    public function rankedProductTrainerAccounts($productId)
    {
        $rows = $this->getProductTrainerAccounts($productId);
        if (!$rows) return $rows;
        $stats = $this->trainerStats($productId, array_column($rows, 'user_id'));
        foreach ($rows as $i => &$r) {
            $s = isset($stats[$r['user_id']]) ? $stats[$r['user_id']] : array('classes' => 0, 'score' => null);
            $r['classes_conducted'] = $s['classes'];
            $r['average_score']     = $s['score'];
            $r['list_index']        = $i;
        }
        unset($r);
        usort($rows, array($this, 'compareRank'));
        foreach ($rows as $i => &$r) $r['rank'] = $i + 1;
        unset($r);
        return $rows;
    }

    /** usort callback of the ranking rule (see rankedProductTrainerAccounts). */
    public function compareRank(array $a, array $b)
    {
        foreach (array('is_default', 'is_starred') as $f) {
            if ((int) $a[$f] !== (int) $b[$f]) return (int) $b[$f] - (int) $a[$f];
        }
        $sa = $a['average_score'] === null ? -1.0 : (float) $a['average_score'];
        $sb = $b['average_score'] === null ? -1.0 : (float) $b['average_score'];
        if ($sa !== $sb) return $sb > $sa ? 1 : -1;
        if ((int) $a['classes_conducted'] !== (int) $b['classes_conducted']) {
            return (int) $b['classes_conducted'] - (int) $a['classes_conducted'];
        }
        return (int) $a['list_index'] - (int) $b['list_index'];
    }

    /**
     * Per trainer, for one course: classes conducted (the course's classes the trainer was on that
     * have ended and had at least one learner marked present) and the average of every 1-5 star
     * rating learners gave those classes (rounded to 2 decimals; null = no ratings yet).
     *
     * @return array user_id => array('classes' => int, 'score' => float|null)
     */
    public function trainerStats($productId, array $userIds)
    {
        $userIds = array_values(array_filter(array_map('intval', $userIds)));
        $out = array();
        foreach ($userIds as $uid) $out[$uid] = array('classes' => 0, 'score' => null);
        if (!$userIds) return $out;

        $res   = Mage::getSingleton('core/resource');
        $read  = $res->getConnection('core_read');
        $in    = implode(',', $userIds);
        $today = Mage::getModel('core/date')->date('Y-m-d');
        $runs  = $read->fetchPairs(
            "SELECT cr.run_id, cr.trainer_user_id
               FROM `" . $res->getTableName('course_runs') . "` cr
              WHERE cr.product_id = ? AND cr.trainer_user_id IN ($in)
                AND COALESCE(cr.course_end_date, cr.course_start_date) <= ?
                AND EXISTS (SELECT 1 FROM `" . $res->getTableName('mmd_course_run_attendance') . "` a
                             WHERE a.run_id = cr.run_id AND a.is_present = 1)",
            array((int) $productId, $today)
        );
        if (!$runs) return $out;
        foreach ($runs as $uid) $out[(int) $uid]['classes']++;

        $runIn = implode(',', array_map('intval', array_keys($runs)));
        foreach ($read->fetchAll(
            "SELECT cr.trainer_user_id, AVG(v.value) AS score
               FROM `" . $res->getTableName('mmd_feedback_review_run') . "` l
               JOIN `" . $res->getTableName('course_runs') . "` cr ON cr.run_id = l.run_id
               JOIN `" . $res->getTableName('rating_option_vote') . "` v ON v.review_id = l.review_id
              WHERE l.run_id IN ($runIn) AND v.value BETWEEN 1 AND 5
              GROUP BY cr.trainer_user_id"
        ) as $row) {
            $out[(int) $row['trainer_user_id']]['score'] = round((float) $row['score'], 2);
        }
        return $out;
    }

    /**
     * Resolve the assigned trainer for a run row (must contain trainer_user_id
     * and trainer_option_id). Account pointer wins; EAV is the legacy fallback.
     *
     * @return array|null { id, user_id|option_id, name, email, source }
     */
    public function resolveRunTrainer(array $run)
    {
        $res  = Mage::getSingleton('core/resource');
        $read = $res->getConnection('core_read');

        $uid = isset($run['trainer_user_id']) ? (int)$run['trainer_user_id'] : 0;
        if ($uid > 0) {
            $au = $res->getTableName('admin_user');
            $row = $read->fetchRow(
                "SELECT TRIM(CONCAT(COALESCE(firstname,''),' ',COALESCE(lastname,''))) AS name, email
                   FROM `$au` WHERE user_id = ?", array($uid)
            );
            if ($row) {
                return array('id' => $uid, 'user_id' => $uid, 'option_id' => 0,
                    'name' => trim($row['name']) ?: $row['email'], 'email' => $row['email'], 'source' => 'account');
            }
        }

        $oid = isset($run['trainer_option_id']) ? (int)$run['trainer_option_id'] : 0;
        if ($oid > 0) {
            $ov = $res->getTableName('eav_attribute_option_value');
            $ct = $res->getTableName('courses_trainers');
            $name  = (string) $read->fetchOne("SELECT value FROM `$ov` WHERE option_id = ? AND store_id = 0", array($oid));
            $email = (string) $read->fetchOne("SELECT email FROM `$ct` WHERE relation_id = ? AND email IS NOT NULL AND email <> '' AND status = 1 LIMIT 1", array($oid));
            return array('id' => $oid, 'user_id' => 0, 'option_id' => $oid,
                'name' => $name, 'email' => $email, 'source' => 'eav');
        }
        return null;
    }

    /**
     * Batch resolver for grids — given run rows (with trainer_user_id +
     * trainer_option_id), return [ run_id => trainerName ]. Two queries, no N+1.
     */
    public function resolveRunTrainerNames(array $runRows)
    {
        $res  = Mage::getSingleton('core/resource');
        $read = $res->getConnection('core_read');
        $userIds = array(); $optIds = array();
        foreach ($runRows as $r) {
            if (!empty($r['trainer_user_id']))   $userIds[(int)$r['trainer_user_id']] = true;
            elseif (!empty($r['trainer_option_id'])) $optIds[(int)$r['trainer_option_id']] = true;
        }
        $userNames = array(); $optNames = array();
        if ($userIds) {
            $au = $res->getTableName('admin_user');
            $in = implode(',', array_map('intval', array_keys($userIds)));
            foreach ($read->fetchAll("SELECT user_id, TRIM(CONCAT(COALESCE(firstname,''),' ',COALESCE(lastname,''))) AS name, email FROM `$au` WHERE user_id IN ($in)") as $u) {
                $userNames[(int)$u['user_id']] = trim($u['name']) ?: $u['email'];
            }
        }
        if ($optIds) {
            $ov = $res->getTableName('eav_attribute_option_value');
            $in = implode(',', array_map('intval', array_keys($optIds)));
            foreach ($read->fetchAll("SELECT option_id, value FROM `$ov` WHERE option_id IN ($in) AND store_id = 0") as $o) {
                $optNames[(int)$o['option_id']] = $o['value'];
            }
        }
        $out = array();
        foreach ($runRows as $r) {
            $rid = (int)$r['run_id'];
            if (!empty($r['trainer_user_id']) && isset($userNames[(int)$r['trainer_user_id']])) {
                $out[$rid] = $userNames[(int)$r['trainer_user_id']];
            } elseif (!empty($r['trainer_option_id']) && isset($optNames[(int)$r['trainer_option_id']])) {
                $out[$rid] = $optNames[(int)$r['trainer_option_id']];
            } else {
                $out[$rid] = '';
            }
        }
        return $out;
    }
}
