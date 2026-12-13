from pathlib import Path
import json
import sqlite3
import subprocess
import tempfile

with tempfile.TemporaryDirectory() as folder:
    csv, db = Path(folder, 'orders.csv'), Path(folder, 'results.db')
    with csv.open('w') as f:
        f.write('sku,quantity\n')
        for i in range(10000):
            f.write('LIVRO-1,0\n' if i == 102 else 'LIVRO-1,2\n')
    crash = """require 'import.php';
    importQuotes($argv[1],new PDO('sqlite:'.$argv[2]),static function ($n) {
        if ($n === 153) { exit(42); }
    });"""
    assert subprocess.run(['php', '-r', crash, csv, db]).returncode == 42
    conn = sqlite3.connect(db)
    assert conn.execute('select count(*) from results').fetchone() == (100,)
    for expected in (9900, 0):
        report = json.loads(subprocess.check_output(['php', '-d', 'memory_limit=32M', 'import.php', csv, db]))
        assert report['written'] == expected
        print(report)
    assert conn.execute('select count(*),sum(total) from results').fetchone() == (10000, 9999*2500)
    assert conn.execute('select row_id from results where total is null').fetchall() == [(102,)]
    conn.close()
