<?php
/**
 * Staff teams, as the LMS's Company Setting → Teams (ai-lms-tms lib/staffTeams): the Finance team and
 * the Operations team. Who is in a team is data (core_config_data mmd_email/staff_teams/<team>, a comma
 * list, seeded by migration 2020 on SG), never code. User rule 2026-12-18: every Reschedule and Refund
 * form goes To the Finance team, Cc the Operations team, and is saved in its lead table.
 */
class MMD_Email_Helper_Teams extends Mage_Core_Helper_Abstract
{
    /** @return string[] the team's email addresses; none when the site has no such team. */
    public function emails($team)
    {
        $list = (string) Mage::getStoreConfig('mmd_email/staff_teams/' . $team);
        $out = array();
        foreach (preg_split('/[\s,;]+/', $list) as $email) {
            $email = strtolower(trim($email));
            if ($email !== '' && Zend_Validate::is($email, 'EmailAddress') && !in_array($email, $out, true)) $out[] = $email;
        }
        return $out;
    }
}
