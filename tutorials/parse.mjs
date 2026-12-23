// Reads a chapter of a tutorial: Markdown whose fenced blocks say what a reader does with them.
//
//   ```bash                     commands to run in the application; exit=65 when they end with that code
//   ```bash server              a command that keeps running in another terminal
//   ```json log                 what a line in the terminal of the server says, or part of it
//   ```json output              what the commands above print: text, json or http
//   ```php file=src/A.php       a file to create, or with `replace` one to write again
//   ```diff file=src/A.php      an edit: the lines to find, to remove (-) and to add (+); @@ starts another place
//   ```php look=src/A.php       an excerpt of a file that is already there
//
// In an output or an excerpt, … stands for the part that is not shown.
import { readFile } from 'node:fs/promises'

const FENCE = /^```(\w+)?(.*)$/

/** @returns {Promise<{title: string, lead: string, steps: {title: string, blocks: object[]}[]}>} */
export async function chapter(file) {
  return parse(await readFile(file, 'utf8'), file)
}

export function parse(markdown, file = 'chapter') {
  const lines = markdown.replace(/\r\n/g, '\n').split('\n')
  if (!lines[0].startsWith('# ')) throw Error(`${file}: the first line is the title of the chapter`)
  const steps = [{ title: null, blocks: [] }]
  let prose = []
  const flush = () => {
    const text = prose.join('\n').trim()
    if (text) steps.at(-1).blocks.push({ type: 'prose', text })
    prose = []
  }
  for (let i = 1; i < lines.length; i++) {
    const fence = FENCE.exec(lines[i])
    if (fence) {
      flush()
      const start = i + 1
      while (++i < lines.length && lines[i] !== '```');
      if (i === lines.length) throw Error(`${file}:${start}: this block has no end`)
      steps.at(-1).blocks.push(block(fence[1] ?? 'text', fence[2].trim(), lines.slice(start, i), `${file}:${start}`))
    } else if (lines[i].startsWith('## ')) {
      flush()
      steps.push({ title: lines[i].slice(3).trim(), blocks: [] })
    } else prose.push(lines[i])
  }
  flush()
  const [intro, ...titled] = steps
  if (intro.blocks.length !== 1 || intro.blocks[0].type !== 'prose') throw Error(`${file}: a chapter opens with one paragraph`)
  for (const step of titled) attachOutputs(step, file)
  return { title: lines[0].slice(2).trim(), lead: intro.blocks[0].text, steps: titled }
}

function block(lang, info, lines, at) {
  const words = info ? info.split(/\s+/) : []
  const value = (name) => words.find((word) => word.startsWith(name + '='))?.slice(name.length + 1)
  const known = words.every((word) => /^(?:output|server|log|replace|(?:file|look|exit)=.+)$/.test(word))
  if (!known) throw Error(`${at}: "${info}" is not something a reader does with a block`)
  const code = lines.join('\n')
  if (words.includes('output')) return { type: 'output', lang, code, at }
  if (words.includes('log')) return { type: 'log', lang, code, at }
  if (value('look')) return { type: 'look', lang, path: value('look'), code, at }
  if (value('file') && lang === 'diff') return { type: 'edit', path: value('file'), places: places(lines, at), at }
  if (value('file')) return { type: 'file', lang, path: value('file'), replace: words.includes('replace'), code, at }
  if (words.includes('server')) return { type: 'server', code, at }
  if (lang === 'bash') return { type: 'command', code, exit: Number(value('exit') ?? 0), at }
  if (words.length) throw Error(`${at}: "${info}" does not go with ${lang}`)
  return { type: 'figure', lang, code, at }
}

/** The edits of a diff: each with what the file has before and after it. */
function places(lines, at) {
  const places = [[]]
  for (const line of lines) {
    if (line.startsWith('@@')) places.push([])
    else places.at(-1).push(line === '' ? { mark: ' ', text: '' } : { mark: line[0], text: line.slice(1) })
  }
  return places.filter((place) => place.length).map((place) => {
    if (place.some(({ mark }) => !' +-'.includes(mark))) throw Error(`${at}: a line of a diff starts with a space, + or -`)
    if (place.every(({ mark }) => mark === ' ')) throw Error(`${at}: this place changes nothing`)
    return place
  })
}

/** An output belongs to the command before it. */
function attachOutputs(step, file) {
  step.blocks = step.blocks.reduce((blocks, block) => {
    if (block.type !== 'output') return [...blocks, block]
    const command = blocks.at(-1)
    if (command?.type !== 'command') throw Error(`${block.at ?? file}: an output follows the command that prints it`)
    command.output = { lang: block.lang, code: block.code }
    return blocks
  }, [])
}

/** What both languages of a chapter have to share: everything a reader types, and what they see. */
export function actions(parsed) {
  return parsed.steps.map((step) => step.blocks.filter(({ type }) => type !== 'prose' && type !== 'figure').map(({ at, ...block }) => block))
}
