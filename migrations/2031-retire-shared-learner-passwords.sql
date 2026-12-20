-- No learner shares a password (user rule 2026-12-20: "do not have shared passwords for all
-- the learners"). Supersedes the unpushed draft 1857 (security assessment 2026-10-25, SEC-004).
--
-- Magento hashes are salted, so two accounts only carry the same hash when one default was
-- copied to both (legacy bulk imports; a new learner admin account copies its customer's hash).
-- SG 2026-12-20: 9,017 admin_user rows (9,016 learners + 1 trainer, none ever signed in with it)
-- and 7,895 customer accounts share one hash each, so every one opened with one guessable password.
--
-- Every hash held by 2+ accounts is replaced by a unique value no password can match
-- ('!locked:<random>'). Learners sign in with an emailed code (/lmslogin, the mobile apps) or
-- reset with "Forgot password". Staff roles (developer, marketing, admin, training_provider,
-- franchise_admin) are never touched: their sign-in must not break. Runs on every site; a site
-- with no shared hash changes nothing. Reversible: originals are kept in mmd_sec_pw_backup_20261025.

CREATE TABLE IF NOT EXISTS `mmd_sec_pw_backup_20261025` (
    `kind`  VARCHAR(8)   NOT NULL,
    `id`    INT UNSIGNED NOT NULL,
    `value` VARCHAR(255) NOT NULL,
    PRIMARY KEY (`kind`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- Admin accounts in a shared group that hold no staff role.
DROP TEMPORARY TABLE IF EXISTS `tmp_shared_pw_admin`;
CREATE TEMPORARY TABLE `tmp_shared_pw_admin` (`user_id` INT UNSIGNED NOT NULL PRIMARY KEY) ENGINE=InnoDB;

INSERT IGNORE INTO `tmp_shared_pw_admin` (`user_id`)
SELECT u.`user_id`
  FROM `admin_user` u
  JOIN (SELECT `password` FROM `admin_user` GROUP BY `password` HAVING COUNT(*) >= 2) s
    ON s.`password` = u.`password`
 WHERE NOT EXISTS (
        SELECT 1 FROM `mmd_user_role_map` m
         WHERE m.`user_id` = u.`user_id`
           AND m.`role_code` IN ('developer', 'marketing', 'admin', 'training_provider', 'franchise_admin'));

INSERT IGNORE INTO `mmd_sec_pw_backup_20261025` (`kind`, `id`, `value`)
SELECT 'admin', u.`user_id`, u.`password`
  FROM `admin_user` u JOIN `tmp_shared_pw_admin` t ON t.`user_id` = u.`user_id`;

UPDATE `admin_user` u JOIN `tmp_shared_pw_admin` t ON t.`user_id` = u.`user_id`
   SET u.`password` = CONCAT('!locked:', SHA2(CONCAT(UUID(), u.`user_id`, RAND()), 256));

DROP TEMPORARY TABLE IF EXISTS `tmp_shared_pw_admin`;

-- Customer (storefront learner) accounts in a shared group.
SET @pw_attr := (
    SELECT a.`attribute_id` FROM `eav_attribute` a
      JOIN `eav_entity_type` t ON t.`entity_type_id` = a.`entity_type_id`
     WHERE t.`entity_type_code` = 'customer' AND a.`attribute_code` = 'password_hash'
);

DROP TEMPORARY TABLE IF EXISTS `tmp_shared_pw_customer`;
CREATE TEMPORARY TABLE `tmp_shared_pw_customer` (`value_id` INT UNSIGNED NOT NULL PRIMARY KEY) ENGINE=InnoDB;

INSERT IGNORE INTO `tmp_shared_pw_customer` (`value_id`)
SELECT v.`value_id`
  FROM `customer_entity_varchar` v
  JOIN (SELECT `value` FROM `customer_entity_varchar`
         WHERE `attribute_id` = @pw_attr
         GROUP BY `value` HAVING COUNT(*) >= 2) s
    ON s.`value` = v.`value`
 WHERE v.`attribute_id` = @pw_attr;

INSERT IGNORE INTO `mmd_sec_pw_backup_20261025` (`kind`, `id`, `value`)
SELECT 'customer', v.`entity_id`, v.`value`
  FROM `customer_entity_varchar` v JOIN `tmp_shared_pw_customer` t ON t.`value_id` = v.`value_id`;

UPDATE `customer_entity_varchar` v JOIN `tmp_shared_pw_customer` t ON t.`value_id` = v.`value_id`
   SET v.`value` = CONCAT('!locked:', SHA2(CONCAT(UUID(), v.`entity_id`, RAND()), 256));

DROP TEMPORARY TABLE IF EXISTS `tmp_shared_pw_customer`;
