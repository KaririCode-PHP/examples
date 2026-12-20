## Uma atualização do OpenAPI moveu duas classes

Um pequeno comando de exportação gera o documento de uma API de livros. Depois da troca do KaririCode OpenAPI 1.0.1 pelo 2.0.0, ele deixa de carregar duas classes: os nomes foram para `Core`, como registra o [changelog da 2.0.0](https://github.com/KaririCode-PHP/openapi/blob/43e84a3d545ba1d4214ad2a977df10b42e568937/CHANGELOG.md#200--2026-12-17). A regra: migrar o código para que a exportação gere exatamente o mesmo documento, sem tocar em textos que só mencionam os nomes antigos.

## Trocar o texto ou editar a árvore sintática?

Abra [a fixture original](https://github.com/KaririCode-PHP/examples/blob/e7f156467984a424734acd1b736961e244a89fbc/labs/openapi-import-migration/fixtures/before.php) e preveja quais referências devem mudar. Buscar e substituir o texto é a migração mais rápida e, para esses dois nomes, faria o código carregar. Só que também reescreveria um comentário, uma string mostrada ao usuário e o import de outro pacote cujo nome termina com `KaririCode\OpenApi\Model\Info`. O laboratório não roda essa troca como controle; a fixture mostra cada ocorrência.

## Rode o antes e o depois

Use um shell POSIX, PHP 8.4+, Composer 2, curl e tar. Dois locks de dependências ficam lado a lado e rodam em processos PHP separados, então as classes de uma versão não contaminam a outra.

```sh
(
  set -eu
  revision=e7f156467984a424734acd1b736961e244a89fbc
  work=$(mktemp -d)
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/labs/openapi-import-migration"
  composer install --working-dir=legacy --no-interaction --no-plugins --no-scripts
  composer install --no-interaction --no-plugins --no-scripts
  composer test
)
```

O verificador confere que o original falha na 2.0.0, que a fixture migrada funciona na 2.0.0 e que a saída dela é idêntica, byte a byte, à do original na 1.0.1. Compare o resultado com a [execução de amostra](https://github.com/KaririCode-PHP/examples/blob/e7f156467984a424734acd1b736961e244a89fbc/labs/openapi-import-migration/observations-sample.jsonl) e a [fixture esperada](https://github.com/KaririCode-PHP/examples/blob/e7f156467984a424734acd1b736961e244a89fbc/labs/openapi-import-migration/fixtures/expected.php):

| Entrada | Comportamento do plano |
| --- | --- |
| Import exato de classe e construtor totalmente qualificado | Duas edições de token; a segunda passada não muda nada |
| Texto histórico e outro pacote com o mesmo sufixo | Nenhuma mudança |
| Import agrupado ou construtor dinâmico | Revisar o arquivo inteiro; nenhuma outra edição é aplicada |
| Erro de sintaxe | Nenhuma edição planejada |

O [workflow de CI](https://github.com/KaririCode-PHP/examples/blob/e7f156467984a424734acd1b736961e244a89fbc/.github/workflows/openapi-import-migration.yml) roda o mesmo ponto de entrada.

## Onde o visitante escolhe

O [plano de migração](https://github.com/KaririCode-PHP/examples/blob/e7f156467984a424734acd1b736961e244a89fbc/labs/openapi-import-migration/OpenApiImportMigration.php) só muda um import quando ele é de classe e tem exatamente um nome movido:

```php
if ($node instanceof UseNode && $node->type() === 'class' && $this->review === []) {
    $mapped = $this->moved($node->name());
    if ($mapped !== null) {
        $this->capture($node, $node->name(), $mapped);
    }
}
```

A [mesma classe](https://github.com/KaririCode-PHP/examples/blob/e7f156467984a424734acd1b736961e244a89fbc/labs/openapi-import-migration/OpenApiImportMigration.php) depois troca só os tokens encontrados, do fim do arquivo para o começo, para que os offsets anteriores continuem válidos:

```php
krsort($visitor->edits);
foreach ($visitor->edits as $offset => $edit) {
    $output = substr_replace($output, $edit['new'], $offset, strlen($edit['old']));
}
```

O KaririCode Parser monta a árvore e as posições no código; a aplicação decide quais nós são alvo. Editar os tokens no lugar preserva o alias, o comentário e os argumentos nomeados, em vez de reimprimir o arquivo inteiro. Um import agrupado ou `new $class` interrompe o plano e pede revisão.

## Decida o que o codemod pode tocar

O plano fez duas edições de token, a segunda passada não fez nenhuma, os formatos agrupado e dinâmico foram para revisão, e a exportação migrada saiu idêntica, byte a byte, ao documento original. Se uma atualização só move nomes, mire os tokens do import e do nome qualificado pela árvore sintática, edite-os no lugar e mande para uma pessoa qualquer formato que o plano não reconheça. O laboratório cobre dois nomes, um import simples e um `new` totalmente qualificado; não deduz aliases montados a partir de strings em tempo de execução, não migra anotações nem posições de tipo e não certifica projetos arbitrários, e o plano não grava arquivos de código. Numa aplicação real, acrescente testes de compilação e de contrato das rotas antes de automatizar mais formatos de chamada.

A próxima versão move uma classe que o seu código também monta a partir de uma string em tempo de execução. O visitante enxergaria esse uso? Decida qual sinal deveria mandar esse arquivo para revisão.
