# Crie a aplicação

Um comando escreve uma aplicação que já responde por HTTP e no terminal. Você cria a sua, chama dos dois jeitos e encontra as poucas linhas que a fazem funcionar.

## Instale a linha de comando

Você precisa do PHP 8.4 ou mais novo, com as extensões `mbstring`, `dom` e `pdo_sqlite`, e do Composer 2. Os comandos são para um shell POSIX: Linux, macOS ou WSL.

```bash
composer global require kariricode/cli
kcli doctor
```

O `kcli doctor` examina a máquina antes de você criar qualquer coisa. Cada linha deve dizer `OK`.

Se o shell não encontrar o `kcli`, inclua no `PATH` a pasta que `composer global config bin-dir --absolute` mostra.

## Crie a aplicação

```bash
kcli new bookshop --install
cd bookshop
```

```text output
…
✓ Application: …/bookshop

  cd bookshop
  kcli serve
```

Com `--install`, o Composer roda antes de a pasta aparecer. Se um download falhar, nada fica pela metade. É com isto que você vai trabalhar:

| Caminho | O que guarda |
|---|---|
| `src/Flow/Subscribe/` | O primeiro fluxo: a entrada, a regra e as duas pontas |
| `config/routes.php` | As rotas HTTP |
| `config/commands.php` | Os comandos do console |
| `config/container.php` | As configurações e os serviços |
| `tests/` | Os testes, que já passam |

## Chame por HTTP

Inicie o servidor e deixe-o rodando. O PHP lê os arquivos de novo a cada requisição, então as mudanças dos próximos capítulos aparecem sem reiniciar.

```bash server
kcli serve
```

Em outro terminal, dentro de `bookshop`, faça uma inscrição. Mande espaços e maiúsculas de propósito:

```bash
curl -i http://127.0.0.1:8000/subscriptions \
  -H 'Content-Type: application/json' \
  -d '{"email": "  MARIA@Example.com ", "name": "  maria silva "}'
```

```http output
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

{"email":"maria@example.com","name":"Maria Silva"}
```

O e-mail voltou sem espaços e em minúsculas, e o nome com as iniciais maiúsculas. Nenhum controller fez isso. Em `src/Flow/Subscribe/SubscribeInput.php`, cada campo da entrada diz como é limpo e o que precisa ser:

```php look=src/Flow/Subscribe/SubscribeInput.php
public function __construct(
    #[Validate('required', 'email')]
    #[Sanitize('trim', 'lower_case')]
    public string $email,
    #[Validate('required', ['length', ['max' => 255]])]
    #[Sanitize('trim', 'capitalize')]
    public string $name,
) {}
```

## Chame no terminal

A mesma aplicação responde no console:

```bash
php bin/console subscribe '  MARIA@Example.com ' '  maria silva '
```

```json output
{"email":"maria@example.com","name":"Maria Silva"}
```

As duas chamadas passaram pelo mesmo **fluxo** (*flow*, no nome dos arquivos). Um fluxo limpa a entrada, confere cada campo e só então executa a sua regra. HTTP e console são as pontas: leem a entrada e escrevem a resposta, sem nenhuma regra.

```text
HTTP     POST /subscriptions ┐                                 ┌ 200 e JSON, ou 422 e cada erro
                             ├ limpar ─ conferir ─ sua regra ──┤
Console  subscribe           ┘                                 └ JSON e saída 0, ou cada erro e saída 65
```

## Mande algo errado

```bash
curl -i http://127.0.0.1:8000/subscriptions \
  -H 'Content-Type: application/json' \
  -d '{"email": "maria", "name": ""}'
```

```http output
HTTP/1.1 422 Unprocessable Content
Content-Type: application/problem+json

{
  "type": "about:blank",
  "title": "Unprocessable Content",
  "status": 422,
  "detail": "The request content is invalid.",
  "errors": [
    {"detail": "The email must be a valid email address.", "pointer": "#/email", "code": "string.email"},
    {"detail": "The name field is required.", "pointer": "#/name", "code": "logic.required"}
  ]
}
```

Os dois erros vieram juntos, cada um apontando para o seu campo, e um formulário consegue mostrá-los no lugar certo. O formato é o da [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457), e toda recusa da aplicação usa esse formato.

## Rode os testes

```bash
composer test
```

```text output
…
OK (13 tests, 45 assertions)
```

## O que você tem

Uma aplicação com um fluxo, duas pontas e seus testes. A regra de `Subscribe` só devolve a entrada. No próximo capítulo você escreve uma que decide alguma coisa.

Esta aplicação, do jeito que a linha de comando escreve, também está em [01-first-app](../../../01-first-app).
