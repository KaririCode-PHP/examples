# Homologação do ecossistema — 2026-12-21

Laboratório: `labs/ecosystem-integration`, revisão `ad338f4`. Os resultados valem para os SHAs da tabela.

**Declaração:** `kcode spec:check` passou nas 36 bibliotecas; `config:providers` nas 3 que declaram `ConfigProvider`.
**Composição:** 44/44 no perfil `candidate`. **Servidores reais:** 58/58. **kcli da main:** 35/35. Todos em PHP 8.4 e 8.5.

"Main" é o estado do código integrado; "Publicado" é a versão do Packagist. O que não foi exercitado está como `UNKNOWN`.

| Biblioteca | SHA | Main | Publicado | Problema e correção | Evidência |
|---|---|---|---|---|---|
| configurator | 4982dce | COMPLIANT | NON_COMPLIANT | defaults em dot-path (#14); dump expunha valores (#19) | composição, CI |
| observability | 3853217 | COMPLIANT | NON_COMPLIANT | defaults e nível (#18, #19); segredos em logs e spans (#21) | composição, Tempo, Loki, Prometheus, CI |
| logging | 4523c63 | COMPLIANT | NON_COMPLIANT | canais sem redação (#18) | composição, Loki, CI |
| framework | e15dfc8 | COMPLIANT | INTEGRATION_REQUIRED | recusava observability 7 (#38) | composição, suítes com 6 e 7, CI |
| cache | d83bb35 | COMPLIANT | NON_COMPLIANT | dump expunha a senha do Redis (#15) | Redis real, suíte própria com Redis, CI |
| event-dispatcher | c7060f1 | COMPLIANT | NON_COMPLIANT | registro atômico (#11) | composição |
| queue | 9a0472b | COMPLIANT | NON_COMPLIANT | driver de outro tipo aceito (#22) | Redis e PostgreSQL reais, 148 testes de integração |
| template | b65e389 | COMPLIANT | NON_COMPLIANT | colaborador de outro tipo aceito (#11) | composição |
| console | f6ccf18 | COMPLIANT | NON_COMPLIANT | cast de booleano (#15) | composição, kcli |
| class-discovery | e9c7eaf | COMPLIANT | NON_COMPLIANT | default duplicado (#24) | composição |
| runtime | f2fa8ab | COMPLIANT | NON_COMPLIANT | EnvironmentResolver ignorado (#17) | composição, soak, 214 testes |
| cli | 3a57519 | COMPLIANT | NON_COMPLIANT | 5.3.1 não instala o preset `api` (`CLI_8921`) | kcli de ponta a ponta |
| devkit | 4c2ba2a | COMPLIANT | INTEGRATION_REQUIRED | `config:providers` no `quality` (#97) | CI |
| i18n | 369d4e0 | COMPLIANT | COMPLIANT | — | composição, kcli |
| tenancy | 489ed84 | COMPLIANT | COMPLIANT | — | composição, fibers, soak |
| orm | d6938c5 | COMPLIANT | COMPLIANT | — | três bancos reais, 673 testes com PostgreSQL e MySQL |
| database | 9268d8c | COMPLIANT | COMPLIANT | — | três bancos reais |
| rate-limiter | 70fa8bf | COMPLIANT | COMPLIANT | — | Redis real, 282 testes |
| circuit-breaker | 5933d56 | COMPLIANT | COMPLIANT | — | Redis real, 245 testes |
| nosql | 6059430 | COMPLIANT | COMPLIANT | — | MongoDB, Redis e Sentinel reais |
| service-client | e08fdf7 | COMPLIANT | COMPLIANT | — | servidor HTTP real |
| sse | ebe3683 | COMPLIANT | COMPLIANT | — | servidor HTTP real |
| webhook | 2df8058 | COMPLIANT | COMPLIANT | — | servidor HTTP real |
| websocket | 597f505 | COMPLIANT | COMPLIANT | — | servidor WebSocket real |
| email | 83f699d | COMPLIANT | COMPLIANT | — | Mailpit |
| rest-api | f3b56a7 | COMPLIANT | COMPLIANT | — | boot, aplicação do kcli |
| dependency-injection | bc07044 | COMPLIANT | COMPLIANT | — | composição |
| contract | 4a3263e | COMPLIANT | COMPLIANT | — | nenhum contrato copiado |
| dotenv | 7ae2f01 | COMPLIANT | COMPLIANT | — | aplicação do kcli |
| async | 0e1e518 | UNKNOWN | UNKNOWN | — | só o boot do provider |
| error-handling | dae92b3 | UNKNOWN | UNKNOWN | — | só o boot do provider |
| authenticator | 7800d67 | UNKNOWN | UNKNOWN | — | tipos carregam com os demais |
| authorization | be0d650 | UNKNOWN | UNKNOWN | — | tipos carregam com os demais |
| saml | f3d53ee | UNKNOWN | UNKNOWN | — | tipos carregam com os demais |
| notification | feced17 | UNKNOWN | UNKNOWN | — | tipos carregam com os demais |
| grpc | 022fe3b | NOT_APPLICABLE | NOT_APPLICABLE | sem servidor HTTP/2 para homologar | tipos carregam com os demais |
| redis | 5a04ea7 | UNKNOWN | — | ainda sem release | `spec:check` |

## Bloqueios

- `stable` está em 6/44: as outras 38 falhas esperam releases, assinadas pelo mantenedor.
- As notas de configurator#19 e observability#21 estão em *Unreleased*, acima da 7.0.0 ainda sem tag: movê-las para a 7.0.0, e refazer o registro de qualidade, antes da tag.

## Não feito

- Contextos de autenticação e autorização sob concorrência.
- Latência p50/p95/p99, CPU e throughput; os benchmarks são medianas de tempo por operação.
- `security:scan`, `security:dast` e `assure` do DevKit: exigem provedores e política do dono.
- Bloqueio automático de release pelo laboratório; o portal kariricode.org, que publica as versões após as releases.
