<?php
class MMD_RoleManager_Model_Observer
{
    /**
     * One store per site (franchise model) — a Store / Store View / Website
     * column on an admin grid is a constant, so it's pure noise. Strip the
     * known store-scope columns from EVERY adminhtml widget grid (stock +
     * custom) in one place instead of overriding each grid class. Fires on
     * adminhtml_block_html_before — after _prepareGrid() added the columns,
     * before the grid renders. The System > Manage Stores grid is exempt:
     * that page IS about stores.
     */
    public function removeStoreColumnsFromAdminGrids(Varien_Event_Observer $observer)
    {
        $block = $observer->getEvent()->getBlock();
        if (!$block instanceof Mage_Adminhtml_Block_Widget_Grid
            || $block instanceof Mage_Adminhtml_Block_System_Store_Grid) {
            return;
        }
        foreach (array('store_id', 'store', 'stores', 'store_code', 'store_name',
                       'store_view', 'website', 'website_id', 'visible_in') as $columnId) {
            $block->removeColumn($columnId);
        }
        // Newsletter Subscribers names its store-GROUP column 'group' — an id
        // that means Customer Group on other grids, so it can't go in the
        // global list above.
        if ($block instanceof Mage_Adminhtml_Block_Newsletter_Subscriber_Grid) {
            $block->removeColumn('group');
        }
    }

    /**
     * On admin login, load user roles into session.
     * If multiple roles, flag for role selection page.
     * If single role, apply immediately.
     */
    public function onAdminLogin(Varien_Event_Observer $observer)
    {
        try {
            $user    = $observer->getEvent()->getUser();
            $helper  = Mage::helper('mmd_rolemanager');
            $session = Mage::getSingleton('admin/session');

            $roles = $helper->getUserRolesFromDb($user->getId());
            $session->setUserRoles($roles);

            // Password assigned by an admin (bulk default / reset): the
            // predispatch gate below confines the session to the
            // change-password screen until they set their own. Covers the
            // stock /adminlogin password form; the LMS + OTP controllers set
            // the same flag on their own login paths.
            $session->setMmdForcePasswordChange((bool) $user->getMmdForcePasswordChange());

            if (count($roles) > 1) {
                // Multiple roles — need role selection page
                $session->setNeedsRoleSelect(true);
                $session->unsActiveRoleCode();
            } else {
                // Single role — apply immediately
                $session->setNeedsRoleSelect(false);
                $session->setActiveRoleCode($roles[0]);
                $helper->applyRoleAcl($user->getId(), $roles[0]);
            }
        } catch (Exception $e) {
            Mage::logException($e);
        }
    }

    /**
     * Inject our dark content stylesheet into TinyMCE's iframe so that text
     * being edited matches the dark admin theme around it. Without this,
     * Magento's WYSIWYG opens with a default white iframe (black-on-white)
     * which is jarring in the dark UI. Hook is dispatched by
     * Mage_Cms_Model_Wysiwyg_Config::getConfig() right before the JS config
     * is rendered.
     */
    public function onWysiwygConfigPrepare(Varien_Event_Observer $observer)
    {
        try {
            $config = $observer->getEvent()->getConfig();
            if (!$config) {
                return;
            }
            $cssUrl = Mage::getBaseUrl('skin') . 'adminhtml/default/default/wysiwyg-dark.css';
            $existing = (string) $config->getData('content_css');
            // content_css can take a comma-separated list — append rather than
            // overwrite so any per-store frontend stylesheet is preserved.
            $config->setData(
                'content_css',
                $existing === '' ? $cssUrl : $existing . ',' . $cssUrl
            );
            // body_class doubles as a CSS hook in case the frontend stylesheet
            // wants to know it's being rendered inside the admin editor.
            $bodyClass = trim((string) $config->getData('body_class') . ' wysiwyg-dark');
            $config->setData('body_class', $bodyClass);
        } catch (Exception $e) {
            Mage::logException($e);
        }
    }

