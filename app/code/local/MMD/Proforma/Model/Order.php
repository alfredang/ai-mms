<?php
/**
 * Thin rewrite of sales/order that exposes pro-forma eligibility to the
 * New Order email template.
 *
 * The template gates the "Download Pro Forma Invoice" block with
 * {{if order.getIsSelfSponsored()}} — the email filter resolves that to this
 * method on the order object. A pro forma is only for self-sponsored
 * SkillsFuture Credit claims; employer/company-sponsored registrations are
 * company-invoiced and must not get one.
 *
 * No other active module rewrites sales/order (the legacy MMD_Checkoutoptions
 * module that used to is not declared / not active), so this rewrite is
 * conflict-free. Logic lives in MMD_Proforma_Helper_Data so the controller and
 * the order share one source of truth.
 */
class MMD_Proforma_Model_Order extends Mage_Sales_Model_Order
{
    /**
     * @return bool true when the registration is self-sponsored.
     */
    public function getIsSelfSponsored()
    {
        return Mage::helper('proforma')->isOrderSelfSponsored($this);
    }

    // Course registration email (user request 2026-12-18): see MMD_Email_Helper_Registration.

    public function getRegistrationDetailsHtml() { return $this->_registration()->detailsHtml($this); }
    public function getRegistrationFormsHtml()   { return $this->_registration()->formsHtml($this); }
    public function getRegistrationPaynowQrUrl() { return htmlspecialchars($this->_registration()->payNowQrUrl($this), ENT_QUOTES, 'UTF-8'); }
    public function getRegistrationTotalText() { return htmlspecialchars($this->_registration()->totalText($this), ENT_QUOTES, 'UTF-8'); }
    public function getIsGrantOrder()   { return $this->_registration()->scheme($this) !== ''; }
    public function getIsSwdaPersonal() { return $this->_registration()->scheme($this) === 'swda_personal'; }
    public function getIsSwdaCompany()  { return $this->_registration()->scheme($this) === 'swda_company'; }
    public function getIsIbfPersonal()  { return $this->_registration()->scheme($this) === 'ibf_personal'; }
    public function getIsIbfCompany()   { return $this->_registration()->scheme($this) === 'ibf_company'; }
    public function getShowSfec()       { return $this->_registration()->offers($this, 'company', 'SFEC'); }
    public function getShowPsea()       { return $this->_registration()->offers($this, 'personal', 'PSEA'); }
    public function getShowUtap()       { return $this->_registration()->offers($this, 'personal', 'UTAP'); }
    public function getRegistrationSfecCourseUrl() { return htmlspecialchars($this->_registration()->sfecCourseUrl($this), ENT_QUOTES, 'UTF-8'); }
    public function getIsPaymentDue()   { return $this->_registration()->isPaymentDue($this); }

    /** @return MMD_Email_Helper_Registration */
    protected function _registration() { return Mage::helper('mmd_email/registration'); }
}
