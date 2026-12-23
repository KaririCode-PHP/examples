# Publique um recurso REST

A loja precisa de um catálogo que outros sistemas possam ler e alterar. Um comando escreve as cinco operações, e você vê o que elas fazem quando duas pessoas editam o mesmo preço.

## Gere o recurso

O `kcli add` instala um pacote com o Composer e aplica a receita dele, que aqui é um arquivo em `config/packages/`. O `kcli remove rest-api` desfaria as duas coisas.

```bash
kcli add rest-api
```

```text output
…
  wrote  config/packages/rest-api.php
✓ kariricode/rest-api: installed and its recipe applied
```

Agora os livros, cada um com um título e um preço em centavos:

```bash
kcli make:resource Book --fields=title:string,price:int
```

```text output
  CREATED  …/src/Resource/Book/BookInput.php (39 lines)
  CREATED  …/src/Resource/Book/BookFlow.php (15 lines)
  CREATED  …/src/Resource/Book/BookFlowProvider.php (104 lines)
  CREATED  …/src/Resource/Book/BookStore.php (114 lines)
  CREATED  …/src/Resource/Book/BookNotFoundException.php (18 lines)
  CREATED  …/src/Resource/Book/BookResource.php (182 lines)
  CREATED  …/tests/Resource/BookFlowTest.php (32 lines)
  CREATED  …/tests/Resource/BookResourceTest.php (85 lines)

✓ Resource: App\Resource\Book

Add these lines to config/routes.php:
    ->get('/books', [BookResource::class, 'list'], 'books.list')
    ->post('/books', [BookResource::class, 'add'], 'books.add')
    ->get('/books/{id:int}', [BookResource::class, 'show'], 'books.show')
    ->patch('/books/{id:int}', [BookResource::class, 'update'], 'books.update')
    ->delete('/books/{id:int}', [BookResource::class, 'remove'], 'books.remove')
```

`BookResource` tem as cinco operações, `BookStore` guarda os livros em um arquivo JSON por enquanto, e cada corpo passa por um fluxo, como nos pedidos.

## Inclua as rotas

As cinco linhas da saída vão para `config/routes.php`:

```diff file=config/routes.php
 use App\Flow\Subscribe\SubscribeHttp;
+use App\Resource\Book\BookResource;
@@
-    ->post('/orders', PlaceOrderHttp::class);
+    ->post('/orders', PlaceOrderHttp::class)
+    ->get('/books', [BookResource::class, 'list'], 'books.list')
+    ->post('/books', [BookResource::class, 'add'], 'books.add')
+    ->get('/books/{id:int}', [BookResource::class, 'show'], 'books.show')
+    ->patch('/books/{id:int}', [BookResource::class, 'update'], 'books.update')
+    ->delete('/books/{id:int}', [BookResource::class, 'remove'], 'books.remove');
```

## Cadastre um livro

```bash server
kcli serve
```

```bash
curl -i http://127.0.0.1:8000/books \
  -H 'Content-Type: application/json' \
  -d '{"title": "  grande sertão: veredas ", "price": 6990}'
```

```http output
HTTP/1.1 201 Created
Content-Type: application/hal+json
ETag: "8b2HcRMfJWgHtIXdoUkqImmPHHh_KER3UPriwrUg_Uk"
Location: /books/1

{"title":"Grande Sertão: Veredas","price":6990,"_links":{"self":{"href":"/books/1"}}}
```

`Location` diz onde está o livro novo. `ETag` identifica esta versão dele e é calculado a partir do conteúdo: o seu será igual a este.

## Leia só quando mudou

Um cliente que guardou a resposta manda a versão de volta e pergunta se ela ainda vale:

```bash
curl -i http://127.0.0.1:8000/books/1 \
  -H 'If-None-Match: "8b2HcRMfJWgHtIXdoUkqImmPHHh_KER3UPriwrUg_Uk"'
```

```http output
HTTP/1.1 304 Not Modified
ETag: "8b2HcRMfJWgHtIXdoUkqImmPHHh_KER3UPriwrUg_Uk"
```

Nenhum corpo trafega. O cliente usa a cópia que já tem.

## Mude o preço sem apagar a mudança de outra pessoa

Você lê o livro, outra pessoa muda o preço, e depois você salva o seu. Sem uma verificação, a mudança dela some e ninguém fica sabendo. Diga qual versão você editou:

```bash
curl -i -X PATCH http://127.0.0.1:8000/books/1 \
  -H 'Content-Type: application/merge-patch+json' \
  -H 'If-Match: "8b2HcRMfJWgHtIXdoUkqImmPHHh_KER3UPriwrUg_Uk"' \
  -d '{"price": 5990}'
```

```http output
HTTP/1.1 200 OK
ETag: "mWKeLoybubAZJ12waNnSYeCGTvkX_q_LQEG483xmsww"

{"title":"Grande Sertão: Veredas","price":5990,"_links":{"self":{"href":"/books/1"}}}
```

O preço mudou, e a versão também. Agora seja a segunda pessoa, que ainda está com a versão antiga:

```bash
curl -i -X PATCH http://127.0.0.1:8000/books/1 \
  -H 'Content-Type: application/merge-patch+json' \
  -H 'If-Match: "8b2HcRMfJWgHtIXdoUkqImmPHHh_KER3UPriwrUg_Uk"' \
  -d '{"price": 4990}'
```

```http output
HTTP/1.1 412 Precondition Failed
Content-Type: application/problem+json

{
  "type": "about:blank",
  "title": "Precondition Failed",
  "status": 412,
  "detail": "The resource changed after it was read; read it again and retry.",
  "code": "REST_4520"
}
```

Nada foi gravado. O livro continua a 59,90, e a segunda pessoa sabe que precisa olhar de novo.

## Peça outro formato

Até aqui as respostas vieram em [HAL](https://datatracker.ietf.org/doc/html/draft-kelly-json-hal). Um cliente que prefere [JSON:API](https://jsonapi.org) pede:

```bash
curl http://127.0.0.1:8000/books/1 -H 'Accept: application/vnd.api+json'
```

```json output
{
  "jsonapi": {"version": "1.1"},
  "data": {
    "type": "books",
    "id": "1",
    "attributes": {"title": "Grande Sertão: Veredas", "price": 5990},
    "links": {"self": "/books/1"}
  }
}
```

Você não escreveu nenhum dos dois formatos. É isto que as cinco operações respondem:

| Requisição | Feito | Recusado |
|---|---|---|
| `GET /books` | 200, uma página com seus links | |
| `POST /books` | 201 e `Location` | 422, cada campo inválido |
| `GET /books/1` | 200, ou 304 com `If-None-Match` | 404 |
| `PATCH /books/1` | 200 | 404, 412, 422 |
| `DELETE /books/1` | 204 | 404, 412 |

## Rode os testes

O recurso veio com os dele:

```bash
composer test
```

```text output
…
OK (24 tests, 72 assertions)
```

## O que você tem

Um catálogo com páginas, dois formatos, cache e proteção contra edições perdidas. Os livros estão em um arquivo JSON, que pode perder uma mudança quando dois processos escrevem ao mesmo tempo. O próximo capítulo leva os livros para um banco de dados.

[03-rest-api](../../../03-rest-api) tem este recurso e publica o contrato dele como um documento OpenAPI.
