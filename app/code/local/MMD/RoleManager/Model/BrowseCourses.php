<?php
/**
 * Browse Courses (learner dashboard): every active course on this site, the
 * learner's own course history and their starred favourites.
 *
 * Same code on SG / MY / GH: everything reads this site's single storefront
 * store. "Funded" (TGS- or legacy CRS- course code) only matters on SG, the
 * one site that sells funded courses; the template decides whether to filter.
 */
class MMD_RoleManager_Model_BrowseCourses
{
    const FAV_TABLE = 'mmd_learner_favourite_course';

    /** @return Mage_Core_Model_Store */
    public function store()
    {
        return Mage::app()->getDefaultStoreView();
    }

    public function isFundedSku($sku)
    {
        return (bool) preg_match('/^(TGS|CRS)-/i', trim((string) $sku));
    }

    /**
     * Courses as card rows, keyed by product id.
     *
     * @param int[]|null $ids null = every active course (enabled + "Catalog,
     *                        Search"); a list = those courses whatever their state.
     */
    public function courses(array $ids = null)
    {
        if ($ids !== null && empty($ids)) return array();
        $store = $this->store();
        // Full EAV, never the flat table: storefront-context callers (the
        // mobile API) would otherwise get a flat collection without sku /
        // duration / course_image_url. Reset in the finally below.
        $flat = Mage::helper('catalog/product_flat');
        $flat->disableFlatCollection();
        try {
            return $this->_courses($store, $ids);
        } finally {
            $flat->resetFlatCollection();
        }
    }

