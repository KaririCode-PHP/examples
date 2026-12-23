// Checks the texts without running them: node tutorials/test.mjs. follow.mjs runs them.
import assert from 'node:assert/strict'
import { existsSync, readFileSync, readdirSync, statSync } from 'node:fs'
import { basename, dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { LOCALES, chapterFile, exportTutorials, manifest, portalLinks, tutorialNames } from './export.mjs'
import { actions, chapter, parse } from './parse.mjs'
import { hasExcerpt, shows } from './seen.mjs'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const words = (text) => text.split(/\s+/).filter((word) => /[\p{L}\p{N}]/u.test(word)).length

for (const name of tutorialNames()) {
  const { application, description, chapters } = manifest(name)
  assert.ok(statSync(join(root, application)).isDirectory(), application)
  const files = ['README.md', ...chapters.map(({ slug }, index) => chapterFile(index, slug))]
  const texts = {}
  for (const [locale, folder] of Object.entries(LOCALES)) {
    const place = join(root, 'tutorials', name, folder)
    assert.deepEqual(readdirSync(place).sort(), [...files].sort(), `${name}/${folder}: a text for the opening and for each chapter`)
    texts[locale] = await Promise.all(files.map((file) => chapter(join(place, file))))
    texts[locale].forEach(({ title, lead, steps }, index) => {
      const where = `${name}/${folder}/${files[index]}`
      const about = (index ? chapters[index - 1].description : description)[locale]
      assert.ok(title.length <= 40, `${where}: a title has at most 40 characters`)
      assert.ok(words(lead) >= 20 && words(lead) <= 70, `${where}: the opening paragraph has 20 to 70 words, not ${words(lead)}`)
      assert.ok(about?.length >= 120 && about.length <= 155, `${where}: a description has 120 to 155 characters, not ${about?.length}`)
      assert.doesNotMatch(title + lead + about, /—/, where)
      steps.forEach((step) => namesItsFiles(step, where))
      linksResolve(readFileSync(join(place, files[index]), 'utf8'), join('tutorials', name, folder, files[index]))
    })
    const listed = files.slice(1).map((file, index) => `${index + 1}. [${texts[locale][index + 1].title}](${file})`)
    assert.ok(readFileSync(join(place, 'README.md'), 'utf8').includes(listed.join('\n')), `${name}/${folder}/README.md lists the chapters by their titles`)
  }
  // What a reader types and sees is the same in every language.
  const [first, ...others] = Object.keys(LOCALES)
  for (const locale of others) {
    texts[first].forEach((text, index) => {
      assert.deepEqual(actions(texts[locale][index]), actions(text), `${name}: ${files[index]} differs between ${first} and ${locale}`)
    })
  }
}

/** GitHub does not show what goes after the language of a block, so the sentence before it names the file. */
function namesItsFiles({ title, blocks }, where) {
  blocks.forEach((block, index) => {
    if (!['file', 'edit', 'look'].includes(block.type)) return
    const before = blocks[index - 1]
    const named = block.type === 'look' ? basename(block.path) : block.path.replace(/\/[^/]*\*.*$/, '/')
    assert.ok(before?.type === 'prose' && before.text.includes(named), `${where}, "${title}": the sentence before the block names ${named}`)
  })
}

function linksResolve(markdown, from) {
  for (const [, to, anchor] of markdown.matchAll(/\]\((?!https?:)([^)#\s]+)(?:#([^)\s]+))?\)/g)) {
    const path = join(root, dirname(from), to)
    assert.ok(existsSync(path), `${from}: ${to} does not exist`)
    if (!anchor) continue
    const headings = [...readFileSync(path, 'utf8').matchAll(/^#+ (.+)$/gm)].map(([, text]) => text.toLowerCase().replace(/[^\p{L}\p{N} -]/gu, '').replaceAll(' ', '-'))
    assert.ok(headings.includes(anchor), `${from}: ${to} has no heading #${anchor}`)
  }
}

// The costs that the last chapter quotes are those that the lab measured.
const lab = readFileSync(join(root, 'labs/ecosystem-integration/skeletons/README.md'), 'utf8')
for (const folder of Object.values(LOCALES)) {
  const text = readFileSync(join(root, `tutorials/bookshop/${folder}/7-production.md`), 'utf8')
  const quoted = [...text.matchAll(/^\| .+ \| ([\d.,]+) \| ([\d.,]+) \| ([\d.,]+) \|$/gm)].map(([, ...figures]) => figures.map((figure) => figure.replace(/\D/g, '')))
  assert.equal(quoted.length, 4, folder)
  for (const [kariricode, symfony, laravel] of quoted) {
    const row = lab.split('\n').map((line) => line.split('|').map((cell) => cell.replace(/\D/g, ''))).find((cells) => cells[2] === kariricode)
    assert.deepEqual([row?.[4], row?.[5]], [symfony, laravel], `${folder}: a row of the lab says ${kariricode}`)
  }
}

// What a chapter may contain.
const text = (...lines) => ['# A chapter', '', 'What it is about.', '', '## A step', '', ...lines].join('\n')
const [step] = parse(text('```bash exit=65', 'false', '```', '', '```text output', 'no', '```', '', '```diff file=a.php', ' a', '-b', '+c', '@@', '+d', ' e', '```')).steps
assert.deepEqual(step.blocks.map(({ at, ...block }) => block), [
  { type: 'command', code: 'false', exit: 65, output: { lang: 'text', code: 'no' } },
  { type: 'edit', path: 'a.php', places: [[{ mark: ' ', text: 'a' }, { mark: '-', text: 'b' }, { mark: '+', text: 'c' }], [{ mark: '+', text: 'd' }, { mark: ' ', text: 'e' }]] },
])
for (const [lines, message] of [
  [['```bash', 'ls'], /has no end/],
  [['```bash quietly', 'ls', '```'], /not something a reader does/],
  [['```text output', 'a', '```'], /follows the command/],
  [['```diff file=a.php', ' a', '```'], /changes nothing/],
  [['```diff file=a.php', 'a', '```'], /starts with a space/],
]) assert.throws(() => parse(text(...lines)), message)
assert.throws(() => parse('## A step'), /title of the chapter/)
assert.throws(() => parse('# A chapter\n\n## A step'), /opens with one paragraph/)

// A difference is seen.
const http = 'HTTP/1.1 201 Created\nLocation: /books/1\n\n{"id": 1, "links": {"self": "/books/1"}}'
const answer = 'HTTP/1.1 201 Created\r\nDate: today\r\nlocation: /books/1\r\n\r\n{"id":1,"links":{"self":"/books/1"}}'
assert.ok(shows({ lang: 'http', code: http }, answer))
for (const [from, to] of [['201', '200'], ['/books/1\r', '/books/2\r'], ['location', 'x-location'], ['"id":1', '"id":2'], ['"id":1', '"id":"1"'], ['"id":1,', '"id":1,"title":"A",'], ['"self"', '"next"'], ['{"id"', 'Warning {"id"']]) {
  assert.ok(answer.includes(from) && !shows({ lang: 'http', code: http }, answer.replace(from, to)), `${from} is not ${to}`)
}
assert.ok(!shows({ lang: 'http', code: 'HTTP/1.1 304 Not Modified' }, 'HTTP/1.1 304 Not Modified\r\n\r\nbody'))
assert.ok(shows({ lang: 'json', code: '{"file": "…/a.php", "n": [1, null]}' }, '{"file":"/tmp/a.php","n":[1,null]}\n'))
for (const seen of ['{"file":"/tmp/b.php","n":[1,null]}', '{"file":"/tmp/a.php","n":[1]}', '{"file":"/tmp/a.php"}', 'null', '']) {
  assert.ok(!shows({ lang: 'json', code: '{"file": "…/a.php", "n": [1, null]}' }, seen), seen)
}
assert.ok(shows({ lang: 'text', code: '…\nOK (…)' }, 'a\nb\nOK (3 tests)\n') && shows({ lang: 'text', code: 'a.b' }, 'a.b'))
for (const [code, seen] of [['a.b', 'axb'], ['OK (…)', 'a\nOK (3 tests)'], ['…\nOK (3 tests)', 'OK (3 tests)\nWarning'], ['a', '']]) assert.ok(!shows({ lang: 'text', code }, seen), `${code} is not ${seen}`)
assert.throws(() => shows({ lang: 'php', code: '' }, ''), /an output is/)
assert.ok(hasExcerpt('class A\n{\n    public $a;\n    public $b;\n}\n', 'public $a;\npublic $b;'))
assert.ok(!hasExcerpt('class A\n{\n    public $a;\n    public $b;\n}\n', 'public $a;\npublic $c;'))

// Where the links go in the portal.
const revision = 'a'.repeat(40)
const place = 'tutorials/bookshop/pt-br/1-create.md'
for (const [to, expected] of [
  ['../../../01-first-app', `https://github.com/KaririCode-PHP/examples/tree/${revision}/01-first-app`],
  ['../../../README.md#start-here', `https://github.com/KaririCode-PHP/examples/blob/${revision}/README.md#start-here`],
  ['../../../journal/articles/pt-br/checkout.md', '/pt-br/journal/checkout/'],
  ['2-first-rule.md', '/pt-br/journal/bookshop/first-rule/'],
  ['../en/README.md', '/journal/bookshop/'],
  ['https://www.rfc-editor.org/rfc/rfc9457', 'https://www.rfc-editor.org/rfc/rfc9457'],
]) assert.equal(portalLinks(`[a](${to})`, place, revision), `[a](${expected})`)

const exports = await exportTutorials(revision, (markdown) => markdown)
assert.equal(exports.length, tutorialNames().length * Object.keys(LOCALES).length)
for (const { locale, chapters } of exports) {
  assert.ok(chapters.every(({ url, title, lead, description, steps }) => url.startsWith(locale === 'en' ? '/journal/' : '/pt-br/journal/') && title && lead && description && steps.length))
  assert.doesNotMatch(JSON.stringify(chapters), /\]\((?:\.\.?\/|\d)/, 'a link that only works in this repository')
}

console.log(`${exports.length / 2} tutorial, ${exports[0].chapters.length} chapters, in ${Object.keys(LOCALES).join(' and ')}: the texts agree.`)
