# KaririCode Engineering Journal

A tutorial can pair a runnable PHP example with an interactive model.
The PHP demos verify domain behavior in SQLite; the model illustrates
the surrounding transport. English opens by default, and the PT-BR
switch preserves the article you are reading. The Documentation portal
renders the catalog and assets from a pinned Examples revision.

The build also writes `dist/tutorials.json`, with the texts and the blocks of the
[tutorials](../tutorials) for the portal.

## Editorial admission

Follow [KC-JRN-SPEC-001](https://github.com/KaririCode-PHP/documentation/blob/main/docs/journal/KC-JRN-SPEC-001.md) for new and changed editions. Each episode introduces the business rule, invites a prediction, shows the verified behavior, links runnable code and evidence, and states what would change the recommendation. Identify any alternatives that were not implemented or measured. A diagram is not evidence of network behavior, latency, or runtime guarantees.

Each edition needs a stable, unique `episodeId` and bilingual predictions in `meta.prompt`. Coordinate the corresponding journey entry in Documentation. The Journal test checks the current catalog; the portal build rejects unknown, duplicated or untranslated episodes.

## Add an edition

1. Add a stable key to [editions.json](editions.json) and a JSON file with the same key.
   Define `meta.en` and `meta.pt-BR` with title, deck, category and tag.
   Use no more than three related keys; use `featured` only for home highlights.
2. Set `lab: true` only when the Field Guide has a Portuguese article, runnable demo
   and assertions. In `articles/en/KEY.md`, insert `<!-- verified-sample -->` once.
   The builder inserts the same PHP and expected output as the Portuguese guide.
   The run command and source links use the exact Examples revision of the build.
3. Set `interactive: true` only when following a sequence aids understanding.
   Supply the localized scope note, nodes, events and scenarios, and distinguish
   simulated infrastructure from what the runnable example proves. A text-only
   edition uses `interactive: false` and loads no visualizer; if also `lab: false`,
   provide bodies in `articles/en/` and `articles/pt-br/`.
4. Run `npm test` here and `composer test` in Field Guide for labs.
   Browser coverage is driven by the editions catalog.

## KaririCode Architecture Visualizer v1

Import compile from visualizer/index.mjs and pass a reviewed JSON specification and locale (en or pt-BR). See [checkout.json](checkout.json). Nodes appear in insertion order. Use a unique node ID and an optional type for repeated server roles. Each locale defines a triple of name, role and description. Each event connects neighbors by ID, declares its kind and provides a localized triple of wire label, action and explanation. Scenarios reference ordered event IDs. The compiler validates the topology and produces the nodes and cases consumed by player.js. Use two to five nodes per linear view and one player per page. The renderer needs SVG.js, the controls in build.mjs and style.css.


O que precisa ficar gravado antes de responder a uma requisição ou confirmar uma mensagem?
Os três artigos do [guia de campo](../field-guide/README.md) exploram essa pergunta em escalas diferentes.

| Abra em dist | Compare | O que conferir no exemplo PHP |
| --- | --- | --- |
| index.html | Fluxo normal, resposta perdida e ACK perdido | [Um único débito e o preço original](../field-guide/demo/checkout.php) |
| telemetry.html | Lacuna de sequência e duplicata | [Um alerta na transição para quente](../field-guide/demo/telemetry.php) |
| workspace.html | Edição concorrente e revogação de acesso | [Versão e autorização na mesma escrita](../field-guide/demo/workspace.php) |

## Como explorar

Com Node.js 24, npm e PHP CLI, execute no diretório `journal`:

```sh
npm ci --ignore-scripts
npm run build
php -S 127.0.0.1:8080 -t dist
```

Abra [a compra](http://127.0.0.1:8080/pt-br/). Pause no timeout. Se o aplicativo abandonasse a
chave original, como o servidor saberia que o segundo pedido é uma repetição? Agora selecione
**ACK perdido**. A chave que protege o débito não identifica necessariamente a entrega.
Inspecione o worker para descobrir onde o consumidor precisa guardar a identidade do evento.

Use Tab e Enter para selecionar componentes ou etapas. Escape fecha os detalhes e a ampliação.
O reprodutor começa parado e respeita a preferência de redução de movimento. A seção
**Simulação arquitetural** contém todas as etapas mesmo com JavaScript desativado.

## Limites e decisões

O PHP executa os casos de domínio com SQLite. Os caminhos de rede, falhas de transporte,
outbox e confirmações do broker são modelos didáticos. Os intervalos de reprodução são
tempos de leitura. Para avaliar desempenho ou entrega real, faça medições independentes
com os adaptadores de produção e registre versões, carga, percentis e erros.

A [SVG.js](https://svgjs.dev/) fornece formas vetoriais e posições ao longo de caminhos.
Escolhemos essa biblioteca MIT para incluir apenas um script gráfico local e manter
os controles em HTML. [React Flow](https://reactflow.dev/examples/edges/animating-edges)
é uma opção para um editor de grafos com React. [Anime.js](https://animejs.com/documentation/svg/createmotionpath/)
também percorre caminhos SVG. Aqui o leitor percorre uma topologia editorial fixa.

## Como preparar uma edição

1. Siga o [checklist editorial](../field-guide/README.md#editorial-checklist).
   Edite os [artigos em português](../field-guide/articles) e o
   [texto em inglês](english.mjs) juntos. As duas versões devem expor o
   mesmo comportamento, os mesmos limites e uma falha conferível.
   Mantenha título, linha em negrito e texto separados por linhas vazias.
2. Confira o código e as saídas no guia. Ao alterar a demonstração, atualize a revisão
   de referência em build.mjs para o commit que contém a versão verificada.
3. No JSON da edição, descreva os componentes na ordem visual. Cada etapa liga vizinhos
   usando origem, destino, mensagem, ação, explicação e tipo opcional.
   Use return para resposta, error para rejeição recebida e lost para perda em trânsito.
   Declare no campo scope toda infraestrutura acrescentada ao exemplo.
4. Execute os testes abaixo. Revise a ordem dos eventos, o estado após a falha,
   a possibilidade de repetição e as limitações. O teste de interface não valida
   a semântica do protocolo nem executa o PHP.

```sh
npx playwright install chromium
npm test
```

Para usar um navegador já instalado, execute por exemplo
`CHROMIUM_PATH=/usr/bin/chromium npm test`. O Playwright fornece os arquivos locais em memória.
A integração contínua verifica os artigos em dois tamanhos de tela.

Para integrar ao kariricode.org, gere em diretório limpo e sirva o conteúdo de dist
sob o mesmo prefixo, incluindo fontes e licenses.txt. Os caminhos são relativos.
A compilação recebe apenas Markdown e roteiros revisados do repositório.
O workflow não publica o site.
