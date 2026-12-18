# Segunda leitura técnica · Rodada 5

A segunda leitura conferiu a integridade do ZIP e de seu manifesto da Rodada 4, o lint do PHP e a igualdade entre os logs originais e de instalação limpa. Não executou novamente as falhas em processo: o acesso dessa revisão era somente leitura. O replay dos testes e o teste 503 da Rodada 5 são execuções da bancada principal, não homologação humana independente.

- **P02 e P06:** SIGKILL com zero bytes de resposta, leitura independente do estado SQLite e tentativa em novo processo, em `tests/run.php` da R4, linhas 63–67 e 178–197.
- **P05:** prova sobreposição de requisições, sem demonstrar que o segundo processo chegou à espera de lock; a Rodada 5 cobre esse caso separadamente com uma tentativa que esgota o timeout.
- **Fronteiras:** `src/ConfirmationEndpoint.php:12–27` define parsing e mapeamento; `src/Checkout.php:62–91` e o schema sustentam atomicidade e recuperação. Os adaptadores realmente diferem em boot, roteamento e resposta. Percepção de ergonomia ou produtividade não pode ser deduzida disso.
- **Configuração:** a raiz Kariri não declara `ext-pdo_sqlite` no Composer; Laravel e Symfony declaram. Adicionar à preparação do tutorial sem atualizar o grafo só por conveniência. A guarda SQLite `query_only` é da conexão e não representa isolamento de arquivos nem política de acesso de operador.
- **Operação:** Linux/POSIX e SIGKILL são parte do teste. Reserva/fechamento de porta temporária e prazos fixos podem deixar a suíte sensível a uma máquina concorrida. Se isso aparecer no CI, reforce seleção de porta/diagnóstico em vez de mascarar a falha.
- **Comparação:** reportar CLI server, política de cache, SQLite WAL e diferenças de caminhos/headers. A rodada isola o cache de aplicação por faixa nos três; não equaliza arquitetura nem mede runtime de produção.
