<?php
/**
 * Browse Courses — learner role only (adminhtml/browsecourses/index).
 *
 * Every active course on this site with keyword search, the learner's own
 * starred favourites, and the courses they have started / attended. Same
 * code on SG / MY / GH; SG adds a Funded / Non-funded filter (template).
 *
 * Backend-only. The storefront never hits this controller.
 */
class MMD_RoleManager_Adminhtml_BrowsecoursesController extends Mage_Adminhtml_Controller_Action
{
    public function indexAction()
    {
        $this->loadLayout();
        $this->_title('Browse Courses');
        $block = $this->getLayout()->createBlock('core/template')
            ->setTemplate('rolemanager/browse-courses.phtml');
        $this->getLayout()->getBlock('content')->append($block);
        $this->renderLayout();
    }

    /** POST product_id, on=1|0 → star / unstar a course for the signed-in learner. */
    public function favouriteAction()
    {
        $this->getResponse()->setHeader('Content-Type', 'application/json', true);
        $out = array('ok' => false);
        $user = Mage::getSingleton('admin/session')->getUser();
        $pid = (int) $this->getRequest()->getPost('product_id');
        if (!$this->getRequest()->isPost() || !$this->_validateFormKey()) {
            $out['error'] = 'Invalid request.';
        } elseif (!$user || $pid <= 0) {
            $out['error'] = 'Missing course.';
        } else {
            try {
                $on = (int) $this->getRequest()->getPost('on') === 1;
                $out['ok'] = Mage::getModel('mmd_rolemanager/browseCourses')
                    ->setFavourite($user->getEmail(), $pid, $on);
                $out['on'] = $on;
            } catch (Exception $e) {
                Mage::logException($e);
                $out['error'] = 'Could not save the favourite.';
            }
        }
        $this->getResponse()->setBody(json_encode($out));
    }

    protected function _isAllowed()
    {
        $helper = Mage::helper('mmd_rolemanager');
        return $helper && (string) $helper->getActiveRoleCode() === 'learner';
    }
}
