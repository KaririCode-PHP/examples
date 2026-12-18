# Resultado do piloto · KC-JRN-EXP-002

## O que mudou em relação ao KC-JRN-EXP-001

O protocolo `protocolo-002.json` (sha256 `60ad6e5a…`) foi congelado e versionado antes da coleta. Ele fecha duas decisões da KC-JRN-SPEC-001:

- **Quem chama o endpoint (E02):** o serviço de checkout ou de integração de pagamentos do próprio lojista. Ele já recebeu a confirmação do provedor, precisa do recibo para seguir e repete o POST com outro `event_id` depois de um timeout. O webhook do provedor não chama este endpoint; o receptor de webhook responde 2xx ao provedor depois de gravar a mensagem.
- **Código do conflito (D-01):** mesma identidade com outra intenção, ou segundo pagamento para o pedido pago, responde **422** `conflicting_confirmation`. Reenviar o mesmo conteúdo nunca vai dar certo; o 409 fica para "tente depois".

Só o status do conflito mudou. Trocando 422 por 409 nas linhas de `different_intent`, este JSONL fica idêntico ao da coleta anterior.

## A decisão que o episódio ensina

**Para recuperar automaticamente no mesmo canal HTTP, a escolha continua sendo B: devolver o recibo original no retry.** A alternativa C tem valor como recuperação pelo operador; não atende o requisito de autosserviço. A alternativa A preserva a gravação, mas deixa o cliente sem recibo. Com a regra da D-01, o 409 `already_confirmed` de A e C ainda diz ao cliente "tente depois" para uma operação já concluída.

| Variante | Depois de gravar e perder a resposta | Recuperação | Estado final |
|---|---|---|---|
| A · rejeição | POST repetido → 409 `already_confirmed` | Nenhuma no fluxo definido | 3 unidades, 1 recibo, 1 registro de saída |
| B · replay | POST repetido → 200 | Recibo idêntico pelo próprio POST | mesmos valores |
| C · consulta | POST repetido → 409 `already_confirmed` | Operador consulta via CLI e obtém recibo idêntico | mesmos valores |

| Mesma identidade, intenção diferente | KC-JRN-EXP-001 | KC-JRN-EXP-002 | Estado gravado |
|---|---|---|---|
| Outro valor, outra moeda, outro pedido ou segundo pagamento | 409 | **422** `conflicting_confirmation` | sem alteração em todas as variantes |

**15 casos observados como previsto, não 15 aprovações para uso.** A segunda coleta produziu o mesmo JSONL. O contrato KC-EX-R03 0.2.0 (`contract-v2.json`) passou nos seis casos, com P04 em 422. No ensaio de bloqueio, o concorrente recebeu 503 com `Retry-After: 1`, e a tentativa após o desbloqueio recebeu 200 com estado idêntico. A ficha da jornada é validada no repositório Documentation (KC-JRN-SPEC-001, X03).

## Arquivos de evidência

- `protocolo.sha256` identifica o protocolo usado pelo executor.
- `jornada.jsonl` e `jornada-repeticao.jsonl` guardam as duas coletas completas.
- `regressao.jsonl` e `bloqueio.jsonl` são resultados separados.
- `ambiente.txt` identifica versão, plataforma e hash do lock.

## Limites

O teste tem um único pedido fictício e um banco SQLite local; o processo é interrompido em barreiras deliberadas, não por perda de energia ou disco. Não mede escala, distribuição, taxa de erro em produção, efeito educacional ou autenticação. A consulta C é pelo operador local com acesso ao arquivo, não um endpoint público com autorização. O registro de saída não equivale a entrega ao broker. O receptor de webhook do provedor fica fora deste laboratório. Os adaptadores Laravel e Symfony não foram reexecutados nesta coleta. Ensaios com leitores e capacidade continuam identificados como não executados.