    /**
     * Allow the public LMS-login actions (/lmslogin form + POST, plus the
     * legacy /learnerlogin alias) without an admin login — same pattern as
     * MMD_OtpLogin::allowOtpAction: the core
     * Mage_Admin_Model_Observer::actionPreDispatchAdmin forwards
     * unauthenticated admin requests to the staff login page unless the
     * request is already marked dispatched.
     */
    public function allowLearnerloginAction(Varien_Event_Observer $observer)
    {
        $request = Mage::app()->getRequest();
        if (!in_array($request->getModuleName(), array('lmslogin', 'learnerlogin'), true)) {
            return;
        }
        $action = strtolower($request->getActionName());
        if (in_array($action, array('index', 'login', 'send', 'verify', 'register', 'class'), true)) {
            $request->setDispatched(true);
        }
    }

    /**
     * Before every admin controller action:
     *   1. If the user has multiple roles and hasn't picked one yet,
     *      redirect to role selection.
     *   2. Otherwise enforce the per-role allow-list (`_roleControllerMap`)
     *      so that e.g. a Marketing-only user can't reach
     *      adminhtml/sitemap or adminhtml/customer even when the standard
     *      Magento _isAllowed() check is missing or permissive on that
     *      controller. Defense in depth.
     */
    public function onPredispatch(Varien_Event_Observer $observer)
    {
        try {
            $session = Mage::getSingleton('admin/session');
            if (!$session->isLoggedIn()) {
                return;
            }

            // (Previously: refreshed session ACL here on every request so
            // grant changes propagated without log-out. That cost ~5 DB
            // queries per admin page load — material under launch traffic.
            // Reverted: applyRoleAcl already re-loads the session ACL
            // when called from login, role-select, and View As switches,
            // which covers the realistic times grants change. Admins
            // editing rules via Role Management can simply switch role
            // and back to refresh.)

            $controller = $observer->getEvent()->getControllerAction();
            $actionName = $controller->getFullActionName();
            // Build the key from getRouteName() (always 'adminhtml'), NOT
            // getModuleName() — the latter returns the admin frontName (e.g.
            // 'tigerdragon'), so 'adminhtml_*' whitelist/map keys never matched
            // and this whole gate was silently a no-op.
            $route = $controller->getRequest()->getRouteName();
            $ctrl  = $controller->getRequest()->getControllerName();
            $key   = $route . '_' . $ctrl;
            // The participant entry handles auth/role selection before exact-run access itself.
            if (in_array($controller->getRequest()->getModuleName(), array('lmslogin','learnerlogin'), true)
                && $ctrl === 'index' && strtolower($controller->getRequest()->getActionName()) === 'class') return;

            // Pure decision (no session/HTTP) — unit-testable via evaluateAccess().
            $activeRole = Mage::helper('mmd_rolemanager')->getActiveRoleCode();
            $handoverRunId = (int) ($controller->getRequest()->getParam('run') ?: $controller->getRequest()->getParam('run_id'));
            $handoverProductId = (int)$controller->getRequest()->getParam('course_id');
            if (!$handoverRunId && $controller->getRequest()->isPost()
                && stripos((string)$controller->getRequest()->getHeader('Content-Type'),'application/json')!==false) {
                $handoverBody=json_decode((string)$controller->getRequest()->getRawBody(),true);
                if(is_array($handoverBody)){$handoverRunId=(int)($handoverBody['run_id']??0);$handoverProductId=(int)($handoverBody['course_id']??0);}
            }
            if ($handoverRunId && !Mage::helper('mmd_rolemanager/handover')->canAccessRun(
                $handoverRunId, $activeRole, $session->getUser()->getId(), $session->getUser()->getEmail(),
                $handoverProductId
            )) {
                $this->_denyAccess($controller);
                return;
            }
            // Password assigned by an admin (bulk default / reset): confine the
            // session to the change-password screen until they set their own.
            // Checked before any role logic so no role can slip past it.
            if ($session->getMmdForcePasswordChange()
                    && !in_array($key, $this->_passwordChangeAllowlist(), true)) {
                $controller->getResponse()->setRedirect(
                    Mage::helper('adminhtml')->getUrl('adminhtml/system_account/index')
                );
                $controller->setFlag('', Mage_Core_Controller_Varien_Action::FLAG_NO_DISPATCH, true);
                return;
            }

            // Franchise Admin has no TP dashboard — its home is the Franchise
            // Control Center (adminhtml/franchisereport). Redirect the bare
            // dashboard route so login / View As land on the control center.
            if ($activeRole === 'franchise_admin' && $key === 'adminhtml_dashboard') {
                $controller->getResponse()->setRedirect(
                    Mage::helper('adminhtml')->getUrl('adminhtml/franchisereport/index')
                );
                $controller->setFlag('', Mage_Core_Controller_Varien_Action::FLAG_NO_DISPATCH, true);
                return;
            }

            $result = $this->evaluateAccess(
                $key,
                $actionName,
                $activeRole,
                (array) $session->getUserRoles(),
                (bool) $session->getNeedsRoleSelect()
            );

            if ($result === self::ACCESS_ROLESELECT) {
                $controller->getResponse()->setRedirect(
                    Mage::helper('adminhtml')->getUrl('adminhtml/roleselect/index')
                );
                $controller->setFlag('', Mage_Core_Controller_Varien_Action::FLAG_NO_DISPATCH, true);
                return;
            }
            if ($result === self::ACCESS_DENY) {
                $this->_denyAccess($controller);
            }
        } catch (Exception $e) {
            Mage::logException($e);
        }
    }

