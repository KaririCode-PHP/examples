CREATE TABLE expected (
    order_ref TEXT PRIMARY KEY,
    amount_minor INTEGER NOT NULL CHECK (amount_minor > 0)
);
CREATE TABLE batches (
    id TEXT PRIMARY KEY,
    digest TEXT NOT NULL UNIQUE,
    row_count INTEGER NOT NULL CHECK (row_count > 0),
    checkpoint INTEGER NOT NULL DEFAULT 0 CHECK (checkpoint BETWEEN 0 AND row_count)
);
CREATE TABLE entries (
    entry_id TEXT PRIMARY KEY,
    order_ref TEXT NOT NULL,
    gross INTEGER NOT NULL CHECK (gross > 0),
    fee INTEGER NOT NULL CHECK (fee >= 0),
    net INTEGER NOT NULL CHECK (net >= 0 AND net = gross - fee),
    outcome TEXT NOT NULL CHECK (outcome IN ('matched','amount_mismatch','missing_order','second_entry_for_order'))
);
CREATE UNIQUE INDEX one_match_per_order ON entries(order_ref) WHERE outcome = 'matched';
CREATE TABLE batch_rows (
    batch_id TEXT NOT NULL REFERENCES batches(id),
    row_no INTEGER NOT NULL CHECK (row_no > 0),
    entry_id TEXT NOT NULL REFERENCES entries(entry_id),
    new_entry INTEGER NOT NULL CHECK (new_entry IN (0,1)),
    PRIMARY KEY (batch_id, row_no)
);
CREATE UNIQUE INDEX one_owner_per_entry ON batch_rows(entry_id) WHERE new_entry = 1;
INSERT INTO expected VALUES ('ORDER-01',10000),('ORDER-02',20000),('ORDER-04',5000),('ORDER-05',2500);
