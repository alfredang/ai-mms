<?php
/**
 * Trainer WhatsApp nudges for the WhatsApp agent (non-WSQ Trainer Assignment, user rule 2026-12-17;
 * as ai-lms-tms GET /api/external/whatsapp-notifications).
 *
 * GET  /courses/api_trainer_whatsapp[?limit=20]
 *      The nudges waiting to be sent, oldest first: {success, notifications: [{id, kind
 *      ("invitation" | "reminder"), phone (digits, with country code), trainer_name, class_id,
 *      message, created_at}]}. A nudge waiting more than 72 hours is dropped, not returned.
 * POST /courses/api_trainer_whatsapp
 *      Body {"results": [{"id": 12, "status": "sent" | "failed", "error": "optional"}]}: marks them.
 * Header: X-API-Key: the trainer-reminders key (courses/general/trainer_reminders_api_key) or the
 *      schedule key (courses/general/wsq_schedule_api_key), the same keys as /courses/api_reminders.
 *
 * This site sends no WhatsApp message itself: the agent sends `message` verbatim to `phone` and
 * paces the sending. The message only points the trainer to the invitation email.
 */
class MMD_Courses_Api_Trainer_WhatsappController extends Mage_Core_Controller_Front_Action
{
    const MAX_AGE_HOURS = 72;

    public function indexAction()
    {
        $keys = array_filter(array(
            trim((string) Mage::getStoreConfig('courses/general/trainer_reminders_api_key')),
            trim((string) Mage::getStoreConfig('courses/general/wsq_schedule_api_key')),
        ));
        if (!$keys) {
            return $this->_json(503, array('success' => false, 'error' => 'api_disabled'));
        }
        $provided = trim((string) $this->getRequest()->getHeader('X-API-Key'));
        $ok = false;
        foreach ($keys as $k) {
            if ($provided !== '' && hash_equals($k, $provided)) $ok = true;
        }
        if (!$ok) {
            return $this->_json(401, array('success' => false, 'error' => 'unauthorized'));
        }

        $res   = Mage::getSingleton('core/resource');
        $write = $res->getConnection('core_write');
        $tbl   = $res->getTableName('mmd_trainer_whatsapp_notification');

        if ($this->getRequest()->isPost()) {
            $raw = (string) $this->getRequest()->getRawBody();
            $in  = strlen($raw) <= 65536 ? json_decode($raw, true) : null;
            if (!is_array($in) || !isset($in['results']) || !is_array($in['results']) || count($in['results']) > 200) {
                return $this->_json(400, array('success' => false, 'error' => 'results_array_required'));
            }
            $updated = 0;
            foreach ($in['results'] as $r) {
                $id = isset($r['id']) ? (int) $r['id'] : 0;
                $st = isset($r['status']) ? (string) $r['status'] : '';
                if ($id <= 0 || !in_array($st, array('sent', 'failed'), true)) continue;
                $updated += $write->update($tbl, array(
                    'status'  => $st,
                    'sent_at' => $st === 'sent' ? now() : null,
                    'error'   => $st === 'failed' ? mb_substr((string) (isset($r['error']) ? $r['error'] : ''), 0, 255) : null,
                ), array('id = ?' => $id, 'status = ?' => 'pending'));
            }
            return $this->_json(200, array('success' => true, 'updated' => $updated));
        }

        $write->update($tbl, array('status' => 'dropped'), array(
            'status = ?' => 'pending',
            'created_at < ?' => gmdate('Y-m-d H:i:s', time() - self::MAX_AGE_HOURS * 3600),
        ));
        $limit = max(1, min(100, (int) ($this->getRequest()->getParam('limit') ?: 20)));
        $rows = $write->fetchAll(
            "SELECT n.id, n.kind, n.phone, n.trainer_name, cr.class_id, n.message, n.created_at
               FROM `$tbl` n
               LEFT JOIN `" . $res->getTableName('course_runs') . "` cr ON cr.run_id = n.run_id
              WHERE n.status = 'pending'
              ORDER BY n.id ASC LIMIT " . $limit
        );
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['created_at'] = gmdate('c', strtotime($r['created_at'] . ' UTC'));
        }
        unset($r);
        return $this->_json(200, array('success' => true, 'notifications' => $rows));
    }

    private function _json($status, array $body)
    {
        $this->getResponse()
            ->setHttpResponseCode($status)
            ->setHeader('Content-Type', 'application/json; charset=utf-8', true)
            ->setHeader('Cache-Control', 'no-store', true)
            ->setBody(json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        return $this;
    }
}
