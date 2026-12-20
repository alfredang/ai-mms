<?php

/**
 * MMD_CourseImage general helper.
 *
 * Reads R2 credentials from the environment (loaded into Apache by Docker /
 * Coolify). The .env in this repo defines R2_ACCESS_KEY_ID, R2_SECRET_ACCESS_KEY,
 * R2_ENDPOINT, R2_BUCKET, R2_PUBLIC_URL — those are the only ones the cover
 * renderer + uploader use.
 */
class MMD_CourseImage_Helper_Data extends Mage_Core_Helper_Abstract
{
    public const ASSET_DIR = 'app/code/local/MMD/CourseImage/assets';

    public function getModuleBase(): string
    {
        return Mage::getBaseDir() . DIRECTORY_SEPARATOR . self::ASSET_DIR;
    }

    public function getFontPath(): string
    {
        // Inter Bold — modern, neutral, professional. Used for the title and
        // the brand wordmark. Replaced DejaVu Sans Bold which read too generic.
        return $this->getModuleBase() . DIRECTORY_SEPARATOR . 'Inter-Bold.ttf';
    }

    public function getSemiBoldFontPath(): string
    {
        // Inter SemiBold — used for kickers and chip labels where Bold would
        // shout too loud against the dark gradient.
        return $this->getModuleBase() . DIRECTORY_SEPARATOR . 'Inter-SemiBold.ttf';
    }

    public function getTertiaryLogoPath(): string
    {
        // The "T mark" — circular blue badge only, no wordmark. The wordmark
        // is drawn in code (white "Tertiary Infotech Academy") so it can be
        // tuned for the dark-gradient background.
        return $this->getModuleBase() . DIRECTORY_SEPARATOR . 'tertiary-mark.png';
    }

    public function getWsqLogoPath(): string
    {
        return $this->getModuleBase() . DIRECTORY_SEPARATOR . 'wsq-logo.png';
    }

    /**
     * WSQ-funded course detection. Production SKU pattern is "TGS-..." for
     * SSG/WSQ-funded products — see commit f1439f014 (TGS-2024043854).
     */
    public function isWsqCourse(string $sku): bool
    {
        return stripos($sku, 'TGS-') === 0;
    }

    /**
     * Can this course legitimately carry funding badges at all?
     *
     * Only TGS- courses are funded — WSQ and CASL both use TGS- SKUs (the SKU
     * IS the SSG course reference). A `C`-prefix SKU is an unfunded non-WSQ
     * short course and must never show WSQ / SkillsFuture / UTAP / PSEA /
     * MCES chips on its cover, nor carry the matching badge tags (which also
     * gate the storefront chips and the WSQ Funding card).
     *
     * Mirrors the SKU gate the Edit Course "Funding and Grant" checkboxes
     * already use (dashboard/index.phtml `$_fbCheckboxMode`).
     */
    public function isFundableSku(string $sku): bool
    {
        return $this->isWsqCourse($sku);
    }

    /**
     * Master list of badge labels the AI cover renderer + chip checkboxes
     * support. Order here drives the order admins see them in the UI.
     */
    public function getAllBadges(): array
    {
        return [
            'WSQ',
            'CASL',
            'SkillsFuture Credit',
            'PSEA',
            'UTAP',
            'IBF',
            'HRDF',
            'SFEC',
            'Absentee Payroll',
            'MCES',
            'Free AI Subscription',
        ];
    }

    /**
     * Per-website default-checked badges. The cover renderer is country-
     * neutral, but admins want country-appropriate funding badges pre-ticked
     * so the common case is one-click. Map keyed by website code (see
     * Mage::app()->getWebsites()): base = Singapore, others
     * default to none so we don't show SG-only funding hooks in NG/GH/IN.
     */
    public function getDefaultBadgesForWebsite(string $websiteCode): array
    {
        $map = [
            'base'     => ['WSQ', 'MCES', 'UTAP'],
        ];
        return $map[$websiteCode] ?? [];
    }

