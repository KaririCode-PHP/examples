"""Disposable PostgreSQL 17 drill. Use a dedicated test administrator."""
import hashlib
import os
import secrets
import subprocess
import time


def drill(schema):
    prefix = ['docker', 'exec', '-i', '-u', 'postgres', os.environ['PILOT_CONTAINER']] if os.getenv('PILOT_CONTAINER') else []

    def pg(*args, data=None):
        return subprocess.run(prefix + list(args), input=data, stdout=subprocess.PIPE, check=True).stdout

    def sql(db, query):
        return pg('psql', '-XAtq', '-v', 'ON_ERROR_STOP=1', '-d', db, data=query.encode()).decode().strip()

    source = 'pilot_' + secrets.token_hex(8)
    restored = source + '_restore'
    created = []
    try:
        def create(name):
            pg('createdb', '-T', 'template0', name)
            created.append(name)

        create(source)
        sql(source, schema.read_text())
        sql(source, """
            INSERT INTO orders(tenant,id,total) VALUES ('a',1,1250),('b',1,2500);
            ALTER TABLE orders ADD COLUMN IF NOT EXISTS channel text;
            INSERT INTO orders(tenant,id,total) VALUES ('a',2,3750);
            INSERT INTO orders(tenant,id,total,channel) VALUES ('b',2,5000,'console');
            INSERT INTO orders(tenant,id,total,sku,quantity)
                VALUES ('a',nextval('order_ids'),1250,'LIVRO-1',1);
            INSERT INTO receipts VALUES ('a','synthetic','orders.create.v1','test','fixture',1000,1250);
            INSERT INTO outbox VALUES ('a','sent',1000,now()), ('b','pending',2,NULL);
            INSERT INTO fulfillment VALUES ('a','sent',1000);
            INSERT INTO dispatch(tenant,event_id,destination,state,attempts)
                VALUES ('a','sent','local','sent',1);
        """)
        if sql(source, 'SELECT sum(total) FROM orders') != '13750':
            raise RuntimeError('legacy reader mismatch')
        # Logical backup while writes and delivery are paused. Never persist the dump.
        tables = ['orders', 'receipts', 'outbox', 'fulfillment', 'dispatch', 'order_ids']
        def fingerprint(db):
            return {t: hashlib.sha256(sql(db, f'SELECT row_to_json(r)::text FROM (SELECT * FROM {t}) r ORDER BY 1').encode()).hexdigest()
                    for t in tables[:-1]} | {'order_ids': sql(db, 'SELECT last_value,is_called FROM order_ids')}

        expected = fingerprint(source)
        dump = pg('pg_dump', '-Fc', '--no-owner', source)
        # Inject an incident only into the random, synthetic source database.
        sql(source, "UPDATE orders SET total=0 WHERE tenant='a' AND id=1000")
        start = time.monotonic()
        if fingerprint(source) == expected:
            raise RuntimeError('integrity alert missed')
        create(restored)
        pg('pg_restore', '--exit-on-error', '--no-owner', '-d', restored, data=dump)
        if fingerprint(restored) != expected:
            raise RuntimeError('reconciliation failed')
        # Roll back to the legacy projection without dropping the additive column.
        sql(restored, f"""
            BEGIN;
            INSERT INTO orders(tenant,id,total) VALUES ('a',nextval('order_ids'),1250);
            ROLLBACK;
            CREATE ROLE {source} NOLOGIN NOSUPERUSER NOBYPASSRLS;
            GRANT SELECT ON orders, outbox TO {source};
        """)
        try:
            check = sql(restored, f"""
                SET ROLE {source};
                SELECT count(*) FROM orders;
                BEGIN;
                SET LOCAL orders.tenant='a';
                SELECT count(*),sum(total) FROM orders;
                COMMIT;
                BEGIN;
                SET LOCAL orders.tenant='b';
                SELECT count(*),sum(total) FROM orders;
                SELECT count(*) FROM outbox WHERE delivered_at IS NULL;
                COMMIT;
                SELECT count(*) FROM orders;
            """)
            if check.splitlines() != ['0', '3|6250', '2|7500', '1', '0']:
                raise RuntimeError('restored isolation mismatch')
        finally:
            sql(restored, f'DROP OWNED BY {source}; DROP ROLE {source};')
        return start, dict(postgres=sql(source, 'SHOW server_version'), recovery_ms=round(1000*(time.monotonic()-start)),
                    alert='integrity mismatch detected', orders=5, events=2, pending=1,
                    lost_committed_rows=0, writes='quiesced', reconciled=list(expected))
    finally:
        for db in reversed(created):
            pg('dropdb', db)
