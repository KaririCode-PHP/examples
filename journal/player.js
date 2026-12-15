'use strict'
const t = (en, pt) => (document.documentElement.lang.toLowerCase() === 'pt-br' ? pt : en)
const byId = (id) => document.getElementById(id)
const { nodes, cases } = JSON.parse(byId('story').textContent)
const canvas = SVG().addTo('#board').size('100%', '100%')
const reduced = matchMedia('(prefers-reduced-motion: reduce)')
const palette = {
  client: '#56ebce',
  server: '#72bfff',
  database: '#ad9aff',
  broker: '#ffc471',
  worker: '#66e5da',
  sensor: '#68efd2',
}
const diagram = byId('diagram')
let events, index, packet, route, length, frame, last, finished
let elapsed = 0
let rate = 1
const duration = 4200

function component(group, type) {
  const color = palette[type]
  const line = (d, width = 2) => group.path(d).fill('none').stroke({ color, width, linecap: 'round' })
  const slab = (y) => {
    const layer = group.group().translate(0, y)
    layer.path('M-36 0v13L0 30l36-17V0Z').fill('#11253d').stroke(color)
    layer.polygon('-36,0 0,-17 36,0 0,17').fill('#20334e').stroke(color)
    layer.polygon('-36,0 0,17 0,30 -36,13').fill(color).opacity(0.24)
    for (let x = 0; x < 3; x++)
      layer
        .circle(3)
        .center(-29 + x * 6, 10 + x * 3)
        .fill(color)
    layer.path('M9 19l20-10').stroke({ color, width: 2 })
  }
  group.ellipse(94, 32).center(0, 39).fill(color).opacity(0.09)
  if (type === 'database') {
    for (const y of [12, -8, -28]) {
      group
        .path('M-32 ' + y + 'v17a32 12 0 0 0 64 0v-17')
        .fill('#312f58')
        .stroke(color)
      group.ellipse(64, 23).center(0, y).fill('#49447b').stroke(color)
      group
        .circle(4)
        .center(19, y + 18)
        .fill(color)
    }
    group.ellipse(44, 13).center(0, -28).fill('none').stroke(color)
  } else if (type === 'client') {
    group.rect(73, 52).radius(5).center(0, -5).fill('#143c46').stroke({ color, width: 2 })
    group.rect(63, 41).center(0, -5).fill('#0b1b2c')
    line('M-21 -13l7 6 -7 6M-9 -1H4')
    group.polygon('-36,21 36,21 47,32 -47,32').fill('#276363').stroke(color)
    line('M-46 35H46M-7 28H7')
  } else if (type === 'sensor') {
    slab(8)
    line('M0 5V-18')
    group.circle(9).center(0, -18).fill(color)
    for (const r of [12, 21, 30]) line('M-' + r + ' -18a' + r + ' ' + r + ' 0 0 1 ' + 2 * r + ' 0')
  } else if (type === 'broker') {
    group.path('M-36 -23L0 -41 36 -23V18L0 37 -36 18Z').fill('#48352b').stroke(color)
    line('M-36 -23L0 -5 36 -23M0 -5V37', 1)
    for (let i = 0; i < 3; i++) {
      group.path('M-28 -23l28-14 28 14L0 -9Z').fill(color).opacity(0.12)
      line('M-27 ' + (i * 10 - 9) + 'l17 9M10 ' + i * 10 + 'l17 -9', 4)
    }
  } else {
    ;[9, -10, -29].forEach(slab)
    if (type === 'worker') line('M-12 -29l8 -5M-12 -29l8 5M12 -29l-8 -5M12 -29l-8 5')
    else line('M-10 -29l10 -5 10 5 -10 5Z')
  }
}

