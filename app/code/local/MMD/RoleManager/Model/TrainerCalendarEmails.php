<?php

class MMD_RoleManager_Model_TrainerCalendarEmails
{
    protected function resource()
    {
        return Mage::getSingleton('core/resource');
    }

    protected function normalize($email)
    {
        $email = is_string($email) ? strtolower(trim($email)) : '';
        if (strlen($email) > 128 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Enter valid email addresses of up to 128 characters.');
        }
        return $email;
    }

    public function aliasesByTrainer()
    {
        $resource = $this->resource();
        $table = $resource->getTableName('mmd_trainer_calendar_email');
        $rows = $resource->getConnection('core_read')->fetchAll("SELECT user_id,email FROM `$table` ORDER BY email");
        $aliases = array();
        foreach ($rows as $row) {
            $aliases[$row['user_id']][] = $row['email'];
        }
        return $aliases;
    }

    public function replace($userId, $value, $original)
    {
        $emails = array();
        foreach (preg_split('/[\r\n,]+/', $value, -1, PREG_SPLIT_NO_EMPTY) as $email) {
            if (trim($email) !== '') {
                $emails[] = $this->normalize($email);
            }
        }
        $emails = array_unique($emails);
        sort($emails, SORT_STRING);

        $resource = $this->resource();
        $db = $resource->getConnection('core_write');
        $aliases = $resource->getTableName('mmd_trainer_calendar_email');
        $users = $resource->getTableName('admin/user');
        $roles = $resource->getTableName('mmd_user_role_map');
        $db->beginTransaction();
        try {
            $primary = $db->fetchOne("SELECT LOWER(TRIM(u.email)) FROM `$users` u
                JOIN `$roles` r ON r.user_id=u.user_id AND r.role_code='trainer'
                WHERE u.user_id=? FOR UPDATE", array($userId));
            if ($primary === false) {
                throw new InvalidArgumentException('Select an existing MMS trainer.');
            }
            $current = $db->fetchCol("SELECT email FROM `$aliases` WHERE user_id=? ORDER BY email", array($userId));
            if (implode("\n", $current) !== $original) {
                throw new InvalidArgumentException('Calendar email addresses have changed. Reload this page and try again.');
            }
            $emails = array_values(array_diff($emails, array($primary)));
            if ($emails) {
                $conflict = $db->select()->from(array('u' => $users), 'user_id')
                    ->join(array('r' => $roles), "r.user_id=u.user_id AND r.role_code='trainer'", array())
                    ->where('u.user_id <> ?', $userId)->where('LOWER(TRIM(u.email)) IN (?)', $emails)->limit(1);
                $otherAlias = $db->select()->from($aliases, 'user_id')
                    ->where('user_id <> ?', $userId)->where('email IN (?)', $emails)->limit(1);
                if ($db->fetchOne($conflict) || $db->fetchOne($otherAlias)) {
                    throw new InvalidArgumentException('An email address already belongs to another MMS trainer.');
                }
            }
            $db->delete($aliases, array('user_id = ?' => $userId));
            foreach ($emails as $email) {
                $db->insert($aliases, array('email' => $email, 'user_id' => $userId));
            }
            $db->commit();
        } catch (Exception $e) {
            $db->rollBack();
            throw $e;
        }
        return $emails;
    }

    /** Return each active trainer once, with the Calendar addresses that matched. */
    public function match($emails, $db = null)
    {
        if (!is_array($emails) || count($emails) > 100) {
            throw new InvalidArgumentException('Provide at most 100 trainer candidate emails.');
        }
        $requested = array_fill_keys(array_map(array($this, 'normalize'), $emails), true);
        if (!$requested) {
            return array();
        }
        $resource = $this->resource();
        $db = $db ?: $resource->getConnection('core_read');
        $users = $resource->getTableName('admin/user');
        $roles = $resource->getTableName('mmd_user_role_map');
        $aliases = $resource->getTableName('mmd_trainer_calendar_email');
        $keys = array_keys($requested);
        $markers = implode(',', array_fill(0, count($keys), '?'));
        $rows = $db->fetchAll("SELECT u.user_id,LOWER(TRIM(u.email)) AS primary_email,u.firstname,u.lastname,a.email AS alias_email
            FROM `$users` u JOIN `$roles` r ON r.user_id=u.user_id AND r.role_code='trainer'
            LEFT JOIN `$aliases` a ON a.user_id=u.user_id AND a.email IN ($markers)
            WHERE u.is_active=1 AND (a.email IS NOT NULL OR LOWER(TRIM(u.email)) IN ($markers))", array_merge($keys, $keys));
        $trainers = array();
        foreach ($rows as $row) {
            $id = (int) $row['user_id'];
            $primary = $row['primary_email'];
            if (!isset($trainers[$id])) {
                $trainers[$id] = array('user_id' => $id, 'email' => $primary,
                    'name' => trim($row['firstname'].' '.$row['lastname']),
                    'matched_emails' => isset($requested[$primary]) ? array($primary) : array());
            }
            if ($row['alias_email'] && $row['alias_email'] !== $primary) {
                $trainers[$id]['matched_emails'][] = $row['alias_email'];
            }
        }
        return array_values($trainers);
    }

    /** A verified alias must never be provisioned as a second trainer account. */
    public function resolveAlias($email, $db)
    {
        $table = $this->resource()->getTableName('mmd_trainer_calendar_email');
        $owner = (int) $db->fetchOne("SELECT user_id FROM `$table` WHERE email=?", array($email));
        if (!$owner) {
            return null;
        }
        $matches = $this->match(array($email), $db);
        if (count($matches) !== 1 || $matches[0]['user_id'] !== $owner) {
            throw new InvalidArgumentException('Calendar email does not identify one active MMS trainer.');
        }
        return $owner;
    }
}
