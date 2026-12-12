<?php
class MMD_EmailTemplates_Helper_Data extends Mage_Core_Helper_Abstract
{
    /** Valid, distinct, lower-case addresses from a CC field (commas, semicolons, spaces or new lines). */
    public function ccList($raw)
    {
        $out = array();
        foreach (preg_split('/[\s,;]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY) as $email) {
            $email = strtolower($email);
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out[$email] = $email;
            }
        }
        return array_values($out);
    }

    /** The CC field as stored: "a@x.com, b@y.com", or null when empty. Throws on an invalid address. */
    public function normalizeCc($raw)
    {
        $parts = preg_split('/[\s,;]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($parts as $email) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                Mage::throwException($this->__('CC: "%s" is not a valid email address.', $email));
            }
        }
        $list = $this->ccList($raw);
        return $list ? implode(', ', $list) : null;
    }
}
