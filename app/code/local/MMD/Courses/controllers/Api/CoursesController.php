<?php
/**
 * Public read-only API: course details by SKU.
 *
 * GET /courses/api_courses?sku=<sku>
 *   Header:  X-API-Key: <shared secret>
 *   Returns: full details for one course — overview, suitability,
 *            prerequisites, duration, level, assessment, certification,
 *            fee/funding, venue/mode, course code, course page URL,
 *            registration URL, brochure URL and trainer names. Used by the
 *            SG WhatsApp bot and the MY agent (Kaveh) to answer
 *            "tell me about course X" style questions.
 *
 * Auth: X-API-Key header compared against
 *       courses/general/wsq_schedule_api_key. Mismatch → 401.
 *       Blank stored key disables the endpoint (503).
 *
 * Scope: the site's own store (one store per site) — SG is store 1, MY is
 *        store 2. Hard-coding store 1 threw "Invalid store code requested"
 *        on the MY database, which has no store 1.
 *
 * Pragmatism note: courses in this catalog have inconsistent attribute
 * coverage (some have a structured `duration` attribute, others bury
 * the same info in description text). This controller returns whatever
 * is available and uses the long `description` as a fallback so the bot
 * never sees a hard NULL on the overview field.
 */
class MMD_Courses_Api_CoursesController extends Mage_Core_Controller_Front_Action
{
    const CONFIG_PATH_API_KEY = 'courses/general/wsq_schedule_api_key';

    public function indexAction()
    {
        // Either key is accepted: the WSQ Schedule key (bots, course feed) or the course-sync
        // key the TMS already holds for the completed-classes pull (mmd/course_sync/api_key).
        $expected = trim((string) Mage::getStoreConfig(self::CONFIG_PATH_API_KEY));
        $syncKey  = trim((string) Mage::getStoreConfig('mmd/course_sync/api_key'));
        if ($expected === '' && $syncKey === '') {
            return $this->_json(503, $this->_errEnvelope('api_disabled', 'API key not configured.'));
        }
        $provided = (string) $this->getRequest()->getHeader('X-API-Key');
        $ok = ($expected !== '' && hash_equals($expected, $provided))
            || ($syncKey !== '' && hash_equals($syncKey, $provided));
        if (!$ok) {
            return $this->_json(401, $this->_errEnvelope('unauthorized', 'Invalid or missing X-API-Key.'));
        }

        $sku = trim((string) $this->getRequest()->getParam('sku', ''));
        if ($sku === '') {
            return $this->_json(400, $this->_errEnvelope('missing_sku',
                'Pass ?sku=<course_code> (e.g. ?sku=C814 or ?sku=TGS-2024010234).'));
        }

        // Resolve the SKU directly (getIdBySku bypasses the flat catalog, which
        // omits disabled products) so we can tell a genuinely-missing course apart
        // from a disabled one and return an accurate, distinct signal for each.
        $id = Mage::getModel('catalog/product')->getIdBySku($sku);
        if (!$id) {
            return $this->_json(404, $this->_errEnvelope('not_found',
                'No course with sku=' . $sku . ' exists in this catalog.'));
        }

        try {
            // Load against this site's store view so storefront-scoped attributes
            // (description, name, url_key) resolve correctly.
            $product = Mage::getModel('catalog/product')
                ->setStoreId((int) Mage::app()->getStore()->getId())->load($id);
        } catch (Exception $e) {
            Mage::logException($e);
            return $this->_json(500, $this->_errEnvelope('internal_error', $e->getMessage()));
        }

        // Never surface a disabled/deactivated course. Distinct error code
        // (course_unavailable, not not_found) so the bot can exclude it from
        // recommendations and answers without parsing the message text.
        if ((int) $product->getStatus() === Mage_Catalog_Model_Product_Status::STATUS_DISABLED) {
            return $this->_json(404, $this->_errEnvelope('course_unavailable',
                'Course ' . $sku . ' is not currently available.'));
        }

        try {
            $data = $this->_buildCourseData($product);
        } catch (Exception $e) {
            Mage::logException($e);
            return $this->_json(500, $this->_errEnvelope('internal_error', $e->getMessage()));
        }

        return $this->_json(200, $this->_okEnvelope(
            $data['course_page_url'] ?: Mage::app()->getStore()->getBaseUrl(),
            'high',
            $data
        ));
    }

