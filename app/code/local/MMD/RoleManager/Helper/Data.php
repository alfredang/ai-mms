<?php
class MMD_RoleManager_Helper_Data extends Mage_Core_Helper_Abstract
{
    const ROLE_LEARNER           = 'learner';
    const ROLE_TRAINER           = 'trainer';
    const ROLE_MARKETING         = 'marketing';
    const ROLE_ADMIN             = 'admin';
    const ROLE_TRAINING_PROVIDER = 'training_provider';
    const ROLE_DEVELOPER         = 'developer';
    const ROLE_FRANCHISE_ADMIN   = 'franchise_admin';

    protected $_roleLabels = array(
        'learner'           => 'Learner',
        'trainer'           => 'Trainer',
        'developer'         => 'Developer',
        'marketing'         => 'Marketing',
        'admin'             => 'Admin',
        'training_provider' => 'Training Provider',
        'franchise_admin'   => 'Franchise Admin',
    );

    // Minimalist 24x24 stroke icons in the sidebar's icon language (currentColor,
    // stroke-width 2) — replaced the emoji set 2026-11-17. Used by the header
    // "View As" dropdown, the role-select page and the legacy role switcher.
    protected $_roleIcons = array(
        'learner'           => '<svg class="mmd-role-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 10L12 5 2 10l10 5 10-5z"/><path d="M6 12v5c0 1.66 2.69 3 6 3s6-1.34 6-3v-5"/><path d="M22 10v6"/></svg>', // graduation cap
        'trainer'           => '<svg class="mmd-role-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 3h20"/><path d="M21 3v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V3"/><path d="M7 21l5-5 5 5"/></svg>', // presentation board
        'developer'         => '<svg class="mmd-role-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>', // code brackets
        'marketing'         => '<svg class="mmd-role-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11l18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>', // megaphone
        'admin'             => '<svg class="mmd-role-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>', // settings sliders
        'training_provider' => '<svg class="mmd-role-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01M12 6h.01M16 6h.01M8 10h.01M12 10h.01M16 10h.01M8 14h.01M12 14h.01M16 14h.01"/></svg>', // building
        'franchise_admin'   => '<svg class="mmd-role-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>', // globe
    );

    protected $_roleDescriptions = array(
        'learner'           => 'Access courses and track your learning progress',
        'trainer'           => 'Manage classes and grade assessments',
        'developer'         => 'System development and technical configuration',
        'marketing'         => 'Manage campaigns, promotions, and CMS',
        'admin'             => 'Manage users, classes, and system settings',
        'training_provider' => 'Full access to this site: learners, classes, trainers and configuration',
        'franchise_admin'   => 'Franchise control center: all franchisee sites, syncs and fee collection',
    );

    protected $_rolePriority = array(
        'learner'           => 1,
        'trainer'           => 2,
        'developer'         => 3,
        'marketing'         => 4,
        'admin'             => 5,
        'training_provider' => 6,
        'franchise_admin'   => 7,
    );

    // Maps a role code to the admin_role group name (role_type='G') that
    // applyRoleAcl() should point the user's parent_id at. Group rows + their
    // admin_rule grants live in install-1.0.0.php / upgrade-1.0.0-1.1.0.php /
    // migration 031-developer-acl-group.sql. Note the asymmetry:
    // training_provider is labeled "Super Admin" everywhere in the UI and
    // gets the wildcard-grant Super Admin group, not the narrower
    // "Training Provider" group seeded in upgrade-1.0.0-1.1.0.php.
    protected $_roleAclGroup = array(
        'learner'           => 'Learner',
        'trainer'           => 'Trainer',
        'developer'         => 'Developer',
        'marketing'         => 'Marketing',
        'admin'             => 'Admin',
        'training_provider' => 'Super Admin',   // group name kept — label is "Training Provider" (2026-11)
        'franchise_admin'   => 'Franchise Admin',
    );

    public function getAllRoles()
    {
        return $this->_roleLabels;
    }

    public function getRoleLabel($code)
    {
        return isset($this->_roleLabels[$code]) ? $this->_roleLabels[$code] : $code;
    }

