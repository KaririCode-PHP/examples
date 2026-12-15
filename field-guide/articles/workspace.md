# Duas empresas têm um projeto 7. Qual delas acabou de ser alterada?

**SaaS · Isolamento entre organizações, autorização e escrita concorrente**

Ana edita o projeto 7 da organização `north`. Leo tem um projeto 7 em
`south`. Ana abre duas abas. Na primeira, renomeia o projeto. Na segunda,
tenta gravar uma versão que já perdeu a validade.

São duas perguntas independentes. A pessoa ainda pode editar esse
projeto? E o conteúdo que ela leu ainda é o atual?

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

## Faça a permissão desaparecer

Em [tests/run.php](../tests/run.php), a suíte remove a permissão de Ana
depois da primeira gravação e reutiliza a mesma instância do fluxo. Mesmo
com a versão correta, a tentativa seguinte não altera o projeto. O teste
também confere o nome do projeto de Leo na outra organização.

A base é descartável. Autenticação, auditoria durável e políticas de
acesso de um banco compartilhado precisam de validação própria antes de
uma implantação.

[Voltar ao guia](../README.md)
