import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

// KC-JRN-SPEC-001 asks each episode to show the smallest PHP that changes the behavior,
// and refuses snippets copied by hand. A php block must follow, in the paragraph right
// before it, a link to its source at {{examples-revision}} or at the 40-hex commit its
// evidence was collected on, and must match consecutive lines of that file in this tree.
// For a pinned commit, the match shows that the evidence still describes the shipped code.
// Indentation may be removed, but only the same amount on every line.
const SOURCE = /\]\(https:\/\/github\.com\/KaririCode-PHP\/examples\/blob\/(?:\{\{examples-revision\}\}|[0-9a-f]{40})\/([^)#\s]+)\)[^\n]*\n\n```php\n([\s\S]*?)\n```/g

export function verifyExcerpts(markdown, root, label) {
  const blocks = (markdown.match(/^```php$/gm) ?? []).length
  const linked = [...markdown.matchAll(SOURCE)]
  if (linked.length !== blocks) {
    throw Error(`${label}: each php block needs a link to its source in the paragraph right before it`)
  }
  for (const [, path, excerpt] of linked) {
    if (path.split('/').some(part => part === '' || part === '.' || part === '..')) {
      throw Error(`${label}: unsafe source path ${path}`)
    }
    const lines = readFileSync(resolve(root, path), 'utf8').split('\n')
    const wanted = excerpt.split('\n')
    if (!lines.some((_, start) => matchesAt(lines, start, wanted))) {
      throw Error(`${label}: excerpt is not a verbatim part of ${path}`)
    }
  }
  return blocks
}

function matchesAt(lines, start, wanted) {
  const first = lines[start]
  if (!first.endsWith(wanted[0])) return false
  const indent = first.slice(0, first.length - wanted[0].length)
  if (indent.trim() !== '') return false
  return wanted.every((text, k) => start + k < lines.length
    && (text === '' ? lines[start + k].trim() === '' : lines[start + k] === indent + text))
}
