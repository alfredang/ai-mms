<?php
/**
 * Public (no-login) calendar subscription feed for the Admin / Trainer /
 * Learner Calendar: the "Add to Google Calendar" / "Apple or Outlook" /
 * "Copy ICS link" buttons on adminhtml/calendar.
 *
 * URL: /classcal/calendar/ics/u/<admin user id>/m/<admin|trainer|learner>/k/<signature>
 * The signature (MMD_RoleManager_Model_ClassCalendar::feedSig) is the
 * authentication: calendar apps fetch the feed without a session. The feed is
 * read-only and one way (this site -> the person's calendar app); nothing is
 * read back. It carries class facts only, never the roster.
 */
class MMD_RoleManager_CalendarController extends Mage_Core_Controller_Front_Action
{
    public function icsAction()
    {
        $uid  = (int) $this->getRequest()->getParam('u');
        $mode = (string) $this->getRequest()->getParam('m');
        $sig  = (string) $this->getRequest()->getParam('k');
        /** @var MMD_RoleManager_Model_ClassCalendar $cal */
        $cal  = Mage::getModel('mmd_rolemanager/classCalendar');

        $user = null;
        if ($uid > 0 && in_array($mode, array('admin', 'trainer', 'learner'), true)
            && hash_equals($cal->feedSig($uid, $mode), $sig)) {
            $user = Mage::getModel('admin/user')->load($uid);
            if (!$user->getId() || !$cal->feedAllowed($user, $mode)) $user = null;
        }
        if (!$user) {
            $this->getResponse()->setHttpResponseCode(404)
                ->setHeader('Content-Type', 'text/plain; charset=utf-8', true)
                ->setBody('Calendar feed not found.');
            return;
        }
        $this->getResponse()
            ->setHeader('Content-Type', 'text/calendar; charset=utf-8', true)
            ->setHeader('Content-Disposition', 'inline; filename="classes.ics"', true)
            ->setHeader('Cache-Control', 'private, max-age=900', true)
            ->setBody($cal->ics($mode, $user));
    }
}
