// Admit only the observations covered by this one episode, not a benchmark.
export function hydrateCheckoutEvidence(spec, raw) {
  if (spec.scopeNote !== 'checkout-retry-observations-v2') throw Error('Missing checkout observation version')
  const rows = raw.trim().split('\n').map((line) => JSON.parse(line))
  const lost = rows.filter((row) => row.case === 'lost_response')
  const by = (expected) => {
    const candidates = lost.filter((row) => row.variant === expected)
    if (candidates.length !== 1) throw Error('Missing or duplicate checkout observation: ' + expected)
    const [r] = candidates
    if (r.status !== 'observed_as_expected' || r.final_stock !== 3 || r.receipts !== 1 ||
      r.outbox !== 1 || r.initial_response_bytes !== 0 || r.barrier !== 'after_commit_before_ack') {
      throw Error('Checkout observation no longer matches the episode: ' + expected)
    }
    return r
  }
  const a = by('A'), b = by('B'), c = by('C')
  if (a.http_retry !== 409 || b.http_retry !== 200 || c.http_retry !== a.http_retry ||
    a.automatic_receipt_recovery !== false || b.automatic_receipt_recovery !== true ||
    c.automatic_receipt_recovery !== false || a.operator_lookup !== false ||
    b.operator_lookup !== false || c.operator_lookup !== true) {
    throw Error('Checkout recovery claims no longer match the observations')
  }
  const step = (name) => {
    const candidates = rows.filter(row => row.variant === 'B' && row.case === name)
    if (candidates.length !== 1 || candidates[0].status !== 'observed_as_expected' ||
      candidates[0].final_stock !== 3 || candidates[0].receipts !== 1 || candidates[0].outbox !== 1) {
      throw Error('Missing or changed checkout case: ' + name)
    }
    return candidates[0]
  }
  const normal = step('normal'), before = step('before_commit'), changed = step('different_intent')
  if (normal.http?.join(',') !== '201' || normal.stock_before !== 5 ||
    before.http_retry !== 201 || before.initial_response_bytes !== 0 || before.barrier !== 'before_commit' ||
    changed.http?.join(',') !== '201,422,422,422,422') throw Error('Checkout transition claims changed')
  const resolved = JSON.stringify(spec)
    .replaceAll('{{status:created}}', String(normal.http[0]))
    .replaceAll('{{status:conflict}}', String(changed.http[1]))
    .replaceAll('{{status:reject}}', String(a.http_retry))
    .replaceAll('{{status:replay}}', String(b.http_retry))
  return JSON.parse(resolved)
}
