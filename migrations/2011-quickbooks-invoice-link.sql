-- MMD_QuickBooks: which QuickBooks invoice belongs to which registration (order).
-- One invoice per order. Plain table, no data: safe on every site (SG / MY / GH).
CREATE TABLE IF NOT EXISTS mmd_quickbooks_invoice (
    order_id      INT UNSIGNED  NOT NULL,
    increment_id  VARCHAR(50)   NOT NULL,
    qb_invoice_id VARCHAR(32)   NOT NULL,
    doc_number    VARCHAR(32)   NOT NULL,
    total         DECIMAL(12,2) NOT NULL DEFAULT 0,
    mode          VARCHAR(10)   NOT NULL DEFAULT 'direct',
    created_at    DATETIME      NOT NULL,
    PRIMARY KEY (order_id),
    KEY idx_qb_invoice (qb_invoice_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
