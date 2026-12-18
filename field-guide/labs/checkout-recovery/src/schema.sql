CREATE TABLE orders (
    merchant TEXT NOT NULL, id TEXT NOT NULL, sku TEXT NOT NULL,
    qty INTEGER NOT NULL CHECK (qty > 0), amount_cents INTEGER NOT NULL CHECK (amount_cents > 0),
    currency TEXT NOT NULL, state TEXT NOT NULL CHECK (state IN ('pending', 'paid')),
    PRIMARY KEY (merchant, id)
);
CREATE TABLE stock (
    merchant TEXT NOT NULL, sku TEXT NOT NULL, available INTEGER NOT NULL CHECK (available >= 0),
    PRIMARY KEY (merchant, sku)
);
CREATE TABLE receipts (
    id TEXT PRIMARY KEY, merchant TEXT NOT NULL, provider TEXT NOT NULL, payment TEXT NOT NULL,
    operation TEXT NOT NULL, order_id TEXT NOT NULL, amount_cents INTEGER NOT NULL, currency TEXT NOT NULL,
    UNIQUE (merchant, provider, payment, operation), UNIQUE (merchant, order_id),
    FOREIGN KEY (merchant, order_id) REFERENCES orders(merchant, id)
);
CREATE TABLE outbox (
    id TEXT PRIMARY KEY, receipt_id TEXT NOT NULL UNIQUE, type TEXT NOT NULL, payload TEXT NOT NULL,
    FOREIGN KEY (receipt_id) REFERENCES receipts(id)
);
INSERT INTO orders VALUES ('shop-fixture', 'ORDER-01', 'BOOK', 2, 2500, 'BRL', 'pending');
INSERT INTO stock VALUES ('shop-fixture', 'BOOK', 5);
