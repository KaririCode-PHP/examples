import { readFileSync } from 'node:fs'
import { compile } from './visualizer/index.mjs'
import { hydrateCheckoutEvidence } from './checkout-journey-evidence.mjs'

const readJson = (file) => JSON.parse(readFileSync(new URL(file, import.meta.url), 'utf8'))
const difficulties = new Set(['introductory', 'intermediate', 'advanced'])
const slug = /^[a-z][a-z0-9-]*$/

export function validateEditions(entries) {
  if (!Array.isArray(entries) || !entries.length) throw Error('Empty Journal editions')
  const keys = new Set()
  for (const entry of entries) {
    if (!entry || typeof entry.key !== 'string' || !slug.test(entry.key) || keys.has(entry.key) ||
      ['featured', 'interactive', 'lab'].some((flag) => typeof entry[flag] !== 'boolean') ||
      !difficulties.has(entry.difficulty) || !Array.isArray(entry.related) || entry.related.length > 3 ||
      new Set(entry.related).size !== entry.related.length) {
      throw Error('Invalid or duplicate Journal edition: ' + entry?.key)
    }
    keys.add(entry.key)
  }
  for (const { key, related } of entries) {
    if (related.some((other) => other === key || !keys.has(other))) throw Error('Invalid related edition: ' + key)
  }
  return entries
}

function loadEdition(key) {
  const spec = readJson(key + '.json')
  if (spec.scopeNote !== 'checkout-retry-observations-v2') return spec
  return hydrateCheckoutEvidence(spec, readFileSync(new URL(
    '../field-guide/labs/checkout-recovery/results/journal-journey-002/jornada.jsonl', import.meta.url,
  ), 'utf8'))
}

export function editions(locale = 'en', entries = readJson('editions.json'), loadSpec = loadEdition) {
  if (!['en', 'pt-BR'].includes(locale)) throw Error('Unsupported Journal locale: ' + locale)
  return validateEditions(entries).map((entry, i) => {
    const spec = loadSpec(entry.key)
    const meta = spec?.meta?.[locale]
    if (spec?.key !== entry.key || !meta ||
      ['title', 'deck', 'category', 'tag'].some((name) => typeof meta[name] !== 'string' || !meta[name].trim()) ||
      (entry.interactive && (typeof meta.scope !== 'string' || !meta.scope.trim()))) {
      throw Error('Incomplete Journal metadata: ' + entry.key + ' (' + locale + ')')
    }
    if (entry.episodeId && (!slug.test(entry.episodeId) || !entry.interactive ||
      typeof meta.prompt !== 'string' || !meta.prompt.trim())) throw Error('Invalid decision episode: ' + entry.key)
    const { title, deck, category, tag, scope, prompt } = meta
    return {
      ...entry, title, deck, category, tag, scope, prompt,
      file: i ? entry.key + '.html' : 'index.html',
      ...(entry.interactive ? compile(spec, locale) : {}),
    }
  })
}
