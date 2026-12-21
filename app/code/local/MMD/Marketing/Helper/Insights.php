<?php
/**
 * Data behind the interactive cards of the Marketing Dashboard: Most Popular
 * Courses, Top Courses by Sign-Ups, Top Search Terms (period slider 1-24 months,
 * Top N slider 1-20) and the two "Latest" lists.
 *
 * A ranked list is a set of items with one bucket per month back from today
 * (bucket 0 = the last month, 1 = the month before ...), so "the last N months"
 * is the sum of the first N buckets and the browser needs no round trip. Only
 * items that reach the top MAX_N for some period (and course type) are sent.
 */
class MMD_Marketing_Helper_Insights extends Mage_Core_Helper_Abstract
{
    const MONTHS = 24;
    const MAX_N  = 20;

    /**
     * Course page views. Read from the daily aggregate, not report_event: the
     * nightly log clean-up deletes report_event rows after about a day.
     */
    public function popularCourses()
    {
        $from = 'UTC_DATE() - INTERVAL ' . self::MONTHS . ' MONTH';
        $t = $this->_table('report_viewed_product_aggregated_daily');
        // store_id 0 rows, where present, repeat the per-store ones.
        $rows = $this->_read()->fetchAll(
            "SELECT product_id AS id, TIMESTAMPDIFF(MONTH, period, UTC_DATE()) AS b,
                    SUM(views_num) AS v, MAX(product_name) AS name
               FROM {$t}
              WHERE store_id <> 0 AND product_id IS NOT NULL AND period > {$from}
           GROUP BY product_id, b");
        return $this->_ranked($this->_withCourse($rows),
            $this->_read()->fetchOne("SELECT MIN(period) FROM {$t} WHERE store_id <> 0 AND period > {$from}"));
    }

    /** Learners (qty ordered) per course; cancelled and held orders left out. */
    public function topSignups()
    {
        $rows = $this->_read()->fetchAll(
            "SELECT oi.product_id AS id, TIMESTAMPDIFF(MONTH, o.created_at, UTC_TIMESTAMP()) AS b,
                    SUM(oi.qty_ordered) AS v, MAX(oi.name) AS name
               FROM {$this->_table('sales/order')} o
               JOIN {$this->_table('sales/order_item')} oi ON oi.order_id = o.entity_id
              WHERE o.created_at > UTC_TIMESTAMP() - INTERVAL " . self::MONTHS . " MONTH
                AND o.state NOT IN ('canceled','holded')
                AND oi.parent_item_id IS NULL AND oi.product_id IS NOT NULL
           GROUP BY oi.product_id, b");
        return $this->_ranked($this->_withCourse($rows), null);
    }

    /**
     * Search terms per period from the per-day hit log (it starts on 15 Nov 2026),
     * plus the all-time ranking from the cumulative popularity counter.
     */
    public function topSearches()
    {
        $q = $this->_table('catalogsearch/search_query');
        $d = $this->_table('mmd_search_term_daily');
        $from = 'UTC_DATE() - INTERVAL ' . self::MONTHS . ' MONTH';
        $rows = $this->_read()->fetchAll(
            "SELECT d.query_id AS id, TIMESTAMPDIFF(MONTH, d.day, UTC_DATE()) AS b, SUM(d.hits) AS v,
                    MAX(q.query_text) AS name, MAX(q.num_results) AS results
               FROM {$d} d JOIN {$q} q ON q.query_id = d.query_id
              WHERE d.day > {$from}
           GROUP BY d.query_id, b");
        $out = $this->_ranked($rows, $this->_read()->fetchOne("SELECT MIN(day) FROM {$d} WHERE day > {$from}"));
        $out['all'] = array();
        foreach ($this->_read()->fetchAll(
            "SELECT query_id, query_text, popularity, num_results FROM {$q}
              ORDER BY popularity DESC, query_text LIMIT " . self::MAX_N) as $r) {
            $out['all'][] = array('id' => (int) $r['query_id'], 'name' => (string) $r['query_text'],
                'results' => (int) $r['num_results'], 'v' => (int) $r['popularity']);
        }
        return $out;
    }

    /** Newest registrations: the latest MAX_N of each course type, newest first. */
    public function latestSignups()
    {
        $rows = array();
        foreach (array('funded' => "LIKE 'TGS-%'", 'nonwsq' => "NOT LIKE 'TGS-%'") as $type => $cond) {
            foreach ($this->_read()->fetchAll(
                "SELECT o.entity_id AS order_id, o.increment_id, o.created_at, o.customer_email, oi.item_id,
                        TRIM(CONCAT_WS(' ', o.customer_firstname, o.customer_lastname)) AS learner,
                        oi.name AS course_name, oi.sku
                   FROM {$this->_table('sales/order_item')} oi
                   JOIN {$this->_table('sales/order')} o ON oi.order_id = o.entity_id AND o.state NOT IN ('canceled','holded')
                  WHERE oi.parent_item_id IS NULL AND oi.sku {$cond}
               ORDER BY o.created_at DESC, oi.item_id DESC LIMIT " . self::MAX_N) as $r) {
                $rows[] = $r + array('type' => $type);
            }
        }
        usort($rows, function ($a, $b) {
            return strcmp($b['created_at'], $a['created_at']) ?: $b['item_id'] - $a['item_id'];
        });
        return $rows;
    }

    /** Newest search terms: the latest MAX_N with results and without, newest first. */
    public function latestSearches()
    {
        $rows = array();
        foreach (array('hit' => '> 0', 'zero' => '= 0') as $type => $cond) {
            foreach ($this->_read()->fetchAll(
                "SELECT query_id, query_text, num_results, popularity, updated_at
                   FROM {$this->_table('catalogsearch/search_query')}
                  WHERE num_results {$cond} ORDER BY updated_at DESC, query_id DESC LIMIT " . self::MAX_N) as $r) {
                $rows[] = $r + array('type' => $type);
            }
        }
        usort($rows, function ($a, $b) {
            return strcmp($b['updated_at'], $a['updated_at']) ?: $b['query_id'] - $a['query_id'];
        });
        return $rows;
    }

    // ---------- internals ----------

    /** Adds the course's current name (this site's store view first), SKU and type to each row. */
    protected function _withCourse(array $rows)
    {
        $ids = array();
        foreach ($rows as $r) { $ids[(int) $r['id']] = true; }
        if (!$ids) { return array(); }
        $attr  = (int) Mage::getSingleton('eav/config')->getAttribute('catalog_product', 'name')->getId();
        $view  = Mage::app()->getDefaultStoreView();
        $store = $view ? (int) $view->getId() : 0;
        $names = $this->_table('catalog_product_entity_varchar');
        $info  = $this->_read()->fetchAssoc(
            "SELECT e.entity_id, e.sku, COALESCE(s.value, d.value) AS name
               FROM {$this->_table('catalog/product')} e
          LEFT JOIN {$names} s ON s.entity_id = e.entity_id AND s.attribute_id = {$attr} AND s.store_id = {$store}
          LEFT JOIN {$names} d ON d.entity_id = e.entity_id AND d.attribute_id = {$attr} AND d.store_id = 0
              WHERE e.entity_id IN (" . implode(',', array_keys($ids)) . ')');
        foreach ($rows as $i => $r) {
            $c = isset($info[$r['id']]) ? $info[$r['id']] : array('sku' => '', 'name' => '');
            if ((string) $c['name'] !== '') { $rows[$i]['name'] = $c['name']; }
            $rows[$i]['sku']  = (string) $c['sku'];
            $rows[$i]['type'] = strpos((string) $c['sku'], 'TGS-') === 0 ? 'funded' : 'nonwsq';
        }
        return $rows;
    }

    /**
     * @param  array       $rows  id, b (bucket), v (value), name and optionally sku, type, results
     * @param  string|null $since first day with data in the window, null when the data covers it all
     * @return array array('since' => 'Y-m-d'|null, 'items' => ...)
     */
    protected function _ranked(array $rows, $since)
    {
        $items = array();
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            if (!isset($items[$id])) {
                $items[$id] = array('id' => $id, 'name' => (string) $r['name'], 'm' => array_fill(0, self::MONTHS, 0));
                foreach (array('sku', 'type') as $k) { if (isset($r[$k])) { $items[$id][$k] = $r[$k]; } }
                if (isset($r['results'])) { $items[$id]['results'] = (int) $r['results']; }
            }
            $items[$id]['m'][min(self::MONTHS - 1, max(0, (int) $r['b']))] += (int) round((float) $r['v']);
        }

        // Keep what can appear: the top MAX_N of every period, overall and per course type.
        $sum = array(); $keep = array();
        for ($b = 0; $b < self::MONTHS; $b++) {
            foreach ($items as $id => $it) {
                if (!$it['m'][$b]) { continue; }
                foreach (array_unique(array('', isset($it['type']) ? $it['type'] : '')) as $t) {
                    $sum[$t][$id] = (isset($sum[$t][$id]) ? $sum[$t][$id] : 0) + $it['m'][$b];
                }
            }
            foreach ($sum as $t => $byId) {
                arsort($byId);
                $keep += array_slice($byId, 0, self::MAX_N, true);
            }
        }
        return array('since' => $since ?: null, 'items' => array_values(array_intersect_key($items, $keep)));
    }

    protected function _read() { return Mage::getSingleton('core/resource')->getConnection('core_read'); }

    protected function _table($name) { return Mage::getSingleton('core/resource')->getTableName($name); }
}
