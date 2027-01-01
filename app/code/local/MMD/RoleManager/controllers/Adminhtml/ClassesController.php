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
        $this->_showClass($details);
    }

    protected function _showClass(array $details, $review = null)
    {
        $this->loadLayout();
        $this->_initLayoutMessages('adminhtml/session');
        $this->_setActiveMenu('catalog');
        $this->_title($this->__('Class Details'));
        $this->getLayout()->getBlock('head')->addCss('class-details.css');
        $block = $this->getLayout()->createBlock('mmd_rolemanager/adminhtml_classDetails')->setDetails($details);
        $block->setChild('reschedule_day', $this->getLayout()->createBlock('adminhtml/template')
            ->setTemplate('rolemanager/reschedule-day.phtml')->setDetails($details)->setDayReview($review));
        $this->getLayout()->getBlock('content')->append($block);
        $this->renderLayout();
    }

    public function rescheduleDayAction()
    {
        $this->getResponse()->setHeader('Cache-Control', 'private, no-store', true);
        $request = $this->getRequest();
        $id = (int)$request->getParam('run_id');
        $session = Mage::getSingleton('adminhtml/session');
        if (!$request->isPost() || !$this->_validateFormKey() || !$id) {
            $this->getResponse()->setHttpResponseCode(400)->setBody($this->__('Invalid request.'));
            return;
        }
        $return = array('run_id' => $id, 'bucket' => 'upcoming');
        $model = Mage::getModel('mmd_rolemanager/rescheduleDay');
        try {
            $details = Mage::getModel('mmd_rolemanager/classDetails')->loadDetails($id);
            if (!$details) Mage::throwException('Class not found.');
            $key = 'mms_day_review_'.$id;
            if ($request->getPost('step') === 'review') {
                $session->unsetData($key);
                $plan = $model->plan($details, $request->getPost());
                $review = array('plan' => $plan, 'token' => bin2hex(random_bytes(24)), 'expires' => time() + 900);
                $session->setData($key, $review);
                $this->_showClass($details, $review);
                return;
            }
            $review = $session->getData($key);
            if (!$review || $request->getPost('step') !== 'confirm' || $review['expires'] < time()
                || !is_string($request->getPost('confirmation')) || !hash_equals($review['token'], $request->getPost('confirmation'))) {
                Mage::throwException('Review the date change again before saving.');
            }
            $session->unsetData($key);
            $plan = $review['plan'];
            $warnings = $model->saveDay($plan);
            $session->addSuccess($this->__('Day %s moved to %s in MMS. The storefront date is unchanged.',
                $plan['day'], date('j M Y', strtotime($plan['to_date']))));
            foreach ($warnings as $warning) $session->addNotice($this->__($warning));
            Mage::log(sprintf('Admin %d moved run %d from %s to %s. Calendar %d, learners %d, trainers %d, warnings %d.',
                Mage::getSingleton('admin/session')->getUser()->getId(), $id, $plan['from_date'], $plan['to_date'],
                $plan['sync'], count($plan['learners']), count($plan['trainers']), count($warnings)), Zend_Log::INFO, 'class-day-changes.log', true);
        } catch (Mage_Core_Exception $e) {
            $session->addError(Mage::helper('core')->escapeHtml($e->getMessage()));
        } catch (Throwable $e) {
            Mage::logException($e);
            $session->addError($this->__('Could not verify the change. Check the current class dates before retrying.'));
        }
        $this->_redirect('*/*/view', $return);
    }

    /**
     * Manual trigger: write this class to Google Calendar now (event, Meet link,
     * learners as guests, details). The automatic write happens when a learner
     * joins or the class is edited; this is the fallback when that write failed.
     * On Singapore the class goes to the LMS Admin Calendar instead, which writes
     * Google Calendar (MMD_RoleManager_Model_LmsClassCalendar).
     */
    public function syncGoogleAction()
    {
        $runId   = (int) $this->getRequest()->getParam('run_id');
        $session = Mage::getSingleton('adminhtml/session');
        if (!$this->getRequest()->isPost() || !$this->_validateFormKey() || !$runId) {
            $session->addError($this->__('Invalid request.'));
        } else {
            $lines = Mage::getSingleton('mmd_rolemanager/cron_googleCalendarSync')->push($runId, true);
            $where = Mage::getSingleton('mmd_rolemanager/lmsClassCalendar')->isEnabled() ? 'LMS Admin Calendar: %s' : 'Google Calendar: %s';
            if (!$lines) {
                $session->addNotice($this->__('Nothing to write: the class has no registered learner yet, so it has no Google Calendar event.'));
            }
            foreach ($lines as $line) {
                if (stripos($line, 'ERROR') !== false || strpos($line, 'skipped') === 0) {
                    $session->addError($this->__($where, $line));
                } else {
                    $session->addSuccess($this->__($where, $line));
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
