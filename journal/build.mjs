import { mkdir, readFile, writeFile, copyFile } from 'node:fs/promises'
import { Marked } from 'marked'
import hljs from 'highlight.js/lib/core'
import php from 'highlight.js/lib/languages/php'
import { stories } from './stories.mjs'

hljs.registerLanguage('php', php)
const repo = 'https://github.com/KaririCode-PHP/examples'
const guide = repo + '/blob/b3897358a8dd33b965db7d6a16357ad845cce268/field-guide/'
const output = 'dist/'
await mkdir(output, { recursive: true })
const files = {
  'style.css': 'style.css',
  'player.js': 'player.js',
  'svg.min.js': 'node_modules/@svgdotjs/svg.js/dist/svg.min.js',
  'sans.woff2': 'node_modules/@fontsource-variable/manrope/files/manrope-latin-wght-normal.woff2',
  'serif.woff2':
    'node_modules/@fontsource-variable/source-serif-4/files/source-serif-4-latin-wght-normal.woff2',
  'mono.woff2': 'node_modules/@fontsource/ibm-plex-mono/files/ibm-plex-mono-latin-500-normal.woff2',
}
for (const [name, file] of Object.entries(files)) await copyFile(file, output + name)
const licenses = [
  '@svgdotjs/svg.js/LICENSE.txt',
  '@fontsource-variable/manrope/LICENSE',
  '@fontsource-variable/source-serif-4/LICENSE',
  '@fontsource/ibm-plex-mono/LICENSE',
  'marked/LICENSE',
  'highlight.js/LICENSE',
]
await writeFile(
  output + 'licenses.txt',
  (
    await Promise.all(
      licenses.map(async (path) => path + '\n' + (await readFile('node_modules/' + path, 'utf8'))),
    )
  ).join('\n\n'),
)

const paths = {
  arrow: 'M5 12h14m-6-6 6 6-6 6',
  external: 'M5 19 19 5M6 5h13v13',
  play: 'M7 4v16l13-8Z',
  pause: 'M7 5v14M17 5v14',
  next: 'M6 5l9 7-9 7M19 5v14',
  prev: 'M18 5l-9 7 9 7M5 5v14',
  replay: 'M3 11a9 9 0 1 1 2 7M3 4v7h7',
  x: 'M6 6l12 12M6 18 18 6',
  expand: 'M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5',
  code: 'M7 7l-5 5 5 5m10-10 5 5-5 5M14 4l-4 16',
  list: 'M4 6h16M4 12h16M4 18h16',
  copy: 'M8 8h12v13H8zM4 16V4h12',
  check: 'M4 12l5 5L20 6',
  down: 'M6 9l6 6 6-6',
  chart: 'M3 5h6v6H3zM15 13h6v6h-6zM9 8h9v5',
}
const icon = (name) =>
  `<svg class="icon ${name}" aria-hidden="true" viewBox="0 0 24 24"><path d="${paths[name]}"/></svg>`
const button = (id, label, image) =>
  `<button id="${id}" title="${label}" aria-label="${label}">${icon(image)}</button>`