    private function _buildCourseData($product)
    {
        $url = $this->_productUrl($product);

        $overview = $this->_stripTags((string) $product->getShortDescription(), 800);
        if ($overview === '') {
            $overview = $this->_stripTags((string) $product->getDescription(), 800);
        }

        return array(
            'sku'              => (string) $product->getSku(),
            'course_code'      => (string) $product->getSku(),
            'name'             => (string) $product->getName(),
            'overview'         => $overview,
            'description_full' => $this->_stripTags((string) $product->getDescription(), 4000),
            'suitability'      => $this->_stripTags($this->_attr($product, 'who_should_attend', ''), 1000),
            'prerequisites'    => $this->_stripTags($this->_attr($product, 'prerequisites', $this->_attr($product, 'prerequisite', '')), 1500),
            'duration'         => $this->_stripTags($this->_attr($product, 'duration', $this->_attr($product, 'course_duration', '')), 200),
            'level'            => $this->_stripTags($this->_attr($product, 'level', ''), 200),
            'assessment'       => $this->_stripTags($this->_attr($product, 'assessment', ''), 800),
            'certification'    => $this->_stripTags($this->_attr($product, 'certification', 'Tertiary Infotech Certificate of Completion'), 400),
            'fee'              => array(
                'list_price'   => $this->_formatPrice($product->getPrice()),
                'list_price_raw' => (float) $product->getPrice(),
                'currency'     => (string) Mage::app()->getStore()->getBaseCurrencyCode(),
                'note'         => $this->_isMalaysia()
                    ? 'HRD Corp claimable for eligible employers. Fee is per participant and excludes 8% SST.'
                    : 'Subsidised rates may apply for funded courses — see funding_badges for eligible schemes.',
            ),
            'venue'            => 'Tertiary Infotech HQ — see course_page_url for the latest venue map.',
            'mode'             => $this->_attr($product, 'training_mode', 'Classroom and/or Live Online'),
            'funding_badges'   => $this->_badges($product),
            'image_url'        => $this->_productImageUrl($product),
            'course_page_url'  => $url,
            'registration_url' => $url . '#schedule',
            // Same source as the course page's "Download Course Brochure" button.
            'brochure_url'     => Mage::helper('courses')->getPublishedBrochureUrl($product->getId()),
            'trainers'         => $this->_trainerNames($product),
            // The course page's Trainers tab as plain text (the HRD Corp grant application's "trainer profile").
            'trainer_profile'  => $this->_trainerProfile($product),
        );
    }