    const ACCESS_ALLOW      = 'allow';
    const ACCESS_DENY       = 'deny';
    const ACCESS_ROLESELECT = 'roleselect';

    /**
     * Clear the force-password-change flag once the user actually sets a new
     * password on their own account. Fires on admin_user_save_after, which
     * Mage_Adminhtml_System_AccountController::saveAction triggers — so both
     * the LMS and staff portals are covered without touching core.
     */
    public function onAdminUserSaveAfter(Varien_Event_Observer $observer)
    {
        try {
            $user = $observer->getEvent()->getObject();
            if (!$user || !$user->getId() || !$user->getNewPassword()) {
                return; // nothing saved, or the save didn't include a password
            }
            $res = Mage::getSingleton('core/resource');
            $res->getConnection('core_write')->update(
                $res->getTableName('admin_user'),
                array('mmd_force_password_change' => 0),
                array('user_id = ?' => (int) $user->getId())
            );
            $session = Mage::getSingleton('admin/session');
            if ($session->getMmdForcePasswordChange()) {
                $session->unsMmdForcePasswordChange();
                $session->addSuccess(
                    Mage::helper('adminhtml')->__('Your password has been updated. Welcome!')
                );
            }
        } catch (Exception $e) {
            Mage::logException($e);
        }
    }

