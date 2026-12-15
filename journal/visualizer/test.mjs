import assert from 'node:assert/strict'
import {readFileSync} from 'node:fs'
import {compile} from './index.mjs'

const spec=JSON.parse(readFileSync(new URL('../checkout.json',import.meta.url)))
const structure=locale=>Object.values(compile(spec,locale).cases).map(steps=>
  steps.map(([from,to,,,,kind])=>[from,to,kind]))
assert.deepEqual(structure('en'),structure('pt-BR'))
for(const invalidate of [
  s=>delete s.events.submit.en,
  s=>s.events.submit.to='worker',
  s=>s.events.submit.kind='unknown',
  s=>s.scenarios[0].steps.push('unknown'),
  s=>s.scenarios.push(s.scenarios[0])
]){
  const invalid=structuredClone(spec)
  invalidate(invalid)
  assert.throws(()=>compile(invalid))
}