    /**
     * Only Singapore ('base') has country-specific funding schemes
     * (SkillsFuture/WSQ/MCES/UTAP). Nigeria
     * share the same generated PNG via
     * course_image_url but must render WITHOUT the FUNDING AVAILABLE header
     * and chip row — those schemes don't exist in those markets and would
     * be misleading on the cover.
     */
    public function isFundingEligibleWebsite(string $websiteCode): bool
    {
        return $websiteCode === 'base';
    }

    /**
     * Resolve default badges for a product based on the website it lives in.
     *
     * Gated on the SKU first: only TGS- courses (WSQ and CASL both carry TGS-
     * SKUs) are funded, so a non-WSQ C-prefix course must start with NOTHING
     * ticked. Previously this keyed off the website alone, which pre-ticked
     * WSQ/MCES/UTAP on every SG course and silently rendered funding chips
     * onto unfunded C-prefix covers (and wrote the matching tags).
     */
    public function getDefaultBadgesForProduct(Mage_Catalog_Model_Product $product): array
    {
        if (!$this->isFundableSku((string) $product->getSku())) {
            return [];
        }

        $websiteIds = $product->getWebsiteIds() ?: [];
        // Prefer the first website Magento returns; admins editing a course
        // are typically scoped to one country at a time.
        $code = '';
        if ($websiteIds) {
            try {
                $code = (string) Mage::app()->getWebsite((int) reset($websiteIds))->getCode();
            } catch (Throwable $e) {
                $code = '';
            }
        }
        return $this->getDefaultBadgesForWebsite($code);
    }

    /**
     * Badges that are *legitimate* to surface on a given country's storefront.
     * Used as a per-website whitelist applied AFTER the product-tag fetch so
     * data leakage across stores (e.g. a tagged product showing HRDF on
     * its GH listing because the catalog is shared) never reaches the chip
     * renderer. Unknown website codes return the full vocabulary so any new
     * country we add starts permissive and tightens as we learn its rules.
     */
    public function getApplicableBadgesForWebsite(string $websiteCode): array
    {
        $map = [
            'base'     => ['WSQ', 'CASL', 'SkillsFuture Credit', 'PSEA', 'UTAP', 'IBF', 'SFEC', 'Absentee Payroll', 'MCES', 'Free AI Subscription'],
            // Nigeria has no government funding
            // schemes we model — explicit empty list so HRDF/WSQ never bleed
            // through from a shared product.
            'nigeria'  => [],
        ];
        return array_key_exists($websiteCode, $map) ? $map[$websiteCode] : $this->getAllBadges();
    }

    /** @var int[]|null product ids with course_popular = 1, loaded once per request */
    protected $_popularIds;

    /**
     * "Most Popular" flag (course_popular yes/no attribute, migration 1859).
     * Read straight from the EAV int table with one query per request so the
     * category listing works without the attribute being in the flat table.
     */
    public function isPopularCourse(Mage_Catalog_Model_Product $product): bool
    {
        if ($this->_popularIds === null) {
            $this->_popularIds = [];
            try {
                $read = Mage::getSingleton('core/resource')->getConnection('core_read');
                $this->_popularIds = array_map('intval', $read->fetchCol(
                    "SELECT i.entity_id FROM catalog_product_entity_int i
                       JOIN eav_attribute a ON a.attribute_id = i.attribute_id
                      WHERE a.entity_type_id = 4 AND a.attribute_code = 'course_popular'
                        AND i.store_id = 0 AND i.value = 1"
                ));
            } catch (Throwable $e) {
                Mage::logException($e);
            }
        }
        return in_array((int) $product->getId(), $this->_popularIds, true);
    }

