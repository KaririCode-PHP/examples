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