    /**
     * Pure access decision for a controller `<module>_<controller>` key given the
     * session's role context. No session/HTTP access here so it can be tested in
     * isolation. Returns one of the ACCESS_* constants.
     *
     *   1. Multi-role users who haven't chosen → ROLESELECT (except the
     *      role-select/logout actions themselves).
     *   2. Always-available controllers (login, dashboard, own profile, role
     *      switch, ajax housekeeping) → ALLOW for everyone.
     *   3. LEARNER LOCKDOWN — a learner (active role learner, OR a pure-learner
     *      account regardless of active role) gets a DEFAULT-DENY allowlist:
     *      only _learnerAllowlist() passes, everything else is denied. This
     *      closes the gap where the operator denylist (step 4) lets unmapped
     *      controllers fall through to the all=allow ACL.
     *   4. Other (operator) roles use the per-controller denylist; unmapped
     *      controllers fall through to Magento's standard ACL.
     */
    public function evaluateAccess($key, $actionName, $activeRole, array $userRoles, $needsRoleSelect)
    {
        if ($needsRoleSelect) {
            $allowedDuringSelect = array(
                'adminhtml_roleselect_index',
                'adminhtml_roleselect_choose',
                'adminhtml_index_logout',
            );
            return in_array($actionName, $allowedDuringSelect, true) ? self::ACCESS_ALLOW : self::ACCESS_ROLESELECT;
        }

        if (in_array($key, $this->_aclWhitelist(), true)) {
            return self::ACCESS_ALLOW;
        }

        $isPureLearner = count($userRoles) === 1
            && $userRoles[0] === MMD_RoleManager_Helper_Data::ROLE_LEARNER;
        if ($activeRole === MMD_RoleManager_Helper_Data::ROLE_LEARNER || $isPureLearner) {
            return in_array($key, $this->_learnerAllowlist(), true) ? self::ACCESS_ALLOW : self::ACCESS_DENY;
        }

        // Operator roles: per-role controller map ENFORCED (enabled 2026-08-12
        // on the operator's instruction — each role sees only its own pages).
        // A mapped controller requires the active role to be in its list; an
        // unmapped controller falls through to Magento's standard ACL, and an
        // empty active role (session established outside the role flow, e.g.
        // API/oauth paths) keeps the pre-enforcement behavior so in-flight
        // sessions can't be locked out mid-request. Custom MMD admin
        // controllers additionally gate themselves via Helper::isRoleAllowed().
        if ($activeRole === '' || $activeRole === null) {
            return self::ACCESS_ALLOW;
        }
        $map = $this->_roleControllerMap();
        if (isset($map[$key])) {
            return in_array($activeRole, $map[$key], true) ? self::ACCESS_ALLOW : self::ACCESS_DENY;
        }
        return self::ACCESS_ALLOW;
    }

    /** Render the standard Access Denied page and halt dispatch. */
    protected function _denyAccess($controller)
    {
        Mage::getSingleton('adminhtml/session')->addError(
            Mage::helper('adminhtml')->__('Access denied.')
        );
        $controller->getResponse()->setRedirect(
            Mage::helper('adminhtml')->getUrl('adminhtml/index/denied')
        );
        $controller->setFlag('', Mage_Core_Controller_Varien_Action::FLAG_NO_DISPATCH, true);
    }

    /**
     * The only controllers reachable while a forced password change is
     * pending: the account screen itself (form + save), logout, and the
     * ajax/notification endpoints the admin chrome calls on every page.
     */
    protected function _passwordChangeAllowlist()
    {
        return array(
            'adminhtml_system_account',
            'adminhtml_index',      // login / logout / denied
            'adminhtml_ajax',
            'adminhtml_notification',
            'adminhtml_messages',
        );
    }

    /**
     * Controllers a LEARNER may reach, on top of _aclWhitelist() (which already
     * covers dashboard, own profile, role select/switch, login, and ajax
     * housekeeping). Keep this TINY — add only genuinely learner-facing routes.
     */
    protected function _learnerAllowlist()
    {
        return array_merge($this->_aclWhitelist(), array(
            'adminhtml_selfmark', // learner attendance self check-in (confirm + submit)
            'adminhtml_calendar', // Learner Calendar — learner's own confirmed classes
            'adminhtml_browsecourses', // Browse Courses — active courses, favourites, started / attended
            // change-password is adminhtml_system_account, already in the whitelist
        ));
    }

