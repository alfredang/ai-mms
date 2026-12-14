<?php
/**
 * Admin "Classes" grid — a first-class view over course_runs. Lists every
 * class (course + date + time) with roster count, trainer, store badge,
 * and a deep-link to the existing dashboard assignlearner panel where
 * roster CRUD already lives.
 *
 * Backend-only. The storefront never hits this controller.
 *
 * Lives at adminhtml/classes/index → /tigerdragon/adminhtml/classes/index.
 * Bucket URLs: adminhtml/classes/index/bucket/all|ongoing|upcoming|completed
 *
 * Note: routed as "classes" (plural) — `class` would clash with PHP's
 * reserved keyword when Magento's router constructs the controller class
 * name dynamically. Plural form also matches Magento's own grid URL
 * convention (sales/order, customer/group, ...).
 */
class MMD_RoleManager_Adminhtml_ClassesController extends Mage_Adminhtml_Controller_Action
{
    public function viewAction()
    {
        $this->getResponse()->setHeader('Cache-Control', 'private, no-store', true);
        $runId = (string) $this->getRequest()->getParam('run_id', '');
        $details = preg_match('/^[1-9][0-9]*$/D', $runId)
            ? Mage::getModel('mmd_rolemanager/classDetails')->loadDetails((int) $runId) : null;
        if (!$details) {
            $this->getResponse()->setHttpResponseCode(404)->setBody($this->__('Class not found.'));
            return;
        }
        $this->loadLayout();
        $this->_initLayoutMessages('adminhtml/session');
        $this->_setActiveMenu('catalog');
        $this->_title($this->__('Class Details'));
        $this->getLayout()->getBlock('head')->addCss('class-details.css');
        $block = $this->getLayout()->createBlock('mmd_rolemanager/adminhtml_classDetails')->setDetails($details);
        $this->getLayout()->getBlock('content')->append($block);
        $this->renderLayout();
    }

    /**
     * Manual trigger: write this class to Google Calendar now (event, Meet link,
     * learners as guests, details). The automatic write happens when a learner
     * joins or the class is edited; this is the fallback when that write failed.
     */
    public function syncGoogleAction()
    {
        $runId   = (int) $this->getRequest()->getParam('run_id');
        $session = Mage::getSingleton('adminhtml/session');
        if (!$this->getRequest()->isPost() || !$this->_validateFormKey() || !$runId) {
            $session->addError($this->__('Invalid request.'));
        } else {
            $lines = Mage::getSingleton('mmd_rolemanager/cron_googleCalendarSync')->push($runId, true);
            if (!$lines) {
                $session->addNotice($this->__('Nothing to write: the class has no registered learner yet, so it has no Google Calendar event.'));
            }
            foreach ($lines as $line) {
                if (stripos($line, 'ERROR') !== false || strpos($line, 'skipped') === 0) {
                    $session->addError($this->__('Google Calendar: %s', $line));
                } else {
                    $session->addSuccess($this->__('Google Calendar: %s', $line));
                }
            }
        }
        $this->_redirect('*/*/view', array('run_id' => $runId));
    }

    public function indexAction()
    {
        $bucket = (string) $this->getRequest()->getParam('bucket', 'all');
        if (!in_array($bucket, array('all', 'ongoing', 'upcoming', 'completed'), true)) {
            $bucket = 'all';
        }

        $titles = array(
            'all'       => 'All Classes',
            'ongoing'   => 'Ongoing Classes',
            'upcoming'  => 'Upcoming Classes',
            'completed' => 'Completed Classes',
        );

        $this->loadLayout();
        $this->_setActiveMenu('catalog');
        $this->_title($titles[$bucket]);

        $block = $this->getLayout()->createBlock('core/template')
            ->setTemplate('rolemanager/classes.phtml')
            ->setData('bucket', $bucket);
        $this->getLayout()->getBlock('content')->append($block);
        $this->renderLayout();
    }

    /**
     * ACL: gate to Admin + Super Admin only. Trainer/Marketing/Learner
     * cannot view the full class list — they have their own scoped views
     * (e.g. trainer dashboard "My Assigned Classes").
     */
    protected function _isAllowed()
    {
        $helper = Mage::helper('mmd_rolemanager');
        if (!$helper) return false;
        $role = (string) $helper->getActiveRoleCode();
        return in_array($role, array('admin', 'super_admin', 'training_provider'), true);
    }
}
