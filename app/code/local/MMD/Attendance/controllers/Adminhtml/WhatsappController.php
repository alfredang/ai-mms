<?php
/**
 * Class WhatsApp group — save / remove the invite link, called from the class page
 * (template attendance/whatsapp-group.phtml). Reading is server-rendered there.
 *
 * A form POST that carries form_key, so the stock admin form-key check applies.
 */
class MMD_Attendance_Adminhtml_WhatsappController extends Mage_Adminhtml_Controller_Action
{
    protected function _isAllowed()
    {
        return Mage::helper('mmd_attendance')->isAllowed();
    }

    /** POST run_id, link ('' removes it). */
    public function saveAction()
    {
        try {
            if (!$this->getRequest()->isPost()) throw new Exception('POST required');
            $helper = Mage::helper('mmd_attendance/whatsapp');
            $runId  = (int) $this->getRequest()->getPost('run_id');
            if ($runId <= 0 || !$helper->canEdit($runId)) {
                throw new Exception('You cannot change the WhatsApp group of this class.');
            }
            $link = $helper->setLink($runId, (string) $this->getRequest()->getPost('link'));
            $this->_json(array('success' => true, 'link' => $link !== '' ? $link : null));
        } catch (Exception $e) {
            $this->_json(array('success' => false, 'message' => $e->getMessage()));
        }
    }

    protected function _json(array $data)
    {
        $this->getResponse()
             ->setHeader('Content-Type', 'application/json', true)
             ->setBody(json_encode($data));
    }
}
