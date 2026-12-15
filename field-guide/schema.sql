CREATE TABLE inventory (sku TEXT PRIMARY KEY, units INTEGER NOT NULL CHECK (units >= 0)) STRICT;
CREATE TABLE wallets (buyer TEXT PRIMARY KEY, cents INTEGER NOT NULL CHECK (cents >= 0)) STRICT;
CREATE TABLE receipts (
    buyer TEXT NOT NULL REFERENCES wallets,
    request TEXT NOT NULL,
    sku TEXT NOT NULL REFERENCES inventory,
    units INTEGER NOT NULL CHECK (units > 0),
    cents INTEGER NOT NULL CHECK (cents > 0),
    PRIMARY KEY (buyer, request)
) STRICT;

CREATE TABLE checkpoints (
    device TEXT PRIMARY KEY,
    sequence INTEGER NOT NULL,
    temperature INTEGER NOT NULL,
    hot INTEGER NOT NULL CHECK (hot IN (0, 1))
) STRICT;
CREATE TABLE alerts (
    device TEXT NOT NULL REFERENCES checkpoints,
    sequence INTEGER NOT NULL,
    PRIMARY KEY (device, sequence)
) STRICT;

CREATE TABLE editors (tenant TEXT NOT NULL, actor TEXT NOT NULL, PRIMARY KEY (tenant, actor)) STRICT;
CREATE TABLE projects (
    tenant TEXT NOT NULL,
    id INTEGER NOT NULL,
    slug TEXT NOT NULL,
    version INTEGER NOT NULL,
    PRIMARY KEY (tenant, id)
) STRICT;

INSERT INTO inventory VALUES ('BOOK', 5);
INSERT INTO wallets VALUES ('ana', 5000), ('leo', 100);
INSERT INTO editors VALUES ('north', 'ana'), ('south', 'leo');
INSERT INTO projects VALUES ('north', 7, 'first', 1), ('south', 7, 'second', 1);