    /**
     * Plain text of the course page's Trainers tab, rendered from the same template so it always matches the
     * page (account bios, else the legacy trainerprofile blob). '' when the course shows no trainer.
     */
    private function _trainerProfile($product)
    {
        try {
            $html = $this->getLayout()->createBlock('core/template')
                ->setProduct($product)
                ->setTemplate('catalog/product/view/trainers.phtml')
                ->toHtml();
        } catch (Exception $e) {
            Mage::logException($e);
            return '';
        }
        $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', (string) $html);
        $html = preg_replace('#<\s*(br|/p|/div|/li|/h[1-6]|/tr)\s*/?>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
        $text = preg_replace("/[ \t\x{00A0}]+/u", ' ', $text);
        $text = trim(preg_replace("/\s*\n\s*/", "\n", $text));
        // Drop the tab heading and the avatar initials ("DA") the accordion shows before each name.
        $lines = array_filter(explode("\n", $text), function ($l) {
            return $l !== 'Trainers' && $l !== 'Trainer' && !preg_match('/^[A-Z]{1,3}$/', $l);
        });
        return mb_substr(implode("\n", $lines), 0, 6000);
    }

    private function _isMalaysia()
    {
        return Mage::app()->getStore()->getCode() === 'malaysia';
    }

    /**
     * Trainer names as the course page's Trainers tab shows them (see
     * catalog/product/view/trainers.phtml): the Website-visible accounts once
     * a course is managed in Edit Course, else the names in the legacy
     * `trainerprofile` blob. Names only — bios stay on the course page.
     */
    private function _trainerNames($product)
    {
        // A partner DB missing a trainer column must not sink the whole course
        // payload — trainer names are a nicety, so fall back to none.
        try {
            $accounts = Mage::helper('mmd_rolemanager/trainer')->getProductTrainerAccounts($product->getId());
        } catch (Exception $e) {
            Mage::logException($e);
            $accounts = array();
        }
        $names   = array();
        $managed = false;
        foreach ($accounts as $row) {
            if ($row['show_on_storefront'] === null) {
                continue;
            }
            $managed = true;
            if ($row['show_on_storefront'] === 1) {
                $names[] = $row['name'];
            }
        }
        if (!$managed) {
            $blob  = (string) $product->getData('trainerprofile');
            // preg_* return false/null on invalid UTF-8 (legacy latin1 bytes) — treat as no names.
            $parts = preg_split('#(<strong[^>]*>.*?</strong>)#siu', $blob, -1, PREG_SPLIT_DELIM_CAPTURE) ?: array();
            for ($i = 1; $i < count($parts); $i += 2) {
                $name = html_entity_decode(strip_tags($parts[$i]), ENT_QUOTES, 'UTF-8');
                $name = (string) preg_replace('/^\s*ACTA\s+/i', '', $name);
                $name = trim((string) preg_replace('/[\s:\x{2013}\x{2014}\-\x{00A0}]+$/u', '', trim($name)));
                if ($name === '' || mb_strlen($name, 'UTF-8') > 60
                    || preg_match('/(course|training|framework|profile|assessment|topic|http|@|learning outcome)/i', $name)) {
                    continue;
                }
                $names[] = $name;
            }
        }
        return array_slice(array_values(array_unique($names)), 0, 5);
    }

    private function _attr($product, $code, $default = '')
    {
        $val = $product->getData($code);
        if ($val === null || $val === '') {
            return $default;
        }
        // EAV may return an option ID for select attributes — try to resolve
        // to its label so the bot doesn't see "42" as the level.
        try {
            $attr = $product->getResource()->getAttribute($code);
            if ($attr && $attr->usesSource()) {
                $label = $attr->getSource()->getOptionText($val);
                if ($label !== false && $label !== null && $label !== '') {
                    return is_array($label) ? implode(', ', $label) : (string) $label;
                }
            }
        } catch (Exception $e) {
            // fall through — return raw value
        }
        return is_scalar($val) ? (string) $val : (is_array($val) ? implode(', ', $val) : $default);
    }

    private function _badges($product)
    {
        try {
            return Mage::helper('mmd_courseimage')->getProductBadges($product);
        } catch (Exception $e) {
            return array();
        }
    }

    private function _productUrl($product)
    {
        try {
            $url = (string) $product->getProductUrl(false);
            if ($url !== '') {
                return $url;
            }
        } catch (Exception $e) {
            // fall through
        }
        $base   = Mage::app()->getStore()->getBaseUrl();
        $urlKey = $product->getUrlKey();
        return $urlKey ? $base . $urlKey . '.html' : $base;
    }

    private function _productImageUrl($product)
    {
        // Course covers are the storefront's authoritative product images.
        $cover = trim((string) $product->getData('course_image_url'));
        if ($cover !== '' && preg_match('#^https?://#i', $cover)) {
            return $cover;
        }
        $img = (string) $product->getSmallImage();
        if ($img === '' || $img === 'no_selection') {
            return '';
        }
        try {
            return (string) Mage::helper('catalog/image')->init($product, 'small_image')->resize(600);
        } catch (Exception $e) {
            return '';
        }
    }

    private function _formatPrice($v)
    {
        $v = (float) $v;
        $symbols = array('SGD' => 'S$', 'MYR' => 'RM');
        $code    = (string) Mage::app()->getStore()->getBaseCurrencyCode();
        $symbol  = isset($symbols[$code]) ? $symbols[$code] : $code . ' ';
        return $v > 0 ? $symbol . number_format($v, 2) : 'Contact for price';
    }

    private function _stripTags($s, $maxLen = 800)
    {
        $s = trim(strip_tags($s));
        $s = preg_replace('/\s+/u', ' ', $s);
        if (strlen($s) > $maxLen) {
            $s = substr($s, 0, $maxLen - 1) . '…';
        }
        return $s;
    }

    private function _okEnvelope($sourceUrl, $confidence, $data)
    {
        return array(
            'source_url'   => $sourceUrl,
            'last_updated' => gmdate('c'),
            'confidence'   => $confidence,
            'data'         => $data,
        );
    }

    private function _errEnvelope($code, $message)
    {
        return array(
            'source_url'   => null,
            'last_updated' => gmdate('c'),
            'confidence'   => 'error',
            'error'        => $code,
            'message'      => $message,
        );
    }

    private function _json($status, array $body)
    {
        $this->getResponse()
            ->setHttpResponseCode($status)
            ->setHeader('Content-Type', 'application/json; charset=utf-8', true)
            ->setHeader('Cache-Control', 'public, max-age=300', true)
            ->setBody(json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        return $this;
    }
}
