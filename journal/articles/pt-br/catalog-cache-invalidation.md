## O produto saiu do catálogo e voltou pelo cache

A loja começa a carregar o SKU 17. Com essa leitura em andamento, o operador retira o produto e o catálogo muda. A regra: depois que a retirada é confirmada, nenhum leitor posterior pode receber do cache o SKU 17 como disponível. Senão, um cliente pode tentar comprar um produto que já não está à venda.

## Apagar a chave ou amarrar a leitura à tag?

Apagar a chave do cache parece suficiente: depois do delete, a chave some. Só que a leitura anterior continua em andamento e grava sua cópia depois da mudança. Preveja o que a primeira consulta após esse preenchimento tardio devolve quando você apaga a chave, quando invalida a tag e a associa depois da leitura, e quando `remember()` lê a tag antes de chamar o catálogo.

## Rode os quatro cenários

Use PHP 8.4+, Composer 2, curl e tar. Não precisa de banco, Redis, servidor nem credenciais. A fixture controla a ordem das operações num único processo.

```sh
(
  set -eu
  revision=e65048562ed6e315fcaf736fa9e65569e2c15573
  work=$(mktemp -d)
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/labs/catalog-cache-invalidation"
  composer install --no-interaction --no-plugins --no-scripts
  composer test
)
```

O comando imprime uma linha JSON por política e para se algum resultado divergir do esperado. Compare as linhas com a [execução de amostra](https://github.com/KaririCode-PHP/examples/blob/e65048562ed6e315fcaf736fa9e65569e2c15573/labs/catalog-cache-invalidation/observations-sample.jsonl):

| Política | A leitura antiga recebe | Primeira consulta após o preenchimento tardio | Leituras da origem |
| --- | --- | --- | --- |
| Apagar a chave | Disponível | **Disponível**: um leitor posterior vê à venda um produto retirado | 2 |
| Invalidar a tag e associá-la depois da leitura | Disponível | **Disponível**: o mesmo anúncio desatualizado | 2 |
| `remember()` com a tag em volta da leitura da origem | Disponível | **Ausente**: a recarga encontra o produto retirado | 2 |
| Igual, com um preenchimento mais novo entre a invalidação e o preenchimento antigo | Disponível | **Ausente**: a recarga encontra o produto retirado | 3 |

O [workflow de CI](https://github.com/KaririCode-PHP/examples/blob/e65048562ed6e315fcaf736fa9e65569e2c15573/.github/workflows/catalog-cache-invalidation.yml) roda o mesmo ponto de entrada. A contagem de leituras é da fixture, não um benchmark.

## Onde a tag precisa ser lida

A única diferença entre a segunda e a terceira política é a ordem em que o [verificador](https://github.com/KaririCode-PHP/examples/blob/e65048562ed6e315fcaf736fa9e65569e2c15573/labs/catalog-cache-invalidation/verify.php) lê a tag e a origem:

```php
if ($policy === 'tag_at_write_time') {
    $oldRequest = $fill();
    $cache->setTagged(KEY, $oldRequest, TAGS);
} else {
    $oldRequest = $cache->remember(KEY, $fill, tags: TAGS);
}
```

`remember()` permite que o [TagAwareCache](https://github.com/KaririCode-PHP/cache/blob/338fcca73df63bebb447889f8f616a480191d077/src/Core/Tag/TagAwareCache.php) capture a geração da tag antes de calcular o valor. Quando a retirada invalida essa geração, as consultas seguintes recusam o preenchimento antigo. Calcular primeiro e chamar `setTagged()` depois associa a geração nova a um resultado antigo. O KaririCode Cache 6.1.0 fornece o cache com tags, a aplicação decide onde a tag é lida, e o `ArrayAdapter` mantém tudo num único processo.

## Decida onde a tag é lida

Os quatro cenários deram o resultado esperado. Apagar a chave e marcar depois da leitura serviram o produto retirado como disponível. Com `remember()` e a tag, a próxima consulta não encontrou a entrada, mesmo com um preenchimento mais novo no meio, ao custo de uma leitura extra da origem. Se uma leitura pode estar em andamento quando a origem muda, leia a tag antes da origem, como faz o `remember()`, e confira se o produto pode ser vendido no catálogo antes de aceitar a compra. Dois limites continuam: a requisição que já tinha começado ainda pode receber sua cópia antiga, e a entrada desatualizada pode substituir fisicamente uma mais nova antes de ser recusada na leitura. Workers paralelos, cache em rede e custo de backend não foram medidos.

E se a própria invalidação falhar, ou se a leitura do catálogo vier de uma réplica atrasada? Preveja qual garantia quebra primeiro; este laboratório cobre só uma invalidação bem-sucedida com `ArrayAdapter`.