function draw() {
  const mobile = diagram.clientWidth < 670
  const width = mobile ? 330 : 1100
  const height = mobile ? nodes.length * 96 : 240
  const scene = document.querySelector('.scene')
  scene.style.aspectRatio = width + '/' + height
  scene.style.maxWidth = mobile ? '380px' : 'none'
  canvas.clear().viewbox(0, 0, width, height)
  const [from, to, , , , kind] = events[index]
  const color = ['error', 'lost'].includes(kind) ? '#ff887f' : kind === 'return' ? '#90c5ff' : '#52f3cd'
  diagram.style.setProperty('--signal', color)
  const pitch = (width - 240) / (nodes.length - 1)
  const positions = nodes.map((_, i) => (mobile ? [65, 48 + 96 * i] : [120 + i * pitch, 95]))
  for (let i = 1; i < nodes.length; i++) {
    for (const direction of [1, -1]) {
      const active = Math.max(from, to) === i && to - from === direction
      const [x, y] = positions[direction === 1 ? i - 1 : i]
      const link = canvas.group().translate(x, y)
      const start = mobile ? 28 : 52
      const end = (mobile ? 96 : pitch) - start
      const point = (offset) =>
        mobile ? [direction * 6, direction * offset] : [direction * offset, -direction * 8]
      const path = link
        .path('M' + point(start) + 'L' + point(end))
        .stroke({ width: 1.6, color: active ? color : '#415674', dasharray: active ? 'none' : '4 4' })
      link
        .polygon('0,0 -7,-4 -7,4')
        .fill(active ? color : '#586c85')
        .attr(
          'transform',
          'translate(' +
            point(end) +
            ') rotate(' +
            ((mobile ? 90 : 0) + (direction < 0 ? 180 : 0)) +
            ')',
        )
      if (active) {
        route = path
        length = path.length()
        if (kind === 'lost') {
          length *= 0.55
          const stop = path.pointAt(length)
          link.path('M-6 -6L6 6M-6 6L6 -6').stroke({ color, width: 3 }).translate(stop.x, stop.y)
        }
        packet = link.group().attr('data-packet', kind || 'request')
        for (const size of [30, 18, 10])
          packet
            .circle(size)
            .center(0, 0)
            .fill(color)
            .opacity(size === 10 ? 1 : size === 18 ? 0.3 : 0.12)
        packet.circle(5).center(0, 0).fill('#fff')
      }
    }
  }
  byId('targets').replaceChildren()
  nodes.forEach(([type, name, role, description], i) => {
    const [x, y] = positions[i]
    const g = canvas.group().translate(x, y)
    const art = g.group()
    component(art, type)
    if (mobile) art.attr('transform', 'scale(.55)')
    for (const [label, offset, size, fill] of [
      [name, 0, 17, '#f5f8ff'],
      [role, 23, 13, '#afbdd1'],
    ]) {
      g.plain(label)
        .font({ family: size === 17 ? 'Manrope' : 'Mono', size, weight: size === 17 ? 700 : 500 })
        .attr({
          x: mobile ? 58 : 0,
          y: (mobile ? -2 : 82) + offset,
          'text-anchor': mobile ? 'start' : 'middle',
        })
        .fill(fill)
    }
    const target = document.createElement('button')
    target.ariaLabel = t('Inspect ', 'Inspecionar ') + name
    target.style.cssText = mobile
      ? 'left:4%;width:92%;top:' + (i * 100) / nodes.length + '%;height:' + 100 / nodes.length + '%'
      : 'left:' + (x - 86) / 11 + '%;width:15.64%;top:14%;height:77%'
    target.onclick = () => {
      pause()
      const detail = byId('detail')
      detail.hidden = false
      detail.querySelector('strong').textContent = name
      detail.querySelector('p').textContent = description
      byId('close').onclick = () => {
        detail.hidden = true
        target.focus()
      }
      byId('close').focus()
    }
    byId('targets').append(target)
  })
  move()
}

