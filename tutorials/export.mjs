// The tutorials as data, for the portal: the prose as HTML, and each block as what a reader does with it.
// journal/build.mjs writes it to dist/tutorials.json.
import { existsSync, readFileSync, readdirSync, statSync } from 'node:fs'
import { dirname, join, posix } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chapter } from './parse.mjs'

const here = dirname(fileURLToPath(import.meta.url))
const repository = 'https://github.com/KaririCode-PHP/examples'

/** The languages, by the folder of their texts. */
export const LOCALES = { en: 'en', 'pt-BR': 'pt-br' }

export const tutorialNames = () => readdirSync(here).filter((name) => existsSync(join(here, name, 'tutorial.json')))

export const manifest = (name) => JSON.parse(readFileSync(join(here, name, 'tutorial.json'), 'utf8'))

export const chapterFile = (index, slug) => `${index + 1}-${slug}.md`

/**
 * @param {string} revision the commit that the links to this repository point to
 * @param {(markdown: string) => string} html
 */
export async function exportTutorials(revision, html) {
  const all = []
  for (const name of tutorialNames()) {
    const { application, description, chapters } = manifest(name)
    for (const [locale, folder] of Object.entries(LOCALES)) {
      const read = async (file) => {
        const path = `tutorials/${name}/${folder}/${file}`
        const { title, lead, steps } = await chapter(join(here, '..', path))
        const prose = (text) => html(portalLinks(text, path, revision))
        return {
          title,
          lead: prose(lead),
          source: link(path, revision),
          steps: steps.map((step) => ({ title: step.title, blocks: step.blocks.map((block) => exported(block, prose)) })),
        }
      }
      all.push({
        name,
        locale,
        revision,
        application: link(application, revision),
        url: address(locale, name),
        description: description[locale],
        ...(await read('README.md')),
        chapters: await Promise.all(chapters.map(async ({ slug, description }, index) => ({
          slug,
          url: address(locale, `${name}/${slug}`),
          description: description[locale],
          ...(await read(chapterFile(index, slug))),
        }))),
      })
    }
  }
  return all
}

function exported({ at, ...block }, prose) {
  if (block.type === 'prose') return { type: 'prose', html: prose(block.text) }
  if (block.type !== 'edit') return block
  return { type: 'edit', path: block.path, places: block.places.map((place) => place.map(({ mark, text }) => mark + text).join('\n')) }
}

const address = (locale, path) => `${locale === 'en' ? '' : '/pt-br'}/journal/${path}/`

const link = (path, revision) => `${repository}/${statSync(join(here, '..', path)).isDirectory() ? 'tree' : 'blob'}/${revision}/${path}`

/** The links of a text of this repository, as the portal needs them: its own pages, and GitHub at the revision. */
export function portalLinks(markdown, from, revision) {
  return markdown.replace(/\]\((?!https?:|#)([^)#\s]+)(#[^)\s]*)?\)/g, (_, to, anchor = '') => {
    const path = posix.normalize(posix.join(posix.dirname(from), to))
    const article = /^journal\/articles\/(en|pt-br)\/([a-z0-9-]+)\.md$/.exec(path)
    const page = /^tutorials\/([a-z0-9-]+)\/(en|pt-br)\/(?:README|\d+-([a-z0-9-]+))\.md$/.exec(path)
    const locale = (folder) => Object.keys(LOCALES).find((name) => LOCALES[name] === folder)
    if (article) return `](${address(locale(article[1]), article[2])}${anchor})`
    if (page) return `](${address(locale(page[2]), [page[1], page[3]].filter(Boolean).join('/'))}${anchor})`
    return `](${link(path, revision)}${anchor})`
  })
}
