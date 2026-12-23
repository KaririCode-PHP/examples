# Construa uma livraria

Você começa com uma pasta vazia e termina com uma loja que vende livros: um catálogo que outros sistemas leem e alteram, pedidos com desconto, chaves para a equipe e uma versão pronta para o servidor. Você escreve as duas regras da loja, e a linha de comando escreve o código em volta delas.

## O que você constrói

| Chamada | Resposta |
|---|---|
| `POST /orders`, ou `php bin/console orders:place` | O pedido e quanto custou. Dez exemplares ou mais têm 10% de desconto |
| `GET /books` | O catálogo, uma página por vez |
| `POST /books` com a chave de um editor | O livro novo, o endereço e a versão dele |
| `PATCH /books/1` com a versão que você leu | O preço novo, ou 412 quando alguém mudou o livro antes de você |
| `DELETE /books/1` com a chave de um administrador | 204. Sem chave é 401, e com o papel errado, 403 |

## Do que você precisa

PHP 8.4 ou mais novo com `mbstring`, `dom` e `pdo_sqlite`, Composer 2, curl e um shell POSIX. O banco é SQLite, então não há servidor para instalar.

## Capítulos

1. [Crie a aplicação](1-create.md)
2. [Escreva sua primeira regra](2-first-rule.md)
3. [Publique um recurso REST](3-rest-resource.md)
4. [Guarde os livros em um banco de dados](4-database.md)
5. [Ligue o pedido ao catálogo](5-orders.md)
6. [Decida quem pode mudar o catálogo](6-access.md)
7. [Leve a loja para a produção](7-production.md)

Cada capítulo termina com os testes passando, então você pode parar em qualquer um e continuar outro dia.

## Por que as saídas estão certas

A integração contínua segue estes capítulos a partir de uma pasta vazia. Ela roda cada comando, escreve cada arquivo e compara o que vê com o que o texto mostra. Quando algo difere, a verificação falha. A aplicação pronta está em [06-bookshop](../../../06-bookshop).
