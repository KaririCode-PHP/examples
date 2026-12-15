import { readFileSync } from 'node:fs'
import { compile } from './visualizer/index.mjs'
export function editions(locale = 'en') {
  return ['checkout', 'telemetry', 'workspace'].map((key, i) => {
    const spec = JSON.parse(readFileSync(new URL(key + '.json', import.meta.url)))
    return {
      key,
      file: i ? key + '.html' : 'index.html',
      ...spec.meta[locale],
      ...compile(spec, locale),
    }
  })
}