    /**
     * Return the canonical funding badges currently assigned to a product
     * via Magento's tag system, filtered to the controlled vocabulary in
     * getAllBadges() and ordered by that vocabulary (not by tag_id).
     *
     * Reads tag_relation joined to tag with status = APPROVED. Storefront
     * callers must filter by name whitelist so any non-canonical tag (e.g.
     * legacy "1"-"5" rating tags) never reaches the chip renderer.
     *
     * Further intersects with the current store's website-applicable list
     * (see getApplicableBadgesForWebsite) so country-irrelevant badges from
     * the shared catalog (HRDF on GH, WSQ on NG, etc.) never render. Admin
     * context — no resolvable frontend website — skips this filter so the
     * cover-dialog read path keeps showing all assigned tags.
     *
     * Returns an empty array on any error so the catalog page never fatals
     * because of a tag lookup.
     */
    public function getProductBadges(Mage_Catalog_Model_Product $product): array
    {
        try {
            $hiddenBadgeSkus = ['TGS-2020504243', 'C167'];
            if (in_array((string) $product->getSku(), $hiddenBadgeSkus, true)) {
                return [];
            }

            $productId = (int) $product->getId();
            if ($productId <= 0) {
                return [];
            }
            /** @var Mage_Core_Model_Resource $resource */
            $resource = Mage::getSingleton('core/resource');
            $read     = $resource->getConnection('core_read');
            $tagTbl   = $resource->getTableName('tag/tag');
            $relTbl   = $resource->getTableName('tag/relation');

            $allowed = $this->getAllBadges();
            $rows = $read->fetchCol(
                $read->select()
                    ->from(['t' => $tagTbl], ['name'])
                    ->joinInner(['r' => $relTbl], 'r.tag_id = t.tag_id', [])
                    ->where('r.product_id = ?', $productId)
                    ->where('t.status = ?', 1) // Mage_Tag_Model_Tag::STATUS_APPROVED
                    ->where('t.name IN (?)', $allowed)
                    ->distinct()
            );

            // Apply per-website applicability filter when we can resolve
            // the current frontend website. Admin/CLI contexts (no resolvable
            // website code) skip the filter so they keep seeing all tags.
            $websiteCode = '';
            try {
                $store = Mage::app()->getStore();
                if ($store && !$store->isAdmin()) {
                    $websiteCode = (string) $store->getWebsite()->getCode();
                }
            } catch (Throwable $e) {
                $websiteCode = '';
            }
            $applicable = $websiteCode !== ''
                ? $this->getApplicableBadgesForWebsite($websiteCode)
                : $allowed;

            // Preserve canonical order from getAllBadges()
            $set = array_flip($rows);
            $ordered = [];
            foreach ($allowed as $name) {
                if (isset($set[$name]) && in_array($name, $applicable, true)) {
                    $ordered[] = $name;
                }
            }
            return $ordered;
        } catch (Throwable $e) {
            Mage::logException($e);
            return [];
        }
    }

