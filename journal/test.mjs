import { reconcileJournalEvidence } from './settlement-evidence.mjs'
import { hydrateCheckoutEvidence } from './checkout-journey-evidence.mjs'
import "./visualizer/test.mjs"
import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { resolve } from 'node:path'
import { chromium } from 'playwright'
import { editions, validateEditions } from './stories.mjs'
import { english } from './english.mjs'
import { verifyExcerpts } from './excerpts.mjs'
import { readdir } from 'node:fs/promises'

const allEditions = editions()
assert.equal(new Set(allEditions.map(e => e.episodeId)).size, allEditions.length,
  'each published edition needs a unique KC-JRN-SPEC-001 episode ID')
for (const locale of ['en', 'pt-BR']) {
  for (const entry of editions(locale)) {
    assert.ok(entry.episodeId && entry.prompt && entry.scope && entry.interactive,
      'each current edition needs a localized prediction, bounded scope and a flow: ' + entry.key)
  }
  const cases = Object.fromEntries(editions(locale).map(e => [e.key, Object.values(e.cases)]))
  const [normal, interrupted] = cases['checkout-confirmation']
  assert.equal(normal.at(-1)[2], 'HTTP 201')
  assert.equal(interrupted[1][2], locale === 'en' ? '0 HTTP bytes' : '0 bytes HTTP')
  const [repeat, changed] = cases['checkout-conflict']
  assert.equal(repeat.at(-1)[2], 'HTTP 200')
  assert.equal(changed.at(-1)[2], 'HTTP 422')
}
for (const locale of ['en', 'pt-BR']) {
  for (const { key, title, deck } of editions(locale)) {
    assert.ok(title.length >= 25 && title.length <= 60, `${locale} ${key}: portal title length`)
    assert.ok(deck.length >= 120 && deck.length <= 155, `${locale} ${key}: description length`)
    const words = deck.trim().split(/\s+/).length
    assert.ok(words >= 20 && words <= 70, `${locale} ${key}: visible introduction length`)
  }
}

const labs = allEditions.filter(({ lab }) => lab).map(({ key }) => key)
const plainEdition = { key: 'plain', interactive: false, featured: false, lab: false, difficulty: 'introductory', related: [] }
const plainMeta = { title: 'A short note', deck: 'No animation needed.', category: 'Notes', tag: 'Read' }
const [plain] = editions('en', [plainEdition], (key) => ({ key, meta: { en: plainMeta } }))
assert.equal(plain.interactive, false)
assert.equal(plain.nodes, undefined)
assert.throws(() => validateEditions([plainEdition, plainEdition]), /duplicate/)
assert.throws(() => validateEditions([{ ...plainEdition, related: ['missing'] }]), /related/)
assert.throws(() => editions('pt-BR', [plainEdition], (key) => ({ key, meta: { en: plainMeta } })), /metadata/)
const verifiedBlocks = (article) => [...article.matchAll(/^```(?:php|text)\n[\s\S]*?^```$/gm)]
  .map(([block]) => block)
for (const key of labs) {
  const source = await readFile(`../field-guide/articles/${key}.md`, 'utf8')
  const blocks = verifiedBlocks(source)
  assert.equal(blocks.length, 2, key)
  const translation = await readFile(`articles/en/${key}.md`, 'utf8')
  assert.deepEqual(verifiedBlocks(english(key, source, translation)), blocks, key)
  for (const locale of ['en', 'pt-BR']) {
    const file = editions(locale).find((story) => story.key === key).file
    const rendered = await readFile(`dist/${locale === 'en' ? '' : 'pt-br/'}${file}`, 'utf8')
    assert.equal((rendered.match(/<h1[\s>]/g) ?? []).length, 1, `${locale}: ${key}`)
  }
}

