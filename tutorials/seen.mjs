// Says whether what was printed is what the text shows. In the text, … stands for the part that is not shown.

/** @param {{lang: string, code: string}} expected */
export function shows({ lang, code }, seen) {
  switch (lang) {
    case 'text': return pattern(code).test(seen.trimEnd() + '\n')
    case 'json': return sameJson(code, seen)
    case 'http': return sameHttp(code, seen)
    default: throw Error(`an output is text, json or http, not ${lang}`)
  }
}

/** Whether the lines are in the text, next to each other and at any depth. */
export function hasExcerpt(text, code) {
  const indents = new Set(text.split('\n').filter((line) => line.trim()).map((line) => /^ */.exec(line)[0]))
  return [...indents].some((indent) => {
    const lines = code.split('\n').map((line) => (line && line.trim() !== '…' ? indent + line : line))
    return pattern(['…', ...lines, '…'].join('\n')).test(text)
  })
}

export function sameValue(expected, seen) {
  if (typeof expected === 'string' && typeof seen === 'string') return new RegExp(`^${literal(expected).replaceAll('…', '[^]*?')}$`).test(seen)
  if (expected === null || seen === null || typeof expected !== 'object' || typeof seen !== 'object') return expected === seen
  const keys = Object.keys(expected)
  return Array.isArray(expected) === Array.isArray(seen)
    && JSON.stringify(keys) === JSON.stringify(Object.keys(seen))
    && keys.every((key) => sameValue(expected[key], seen[key]))
}

export function literal(text) {
  return text.trimEnd().replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
}

/** The lines of a text that ends with a line break. A line with only … is any number of lines. */
function pattern(text) {
  const lines = text.trimEnd().split('\n').map((line) => (line.trim() === '…' ? '(?:[^\\n]*\\n)*?' : literal(line).replaceAll('…', '[^\\n]*?') + '[ \\t]*\\n'))
  return new RegExp(`^${lines.join('')}$`)
}

function sameJson(expected, seen) {
  const [mine, theirs] = [expected, seen].map((text) => {
    try { return JSON.parse(text) } catch { return undefined }
  })
  return theirs !== undefined && sameValue(mine, theirs)
}

/** The status line, the headers that the text shows, and the whole body. */
function sameHttp(expected, seen) {
  const [mine, theirs] = [expected, seen].map((text) => {
    const [head, ...body] = text.replaceAll('\r', '').split('\n\n')
    const [status, ...headers] = head.split('\n')
    return { status: status.trim(), headers: new Map(headers.map((line) => [line.split(':')[0].toLowerCase(), line.slice(line.indexOf(':') + 1).trim()])), body: body.join('\n\n').trim() }
  })
  return mine.status === theirs.status
    && [...mine.headers].every(([header, value]) => pattern(value).test((theirs.headers.get(header) ?? '') + '\n'))
    && (mine.body === theirs.body || sameJson(mine.body, theirs.body))
}
