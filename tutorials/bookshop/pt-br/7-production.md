# Leve a loja para a produção

A loja funciona na sua máquina. Você confere o código com quatro ferramentas no nível mais rigoroso, monta o que o servidor vai executar e vê quanto custa uma requisição.

## Confira o código

O [DevKit](https://github.com/KaririCode-PHP/devkit) traz as ferramentas e as versões delas, e o seu projeto não precisa carregá-las:

```bash
composer global require kariricode/devkit
kcode --no-docker init
```

```bash
kcode --no-docker quality
```

```text output
…
✓ cs-fixer passed (…)
…
✓ phpstan passed (…)
…
✓ psalm passed (…)
…
✓ phpunit passed (…)
…
✓ All 4 tool(s) passed (…)
```

O PHPStan rodou no nível mais alto e o Psalm no mais rigoroso, sobre o código e os testes. Isso cobre o que a linha de comando escreveu e o que você escreveu nestes capítulos. Quando uma verificação falha, a saída mostra o arquivo e a linha.

## Monte a versão que vai para o servidor

Faça isto onde você prepara a versão, antes da primeira requisição:

```bash
composer install --no-dev --classmap-authoritative
php bin/console container:compile
```

```text output
…
  compiled  …/var/cache/container.php
```

Em desenvolvimento, o container procura serviços em `src/` a cada requisição. O compilado já sabe quais são. O comando falha quando um serviço pede algo que ninguém fornece, então uma versão quebrada para aqui, e não na frente de um cliente.

## Inicie como o servidor inicia

Um servidor não tem `.env`. As variáveis vêm do processo, e sem `APP_ENV` a aplicação roda em produção:

| No servidor | Por quê |
|---|---|
| `DATABASE_URL`, `BOOKS_EDITOR_KEY` e `BOOKS_ADMIN_KEY` no processo | São segredos, e o Git nunca os vê |
| `php bin/console migrate` em cada versão | Aplica só as migrações que faltam |
| `public/` como raiz do site | Nada fora dela pode ser baixado |
| PHP-FPM com OPcache | O PHP não lê nem compila os arquivos de novo |

Experimente essa versão com o ambiente de produção:

```bash
APP_ENV=production php bin/console migrate
```

```text output
Nothing to migrate.
```

```bash
APP_ENV=production php bin/console orders:place maria@example.com 1 10
```

```json output
{"id":3,"email":"maria@example.com","book":1,"quantity":10,"total":53910}
```

Para continuar desenvolvendo, traga de volta as ferramentas de teste e apague o container compilado:

```bash
composer install
rm var/cache/container.php
```

## Veja quanto custa uma requisição

O [laboratório de skeletons](../../../labs/ecosystem-integration/skeletons) põe a aplicação do `kcli new` ao lado dos skeletons do Symfony e do Laravel, com os mesmos dois endpoints, cada um preparado para produção como manda o próprio guia:

| PHP-FPM 8.4, 23 de dezembro de 2026 | KaririCode | Symfony | Laravel |
|---|---:|---:|---:|
| Instruções de `GET /health` | 1.382.523 | 1.799.469 | 4.900.558 |
| Instruções de um `POST` aceito | 2.421.851 | 3.392.233 | 6.039.969 |
| Instruções de um `POST` recusado | 2.394.890 | 4.204.505 | 6.715.367 |
| Pico de memória de um worker, em MiB | 23,3 | 28,4 | 39,8 |

É o custo mínimo, antes de um banco, uma sessão ou um template. Symfony e Laravel trazem serviços que este skeleton acrescenta com `kcli add`, e uma aplicação que os usa paga por eles nos três. O laboratório tem o método, as versões, os tempos e os resultados brutos, e você mesmo pode repetir a medição.

## O que você tem

Uma pasta vazia virou uma loja com catálogo, pedidos, chaves e uma versão que não sobe quando falta alguma coisa. A aplicação pronta está em [06-bookshop](../../../06-bookshop).

Daqui em diante:

- **Publique o contrato.** O `kcli add openapi` acrescenta um comando que escreve um documento OpenAPI a partir das suas rotas. [03-rest-api](../../../03-rest-api) mostra como descrever cada resposta.
- **Trabalhe fora da requisição.** A [reserva de estoque](../../../labs/ecosystem-integration/README.md#a-stock-reservation) começa com o mesmo comando e acrescenta uma fila, repetições que não reservam duas vezes e um tenant por empresa.
- **Pense nos casos difíceis.** [Quando emitir o recibo de um pedido?](../../../journal/articles/pt-br/checkout-confirmation.md) pergunta o que dá para dizer ao cliente antes de o pedido estar gravado no banco.