function move() {
  const progress = reduced.matches ? 0.5 : 0.15 + Math.min(0.82, elapsed / duration)
  const point = route.pointAt(length * progress)
  packet.attr('transform', 'translate(' + point.x + ' ' + point.y + ')')
}
function state() {
  byId('play').dataset.mode = frame ? 'pause' : finished ? 'replay' : 'play'
  byId('play').ariaLabel = frame
    ? t('Pause', 'Pausar')
    : finished
      ? t('Replay', 'Repetir')
      : t('Play', 'Reproduzir')
}
function pause() {
  cancelAnimationFrame(frame)
  frame = null
  state()
}
function show(i) {
  byId('detail').hidden = true
  index = i
  elapsed = 0
  finished = false
  byId('count').textContent = [i + 1, events.length].map((n) => String(n).padStart(2, '0')).join(' / ')
  byId('prev').disabled = !i
  byId('next').disabled = i === events.length - 1
  Array.from(byId('steps').children).forEach((button, j) => {
    button.ariaCurrent = j === i ? 'step' : 'false'
    button.classList.toggle('done', j < i)
  })
  const [, , message, action, description] = events[i]
  byId('event').textContent = message
  byId('action').textContent = action
  byId('explanation').textContent = description
  state()
  draw()
}
function tick(now) {
  elapsed += Math.max(0, now - last) * rate
  last = now
  if (elapsed >= duration) {
    if (index === events.length - 1) {
      finished = true
      move()
      return pause()
    }
    show(index + 1)
  }
  move()
  frame = requestAnimationFrame(tick)
}
byId('play').onclick = () => {
  if (frame) return pause()
  byId('detail').hidden = true
  if (finished) show(0)
  last = performance.now()
  frame = requestAnimationFrame(tick)
  state()
}
byId('speed').onclick = () => {
  rate = new Map([
    [1, 1.5],
    [1.5, 2],
    [2, 0.5],
    [0.5, 1],
  ]).get(rate)
  byId('speed').textContent = rate + '×'
}
byId('prev').onclick = () => {
  pause()
  show(index - 1)
}
byId('next').onclick = () => {
  pause()
  show(index + 1)
}
byId('scenario').onchange = () => {
  pause()
  events = cases[byId('scenario').value]
  byId('steps').replaceChildren(
    ...events.map((event, i) => {
      const button = document.createElement('button')
      button.ariaLabel = button.title = i + 1 + ' · ' + event[3]
      button.onclick = () => {
        pause()
        show(i)
      }
      return button
    }),
  )
  show(0)
}
byId('expand').onclick = () => {
  const expanded = diagram.classList.toggle('expanded')
  byId('expand').title = byId('expand').ariaLabel = expanded
    ? t('Restore diagram', 'Restaurar diagrama')
    : t('Expand diagram', 'Ampliar diagrama')
  for (let root = diagram; root.parentElement && root !== document.body; root = root.parentElement) {
    for (const sibling of root.parentElement.children) {
      if (sibling === root) continue
      if (expanded && !sibling.inert) {
        sibling.inert = true
        sibling.dataset.visualizerInert = ''
      }
      if (!expanded && sibling.hasAttribute('data-visualizer-inert')) {
        sibling.inert = false
        delete sibling.dataset.visualizerInert
      }
    }
  }
}
document.addEventListener('keydown', (event) => {
  if (event.key === 'Escape') {
    if (!byId('detail').hidden) byId('close').click()
    else if (diagram.classList.contains('expanded')) byId('expand').click()
  }
})
document.addEventListener('visibilitychange', () => {
  if (document.hidden) pause()
})
byId('scenario').onchange()
new ResizeObserver(draw).observe(diagram)
for (const button of document.querySelectorAll('.copy')) {
  button.onclick = async () => {
    const code = button.closest('.snippet').querySelector('code')
    try {
      await navigator.clipboard.writeText(code.textContent)
      button.textContent = t('Copied', 'Copiado')
    } catch {
      window.getSelection().selectAllChildren(code)
      button.textContent = t('Selected', 'Selecionado')
    }
    setTimeout(() => (button.textContent = t('Copy', 'Copiar')), 2200)
  }
}
