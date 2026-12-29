# Adoption guide · Guia de adoção

Edition KC-25, revised 2026-12-29 · PHP CLI 8.4.21 (tokenizer, mbstring, intl), Composer 2.11.4,
Linux x86_64, Bash, Git, curl, sha256sum. CI runs on Ubuntu 24.04 and PHP 8.4.

From an empty directory, clone once. Run each block independently from the `evidence` folder of the checkout.
Use a clean clone for each retry because the starter refuses to overwrite files.

Em uma pasta vazia, clone uma vez. Execute cada bloco independentemente na pasta `evidence` do repositório.
Use um clone novo ao repetir o teste porque o gerador protege arquivos existentes.

```bash
git clone --depth 1 https://github.com/KaririCode-PHP/examples.git
cd examples/evidence
```

## 1. Local application · Aplicação local

Generate a disposable read-only orders app with Framework 6.6.1. Expect four requests to pass.
For HTTP, run `composer -d my-orders serve`, open <http://127.0.0.1:8000/health> and stop with Ctrl+C.

Gere uma aplicação descartável de pedidos, somente para leitura. Confira as quatro requisições.
Para testar HTTP, execute `composer -d my-orders serve`, abra o endereço acima e encerre com Ctrl+C.
[Local use only · Somente uso local](../starter/README.md).

```bash
php starter/create.php my-orders
composer install -d my-orders --no-interaction --no-plugins --no-scripts
composer -d my-orders test
```

## 2. One component · Um componente

Use Sanitizer 3.3.0 alone. [The example](trim.php) trims a name and checks the change.
Expect Ana. In an existing app, try `composer require kariricode/sanitizer:^3.3` on a branch.

Use o Sanitizer sem o framework. O exemplo remove espaços e verifica a alteração.
A saída deve ser Ana. Em um projeto existente, teste o comando de instalação acima em uma branch.

```bash
composer install -d adoption --no-interaction --no-plugins --no-scripts
php adoption/trim.php
```

## 3. Isolated Devkit · Devkit isolado

Verify the PHAR before execution. Generate configuration in a disposable copy.
This skips tool installation. Expect version 1.9.1 and a new .kcode directory.

Confira o PHAR antes da execução. Gere a configuração em uma cópia descartável.
O teste pula a instalação das ferramentas. Confira a versão 1.9.1 e a pasta .kcode.

```bash
(
set -eu
mkdir kit
cp adoption/composer.json kit/
cd kit
curl -fsSLo kcode.phar https://github.com/KaririCode-PHP/devkit/releases/download/v1.9.1/kcode.phar
echo 'af1dbe384f48608f66f9ab1ede4daa97fa38d9ee409a622127ed3253d8e72e5e  kcode.phar' | sha256sum -c -
php kcode.phar --version
php kcode.phar --no-docker init --skip-install
test -d .kcode
)
```

The CI check `php adoption/check.php` runs the documented blocks in a temporary
checkout copy. It does not leave generated applications, PHARs or DevKit configuration
in the working tree.

O comando de CI `php adoption/check.php` executa os blocos documentados em uma
cópia temporária. Ele não deixa aplicações geradas, PHARs nem configuração do
DevKit na árvore de trabalho.

## Status and upgrades · Estado e atualização

These are tested examples. Reserved names, internal projects and member articles are outside
these paths. No support period or SLA is implied. Report reproducible problems in
[Issues](https://github.com/KaririCode-PHP/examples/issues) with versions and sanitized output.
Use [ARFA 1.3](https://github.com/KaririCode-PHP/specification/blob/main/arfa/ARFA-1.3-SPECIFICATION.md).
For upgrades, compare release notes, regenerate alongside the old app, review lock changes
and rerun the checks. Update the PHAR and checksum together. To roll back, restore the previous
commit with its locks and reinstall.

Estes exemplos foram testados. Projetos reservados, internos e artigos exclusivos ficam fora
das três jornadas. O guia não estabelece prazo de suporte ou SLA. Relate falhas reproduzíveis
em Issues com versões e saída sem dados sensíveis. Consulte a ARFA 1.3.
Para atualizar, leia as notas da versão, gere outra aplicação ao lado da antiga, revise os
locks e repita os testes. Atualize o PHAR e o checksum juntos. Para reverter, restaure o
commit anterior com seus locks e reinstale.

### Lock SHA-256

- [Orders](../framework-orders/composer.lock) · `672ee1fe24499d493c81874481b25b120b0ab074e22d9493d33e40f5cbedf2e7`
- [Sanitizer](composer.lock) · `9d341c4517e2cb3487d0b5b8e874525572b5b24f7f195f9cb47a94fcccdf33d2`
