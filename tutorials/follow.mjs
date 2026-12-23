// Follows a tutorial as a reader does: runs its commands, writes its files, and compares what it sees
// with what the text says. It stops at the first difference.
//
//   node tutorials/follow.mjs bookshop --into=/tmp/shop              the whole tutorial, in a new directory
//   node tutorials/follow.mjs bookshop --into=/tmp/shop --until=3    the application as chapter 3 leaves it
//   node tutorials/follow.mjs bookshop --into=/tmp/shop/bookshop --from=4    go on from the application of chapter 3
//   … --port=8099        serve on another port than the 8000 of the text
//   … --compare=06-bookshop   then compare the result with the application of this repository
//
// It uses the kcli, kcode, composer and php of the PATH, and the network.
import { spawn, spawnSync } from 'node:child_process'
import { existsSync, mkdirSync, readFileSync, readdirSync, realpathSync, rmSync, statSync, writeFileSync } from 'node:fs'
import { connect } from 'node:net'
import { tmpdir } from 'node:os'
import { basename, dirname, join, relative } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chapter } from './parse.mjs'
import { hasExcerpt, literal, sameValue, shows } from './seen.mjs'

const here = dirname(fileURLToPath(import.meta.url))
const [name, ...flags] = process.argv.slice(2)
const option = (key) => flags.find((flag) => flag.startsWith(`--${key}=`))?.slice(key.length + 3)
const port = option('port') ?? '8000'
const into = option('into')
if (!name || !into) throw Error('Usage: node tutorials/follow.mjs <tutorial> --into=<new directory> [--from=<chapter>] [--until=<chapter>] [--port=<port>]')
const from = Number(option('from') ?? 1)
if (from === 1 && existsSync(into) && readdirSync(into).length) throw Error(`${into} is not empty`)
mkdirSync(into, { recursive: true })

const { chapters } = JSON.parse(readFileSync(join(here, name, 'tutorial.json'), 'utf8'))
const until = Number(option('until') ?? chapters.length)
let cwd = realpathSync(into)
let server = null
let log = ''
const local = (text) => text.replaceAll('127.0.0.1:8000', `127.0.0.1:${port}`)

try {
  for (const [index, { slug }] of chapters.entries()) {
    if (index + 1 < from || index >= until) continue
    const { title, steps } = await chapter(join(here, name, 'en', `${index + 1}-${slug}.md`))
    console.log(`\n${index + 1}. ${title}`)
    for (const step of steps) {
      const started = performance.now()
      for (const block of step.blocks) await follow(block)
      console.log(`   ✓ ${step.title}  ${((performance.now() - started) / 1000).toFixed(1)} s`)
    }
    await stop()
  }
  if (option('compare')) compare(cwd, join(here, '..', option('compare')))
} catch (error) {
  await stop()
  console.error(`\n${error.message}`)
  process.exitCode = 1
}

async function follow(block) {
  switch (block.type) {
    case 'command': return run(block)
    case 'server': return serve(block)
    case 'log': return logged(block)
    case 'file': return write(block)
    case 'edit': return edit(block)
    case 'look': return look(block)
  }
}

function run({ code, exit, output, at }) {
  // The directory is the one thing that a command leaves behind for the next, as in a terminal.
  const place = join(tmpdir(), `follow-${process.pid}`)
  // curl draws its progress only when it does not write to a terminal, which is the case here.
  const { status, stdout, error } = spawnSync('bash', ['-c', `exec 2>&1\nset -e\ntrap 'pwd > "${place}"' EXIT\ncurl() { command curl -sS "$@"; }\n${local(code)}`], {
    cwd,
    encoding: 'utf8',
    timeout: 240_000,
    maxBuffer: 32 * 1024 * 1024,
    env: { ...process.env, COMPOSER_NO_INTERACTION: '1', NO_COLOR: '1' },
  })
  if (error) throw error
  const seen = plain(stdout)
  if (status !== exit) throw Error(`${at}: expected exit ${exit}, and it was ${status}\n\n${seen}`)
  cwd = readFileSync(place, 'utf8').trim()
  rmSync(place)
  if (output) see(output, seen, at)
}

async function serve({ code, at }) {
  await stop()
  log = ''
  server = spawn('bash', ['-c', `exec 2>&1 ${code} --port=${port}`], { cwd, stdio: ['ignore', 'pipe', 'ignore'], detached: true })
  server.stdout.setEncoding('utf8').on('data', (text) => { log += text })
  for (let attempt = 0; attempt < 100; attempt++) {
    if (await answers()) return
    if (server.exitCode !== null) break
    await new Promise((resolve) => setTimeout(resolve, 100))
  }
  throw Error(`${at}: nothing answers on port ${port}`)
}