    protected function _courses(Mage_Core_Model_Store $store, array $ids = null)
    {
        $col = Mage::getResourceModel('catalog/product_collection')
            ->setStoreId($store->getId())
            ->addStoreFilter($store)
            ->addAttributeToSelect(array('name', 'course_image_url', 'small_image', 'duration', 'meta_keyword', 'status', 'visibility', 'url_key', 'news_from_date', 'news_to_date'))
            ->addAttributeToSort('name', 'ASC');
        if ($ids === null) {
            $col->addAttributeToFilter('status', Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
                ->addAttributeToFilter('visibility', Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH);
        } else {
            $col->addIdFilter(array_map('intval', $ids));
        }

        $urls = $this->_productUrls($store);
        $suffix = (string) Mage::getStoreConfig('catalog/seo/product_url_suffix', $store->getId());
        $base = $store->getBaseUrl(Mage_Core_Model_Store::URL_TYPE_LINK);
        $mediaConfig = Mage::getSingleton('catalog/product_media_config');
        $schedules = $this->schedules($col->getAllIds());

        $out = array();
        foreach ($col as $p) {
            $id = (int) $p->getId();
            $img = trim((string) $p->getData('course_image_url'));
            $small = (string) $p->getData('small_image');
            if ($img === '' && $small !== '' && $small !== 'no_selection') {
                $img = (string) $mediaConfig->getMediaUrl($small);
            }
            if (isset($urls[$id])) {
                $url = $base . $urls[$id];
            } elseif ((string) $p->getData('url_key') !== '') {
                $url = $base . $p->getData('url_key') . $suffix;
            } else {
                $url = '';
            }
            $hours = (float) $p->getData('duration');
            $sku = (string) $p->getSku();
            $active = (int) $p->getData('status') === Mage_Catalog_Model_Product_Status::STATUS_ENABLED
                && (int) $p->getData('visibility') === Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH;
            $out[$id] = array(
                'id'       => $id,
                'name'     => (string) $p->getName(),
                'sku'      => $sku,
                'image'    => $img,
                'url'      => $active ? $url : '',
                'duration' => $hours > 0 ? rtrim(rtrim(number_format($hours, 1), '0'), '.') . ' Hours' : '',
                'schedules'=> $active && isset($schedules[$id]) ? $schedules[$id] : array(),
                'funded'   => $this->isFundedSku($sku),
                'active'   => $active,
                'keywords' => strtolower(strip_tags((string) $p->getData('meta_keyword'))),
            );
            if ($out[$id]['funded']) {
                $out[$id] += $this->_fundingInfo($p, $store);
            }
        }
        return $out;
    }

    /**
     * Funded (TGS-/CRS-) course extras, built the way the storefront course
     * page builds them so the card and the website never disagree:
     *  - badges: the course's funding badge tags (CourseImage helper, the
     *    storefront pills), filtered to the ones this website shows;
     *  - validity: the funding support period synchronised from TMS
     *    (mmd_course_availability), else the catalogue news_from/to dates
     *    (product view.phtml "Funding Validity");
     *  - direct_url: "Direct Application on SkillsFuture Portal"
     *    (getWsqFundingNarrativeHtml): WSQ / CASL courses only, keyed on the
     *    SSG course code.
     */
    protected function _fundingInfo(Mage_Catalog_Model_Product $p, Mage_Core_Model_Store $store)
    {
        $img = Mage::helper('mmd_courseimage');
        $badges = array();
        $wsqOrCasl = false;
        try {
            $shown = $img->getApplicableBadgesForWebsite((string) $store->getWebsite()->getCode());
            foreach ($img->getProductBadges($p) as $name) {
                if (!in_array($name, $shown, true)) continue;
                if ($name === 'WSQ' || $name === 'CASL') $wsqOrCasl = true;
                $badges[] = array('label' => $img->getBadgeDisplayLabel($name), 'css' => $img->getBadgeCssClass($name));
            }
        } catch (Exception $e) {}

        // Past its funding validity: one "Funding Expired, Renewal Pending"
        // pill replaces the funding pills, as on the storefront listing.
        $courses = Mage::helper('courses');
        if ($courses->isFundingExpired($p)) {
            $badges = array(array('label' => 'Funding Expired, Renewal Pending', 'css' => 'funding-expired'));
        }

        $avail = $courses->getCourseAvailability($p);
        $tmsTo = !empty($avail['support_to']) && $avail['support_to'] !== '0000-00-00' ? $avail['support_to'] : '';
        $from = $tmsTo ? (isset($avail['support_from']) ? $avail['support_from'] : '') : $p->getData('news_from_date');
        $to   = $tmsTo ? $tmsTo : $p->getData('news_to_date');
        $fromTs = $from && $from !== '0000-00-00' ? strtotime($from) : 0;
        $toTs   = $to ? strtotime($to) : 0;
        $validity = $fromTs && $toTs ? date('j M Y', $fromTs) . ' - ' . date('j M Y', $toTs)
                  : ($toTs ? 'Until ' . date('j M Y', $toTs) : '');

        $ssg = !empty($avail['ssg_course_code']) ? (string) $avail['ssg_course_code'] : (string) $p->getSku();
        return array(
            'badges'     => $badges,
            'validity'   => $validity,
            'direct_url' => $wsqOrCasl ? 'https://courses.myskillsfuture.gov.sg/courses/' . rawurlencode($ssg) : '',
        );
    }

    /**
     * Upcoming schedules: product_id => list of "Course Date" option labels
     * (as the storefront shows them, e.g. "5/6 Dec 2026 (Sat/Sun)") whose
     * first day is today or later, earliest first. One query for the list.
     */
    public function schedules(array $ids)
    {
        $ids = array_filter(array_map('intval', $ids));
        if (empty($ids)) return array();
        $res = Mage::getSingleton('core/resource');
        $today = Mage::getModel('core/date')->date('Y-m-d'); // store-local, not UTC
        $parser = Mage::getModel('mmd_rolemanager/courseRunEnrolmentService');
        try {
            $rows = $res->getConnection('core_read')->fetchAll(
                "SELECT o.product_id, ott.title
                 FROM " . $res->getTableName('catalog/product_option') . " o
                 JOIN " . $res->getTableName('catalog/product_option_title') . " ot
                   ON ot.option_id = o.option_id AND ot.store_id = 0 AND ot.title = 'Course Date'
                 JOIN " . $res->getTableName('catalog/product_option_type_value') . " ov ON ov.option_id = o.option_id
                 JOIN " . $res->getTableName('catalog/product_option_type_title') . " ott
                   ON ott.option_type_id = ov.option_type_id AND ott.store_id = 0
                 WHERE o.product_id IN (" . implode(',', $ids) . ")"
            );
        } catch (Exception $e) {
            return array();
        }
        $byPid = array();
        foreach ($rows as $r) {
            $title = trim((string) $r['title']);
            $range = ($title !== '' && $parser) ? $parser->_parseDate($title) : null;
            if (!is_array($range) || empty($range[0]) || $range[0] < $today) continue;
            $byPid[(int) $r['product_id']][$title] = $range[0];
        }
        $out = array();
        foreach ($byPid as $pid => $dates) {
            asort($dates);
            $out[$pid] = array_keys($dates);
        }
        return $out;
    }

    /** product_id => storefront request path, one query for the whole list. */
    protected function _productUrls(Mage_Core_Model_Store $store)
    {
        try {
            $res = Mage::getSingleton('core/resource');
            return $res->getConnection('core_read')->fetchPairs(
                "SELECT product_id, request_path FROM " . $res->getTableName('core/url_rewrite') . "
                 WHERE store_id = ? AND category_id IS NULL AND product_id IS NOT NULL
                   AND id_path = CONCAT('product/', product_id)",
                array((int) $store->getId())
            );
        } catch (Exception $e) {
            return array();
        }
    }

    /**
     * The learner's courses: product_id => array('attended' => bool,
     * 'started' => bool, 'upcoming' => bool).
     *
     * attended = a class of the course has ended; started = a class has begun
     * and not yet ended (in progress); upcoming = registered, not yet begun.
     * Dates come from what the learner actually registered for: the order's
     * "Course Date" option (parsed by the same parser class formation uses)
     * and the admin-assigned class rosters (course_run_enrolments). A
     * registration whose date cannot be read is left out.
     */
    public function history($email)
    {
        // Both email columns are utf8_general_ci (case-insensitive) and
        // indexed: compare directly, LOWER() would force a full scan.
        $email = strtolower(trim((string) $email));
        if ($email === '') return array();
        $res  = Mage::getSingleton('core/resource');
        $read = $res->getConnection('core_read');
        $today = Mage::getModel('core/date')->date('Y-m-d'); // store-local, not UTC
        $parser = Mage::getModel('mmd_rolemanager/courseRunEnrolmentService');

        $classes = array(); // list of array(product_id, start, end)
        try {
            $rows = $read->fetchAll(
                "SELECT oi.product_id, oi.product_options
                 FROM " . $res->getTableName('sales/order') . " o
                 JOIN " . $res->getTableName('sales/order_item') . " oi ON oi.order_id = o.entity_id
                 WHERE o.customer_email = ? AND o.state NOT IN ('canceled','closed')
                   AND oi.parent_item_id IS NULL",
                array($email)
            );
            foreach ($rows as $r) {
                $date = $this->_courseDateOption($r['product_options']);
                $range = ($date !== '' && $parser) ? $parser->_parseDate($date) : null;
                if (is_array($range) && !empty($range[0])) {
                    $classes[] = array((int) $r['product_id'], $range[0], !empty($range[1]) ? $range[1] : $range[0]);
                }
            }
        } catch (Exception $e) {}

        try {
            $rows = $read->fetchAll(
                "SELECT r.product_id, r.course_start_date, r.course_end_date
                 FROM " . $res->getTableName('course_run_enrolments') . " e
                 JOIN " . $res->getTableName('course_runs') . " r ON r.run_id = e.run_id
                 WHERE e.learner_email = ? AND r.course_start_date IS NOT NULL",
                array($email)
            );
            foreach ($rows as $r) {
                $start = substr((string) $r['course_start_date'], 0, 10);
                $end = $r['course_end_date'] ? substr((string) $r['course_end_date'], 0, 10) : $start;
                $classes[] = array((int) $r['product_id'], $start, $end);
            }
        } catch (Exception $e) {}

        $out = array();
        foreach ($classes as $c) {
            list($pid, $start, $end) = $c;
            if ($pid <= 0) continue;
            if (!isset($out[$pid])) $out[$pid] = array('attended' => false, 'started' => false, 'upcoming' => false);
            if ($end < $today)        $out[$pid]['attended'] = true;
            elseif ($start <= $today) $out[$pid]['started'] = true;
            else                      $out[$pid]['upcoming'] = true;
        }
        return $out;
    }

    protected function _courseDateOption($serialized)
    {
        $opts = @unserialize((string) $serialized, array('allowed_classes' => false));
        if (!is_array($opts) || empty($opts['options']) || !is_array($opts['options'])) return '';
        foreach ($opts['options'] as $o) {
            if (isset($o['label']) && trim((string) $o['label']) === 'Course Date') {
                return isset($o['print_value']) && (string) $o['print_value'] !== ''
                    ? (string) $o['print_value']
                    : (isset($o['value']) ? (string) $o['value'] : '');
            }
        }
        return '';
    }

    /** @return int[] */
    public function favouriteIds($email)
    {
        try {
            $res = Mage::getSingleton('core/resource');
            return array_map('intval', $res->getConnection('core_read')->fetchCol(
                "SELECT product_id FROM " . $res->getTableName(self::FAV_TABLE) . " WHERE learner_email = ?",
                array(strtolower(trim((string) $email)))
            ));
        } catch (Exception $e) {
            return array(); // table may not exist before migration 1978
        }
    }

    public function setFavourite($email, $productId, $on)
    {
        $email = strtolower(trim((string) $email));
        $productId = (int) $productId;
        if ($email === '' || $productId <= 0) return false;
        $res = Mage::getSingleton('core/resource');
        $write = $res->getConnection('core_write');
        $table = $res->getTableName(self::FAV_TABLE);
        if ($on) {
            $write->query(
                "INSERT IGNORE INTO {$table} (learner_email, product_id, created_at) VALUES (?, ?, UTC_TIMESTAMP())",
                array($email, $productId)
            );
        } else {
            $write->delete($table, array('learner_email = ?' => $email, 'product_id = ?' => $productId));
        }
        return true;
    }
}
