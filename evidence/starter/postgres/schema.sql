CREATE TABLE orders (
    tenant text NOT NULL CHECK (tenant ~ '^[A-Za-z0-9_-]{1,64}$'),
    id bigint NOT NULL,
    total integer NOT NULL CHECK (total >= 0),
    version bigint NOT NULL DEFAULT 1,
    PRIMARY KEY (tenant, id)
);
ALTER TABLE orders ENABLE ROW LEVEL SECURITY;
ALTER TABLE orders FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_orders ON orders
    USING (tenant = nullif(current_setting('orders.tenant', true), ''))
    WITH CHECK (tenant = nullif(current_setting('orders.tenant', true), ''));

ALTER TABLE orders ADD COLUMN sku text, ADD COLUMN quantity integer CHECK (quantity BETWEEN 1 AND 100);
CREATE SEQUENCE order_ids START 1000;
CREATE TABLE receipts (
    tenant text NOT NULL,
    actor_hash text NOT NULL,
    operation text NOT NULL,
    key_hash text NOT NULL,
    fingerprint text NOT NULL,
    order_id bigint NOT NULL DEFAULT nextval('order_ids'),
    total integer NOT NULL,
    PRIMARY KEY (tenant, actor_hash, operation, key_hash),
    FOREIGN KEY (tenant, order_id) REFERENCES orders DEFERRABLE INITIALLY DEFERRED
);
CREATE TABLE outbox (
    tenant text NOT NULL,
    event_id text NOT NULL,
    order_id bigint NOT NULL,
    delivered_at timestamptz,
    PRIMARY KEY (tenant, event_id),
    UNIQUE (tenant, order_id),
    FOREIGN KEY (tenant, order_id) REFERENCES orders
);
-- The consumer's durable business effect is a single fulfillment task.
CREATE TABLE fulfillment (
    tenant text NOT NULL,
    event_id text NOT NULL,
    order_id bigint NOT NULL,
    PRIMARY KEY (tenant, event_id),
    FOREIGN KEY (tenant, order_id) REFERENCES orders
);
DO $$
DECLARE t text;
BEGIN
    FOREACH t IN ARRAY ARRAY['receipts','outbox','fulfillment'] LOOP
        EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', t);
        EXECUTE format('ALTER TABLE %I FORCE ROW LEVEL SECURITY', t);
        EXECUTE format('CREATE POLICY isolated ON %I USING (tenant = current_setting(''orders.tenant'', true))', t);
    END LOOP;
END $$;

CREATE TABLE dispatch (
    tenant text NOT NULL,
    event_id text NOT NULL,
    destination text NOT NULL,
    state text NOT NULL CHECK (state IN ('sending','sent','dead')),
    attempts integer NOT NULL DEFAULT 0 CHECK (attempts BETWEEN 0 AND 3),
    reason text NOT NULL DEFAULT 'claimed',
    updated_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (tenant,event_id,destination),
    FOREIGN KEY (tenant,event_id) REFERENCES fulfillment
);
ALTER TABLE dispatch ENABLE ROW LEVEL SECURITY;
ALTER TABLE dispatch FORCE ROW LEVEL SECURITY;
CREATE POLICY dispatch_scope ON dispatch USING (tenant = current_setting('orders.tenant', true));
