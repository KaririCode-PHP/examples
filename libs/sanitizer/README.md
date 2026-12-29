# KaririCode Sanitizer — Real-World Examples

Exemplos prontos para validar a implementação do `kariricode/sanitizer` 3.3 em cenários reais.
Juntos, os seis scripts exercitam as **33 regras** da biblioteca; o 06 sozinho também roda
todas e confere a lista contra o registro do engine.

O projeto instala `kariricode/sanitizer` 3.3.0 e `kariricode/property-inspector`
4.1.3 pelo Composer. Execute `composer test` após a instalação para verificar os seis exemplos.

## Estrutura

```
libs/sanitizer/
├── composer.json
├── src/
│   └── Support/
│       └── Check.php              # verificação que sempre roda (ver abaixo)
└── examples/
    ├── 01-user-registration.php   # trim, capitalize, email_filter, digits_only, normalize_whitespace, truncate
    ├── 02-blog-post.php           # slug, strip_tags vs html_purify, truncate
    ├── 03-brazilian-documents.php # format_cpf, format_cnpj (alfanumérico), format_cep
    ├── 04-product-import.php      # to_float, round, clamp, to_int, html_purify, slug
    ├── 05-engine-api.php          # SanitizerEngine sem DTOs, SanitizationResult, dot-notation, normalize_date
    └── 06-all-rules-coverage.php  # 14 regras a fundo + smoke test das 19 de 01–05 = 33/33
```

## Executar

```bash
composer install
php examples/01-user-registration.php
php examples/02-blog-post.php
php examples/03-brazilian-documents.php
php examples/04-product-import.php
php examples/05-engine-api.php
php examples/06-all-rules-coverage.php
composer test     # the six scripts, with assertions on, as CI runs them
```

Ou todos de uma vez (para no primeiro que falhar):
```bash
for f in examples/0*.php; do echo "--- $f ---"; php "$f" || break; echo; done
```

### Atributos e o `kariricode/property-inspector`

Desde a 2.0, o `AttributeSanitizer` lê `#[Sanitize]` por um `PropertyInspector` e grava os valores
limpos numa **cópia** por um `PropertyChangeApplier`, duas interfaces do `kariricode/contract`.
A biblioteca só *sugere* a implementação, `kariricode/property-inspector` ^4.1.1. Este projeto
declara o pacote no `composer.json`, e os scripts usam as duas classes dele:

```php
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
```

Numa aplicação, instale os dois pacotes:

```bash
composer require kariricode/sanitizer kariricode/property-inspector
```

### Verificações

Os scripts conferem cada resultado com `App\Support\Check::that()`, não com `assert()`. Com
`zend.assertions = -1`, o padrão do `php.ini` de produção, `assert()` nem é compilado, e um script
com uma asserção errada imprimiria "✅ All assertions passed!" do mesmo jeito. `Check::that()`
sempre roda e lança `AssertionError`: o script termina com código de saída diferente de zero.

---

## Exemplo 01 — User Registration Form

Sanitiza dados de um formulário HTTP antes de persistir no banco.

```php
#[Sanitize('trim', 'capitalize')]
public string $firstName = '';

#[Sanitize('trim', 'lower_case', 'email_filter')]
public string $email = '';

#[Sanitize('digits_only')]
public string $phone = '';

#[Sanitize('trim', 'normalize_whitespace', ['truncate', ['max' => 150]])]
public string $bio = '';
```

```php
$sanitizer = new AttributeSanitizer(
    new SanitizerEngine(),
    new ReflectionPropertyInspector(),
    new ReflectionChangeApplier(),
);

$sanitized = $sanitizer->sanitize($dto);
$clean     = $sanitized->object;           // cópia sanitizada; $dto não é alterado
$sanitized->result->modifiedFields();      // ['firstName', 'lastName', 'email', 'phone', 'bio']
```

**Input → Output:**
```
firstName : '  walmir   '    → 'Walmir'
email     : '  WALMIR@...  ' → 'walmir@kariricode.org'
phone     : '+55 (88) 9...'  → '5588999998888'
bio       : "PHP   dev.\r\n" → 'PHP developer. PHP lead at KaririCode. Loves clean code.'
```

---

## Exemplo 02 — Blog Post / CMS

Sanitiza conteúdo HTML gerado por usuário.

