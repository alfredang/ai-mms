<?php
/**
 * Public certificate download — /certificate/download/index?token=<hex>
 *
 * No login required; the token (stored on the certificate row) is the
 * authentication. Regenerates the PDF on demand from the snapshotted row data
 * and streams it inline. Nothing is stored on disk.
 */
class MMD_Certificate_DownloadController extends Mage_Core_Controller_Front_Action
{
    /**
     * /certificate/download/mine?e=<enrolment_id>&k=<hmac> — the learner's own certificate, generated now.
     * The link is signed, the gate is checked again here and nothing is saved (Helper/SelfService).
     */
    public function mineAction()
    {
        $self = Mage::helper('mmd_certificate/selfService');
        $id   = (int) $this->getRequest()->getParam('e');
        $res  = Mage::getSingleton('core/resource');
        $e    = $res->getConnection('core_read')->fetchRow(
            'SELECT run_id, learner_email, learner_name FROM ' . $res->getTableName('course_run_enrolments') . ' WHERE enrolment_id = ?',
            array($id)
        );
        if (!$e || !hash_equals($self->key($id, $e['learner_email']), (string) $this->getRequest()->getParam('k'))) {
            $this->getResponse()->setHttpResponseCode(404)->setBody('Invalid certificate link.');
            return;
        }
        try {
            $h   = Mage::helper('mmd_certificate');
            $run = $h->loadRun((int) $e['run_id']);
            if (!$run || !$h->isNonWsqRun($run) || !Mage::helper('mmd_rolemanager/handover')->isActive($e['run_id'])
                || $self->state($run, $e['learner_email']) !== MMD_Certificate_Helper_SelfService::READY) {
                $this->getResponse()->setHttpResponseCode(403)->setBody('This certificate is not available yet.');
                return;
            }
            $name  = trim((string) ($e['learner_name'] ?: $e['learner_email']));
            $dates = $h->formatDates($run['course_start_date'], $run['course_end_date']);
            $pdf   = $h->renderPdf($h->buildCertHtml($name, $run['course_title'], $dates));
            $this->_sendPdf($pdf, $name, str_replace(' ', '-', $h->certificateName()));
        } catch (Exception $ex) {
            Mage::logException($ex);
            $this->getResponse()->setHttpResponseCode(500)->setBody('Unable to generate certificate.');
        }
    }

    protected function _sendPdf($pdf, $learnerName, $kind)
    {
        $name = preg_replace('/[^A-Za-z0-9_\- ]/', '', (string) $learnerName);
        $name = (trim($name) !== '' ? trim($name) : 'Certificate') . '-' . $kind . '.pdf';
        $this->getResponse()
             ->clearHeaders()
             ->setHeader('Content-Type', 'application/pdf', true)
             ->setHeader('Content-Disposition', 'inline; filename="' . $name . '"', true)
             ->setHeader('Content-Length', strlen($pdf), true)
             ->setBody($pdf);
    }

    public function indexAction()
    {
        $token = (string) $this->getRequest()->getParam('token', '');
        if (strlen($token) < 16) {
            $this->getResponse()->setHttpResponseCode(404)->setBody('Invalid certificate link.');
            return;
        }

        $res  = Mage::getSingleton('core/resource');
        $read = $res->getConnection('core_read');
        $row  = $read->fetchRow(
            "SELECT * FROM " . $res->getTableName('mmd_course_run_certificate') . " WHERE token = ? LIMIT 1",
            array($token)
        );
        if (!$row) {
            $this->getResponse()->setHttpResponseCode(404)->setBody('Certificate not found.');
            return;
        }

        try {
            /** @var MMD_Certificate_Helper_Data $h */
            $h = Mage::helper('mmd_certificate');

            // Serve the stored artifact verbatim (source of truth). Only
            // regenerate as a last resort if no blob was stored (legacy rows).
            if (isset($row['pdf_blob']) && $row['pdf_blob'] !== null && $row['pdf_blob'] !== '') {
                $pdf = $row['pdf_blob'];
            } else {
                $dates = $h->formatDates($row['start_date'], $row['end_date']);
                $pdf   = $h->renderPdf($h->buildCertHtml($row['learner_name'], $row['course_title'], $dates));
            }

            // "Certificate-of-Attendance" on Malaysia, "Certificate-of-Achievement" elsewhere (same as the email attachment).
            // Malaysia certificates issued before the attendance release (migration 1833) keep their original file name.
            $kind = str_replace(' ', '-', $h->certificateName());
            if ($kind !== 'Certificate-of-Achievement') {
                $since = $read->fetchOne("SELECT applied_at FROM schema_migrations WHERE filename = '1833-class-session-timetable.sql'");
                if (!$since || $row['created_at'] < $since) $kind = 'Certificate-of-Achievement';
            }
            $this->_sendPdf($pdf, $row['learner_name'], $kind);
        } catch (Exception $e) {
            Mage::logException($e);
            $this->getResponse()->setHttpResponseCode(500)->setBody('Unable to generate certificate.');
        }
    }
}