// KC-JRN-SPEC-001: PHP shown in an article is part of the linked source, the same in both languages.
for (const file of await readdir('articles/en')) {
  const en = await readFile('articles/en/' + file, 'utf8')
  const phpBlocks = md => [...md.matchAll(/^```php\n[\s\S]*?^```$/gm)].map(([block]) => block)
  verifyExcerpts(en, '..', 'en/' + file)
  const pt = await readFile('articles/pt-br/' + file, 'utf8').catch(() => null)
  if (pt !== null) {
    verifyExcerpts(pt, '..', 'pt-br/' + file)
    assert.deepEqual(phpBlocks(pt), phpBlocks(en), file + ': PHP excerpts must match in EN and PT-BR')
  }
}
for (const key of ['checkout-confirmation', 'checkout-conflict', 'checkout-recovery']) {
  const md = await readFile(`articles/en/${key}.md`, 'utf8')
  assert.ok(verifyExcerpts(md, '..', key) > 0, key + ': shows the PHP that changes the behavior')
  assert.throws(() => verifyExcerpts(md.replace(/^(```php\n.*)$/m, '$1 '), '..', key), /verbatim/,
    key + ': an edited excerpt must be rejected')
}

const recoverySnippets = []
for (const locale of ['en','pt-BR']) {
  const md = await readFile(`articles/${locale.toLowerCase()}/checkout-recovery.md`, 'utf8')
  recoverySnippets.push([...md.matchAll(/^```sh\n[\s\S]*?^```$/gm)].map(([block]) => block))
  const prefix = locale === 'en' ? '' : 'pt-br/'
  const page = await readFile(`dist/${prefix}checkout-recovery.html`, 'utf8')
  assert.match(page, /git checkout --detach [a-f0-9]{40}/)
  assert.ok(!page.includes('{{examples-revision}}'))
  assert.ok(page.includes('/field-guide/labs/checkout-recovery/src/Checkout.php'))
  assert.match(page, /href="index.html">/)
  assert.ok(page.includes('php tests/busy.php kariri'))
  assert.match(page, /data-journal-episode="resposta-perdida"/)
  assert.match(page, /id="story"/)
  assert.match(page, /id="diagram"/)
  assert.match(page, /HTTP 200/)
  assert.match(page, /HTTP 409/)
  assert.match(page, /composer test:journey/)
  assert.ok(!page.includes('{{status:'))
  const recovery = editions(locale).find(({key}) => key === 'checkout-recovery')
  assert.equal(recovery.episodeId, 'resposta-perdida')
  const [a, b, c] = Object.values(recovery.cases)
  assert.equal(a.at(-1)[2], 'HTTP 409')
  assert.equal(b.at(-1)[2], 'HTTP 200')
  assert.equal(c.at(-3)[2], 'HTTP 409')
  assert.equal(c.at(-1)[0], 2)
  assert.equal(c.at(-1)[1], 3)
}
assert.equal(recoverySnippets[0].length, 3)
assert.deepEqual(...recoverySnippets)
const recoveryEvidence = await readFile('../field-guide/labs/checkout-recovery/results/journal-journey-002/jornada.jsonl', 'utf8')
const recoverySpec = JSON.parse(await readFile('checkout-recovery.json', 'utf8'))
assert.throws(() => hydrateCheckoutEvidence(recoverySpec, recoveryEvidence
  .replace('"http_retry":200', '"http_retry":409')), /claims no longer match/)

const stockEvidence = (await readFile('../labs/orm-stock-reservation/evidence/last-unit/observations.jsonl', 'utf8'))
  .trim().split('\n').map(line => JSON.parse(line))
const stockProtocol = JSON.parse(await readFile('../labs/orm-stock-reservation/evidence/last-unit/protocol.json', 'utf8'))
assert.deepEqual(stockEvidence.map(row => row.case), stockProtocol.cases)
const stockSnippets = []
for (const locale of ['en', 'pt-BR']) {
  const scene = editions(locale).find(({key}) => key === 'stock-last-unit')
  const rendered = await readFile('dist/' + (locale === 'en' ? '' : 'pt-br/') + scene.file, 'utf8')
  const md = await readFile('articles/' + locale.toLowerCase() + '/stock-last-unit.md', 'utf8')
  stockSnippets.push(md.match(/^```sh\n[\s\S]*?^```$/m)?.[0])
  assert.match(rendered, /data-journal-episode="stock-last-unit"/)
  assert.match(rendered, /out_of_stock/)
  assert.match(rendered, /replayed/)
  assert.match(rendered, /verify-concurrency.php --same-key/)
  assert.ok(!md.includes('git clone'))
  assert.deepEqual(Object.values(scene.cases).map(steps => steps.at(-1)[2]), stockEvidence.map(row => row.second))
}
assert.ok(stockSnippets[0])
assert.deepEqual(...stockSnippets)


const settlementRoot = '../field-guide/labs/settlement-reconciliation/'
const settlementContract = await readFile(settlementRoot + 'contract.json', 'utf8')
const settlementRaw = await readFile(settlementRoot + 'evidence/results.jsonl', 'utf8')
const projected = reconcileJournalEvidence(settlementContract, settlementRaw)
assert.equal(projected.protocol, await readFile(settlementRoot + 'evidence/journal-protocol.json', 'utf8'))
assert.equal(projected.record, await readFile(settlementRoot + 'evidence/journal-protocol.sha256', 'utf8'))
assert.equal(projected.rows, await readFile(settlementRoot + 'evidence/journal-observations.jsonl', 'utf8'))
assert.throws(() => reconcileJournalEvidence(settlementContract + ' ', settlementRaw), /different contract/)
assert.throws(() => reconcileJournalEvidence(settlementContract, settlementRaw.replace('"result":"pass"', '"result":"fail"')), /recorded cases/)
const settlement = projected.rows.trim().split('\n').map(line => JSON.parse(line))
const [totals, before, after] = settlement
assert.equal(totals.matched_net_minor + totals.review_net_minor, totals.net_minor)
assert.deepEqual([before.checkpoint_before_resume, after.checkpoint_before_resume], [2, 4])
assert.deepEqual([before.checkpoint_after_resume, after.checkpoint_after_resume], [6, 6])
for (const locale of ['en', 'pt-BR']) {
  const s = editions(locale).find(({key}) => key === 'settlement-reconciliation')
  const cases = Object.values(s.cases)
  const pattern = locale === 'en' ? 'Resume from ' : 'Retomar do cursor '
  assert.deepEqual(cases.map(steps => steps.at(-2)[2]), [before, after].map(r => pattern + r.checkpoint_before_resume))
  assert.deepEqual(cases.map(steps => steps.at(-1)[2]), [before, after].map(r => 'Cursor ' + r.checkpoint_after_resume))
  const page = await readFile('dist/' + (locale === 'en' ? '' : 'pt-br/') + s.file, 'utf8')
  assert.match(page, /data-journal-episode="settlement-reconciliation"/)
  assert.match(page, /php cli.php inspect recon.sqlite BATCH-01/)
  assert.match(page, /negative-control\.log/)
}

const catalog = JSON.parse(await readFile('evidence/catalog-stale-price.json', 'utf8'))
const { control_without_precondition: blind, guarded_with_if_match: guarded, exported_openapi: contract } = catalog.observed
assert.equal(blind.first_status, guarded.first_status)
assert.equal(blind.final_price, guarded.final_price)
assert.deepEqual(contract, { operation_id: 'books.update', if_match_documented: true, response_412_documented: true })
const catalogBlocks = []
for (const locale of ['en', 'pt-BR']) {
  const scene = editions(locale).find(({key}) => key === 'catalog-stale-price')
  const [unconditional, conditional] = Object.values(scene.cases)
  const units = locale === 'en' ? 'cents' : 'centavos'
  assert.deepEqual(unconditional.slice(1).map(step => step[3]), [
    'HTTP ' + blind.first_status, 'HTTP ' + blind.stale_status, blind.price_after_stale + ' ' + units,
  ])
  assert.deepEqual(conditional.slice(1).map(step => step[3]), [
    'HTTP ' + guarded.first_status, 'HTTP ' + guarded.stale_status, guarded.price_after_stale + ' ' + units,
    'HTTP ' + guarded.refresh_status, guarded.final_price + ' ' + units,
  ])
  const page = await readFile('dist/' + (locale === 'en' ? '' : 'pt-br/') + scene.file, 'utf8')
  const md = await readFile('articles/' + locale.toLowerCase() + '/catalog-stale-price.md', 'utf8')
  assert.match(page, /data-journal-episode="catalog-stale-price"/)
  assert.match(page, /If-Match/)
  const block = md.match(/^```sh\n([\s\S]*?)^```$/m)?.[1]
  assert.ok(block?.includes('revision=' + catalog.source.commit))
  assert.ok(block?.includes('php ../tools/catalog-edit-probe.php'))
  assert.ok(md.includes('/actions/runs/' + catalog.source.run + '/job/' + catalog.source.job))
  catalogBlocks.push(block)
}
assert.deepEqual(...catalogBlocks)

// The tutorials that the portal shows: both languages, and links that lead to a page of the Journal.
const tutorials = JSON.parse(await readFile('dist/tutorials.json', 'utf8'))
const pages = new Set(tutorials.flatMap(({ url, chapters }) => [url, ...chapters.map((chapter) => chapter.url)]))
for (const locale of ['en', 'pt-BR']) {
  for (const { key } of editions(locale)) pages.add(`${locale === 'en' ? '' : '/pt-br'}/journal/${key}/`)
}
assert.equal(tutorials.length % 2, 0)
const links = [...JSON.stringify(tutorials).matchAll(/href=\\"([^"\\]+)/g)].map(([, href]) => href)
assert.ok(links.length > 0)
for (const href of links) assert.ok(href.startsWith('https://') || pages.has(href), `${href} is not a page of the Journal`)

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH })
try {
  for (const width of [1280, 390]) {
    const page = await browser.newPage({
      viewport: { width, height: 900 },
      reducedMotion: width === 390 ? 'reduce' : 'no-preference',
    })
    page.setDefaultTimeout(3500)
    const errors = []
    page.on('pageerror', (e) => {
      console.error(e)
      errors.push(e.message)
    })
    await page.route('**/*', (route) => {
      const url = new URL(route.request().url())
      assert.equal(url.origin, 'https://journal.test')
      return route.fulfill({ path: resolve('dist', '.' + url.pathname) })
    })
    for (const locale of ['en', 'pt-BR'])
      for (const story of editions(locale)) {
        const prefix = locale === 'en' ? '' : 'pt-br/'
        await page.goto('https://journal.test/' + prefix + story.file)
        await page.evaluate(() => document.fonts.ready)
        assert.equal(await page.getAttribute('html', 'lang'), locale)
        assert.deepEqual(errors, [])
        if (process.env.CAPTURE && story.key === 'checkout')
          await page.screenshot({ path: '/tmp/journal' + width + '.png' })
        if (story.lab) {
          const runLink = page.locator('a.run-link')
          assert.equal(await runLink.getAttribute('href'), '#executar-exemplo')
          await runLink.click()
          const lab = page.locator('#executar-exemplo')
          assert.match(await lab.locator('code').textContent(), /git checkout --detach [a-f0-9]{40}/)
          assert.match(await lab.locator('code').textContent(), new RegExp('php demo/' + story.key))
          await lab.locator('button.copy').click()
          await page.waitForFunction(() => /^(Copied|Copiado|Selected|Selecionado)$/.test(document.querySelector('#executar-exemplo button.copy').textContent))
        }
        assert.ok(await page.locator('#edicoes .cards a').count() <= 3)
        if (!story.interactive) {
          assert.equal(await page.locator('#diagram').count(), 0)
          assert.equal(await page.locator('script[src$="svg.min.js"]').count(), 0)
          assert.deepEqual(errors, [])
          continue
        }
        assert.equal(await page.locator('#targets button').count(), story.nodes.length)
        for (const [name, steps] of Object.entries(story.cases)) {
          await page.selectOption('#scenario', name)
          for (const [i, step] of steps.entries()) {
            if (i) await page.click('#next')
            assert.equal(await page.textContent('#action'), step[3])
            assert.equal(await page.textContent('#event'), step[2])
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width)
          }
          await page.click('#prev')
          await page.locator('#steps button').first().click()
          await page.click('#play')
          await page.waitForTimeout(120)
          await page.click('#play')
          assert.equal(await page.getAttribute('#play', 'data-mode'), 'play')
        }
        if (width === 1280 && story.key === 'checkout') {
          await page.selectOption('#scenario', Object.keys(story.cases)[0])
          await page.locator('#steps button').nth(3).click()
          const packet = page.locator('[data-packet=lost]')
          await page.click('#speed')
          await page.click('#speed')
          assert.equal(await page.getByRole('button', { name: /Change speed 2×|Mudar velocidade 2×/ }).count(), 1)
          await page.click('#play')
          await page.waitForTimeout(1300)
          await page.click('#play')
          const progress = await packet.evaluate((el) => el.getCTM().e / el.ownerSVGElement.getCTM().a)
          assert.ok(progress > 218 && progress < 282)
          await page.locator('#steps button').last().click()
          await page.click('#play')
          await page.waitForSelector('[data-mode=replay]')
          await page.click('#play')
          assert.equal(await page.textContent('#event'), 'POST /orders')
          await page.click('#play')
        }
        if (process.env.CAPTURE && story.key === 'checkout-recovery' && locale === 'pt-BR') {
          await page.selectOption('#scenario', Object.keys(story.cases)[1])
          await page.locator('#steps button').last().click()
          await page.screenshot({ path: '/tmp/journal-episode-' + width + '.png', fullPage: false })
        }
        await page.click('#expand')
        await page.locator('#targets button').first().click()
        assert.equal(await page.textContent('#detail p'), story.nodes[0][3])
        await page.keyboard.press('Escape')
        await page.keyboard.press('Escape')
        assert.equal(await page.isVisible('#detail'), false)
        assert.deepEqual(errors, [])
        console.log(story.key, width, 'OK')
      }
    await page.close()
  }
} finally {
  await browser.close()
}