    /**
     * Sync a product's funding-badge tags to exactly the names in $badgeNames.
     *
     * - Canonical badge names outside $badgeNames are detached.
     * - Canonical badge names in $badgeNames that aren't yet attached are added.
     * - Non-canonical tags on the product (e.g. legacy "1"-"5" rating tags)
     *   are left untouched — we only manage the funding-badge vocabulary.
     *
     * Writes one row per (tag, store) for every store the product belongs to,
     * since Magento's tag rendering filters by store_id. Recomputes tag_summary
     * at the end so the admin Tags grid shows accurate product counts.
     *
     * Safe to call repeatedly — diff-based, no duplicates created.
     */
    public function syncProductTags(Mage_Catalog_Model_Product $product, array $badgeNames): void
    {
        $productId = (int) $product->getId();
        if ($productId <= 0) {
            return;
        }

        $allowed = $this->getAllBadges();
        $desired = [];
        foreach ($badgeNames as $b) {
            if (is_string($b)) {
                $b = trim($b);
                if ($b !== '' && in_array($b, $allowed, true) && !in_array($b, $desired, true)) {
                    $desired[] = $b;
                }
            }
        }

        /** @var Mage_Core_Model_Resource $resource */
        $resource = Mage::getSingleton('core/resource');
        $write    = $resource->getConnection('core_write');
        $tagTbl   = $resource->getTableName('tag/tag');
        $relTbl   = $resource->getTableName('tag/relation');
        $sumTbl   = $resource->getTableName('tag/summary');

        // Map canonical name -> tag_id (only seeded canonical rows count).
        $idByName = $write->fetchPairs(
            $write->select()
                ->from($tagTbl, ['name', 'tag_id'])
                ->where('name IN (?)', $allowed)
                ->where('status = ?', 1)
        );
        if (empty($idByName)) {
            return;
        }
        $canonicalIds = array_values(array_map('intval', $idByName));

        // Stores this product is visible in. saveAttribute writes at admin
        // scope but tag_relation is store-scoped, so iterate every active
        // store on every website this product belongs to.
        $storeIds = [];
        $websiteIds = $product->getWebsiteIds() ?: [];
        foreach ($websiteIds as $wId) {
            try {
                foreach (Mage::app()->getWebsite((int) $wId)->getStores() as $st) {
                    $storeIds[(int) $st->getId()] = true;
                }
            } catch (Throwable $e) {
                // Skip unknown website; continue with what we have.
            }
        }
        if (empty($storeIds)) {
            return;
        }
        $storeIds = array_keys($storeIds);

        // Delete canonical-tag relations not in the desired set.
        $desiredIds = [];
        foreach ($desired as $name) {
            if (isset($idByName[$name])) {
                $desiredIds[] = (int) $idByName[$name];
            }
        }
        $toDelete = array_values(array_diff($canonicalIds, $desiredIds));
        if (!empty($toDelete)) {
            $write->delete($relTbl, [
                'product_id = ?' => $productId,
                'tag_id IN (?)'  => $toDelete,
                'store_id IN (?)' => $storeIds,
            ]);
        }

        // Insert missing (tag, store) rows.
        foreach ($desiredIds as $tagId) {
            foreach ($storeIds as $storeId) {
                $exists = (int) $write->fetchOne(
                    $write->select()->from($relTbl, ['COUNT(*)'])
                        ->where('tag_id = ?', $tagId)
                        ->where('product_id = ?', $productId)
                        ->where('store_id = ?', $storeId)
                );
                if ($exists === 0) {
                    $write->insert($relTbl, [
                        'tag_id'     => $tagId,
                        'product_id' => $productId,
                        'store_id'   => $storeId,
                        'active'     => 1,
                        'created_at' => Varien_Date::now(),
                    ]);
                }
            }
        }

        // Recompute tag_summary for the touched tags so the admin Tags grid
        // shows accurate counts. One row per (tag_id, store_id).
        try {
            foreach ($canonicalIds as $tagId) {
                foreach ($storeIds as $storeId) {
                    $row = $write->fetchRow(
                        $write->select()
                            ->from($relTbl, [
                                'products' => new Zend_Db_Expr('COUNT(DISTINCT product_id)'),
                                'uses'     => new Zend_Db_Expr('COUNT(*)'),
                                'customers' => new Zend_Db_Expr('COUNT(DISTINCT customer_id)'),
                            ])
                            ->where('tag_id = ?', $tagId)
                            ->where('store_id = ?', $storeId)
                    );
                    $products = (int) ($row['products'] ?? 0);
                    $uses     = (int) ($row['uses'] ?? 0);
                    $customers = (int) ($row['customers'] ?? 0);
                    if ($products === 0) {
                        $write->delete($sumTbl, [
                            'tag_id = ?'   => $tagId,
                            'store_id = ?' => $storeId,
                        ]);
                    } else {
                        $write->insertOnDuplicate($sumTbl, [
                            'tag_id'     => $tagId,
                            'store_id'   => $storeId,
                            'products'   => $products,
                            'uses'       => $uses,
                            'customers'  => $customers,
                            'popularity' => $products,
                        ], ['products', 'uses', 'customers', 'popularity']);
                    }
                }
            }
        } catch (Throwable $e) {
            Mage::logException($e);
        }

        // Bust cache for this product so the storefront re-reads chips.
        try {
            Mage::app()->cleanCache(['catalog_product_' . $productId]);
        } catch (Throwable $e) {
            Mage::logException($e);
        }
    }

