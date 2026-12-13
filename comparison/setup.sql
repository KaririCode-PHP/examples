-- Run once in an empty, disposable database.
BEGIN;
CREATE TABLE comparison_orders (tenant text, id integer, total integer NOT NULL, PRIMARY KEY(tenant,id));
INSERT INTO comparison_orders VALUES ('a',1,1250), ('b',1,2500);
COMMIT;