/** A line of the server that has all of these fields. */
async function logged({ code, at }) {
  const expected = Object.entries(JSON.parse(code))
  for (let attempt = 0; attempt < 20; attempt++) {
    const lines = log.split('\n').flatMap((line) => {
      try { return [JSON.parse(line.slice(line.indexOf('{')))] } catch { return [] }
    })
    if (lines.some((line) => expected.every(([field, value]) => sameValue(value, line[field] ?? null)))) return
    await new Promise((resolve) => setTimeout(resolve, 100))
  }
  throw Error(`${at}: no line of the server says this\n\n${log}`)
}

function answers() {
  return new Promise((resolve) => {
    const socket = connect({ host: '127.0.0.1', port: Number(port) })
    socket.once('connect', () => { socket.destroy(); resolve(true) })
    socket.once('error', () => resolve(false))
  })
}

async function stop() {
  if (server && server.exitCode === null && server.signalCode === null) {
    const ended = new Promise((resolve) => server.once('exit', resolve))
    process.kill(-server.pid)
    await ended
  }
  server = null
}

/** The path of a block, where * is the last file that matches: the one a command has just created. */
function target(path) {
  if (!path.includes('*')) return join(cwd, path)
  const directory = join(cwd, dirname(path))
  const last = readdirSync(directory).filter((file) => new RegExp(`^${literal(basename(path)).replace('\\*', '.*')}$`).test(file)).sort().at(-1)
  if (!last) throw Error(`no file is ${path}`)
  return join(directory, last)
}

function write({ path, replace, code, at }) {
  const file = target(path)
  if (existsSync(file) !== replace) throw Error(`${at}: ${path} ${replace ? 'is not there to be replaced' : 'is already there'}`)
  mkdirSync(dirname(file), { recursive: true })
  writeFileSync(file, code + '\n')
}

function edit({ path, places, at }) {
  const file = target(path)
  let text = readFileSync(file, 'utf8')
  for (const place of places) {
    const side = (mark) => place.filter((line) => line.mark !== mark).map((line) => line.text).join('\n')
    const [before, after] = [side('+'), side('-')]
    const found = `\n${text}\n`.split(`\n${before}\n`).length - 1
    if (found !== 1) throw Error(`${at}: ${path} has these lines ${found} times, not once\n\n${before}`)
    text = `\n${text}\n`.replace(`\n${before}\n`, () => `\n${after}\n`).slice(1, -1)
  }
  writeFileSync(file, text)
}

function look({ path, code, at }) {
  if (!hasExcerpt(readFileSync(target(path), 'utf8'), code)) throw Error(`${at}: ${path} does not have this excerpt\n\n${code}`)
}

/** Compares what the text shows with what was printed. */
function see({ lang, code }, seen, at) {
  const expected = local(code)
  if (!shows({ lang, code: expected }, seen)) throw Error(`${at}: the text shows\n\n${expected}\n\nand this is what was printed\n\n${seen}`)
}

function plain(text) {
  return text.replace(/\u001b\[[0-9;]*[A-Za-z]/g, '')
}

/** The files that the text wrote, against those of the repository. Composer resolves the locks on the day. */
function compare(followed, committed) {
  const [mine, theirs] = [files(followed), files(committed)]
  const different = [...new Set([...mine.keys(), ...theirs.keys()])].filter((path) => mine.get(path) !== theirs.get(path))
  if (different.length) throw Error(`${relative(process.cwd(), committed)} is not what the tutorial writes:\n${different.join('\n')}`)
  console.log(`\n${relative(process.cwd(), committed)} is what the tutorial writes: ${mine.size} files.`)
}

function files(root) {
  const skipped = /^(?:vendor|var|\.kcode|\.phpunit\.cache)\/|^(?:\.env|composer\.lock|kariricode\.lock|README\.md|\.php-cs-fixer\.cache)$/
  const paths = readdirSync(root, { recursive: true }).filter((path) => !skipped.test(path) && statSync(join(root, path)).isFile()).sort()
  // The name of a migration is the time of its creation, so the first is compared with the first.
  const stamps = paths.flatMap((path) => /Migration_(\d{8}_\d{6}_\d{6})/.exec(path)?.[1] ?? [])
  const numbered = (text) => stamps.reduce((text, stamp, index) => text.replaceAll(stamp, `${index + 1}`), text)
  return new Map(paths.map((path) => [numbered(path), numbered(readFileSync(join(root, path), 'utf8'))]))
}