    /**
     * Controllers that are always available regardless of active role.
     */
    protected function _aclWhitelist()
    {
        return array(
            // Admin login + standard navigation
            'adminhtml_index',
            'adminhtml_dashboard',
            // LMS login page (public form; logged-in users just get
            // redirected to the dashboard by its indexAction) + legacy alias
            'lmslogin_index',
            'learnerlogin_index',
            // Role selection / switching / management UI
            'adminhtml_roleselect',
            'adminhtml_roleswitch',
            // Own account
            'adminhtml_system_account',
            // Magento housekeeping JSON endpoints used across roles
            'adminhtml_ajax',
            'adminhtml_notification',
            'adminhtml_messages',
            // Adminhtml support paths used internally
            'adminhtml_oauth_authorize',
            'adminhtml_oauth_authorize_simple',
            'adminhtml_oauth_authorize_confirm',
        );
    }

    /**
     * Map of `<module>_<controller>` => list of role codes allowed to reach it.
     * Anything not listed here falls through to Magento's standard ACL check.
     * Custom MMD controllers (coursesave, attendance, etc.) have their own
     * Helper::isRoleAllowed gates and aren't duplicated here.
     */
    protected function _roleControllerMap()
    {
        // Heavy catalog admin (categories / products / attributes) —
        // structural, dev-side. Marketing doesn't reach these.
        $catalogAdmin = array('admin', 'developer', 'training_provider');
        // Marketing-side catalog tools (search terms, reviews, urlrewrite,
        // sitemap, tags / subjects) — exposed in the Marketing sidebar's
        // "Marketing Management" group, so Marketing must reach them too.
        $catalogMkt   = array('admin', 'developer', 'marketing', 'training_provider');
        $cmsRoles     = array('admin', 'marketing', 'training_provider');
        $promoRoles   = array('admin', 'marketing', 'training_provider');
        $salesRoles   = array('admin', 'trainer', 'training_provider');
        $reportRoles  = array('admin', 'trainer', 'training_provider');
        $sysDevRoles  = array('admin', 'developer', 'training_provider');
        $superOnly    = array('training_provider');
        $editorRoles  = array('admin', 'developer', 'marketing', 'trainer', 'training_provider', 'franchise_admin');

        return array(
            // Editor ajax (variables, widgets, image browser): staff who edit content, never learners
            'adminhtml_cms_wysiwyg_images'        => $editorRoles,
            'adminhtml_cms_wysiwyg'               => $editorRoles,
            // Mail set-up and stored credentials
            'adminhtml_maildiagnose'              => array('admin', 'training_provider'),
            // Import / export profiles read and write server files
            'adminhtml_system_convert_gui'        => $superOnly,
            'adminhtml_system_convert_profile'    => $superOnly,

            // Catalog — heavy admin
            'adminhtml_catalog_category'          => $catalogAdmin,
            'adminhtml_catalog_product'           => $catalogAdmin,
            'adminhtml_catalog_product_attribute' => $catalogAdmin,
            'adminhtml_catalog_product_set'       => $catalogAdmin,
            'adminhtml_googleshopping_items'      => $catalogAdmin,
            // Catalog — also exposed to marketing via the Marketing sidebar
            'adminhtml_catalog_product_review'    => $catalogMkt,
            'adminhtml_catalog_search'            => $catalogMkt,
            'adminhtml_urlrewrite'                => $catalogMkt,
            'adminhtml_sitemap'                   => $catalogMkt,
            'adminhtml_tag'                       => $catalogMkt,
            'adminhtml_tag_product'               => $catalogMkt,
            'adminhtml_tag_customer'              => $catalogMkt,

            // Customer
            'adminhtml_customer'                  => array('admin', 'training_provider'),
            'adminhtml_customer_group'            => array('admin', 'training_provider'),
            'adminhtml_customer_online'           => array('admin', 'training_provider'),

            // Sales
            'adminhtml_sales_order'               => $salesRoles,
            'adminhtml_sales_order_invoice'       => $salesRoles,
            'adminhtml_sales_order_shipment'      => $salesRoles,
            'adminhtml_sales_order_creditmemo'    => $salesRoles,
            'adminhtml_sales_invoice'             => $salesRoles,
            'adminhtml_sales_shipment'            => $salesRoles,
            'adminhtml_sales_creditmemo'          => $salesRoles,
            'adminhtml_sales_billing_agreement'   => array('admin', 'training_provider'),
            'adminhtml_sales_transactions'        => array('admin', 'training_provider'),
            'adminhtml_recurring_profile'         => array('admin', 'training_provider'),
            'adminhtml_promo_quote'               => $promoRoles,
            'adminhtml_promo_catalog'             => $promoRoles,

            // Promotions / CMS / Newsletter — marketing & admin
            'adminhtml_widget_instance'           => $cmsRoles,
            'adminhtml_cms_page'                  => $cmsRoles,
            'adminhtml_cms_block'                 => $cmsRoles,
            'adminhtml_newsletter_problem'        => $cmsRoles,
            'adminhtml_newsletter_queue'          => $cmsRoles,
            'adminhtml_newsletter_subscriber'     => $cmsRoles,
            'adminhtml_newsletter_template'       => $cmsRoles,

            // Reports
            'adminhtml_report'                    => $reportRoles,
            'adminhtml_report_sales'              => $reportRoles,
            'adminhtml_report_shopcart'           => $reportRoles,
            'adminhtml_report_product'            => $reportRoles,
            'adminhtml_report_customer'           => $reportRoles,
            'adminhtml_report_review'             => $reportRoles,
            'adminhtml_report_tag'                => $reportRoles,
            'adminhtml_report_search'             => $reportRoles,
            'adminhtml_report_statistics'         => $reportRoles,

            // System / dev tools
            'adminhtml_system_config'             => $sysDevRoles,
            'adminhtml_system_design'             => $sysDevRoles,
            'adminhtml_system_store'              => array('admin', 'training_provider'),
            'adminhtml_system_email_template'     => $cmsRoles,
            'adminhtml_system_currency'           => array('admin', 'training_provider'),
            'adminhtml_system_currencysymbol'     => array('admin', 'training_provider'),
            'adminhtml_system_variable'           => $cmsRoles,
            'adminhtml_system_storage_media_synchronize' => $sysDevRoles,
            'adminhtml_system_backup'             => $sysDevRoles,
            'adminhtml_cache'                     => $sysDevRoles,
            'adminhtml_index_management'          => $sysDevRoles,
            'adminhtml_log'                       => $sysDevRoles,
            'adminhtml_extensions'                => $sysDevRoles,
            'adminhtml_process'                   => $sysDevRoles,
            'adminhtml_api_user'                  => $sysDevRoles,
            'adminhtml_api_role'                  => $sysDevRoles,
            'adminhtml_api2_role'                 => $sysDevRoles,
            'adminhtml_api2_attribute'            => $sysDevRoles,

            // Franchise Control Center — Franchise Admin only (SG control site)
            'adminhtml_franchisereport'           => array('franchise_admin'),
            // Permissions — Training Provider only
            'adminhtml_permissions_role'          => $superOnly,
            'adminhtml_permissions_user'          => $superOnly,
            'adminhtml_permissions_block'         => $superOnly,
            'adminhtml_permissions_variable'      => $superOnly,
            // Orphaned resources — admin needs to clean these up too,
            // and developer's admin/system grant gives them access via
            // the standard ACL anyway.
            'adminhtml_permissions_orphanedresource' => array('training_provider', 'admin', 'developer'),

            // Custom Role Management UI — Super Admin + Admin
            'adminhtml_rolemanagement'            => array('admin', 'training_provider'),

            // Tax (GST in this LMS' Super Admin + Admin sidebars)
            'adminhtml_tax_rule'                  => array('admin', 'training_provider'),
            'adminhtml_tax_class'                 => array('admin', 'training_provider'),
            'adminhtml_tax_rate'                  => array('admin', 'training_provider'),

            // Custom MMD route: Course Schedules ("Manage Templates")
            'mmd_customoptions_options'           => array('admin', 'training_provider'),
        );
    }
}
