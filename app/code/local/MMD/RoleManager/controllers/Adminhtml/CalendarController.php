<?php
/**
 * Class calendar — month / day / year views over course_runs.
 *
 * Three audiences, one route (adminhtml/calendar/index):
 *   - Trainer role: "Trainer Calendar" — the signed-in trainer's own
 *     CONFIRMED classes.
 *   - Learner role: "Learner Calendar" — the CONFIRMED classes the signed-in
 *     learner is enrolled in (course_run_enrolments.learner_email match).
 *   - Admin / Super Admin / Training Provider: "Admin Calendar" — every
 *     class, CONFIRMED, PENDING and CANCELLED, with the roster.
 *
 * Status (same rule as MMD_RoleManager_Model_ClassDetails): Cancelled = its
 * TMS handover link is inactive; Confirmed = a trainer is assigned;
 * Pending = no trainer yet. C-prefix course codes only (TGS-/M- runs never
 * belong in this portal's class calendar).
 *
 * Backend-only. The storefront never hits this controller.
 */
class MMD_RoleManager_Adminhtml_CalendarController extends Mage_Adminhtml_Controller_Action
{
    /** trainer | learner | admin, from the active role. */
    protected function _mode()
    {
        $role = (string) Mage::helper('mmd_rolemanager')->getActiveRoleCode();
        if ($role === 'trainer') return 'trainer';
        if ($role === 'learner') return 'learner';
        return 'admin';
    }

    public function indexAction()
    {
        $mode = $this->_mode();

        $this->loadLayout();
        $this->_setActiveMenu('catalog');
        $titles = array('admin' => 'Admin Calendar', 'trainer' => 'Trainer Calendar', 'learner' => 'Learner Calendar');
        $this->_title($titles[$mode]);

        $block = $this->getLayout()->createBlock('core/template')
            ->setTemplate('rolemanager/calendar.phtml')
            ->setData('mode', $mode);
        $this->getLayout()->getBlock('content')->append($block);
        $this->renderLayout();
    }

    /**
     * JSON for the calendar grid: ?start=YYYY-MM-DD&end=YYYY-MM-DD (inclusive),
     * at most ~14 months. See MMD_RoleManager_Model_ClassCalendar.
     */
    public function eventsAction()
    {
        $start = (string) $this->getRequest()->getParam('start');
        $end   = (string) $this->getRequest()->getParam('end');
        $ok = function ($d) {
            $p = explode('-', $d);
            return count($p) === 3 && checkdate((int) $p[1], (int) $p[2], (int) $p[0]);
        };
        $this->getResponse()->setHeader('Content-Type', 'application/json', true);
        if (!$ok($start) || !$ok($end) || $end < $start || strtotime($end) - strtotime($start) > 430 * 86400) {
            $this->getResponse()->setHttpResponseCode(400)->setBody(json_encode(array('error' => 'Invalid date range.')));
            return;
        }
        $data = Mage::getModel('mmd_rolemanager/classCalendar')->build(
            $this->_mode(), $start, $end, Mage::getSingleton('admin/session')->getUser()
        );
        $this->getResponse()->setBody(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * ACL: trainers and learners see their own calendar; admin-level roles
     * see every trainer's classes.
     */
    protected function _isAllowed()
    {
        $helper = Mage::helper('mmd_rolemanager');
        if (!$helper) return false;
        $role = (string) $helper->getActiveRoleCode();
        return in_array($role, array('trainer', 'learner', 'admin', 'super_admin', 'training_provider'), true);
    }
}