```php
#[Sanitize('trim', 'lower_case', 'slug')]
public string $slug = '';      // 'php-8-4-new-features-improvements'

#[Sanitize('strip_tags', 'normalize_whitespace', ['truncate', ['max' => 200]])]
public string $excerpt = '';

#[Sanitize('html_purify')]
public string $body = '';
```

**`strip_tags` vs `html_purify`:** os dois devolvem **texto** e removem `<script>`/`<style>` junto
com o conteúdo. `html_purify` decodifica as entidades antes de remover as tags, então um
`&lt;script&gt;` codificado também some; `strip_tags` o deixa como entidades, que um
`html_decode` posterior transformaria em tag (o script mostra os dois lado a lado). Nenhum dos dois
produz "HTML seguro": `html_purify` não mantém tag nenhuma (e recusa `allowed`), e as tags que o
`strip_tags` permite (`allowed`) mantêm os atributos, `onclick` inclusive. Codifique na saída
(`html_encode`); rich text que precisa manter a marcação pede uma biblioteca de sanitização de
HTML (ADR-005 da biblioteca).

---

## Exemplo 03 — Documentos Brasileiros

```php
#[Sanitize('digits_only', 'format_cpf')]
public string $cpf = '';         // '529.982.247-25'

#[Sanitize('format_cnpj')]
public string $cnpj = '';        // '11.222.333/0001-81' ou '12.ABC.345/01DE-35'

#[Sanitize('digits_only', 'format_cep')]
public string $postalCode = '';  // '63050-210'
```

Os `format_*` removem a máscara sozinhos; `digits_only` antes é opcional para CPF e CEP.
**Nunca** antes de `format_cnpj`: o CNPJ alfanumérico (IN RFB nº 2.229/2024) perde as letras,
`'12.abc.345/01de-35'` vira `'123450135'`, e o formatador o devolve sem formatar. Os formatadores
não conferem dígitos verificadores: valide com o `kariricode/validator`.

---

## Exemplo 04 — Import de Produtos (E-commerce)

```php
#[Sanitize('trim', 'to_float', ['round', ['precision' => 2]], ['clamp', ['min' => 0.01, 'max' => 99999.99]])]
public mixed $price = 0.0;

#[Sanitize('to_int', ['clamp', ['min' => 0, 'max' => 99999]])]
public mixed $stock = 0;
```

**Clamp em ação:**
```
price='-5'         → 0.01      (clamped to min)
price='199999.99'  → 99999.99  (clamped to max)
stock='-3'         → 0         (clamped to min)
```

---

## Exemplo 05 — SanitizerEngine Programmatic API

`SanitizerEngine::sanitize()` recebe `array $data` + `array $fieldRules` (mapa `campo → regras`) e
devolve um `SanitizationResult` imutável:

```php
$engine = new SanitizerEngine();   // as 33 regras, sem provider nem container

$result = $engine->sanitize(
    data: ['name' => '  walmir  ', 'cpf' => '52998224725'],
    fieldRules: [
        'name' => ['trim', 'capitalize'],
        'cpf'  => ['format_cpf'],
    ],
);

$result->sanitized;                 // ['name' => 'Walmir', 'cpf' => '529.982.247-25']
$result->get('name');               // 'Walmir'
$result->modifiedFields();          // ['name', 'cpf']
$result->modificationsFor('name');  // FieldModification de string.trim e string.capitalize
```

### Dot-notation para dados aninhados

O valor limpo é gravado onde foi lido, e campos ausentes não são criados:

```php
$result = $engine->sanitize(
    ['customer' => ['name' => '  walmir  ', 'email' => '  WALMIR@KARIRICODE.ORG  ']],
    [
        'customer.name'  => ['trim', 'capitalize'],
        'customer.email' => ['trim', 'lower_case', 'email_filter'],
        'customer.phone' => ['digits_only'],   // ausente: continua ausente
    ],
);
$result->sanitized['customer']['name'];  // 'Walmir'
$result->get('customer.name');           // 'Walmir'
```

### Datas em vários formatos

`normalize_date` lê **um** formato por regra (`from`, padrão `d/m/Y`) e escreve `to` (padrão
`Y-m-d`). Para aceitar vários, encadeie uma regra por formato:

```php
'created_at' => [
    ['normalize_date', ['from' => 'Y/m/d']],
    ['normalize_date', ['from' => 'd-m-Y']],
    ['normalize_date', ['from' => 'm.d.Y']],
],
// '2024/03/15', '15-03-2024', '03.15.2024' → '2024-03-15'; '31-02-2024' volta inalterado
```

---

## Exemplo 06 — Cobertura das 33 regras

- a fundo, as 14 regras que 01–05 não usam: `normalize_line_endings`, `pad`, `replace`,
  `regex_replace`, `strip_non_printable`, `html_encode`, `html_decode`, `url_encode`, `to_bool`,
  `to_string`, `to_array`, `timestamp_to_date`, `alpha_only`, `alphanumeric_only`;
- um DTO `readonly` (`DeveloperProfileDto`) sanitizado em cópia;
- smoke test das 19 regras que 01–05 cobrem a fundo;
- no fim, confere a lista contra `$engine->registry->aliases()`: uma regra que nenhum trecho
  exercitou, ou uma regra nova da biblioteca, faz o script falhar.

| Grupo | Regras | Exemplos |
|---|---|---|
| String (12) | trim, lower_case, upper_case, capitalize, slug, truncate, normalize_whitespace, normalize_line_endings, pad, replace, regex_replace, strip_non_printable | 01, 02, 03, 04, 05, 06 |
| Html (5) | strip_tags, html_encode, html_decode, html_purify, url_encode | 02, 04, 05, 06 |
| Numeric (4) | to_int, to_float, clamp, round | 04, 05, 06 |
| Type (3) | to_bool, to_string, to_array | 06 |
| Date (2) | normalize_date, timestamp_to_date | 05, 06 |
| Filter (4) | digits_only, alpha_only, alphanumeric_only, email_filter | 01, 03, 05, 06 |
| Brazilian (3) | format_cpf, format_cnpj, format_cep | 03, 05, 06 |

---

## Comportamentos da 3.3 / Notas

| Regra / API | Comportamento real |
|---|---|
| `SanitizerEngine` | `new SanitizerEngine()` já traz as 33 regras; o resultado é lido em `->sanitized` e `->get()` (`getSanitizedData()` não existe mais) |
| `AttributeSanitizer` | Devolve `SanitizedObject` (`->object`, `->result`); o objeto recebido nunca é alterado, e DTOs `readonly` funcionam |
| `SanitizerServiceProvider` | É um `ServiceProvider` do `kariricode/contract` para containers (`register($container)`); `createEngine()` e `createAttributeSanitizer()` não existem mais |
| `html_purify` | Decodifica entidades, remove `<script>`/`<style>` **com o conteúdo** e todas as tags: `<script>evil()</script>` → `''`. A saída é texto; codifique ao exibir |
| `strip_tags` | Também remove o conteúdo de `<script>`/`<style>`; `allowed` mantém as tags escolhidas, com atributos |
| `truncate` | O parâmetro é `max` (não `maxLength`); o sufixo `...` conta dentro do limite |
| `normalize_date` | Parâmetros `from`/`to` (não `outputFormat`); um formato por regra, leitura estrita: outros formatos e datas impossíveis (31/02) voltam inalterados |
| `to_float` | Devolve um `float`; um inteiro que um `float` não guarda (`'9007199254740993'`) fica como está |
| `to_int` | Só converte sem perda: `'150.0'` → `150`, mas `'100.7'` continua `'100.7'`. Arredonde antes (`round` com `precision` 0) |
| `round` | `precision` padrão 2; `mode`: `round`, `ceil` ou `floor` |
| `round` + `clamp` | Aplicar `round` **antes** de `clamp`; `clamp` devolve o limite como foi dado (`0.01`, `99999.99`) |
| `to_bool` | Strings fora da lista (`'maybe'`) ficam como estão, para o validador recusar |
| `email_filter` | Já converte para minúsculas e remove espaços em qualquer posição; mantém só ASCII |
| `format_cpf/cnpj/cep` | Removem a máscara sozinhos; `format_cnpj` aceita CNPJ alfanumérico: não use `digits_only` antes dele |
| `pad` | `length` é obrigatório: sem ele, `InvalidRuleException` `[SAN_3304]` |
| Campos ausentes | Não são criados (`customer.phone` no 05e) |
| Nome de parâmetro errado | É recusado antes de ler os dados: `['truncate', ['maxLength' => 150]]` lança `InvalidRuleException` `[SAN_3307]` |
