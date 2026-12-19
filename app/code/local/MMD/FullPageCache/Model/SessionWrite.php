<?php
/**
 * Save the visitor's session before the response leaves (live fault 2026-12-20).
 *
 * Sessions are kept in the database (session_save = db), which has no lock, and PHP writes a
 * session only at the very end of the request, after Apache has already passed the response on.
 * A browser that follows a redirect at once (Add to Cart -> /checkout/cart/) therefore read the
 * session before the add had saved the cart's quote id, and then wrote that old copy back: the
 * cart came up empty for every real-browser add on SG (3 of 3; fine when the redirect was held
 * until the add finished).
 *
 * Writing the session here, for redirects and POSTs only, makes the next request see it. Nothing
 * may change the session after controller_front_send_response_before in such a request: such a
 * change would not be saved (shutdown functions that need the session close it themselves, e.g.
 * MMD_Courses_Model_LmsOrderPush::flushQueue).
 */
class MMD_FullPageCache_Model_SessionWrite
{
    public function beforeResponse(Varien_Event_Observer $observer)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $front = $observer->getEvent()->getFront();
        $response = $front ? $front->getResponse() : Mage::app()->getResponse();
        if (!$response->isRedirect() && !Mage::app()->getRequest()->isPost()) {
            return;
        }
        session_write_close();
    }
}