const escape = (s) => s.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')
for (const [i, story] of stories.entries()) {
  for (const events of Object.values(story.cases)) {
    for (const [a, b] of events) {
      if (!story.nodes[a] || !story.nodes[b] || Math.abs(a - b) !== 1)
        throw Error('Unsupported connection')
    }
  }
  const md = await readFile('../field-guide/articles/' + story.key + '.md', 'utf8')
  const sections = []
  const renderer = new Marked({
    renderer: {
      heading({ text, depth }) {
        const id = 'section-' + sections.length
        sections.push([id, text])
        return `<h${depth} id="${id}">${text}</h${depth}>`
      },
      code({ text, lang }) {
        const code = lang === 'php' ? hljs.highlight(text, { language: 'php' }).value : escape(text)
        return `<div class="snippet"><div>${lang === 'php' ? 'PHP · ' + story.key + '.php' : 'Terminal'}<button class="copy">${icon('copy')} Copiar</button></div><pre tabindex="0"><code>${code}</code></pre></div>`
      },
      table(token) {
        return (
          '<div class="table-scroll">' + this.constructor.prototype.table.call(this, token) + '</div>'
        )
      },
    },
  })
  const article = renderer.parse(
    md
      .slice(md.indexOf('\n\n', md.indexOf('**')))
      .trim()
      .replaceAll('](../', '](' + guide)
      .replace(/\]\((\w+)\.md\)/g, (_, key) => '](' + stories.find((s) => s.key === key).file + ')'),
  )
  const cases = Object.keys(story.cases)
  const page = `<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${story.title} · KaririCode Engineering Journal</title>
<meta name="description" content="${story.deck}">
<meta property="og:title" content="${story.title}"><meta property="og:description" content="${story.deck}">
<meta property="og:type" content="article"><meta property="og:locale" content="pt_BR">
<link rel="stylesheet" href="style.css">
<script defer src="svg.min.js"></script><script defer src="player.js"></script>
</head><body>
<a class="skip" href="#artigo">Pular para o texto</a>
<header><div class="wrap">
<a class="brand" href="index.html"><svg aria-hidden="true" width="36" height="36" viewBox="0 0 36 36"><path fill="currentColor" d="M2 3h8v30H2zM12 17 24 3h10L21 18l13 15H24L12 19z"/><path fill="#04a184" d="m20 18 8-9h6l-8 9 8 9h-6z"/></svg>KaririCode</a>
<span class="journal">Engineering Journal</span>
<nav><a href="#edicoes">${icon('list')}Artigos</a><a class="repo" href="${repo}/tree/main/field-guide">GitHub ${icon('external')}</a></nav>
</div></header>
<main class="wrap">
<div class="intro">
<div class="eyebrow">Nº 0${i + 1} <b>/</b> ${story.category} <b>·</b> ${story.tag}</div>
<h1>${story.title}</h1><p>${story.deck}</p>
</div>
<section id="diagram" aria-label="Diagrama interativo">
<div class="panel-head"><strong>${icon('chart')} Fluxo interativo</strong>
<label class="selector"><span>Cenário</span><select id="scenario" aria-label="Cenário">${cases.map((c) => `<option>${c}</option>`).join('')}</select>${icon('down')}</label>
${button('expand', 'Ampliar diagrama', 'expand')}</div>
<div class="scene"><div id="board" aria-hidden="true"></div>
<div id="targets" role="group" aria-label="Inspecionar componentes"></div>
<div id="detail" hidden><strong></strong><p></p>${button('close', 'Fechar detalhes', 'x')}</div>
</div>
<div class="playback">
<button id="play" aria-label="Reproduzir">${icon('play')}${icon('pause')}${icon('replay')}</button>
${button('prev', 'Etapa anterior', 'prev')}${button('next', 'Próxima etapa', 'next')}
<output id="count"></output><div id="steps" role="group" aria-label="Ir para uma etapa"></div>
<button id="speed" title="Mudar velocidade" aria-label="Mudar velocidade">1×</button>
</div>
<div class="caption" aria-live="polite" aria-atomic="true"><span id="event"></span><div><strong id="action"></strong><p id="explanation"></p></div></div>
<noscript><p>Ative o JavaScript para animar os caminhos. A sequência completa está disponível abaixo.</p></noscript>
</section>
<details class="scope"><summary>Simulação arquitetural · O que o exemplo executa? ${icon('down')}</summary>
<p>${story.scope}</p><p>O tempo da animação é didático. Selecione um componente para conhecer sua responsabilidade.</p>
${cases.map((c) => `<h3>${c}</h3><ol>${story.cases[c].map(([a, b, msg, act, desc]) => `<li><b>${story.nodes[a][1]} → ${story.nodes[b][1]} · ${msg}</b><br>${act}. ${desc}</li>`).join('')}</ol>`).join('')}</details>
<div class="reading" id="artigo">
<aside><div><h3>Neste artigo</h3>${sections.map(([id, t]) => `<a href="#${id}">${t}</a>`).join('')}
<a class="source" href="${guide}demo/${story.key}.php">${icon('code')} Ver código PHP ${icon('external')}</a></div></aside>
<article>${article}</article></div>
<section id="edicoes"><h2>Guia de campo</h2>
<div class="cards">${stories.map((s, j) => `<a href="${s.file}" ${i === j ? 'aria-current="page"' : ''}><small>0${j + 1} / ${s.category}</small><strong>${s.title}</strong><span>${s.tag}${icon('arrow')}</span></a>`).join('')}</div></section>
</main><footer class="wrap"><a href="https://kariricode.org">KaririCode</a><span>Engineering Journal</span><a href="licenses.txt">Licenças</a></footer>
<script id="story" type="application/json">${JSON.stringify(story).replaceAll('<', '\\u003c')}</script>
</body></html>`
  await writeFile(output + story.file, page)
}
