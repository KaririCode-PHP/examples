import { createHash } from 'node:crypto'
import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import assert from 'node:assert/strict'

export function projectCatalogEvidence(protocolBytes, observed) {
  const protocol = JSON.parse(protocolBytes)
  const expectedCases = ['control_without_precondition', 'guarded_with_if_match']
  assert.deepEqual(protocol.cases, expectedCases)
  assert.deepEqual(observed, protocol.expected, 'HTTP observations differ from the frozen catalog protocol')
  const hash = createHash('sha256').update(protocolBytes).digest('hex')
  return {
    record: hash + '\n',
    rows: protocol.cases.map(name => JSON.stringify({
      case: name, status: 'observed_as_expected', ...observed[name],
    })).join('\n') + '\n',
  }
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const read = name => readFileSync(new URL('evidence/' + name, import.meta.url), 'utf8')
  const seed = JSON.parse(read('catalog-stale-price.json'))
  const bytes = read('catalog-protocol.json')
  assert.equal(JSON.parse(bytes).runtimeRevision, seed.source.commit, 'Catalog runtime revision differs from the observed source')
  const observed = process.argv[2] ? JSON.parse(readFileSync(process.argv[2], 'utf8')) : seed.observed
  const proof = projectCatalogEvidence(bytes, observed)
  if (process.env.WRITE_CATALOG_PROJECTION === '1') {
    process.stdout.write(JSON.stringify(proof))
  } else {
    assert.equal(proof.record, read('catalog-protocol.sha256'), 'Catalog protocol record differs')
    assert.equal(proof.rows, read('catalog-observations.jsonl'), 'Catalog observations differ from the checked-in projection')
    assert.throws(() => projectCatalogEvidence(bytes, {
      ...observed, guarded_with_if_match: { ...observed.guarded_with_if_match, stale_status: 200 },
    }), /differ from the frozen catalog protocol/)
    console.log('Catalog protocol SHA-256:', proof.record.trim())
    process.stdout.write(proof.rows)
  }
}
