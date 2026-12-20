## Salvei meu endereço. Por que o checkout mostrou o antigo?

Um cliente muda o endereço de entrega de 10 Grove Street para 28 Lake Street. O banco confirma a alteração e, na tela seguinte, aparece o endereço antigo. A regra: a tela que confirma a mudança precisa mostrar o endereço gravado. As leituras comuns depois dela podem atrasar, se o negócio aceitar isso.

## Toda leitura na primária ou só a confirmação?

Mandar toda leitura para a primária é a garantia mais simples, e o sintoma some. Só que isso também tira todas as leituras da réplica. Preveja quais leituras precisam chegar à primária: a confirmação na requisição que gravou, a confirmação numa requisição nova e a leitura comum que vem depois.

## Rode o exemplo controlado

Use PHP 8.4+ com PDO SQLite, Composer 2, curl e tar. Duas conexões SQLite independentes em memória fazem o papel de primária e réplica, e cada resultado diz de qual cópia veio. Uma fixture segura a réplica no endereço antigo até um passo explícito de atualização: o SQL é real, o atraso da replicação é simulado.

```sh
(
  set -eu
  revision=99fcb8c86f22583fb02bdb641fe223c52cd9b6f3
  work=$(mktemp -d)
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/labs/address-read-after-write"
  composer install --no-interaction --no-plugins --no-scripts
  composer test
)
```

Compare a saída com a [execução de amostra](https://github.com/KaririCode-PHP/examples/blob/99fcb8c86f22583fb02bdb641fe223c52cd9b6f3/labs/address-read-after-write/observations-sample.jsonl):

| Política | Confirmação com a réplica atrasada | Leitura comum na requisição seguinte | Leituras na primária, entre quatro observadas |
| --- | --- | --- | ---: |
| Todas as leituras na primária | Endereço novo | Endereço novo | 4 |
| Leituras na réplica sem escopo, sticky desligado | Endereço antigo | Endereço antigo | 0 |
| Roteador sticky padrão, confirmação na requisição que gravou | Endereço novo | Endereço antigo | 1 |
| Requisição nova fixa só a confirmação | Endereço novo | Endereço antigo depois de liberar | 1 |

Depois da atualização, as leituras comuns na réplica devolvem o endereço novo. O teste também grava dentro de uma transação com sticky desligado, confere que a réplica não consegue tirar leituras da transação e faz rollback; uma leitura independente confirma que o endereço novo nunca foi gravado. O [workflow de CI](https://github.com/KaririCode-PHP/examples/blob/99fcb8c86f22583fb02bdb641fe223c52cd9b6f3/.github/workflows/address-read-after-write.yml) roda o mesmo ponto de entrada.

## Onde a leitura é roteada

As três primeiras políticas só mudam na forma como o [verificador](https://github.com/KaririCode-PHP/examples/blob/99fcb8c86f22583fb02bdb641fe223c52cd9b6f3/labs/address-read-after-write/verify.php) monta o roteador da requisição:

```php
$request = new ReadWriteConnection(
    $primary,
    $policy === 'primary_only' ? [] : [$replica],
    sticky: $policy !== 'unscoped_replica',
);
```

Numa requisição nova, o [mesmo verificador](https://github.com/KaririCode-PHP/examples/blob/99fcb8c86f22583fb02bdb641fe223c52cd9b6f3/labs/address-read-after-write/verify.php) fixa só a confirmação na primária e libera a fixação no `finally`:

```php
if ($policy === 'explicit_confirmation') {
    $next->ensureConnectedToPrimary();
}
try {
    $confirmation = address($policy === 'explicit_confirmation' ? $next : $request);
} finally {
    if ($policy === 'explicit_confirmation') {
        $next->ensureConnectedToReplica();
    }
}
```

O `ReadWriteConnection` do [KaririCode Database 5.1.0](https://github.com/KaririCode-PHP/database/tree/4e4b98909aa8d56348f83d7bdc68722daf6115a7) roteia as leituras. Com o roteamento sticky, uma leitura feita depois de uma escrita no mesmo roteador vai para a primária; um roteador criado numa requisição nova não sabe nada da escrita anterior. Use um roteador por requisição, não um compartilhado por um worker persistente. Isso é uma política de roteamento, não um token causal, um detector de atraso nem uma garantia para cache de resultados compartilhado ou identity map de ORM.

## Decida onde a confirmação lê

Todas as políticas produziram os endereços esperados. Ler só na primária mostrou o endereço novo em todo lugar, ao custo de quatro leituras na primária; a réplica sem escopo mostrou o endereço antigo na própria confirmação; o roteador sticky e a fixação explícita mostraram o endereço novo na confirmação com uma leitura na primária cada, e a leitura comum seguinte continuou antiga até a atualização; a transação desfeita manteve o endereço antigo. Se o cliente precisa ver o endereço que acabou de salvar, mande essa confirmação para a primária: o roteamento sticky cobre a própria requisição que gravou, e uma confirmação numa requisição nova precisa de fixação explícita. As contagens de leitura descrevem a fixture; não são tempos nem afirmação de desempenho.

Durante a confirmação, a primária está indisponível. Você mostraria o endereço antigo da réplica, recusaria a confirmação ou a adiaria? Cada opção é um contrato de negócio diferente, e nenhuma foi testada aqui.