    public function getRoleIcon($code)
    {
        return isset($this->_roleIcons[$code]) ? $this->_roleIcons[$code] : '';
    }

    public function getRoleDescription($code)
    {
        return isset($this->_roleDescriptions[$code]) ? $this->_roleDescriptions[$code] : '';
    }

    public function getActiveRoleCode()
    {
        $session = Mage::getSingleton('admin/session');
        $code = $session->getActiveRoleCode();
        if ($code) {
            return $code;
        }
        if (!$session->isLoggedIn()) {
            return self::ROLE_ADMIN; // cron / shell context, no signed-in user
        }
        // Signed in, no role picked yet: never more than the least of the user's own roles.
        $roles = $this->getUserRoles();
        return $roles ? reset($roles) : self::ROLE_LEARNER;
    }

    /**
     * Country / website scope of the logged-in admin.
     *
     * Detection convention: if the admin's email starts with
     * "admin.<cc>@" (e.g. admin.my@example.com, admin.gh@example.com)
     * we treat <cc> as the country code. Falls back to Singapore for
     * any account that doesn't match — keeps existing real admins
     * (angch@…, alisha.go.sihua@…, etc.) on the SG default they're
     * already used to.
     *
     * Used by the Assign Trainer / Assign Learner / Enroll Learner /
     * Create New Class panels so each market's admin sees their own
     * catalog instead of the global SG-only view.
     */
    /**
     * Resolution order:
     *   1. Active branch tab (MMD_Branchscope) — only if the user has
     *      explicitly picked one (store_id 1..7). store_id 0 (All) is
     *      treated as "no override" and falls through to the email
     *      heuristic so AJAX endpoints don't end up unscoped.
     *   2. Email prefix admin.<cc>@ → country code.
     *   3. Singapore default.
     */
    public function getActiveCountryCode()
    {
        // 0. Country instances have exactly one market. MMS_COUNTRY_CODE is
        //    authoritative — the Store View bar is hidden so there is no
        //    branchscope pick, and the seed admin email doesn't carry a
        //    country prefix, so both steps 1 and 2 would silently fall
        //    through to the SG default and stamp every class as SG.
        if (getenv('MMS_MODE') === 'country') {
            $cc    = strtoupper((string) getenv('MMS_COUNTRY_CODE'));
            $valid = array('MY', 'GH', 'NG', 'BT', 'IN');
            if (in_array($cc, $valid, true)) {
                return $cc;
            }
        }

        // 1. Branchscope session pick wins ONLY if the user explicitly
        //    picked a branch (URL ?store= or stored session value). The
        //    Branchscope default of Singapore is not enough to override
        //    an admin.my@... email — only a deliberate click does that.
        try {
            if (Mage::getConfig()->getNode('global/helpers/branchscope')) {
                $bs = Mage::helper('branchscope');
                if ($bs->hasExplicitChoice()) {
                    $storeId = (int) $bs->getActiveStoreId();
                    $reverse = array(1 => 'SG', 2 => 'MY', 3 => 'GH', 4 => 'NG');
                    if ($storeId > 0 && isset($reverse[$storeId])) {
                        return $reverse[$storeId];
                    }
                }
            }
        } catch (Exception $e) {
            // Fall through to email heuristic.
        }

        // 2. Email prefix.
        $user = Mage::getSingleton('admin/session')->getUser();
        if (!$user) return 'SG';
        $email = strtolower((string) $user->getEmail());
        if (preg_match('/^admin\.([a-z]{2})@/', $email, $m)) {
            $cc = strtoupper($m[1]);
            $valid = array('SG', 'MY', 'GH', 'NG');
            if (in_array($cc, $valid, true)) return $cc;
        }

        // 3. Default.
        return 'SG';
    }

    public function getActiveWebsiteId()
    {
        $map = array('SG' => 1, 'MY' => 2, 'GH' => 3, 'NG' => 4);
        $cc  = $this->getActiveCountryCode();
        return isset($map[$cc]) ? $map[$cc] : 1;
    }

