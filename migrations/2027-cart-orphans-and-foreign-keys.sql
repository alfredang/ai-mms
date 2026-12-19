-- 2027: remove orphaned cart rows and add the cart foreign keys (every site: SG, MY, GH)
--
-- Why (user-approved 2026-12-20): the sales_flat_quote_* child tables were
-- created without foreign keys on SG (migration 294) and MY. Magento's
-- expired-cart cron deletes only the sales_flat_quote rows, so their lines,
-- options, addresses and payments stayed behind. MySQL 5.7 resets
-- AUTO_INCREMENT to MAX(id)+1 on every restart (every deploy), so a new guest
-- cart could reuse an old cart id and inherit a stranger's course lines and
-- address. That happened on MY (fixed by hand 2026-12-19). SG had 49k orphan
-- lines and 100k orphan addresses on 2026-12-20, no collision yet.
--
-- What: delete every cart child row whose parent no longer exists, then add
-- the stock Magento foreign keys (ON DELETE CASCADE) so a deleted cart takes
-- its rows with it. Each FK is added only when that column has no FK to that
-- table yet (GH and MY already have them, so this is a no-op there apart from
-- the deletes, which find nothing).
--
-- The FKs are added with FOREIGN_KEY_CHECKS=0: that makes the ALTER in place
-- (no table copy, no zero-date strictness) and it cannot fail if a cart is
-- deleted by a cron between the cleanup and the ALTER.

SET @mmd_cart_prev_sql_mode = @@SESSION.sql_mode;
SET SESSION sql_mode = TRIM(BOTH ',' FROM REPLACE(REPLACE(CONCAT(',', @@SESSION.sql_mode, ','), ',NO_ZERO_DATE,', ','), ',NO_ZERO_IN_DATE,', ','));

-- 1. Orphan rows, children first
DELETE i FROM sales_flat_quote_item i
  LEFT JOIN sales_flat_quote q ON q.entity_id = i.quote_id
  WHERE q.entity_id IS NULL;

DELETE c FROM sales_flat_quote_item c
  LEFT JOIN sales_flat_quote_item p ON p.item_id = c.parent_item_id
  WHERE c.parent_item_id IS NOT NULL AND p.item_id IS NULL;

DELETE o FROM sales_flat_quote_item_option o
  LEFT JOIN sales_flat_quote_item i ON i.item_id = o.item_id
  WHERE i.item_id IS NULL;

DELETE a FROM sales_flat_quote_address a
  LEFT JOIN sales_flat_quote q ON q.entity_id = a.quote_id
  WHERE q.entity_id IS NULL;

DELETE p FROM sales_flat_quote_payment p
  LEFT JOIN sales_flat_quote q ON q.entity_id = p.quote_id
  WHERE q.entity_id IS NULL;

DELETE r FROM sales_flat_quote_shipping_rate r
  LEFT JOIN sales_flat_quote_address a ON a.address_id = r.address_id
  WHERE a.address_id IS NULL;

DELETE ai FROM sales_flat_quote_address_item ai
  LEFT JOIN sales_flat_quote_address a ON a.address_id = ai.quote_address_id
  WHERE a.address_id IS NULL;

DELETE ai FROM sales_flat_quote_address_item ai
  LEFT JOIN sales_flat_quote_item i ON i.item_id = ai.quote_item_id
  WHERE ai.quote_item_id IS NOT NULL AND i.item_id IS NULL;

-- 2. Foreign keys (only where that column has none to that table)
SET FOREIGN_KEY_CHECKS = 0;

SET @s := IF((SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_quote_item' AND COLUMN_NAME = 'quote_id' AND REFERENCED_TABLE_NAME = 'sales_flat_quote') = 0,
  'ALTER TABLE sales_flat_quote_item ADD CONSTRAINT FK_SALES_QUOTE_ITEM_SALES_QUOTE FOREIGN KEY (quote_id) REFERENCES sales_flat_quote (entity_id) ON DELETE CASCADE ON UPDATE CASCADE',
  'DO 0');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_quote_item' AND COLUMN_NAME = 'parent_item_id' AND REFERENCED_TABLE_NAME = 'sales_flat_quote_item') = 0,
  'ALTER TABLE sales_flat_quote_item ADD CONSTRAINT FK_SALES_FLAT_QUOTE_ITEM_PARENT_ITEM FOREIGN KEY (parent_item_id) REFERENCES sales_flat_quote_item (item_id) ON DELETE CASCADE ON UPDATE CASCADE',
  'DO 0');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_quote_item_option' AND COLUMN_NAME = 'item_id' AND REFERENCED_TABLE_NAME = 'sales_flat_quote_item') = 0,
  'ALTER TABLE sales_flat_quote_item_option ADD CONSTRAINT FK_SALES_QUOTE_ITEM_OPTION_ITEM_ID FOREIGN KEY (item_id) REFERENCES sales_flat_quote_item (item_id) ON DELETE CASCADE ON UPDATE CASCADE',
  'DO 0');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_quote_address' AND COLUMN_NAME = 'quote_id' AND REFERENCED_TABLE_NAME = 'sales_flat_quote') = 0,
  'ALTER TABLE sales_flat_quote_address ADD CONSTRAINT FK_SALES_QUOTE_ADDRESS_SALES_QUOTE FOREIGN KEY (quote_id) REFERENCES sales_flat_quote (entity_id) ON DELETE CASCADE ON UPDATE CASCADE',
  'DO 0');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_quote_payment' AND COLUMN_NAME = 'quote_id' AND REFERENCED_TABLE_NAME = 'sales_flat_quote') = 0,
  'ALTER TABLE sales_flat_quote_payment ADD CONSTRAINT FK_SALES_QUOTE_PAYMENT_SALES_QUOTE FOREIGN KEY (quote_id) REFERENCES sales_flat_quote (entity_id) ON DELETE CASCADE ON UPDATE CASCADE',
  'DO 0');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_quote_shipping_rate' AND COLUMN_NAME = 'address_id' AND REFERENCED_TABLE_NAME = 'sales_flat_quote_address') = 0,
  'ALTER TABLE sales_flat_quote_shipping_rate ADD CONSTRAINT FK_SALES_QUOTE_SHIPPING_RATE_ADDRESS FOREIGN KEY (address_id) REFERENCES sales_flat_quote_address (address_id) ON DELETE CASCADE ON UPDATE CASCADE',
  'DO 0');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_quote_address_item' AND COLUMN_NAME = 'quote_address_id' AND REFERENCED_TABLE_NAME = 'sales_flat_quote_address') = 0,
  'ALTER TABLE sales_flat_quote_address_item ADD CONSTRAINT FK_QUOTE_ADDRESS_ITEM_QUOTE_ADDRESS FOREIGN KEY (quote_address_id) REFERENCES sales_flat_quote_address (address_id) ON DELETE CASCADE ON UPDATE CASCADE',
  'DO 0');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @s := IF((SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_quote_address_item' AND COLUMN_NAME = 'quote_item_id' AND REFERENCED_TABLE_NAME = 'sales_flat_quote_item') = 0,
  'ALTER TABLE sales_flat_quote_address_item ADD CONSTRAINT FK_SALES_QUOTE_ADDRESS_ITEM_QUOTE_ITEM FOREIGN KEY (quote_item_id) REFERENCES sales_flat_quote_item (item_id) ON DELETE CASCADE ON UPDATE CASCADE',
  'DO 0');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET FOREIGN_KEY_CHECKS = 1;
SET SESSION sql_mode = @mmd_cart_prev_sql_mode;
