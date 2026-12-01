<?php
/** Reads the same course_runs and course_run_enrolments records as Classes. No writes or mail. */
class MMD_Courses_Model_TmsCourseware
{
    public static function parameters(array $input)
    {
        $date = $input['start_date'] ?? '';
        $parsed = is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
        if (!$parsed || $parsed->format('Y-m-d') !== $date || $date < '2000-01-01' || $date > '2100-12-31')
            throw new InvalidArgumentException('start_date must be a valid YYYY-MM-DD date between 2000 and 2100.');
        $out = array('start_date'=>$date);
        foreach (array('limit'=>50, 'cursor'=>0, 'run_id'=>0) as $field=>$default) {
            $value = $input[$field] ?? $default;
            if (!is_scalar($value) || !preg_match('/^\d{1,10}$/D', (string)$value) || (float)$value > 2147483647)
                throw new InvalidArgumentException('Invalid ' . $field . '.');
            $out[$field] = (int)$value;
        }
        if ($out['limit'] < 1 || $out['limit'] > 100) throw new InvalidArgumentException('limit must be between 1 and 100.');
        return $out;
    }

    public function page(array $input)
    {
        $p = self::parameters($input);
        $websiteId = (int)(Mage::getStoreConfig('mmd/tms_handover/website_id') ?: 1);
        $store = Mage::app()->getWebsite($websiteId)->getDefaultStore();
        if (!$store || $store->getConfig('general/country/default') !== 'SG')
            throw new InvalidArgumentException('This feed requires the configured Singapore website.');
        $origin = Mage::helper('mmd_rolemanager/classAccess')->origin();
        $resource = Mage::getSingleton('core/resource');
        $read = $resource->getConnection('core_read');
        $table = function($name) use ($resource) { return $resource->getTableName($name); };
        $nameId = (int)$read->fetchOne('SELECT attribute_id FROM ' . $table('eav/attribute') . " WHERE entity_type_id=4 AND attribute_code='name'");
        $sql = 'SELECT cr.*, UPPER(TRIM(p.sku)) course_code, COALESCE(pn.value,\'\') course_title FROM ' . $table('course_runs') . ' cr'
            . ' JOIN ' . $table('catalog/product') . ' p ON p.entity_id=cr.product_id'
            . ' JOIN ' . $table('catalog/product_website') . ' pw ON pw.product_id=p.entity_id AND pw.website_id=?'
            . ' LEFT JOIN ' . $table('catalog_product_entity_varchar') . ' pn ON pn.entity_id=p.entity_id AND pn.attribute_id=? AND pn.store_id=0';
        $sql .= " WHERE cr.course_start_date=? AND cr.run_id>? AND UPPER(TRIM(p.sku)) REGEXP '^C(-[^[:space:]]+|[0-9][A-Z0-9-]*)$'";
        $bind = array($websiteId, $nameId, $p['start_date'], $p['cursor']);
        if ($p['run_id']) { $sql .= ' AND cr.run_id=?'; $bind[] = $p['run_id']; }
        $rows = $read->fetchAll($sql . ' ORDER BY cr.run_id ASC LIMIT ' . ($p['limit'] + 1), $bind);
        $more = count($rows) > $p['limit'];
        if ($more) array_pop($rows);
        $classes = array();
        foreach ($rows as $row) {
            $id = (int)$row['run_id'];
            $learners = $read->fetchAll('SELECT enrolment_id, TRIM(COALESCE(learner_name,\'\')) name, LOWER(TRIM(COALESCE(learner_email,\'\'))) email FROM '
                . $table('course_run_enrolments') . ' WHERE run_id=? ORDER BY enrolment_id', array($id));
            $materials = $read->fetchRow('SELECT learner_slides_url,learner_guide_url,courseware_link FROM ' . $table('course_courseware') . ' WHERE product_id=?', array((int)$row['product_id']));
            $available = $materials && array_filter(array_map('trim', array_values($materials)));
            $warnings = array();
            if (!$available) $warnings[] = 'Course materials are not yet available; sign in for class access and contact support if needed.';
            if (empty($row['course_start_time'])) $warnings[] = 'Class time has not been entered.';
            $classes[] = array('run_id'=>$id, 'class_id'=>(string)$row['class_id'], 'product_id'=>(int)$row['product_id'],
                'course_code'=>$row['course_code'], 'course_title'=>$row['course_title'],
                'start_date'=>$row['course_start_date'], 'end_date'=>$row['course_end_date'] ?: $row['course_start_date'],
                'start_time'=>$row['course_start_time'] ?: null, 'end_time'=>$row['course_end_time'] ?: null,
                'mode'=>(int)($row['mode_of_training'] ?? 0) === 2 ? 'Virtual' : 'Physical Classroom',
                'virtual_link'=>$row['virtual_link'] ?? null,
                // The native learner entry is valid for all roster classes; imported-run deep links have additional gates.
                'login_url'=>$origin . '/learnerlogin', 'class_url'=>null,
                'courseware_available'=>(bool)$available, 'warnings'=>$warnings, 'learners'=>$learners);
        }
        return array('success'=>true, 'source'=>'mms', 'timezone'=>'Asia/Singapore', 'generated_at'=>gmdate('c'),
            'provider_id'=>(string)(Mage::getStoreConfig('mmd/tms_handover/provider_id') ?: 'tertiary-sg'),
            'website_id'=>$websiteId, 'start_date'=>$p['start_date'], 'classes'=>$classes,
            'next_cursor'=>$more ? (int)end($rows)['run_id'] : null);
    }
}
