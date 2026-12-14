-- Derived Singapore Calendar catch-up dates. Original orders remain authoritative.
CREATE TABLE IF NOT EXISTS mmd_tms_calendar_booking_date (
    scope CHAR(64) CHARACTER SET ascii NOT NULL,
    item_id BIGINT UNSIGNED NOT NULL,
    class_start_date DATE NULL,
    source_modified_at DATETIME NOT NULL,
    PRIMARY KEY (scope, item_id),
    KEY idx_calendar_booking_start (scope, class_start_date, item_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS mmd_tms_calendar_booking_index_progress (
    scope CHAR(64) CHARACTER SET ascii NOT NULL,
    backfill_after_item_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    backfill_through_item_id BIGINT UNSIGNED NOT NULL,
    changes_after_at DATETIME NOT NULL,
    changes_after_item_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    ready TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (scope)
) ENGINE=InnoDB;

-- The sales order already has IDX_UPDATED_AT. Add timestamp access for the two
-- other sources where the installation does not already have a suitable index.
-- Older MMS databases use an all-zero TIMESTAMP default on order items. MySQL
-- revalidates that default even for an index-only ALTER.
SET @mmd_calendar_previous_sql_mode = @@SESSION.sql_mode;
SET SESSION sql_mode = TRIM(BOTH ',' FROM REPLACE(CONCAT(',', @@SESSION.sql_mode, ','), ',NO_ZERO_DATE,', ','));
SET @mmd_calendar_index_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE()
        AND table_name='sales_flat_order_item' AND seq_in_index=1 AND column_name='updated_at'),
    'DO 0',
    'ALTER TABLE sales_flat_order_item ADD KEY idx_calendar_item_updated_at (updated_at), ALGORITHM=INPLACE, LOCK=NONE'
);
PREPARE mmd_calendar_index_stmt FROM @mmd_calendar_index_sql;
EXECUTE mmd_calendar_index_stmt;
DEALLOCATE PREPARE mmd_calendar_index_stmt;
SET SESSION sql_mode = @mmd_calendar_previous_sql_mode;

SET @mmd_calendar_index_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE()
        AND table_name='mmd_tms_registration_assignment')
    AND NOT EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE()
        AND table_name='mmd_tms_registration_assignment' AND seq_in_index=1 AND column_name='updated_at'),
    'ALTER TABLE mmd_tms_registration_assignment ADD KEY idx_calendar_assignment_updated_at (updated_at), ALGORITHM=INPLACE, LOCK=NONE',
    'DO 0'
);
PREPARE mmd_calendar_index_stmt FROM @mmd_calendar_index_sql;
EXECUTE mmd_calendar_index_stmt;
DEALLOCATE PREPARE mmd_calendar_index_stmt;
