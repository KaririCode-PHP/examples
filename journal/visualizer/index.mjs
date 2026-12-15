// KaririCode Architecture Visualizer v1. Compile once per locale, before rendering.
export function compile(spec, locale = 'en') {
  const fail = (reason) => {
    throw Error(spec.key + ': ' + reason)
  }
  const text = (value) => {
    if (typeof value !== 'string' || !value.trim() || /[<>"]/.test(value))
      fail('Invalid text for ' + locale)
    return value
  }
  const tuple = (value) => {
    if (!Array.isArray(value) || value.length !== 3) fail('Missing translation for ' + locale)
    return value.map(text)
  }
  if (spec.version !== 1 || !/^[a-z][a-z0-9-]*$/.test(spec.key)) fail('Invalid version or key')
  const ids = Object.keys(spec.nodes)
  if (ids.length < 2 || ids.length > 5) fail('Expected two to five nodes')
  const nodes = ids.map((id) => {
    const type = spec.nodes[id].type ?? id
    if (!['client', 'server', 'database', 'broker', 'worker', 'sensor'].includes(type))
      fail('Unknown node ' + id)
    return [type, ...tuple(spec.nodes[id][locale])]
  })
  const events = new Map()
  for (const [id, event] of Object.entries(spec.events)) {
    const a = ids.indexOf(event.from),
      b = ids.indexOf(event.to)
    if (a < 0 || b < 0 || Math.abs(a - b) !== 1) fail('Unsupported connection ' + id)
    if (!['request', 'return', 'error', 'lost'].includes(event.kind)) fail('Unsupported kind ' + id)
    events.set(id, [a, b, ...tuple(event[locale]), event.kind])
  }
  const cases = Object.create(null)
  for (const { name, steps } of spec.scenarios) {
    const label = text(name[locale])
    if (cases[label] || !steps.length) fail('Duplicate or empty scenario')
    cases[label] = steps.map((id) => events.get(id) ?? fail('Unknown event ' + id))
  }
  if (!Object.keys(cases).length) fail('Missing scenarios')
  return { nodes, cases }
}
