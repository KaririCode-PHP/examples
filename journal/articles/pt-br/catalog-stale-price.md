## O preço não é a única coisa que você está salvando

Ana e Bruno abrem o mesmo livro a R$ 39,90. Às 10h05 Ana muda para R$ 45,00. Bruno não viu a alteração e envia R$ 49,00 da tela original. A pergunta de negócio não é “qual número devemos salvar?”. É **“qual preço o editor viu antes de tomar a decisão?”**

## A última gravação vence ou vale o que o editor viu?

Antes de avançar no diagrama, preveja a resposta para Bruno e o preço que um GET separado vai ler. Salvar sem condição parece inofensivo, porque o último editor sempre consegue gravar. Depois compare:

| Política | Ana salva R$ 45,00 | Bruno envia R$ 49,00 da tela antiga | Próximo GET |
| --- | --- | --- | --- |
| Edição incondicional | 200 | 200 | R$ 49,00; o preço de Ana foi sobrescrito sem aviso |
| Edição condicional com o ETag original | 200 | 412 | R$ 45,00; o preço e o ETag de Ana permanecem intactos |

No segundo caso, Bruno pode reler, decidir de novo e enviar R$ 49,00 com o ETag novo. A resposta então é 200. O preço final é o mesmo nos dois caminhos, mas **só o segundo dá a Bruno a chance de reconsiderar**.

## Rode sem clonar

Use um shell POSIX, PHP 8.4+, Composer 2, curl e tar. Deixe a porta local 8000 livre. O bloco baixa a revisão exata, inicia o servidor HTTP e roda o teste. Cada caminho usa um registro de teste próprio; o script remove os dois no fim.

```sh
(
  set -eu
  revision=d46b012aa5f1ce645d9fb0a4da1f9baf431ec66f
  work=$(mktemp -d)
  curl -fsSL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/03-rest-api"
  composer install --no-interaction --no-plugins --no-scripts --no-dev
  php -S 127.0.0.1:8000 -t public >"$work/server.log" 2>&1 &
  server=$!
  trap 'kill "$server" 2>/dev/null || true' EXIT
  for attempt in 1 2 3 4 5; do
    curl -fsS http://127.0.0.1:8000/health >/dev/null 2>&1 && break
    sleep 1
  done
  kill -0 "$server" 2>/dev/null || { cat "$work/server.log"; exit 1; }
  php ../tools/catalog-edit-probe.php
)
```

Leia `stale_status` e `price_after_stale`, não apenas `final_price`. O script também verifica se o OpenAPI exportado documenta o cabeçalho opcional `If-Match` e as respostas observadas. Veja o [script PHP](https://github.com/KaririCode-PHP/examples/blob/d46b012aa5f1ce645d9fb0a4da1f9baf431ec66f/tools/catalog-edit-probe.php), o [OpenAPI exportado](https://github.com/KaririCode-PHP/examples/blob/d46b012aa5f1ce645d9fb0a4da1f9baf431ec66f/03-rest-api/public/openapi.json) e a [execução no CI](https://github.com/KaririCode-PHP/examples/actions/runs/50544480643/job/155959458979).

## Onde o KaririCode entra

O RestApi compara a precondição com a representação atual. Só então o `PatchBody` e o fluxo do Framework interpretam e validam os novos valores. Quem grava os valores aceitos é a aplicação. Estas são as duas linhas do [handler PATCH real](https://github.com/KaririCode-PHP/examples/blob/d46b012aa5f1ce645d9fb0a4da1f9baf431ec66f/03-rest-api/src/Resource/Book/BookResource.php):

```php
$this->preconditions->assert($request, $this->tag($request, $id, $current));
$result = $this->flow->run($this->patch->apply($request, $current));
```

Os atributos OpenAPI desse método anunciam a opção e o `412`; não aplicam a regra. Use a mesma representação no cabeçalho `Accept` do GET e do PATCH: o ETag é calculado a partir da representação da resposta.

## Decida quando uma edição pode sobrescrever

O script observou os dois caminhos: a edição incondicional sobrescreveu o preço de Ana, e o ETag antigo recebeu 412 e manteve R$ 45,00. Se editores podem agir sobre uma tela desatualizada, envie o ETag que eles leram e rejeite a divergência com 412. O exemplo é sequencial, sem alegação de desempenho ou de testes com escritas simultâneas. Checar o ETag e gravar um arquivo em passos separados não dá garantia atômica: se duas gravações realmente se sobrepuserem, faça a comparação de versão na própria escrita do banco (por exemplo, uma atualização com a versão esperada no predicado) e trate o caso de nenhuma linha alterada. Essa alternativa **não foi medida aqui**.

**Mude a regra:** se toda edição de catálogo tiver que considerar o preço atual, em que ponto você recusaria uma gravação sem `If-Match`? O exemplo permite essa gravação; exigir o cabeçalho é outra política de negócio.