    /**
     * Build the canonical WSQ Funding narrative for an SG WSQ (TGS-) course
     * from its funding badge TAGS — the checkbox-driven replacement for the
     * per-course `funding_and_grant` cms/block (2026-08 refactor).
     *
     * The Edit Course "Funding and Grant" checkboxes read/write the same
     * badge tags that drive the storefront chips and the AI cover, so one
     * tick keeps all three surfaces consistent. Scheme gating:
     *
     *   WSQ or CASL badge — gates the whole narrative ('' = no funding card)
     *   SFEC badge        — SkillsFuture Enterprise Credit section
     *   (always)          — SkillsFuture Credit (SFC) section; universal on
     *                       every funded WSQ/CASL course, no checkbox
     *   UTAP badge        — UTAP section
     *   PSEA badge        — PSEA section
     *   Absentee Payroll  — badge only, no narrative section yet
     *   MCES badge        — gates the MCES/SME fee tile (in view.phtml),
     *                       not a narrative section
     *
     * Every link is generated from the current SSG course reference pushed by
     * TMS (falling back to the product SKU before the first availability sync),
     * which retires the class of bug
     * where a copy-pasted block linked to another course's SkillsFuture page.
     * SFC / PSEA use the current SSG deep-link format
     * https://courses.myskillsfuture.gov.sg/courses/<code> (the legacy
     * .../course-detail.html?courseReferenceNumber= URL 301s there).
     *
     * Returned HTML is raw <h3> + body sections — the product-view template's
     * existing post-processor wraps each into a .wsq-sub mini-card, so the
     * storefront card design is untouched. The AI brochure generator consumes
     * the same output so page and PDF can never drift.
     */
    public function getWsqFundingNarrativeHtml(Mage_Catalog_Model_Product $product): string
    {
        $sku = (string) $product->getSku();
        if ($sku === '') {
            return '';
        }
        $badges = $this->getProductBadges($product);
        if (!in_array('WSQ', $badges, true) && !in_array('CASL', $badges, true)) {
            return '';
        }
        $ssgCourseCode = $this->_ssgCourseCode($product);
        $skuUrl  = rawurlencode($ssgCourseCode);
        $skuHtml = htmlspecialchars($ssgCourseCode, ENT_COMPAT, 'UTF-8');
        $html    = '';

        if (in_array('SFEC', $badges, true)) {
            // Enhanced SFEC: claim submitted on the course's own OurWorkforce page
            // (SWDA); the how-to is sfec.html. User copy 2026-12-19.
            $html .= '<h3>Enhanced SkillsFuture Enterprise Credit (SFEC)</h3>'
                . '<p>Eligible companies have $10,000 in Enhanced SFEC to offset the nett course fee after subsidies. GST is not included.</p>'
                . '<p><a class="wsq-portal-btn wsq-portal-btn--sfec" href="https://www.ourworkforce.gov.sg/course-directory/courses/' . $skuUrl . '" title="Submit Enhanced SFEC claim (course code: ' . $skuHtml . ')" target="_blank" rel="noopener" '
                . 'style="display: inline-block; padding: 8px 18px; background: #0891b2; color: #ffffff; font-weight: 600; border-radius: 6px; text-decoration: none; margin-right: 8px;">'
                . 'Submit Enhanced SFEC Claim</a>'
                . '<a class="wsq-portal-btn wsq-portal-btn--sfec-outline" href="' . htmlspecialchars(Mage::getUrl('', array('_direct' => 'sfec.html')), ENT_COMPAT, 'UTF-8') . '" '
                . 'style="display: inline-block; padding: 6px 16px; background: #ffffff; color: #0891b2; font-weight: 600; border-radius: 6px; text-decoration: none; border: 2px solid #0891b2;">'
                . 'How to Claim Enhanced SFEC</a></p>';
        }

        // Inline-styled buttons (not class-only ones) because the AI brochure
        // PDF consumes this HTML too and never loads custom.css. User request
        // 2026-12-20: Submit SFC Claim opens the course on MySkillsFuture;
        // Submit SFC Evidence opens /sfc-submission/ (claim ID + screenshot to
        // Finance and the Drive SFC folder). "Direct Application on SkillsFuture
        // Portal" moved under the Register Your Interest button (addtocart.phtml).
        $sfcSubmitUrl = Mage::getUrl('mmd_sfc', array('_query' => array('course' => $sku)));
        $html .= '<h3>SkillsFuture Credit (SFC)</h3>'
            . '<p>Eligible Singapore Citizens can use their SFC to offset course fee payable after funding but the $4,000 Additional SFC (Mid-Career Support) cannot be used.</p>'
            . '<p><a class="wsq-portal-btn" href="' . htmlspecialchars($this->getSkillsFuturePortalUrl($product), ENT_COMPAT, 'UTF-8') . '" title="Submit SFC claim on MySkillsFuture (course code: ' . $skuHtml . ')" target="_blank" rel="noopener" '
            . 'style="display: inline-block; padding: 8px 18px; background: #2563eb; color: #ffffff; font-weight: 600; border-radius: 6px; text-decoration: none; margin-right: 8px;">'
            . 'Submit SFC Claim</a>'
            . '<a class="wsq-portal-btn wsq-portal-btn--sfc-outline" href="' . htmlspecialchars($sfcSubmitUrl, ENT_COMPAT, 'UTF-8') . '" title="Send us your SFC claim ID and a screenshot of the claim" '
            . 'style="display: inline-block; padding: 6px 16px; background: #ffffff; color: #2563eb; font-weight: 600; border-radius: 6px; text-decoration: none; border: 2px solid #2563eb;">'
            . 'Submit SFC Evidence</a></p>';

        if (in_array('UTAP', $badges, true)) {
            $html .= '<h3>UTAP</h3>'
                . '<p>Eligible NTUC members can apply for 50% of the unfunded fee from UTAP, '
                . 'capped up to $250/year and for members aged 40 and above, capped up to $500/year.</p>'
                . '<p><a class="wsq-portal-btn wsq-portal-btn--utap" href="https://utap.ntuc.org.sg/onlineClaim" target="_blank" '
                . 'style="display: inline-block; padding: 8px 18px; background: #9333ea; color: #ffffff; font-weight: 600; border-radius: 6px; text-decoration: none;">'
                . 'Submit UTAP Claim</a></p>';
        }

        if (in_array('PSEA', $badges, true)) {
            $pseaSubmitUrl = Mage::getUrl('mmd_psea', array('_query' => array('course' => $sku)));
            $html .= '<h3>PSEA</h3>'
                . '<p>Eligible Singapore Citizens can use their PSEA funds to offset course fee payable after funding.</p>'
                . '<p><a class="wsq-portal-btn wsq-portal-btn--psea" href="https://courses.myskillsfuture.gov.sg/courses/' . $skuUrl . '" title="Check PSEA Eligibility (course code: ' . $skuHtml . ')" target="_blank" '
                . 'style="display: inline-block; padding: 8px 18px; background: #16a34a; color: #ffffff; font-weight: 600; border-radius: 6px; text-decoration: none;">'
                . 'Check PSEA Eligibility</a></p>'
                . '<ul>'
                . '<li>Scroll down to &ldquo;Keyword Tags&rdquo; to verify for PSEA eligibility.</li>'
                . '<li>If there is &ldquo;PSEA&rdquo; under keyword tags, the course is eligible for PSEA.</li>'
                . '</ul>'
                . '<p>Once you are eligible for PSEA, please download and fill up the PSEA Withdrawal Form, then submit the completed form to us:</p>'
                . '<p><a class="wsq-portal-btn wsq-portal-btn--psea-outline" href="https://www.moe.gov.sg/api/media/94b3eeb8-ceed-47e3-9f58-921b33970c9a/psea-ad-hoc-withdrawal-form.pdf" target="_blank" '
                . 'style="display: inline-block; padding: 6px 16px; background: #ffffff; color: #16a34a; font-weight: 600; border-radius: 6px; text-decoration: none; border: 2px solid #16a34a; margin-right: 8px;">'
                . 'PSEA Withdrawal Form</a>'
                . '<a class="wsq-portal-btn wsq-portal-btn--psea" href="' . htmlspecialchars($pseaSubmitUrl, ENT_COMPAT, 'UTF-8') . '" '
                . 'style="display: inline-block; padding: 8px 18px; background: #16a34a; color: #ffffff; font-weight: 600; border-radius: 6px; text-decoration: none;">'
                . 'Submit PSEA Form</a></p>';
        }

        return $html;
    }

