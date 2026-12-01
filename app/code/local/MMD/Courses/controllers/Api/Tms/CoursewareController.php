<?php
/** Read-only class-day feed for the existing LMS courseware sender. */
class MMD_Courses_Api_Tms_CoursewareController extends Mage_Core_Controller_Front_Action
{
    public function indexAction()
    {
        if (!$this->getRequest()->isGet()) return $this->json(405, array('success'=>false, 'error'=>'GET required.'));
        $key = trim((string) Mage::getStoreConfig('mmd/tms_handover/api_key'));
        if (!Mage::getStoreConfigFlag('mmd/tms_handover/enabled') || $key === '')
            return $this->json(503, array('success'=>false, 'error'=>'MMS integration is disabled or unconfigured.'));
        if (!hash_equals($key, (string) $this->getRequest()->getHeader('X-API-Key')))
            return $this->json(401, array('success'=>false, 'error'=>'Invalid integration credential.'));
        try {
            return $this->json(200, Mage::getModel('courses/tmsCourseware')->page($this->getRequest()->getParams()));
        } catch (InvalidArgumentException $e) {
            return $this->json(422, array('success'=>false, 'error'=>$e->getMessage()));
        } catch (Exception $e) {
            Mage::logException($e);
            return $this->json(503, array('success'=>false, 'error'=>'MMS courseware feed unavailable.'));
        }
    }

    protected function json($status, array $body)
    {
        $this->getResponse()->setHttpResponseCode($status)->setHeader('Content-Type','application/json',true)
            ->setHeader('Cache-Control','no-store, private',true)->setBody(json_encode($body));
        return $this;
    }
}
