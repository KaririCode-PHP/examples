# Duas empresas têm um projeto 7. Qual delas acabou de ser alterada?

**SaaS · Isolamento entre organizações, autorização e escrita concorrente**

A primeira edição altera apenas o projeto 7 de `north`. A segunda aba
envia a versão antiga e não grava. Um pedido com `tenant: south` é
rejeitado na entrada porque a organização não é um campo editável.

A escrita depende de duas condições independentes: Ana ainda tem
permissão para editar o projeto e a versão enviada ainda é a atual.
O projeto 7 da outra organização fica intacto.

## Execute as três tentativas

Siga a [instalação](../README.md#run-the-guide) e rode
`php demo/workspace.php`.

```php
<?php

declare(strict_types=1);

use FieldGuide\Flows;
use FieldGuide\Sqlite\{Database, ProjectDirectory};
use FieldGuide\Workspace\RenameProject;

require __DIR__ . '/../bootstrap.php';

$projects = new ProjectDirectory(Database::demo());
$workspace = Flows::workspace(
    rename: new RenameProject($projects, tenant: 'north', actor: 'ana'),
);

$edit = ['project' => 7, 'version' => 1, 'slug' => '  Solar   Lab '];
foreach ([$edit, $edit, ['tenant' => 'south'] + $edit] as $input) {
    $result = $workspace->run($input);
    if ($result->isRejected()) {
        echo "invalid\n";
        continue;
    }
    $change = $result->run->state->data;
    printf("%s version=%s\n", $change->status, $change->value ?? '-');
}
```

**Saída esperada**

```text
renamed version=2
unchanged version=-
invalid
```

## Confira o resultado de cada tentativa

| Saída | Interpretação |
| --- | --- |
| `renamed version=2` | O projeto 7 de `north` passa de versão 1 para 2 e recebe o slug `solar-lab`. |
| `unchanged version=-` | A segunda tentativa ainda exige a versão 1; nenhuma linha é alterada. |
| `invalid` | A entrada extra `tenant` é rejeitada antes da execução do fluxo. |

## O que o cliente pode decidir

[Rename](../src/Workspace/Rename.php) declara três campos. O identificador
seleciona o projeto dentro da organização. A versão expressa a condição
da gravação. O nome passa por limpeza de espaços, validação do alfabeto
permitido e transformação para `kebab_case`. O valor persistido na primeira
chamada é `solar-lab`.

Os campos `actor` e `tenant` não fazem parte dessa entrada. A terceira
tentativa introduz um campo extra e é rejeitada antes de existir estado
ARFA. Numa aplicação conectada, essas identidades precisam vir de uma
sessão autenticada e de uma associação verificada.

## Autorizar no mesmo comando que grava

Veja [ProjectDirectory](../src/Sqlite/ProjectDirectory.php). O
`UPDATE` combina organização, projeto, versão e a existência da permissão
do editor. A versão sobe no próprio comando. A segunda aba ainda
apresenta a versão 1 e nenhuma linha é alterada.

O resultado público `unchanged` reúne permissão ausente, versão antiga e
projeto inexistente. A escolha evita confirmar a existência de um projeto
fora do escopo. Uma interface que precise explicar conflitos pode oferecer
uma nova leitura autorizada antes de mostrar as diferenças.

## Confira a revogação na suíte

Em [tests/run.php](../tests/run.php), a suíte remove a permissão de Ana
depois da primeira gravação e reutiliza a mesma instância do fluxo. Mesmo
com a versão correta, a tentativa seguinte não altera o projeto. O teste
também confere o nome do projeto de Leo na outra organização.

A base é descartável. Autenticação, auditoria durável e políticas de
acesso de um banco compartilhado precisam de validação própria antes de
uma implantação.

## Decida quando a segunda edição pode gravar

A regra mais simples seria deixar a última gravação ganhar. Não a medimos aqui: isso não protege a edição anterior. O desenho testado confere versão e autorização junto da escrita. Se dois editores podem enviar a mesma versão, faça da versão e da permissão condições do próprio comando de escrita. A [suíte](../tests/run.php) verifica que uma versão antiga não sobrescreve a nova e que a revogação impede a escrita. O diagrama representa a disputa; não prova comportamento distribuído.

Se o produto realmente exigir edição colaborativa de campos independentes, um conflito da versão inteira pode ser incômodo. Que mudanças o negócio permitiria combinar automaticamente? Não remova a verificação de autorização para facilitar a edição.

[Voltar ao guia](../README.md)
