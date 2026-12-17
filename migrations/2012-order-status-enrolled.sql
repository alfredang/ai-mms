-- Order status "Enrolled" (user rule 2026-12-17): a funded (TGS-) order is set to Enrolled when
-- ai-lms-tms reports that the learner is enrolled on TPGateway and on the class of the TMS Admin
-- Calendar (POST /courses/api_tms_order_enrolled). Until then the order keeps Pending / Processing.
-- Only the status changes; the order's state stays as it was, so it is mapped to both states
-- funded orders sit in. Plus the per-item record of what the TMS reported.
-- Schema and one status label only, no site content: safe on every site (SG / MY / GH).
INSERT IGNORE INTO sales_order_status (status, label) VALUES ('enrolled', 'Enrolled');
INSERT IGNORE INTO sales_order_status_state (status, state, is_default) VALUES
    ('enrolled', 'new', 0),
    ('enrolled', 'processing', 0);

CREATE TABLE IF NOT EXISTS mmd_tms_order_enrolment (
    order_item_id INT UNSIGNED NOT NULL,
    order_id      INT UNSIGNED NOT NULL,
    increment_id  VARCHAR(50)  NOT NULL,
    course_run_id VARCHAR(64)  NULL,
    reported_at   DATETIME     NOT NULL,
    PRIMARY KEY (order_item_id),
    KEY idx_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