    public function getActiveCountryName()
    {
        $names = array('SG' => 'Singapore', 'MY' => 'Malaysia', 'GH' => 'Ghana', 'NG' => 'Nigeria');
        $cc    = $this->getActiveCountryCode();
        return isset($names[$cc]) ? $names[$cc] : 'Singapore';
    }

    public function getActiveCountryRunPrefix()
    {
        $prefix = array('SG' => 'SG', 'MY' => 'MY', 'GH' => 'GH', 'NG' => 'NG');
        $cc     = $this->getActiveCountryCode();
        return isset($prefix[$cc]) ? $prefix[$cc] : 'SG';
    }

    /**
     * Country prefix for a product based on its primary website.
     * Drives the Run ID prefix (SG-100000, GH-100000, NG-100000…) so a
     * class created on a country catalog displays that country on the trainer
     * card regardless of who's viewing it. Cached per request.
     */
    public function getRunIdPrefixForProduct($productId)
    {
        static $cache = array();
        $productId = (int) $productId;
        if (!$productId) return 'SG';
        if (isset($cache[$productId])) return $cache[$productId];
        try {
            $wid = (int) Mage::getSingleton('core/resource')->getConnection('core_read')->fetchOne(
                "SELECT website_id FROM catalog_product_website WHERE product_id=? ORDER BY website_id LIMIT 1",
                array($productId)
            );
            $widPrefix = $this->_getWebsiteIdToPrefixMap();
            $cache[$productId] = isset($widPrefix[$wid]) ? $widPrefix[$wid] : 'SG';
        } catch (Exception $e) {
            $cache[$productId] = 'SG';
        }
        return $cache[$productId];
    }

