# KaririCode Examples · Rodada 5 · Medição e revisão do checkout

**Decisão:** manter o piloto como exemplo de recuperação e levar o resultado para a Documentation. Não transformar a medição em ranking geral e não abrir uma mudança de núcleo a partir desse caso. A vantagem na bancada é de custo do caminho HTTP executado, não de semântica da recuperação.

## O que foi medido

Rodadas controladas, registradas em 18/12/2026, com KaririCode Framework 6.1.0, Laravel 13.48.0 e Symfony 8.2.2; PHP 8.4.28, SQLite 3.46.1 e servidor PHP CLI. Loopback, conexão nova, uma requisição de cada vez, uma CPU lógica para cliente e servidor, sem OPcache CLI. Foram **24 blocos pareados**, com cada ordem possível executada quatro vezes. Cada faixa usou processo novo, banco novo e cache de aplicação isolado. Instalação, cache do sistema operacional e tempo até o servidor escutar não entram nos tempos HTTP abaixo.

| Adaptador | Primeira confirmação, mediana | Primeira confirmação, p95 | Replay, mediana | Replay, p95 típico |
|---|---:|---:|---:|---:|
| KaririCode | 7,53 ms | 10,20 ms | 5,12 ms | 5,45 ms |
| Laravel | 58,68 ms | 79,24 ms | 47,86 ms | 51,97 ms |
| Symfony | 93,72 ms | 116,38 ms | 16,47 ms | 17,60 ms |

Uma confirmação inédita devolve 201 e executa o commit; o primeiro HTTP inclui o boot da aplicação e pode incluir trabalho de cache. Os replays são 200, com oito chamadas de aquecimento antes das 40 medidas por faixa. Replay não equivale a criar um novo pedido. Os p95 dos replays são calculados por faixa e depois resumidos pela mediana. Os intervalos são exploratórios, por reamostragem de blocos; não tratam cada chamada como uma repetição independente.

Razão pareada **latência KaririCode ÷ latência do outro adaptador** (IC exploratório de 95%):
- **Laravel:** primeira confirmação 12,80% (IC 12,49% a 13,08%) e replay 10,65% (IC 10,53% a 10,81%).
- **Symfony:** primeira confirmação 8,13% (IC 7,89% a 8,27%) e replay 30,87% (IC 30,59% a 31,29%).

Foram **72 faixas e 3.528 respostas verificadas**, incluindo 576 respostas de aquecimento que não entram nos tempos de replay.

**Não é um benchmark de capacidade.** O resultado inclui o custo de boot e roteamento dos adaptadores mínimos, seus caches, cabeçalhos, SQLite, cliente e runtime específicos. Não separa custo de núcleo, não prova req/s sob carga, não testa PHP-FPM/Octane e não substitui ensaio de produção.

## O que o checkout provou

- O contrato P01–P06 foi reexecutado sem mudar a aplicação, os locks ou a especificação do cenário. Em todos, a regra, o formato da confirmação e a transação são compartilhados. O KaririCode é responsável pelo próprio boot, contêiner, roteamento e HTTP, **não** pela garantia de estoque único.
- O teste adicional diferencia duas requisições sobrepostas de uma **espera de lock que efetivamente expira**. Um processo segura a transação, o outro recebe HTTP 503 com `Retry-After: 1`. Depois de liberar o primeiro e receber o 201, a tentativa seguinte recebe 200 e o mesmo recibo. Há um pedido pago, estoque 3, um recibo e um registro na outbox.
- O primeiro ensaio e os replays verificaram corpo e estado durável; checkout que respondesse rápido mas alterasse o estoque seria rejeitado pelo protocolo.
- A segunda leitura independente verificou hashes, lint e correspondência entre evidências da Rodada 4 e seus logs de reprodução limpa. Não reexecutou as falhas de processo nem foi teste de usabilidade com desenvolvedores humanos.

## Ficha por capacidade, sem nota agregada

| Capacidade | KaririCode | Laravel | Symfony | Leitura |
|---|---:|---:|---:|---|
| Correção e recuperação do checkout neste piloto | 3 | 3 | 3 | Mesmo contrato, mesmo controle de estado e implementação de negócio compartilhada. Não é nota geral de framework. |
| Operação do cenário de lock | 3 | 3 | 3 | 503 com instrução de retry e recuperação verificável; sem correção manual do estoque. |
| Prontidão das dependências declaradas do piloto | Ajustar | Declarada | Declarada | A raiz Kariri não declara `ext-pdo_sqlite`; os outros dois manifestos declaram. |
| Tempo humano até primeiro resultado, clareza e custo de mudança | NE | NE | NE | Nenhum ensaio observado de adoção humana; linhas de código e cronômetro HTTP não medem experiência. |

**Prioridade para a Rodada 6:** publicar um tutorial reproduzível com os passos de replay e consulta, adicionar ou documentar a pré-condição do PDO SQLite antes do primeiro comando, registrar o Linux/SIGKILL e esclarecer que `query_only` não é uma política de acesso do operador. Mostrar 503 → retry e manter explícito que outbox gravada não é mensagem publicada. Nenhum PR, merge ou publicação foi realizado nesta rodada.
