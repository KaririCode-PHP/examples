// The client of the official TypeScript SDK, as an application uses it, with the
// server of this lab under its supervisor. No message here is written by hand.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { afterEach, beforeEach, test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { Client, SdkErrorCode } from '@modelcontextprotocol/client';
import { StdioClientTransport } from '@modelcontextprotocol/client/stdio';

const LAB = dirname(dirname(fileURLToPath(import.meta.url)));
const PHP = process.env.PHP_BINARY ?? 'php';
const REVISION = '2026-07-28';
const EXTENSION = 'org.kariricode/idempotency';
const KEY = '8e03978e-40d5-43e8-bc93-6894a57f9324';
const IRACEMA = { title: 'Iracema', price: 2500 };
const STORED = { id: 1, price: 2500, title: 'Iracema' };

/** The callers of the lab, with the demo key of each one. */
const callers = JSON.parse(execFileSync(PHP, ['-r', "echo json_encode(require 'config/clients.php');"], { cwd: LAB, encoding: 'utf8' }));

let folder;
let environment;
let clients;

const php = (...command) => execFileSync(PHP, command, { cwd: LAB, env: environment, encoding: 'utf8' });

beforeEach(() => {
  folder = mkdtempSync(join(tmpdir(), 'books-peer-'));
  environment = { PATH: process.env.PATH, BOOKS_DSN: `sqlite:${join(folder, 'books.sqlite')}` };
  clients = [];
  php('bin/init.php');
});

afterEach(async () => {
  await Promise.all(clients.map((client) => client.close()));
  rmSync(folder, { recursive: true });
});

/** A client and the server that it starts. */
async function connect({ caller = 'crato-editor', extension = true, mode = { pin: REVISION }, server = ['bin/mcp.php'] } = {}) {
  const client = new Client({ name: 'books-peer', version: '1.0.0' }, {
    capabilities: extension ? { extensions: { [EXTENSION]: {} } } : {},
    versionNegotiation: { mode },
  });
  clients.push(client);
  await client.connect(new StdioClientTransport({
    command: PHP,
    args: ['vendor/bin/mcp-supervise', '--call-seconds=10', '--memory-mib=256', '--written-mib=1', '--processes=0', '--', PHP, ...server],
    cwd: LAB,
    env: { ...environment, BOOKS_API_KEY: callers[caller].key },
    stderr: 'ignore',
  }));

  return client;
}

/** The key belongs to the effect that the application wants. It creates one and keeps it until it has the answer. */
const add = (client, book = IRACEMA, key = KEY) =>
  client.callTool({ name: 'add_book', arguments: book, _meta: { 'org.kariricode/idempotencyKey': key } });

const shelf = async (client) => (await client.callTool({ name: 'read_shelf', arguments: {} })).structuredContent.books;

for (const mode of [{ pin: REVISION }, 'auto']) {
  test(`the two settle the revision: ${JSON.stringify(mode)}`, async () => {
    const client = await connect({ mode });

    assert.equal(client.getNegotiatedProtocolVersion(), REVISION);
    assert.equal(client.getServerVersion().name, 'books');
    assert.deepEqual(Object.keys(client.getServerCapabilities()).sort(), ['extensions', 'tools']);
  });
}

test('a client that asks for the handshake of the earlier revisions is refused', async () => {
  await assert.rejects(connect({ mode: 'legacy' }), { code: -32602, message: /this server speaks 2026-07-28/ });
});

test('the list has what the caller may do, with both schemas closed', async () => {
  const { tools } = await (await connect()).listTools();

  assert.deepEqual(tools.map((tool) => tool.name), ['read_shelf', 'add_book']);
  assert.ok(tools.every((tool) => tool.inputSchema.additionalProperties === false && tool.outputSchema.additionalProperties === false));

  const reader = await connect({ caller: 'crato-reader' });
  assert.deepEqual((await reader.listTools()).tools.map((tool) => tool.name), ['read_shelf']);
  await assert.rejects(add(reader), { code: -32602, message: /Unknown tool/ });
});

test('a tool with an effect needs the extension and a key', async () => {
  const unaware = await connect({ extension: false });
  await assert.rejects(unaware.callTool({ name: 'add_book', arguments: IRACEMA }), { code: -32021 });

  const forgetful = await connect();
  await assert.rejects(forgetful.callTool({ name: 'add_book', arguments: IRACEMA }), { code: -32602, message: /org\.kariricode\/idempotencyKey/ });

  assert.deepEqual(await shelf(unaware), [], 'and a tool that reads needs neither');
});

// The client lists the tools first, and then checks each result against the schema that the server published.
test('one key is one book, for this client, for another one and for HTTP', async () => {
  const client = await connect();
  await client.listTools();

  const first = await add(client);
  assert.deepEqual([first.isError, first.structuredContent], [false, STORED]);
  assert.deepEqual((await add(client)).structuredContent, STORED);
  assert.deepEqual((await add(await connect())).structuredContent, STORED);

  const http = php('tests/Support/request.php', 'never', KEY, JSON.stringify(IRACEMA));
  assert.deepEqual(JSON.parse(http.slice(http.indexOf('{'))), STORED);
  assert.deepEqual(await shelf(client), [STORED]);
});

test('the server dies after the commit, and the repeated call gets the book', async () => {
  const cut = await connect({ server: ['tests/Support/mcp.php', 'dies'] });
  await assert.rejects(add(cut), { code: SdkErrorCode.ConnectionClosed });

  const next = await connect();
  assert.deepEqual(await shelf(next), [STORED], 'the book is there, and its client does not know');
  assert.deepEqual((await add(next)).structuredContent, STORED);
  assert.deepEqual(await shelf(next), [STORED]);
});

test('what is refused is a result that says why', async () => {
  const client = await connect();
  await add(client);

  const other = await add(client, { ...IRACEMA, price: 1 });
  assert.deepEqual([other.isError, other._meta[EXTENSION]], [true, { state: 'conflict' }]);

  const wrong = await add(client, { ...IRACEMA, tenant_id: 'b81e5d4c-2a6f-4f0d-8c77-51d9e3a4c902' }, 'another-key-for-this');
  assert.equal(wrong.isError, true);
  assert.match(wrong.content[0].text, /^Invalid arguments: .*not declared/);
  assert.deepEqual(await shelf(client), [STORED]);
});
