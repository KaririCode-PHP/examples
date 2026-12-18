import { mkdir, readFile, writeFile, copyFile } from 'node:fs/promises'
import { execFileSync } from 'node:child_process'
import { Marked } from 'marked'
import hljs from 'highlight.js/lib/core'
import php from 'highlight.js/lib/languages/php'
import { english } from './english.mjs'
import { editions } from './stories.mjs'

hljs.registerLanguage('php', php)
const repo = 'https://github.com/KaririCode-PHP/examples'
const revision = execFileSync('git', ['rev-parse', 'HEAD'], { encoding: 'utf8' }).trim()
if (!/^[0-9a-f]{40}$/.test(revision)) throw Error('Expected a pinned Examples revision')
const guide = repo + '/blob/' + revision + '/field-guide/'
const output = 'dist/'
await mkdir(output, { recursive: true })
const files = {
  'style.css': 'style.css',
  'player.js': 'player.js',
  'copy.js': 'copy.js',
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
const escape = (s) => s.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#39;')
const catalog = []
for (const locale of ['en', 'pt-BR']) {
  const pt = locale === 'pt-BR'
  const folder = pt ? 'pt-br/' : ''
  const assets = pt ? '../' : ''
  await mkdir(output + folder, { recursive: true })
  const stories = editions(locale)
  const t = (en, br) => (pt ? br : en)
  for (const [i, story] of stories.entries()) {
    const md = story.lab ? await readFile('../field-guide/articles/' + story.key + '.md', 'utf8') : null
    const translated = pt && md ? null : await readFile('articles/' + locale.toLowerCase() + '/' + story.key + '.md', 'utf8')
    const articleText = pt && md
      ? md.replace(/^# .*\n\n\*\*[^\n]+\*\*\n\n/, '').trim()
      : md ? english(story.key, md, translated) : translated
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
          return `<div class="snippet"><div>${lang === 'php' ? 'PHP · ' + story.key + '.php' : 'Terminal'}<button type="button" class="copy" hidden>${icon('copy')} ${t('Copy', 'Copiar')}</button></div><pre tabindex="0"><code>${code}</code></pre></div>`
        },
        table(token) {
          return (
            '<div class="table-scroll">' + this.constructor.prototype.table.call(this, token) + '</div>'
          )
        },
      },
    })
    const article = renderer.parse(
      articleText
        .replaceAll('{{examples-revision}}', revision)
        .replaceAll('](../', '](' + guide)
        .replace(/\]\(([a-z0-9-]+)\.md\)/g, (_, key) => {
          const target = stories.find((item) => item.key === key)
          if (!target) throw Error('Unresolved Journal article: ' + key)
          return '](' + target.file + ')'
        }),
    )
    const cases = Object.keys(story.cases ?? {})
    const diagram = story.interactive ? `<section id="diagram" aria-label="${t('Interactive diagram', 'Diagrama interativo')}">
<div class="panel-head"><strong>${icon('chart')} ${t('Interactive flow', 'Fluxo interativo')}</strong>
<label class="selector"><span>${t('Scenario', 'Cenário')}</span><select id="scenario" aria-label="${t('Scenario', 'Cenário')}">${cases.map((c) => `<option>${c}</option>`).join('')}</select>${icon('down')}</label>
${button('expand', t('Expand diagram', 'Ampliar diagrama'), 'expand')}</div>
<div class="scene"><div id="board" aria-hidden="true"></div>
<div id="targets" role="group" aria-label="${t('Inspect components', 'Inspecionar componentes')}"></div>
<div id="detail" hidden><strong></strong><p></p>${button('close', t('Close details', 'Fechar detalhes'), 'x')}</div>
</div>
<div class="playback">
<button id="play" aria-label="${t('Play', 'Reproduzir')}">${icon('play')}${icon('pause')}${icon('replay')}</button>
${button('prev', t('Previous step', 'Etapa anterior'), 'prev')}${button('next', t('Next step', 'Próxima etapa'), 'next')}
<output id="count"></output><div id="steps" role="group" aria-label="${t('Jump to step', 'Ir para uma etapa')}"></div>
<span hidden id="speed-label">${t('Change speed', 'Mudar velocidade')}</span>
<button id="speed" title="${t('Change speed', 'Mudar velocidade')}" aria-labelledby="speed-label speed">1×</button>
</div>
<div class="caption" aria-live="polite" aria-atomic="true"><span id="event"></span><div><strong id="action"></strong><p id="explanation"></p></div></div>
<noscript><p>${t('Enable JavaScript to animate the paths. The full sequence is available below.', 'Ative o JavaScript para animar os caminhos. A sequência completa está disponível abaixo.')}</p></noscript>
</section>
<details class="scope"><summary>${t('Architecture simulation · What does the example run?', 'Simulação arquitetural · O que o exemplo executa?')} ${icon('down')}</summary>
<p>${t('Timing is illustrative. Select a component to explore its responsibility.', 'O tempo da animação é didático. Selecione um componente para conhecer sua responsabilidade.')}</p>
${cases.map((c) => `<h3>${c}</h3><ol>${story.cases[c].map(([a, b, msg, act, desc]) => `<li><b>${story.nodes[a][1]} → ${story.nodes[b][1]} · ${msg}</b><br>${act}. ${desc}</li>`).join('')}</ol>`).join('')}</details>` : ''
    const page = `<!doctype html>
<html lang="${locale}"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${escape(story.title)} · KaririCode Engineering Journal</title>
<meta name="description" content="${escape(story.deck)}">
<meta property="og:title" content="${escape(story.title)}"><meta property="og:description" content="${escape(story.deck)}">
<meta property="og:type" content="article"><meta property="og:locale" content="${pt ? 'pt_BR' : 'en_US'}">
<link rel="stylesheet" href="${assets}style.css">
<script defer src="${assets}copy.js"></script>
${story.interactive ? `<script defer src="${assets}svg.min.js"></script><script defer src="${assets}player.js"></script>` : ''}
</head><body>
<a class="skip" href="#artigo">${t('Skip to article', 'Pular para o texto')}</a>
<header><div class="wrap">
<a class="brand" href="index.html"><svg aria-hidden="true" width="36" height="36" viewBox="0 0 36 36"><path fill="currentColor" d="M2 3h8v30H2zM12 17 24 3h10L21 18l13 15H24L12 19z"/><path fill="#04a184" d="m20 18 8-9h6l-8 9 8 9h-6z"/></svg>KaririCode</a>
<span class="journal">Engineering Journal</span>
<nav><a hreflang="${pt ? 'en' : 'pt-BR'}" href="${pt ? '../' : 'pt-br/'}${story.file}">${pt ? 'EN' : 'PT-BR'}</a><a href="#edicoes">${icon('list')}${t('Articles', 'Artigos')}</a><a class="repo" href="${repo}/tree/main/field-guide">GitHub ${icon('external')}</a></nav>
</div></header>
<main class="wrap">
<div class="intro">
<div class="eyebrow">Nº 0${i + 1} <b>/</b> ${escape(story.category)} <b>·</b> ${escape(story.tag)}</div>
<h1>${escape(story.title)}</h1><p>${escape(story.deck)}</p>
${story.lab ? `<a class="run-link" href="#executar-exemplo">${t('Run this example', 'Execute este exemplo')}</a>` : ''}
${story.key === 'checkout' ? `<p class="challenge">${t('The purchase was committed, but the response never arrived. Before you play, what do you expect on the retry?', 'A compra foi gravada, mas a resposta não chegou. Antes de apertar Play, o que você espera da segunda tentativa?')}</p>` : ''}
${story.episodeId ? `<p class="challenge" data-journal-episode="${escape(story.episodeId)}">${escape(story.prompt)}</p>` : ''}
${story.interactive ? `<p class="scene-scope">${escape(story.scope)}</p>` : ''}
</div>
${diagram}
<div class="reading" id="artigo">
<aside><div><h3>${t('In this article', 'Neste artigo')}</h3>${sections.map(([id, t]) => `<a href="#${id}">${t}</a>`).join('')}
${story.lab ? `<a class="source" href="${guide}demo/${story.key}.php">${icon('code')} ${t('View PHP source', 'Ver código PHP')} ${icon('external')}</a>` : ''}</div></aside>
<article>${story.lab ? `<section class="lab-start" id="executar-exemplo">
<h2>${t('Run the verified example', 'Execute o exemplo verificado')}</h2>
<p>${t('Requires Git, PHP 8.4+, mbstring, PDO SQLite and Composer 2. The example uses a disposable local database.', 'Requer Git, PHP 8.4+, mbstring, PDO SQLite e Composer 2. O exemplo usa uma base local descartável.')}</p>
<div class="snippet"><div>Terminal<button type="button" class="copy" hidden>${icon('copy')} ${t('Copy', 'Copiar')}</button></div><pre tabindex="0"><code>git clone ${repo}.git kariricode-examples
cd kariricode-examples
git checkout --detach ${revision}
cd field-guide
composer install --no-plugins --no-scripts
php demo/${story.key}.php</code></pre></div>
</section>` : ''}${article}</article></div>
<section id="edicoes"><h2>${t('Continue learning', 'Continue aprendendo')}</h2>
<div class="cards">${story.related.map((key) => stories.find((item) => item.key === key)).map((item) => `<a href="${item.file}"><small>${escape(item.category)}</small><strong>${escape(item.title)}</strong><span>${escape(item.tag)}${icon('arrow')}</span></a>`).join('')}</div></section>
</main><footer class="wrap"><a href="https://kariricode.org">KaririCode</a><span>Engineering Journal</span><a href="${assets}licenses.txt">${t('Licenses', 'Licenças')}</a></footer>
${story.interactive ? `<script id="story" type="application/json">${JSON.stringify(story).replaceAll('<', '\\u003c')}</script>` : ''}
</body></html>`
    await writeFile(output + folder + story.file, page)
    const { key, title, deck, category, tag, file } = story
    catalog.push({
      key,
      title,
      deck,
      category,
      tag,
      file,
      locale,
      featured: story.featured,
      interactive: story.interactive,
      difficulty: story.difficulty,
      copyControls: true,
      revision,
      body: page.slice(page.indexOf('<div class="intro">'), page.indexOf('</main>')),
      story,
    })
  }
  await writeFile(output + 'catalog.json', JSON.stringify(catalog))
}
