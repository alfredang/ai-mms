<?php
class MMD_Courses_Api_Tms_Registration_FeedController extends Mage_Core_Controller_Front_Action
{
    public function indexAction()
    { return $this->read('sales'); }
    public function catalogueAction()
    { return $this->read('catalogue'); }
    public function rosterAction()
    { return $this->read('roster'); }
    private function read($mode)
    {
        if (!$this->getRequest()->isPost()) return $this->json(405,array('error'=>'POST_required'));
        try {
            $service=Mage::getModel('courses/tmsRegistrationFeed');$service->assertEnabled();
            $key=(string)Mage::getStoreConfig('mmd/tms_registration/feed_api_key',0);
            if ($key==='' || !hash_equals($key,(string)$this->getRequest()->getHeader('X-API-Key'))) return $this->json(401,array('error'=>'invalid_feed_credential'));
            $raw=$this->getRequest()->getRawBody();if (strlen($raw)>131072) return $this->json(413,array('error'=>'request_too_large'));
            $input=json_decode($raw,true,32,JSON_THROW_ON_ERROR);if (!is_array($input)) return $this->json(400,array('error'=>'invalid_JSON_object'));
            return $this->json(200,$mode==='catalogue'?$service->catalogue($input):($mode==='roster'?$service->nativeRoster($input):$service->page($input)));
        } catch (JsonException $error) { return $this->json(400,array('error'=>'invalid_JSON_object')); }
        catch (MMD_Courses_Model_TmsRegistrationException $error) { return $this->json($error->getCode(),array('error'=>$error->getMessage())); }
        catch (Throwable $error) { return $this->json(503,array('error'=>'registration_feed_unavailable')); }
    }
    private function json($status,array $data)
    {
        $this->getResponse()->setHttpResponseCode($status)->setHeader('Content-Type','application/json',true)
            ->setHeader('Cache-Control','no-store',true)->setBody(json_encode($data));return $this;
    }
}
