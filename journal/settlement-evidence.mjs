import { createHash } from 'node:crypto'

const hash = bytes => createHash('sha256').update(bytes).digest('hex')
const asJson = value => JSON.stringify(value, null, 2) + '\n'

// Keep the lab's recorded contract and output unchanged. This is a lossless
// projection into the Journal evidence schema, not a new run or a new oracle.
export function reconcileJournalEvidence(contract, raw) {
  const source = JSON.parse(contract)
  const [header, ...observed] = raw.trim().split('\n').map(line => JSON.parse(line))
  const original = hash(contract)
  if (source.id !== 'KC-EX-R08' || header?.contract_sha256 !== original) {
    throw Error('Settlement evidence belongs to a different contract')
  }
  const ids = source.cases.map(({ id }) => id)
  if (new Set(ids).size !== ids.length || ids.some(id => !/^B[0-9]{2}$/.test(id)) ||
    observed.length !== ids.length || observed.some((row, i) => row.case !== ids[i] || row.result !== 'pass')) {
    throw Error('Settlement evidence does not match the recorded cases')
  }
  const projected = observed.map(row => ({
    ...row, case: row.case.toLowerCase(), status: 'observed_as_expected', original_case: row.case,
  }))
  const protocol = asJson({
    cases: ids.map(id => id.toLowerCase()),
    source_contract_sha256: original,
    source_observations_sha256: hash(raw),
    scope: source.scope,
    description: 'Projection of the frozen KC-EX-R08 contract and recorded test output; not a fresh run.',
  })
  return {
    protocol,
    record: hash(protocol) + '\n',
    rows: projected.map(row => JSON.stringify(row)).join('\n') + '\n',
  }
}
