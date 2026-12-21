-- Agentic Workflows → <workflow> → Execution tab (user request 2026-12-22): one row per run of a
-- workflow, with its steps, written by MMD_WorkflowGuides_Model_Execution::log() while the workflow
-- runs. Rows older than 90 days are removed by the job mmd_workflowguides_execution_check.
-- Schema only, no content: safe on every site (SG, MY, GH).
--
-- status: success (Completed), waiting (Processing), error (Failed). Times are UTC.
-- ref_key: what the run is about (order:…, inv:…, lead:…); a later step of the same run updates its
-- row. NULL = a run with no later step (many NULLs are allowed by the unique key).

CREATE TABLE IF NOT EXISTS `mmd_workflow_execution` (
    `execution_id`  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `workflow`      VARCHAR(48)  NOT NULL,
    `ref_key`       VARCHAR(96)  NULL,
    `subject`       VARCHAR(255) NOT NULL DEFAULT '',
    `trigger_label` VARCHAR(120) NOT NULL DEFAULT '',
    `status`        VARCHAR(10)  NOT NULL DEFAULT 'waiting',
    `run_id`        INT UNSIGNED NULL,
    `attempts`      SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `steps`         MEDIUMTEXT   NOT NULL,
    `started_at`    DATETIME(3)  NOT NULL,
    `finished_at`   DATETIME(3)  NULL,
    PRIMARY KEY (`execution_id`),
    UNIQUE KEY `uk_workflow_ref` (`workflow`, `ref_key`),
    KEY `idx_workflow_status` (`workflow`, `status`),
    KEY `idx_started` (`started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
