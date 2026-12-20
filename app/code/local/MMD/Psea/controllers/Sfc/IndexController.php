<?php
/**
 * SFC claim evidence page (/sfc-submission/, route mmd_sfc; user request 2026-12-20).
 * After submitting their SkillsFuture Credit claim on MySkillsFuture, the learner sends
 * the claim ID and a screenshot of the claim. Same flow as the PSEA page (SG only,
 * Turnstile, PDF/JPG/PNG up to 8 MB): emailed To the Finance team Cc sales@ and saved
 * in the "SFC" folder of sales@'s Google Drive. Linked from the SFC section of the WSQ
 * Funding card (Submit SFC Evidence).
 */
require_once Mage::getModuleDir('controllers', 'MMD_Psea') . DS . 'IndexController.php';

class MMD_Psea_Sfc_IndexController extends MMD_Psea_IndexController
{
    protected $_kind = 'sfc';

    protected function _extraFields(array $post)
    {
        $claimId = trim(preg_replace('/\s+/', ' ', (string) ($post['claim_id'] ?? '')));
        if ($claimId === '') {
            Mage::throwException($this->__('Please enter your SFC claim ID.'));
        }
        if (strlen($claimId) > 60 || !preg_match('/^[A-Za-z0-9][A-Za-z0-9 \/._-]*$/', $claimId)) {
            Mage::throwException($this->__('Please enter the SFC claim ID as shown on MySkillsFuture (letters and numbers).'));
        }
        return array('claim_id' => $claimId);
    }
}