    /**
     * The course's page on the MySkillsFuture portal, for a WSQ / CASL course
     * ('' otherwise). Used by the SFC card's Submit SFC Claim button and by the
     * "Direct Application on SkillsFuture Portal" button under Register Your
     * Interest (catalog/product/view/addtocart.phtml).
     */
    public function getSkillsFuturePortalUrl(Mage_Catalog_Model_Product $product): string
    {
        if ((string) $product->getSku() === '') {
            return '';
        }
        $badges = $this->getProductBadges($product);
        if (!in_array('WSQ', $badges, true) && !in_array('CASL', $badges, true)) {
            return '';
        }
        return 'https://courses.myskillsfuture.gov.sg/courses/' . rawurlencode($this->_ssgCourseCode($product));
    }

    /** SSG course reference pushed by TMS, else the SKU (before the first availability sync). */
    protected function _ssgCourseCode(Mage_Catalog_Model_Product $product): string
    {
        $availability = Mage::helper('courses')->getCourseAvailability($product);
        return !empty($availability['ssg_course_code'])
            ? (string) $availability['ssg_course_code']
            : (string) $product->getSku();
    }

    /**
     * Canonical ATC / partner-accreditation vocabulary (2026-08).
     *
     * Keyed by the stable machine key stored (comma-separated) in the
     * `atc_partners` product attribute. Each entry carries the storefront
     * card title ('label') and the canonical card body copy ('html').
     * The Edit Course "ATC" checkboxes and the storefront accreditation
     * cards both read this map — one vocabulary, no drift.
     */
    public function getAtcPartners(): array
    {
        return [
            'microsoft_lp' => [
                'label' => 'Microsoft Learning Partner',
                'html'  => '<p>We are an <strong>Authorised Microsoft Learning Partner (Org ID: 5238476)</strong>. '
                    . 'To get the official Microsoft certification, please register your certification exam at a Pearson VUE test center.</p>',
            ],
            'comptia_adp' => [
                'label' => 'CompTIA Authorised Delivery Partner',
                'html'  => '<p>We are an <strong>Authorised CompTIA Delivery Partner</strong>. '
                    . 'To get the official CompTIA certification, please register your certification exam at a Pearson VUE test center.</p>',
            ],
            'linux_foundation_atp' => [
                'label' => 'Linux Foundation Authorised Training Partner',
                'html'  => '<p>We are a <strong>Linux Foundation Authorised Training Partner</strong>. '
                    . 'To get the official Linux Foundation certification, please register your certification exam on the Linux Foundation training portal.</p>',
            ],
            'autodesk_atc' => [
                'label' => 'Autodesk Authorised Training Center',
                'html'  => '<p>We are an <strong>Autodesk Authorised Training Center (ATC)</strong>. '
                    . 'To get the official Autodesk certification, please register your certification exam at a Pearson VUE test center.</p>',
            ],
            'pearson_vue_atp' => [
                'label' => 'Pearson VUE Authorised Training Partner',
                'html'  => '<p>We are a <strong>Pearson VUE Authorised Training Partner</strong>. '
                    . 'Our courses prepare you for certification exams delivered through the Pearson VUE network.</p>',
            ],
            'pearson_vue_test_center' => [
                'label' => 'Pearson VUE Authorised Test Center',
                'html'  => '<p>We are a <strong>Pearson VUE Authorised Test Center</strong>. '
                    . 'You can register and sit your proctored certification exam right at our training center.</p>',
            ],
            'kryterion_atc' => [
                'label' => 'Kryterion Authorized Testing Center',
                'html'  => '<p>We are a <strong>Kryterion Authorized Testing Center</strong>. '
                    . 'You can register and sit your proctored Kryterion certification exam at our training center.</p>',
            ],
            'psi_atc' => [
                'label' => 'PSI Authorized Testing Center',
                'html'  => '<p>We are a <strong>PSI Authorized Testing Center</strong>. '
                    . 'You can register and sit your proctored PSI certification exam at our training center.</p>',
            ],
            'claude_partner_network' => [
                'label' => 'Claude Partner Network',
                'html'  => '<p>We are a member of the <strong>Claude Partner Network</strong>. '
                    . 'Our Claude certification exam prep courses prepare you for the official Claude certification exams from Anthropic.</p>',
            ],
        ];
    }

