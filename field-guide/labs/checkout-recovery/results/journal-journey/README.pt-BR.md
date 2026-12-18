# Resultado do piloto · KC-JRN-EXP-001

## A decisão que o episódio ensina

**Para recuperar automaticamente no mesmo canal HTTP, a escolha é B: devolver o recibo original no retry.** A alternativa C tem valor como recuperação pelo operador; não atende o requisito de autosserviço. A alternativa A preserva a gravação, mas deixa o cliente sem recibo nesse fluxo. Não há ranking de frameworks, desempenho ou maturidade de produção.

| Variante | Depois de gravar e perder a resposta | Recuperação | Estado final |
|---|---|---|---|
| A · rejeição | POST repetido → 409 `already_confirmed` | Nenhuma no fluxo definido | 3 unidades, 1 recibo, 1 registro de saída |
| B · replay | POST repetido → 200 | Recibo idêntico pelo próprio POST | mesmos valores |
| C · consulta | POST repetido → 409 `already_confirmed` | Operador consulta via CLI e obtém recibo idêntico | mesmos valores |

Nos cinco cenários por variante verificamos primeira confirmação, perda da resposta pós-commit, queda pré-commit, mudança de intenção e sobreposição de dois processos com barreira. Em todas, a perda da primeira resposta foi comprovada por zero bytes de resposta; a queda pré-commit preservou o estado anterior; mudanças de valor, moeda, pedido e pagamento foram rejeitadas; a sobreposição não gerou segunda aceitação. Nenhuma resposta com código 200 foi tratada como sucesso sem comparar o corpo à linha persistida.

**15 casos observados como previsto, não 15 aprovações para uso.** A reprovação de A no critério de recuperação é o controle negativo esperado. A segunda coleta produziu o mesmo JSONL. O contrato original rodou mais seis casos; no ensaio separado de bloqueio, o concorrente recebeu 503 com `Retry-After: 1`, e a tentativa após o desbloqueio recebeu 200 com estado idêntico. A validação editorial da ficha não tem log nesta pasta; veja a atualização abaixo.

## Arquivos de evidência

- `protocolo.sha256` identifica a versão do protocolo local usada pelo executor.
- `jornada.jsonl` e `jornada-repeticao.jsonl` guardam as duas coletas completas.
- `regressao.jsonl` e `bloqueio.jsonl` são resultados separados.
- `ambiente.txt` identifica versão, plataforma e hash do lock.

## Limites

O teste tem um único pedido fictício e um banco SQLite local; o processo é interrompido em barreiras deliberadas, não por perda de energia ou disco. Não mede escala, distribuição, taxa de erro em produção, efeito educacional ou autenticação. A consulta C é pelo operador local com acesso ao arquivo, não um endpoint público com autorização. O registro de saída não equivale a entrega ao broker. O manifesto é PT-BR e não publica páginas no portal. Ensaios com leitores e capacidade continuam identificados como não executados.

## Atualização de 18/12/2026

O `validacao.log` citado na primeira versão deste resultado nunca foi publicado, e o validador do pacote piloto não ficou em nenhum repositório. A validação editorial passou para o repositório Documentation ([KC-JRN-SPEC-001, X03](https://github.com/KaririCode-PHP/documentation/blob/main/docs/journal/KC-JRN-SPEC-001.md)). Os testes de `journal-journey.test.mjs` cobrem os controles negativos sem rede. O prebuild do portal confere a ficha contra a revisão `eeffcab`: arquivos citados, SHA-256 do protocolo e casos observados. O manifesto agora tem EN e PT-BR, e o portal publica os três episódios do checkout. Os dados desta coleta não mudaram.

A coleta [KC-JRN-EXP-002](../journal-journey-002/README.pt-BR.md) substitui esta: ela fecha a decisão D-01 (conflito em 422) e define quem chama o endpoint. O resto do comportamento é o mesmo.
