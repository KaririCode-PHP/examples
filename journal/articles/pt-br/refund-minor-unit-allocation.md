## Quem fica com o último centavo do reembolso?

Um pedido tem três linhas com o mesmo valor reembolsável, e o negócio aprova um reembolso de 1,00. Arredondar cada terço sozinho dá 0,33 + 0,33 + 0,33 = **0,99**; aprovar 1,01 dá **1,02**. A regra: as linhas precisam somar exatamente o reembolso aprovado, e nenhuma linha pode receber mais do que seu valor reembolsável.

## Arredondar cada parte ou ratear os centavos?

Arredondar cada parte para o centavo mais próximo é a regra conhecida e, numa linha só, está exatamente certa. Preveja quem deve receber um centavo que sobra depois dos pisos: divida dois centavos entre os tetos A=1, B=2 e C=3. Depois do piso, sobra um centavo. A deve ficar com ele porque vem primeiro na ordem, ou B, porque a fração dele é maior?

## Rode o laboratório

Use PHP 8.4+ de 64 bits, Composer 2, curl e tar.

```sh
(
  set -eu
  revision=8dc473cea886d2468d8adc6bf66aed6cd66b7fcf
  work=$(mktemp -d)
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/labs/refund-minor-units"
  composer install --no-interaction --no-plugins --no-scripts
  composer test
)
```

Compare a saída com a [execução de amostra](https://github.com/KaririCode-PHP/examples/blob/8dc473cea886d2468d8adc6bf66aed6cd66b7fcf/labs/refund-minor-units/observations-sample.jsonl):

| Aprovado, em centavos | Arredondamento separado | Rateio em centavos pelo maior resto |
| ---: | ---: | --- |
| 100 | 99 | A 34, B 33, C 33 = **100** |
| 101 | 102 | A 34, B 34, C 33 = **101** |

As duas políticas usam aritmética inteira exata: o controle falha pela política de arredondamento, não por ponto flutuante. O [verificador](https://github.com/KaririCode-PHP/examples/blob/8dc473cea886d2468d8adc6bf66aed6cd66b7fcf/labs/refund-minor-units/verify.php) também confere os dois sentidos de arredondamento, o caso A=1, B=2, C=3, um carrinho todo zerado, entrada inválida e o maior valor permitido. Ele enumera 1.836 carrinhos pequenos e confere cada um nas seis ordens de entrada. O [workflow de CI](https://github.com/KaririCode-PHP/examples/blob/8dc473cea886d2468d8adc6bf66aed6cd66b7fcf/.github/workflows/refund-minor-units.yml) roda o mesmo ponto de entrada.

## Onde o centavo é atribuído

O controle na [política da aplicação](https://github.com/KaririCode-PHP/examples/blob/8dc473cea886d2468d8adc6bf66aed6cd66b7fcf/labs/refund-minor-units/RefundAllocation.php) arredonda cada parte sozinha:

```php
static fn (array $share): int => $share['floor'] + (int) (2 * $share['remainder'] >= $share['denominator']),
```

A [mesma classe](https://github.com/KaririCode-PHP/examples/blob/8dc473cea886d2468d8adc6bf66aed6cd66b7fcf/labs/refund-minor-units/RefundAllocation.php) tira o piso de cada parte e entrega os centavos restantes aos maiores restos, desempatando pelo identificador da linha:

```php
$remaining = $refund - array_sum($allocated);
$ids = array_keys($shares);
usort($ids, static fn (string $a, string $b): int =>
    ($shares[$b]['remainder'] <=> $shares[$a]['remainder']) ?: strcmp($a, $b));

foreach (array_slice($ids, 0, $remaining) as $id) {
    ++$result[$id];
}
```

O [KaririCode Validator 4.2.0](https://github.com/KaririCode-PHP/validator/tree/88c1521ea191383b12e54bb95c96dbef010992a8) confere a precisão da entrada com a regra pública `decimal`. A aplicação depois restringe a entrada a texto decimal não negativo, com ponto e no máximo duas casas, recusa expoente e separador de milhar e converte os dígitos em centavos inteiros sem aritmética de ponto flutuante. O valor reembolsável restante de cada linha é ao mesmo tempo o peso e o teto dela, e como os empates vão para o identificador estável, reordenar as mesmas entradas não muda o centavo de lugar.

## Decida quem fica com o último centavo

Todos os casos passaram. Um reembolso de 100 centavos virou 34, 33 e 33, e um de 101 virou 34, 34 e 33, onde o arredondamento separado deu 99 e 102. No caso A=1, B=2, C=3, o centavo restante foi para B, cuja fração é maior. Os 1.836 carrinhos pequenos, nas seis ordens, mantiveram o total, ficaram dentro de cada teto e entre o piso e o teto da parte exata. Se um reembolso é dividido entre linhas, rateie centavos inteiros pelo maior resto dentro do teto de cada linha, com um desempate estável. Isso cobre uma moeda com duas casas decimais e soma de tetos de até 1.000.000.000 de centavos; não define regras de contabilidade, impostos, liquidação, provedor ou arredondamento legal, e nenhum dinheiro é movimentado.

Um segundo reembolso parcial chega para o mesmo pedido uma semana depois. Recalcular a partir das linhas originais pode entregar o mesmo centavo duas vezes. O que você gravaria do primeiro rateio antes de calcular o segundo? Um recálculo determinístico não garante que ninguém receba duas vezes.