    /**
     * Per-country Run ID. Numbering resets per country, so the first
     * Nigeria class is NG-100000, etc. The
     * rank is computed by ordering course_runs.run_id ascending and
     * counting how many earlier runs share the same country website.
     * Built once per request and cached.
     */
    public function formatRunId($productId, $runId)
    {
        $productId = (int) $productId;
        $runId     = (int) $runId;
        $prefix    = $this->getRunIdPrefixForProduct($productId);
        $rank      = $this->_getPerCountryRunRank($runId);
        return $prefix . '-' . str_pad((string)(100000 + $rank), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Marketing newsletter API config (Anthropic + MailerLite).
     *
     * Resolution order:
     *   1. core_config_data with path 'mmd_marketing/api/<key>' — what
     *      the Credentials admin UI writes to. Takes precedence so a
     *      key entered through the UI overrides whatever is in
     *      local.xml.
     *   2. <mmd_marketing><api><key> in app/etc/local.xml — original
     *      static config, kept as a fallback so existing deployments
     *      keep working.
     *   3. Hardcoded sensible defaults (from_name / from_email / model)
     *      when neither source has a value.
     *
     * Empty values flip the marketing controller into stub mode.
     */
    public function getMarketingApiConfig()
    {
        $node = Mage::getConfig()->getNode('global/mmd_marketing/api');
        $xmlGet = function ($key) use ($node) {
            return $node && $node->$key ? trim((string) $node->$key) : '';
        };
        $cfgGet = function ($key) {
            $val = (string) Mage::getStoreConfig('mmd_marketing/api/' . $key);
            return trim($val);
        };
        $resolve = function ($key) use ($cfgGet, $xmlGet) {
            $v = $cfgGet($key);
            if ($v !== '') return $v;
            return $xmlGet($key);
        };
        return array(
            'anthropic_key'   => $resolve('anthropic_key'),
            'anthropic_model' => $resolve('anthropic_model') ?: 'claude-sonnet-4-6',
            'mailerlite_key'  => $resolve('mailerlite_key'),
            'from_name'       => $resolve('from_name')  ?: 'Tertiary Infotech Academy',
            'from_email'      => $resolve('from_email') ?: 'noreply@tertiaryinfotech.com',
        );
    }

    public function hasAnthropicKey()
    {
        $provider = Mage::getModel('mmd_rolemanager/aiProvider');
        if ($provider->isOpenAi()) return $provider->hasOpenAiAuth();
        if ($provider->hasClaudeAuth()) return true;
        $cfg = $this->getMarketingApiConfig();
        return $cfg['anthropic_key'] !== '';
    }

    public function hasMailerLiteKey()
    {
        $cfg = $this->getMarketingApiConfig();
        return $cfg['mailerlite_key'] !== '';
    }

    protected function _getWebsiteIdToPrefixMap()
    {
        return array(1 => 'SG', 2 => 'MY', 3 => 'GH', 4 => 'NG');
    }

    protected function _getPerCountryRunRank($runId)
    {
        static $rankByRunId = null;
        if ($rankByRunId === null) {
            $rankByRunId = array();
            try {
                $rows = Mage::getSingleton('core/resource')->getConnection('core_read')->fetchAll(
                    "SELECT cr.run_id, MIN(pw.website_id) AS wid
                     FROM course_runs cr
                     LEFT JOIN catalog_product_website pw ON pw.product_id = cr.product_id
                     GROUP BY cr.run_id
                     ORDER BY cr.run_id ASC"
                );
                $perCountry = array();
                foreach ($rows as $r) {
                    $wid = (int) $r['wid'];
                    if (!isset($perCountry[$wid])) $perCountry[$wid] = 0;
                    $rankByRunId[(int) $r['run_id']] = $perCountry[$wid];
                    $perCountry[$wid]++;
                }
            } catch (Exception $e) {}
        }
        return isset($rankByRunId[$runId]) ? $rankByRunId[$runId] : 0;
    }

    public function getUserRoles()
    {
        $session = Mage::getSingleton('admin/session');
        $roles = $session->getUserRoles();
        if (is_array($roles)) {
            return $roles;
        }
        if (!$session->isLoggedIn() || !$session->getUser()) {
            return array(self::ROLE_ADMIN); // cron / shell context
        }
        return $this->getUserRolesFromDb($session->getUser()->getId());
    }

    public function getUserRolesFromDb($userId)
    {
        try {
            $model = Mage::getModel('mmd_rolemanager/role_map');
            if (!$model) {
                return $this->_rolesWithoutMap($userId);
            }
            $collection = $model->getCollection()
                ->addFieldToFilter('user_id', $userId);

            $roles = array();
            foreach ($collection as $item) {
                $roles[] = $item->getRoleCode();
            }

            if (empty($roles)) {
                return $this->_rolesWithoutMap($userId);
            }

            $priorities = $this->_rolePriority;
            usort($roles, function ($a, $b) use ($priorities) {
                $pa = isset($priorities[$a]) ? $priorities[$a] : 0;
                $pb = isset($priorities[$b]) ? $priorities[$b] : 0;
                return $pa - $pb;
            });

            return $roles;
        } catch (Exception $e) {
            Mage::logException($e);
            return array(self::ROLE_LEARNER);
        }
    }

    /**
     * Roles of an account with no row in mmd_user_role_map: Admin only when it
     * was put in Magento's own Administrators group, otherwise Learner.
     */
    protected function _rolesWithoutMap($userId)
    {
        $resource = Mage::getSingleton('core/resource');
        $table    = $resource->getTableName('admin/role');
        $group    = $resource->getConnection('core_read')->fetchOne(
            "SELECT g.role_name FROM {$table} u JOIN {$table} g ON g.role_id = u.parent_id AND g.role_type = 'G'"
            . " WHERE u.role_type = 'U' AND u.user_id = ? LIMIT 1",
            array((int) $userId)
        );
        return array($group === 'Administrators' ? self::ROLE_ADMIN : self::ROLE_LEARNER);
    }

    /**
     * Per-page role gate. Returns true if the user's CURRENT active role
     * (the one selected via View As / role-select) is in the allowed list,
     * AND they're logged in. Used by custom controllers to enforce role
     * restrictions on actions that don't map to standard Magento ACL
     * resources.
     *
     * Why this exists in addition to Magento's ACL: many of our custom
     * controllers (CoursesaveController, RolemanagementController, etc.)
     * historically had `_isAllowed() { return true; }`, which let any
     * authenticated admin hit them — including the role assignment UI,
     * which would have allowed a learner-only user to assign themselves
     * Super Admin via URL-typing.
     *
     * Also blocks switched roles correctly: a user with both admin and
     * learner roles, currently switched to Learner, won't pass an
     * isRoleAllowed(['admin']) check until they switch back via View As.
     *
     * @param string|array $allowedRoles single code or list of codes
     * @return bool
     */
    public function isRoleAllowed($allowedRoles)
    {
        if (!Mage::getSingleton('admin/session')->isLoggedIn()) {
            return false;
        }
        $allowedRoles = is_array($allowedRoles) ? $allowedRoles : array($allowedRoles);
        return in_array($this->getActiveRoleCode(), $allowedRoles, true);
    }

    public function applyRoleAcl($userId, $roleCode)
    {
        $resource  = Mage::getSingleton('core/resource');
        $write     = $resource->getConnection('core_write');
        $roleTable = $resource->getTableName('admin/role');

        // Resolve the ACL group for this role; fall back to Administrators
        // so a missing group row never locks an admin out.
        $groupName   = isset($this->_roleAclGroup[$roleCode])
            ? $this->_roleAclGroup[$roleCode]
            : 'Administrators';
        $groupRoleId = $write->fetchOne(
            "SELECT role_id FROM {$roleTable} WHERE role_name = ? AND role_type = 'G'",
            $groupName
        );

        if (!$groupRoleId && $groupName !== 'Administrators') {
            $groupRoleId = $write->fetchOne(
                "SELECT role_id FROM {$roleTable} WHERE role_name = 'Administrators' AND role_type = 'G'"
            );
        }

        if (!$groupRoleId) {
            return false;
        }

        // Update the user's existing 'U' row, OR create one if missing.
        // The 'U' row is what Magento's auth checks via hasAssigned2Role() —
        // a user without it is rejected at login regardless of how many
        // mmd_user_role_map entries they have. We explicitly upsert here
        // so users created via the custom Role Management UI (which only
        // writes to mmd_user_role_map) can actually log in.
        $existing = $write->fetchOne(
            "SELECT role_id FROM {$roleTable} WHERE user_id = ? AND role_type = 'U'",
            (int) $userId
        );
        if ($existing) {
            $write->update(
                $roleTable,
                array('parent_id' => $groupRoleId),
                $write->quoteInto("user_id = ? AND role_type = 'U'", (int) $userId)
            );
        } else {
            $user = Mage::getModel('admin/user')->load((int) $userId);
            $write->insert($roleTable, array(
                'parent_id'  => $groupRoleId,
                'tree_level' => 2,
                'sort_order' => 0,
                'role_type'  => 'U',
                'user_id'    => (int) $userId,
                'role_name'  => $user->getUsername() ?: ('user_' . $userId),
            ));
        }

        // Refresh the live session ACL only in a web (admin) request. In CLI
        // — cron sweeps, bulk trainer import — there is no admin session, and
        // touching admin/session there triggers a session_start error. The DB
        // 'U' row written above is all that login/auth actually needs.
        if (PHP_SAPI !== 'cli') {
            Mage::getSingleton('admin/session')->setAcl(Mage::getResourceModel('admin/acl')->loadAcl());
        }
        return true;
    }

    // -------------------------------------------------------------------------
    // Class ID allocation
    // -------------------------------------------------------------------------

    /**
     * Uniform class_id prefix — every site (SG/MY/GH) numbers its own runs
     * C000001, C000002, … with no country prefix (2026-07 change; migration
     * 832 renumbered the historical SG/MY/GH/NG-prefixed rows).
     */
    const CLASS_ID_PREFIX = 'C';

    /**
     * A class's status, as in ai-lms-tms (user rules 2026-12-17): 'Cancelled' when the TMS
     * cancelled it, or when nobody is registered and its start date has come (void); 'Confirmed'
     * when it has a trainer and at least one learner; otherwise 'Pending' (a class stays Pending
     * until a trainer accepts). Computed, never stored.
     */
    public function classStatus($hasTrainer, $learners, $startDate, $tmsCancelled = false)
    {
        if ($tmsCancelled) return 'Cancelled';
        if ((int) $learners === 0) {
            $start = substr((string) $startDate, 0, 10);
            return ($start !== '' && $start <= Mage::getModel('core/date')->date('Y-m-d')) ? 'Cancelled' : 'Pending';
        }
        return $hasTrainer ? 'Confirmed' : 'Pending';
    }

    /**
     * Country-code prefix map: website_id → 2-letter code.
     * Must stay in sync with store setup and $_storeToCc2 in index.phtml.
     */
    public static $websiteToCountryCode = array(
        1 => 'SG', 2 => 'MY', 3 => 'GH', 4 => 'NG',
    );

    /**
     * Compute the next available class_id for a given prefix.
     *
     * Reads MAX(numeric suffix) from course_runs where class_id starts with $cc,
     * then returns $cc + zero-padded($max + 1).  The caller is responsible for
     * persisting the value; the UNIQUE KEY on course_runs.class_id is the
     * final guard against duplicates from concurrent inserts.
     *
     * @param  object $write      core_write DB connection
     * @param  string $runTable   fully-qualified table name for course_runs
     * @param  string $cc         class_id prefix (self::CLASS_ID_PREFIX)
     * @return string             e.g. 'C000042'
     */
    public static function nextClassId($write, $runTable, $cc)
    {
        $prefixLen = strlen($cc);
        $maxNo = (int) $write->fetchOne(
            "SELECT COALESCE(MAX(CAST(SUBSTRING(class_id, " . ($prefixLen + 1) . ") AS UNSIGNED)), 0)
               FROM `{$runTable}`
              WHERE class_id LIKE ?",
            array($cc . '%')
        );
        return $cc . str_pad($maxNo + 1, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Resolve the country code for a product by looking up its primary website.
     *
     * Returns the code for the lowest website_id the product belongs to,
     * defaulting to 'SG' if the product has no website assignment.
     *
     * @param  object $read      core_read DB connection
     * @param  int    $productId
     * @param  int    $websiteId optional — skip the lookup if already known
     * @return string            two-letter country code
     */
    public static function countryCodeForProduct($read, $productId, $websiteId = 0)
    {
        if (!$websiteId) {
            $websiteId = (int) $read->fetchOne(
                "SELECT website_id FROM catalog_product_website WHERE product_id = ? ORDER BY website_id LIMIT 1",
                array((int) $productId)
            );
        }
        $map = self::$websiteToCountryCode;
        return isset($map[$websiteId]) ? $map[$websiteId] : 'SG';
    }

    /**
     * Admin theme choice ('system' | 'light' | 'dark') saved on the account
     * (admin_user.extra['admin_theme']) so it follows the user to every
     * browser. '' = never chosen (the browser's own saved value applies).
     */
    public function getUserThemePref($userId)
    {
        $extra = $this->_readUserExtra($userId);
        $pref  = isset($extra['admin_theme']) ? $extra['admin_theme'] : '';
        return in_array($pref, array('system', 'light', 'dark'), true) ? $pref : '';
    }

    public function saveUserThemePref($userId, $pref)
    {
        if (!in_array($pref, array('system', 'light', 'dark'), true)) {
            return false;
        }
        $extra = $this->_readUserExtra($userId);
        $extra['admin_theme'] = $pref;
        $res = Mage::getSingleton('core/resource');
        /* created is ON UPDATE CURRENT_TIMESTAMP: keep it. */
        $res->getConnection('core_write')->update(
            $res->getTableName('admin/user'),
            array('extra' => serialize($extra), 'created' => new Zend_Db_Expr('created')),
            array('user_id = ?' => (int) $userId)
        );
        return true;
    }

    protected function _readUserExtra($userId)
    {
        $res = Mage::getSingleton('core/resource');
        $raw = $res->getConnection('core_read')->fetchOne(
            'SELECT extra FROM ' . $res->getTableName('admin/user') . ' WHERE user_id = ?',
            array((int) $userId)
        );
        if (!$raw) {
            return array();
        }
        try {
            $extra = Mage::helper('core/unserializeArray')->unserialize($raw);
        } catch (Exception $e) {
            $extra = array();
        }
        return is_array($extra) ? $extra : array();
    }
}