    /**
     * Selected ATC partner keys for a product, in canonical vocabulary
     * order. Reads the comma-separated `atc_partners` attribute and drops
     * anything outside the vocabulary.
     */
    public function getProductAtcPartners(Mage_Catalog_Model_Product $product): array
    {
        $raw = trim((string) $product->getData('atc_partners'));
        if ($raw === '') {
            return [];
        }
        $selected = array_filter(array_map('trim', explode(',', $raw)));
        return array_values(array_intersect(array_keys($this->getAtcPartners()), $selected));
    }

    /**
     * Map a canonical badge name to its CSS modifier suffix. Used by the
     * storefront template to emit class="course-badge course-badge--wsq"
     * and friends — the palette lives in skin/.../css/custom.css.
     */
    public function getBadgeCssClass(string $badgeName): string
    {
        $map = [
            'WSQ'                 => 'wsq',
            'CASL'                => 'casl',
            'SkillsFuture Credit' => 'sfc',
            'PSEA'                => 'psea',
            'UTAP'                => 'utap',
            'IBF'                 => 'ibf',
            'HRDF'                => 'hrdf',
            'SFEC'                => 'sfec',
            'Absentee Payroll'   => 'ap',
            'MCES'                => 'mces',
            'Free AI Subscription' => 'aitools',
        ];
        return $map[$badgeName] ?? 'default';
    }

    /**
     * Short display label for a canonical badge name. The tag rows, CSS
     * classes and checkbox gating all keep the canonical long name — only
     * the storefront pill text is abbreviated so the full badge set fits
     * on one row under the course title.
     */
    public function getBadgeDisplayLabel(string $badgeName): string
    {
        $map = [
            'SkillsFuture Credit' => 'SFC',
            // "Free AI Subscription" is short enough to show in full on the
            // pill strip, so it deliberately has no abbreviation — the pill,
            // the cover chip and the perk card all say the same thing.
        ];
        return $map[$badgeName] ?? $badgeName;
    }

    public function env(string $key, ?string $default = null): ?string
    {
        $val = getenv($key);
        if ($val !== false && $val !== '') {
            return $val;
        }
        return $default;
    }
}
