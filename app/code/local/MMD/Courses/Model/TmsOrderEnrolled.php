<?php
/**
 * A funded (TGS-) order becomes "Enrolled" when ai-lms-tms says so (user rule 2026-12-17: "when you
 * got a successful enrollment from ai-lms-tms and add to the TMS admin calendar, then send the
 * trigger back to update the order status to enrolled").
 *
 * The TMS calls POST /courses/api_tms_order_enrolled once the learner of an order item is enrolled
 * on TPGateway and is on the class of the TMS Admin Calendar. Each reported item is recorded in
 * mmd_tms_order_enrolment; when every live TGS- item of the order has been reported, the order's
 * status is set to "enrolled" (its state is left as it was) with a comment in its history.
 * Not reported (yet): the order keeps its Pending / Processing status. A complete, cancelled,
 * closed or held order is never changed.
 */
class MMD_Courses_Model_TmsOrderEnrolled
{
    const STATUS = 'enrolled';
    const LOG    = 'tms-order-enrolled.log';

    /** Order states the status may be set in (funded orders sit in "new"). */
    protected $_openStates = array(Mage_Sales_Model_Order::STATE_NEW, Mage_Sales_Model_Order::STATE_PROCESSING);

    /**
     * @param array $orders  [{orderNumber, orderItemIds: int[], courseRunId?}]
     * @return array         one result per order: {orderNumber, result, detail, reported, items}
     *                       result: enrolled | already_enrolled | waiting | unchanged | not_found | invalid
     */
    public function apply(array $orders, $dryRun)
    {
        $out = array();
        foreach ($orders as $o) {
            $out[] = $this->_applyOne(is_array($o) ? $o : array(), $dryRun);
        }
        return $out;
    }

    protected function _applyOne(array $o, $dryRun)
    {
        $number = trim((string) (isset($o['orderNumber']) ? $o['orderNumber'] : ''));
        $itemIds = array();
        foreach ((isset($o['orderItemIds']) && is_array($o['orderItemIds']) ? $o['orderItemIds'] : array()) as $id) {
            if (ctype_digit((string) $id) && (int) $id > 0) {
                $itemIds[(int) $id] = true;
            }
        }
        $runId = substr(trim((string) (isset($o['courseRunId']) ? $o['courseRunId'] : '')), 0, 64);
        $res = array('orderNumber' => $number, 'result' => 'invalid', 'detail' => '', 'reported' => 0, 'items' => 0);
        if ($number === '' || !$itemIds) {
            $res['detail'] = 'orderNumber and orderItemIds are required';
            return $res;
        }

        $order = Mage::getModel('sales/order')->loadByIncrementId($number);
        if (!$order->getId()) {
            $res['result'] = 'not_found';
            $res['detail'] = 'No order with this number on this site';
            return $res;
        }

        $resource = Mage::getSingleton('core/resource');
        $read  = $resource->getConnection('core_read');
        $write = $resource->getConnection('core_write');
        $table = $resource->getTableName('mmd_tms_order_enrolment');

        // The order's live funded items: the ones the TMS handles.
        $live = array_map('intval', $read->fetchCol(
            'SELECT item_id FROM ' . $resource->getTableName('sales/order_item')
            . " WHERE order_id = ? AND parent_item_id IS NULL AND sku LIKE 'TGS-%' AND qty_ordered > qty_canceled",
            array((int) $order->getId())
        ));
        $reportedNow = array_values(array_intersect(array_keys($itemIds), $live));
        if (!$reportedNow) {
            $res['detail'] = 'None of these items is a live TGS- item of the order';
            return $res;
        }
        $known = $live ? array_map('intval', $read->fetchCol(
            'SELECT order_item_id FROM ' . $table . ' WHERE order_item_id IN (' . implode(',', $live) . ')'
        )) : array();
        $reported = array_unique(array_merge($known, $reportedNow));
        $res['reported'] = count(array_intersect($reported, $live));
        $res['items'] = count($live);

        if (!$dryRun) {
            $now = Varien_Date::now();
            foreach ($reportedNow as $itemId) {
                $write->insertOnDuplicate($table, array(
                    'order_item_id' => $itemId, 'order_id' => (int) $order->getId(), 'increment_id' => $number,
                    'course_run_id' => $runId !== '' ? $runId : null, 'reported_at' => $now,
                ), array('course_run_id', 'reported_at'));
            }
        }

        if ($order->getStatus() === self::STATUS) {
            $res['result'] = 'already_enrolled';
            return $res;
        }
        if ($res['reported'] < $res['items']) {
            $res['result'] = 'waiting';
            $res['detail'] = sprintf('%d of %d funded items enrolled: the order keeps its status (%s)', $res['reported'], $res['items'], $order->getStatus());
            return $res;
        }
        if (!in_array($order->getState(), $this->_openStates, true)) {
            $res['result'] = 'unchanged';
            $res['detail'] = sprintf('The order is %s: its status is not changed', $order->getState());
            return $res;
        }

        $res['result'] = 'enrolled';
        if ($dryRun) {
            $res['detail'] = 'Would set the order status to Enrolled';
            return $res;
        }
        $was = $order->getStatus();
        $order->addStatusHistoryComment(
            'Enrolled in the TMS (ai-lms-tms): enrolled on TPGateway and on the class of the TMS Admin Calendar'
            . ($runId !== '' ? ' (course run ' . $runId . ')' : '') . '.',
            self::STATUS
        )->setIsCustomerNotified(false);
        $order->save();
        Mage::log(sprintf('order %s: %s -> %s (course run %s)', $number, $was, self::STATUS, $runId !== '' ? $runId : '-'), Zend_Log::INFO, self::LOG, true);
        return $res;
    }
}
